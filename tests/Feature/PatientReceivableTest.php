<?php

namespace Tests\Feature;

use App\Enums\PatientReceivableStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientReceivableTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_patient_receivable_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('patient-receivables.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_patient_receivable_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('patient-receivables.index'))
            ->assertOk();
    }

    public function test_patient_receivable_can_be_created_updated_paid_and_preserves_settlement_history(): void
    {
        $this->travelTo('2026-07-01 12:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.store'), $this->receivablePayload($branch, $patient))
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-PAS-001')
            ->assertJsonPath('data.status', PatientReceivableStatus::Unpaid->value);

        $receivable = PatientReceivable::query()->where('invoice_number', 'INV-PAS-001')->firstOrFail();

        $this->assertSame('500000.00', $receivable->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('patient-receivables.update', $receivable), $this->receivablePayload($branch, $patient, [
                'invoice_number' => 'INV-PAS-002',
                'amount' => 600000,
            ]))
            ->assertOk()
            ->assertJsonPath('data.invoice_number', 'INV-PAS-002');

        $receivable->refresh();
        $this->assertSame('600000.00', $receivable->amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $receivable), [
                'payment_date' => '2026-07-01',
                'amount' => 250000,
                'payment_method' => 'cash',
                'reference_number' => 'PAY-PAS-001',
                'notes' => 'Cicilan pertama.',
            ])
            ->assertCreated();

        $receivable->refresh();
        $this->assertSame(PatientReceivableStatus::Installment, $receivable->status);
        $this->assertSame('250000.00', $receivable->paid_amount);
        $this->assertSame('350000.00', $receivable->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $receivable), [
                'payment_date' => '2026-07-02',
                'amount' => 100000,
                'payment_method' => 'cash',
                'reference_number' => 'PAY-PAS-001',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reference_number');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $receivable), [
                'payment_date' => '2026-07-02',
                'amount' => 350000,
                'payment_method' => 'transfer',
                'reference_number' => 'PAY-PAS-002',
            ])
            ->assertCreated();

        $receivable->refresh();
        $this->assertSame(PatientReceivableStatus::Paid, $receivable->status);
        $this->assertSame('0.00', $receivable->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('patient-receivables.destroy', $receivable))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_number');

        $this->assertDatabaseHas('patient_receivables', ['id' => $receivable->id, 'deleted_at' => null]);
        $this->assertSame(2, $receivable->payments()->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.store'), $this->receivablePayload($branch, $patient, [
                'invoice_number' => 'INV-PAS-UNPAID',
                'amount' => 100000,
            ]))
            ->assertCreated();

        $unpaidReceivable = PatientReceivable::query()->where('invoice_number', 'INV-PAS-UNPAID')->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('patient-receivables.destroy', $unpaidReceivable))
            ->assertOk();

        $this->assertSoftDeleted('patient_receivables', ['id' => $unpaidReceivable->id]);
    }

    public function test_credit_sale_creates_patient_receivable_for_remaining_amount(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        $saleDate = now()->startOfDay();
        $dueDate = $saleDate->copy()->addDays(10);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'sale_number' => 'SL-CREDIT-001',
                'sale_date' => $saleDate->setTime(10, 0)->toDateTimeString(),
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 5000,
                'credit_term_days' => 10,
                'credit_due_date' => $dueDate->toDateString(),
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 2,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '20000.00')
            ->assertJsonPath('data.paid_amount', '5000.00');

        $this->assertDatabaseHas('patient_receivables', [
            'patient_id' => $patient->id,
            'branch_id' => $branch->id,
            'invoice_number' => 'AR-SL-CREDIT-001',
            'amount' => 15000,
            'paid_amount' => 0,
            'remaining_amount' => 15000,
            'status' => PatientReceivableStatus::Unpaid->value,
            'term_days' => 10,
            'due_date' => $dueDate->toDateTimeString(),
        ]);

        $sale = Sale::query()->where('sale_number', 'SL-CREDIT-001')->firstOrFail();
        $receivable = PatientReceivable::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('patient-receivables.destroy', $receivable))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_number');

        $this->assertDatabaseHas('patient_receivables', ['id' => $receivable->id, 'deleted_at' => null]);
    }

    public function test_credit_sale_requires_patient(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $branch->id,
                'patient_id' => null,
                'sale_number' => 'SL-CREDIT-002',
                'sale_date' => '2026-06-30 10:00:00',
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 0,
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 1,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('patient_id');
    }

    public function test_patient_receivable_rejects_payment_above_remaining_amount(): void
    {
        $actor = $this->superAdmin();
        $receivable = PatientReceivable::factory()->create([
            'amount' => 100000,
            'remaining_amount' => 100000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patient-receivables.payments.store', $receivable), [
                'payment_date' => '2026-07-01',
                'amount' => 150000,
                'payment_method' => 'cash',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    }

    public function test_patient_receivable_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        PatientReceivable::factory()->count(2)->create();
        PatientReceivablePayment::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('patient-receivables.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('patient-receivables.payments.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function receivablePayload(Branch $branch, Patient $patient, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'invoice_number' => 'INV-PAS-001',
            'invoice_date' => '2026-06-30',
            'term_days' => 14,
            'due_date' => '2026-07-14',
            'amount' => 500000,
            'notes' => 'Piutang pasien.',
        ], $overrides);
    }
}
