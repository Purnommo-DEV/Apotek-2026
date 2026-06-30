<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_analytics(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('analytics.index'))
            ->assertForbidden();
    }

    public function test_analytics_summary_returns_cards_charts_and_tables(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $doctor = Doctor::factory()->create();
        $patient = Patient::factory()->create(['created_at' => '2026-06-30 08:00:00']);
        $medicine = Medicine::factory()->create([
            'name' => 'Paracetamol Analytics',
            'minimum_stock' => 10,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'sale_date' => '2026-06-30 10:00:00',
            'grand_total' => 50000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 4,
            'line_total' => 50000,
        ]);
        MedicalExamination::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'examination_date' => '2026-06-30 09:00:00',
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 3,
            'expired_at' => '2027-01-01',
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'expired_at' => '2026-06-01',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('analytics.summary', [
                'branch_id' => $branch->id,
                'from' => '2026-06-30',
                'to' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertJsonPath('data.cards.sales_count', 1)
            ->assertJsonPath('data.cards.revenue_total', 50000)
            ->assertJsonPath('data.cards.examinations_count', 1)
            ->assertJsonPath('data.cards.patients_count', 1)
            ->assertJsonPath('data.tables.top_medicines.0.name', 'Paracetamol Analytics')
            ->assertJsonStructure([
                'data' => [
                    'cards',
                    'charts' => ['sales', 'revenue', 'examinations', 'patients'],
                    'tables' => ['top_medicines', 'top_doctors', 'low_stocks', 'expired_stocks'],
                ],
            ]);
    }

    public function test_analytics_page_loads(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('analytics.index'))
            ->assertOk();
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
