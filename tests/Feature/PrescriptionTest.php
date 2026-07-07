<?php

namespace Tests\Feature;

use App\Enums\PrescriptionStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrescriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_prescription_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prescriptions.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_prescription_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prescriptions.index'))
            ->assertOk();
    }

    public function test_prescription_can_be_created_updated_and_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prescriptions.store'), $this->prescriptionPayload($references))
            ->assertCreated()
            ->assertJsonPath('data.prescription_number', 'RX-000001')
            ->assertJsonPath('data.status', PrescriptionStatus::PendingVerification->value)
            ->assertJsonPath('data.items.0.dose', '500 mg');

        $prescription = Prescription::query()->where('prescription_number', 'RX-000001')->firstOrFail();

        $this->assertDatabaseHas('prescriptions', [
            'id' => $prescription->id,
            'created_by' => $actor->id,
            'status' => PrescriptionStatus::PendingVerification->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('prescriptions.update', $prescription), $this->prescriptionPayload($references, [
                'prescription_number' => 'RX-000002',
                'status' => PrescriptionStatus::Draft->value,
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 6,
                        'dose' => '250 mg',
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.prescription_number', 'RX-000002')
            ->assertJsonPath('data.status', PrescriptionStatus::Draft->value)
            ->assertJsonPath('data.items.0.dose', '250 mg');

        $prescription->refresh();

        $this->assertSame('RX-000002', $prescription->prescription_number);
        $this->assertSame(PrescriptionStatus::Draft, $prescription->status);
        $this->assertSame(1, $prescription->items()->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('prescriptions.destroy', $prescription))
            ->assertOk();

        $this->assertSoftDeleted('prescriptions', ['id' => $prescription->id]);
    }

    public function test_pending_prescription_can_be_verified_by_pharmacist(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'doctor_id' => $references['doctor']->id,
            'pharmacist_id' => null,
            'status' => PrescriptionStatus::PendingVerification,
        ]);
        PrescriptionItem::factory()->create([
            'prescription_id' => $prescription->id,
            'medicine_id' => $references['medicine']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prescriptions.verify', $prescription), [
                'pharmacist_id' => $references['pharmacist']->id,
                'verification_notes' => 'Resep sesuai dan siap dilayani.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PrescriptionStatus::Verified->value)
            ->assertJsonPath('data.pharmacist_id', $references['pharmacist']->id);

        $prescription->refresh();

        $this->assertSame(PrescriptionStatus::Verified, $prescription->status);
        $this->assertSame($actor->id, $prescription->verified_by);
        $this->assertNotNull($prescription->verified_at);
    }

    public function test_verified_prescription_cannot_be_updated_or_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'doctor_id' => $references['doctor']->id,
            'pharmacist_id' => $references['pharmacist']->id,
            'status' => PrescriptionStatus::Verified,
            'verified_at' => now(),
            'verified_by' => $actor->id,
        ]);
        PrescriptionItem::factory()->create([
            'prescription_id' => $prescription->id,
            'medicine_id' => $references['medicine']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('prescriptions.update', $prescription), $this->prescriptionPayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prescription_number');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('prescriptions.destroy', $prescription))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prescription_number');
    }

    public function test_prescription_requires_at_least_one_item(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prescriptions.store'), $this->prescriptionPayload($references, [
                'items' => [],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_prescription_rejects_quantity_above_stock_when_stock_policy_denies_minus_stock(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        SystemSetting::query()->updateOrCreate([
            'key' => 'stock_minus_policy',
        ], [
            'group' => 'inventory',
            'label' => 'Policy Stock Minus',
            'type' => 'select',
            'value' => 'deny',
            'options' => ['deny', 'approval', 'allow'],
            'sort_order' => 50,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'quantity' => 2,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prescriptions.store'), $this->prescriptionPayload($references, [
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 3,
                    ]),
                ],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');
    }

    public function test_prescription_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        Prescription::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('prescriptions.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function references(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'patient' => Patient::factory()->create(),
            'doctor' => Doctor::factory()->create(),
            'pharmacist' => Pharmacist::factory()->create(),
            'medicine' => Medicine::factory()->create(),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function prescriptionPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'patient_visit_id' => null,
            'doctor_id' => $references['doctor']->id,
            'pharmacist_id' => $references['pharmacist']->id,
            'prescription_number' => 'RX-000001',
            'prescription_date' => '2026-06-29',
            'status' => PrescriptionStatus::PendingVerification->value,
            'notes' => 'Resep rawat jalan.',
            'items' => [
                $this->itemPayload($references),
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function itemPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'medicine_id' => $references['medicine']->id,
            'quantity' => 10,
            'dose' => '500 mg',
            'usage_rule' => '3x sehari sesudah makan',
            'duration' => '5 hari',
            'notes' => 'Habiskan.',
        ], $overrides);
    }
}
