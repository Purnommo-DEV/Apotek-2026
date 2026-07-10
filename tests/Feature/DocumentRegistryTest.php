<?php

namespace Tests\Feature;

use App\Enums\DocumentRegistryStatus;
use App\Enums\SalePaymentMethod;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Models\Medicine;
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

class DocumentRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_print_preview_registers_document_metadata_and_pdf_storage(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $sale = $this->saleWithItem('SL-DMS-001', 'DMS Paracetamol 500 mg');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', [
                'type' => ReceiptService::SALES_RECEIPT,
                'id' => $sale->id,
                'template' => 'thermal-80',
            ]))
            ->assertOk()
            ->assertSee('SL-DMS-001');

        $registry = DocumentRegistry::query()->firstOrFail();

        $this->assertSame('SL-DMS-001', $registry->document_number);
        $this->assertSame(ReceiptService::SALES_RECEIPT, $registry->document_type);
        $this->assertSame('sales', $registry->source_module);
        $this->assertSame(Sale::class, $registry->source_type);
        $this->assertSame($sale->id, $registry->source_id);
        $this->assertSame(Sale::class.':'.$sale->id, $registry->source_key);
        $this->assertSame(1, $registry->version);
        $this->assertSame(DocumentRegistryStatus::Published, $registry->status);
        $this->assertSame($user->id, $registry->generated_by);
        $this->assertNotEmpty($registry->content_hash);
        $this->assertNotEmpty($registry->storage_path);
        $this->assertArrayHasKey('note', $registry->metadata);
        $this->assertArrayNotHasKey('items', $registry->metadata);
        $this->assertArrayNotHasKey('totals', $registry->metadata);
        Storage::disk('local')->assertExists($registry->storage_path);

        $this->assertDatabaseHas('document_types', [
            'code' => ReceiptService::SALES_RECEIPT,
            'source_module' => 'sales',
            'print_type' => ReceiptService::SALES_RECEIPT,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.html', [
                'type' => ReceiptService::SALES_RECEIPT,
                'id' => $sale->id,
                'template' => 'thermal-80',
            ]))
            ->assertOk();

        $this->assertSame(1, DocumentRegistry::query()->count());

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('documents.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.cards.total_documents', 1)
            ->assertJsonPath('data.cards.published_documents', 1)
            ->assertJsonPath('data.cards.missing_storage', 0);
    }

    public function test_document_registry_creates_new_immutable_version_when_source_output_changes(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $sale = $this->saleWithItem('SL-DMS-002', 'DMS Vitamin C');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk();

        $first = DocumentRegistry::query()->firstOrFail();

        $sale->items()->firstOrFail()->update([
            'quantity' => 3,
            'line_total' => 37500,
        ]);
        $sale->update([
            'subtotal' => 37500,
            'grand_total' => 37500,
            'paid_amount' => 37500,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk();

        $this->assertSame(2, DocumentRegistry::query()->count());

        $first->refresh();
        $latest = DocumentRegistry::query()->latest('version')->firstOrFail();

        $this->assertSame(1, $first->version);
        $this->assertSame(DocumentRegistryStatus::Archived, $first->status);
        $this->assertSame(2, $latest->version);
        $this->assertSame(DocumentRegistryStatus::Published, $latest->status);
        $this->assertNotSame($first->content_hash, $latest->content_hash);
        $this->assertNotSame($first->storage_path, $latest->storage_path);
        Storage::disk('local')->assertExists($first->storage_path);
        Storage::disk('local')->assertExists($latest->storage_path);
    }

    public function test_print_activity_updates_registry_print_count_and_history(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $sale = $this->saleWithItem('SL-DMS-003', 'DMS Amoxicillin');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.activity', [
                'type' => ReceiptService::SALES_RECEIPT,
                'id' => $sale->id,
            ]), [
                'printer' => 'browser',
                'template' => 'thermal-80',
                'status' => 'success',
                'copy_count' => 2,
                'message' => 'Browser print selesai.',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Aktivitas print dicatat.');

        $registry = DocumentRegistry::query()->firstOrFail();
        $history = DocumentPrintHistory::query()->firstOrFail();

        $this->assertSame(2, $registry->print_count);
        $this->assertNotNull($registry->last_printed_at);
        $this->assertSame($registry->id, $history->document_registry_id);
        $this->assertSame($user->id, $history->printed_by);
        $this->assertSame('print', $history->action);
        $this->assertSame('success', $history->status);
        $this->assertSame('browser', $history->printer);
        $this->assertSame(2, $history->copy_count);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'document.print_activity',
            'module' => 'documents',
            'auditable_type' => DocumentRegistry::class,
            'auditable_id' => $registry->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('documents.show', $registry))
            ->assertOk()
            ->assertJsonPath('data.print_count', 2)
            ->assertJsonPath('data.print_histories.0.copy_count', 2);
    }

    public function test_document_search_and_download_use_document_registry_storage_path(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $sale = $this->saleWithItem('SL-DMS-004', 'DMS Cetirizine');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $sale->id]))
            ->assertOk();

        $registry = DocumentRegistry::query()->firstOrFail();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('documents.datatable', [
                'search' => ['value' => 'SL-DMS-004'],
            ]))
            ->assertOk()
            ->assertJsonFragment(['document_number' => 'SL-DMS-004']);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('documents.download', $registry))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    private function saleWithItem(string $number, string $medicineName): Sale
    {
        $sale = Sale::factory()->create([
            'sale_number' => $number,
            'payment_method' => SalePaymentMethod::Cash,
            'subtotal' => 25000,
            'grand_total' => 25000,
            'paid_amount' => 25000,
        ]);
        $medicine = Medicine::factory()->create(['name' => $medicineName]);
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
            'amount' => 25000,
        ]);

        return $sale;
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
