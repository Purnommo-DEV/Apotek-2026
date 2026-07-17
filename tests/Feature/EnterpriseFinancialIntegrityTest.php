<?php

namespace Tests\Feature;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\PatientReceivableStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FinancialRecord;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Foundation\FinancialRecordingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnterpriseFinancialIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_financial_lifecycle_reconciles_document_ledger_report_and_audit(): void
    {
        $this->travelTo('2026-07-16 10:00:00');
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
            'quantity' => 20,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'idempotency_key' => 'ERP-FIN-SALE-001',
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'sale_number' => 'SL-ERP-FIN-001',
                'sale_date' => now()->toDateTimeString(),
                'payment_method' => SalePaymentMethod::Credit->value,
                'paid_amount' => 25000,
                'credit_term_days' => 14,
                'credit_due_date' => now()->addDays(14)->toDateString(),
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 10,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '100000.00')
            ->assertJsonPath('data.paid_amount', '25000.00');

        $sale = Sale::query()->where('sale_number', 'SL-ERP-FIN-001')->firstOrFail();
        $receivable = PatientReceivable::query()->where('sale_id', $sale->id)->firstOrFail();
        $saleRecord = FinancialRecord::query()
            ->where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->where('transaction_type', FinancialRecordType::SalePaid->value)
            ->firstOrFail();

        $this->assertSame('75000.00', $receivable->amount);
        $this->assertSame(PatientReceivableStatus::Unpaid, $receivable->status);
        $this->assertSame(FinancialAccountType::Mixed, $saleRecord->account_type);
        $this->assertSame(FinancialPaymentStatus::Partial, $saleRecord->payment_status);
        $this->assertSame('25000.00', $saleRecord->cash_amount);
        $this->assertSame('75000.00', $saleRecord->receivable_amount);
        $this->assertSame('75000.00', $saleRecord->outstanding_amount);

        foreach ([
            ['amount' => 30000, 'method' => 'transfer', 'reference' => 'AR-ERP-FIN-001'],
            ['amount' => 45000, 'method' => 'cash', 'reference' => 'AR-ERP-FIN-002'],
        ] as $payment) {
            $this->actingAs($actor)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('patient-receivables.payments.store', $receivable->refresh()), [
                    'payment_date' => now()->toDateString(),
                    'amount' => $payment['amount'],
                    'payment_method' => $payment['method'],
                    'reference_number' => $payment['reference'],
                    'notes' => 'Settlement piutang ERP-FIN-001.',
                ])
                ->assertCreated();
        }

        $receivable->refresh();
        $this->assertSame(PatientReceivableStatus::Paid, $receivable->status);
        $this->assertSame('75000.00', $receivable->paid_amount);
        $this->assertSame('0.00', $receivable->remaining_amount);
        $this->assertSame(75000.0, round((float) $receivable->payments()->sum('amount'), 2));
        $this->assertSame(75000.0, round((float) FinancialRecord::query()
            ->where('transaction_type', FinancialRecordType::PatientReceivablePayment->value)
            ->sum('paid_amount'), 2));

        $expensePayload = [
            'idempotency_key' => 'ERP-FIN-EXPENSE-001',
            'branch_id' => $branch->id,
            'transaction_date' => now()->toDateString(),
            'expense_category' => 'electricity',
            'payment_method' => 'transfer',
            'amount' => 12000,
            'reference_number' => 'PLN-ERP-FIN-001',
            'notes' => 'Invoice listrik operasional cabang.',
        ];
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), $expensePayload)
            ->assertCreated();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('financial-records.operational-expenses.store'), $expensePayload)
            ->assertCreated();

        app(FinancialRecordingService::class)->recordSalePaid($sale->refresh(), $actor);
        $this->assertSame(1, FinancialRecord::query()
            ->where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->where('transaction_type', FinancialRecordType::SalePaid->value)
            ->count());
        $this->assertSame(1, FinancialRecord::query()
            ->where('transaction_type', FinancialRecordType::OperationalExpense->value)
            ->where('reference_number', 'PLN-ERP-FIN-001')
            ->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.customer-returns.summary', [
                'date_from' => now()->toDateString(),
                'date_to' => now()->toDateString(),
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.net_sales.sales_total', 100000)
            ->assertJsonPath('data.net_sales.return_total', 0)
            ->assertJsonPath('data.net_sales.net_sales_total', 100000)
            ->assertJsonPath('data.net_sales.source', 'financial_records');

        $this->assertSame(0, DB::table('financial_records')
            ->select('reference_type', 'reference_id', 'transaction_type')
            ->whereNotNull('reference_type')
            ->groupBy('reference_type', 'reference_id', 'transaction_type')
            ->havingRaw('COUNT(*) > 1')
            ->count());
        $this->assertSame(0, FinancialRecord::query()
            ->where(function ($query): void {
                $query->whereNull('created_by')
                    ->orWhereNull('reference_number')
                    ->orWhere('reference_number', '')
                    ->orWhereNull('audit_note')
                    ->orWhere('audit_note', '');
            })
            ->count());

        foreach (FinancialRecord::query()->get() as $record) {
            $this->assertSame(FinancialRecordStatus::Posted, $record->status);
            $this->assertTrue(User::query()->whereKey($record->created_by)->exists());
            $this->assertTrue(AuditLog::query()
                ->where('auditable_type', FinancialRecord::class)
                ->where('auditable_id', $record->id)
                ->exists());

            if ($record->reference_type !== null) {
                $model = new $record->reference_type;
                $this->assertTrue($model->newQueryWithoutScopes()->whereKey($record->reference_id)->exists());
            }
        }

        $this->assertSame(100000.0, round(
            (float) $saleRecord->paid_amount
            + (float) PatientReceivablePayment::query()->where('patient_receivable_id', $receivable->id)->sum('amount'),
            2
        ));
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
