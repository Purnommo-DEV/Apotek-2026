<?php

namespace Tests\Feature;

use App\Enums\MedicalExaminationStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\SalePaymentMethod;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrescriptionIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_prescription_can_be_generated_from_completed_examination(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $examination = MedicalExamination::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'doctor_id' => $references['doctor']->id,
            'status' => MedicalExaminationStatus::Completed,
            'completed_at' => now(),
            'plan_medication' => 'Paracetamol bila demam.',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.prescriptions.store', $examination), $this->generatePayload($references))
            ->assertCreated()
            ->assertJsonPath('data.prescription_number', 'RX-GEN-001')
            ->assertJsonPath('data.medical_examination_id', $examination->id)
            ->assertJsonPath('data.patient_id', $references['patient']->id)
            ->assertJsonPath('data.doctor_id', $references['doctor']->id);

        $this->assertDatabaseHas('prescriptions', [
            'prescription_number' => 'RX-GEN-001',
            'medical_examination_id' => $examination->id,
            'patient_id' => $references['patient']->id,
        ]);
        $this->assertDatabaseHas('medical_record_audits', [
            'patient_id' => $references['patient']->id,
            'action' => 'prescription.created',
        ]);
    }

    public function test_prescription_generation_requires_completed_examination(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $examination = MedicalExamination::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'doctor_id' => $references['doctor']->id,
            'status' => MedicalExaminationStatus::Draft,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.prescriptions.store', $examination), $this->generatePayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('medical_examination_id');
    }

    public function test_verified_prescription_can_create_sale_draft_and_sale(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'doctor_id' => $references['doctor']->id,
            'pharmacist_id' => $references['pharmacist']->id,
            'status' => PrescriptionStatus::Verified,
            'verified_at' => now(),
            'verified_by' => $actor->id,
        ]);
        $item = PrescriptionItem::factory()->create([
            'prescription_id' => $prescription->id,
            'medicine_id' => $references['medicine']->id,
            'quantity' => 2,
            'dose' => '500 mg',
            'usage_rule' => '3x sehari',
        ]);

        $draft = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('prescriptions.sale-draft', $prescription))
            ->assertOk()
            ->assertJsonPath('data.prescription_id', $prescription->id)
            ->assertJsonPath('data.items.0.prescription_item_id', $item->id)
            ->assertJsonPath('data.items.0.unit_price', '10000.00')
            ->json('data');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $draft['branch_id'],
                'patient_id' => $draft['patient_id'],
                'prescription_id' => $draft['prescription_id'],
                'sale_number' => 'SL-RX-001',
                'sale_date' => '2026-06-30 10:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 25000,
                'items' => [
                    $draft['items'][0],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.prescription_id', $prescription->id);

        $sale = Sale::query()->where('sale_number', 'SL-RX-001')->firstOrFail();

        $this->assertSame($prescription->id, $sale->prescription_id);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'prescription_item_id' => $item->id,
        ]);
    }

    public function test_sale_draft_rejects_unverified_prescription(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'status' => PrescriptionStatus::PendingVerification,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('prescriptions.sale-draft', $prescription))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prescription_id');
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
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 11,
        ]);

        return [
            'branch' => $branch,
            'doctor' => Doctor::factory()->create(),
            'patient' => Patient::factory()->create(),
            'pharmacist' => Pharmacist::factory()->create(),
            'medicine' => $medicine,
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @return array<string, mixed>
     */
    private function generatePayload(array $references): array
    {
        return [
            'pharmacist_id' => $references['pharmacist']->id,
            'prescription_number' => 'RX-GEN-001',
            'prescription_date' => '2026-06-30',
            'status' => PrescriptionStatus::PendingVerification->value,
            'items' => [
                [
                    'medicine_id' => $references['medicine']->id,
                    'quantity' => 6,
                    'dose' => '500 mg',
                    'usage_rule' => '3x sehari sesudah makan',
                    'duration' => '2 hari',
                    'notes' => 'Bila demam.',
                ],
            ],
        ];
    }
}
