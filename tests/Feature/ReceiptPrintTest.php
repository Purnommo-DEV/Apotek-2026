<?php

namespace Tests\Feature;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Models\DocumentSignature;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\Printing\ReceiptService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_sale_receipt_preview_pdf_and_reprint_use_print_engine(): void
    {
        $user = $this->superAdmin();
        $sale = Sale::factory()->create([
            'sale_number' => 'SL-PRINT-001',
            'payment_method' => SalePaymentMethod::Mixed,
            'subtotal' => 75000,
            'discount_total' => 7500,
            'grand_total' => 67500,
            'paid_amount' => 67500,
        ]);
        $medicine = Medicine::factory()->create(['name' => 'Paracetamol 500 mg']);
        $firstStock = MedicineStock::factory()->create([
            'branch_id' => $sale->branch_id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'FEFO-007',
            'expired_at' => now()->addDays(7)->toDateString(),
        ]);
        $secondStock = MedicineStock::factory()->create([
            'branch_id' => $sale->branch_id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'FEFO-180',
            'expired_at' => now()->addDays(180)->toDateString(),
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'medicine_stock_id' => $firstStock->id,
            'batch_number' => $firstStock->batch_number,
            'expired_at' => $firstStock->expired_at,
            'quantity' => 10,
            'unit_price' => 5000,
            'discount_amount' => 5000,
            'line_total' => 45000,
            'notes' => 'Item cerita operasional REAL-UAT.',
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'medicine_stock_id' => $secondStock->id,
            'batch_number' => $secondStock->batch_number,
            'expired_at' => $secondStock->expired_at,
            'quantity' => 5,
            'unit_price' => 5000,
            'discount_amount' => 2500,
            'line_total' => 22500,
            'notes' => 'Item cerita operasional REAL-UAT.',
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Cash,
            'amount' => 50000,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Qris,
            'amount' => 17500,
            'reference_number' => 'QR-001',
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id, 'copy_count' => 2]))
            ->assertOk()
            ->assertSee('SL-PRINT-001')
            ->assertSee('Paracetamol 500 mg')
            ->assertSee('QR Faktur')
            ->assertDontSee('Barcode Faktur')
            ->assertDontSee('receipt-barcode', false)
            ->assertSee('receipt-item-title', false)
            ->assertSee('receipt-qr-footer', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee('data-print-document', false)
            ->assertSee('data-printer-status', false)
            ->assertSee('data-print-copy-count', false)
            ->assertSee('data-reprint-modal', false)
            ->assertSee('size: 80mm ', false)
            ->assertDontSee('app-shell')
            ->assertDontSee('app-sidebar')
            ->assertDontSee('app-topbar');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.html', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk()
            ->assertSee('receipt-print-root')
            ->assertSee('SL-PRINT-001');

        $pdfResponse = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.pdf', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', (string) $pdfResponse->getContent()));

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.reprint', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk()
            ->assertJsonPath('message', 'Cetak ulang dicatat pada audit trail.');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'print.reprint',
            'module' => 'printing',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.activity', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]), [
                'printer' => 'browser',
                'status' => 'success',
                'copy_count' => 2,
                'message' => 'Browser print selesai.',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Aktivitas print dicatat.');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'print.success',
            'module' => 'printing',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('prints.status', ['printer' => 'browser']))
            ->assertOk()
            ->assertJsonPath('data.status', 'connected');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('prints.status', ['printer' => 'network']))
            ->assertOk()
            ->assertJsonPath('data.status', 'offline');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.network', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]), [
                'copy_count' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'offline');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'print.failed',
            'module' => 'printing',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    public function test_long_sale_receipt_pdf_renders_without_error(): void
    {
        $user = $this->superAdmin();
        $longName = 'Obat racikan premium dengan nama sangat panjang untuk uji wrap kanan kiri dan stabilitas kolom nominal tanpa clipping';
        $longNote = 'Catatan item sangat panjang untuk menguji overflow, wrapping, pemisahan halaman, dan memastikan footer tidak menimpa daftar item pada receipt thermal.';
        $sale = Sale::factory()->create([
            'sale_number' => 'SL-LONG-PDF-001',
            'paid_amount' => 1312500,
        ]);

        for ($i = 1; $i <= 105; $i++) {
            $medicine = Medicine::factory()->create(['name' => $longName.' '.$i]);
            SaleItem::factory()->create([
                'sale_id' => $sale->id,
                'medicine_id' => $medicine->id,
                'quantity' => 1,
                'unit_price' => 12500,
                'line_total' => 12500,
                'notes' => $longNote,
            ]);
        }

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.html', [
                'type' => ReceiptService::SALES_RECEIPT,
                'id' => $sale->id,
            ]))
            ->assertOk()
            ->assertSee('receipt-item-title', false)
            ->assertSee('receipt-line-value', false)
            ->assertSee('overflow-wrap: anywhere', false)
            ->assertSee($longName.' 1')
            ->assertDontSee('Barcode Faktur')
            ->assertDontSee('receipt-barcode', false);

        $response = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.pdf', [
                'type' => ReceiptService::SALES_RECEIPT,
                'id' => $sale->id,
            ]));

        $response->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertGreaterThan(1000, strlen((string) $response->getContent()));
    }

    public function test_prescription_label_preview_renders_prescription_label(): void
    {
        $user = $this->superAdmin();
        $prescription = Prescription::factory()->create([
            'prescription_number' => 'RX-LABEL-001',
        ]);
        $medicine = Medicine::factory()->create(['name' => 'Amoxicillin 500 mg']);
        PrescriptionItem::factory()->create([
            'prescription_id' => $prescription->id,
            'medicine_id' => $medicine->id,
            'dose' => '500 mg',
            'usage_rule' => '3x sehari sesudah makan',
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::PRESCRIPTION_LABEL, 'id' => $prescription->id]))
            ->assertOk()
            ->assertSee('Label Resep')
            ->assertSee('RX-LABEL-001')
            ->assertSee('Amoxicillin 500 mg')
            ->assertSee('3x sehari sesudah makan');
    }

    public function test_customer_return_documents_use_dms_numbering_signatures_registry_print_history_and_audit(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $cashier = User::factory()->create(['name' => 'Kasir Lina']);
        $pharmacist = User::factory()->create(['name' => 'Apt Rina']);
        $owner = User::factory()->create(['name' => 'Owner Budi']);
        $patient = Patient::factory()->create(['name' => 'Customer Satu']);
        $sourceSale = Sale::factory()->create([
            'sale_number' => 'INV-CRN-001',
            'patient_id' => $patient->id,
            'cashier_id' => $cashier->id,
            'subtotal' => 20000,
            'grand_total' => 20000,
            'paid_amount' => 20000,
        ]);
        $exchangeSale = Sale::factory()->create([
            'sale_number' => 'INV-EXN-001',
            'branch_id' => $sourceSale->branch_id,
            'patient_id' => $patient->id,
            'cashier_id' => $cashier->id,
            'subtotal' => 30000,
            'grand_total' => 30000,
            'paid_amount' => 30000,
        ]);
        $returnMedicine = Medicine::factory()->create(['name' => 'Obat Return BA-CR-005']);
        $exchangeMedicine = Medicine::factory()->create(['name' => 'Obat Exchange BA-CR-005']);
        $returnStock = MedicineStock::factory()->create([
            'branch_id' => $sourceSale->branch_id,
            'medicine_id' => $returnMedicine->id,
            'batch_number' => 'BATCH-CRN',
            'expired_at' => '2026-12-31',
        ]);
        $exchangeStock = MedicineStock::factory()->create([
            'branch_id' => $sourceSale->branch_id,
            'medicine_id' => $exchangeMedicine->id,
            'batch_number' => 'BATCH-EXN',
            'expired_at' => '2027-01-31',
        ]);
        $sourceItem = SaleItem::factory()->create([
            'sale_id' => $sourceSale->id,
            'medicine_id' => $returnMedicine->id,
            'medicine_stock_id' => $returnStock->id,
            'quantity' => 2,
            'unit_price' => 10000,
            'line_total' => 20000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $exchangeSale->id,
            'medicine_id' => $exchangeMedicine->id,
            'medicine_stock_id' => $exchangeStock->id,
            'quantity' => 1,
            'unit_price' => 30000,
            'line_total' => 30000,
            'notes' => 'Barang pengganti',
        ]);
        DocumentSignature::query()->create([
            'user_id' => $pharmacist->id,
            'name' => 'Apt Rina',
            'role_label' => 'Apoteker',
            'is_active' => true,
        ]);
        DocumentSignature::query()->create([
            'user_id' => $owner->id,
            'name' => 'Owner Budi',
            'role_label' => 'Owner',
            'is_active' => true,
        ]);

        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $sourceSale->branch_id,
            'sale_id' => $sourceSale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'patient_id' => $patient->id,
            'created_by' => $cashier->id,
            'submitted_by' => $cashier->id,
            'approved_by' => $owner->id,
            'pharmacist_approved_by' => $pharmacist->id,
            'owner_approved_by' => $owner->id,
            'inspected_by' => $pharmacist->id,
            'inventory_posted_by' => $pharmacist->id,
            'return_number' => 'RT-CRN-005',
            'type' => ReturnOrderType::Sale,
            'return_date' => '2026-07-10',
            'subtotal' => 20000,
            'return_amount' => 20000,
            'exchange_amount' => 30000,
            'difference_amount' => 10000,
            'difference_type' => 'MORE_EXPENSIVE',
            'settlement_status' => 'completed',
            'settled_at' => now(),
            'settlement_notes' => 'Selisih dibayar customer.',
            'settlement_snapshot' => ['settlement_status' => 'completed'],
            'status' => ReturnOrderStatus::Completed,
            'submitted_at' => now()->subHours(3),
            'approved_at' => now()->subHours(2),
            'pharmacist_approved_at' => now()->subHours(2),
            'owner_approved_at' => now()->subHour(),
            'completed_at' => now()->subMinutes(20),
            'completed_by' => $pharmacist->id,
            'approval_snapshot' => ['approval_locked' => true],
            'inspection_status' => 'inspection_completed',
            'inspection_started_at' => now()->subMinutes(50),
            'inspection_completed_at' => now()->subMinutes(30),
            'inventory_posted_at' => now()->subMinutes(25),
            'inspection_notes' => 'Barang layak jual.',
            'disposition_summary' => ['layak_jual' => 2, 'karantina' => 0, 'musnah' => 0, 'total_items' => 1],
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'sale_item_id' => $sourceItem->id,
            'medicine_id' => $returnMedicine->id,
            'medicine_stock_id' => $returnStock->id,
            'quantity' => 2,
            'unit_price' => 10000,
            'line_total' => 20000,
            'reason_code' => 'DAMAGED_PACKAGING',
            'reason' => 'Kemasan rusak',
            'inspection_result' => 'LAYAK_JUAL',
            'disposition' => 'returned_to_stock',
            'inspection_note' => 'Segel masih baik.',
            'inventory_posted_at' => now()->subMinutes(25),
            'inventory_posted_by' => $pharmacist->id,
        ]);
        $inspectionRegistry = DocumentRegistry::query()->create([
            'branch_id' => $returnOrder->branch_id,
            'document_number' => 'RT-CRN-005-INSPECTION',
            'document_type' => 'returns.customer-return-inspection',
            'source_module' => 'returns',
            'source_type' => ReturnOrder::class,
            'source_id' => $returnOrder->id,
            'source_key' => ReturnOrder::class.':'.$returnOrder->id,
            'source_number' => $returnOrder->return_number,
            'version' => 1,
            'generated_by' => $pharmacist->id,
            'generated_at' => now()->subMinutes(25),
            'published_at' => now()->subMinutes(25),
            'status' => 'published',
            'storage_disk' => 'local',
            'storage_path' => 'documents/customer-return-inspection/RT-CRN-005.pdf',
            'content_hash' => hash('sha256', 'RT-CRN-005-inspection'),
            'metadata' => ['inspection_status' => 'inspection_completed'],
        ]);
        $returnOrder->forceFill([
            'inspection_snapshot' => [
                'document_registry_id' => $inspectionRegistry->id,
            ],
        ])->save();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::CUSTOMER_RETURN_NOTE, 'id' => $returnOrder->id]))
            ->assertOk()
            ->assertSee('Customer Return Note')
            ->assertSee('INV-CRN-001')
            ->assertSee('Obat Return BA-CR-005')
            ->assertSee('Kemasan rusak')
            ->assertSee('Approval')
            ->assertSee('Inspection')
            ->assertSee('Signature')
            ->assertSee('Customer Satu')
            ->assertSee('Apt Rina')
            ->assertSee('Owner Budi');

        $returnOrder->refresh();
        $this->assertStringStartsWith('CRN/', (string) $returnOrder->customer_return_note_number);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::EXCHANGE_SETTLEMENT_NOTE, 'id' => $returnOrder->id]))
            ->assertOk()
            ->assertSee('Exchange Settlement Note')
            ->assertSee('Paid Difference')
            ->assertSee('INV-EXN-001')
            ->assertSee('Obat Exchange BA-CR-005');

        $returnOrder->refresh();
        $this->assertStringStartsWith('ESN/', (string) $returnOrder->exchange_settlement_note_number);

        $registry = DocumentRegistry::query()
            ->where('document_type', ReceiptService::CUSTOMER_RETURN_NOTE)
            ->firstOrFail();
        $this->assertSame($returnOrder->customer_return_note_number, $registry->document_number);
        $this->assertSame(ReturnOrder::class, $registry->source_type);
        $this->assertSame($returnOrder->id, $registry->source_id);
        $this->assertSame(ReceiptService::CUSTOMER_RETURN_NOTE, $registry->metadata['managed_template_document_type']);
        Storage::disk('local')->assertExists($registry->storage_path);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.pdf', ['type' => ReceiptService::CUSTOMER_RETURN_NOTE, 'id' => $returnOrder->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.activity', ['type' => ReceiptService::CUSTOMER_RETURN_NOTE, 'id' => $returnOrder->id]), [
                'printer' => 'browser',
                'status' => 'success',
                'copy_count' => 2,
                'message' => 'Customer Return printed.',
            ])
            ->assertOk();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.reprint', ['type' => ReceiptService::CUSTOMER_RETURN_NOTE, 'id' => $returnOrder->id]))
            ->assertOk();

        $registry->refresh();
        $this->assertSame(2, $registry->print_count);
        $this->assertDatabaseHas('document_print_histories', [
            'document_registry_id' => $registry->id,
            'printed_by' => $user->id,
            'action' => 'print',
            'status' => 'success',
            'copy_count' => 2,
        ]);
        $this->assertDatabaseHas('document_print_histories', [
            'document_registry_id' => $registry->id,
            'printed_by' => $user->id,
            'action' => 'reprint',
            'status' => 'reprint',
        ]);
        $this->assertSame(2, DocumentPrintHistory::query()->where('document_registry_id', $registry->id)->count());

        foreach ([
            'return.customer_document_generated',
            'return.customer_document_previewed',
            'return.customer_document_exported_pdf',
            'return.customer_document_printed',
            'return.customer_document_reprinted',
        ] as $event) {
            $this->assertDatabaseHas('audit_logs', [
                'event' => $event,
                'module' => 'returns',
                'auditable_type' => ReturnOrder::class,
                'auditable_id' => $returnOrder->id,
            ]);
        }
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
