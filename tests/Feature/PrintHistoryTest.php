<?php

namespace Tests\Feature;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Models\Medicine;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use App\Services\Printing\ReceiptService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrintHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_return_note_print_and_reprint_are_recorded_in_document_print_history(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $medicine = Medicine::factory()->create(['name' => 'Print History Customer Return']);
        $exchangeSale = Sale::factory()->create();
        $returnOrder = ReturnOrder::factory()->create([
            'return_number' => 'RT-PRINT-HISTORY-CR',
            'type' => ReturnOrderType::Sale,
            'exchange_sale_id' => $exchangeSale->id,
            'return_date' => '2026-07-10',
            'status' => ReturnOrderStatus::Completed,
            'subtotal' => 15000,
            'return_amount' => 15000,
            'approved_by' => $user->id,
            'approved_at' => now(),
            'completed_by' => $user->id,
            'completed_at' => now(),
            'approval_snapshot' => ['approval_locked' => true],
            'inspection_status' => 'inspection_completed',
            'inspection_started_at' => now()->subMinutes(10),
            'inspection_completed_at' => now()->subMinutes(5),
            'inspection_notes' => 'Barang selesai diperiksa.',
            'inspected_by' => $user->id,
            'inventory_posted_by' => $user->id,
            'inventory_posted_at' => now(),
            'disposition_summary' => ['layak_jual' => 1, 'karantina' => 0, 'musnah' => 0, 'total_items' => 1],
            'settlement_status' => 'balanced',
            'settlement_snapshot' => ['settlement_status' => 'balanced'],
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => $medicine->id,
            'quantity' => 1,
            'unit_price' => 15000,
            'line_total' => 15000,
            'reason' => 'Uji print history.',
            'inspection_result' => 'LAYAK_JUAL',
            'disposition' => 'returned_to_stock',
            'inspection_note' => 'Barang layak jual.',
            'inventory_posted_at' => now(),
            'inventory_posted_by' => $user->id,
        ]);
        $inspectionRegistry = DocumentRegistry::query()->create([
            'branch_id' => $returnOrder->branch_id,
            'document_number' => 'RT-PRINT-HISTORY-CR-INSPECTION',
            'document_type' => 'returns.customer-return-inspection',
            'source_module' => 'returns',
            'source_type' => ReturnOrder::class,
            'source_id' => $returnOrder->id,
            'source_key' => ReturnOrder::class.':'.$returnOrder->id,
            'source_number' => $returnOrder->return_number,
            'version' => 1,
            'generated_by' => $user->id,
            'generated_at' => now(),
            'published_at' => now(),
            'status' => 'published',
            'storage_disk' => 'local',
            'storage_path' => 'documents/customer-return-inspection/RT-PRINT-HISTORY-CR.pdf',
            'content_hash' => hash('sha256', 'RT-PRINT-HISTORY-CR-inspection'),
        ]);
        $returnOrder->forceFill([
            'inspection_snapshot' => ['document_registry_id' => $inspectionRegistry->id],
        ])->save();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.activity', [
                'type' => ReceiptService::CUSTOMER_RETURN_NOTE,
                'id' => $returnOrder->id,
            ]), [
                'printer' => 'browser',
                'status' => 'success',
                'copy_count' => 3,
                'message' => 'Printed.',
            ])
            ->assertOk();

        $registry = DocumentRegistry::query()
            ->where('document_type', ReceiptService::CUSTOMER_RETURN_NOTE)
            ->firstOrFail();

        $this->assertSame(3, $registry->print_count);
        $this->assertNotNull($registry->last_printed_at);
        $this->assertDatabaseHas('document_print_histories', [
            'document_registry_id' => $registry->id,
            'printed_by' => $user->id,
            'action' => 'print',
            'status' => 'success',
            'copy_count' => 3,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('prints.reprint', [
                'type' => ReceiptService::CUSTOMER_RETURN_NOTE,
                'id' => $returnOrder->id,
            ]))
            ->assertOk();

        $this->assertSame(2, DocumentPrintHistory::query()->where('document_registry_id', $registry->id)->count());
        $this->assertDatabaseHas('document_print_histories', [
            'document_registry_id' => $registry->id,
            'printed_by' => $user->id,
            'action' => 'reprint',
            'status' => 'reprint',
        ]);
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
