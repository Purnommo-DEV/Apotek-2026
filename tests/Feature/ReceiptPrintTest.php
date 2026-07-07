<?php

namespace Tests\Feature;

use App\Enums\SalePaymentMethod;
use App\Models\AuditLog;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use App\Services\Printing\ReceiptService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_receipt_preview_pdf_and_reprint_use_print_engine(): void
    {
        $user = $this->superAdmin();
        $sale = Sale::factory()->create([
            'sale_number' => 'SL-PRINT-001',
            'payment_method' => SalePaymentMethod::Mixed,
            'paid_amount' => 25000,
        ]);
        $medicine = Medicine::factory()->create(['name' => 'Paracetamol 500 mg']);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'unit_price' => 12500,
            'line_total' => 25000,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Cash,
            'amount' => 15000,
        ]);
        SalePayment::query()->create([
            'sale_id' => $sale->id,
            'payment_method' => SalePaymentMethod::Qris,
            'amount' => 10000,
            'reference_number' => 'QR-001',
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id, 'copy_count' => 2]))
            ->assertOk()
            ->assertSee('SL-PRINT-001')
            ->assertSee('Paracetamol 500 mg')
            ->assertSee('QR Invoice')
            ->assertDontSee('Barcode Invoice')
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
            ->assertDontSee('Barcode Invoice')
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

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
