<?php

namespace Tests\Feature;

use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\Medicine;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Master\CreditNoteService;
use App\Services\Master\ImportExportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CreditNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_credit_note_can_be_registered_from_supplier_return_and_creates_ledger(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 100000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'credit_note_number' => 'CN-001C-001',
                'issued_date' => '2026-07-08',
                'effective_date' => '2026-07-08',
                'expired_at' => '2027-07-08',
                'credit_note_amount' => 100000,
            ])
            ->assertOk()
            ->assertJsonPath('data.credit_note_number', 'CN-001C-001')
            ->assertJsonPath('data.balance', 100000);

        $this->assertDatabaseHas('credit_notes', [
            'credit_note_number' => 'CN-001C-001',
            'supplier_id' => $supplier->id,
            'return_order_id' => $returnOrder->id,
            'status' => CreditNoteStatus::Active->value,
        ]);
        $this->assertDatabaseHas('credit_note_ledgers', [
            'supplier_id' => $supplier->id,
            'entry_type' => CreditNoteLedgerType::Registration->value,
            'credit_amount' => 100000,
            'balance_after' => 100000,
        ]);
        $this->assertDatabaseHas('return_orders', [
            'id' => $returnOrder->id,
            'status' => ReturnOrderStatus::CreditNoteRegistered->value,
            'credit_note_number' => 'CN-001C-001',
            'credit_settlement_status' => 'credit_note_created',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.credit_note_created',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);

        $creditNote = CreditNote::query()->where('return_order_id', $returnOrder->id)->firstOrFail();
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => CreditNote::class,
            'reference_id' => $creditNote->id,
            'transaction_type' => FinancialRecordType::CreditNoteRegistered->value,
        ]);
    }

    public function test_credit_note_registration_auto_populates_return_value_and_summary_source(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 175000);
        $returnOrder->forceFill([
            'return_note_number' => 'RN-AUTO-001',
            'supplier_invoice_number' => 'INV-AUTO-001',
            'credit_note_reference' => 'INV-AUTO-001',
            'document_notes' => 'Verifikasi kondisi dan pajak dari Supplier Return.',
        ])->save();
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'quantity' => 5,
            'unit_price' => 30000,
            'tax_base' => 150000,
            'tax_percent' => 16.67,
            'tax_mode' => 'exclude',
            'tax_amount' => 25000,
            'line_total' => 175000,
            'reason_code' => 'damaged',
            'notes' => 'Kemasan rusak saat diterima.',
        ]);

        $option = app(CreditNoteService::class)
            ->registrationOptions()
            ->firstWhere('id', $returnOrder->id);

        $this->assertNotNull($option);
        $this->assertSame('2026-07-08', $option['return_date']);
        $this->assertSame('INV-AUTO-001', $option['invoice_reference']);
        $this->assertSame(5.0, $option['total_quantity']);
        $this->assertSame(25000.0, $option['tax_total']);
        $this->assertSame(175000.0, $option['suggested_credit_note_amount']);
        $this->assertSame('Verifikasi kondisi dan pajak dari Supplier Return.', $option['notes']);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('credit-notes.index', [
                'return_order_id' => $returnOrder->id,
                'open' => 'register',
            ]));

        $response
            ->assertOk()
            ->assertSee('Ringkasan Retur')
            ->assertSee('Nomor Retur')
            ->assertSee('Nilai Retur')
            ->assertSee('Sisa Kredit')
            ->assertSee('autoOpenRegistration: true', false)
            ->assertSee('focusedReturnOrderId: '.$returnOrder->id, false)
            ->assertSee('data-return-payload="{&quot;id&quot;:'.$returnOrder->id, false)
            ->assertDontSee('data-return-payload="{&amp;quot;id&amp;quot;', false)
            ->assertSee($returnOrder->return_number);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'issued_date' => '2026-07-11',
                'effective_date' => '2026-07-11',
            ])
            ->assertOk()
            ->assertJsonPath('data.initial_amount', '175000.00')
            ->assertJsonPath('data.balance', 175000);

        $this->assertDatabaseHas('credit_notes', [
            'return_order_id' => $returnOrder->id,
            'initial_amount' => 175000,
            'invoice_reference' => 'INV-AUTO-001',
            'notes' => 'Verifikasi kondisi dan pajak dari Supplier Return.',
        ]);
    }

    public function test_supplier_return_credit_note_registration_is_single_execution_and_replay_is_rejected(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 125000);

        $payload = [
            'return_order_id' => $returnOrder->id,
            'credit_note_number' => 'CN-ONCE-001',
            'issued_date' => '2026-07-08',
            'effective_date' => '2026-07-08',
            'credit_note_amount' => 125000,
        ];

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), $payload)
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('return_order_id');

        $returnOrder->refresh();
        $creditNote = CreditNote::query()->where('return_order_id', $returnOrder->id)->firstOrFail();

        $this->assertFalse($actor->can('creditNote', $returnOrder));
        $this->assertSame(ReturnOrderStatus::CreditNoteRegistered, $returnOrder->status);
        $this->assertSame(1, CreditNote::query()->where('return_order_id', $returnOrder->id)->count());
        $this->assertSame(1, CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->where('entry_type', CreditNoteLedgerType::Registration->value)
            ->count());
        $this->assertSame(1, DB::table('financial_records')
            ->where('reference_type', CreditNote::class)
            ->where('reference_id', $creditNote->id)
            ->where('transaction_type', FinancialRecordType::CreditNoteRegistered->value)
            ->count());
        $this->assertSame(1, DB::table('audit_logs')
            ->where('event', 'return.credit_note_created')
            ->where('auditable_type', ReturnOrder::class)
            ->where('auditable_id', $returnOrder->id)
            ->count());
    }

    public function test_credit_note_partial_usage_on_purchase_updates_ledger_balance(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $medicine = Medicine::factory()->create();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 100000);
        $creditNote = $this->registerCreditNote($actor, $returnOrder, 100000);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), [
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'purchase_date' => '2026-07-08',
                'invoice_date' => '2026-07-08',
                'payment_method' => 'credit',
                'credit_note_usage_mode' => 'partial',
                'credit_note_usage_amount' => 40000,
                'items' => [
                    [
                        'medicine_id' => $medicine->id,
                        'quantity' => 5,
                        'unit_price' => 20000,
                        'discount_percent' => 0,
                        'batch_number' => 'B-CN-001',
                        'expired_at' => '2027-07-08',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.credit_note_amount', '40000.00');

        $this->assertDatabaseHas('credit_note_ledgers', [
            'credit_note_id' => $creditNote->id,
            'entry_type' => CreditNoteLedgerType::Usage->value,
            'debit_amount' => 40000,
            'balance_after' => 60000,
        ]);

        $creditNote->refresh();
        $this->assertSame(CreditNoteStatus::Partial, $creditNote->status);
        $this->assertSame(60000.0, round((float) CreditNoteLedger::query()->where('credit_note_id', $creditNote->id)->sum(DB::raw('credit_amount - debit_amount')), 2));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), [
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'purchase_date' => '2026-07-09',
                'invoice_date' => '2026-07-09',
                'payment_method' => 'credit',
                'credit_note_usage_mode' => 'all',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 3,
                    'unit_price' => 20000,
                    'discount_percent' => 0,
                    'batch_number' => 'B-CN-002',
                    'expired_at' => '2027-07-09',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.credit_note_amount', '60000.00');

        $creditNote->refresh();
        $this->assertSame(CreditNoteStatus::Used, $creditNote->status);
        $this->assertSame(0.0, round((float) CreditNoteLedger::query()->where('credit_note_id', $creditNote->id)->sum(DB::raw('credit_amount - debit_amount')), 2));
    }

    public function test_credit_note_cancel_voids_remaining_balance_and_financial_registration(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 80000);
        $creditNote = $this->registerCreditNote($actor, $returnOrder, 80000, 'VOID');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.cancel', $creditNote), [
                'cancel_reason' => 'Dokumen supplier dibatalkan.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', CreditNoteStatus::Cancelled->value)
            ->assertJsonPath('data.balance', 0);

        $this->assertDatabaseHas('credit_note_ledgers', [
            'credit_note_id' => $creditNote->id,
            'entry_type' => CreditNoteLedgerType::Cancelled->value,
            'debit_amount' => 80000,
            'balance_after' => 0,
        ]);
        $this->assertDatabaseHas('financial_records', [
            'reference_type' => CreditNote::class,
            'reference_id' => $creditNote->id,
            'transaction_type' => FinancialRecordType::CreditNoteRegistered->value,
            'status' => FinancialRecordStatus::Voided->value,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'credit-note.cancelled',
            'auditable_type' => CreditNote::class,
            'auditable_id' => $creditNote->id,
        ]);
        $this->assertDatabaseHas('return_orders', [
            'id' => $returnOrder->id,
            'status' => ReturnOrderStatus::CreditNoteRegistered->value,
            'outstanding_credit_amount' => 0,
            'credit_balance_amount' => 0,
            'credit_settlement_status' => CreditNoteStatus::Cancelled->value,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'return.credit_note_cancelled',
            'auditable_type' => ReturnOrder::class,
            'auditable_id' => $returnOrder->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.cancel', $creditNote->refresh()), [
                'cancel_reason' => 'Replay tidak boleh membuat debit baru.',
            ])
            ->assertOk();

        $this->assertSame(1, CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->where('entry_type', CreditNoteLedgerType::Cancelled->value)
            ->count());
        $this->assertSame(1, AuditLog::query()
            ->where('event', 'return.credit_note_cancelled')
            ->where('auditable_type', ReturnOrder::class)
            ->where('auditable_id', $returnOrder->id)
            ->count());
    }

    public function test_credit_note_dashboard_export_and_expiration_workflow(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 50000);
        $creditNote = $this->registerCreditNote($actor, $returnOrder, 50000, '2026-07-01');
        $creditNote->forceFill(['expired_at' => now()->subDay()->toDateString()])->save();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('credit-notes.dashboard', ['branch_id' => $branch->id]))
            ->assertOk()
            ->assertJsonStructure(['data' => ['cards', 'top_suppliers', 'reminders']])
            ->assertJsonPath('data.cards.total_credit_balance', 50000)
            ->assertJsonPath('data.cards.active_credit_notes', 1)
            ->assertJsonPath('data.cards.expired_credit_notes', 0)
            ->assertJsonPath('data.cards.waiting_credit_note', 0);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.expire'))
            ->assertOk()
            ->assertJsonPath('expired_count', 1);

        $creditNote->refresh();
        $this->assertSame(CreditNoteStatus::Expired, $creditNote->status);
        $this->assertDatabaseHas('credit_note_ledgers', [
            'credit_note_id' => $creditNote->id,
            'entry_type' => CreditNoteLedgerType::Expired->value,
            'debit_amount' => 50000,
            'balance_after' => 0,
        ]);

        $excelResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('credit-notes.export.excel'))
            ->assertOk();
        $this->assertSame(ImportExportService::EXCEL_MIME_TYPE, $excelResponse->headers->get('content-type'));
        $this->assertStringStartsWith("PK\x03\x04", $excelResponse->streamedContent());

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('credit-notes.export.pdf'))
            ->assertOk();
        $this->assertSame('application/pdf', $pdfResponse->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdfResponse->getContent()));
    }

    public function test_credit_note_datatable_supports_supplier_search_order_and_summary(): void
    {
        $actor = $this->superAdmin();
        [$branch, $supplier] = $this->branchAndSupplier();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 75000);
        $this->registerCreditNote($actor, $returnOrder, 75000, 'DT');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('credit-notes.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'search' => ['value' => $supplier->name],
                'order' => [['column' => 1, 'dir' => 'asc']],
                'columns' => [
                    ['data' => 'credit_note_number'],
                    ['data' => 'supplier_name'],
                    ['data' => 'return_number'],
                    ['data' => 'purchase_number'],
                    ['data' => 'invoice_reference'],
                    ['data' => 'issued_date_label'],
                    ['data' => 'expired_at_label'],
                    ['data' => 'initial_amount_label'],
                    ['data' => 'balance_label'],
                    ['data' => 'status_label'],
                    ['data' => null],
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('draw', 1)
            ->assertJsonPath('data.0.supplier_name', $supplier->name)
            ->assertJsonPath('summary.total_notes', 1)
            ->assertJsonPath('summary.outstanding_balance', 75000);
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
     * @return array{0: Branch, 1: Supplier}
     */
    private function branchAndSupplier(): array
    {
        return [
            Branch::factory()->create(),
            Supplier::factory()->create(['name' => 'Supplier Credit Note Test']),
        ];
    }

    private function waitingCreditNoteReturn(Branch $branch, Supplier $supplier, float $amount): ReturnOrder
    {
        return ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingCreditNote,
            'return_date' => '2026-07-08',
            'subtotal' => $amount,
            'credit_note_amount' => $amount,
            'credit_note_date' => '2026-07-08',
        ]);
    }

    private function registerCreditNote(User $actor, ReturnOrder $returnOrder, float $amount, string $numberSuffix = '001'): CreditNote
    {
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'credit_note_number' => 'CN-001C-'.$numberSuffix,
                'issued_date' => '2026-07-08',
                'effective_date' => '2026-07-08',
                'credit_note_amount' => $amount,
            ])
            ->assertOk();

        return CreditNote::query()->where('return_order_id', $returnOrder->id)->firstOrFail();
    }
}
