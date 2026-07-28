<?php

declare(strict_types=1);

use App\Enums\MedicineStatus;
use App\Enums\OpeningStockSource;
use App\Enums\ProductType;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\DosageForm;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\OpeningStock;
use App\Models\Pharmacist;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\Foundation\InventoryEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);
ini_set('memory_limit', '1536M');

final class RealOperationalUatHarness extends Tests\TestCase
{
    /** @var list<array<string, mixed>> */
    private array $scenarios = [];

    /** @var list<array<string, mixed>> */
    private array $assertions = [];

    private string $csrfToken;

    public function bootHarness(): void
    {
        $this->setUp();
        DB::disableQueryLog();
        $this->csrfToken = Str::random(40);
    }

    public function scenario(
        string $id,
        string $description,
        ?User $actor,
        string $method,
        string $routeName,
        array $routeParameters = [],
        array $payload = [],
        array $expectedStatuses = [200]
    ): TestResponse {
        $startedAt = microtime(true);
        if ($actor === null) {
            $this->app['auth']->guard()->logout();
        } else {
            $this->actingAs($actor);
        }

        $this->withSession([
            '_token' => $this->csrfToken,
            'auth_last_activity' => now()->timestamp,
        ])->withHeader('X-CSRF-TOKEN', $this->csrfToken);

        if (strtoupper($method) !== 'GET') {
            $payload = ['_token' => $this->csrfToken, ...$payload];
        }

        $response = match (strtoupper($method)) {
            'GET' => $this->getJson(route($routeName, $routeParameters)),
            'POST' => $this->postJson(route($routeName, $routeParameters), $payload),
            'PUT' => $this->putJson(route($routeName, $routeParameters), $payload),
            'PATCH' => $this->patchJson(route($routeName, $routeParameters), $payload),
            'DELETE' => $this->deleteJson(route($routeName, $routeParameters), $payload),
            default => throw new InvalidArgumentException("HTTP method {$method} tidak didukung."),
        };

        $status = $response->getStatusCode();
        $passed = in_array($status, $expectedStatuses, true);
        $isJson = str_contains(strtolower((string) $response->headers->get('Content-Type')), 'json');
        $this->scenarios[] = [
            'id' => $id,
            'description' => $description,
            'actor' => $actor?->email ?? 'guest',
            'method' => strtoupper($method),
            'route' => $routeName,
            'status' => $status,
            'expected' => $expectedStatuses,
            'passed' => $passed,
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            'message' => $isJson ? $response->json('message') : null,
            'errors' => $passed || ! $isJson ? null : $response->json('errors'),
        ];

        if (! $passed) {
            throw new RuntimeException(sprintf(
                '%s gagal: HTTP %d, expected %s, body %s',
                $id,
                $status,
                implode('/', $expectedStatuses),
                $response->getContent()
            ));
        }

        return $response;
    }

    public function verify(string $id, bool $condition, string $description, mixed $evidence = null): void
    {
        $this->assertions[] = [
            'id' => $id,
            'description' => $description,
            'passed' => $condition,
            'evidence' => $evidence,
        ];

        if (! $condition) {
            throw new RuntimeException("Assertion {$id} gagal: {$description}");
        }
    }

    /** @return list<array<string, mixed>> */
    public function scenarios(): array
    {
        return $this->scenarios;
    }

    /** @return list<array<string, mixed>> */
    public function assertions(): array
    {
        return $this->assertions;
    }
}

$harness = new RealOperationalUatHarness('runTest');
$harness->bootHarness();
$evidencePath = storage_path('evidence/ERP-V21-008_real_uat_story.json');
$attemptOnePath = storage_path('evidence/ERP-V21-008_real_uat_story_attempt_1.json');
if (File::exists($evidencePath) && ! File::exists($attemptOnePath)) {
    $previousEvidence = json_decode((string) File::get($evidencePath), true);
    if (is_array($previousEvidence) && ($previousEvidence['status'] ?? null) === 'FAIL') {
        File::copy($evidencePath, $attemptOnePath);
    }
}
$startedAt = microtime(true);
$settingsBefore = SystemSetting::query()
    ->whereIn('key', [
        'dynamic_pricing_approval_thresholds',
        'dynamic_pricing_near_expiry_tiers',
        'dynamic_pricing_batch_rules',
        'dynamic_pricing_max_discount_percent',
    ])
    ->pluck('value', 'key')
    ->all();
$countsBefore = [
    'sales' => Sale::query()->withoutGlobalScopes()->count(),
    'returns' => ReturnOrder::query()->withoutGlobalScopes()->count(),
    'purchase_requests' => PurchaseRequest::query()->withoutGlobalScopes()->count(),
    'purchase_orders' => PurchaseOrder::query()->withoutGlobalScopes()->count(),
    'goods_receipts' => GoodsReceipt::query()->withoutGlobalScopes()->count(),
    'supplier_invoices' => SupplierInvoice::query()->withoutGlobalScopes()->count(),
    'supplier_payments' => SupplierPayment::query()->withoutGlobalScopes()->count(),
    'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
    'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
    'audit_logs' => AuditLog::query()->withoutGlobalScopes()->count(),
];

try {
    $admin = User::query()->where('email', 'admin.simulasi@apotek.local')->firstOrFail();
    $purchasing = User::query()->where('email', 'purchasing@apotek.local')->firstOrFail();
    $warehouseUser = User::query()->where('email', 'warehouse@apotek.local')->firstOrFail();
    $finance = User::query()->where('email', 'finance@apotek.local')->firstOrFail();
    $cashier = User::query()->where('email', 'cashier@apotek.local')->firstOrFail();
    $supervisor = User::query()->where('email', 'supervisor@apotek.local')->firstOrFail();
    $owner = User::query()->where('email', 'owner@apotek.local')->firstOrFail();
    $pharmacistUser = User::query()->where('email', 'pharmacist@apotek.local')->firstOrFail();
    $branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
    $secondaryBranch = Branch::query()->where('code', 'APT-SDA-01')->firstOrFail();
    $warehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'GDG-SBY-01')->firstOrFail();
    $destinationWarehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'GDG-SDA-01')->firstOrFail();
    $quarantineWarehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'MATRIX-WH-QUAR')->firstOrFail();
    $supplier = Supplier::query()->where('code', 'SUP-ENSEVAL')->firstOrFail();
    $pharmacist = Pharmacist::query()->withoutGlobalScopes()->where('code', 'APT-SIM-001')->firstOrFail();
    $shift = Shift::query()->where('code', 'SHIFT-PAGI-SBY')->firstOrFail();
    $businessDayOffset = 0;
    do {
        $businessDate = now()->addDays($businessDayOffset)->toDateString();
        $businessDayOffset++;
    } while (ShiftSession::query()
        ->where('branch_id', $branch->id)
        ->where('shift_id', $shift->id)
        ->whereDate('shift_date', $businessDate)
        ->exists());

    $personaMap = [
        'Purchasing' => $purchasing->email,
        'Warehouse Staff' => $warehouseUser->email,
        'Warehouse Supervisor' => $supervisor->email,
        'Finance' => $finance->email,
        'Cashier' => $cashier->email,
        'Pharmacist' => $pharmacistUser->email,
        'Store Manager' => $supervisor->email,
        'Owner' => $owner->email,
        'Auditor' => $owner->email,
    ];
    $harness->verify('UAT-PERSONA-001', count(array_unique($personaMap)) === 7, 'Sembilan persona operasional dipetakan ke tujuh akun live tanpa membuat role baru.', $personaMap);

    $category = MedicineCategory::query()->where('code', 'KAT-VIT')->firstOrFail();
    $group = MedicineGroup::query()->where('code', 'GOL-BEBAS')->firstOrFail();
    $dosageForm = DosageForm::query()->where('code', 'TAB')->firstOrFail();
    $unit = MedicineUnit::query()->where('code', 'TBL')->firstOrFail();
    $manufacturer = MedicineManufacturer::query()->where('code', 'SIDO')->firstOrFail();

    $createMedicine = function (string $code, string $barcode, string $name, int $minimumStock) use (
        $harness,
        $admin,
        $category,
        $group,
        $dosageForm,
        $unit,
        $manufacturer
    ): Medicine {
        $medicine = Medicine::query()->where('code', $code)->first();
        if ($medicine instanceof Medicine) {
            return $medicine;
        }

        $harness->scenario('UAT-MASTER-'.$code, "Membuat produk {$name} melalui master produk", $admin, 'POST', 'medicines.store', payload: [
            'code' => $code,
            'barcode' => $barcode,
            'product_type' => ProductType::Vitamin->value,
            'name' => $name,
            'generic_name' => 'Ascorbic Acid',
            'brand' => 'UAT Sentosa',
            'classification' => 'vitamin',
            'description' => 'Produk UAT operasional untuk verifikasi near expired dan FEFO.',
            'medicine_category_id' => $category->id,
            'medicine_group_id' => $group->id,
            'dosage_form_id' => $dosageForm->id,
            'medicine_unit_id' => $unit->id,
            'base_unit_id' => $unit->id,
            'purchase_unit_id' => $unit->id,
            'selling_unit_id' => $unit->id,
            'allow_fraction_sale' => false,
            'medicine_manufacturer_id' => $manufacturer->id,
            'purchase_price' => 3000,
            'manual_cost_reference' => 3000,
            'manual_cost_reference_notes' => 'Acuan biaya UAT dari daftar harga supplier.',
            'selling_price' => 5000,
            'margin_percent' => 66.67,
            'margin_mode' => 'override',
            'tax_class' => TaxClass::NonTaxable->value,
            'rack' => 'UAT-A-01',
            'minimum_stock' => $minimumStock,
            'maximum_stock' => $minimumStock * 5,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
            'status' => MedicineStatus::Active->value,
            'notes' => 'Master khusus UAT nyata, dipertahankan sebagai histori live.',
        ], expectedStatuses: [201]);

        return Medicine::query()->where('code', $code)->firstOrFail();
    };

    $fefoMedicine = $createMedicine('PRD-UAT-FEFO', '8991002999001', 'Vitamin C FEFO UAT', 120);
    $expiryMedicine = $createMedicine('PRD-UAT-EXP', '8991002999002', 'Vitamin C Monitoring ED UAT', 100);

    $openingBatches = [
        [$fefoMedicine, 'OPEN-UAT-FEFO-007', 'UAT-FEFO-007', 10, now()->addDays(7)->toDateString()],
        [$fefoMedicine, 'OPEN-UAT-FEFO-180', 'UAT-FEFO-180', 100, now()->addDays(180)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-090', 'UAT-EXP-090', 5, now()->addDays(90)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-060', 'UAT-EXP-060', 5, now()->addDays(60)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-030', 'UAT-EXP-030', 5, now()->addDays(30)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-015', 'UAT-EXP-015', 5, now()->addDays(15)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-007', 'UAT-EXP-007', 5, now()->addDays(7)->toDateString()],
        [$expiryMedicine, 'OPEN-UAT-EXP-OLD', 'UAT-EXP-OLD', 5, now()->subDay()->toDateString()],
    ];
    foreach ($openingBatches as [$medicine, $openingNumber, $batchNumber, $quantity, $expiredAt]) {
        if (OpeningStock::query()->where('opening_number', $openingNumber)->exists()) {
            continue;
        }
        $harness->scenario('UAT-'.$openingNumber, "Mencatat batch {$batchNumber} pada database live", $warehouseUser, 'POST', 'opening-stocks.store', payload: [
            'opening_number' => $openingNumber,
            'opening_date' => $businessDate,
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'source' => OpeningStockSource::InitialStock->value,
            'batch_number' => $batchNumber,
            'expired_at' => $expiredAt,
            'quantity' => $quantity,
            'acquisition_cost' => 3000,
            'notes' => 'Batch UAT untuk cerita operasional near expired dan FEFO.',
        ], expectedStatuses: [201]);
    }

    $expiryStocks = MedicineStock::query()->withoutGlobalScopes()
        ->where('branch_id', $branch->id)
        ->where('medicine_id', $expiryMedicine->id)
        ->whereIn('batch_number', collect($openingBatches)->pluck(2)->filter(fn ($batch): bool => str_starts_with((string) $batch, 'UAT-EXP-'))->all())
        ->get();
    $harness->verify('UAT-ED-001', $expiryStocks->count() === 6, 'Horizon ED 90/60/30/15/7 hari dan expired tersedia sebagai enam batch terpisah.', $expiryStocks->pluck('expired_at', 'batch_number')->map(fn ($date) => $date?->toDateString()));
    $expiredStock = $expiryStocks->firstWhere('batch_number', 'UAT-EXP-OLD');
    $sellableExpiryIds = app(InventoryEngine::class)->sellableStockQuery($branch->id, $expiryMedicine)->pluck('id');
    $harness->verify('UAT-ED-002', $expiredStock instanceof MedicineStock && ! $sellableExpiryIds->contains($expiredStock->id), 'Batch kedaluwarsa muncul pada monitoring tetapi tidak masuk stok layak jual.', ['expired_stock_id' => $expiredStock?->id]);

    $shiftSession = ShiftSession::query()
        ->where('branch_id', $branch->id)
        ->where('shift_id', $shift->id)
        ->whereDate('shift_date', $businessDate)
        ->first();
    if (! $shiftSession instanceof ShiftSession) {
        $harness->scenario('UAT-SHIFT-OPEN', 'Warehouse supervisor membuka shift operasional UAT', $warehouseUser, 'POST', 'shifts.sessions.store', payload: [
            'branch_id' => $branch->id,
            'shift_id' => $shift->id,
            'user_id' => $cashier->id,
            'pharmacist_id' => $pharmacist->id,
            'shift_date' => $businessDate,
            'opening_notes' => 'Shift operasional REAL-UAT ERP v2.1.',
        ], expectedStatuses: [201]);
        $shiftSession = ShiftSession::query()->where('branch_id', $branch->id)->where('shift_id', $shift->id)->whereDate('shift_date', $businessDate)->firstOrFail();
    }
    $cashSession = CashSession::query()->where('shift_session_id', $shiftSession->id)->first();
    if (! $cashSession instanceof CashSession) {
        $harness->scenario('UAT-CASH-OPEN', 'Kasir membuka kas sebelum transaksi pertama', $cashier, 'POST', 'cash.store', payload: [
            'shift_session_id' => $shiftSession->id,
            'opening_cash' => 500000,
            'opening_notes' => 'Modal kas REAL-UAT Rp500.000.',
        ], expectedStatuses: [201]);
        $cashSession = CashSession::query()->where('shift_session_id', $shiftSession->id)->firstOrFail();
    }

    $saleItem = static fn (Medicine $medicine, float $quantity, float $discount = 0): array => [
        'medicine_id' => $medicine->id,
        'unit_id' => $medicine->medicine_unit_id,
        'quantity' => $quantity,
        'unit_price' => (float) $medicine->selling_price,
        'discount_percent' => $discount,
        'notes' => 'Item cerita operasional REAL-UAT.',
    ];
    $createSale = function (
        string $scenario,
        string $number,
        Medicine $medicine,
        float $quantity,
        float $discount,
        SalePaymentMethod $paymentMethod,
        string $notes
    ) use ($harness, $cashier, $branch, $cashSession, $saleItem, $businessDate): Sale {
        $existing = Sale::query()->where('sale_number', $number)->first();
        if ($existing instanceof Sale) {
            return $existing;
        }
        $items = [$saleItem($medicine, $quantity, $discount)];
        $preview = $harness->scenario($scenario.'-PREVIEW', "Kasir menghitung total {$number}", $cashier, 'POST', 'sales.tax-preview', payload: [
            'items' => [[
                'row_index' => 0,
                'medicine_id' => $medicine->id,
                'quantity' => $quantity,
                'unit_price' => (float) $medicine->selling_price,
                'discount_percent' => $discount,
            ]],
        ]);
        $total = (float) $preview->json('data.grand_total');
        $payload = [
            'idempotency_key' => strtolower($number),
            'branch_id' => $branch->id,
            'patient_id' => null,
            'cash_session_id' => $cashSession->id,
            'sale_number' => $number,
            'sale_date' => $businessDate.' 10:00:00',
            'transaction_type' => 'non_prescription',
            'payment_method' => $paymentMethod->value,
            'paid_amount' => $total,
            'notes' => $notes,
            'items' => $items,
        ];
        $first = $harness->scenario($scenario, $notes, $cashier, 'POST', 'sales.store', payload: $payload, expectedStatuses: [201]);
        $replay = $harness->scenario($scenario.'-REPLAY', 'Double click dengan nomor dokumen sama ditolak aman', $cashier, 'POST', 'sales.store', payload: $payload, expectedStatuses: [422]);
        $harness->verify(
            $scenario.'-DUPLICATE-GUARD',
            Sale::query()->where('sale_number', $number)->count() === 1 && $replay->json('errors.sale_number') !== null,
            'Validasi nomor dokumen mencegah penjualan ganda.',
            ['sale_id' => $first->json('data.id'), 'error' => $replay->json('errors.sale_number')]
        );

        return Sale::query()->where('sale_number', $number)->firstOrFail();
    };

    $fefoSale = $createSale('UAT-SALE-FEFO', 'SL-UAT-FEFO-20260722', $fefoMedicine, 15, 10, SalePaymentMethod::Cash, 'Rabu: customer membeli 15 tablet; batch terdekat harus habis lebih dahulu.');
    $fefoSale->load('items');
    $fefoLines = $fefoSale->items->map(fn ($item): array => ['batch' => $item->batch_number, 'quantity' => (float) $item->quantity])->values()->all();
    $harness->verify('UAT-FEFO-001', $fefoLines === [
        ['batch' => 'UAT-FEFO-007', 'quantity' => 10.0],
        ['batch' => 'UAT-FEFO-180', 'quantity' => 5.0],
    ], 'FEFO membagi qty 15 menjadi batch 7 hari sebanyak 10 dan batch 180 hari sebanyak 5.', $fefoLines);
    $harness->verify('UAT-FEFO-002', (float) $fefoSale->items->sum('discount_amount') > 0, 'Diskon manual tercatat pada item dan total transaksi.', ['discount_total' => (float) $fefoSale->discount_total]);
    $harness->verify('UAT-FEFO-003', FinancialRecord::query()->where('reference_type', Sale::class)->where('reference_id', $fefoSale->id)->exists(), 'Financial recording penjualan FEFO tersedia.');
    $harness->verify('UAT-FEFO-004', AuditLog::query()->where('auditable_type', Sale::class)->where('auditable_id', $fefoSale->id)->exists(), 'Audit trail penjualan FEFO tersedia.');

    $exchangeSale = $createSale('UAT-SALE-EXCHANGE', 'SL-UAT-EXCHANGE-20260722', $fefoMedicine, 1, 0, SalePaymentMethod::Qris, 'Kamis: kasir membuat transaksi pengganti untuk retur parsial.');
    $sourceItem = $fefoSale->items->firstWhere('batch_number', 'UAT-FEFO-007');
    $exchangeItem = $exchangeSale->items()->firstOrFail();
    $reasonCode = (string) (DB::table('return_reasons')->where('code', 'damaged')->where('is_active', true)->value('code')
        ?? DB::table('return_reasons')->where('is_active', true)->orderBy('sort_order')->value('code'));
    $customerReturnBase = [
        'type' => ReturnOrderType::Sale->value,
        'sale_id' => $fefoSale->id,
        'exchange_sale_id' => $exchangeSale->id,
        'return_date' => $businessDate,
        'return_note_number' => 'NR-UAT-CUST-20260722',
        'notes' => 'Kemasan sekunder penyok setelah dibawa customer.',
        'settlement_notes' => 'Selisih harga exchange dijelaskan kepada customer.',
        'document_notes' => 'Invoice dan kondisi fisik diperiksa di depan customer.',
        'customer_checklist' => [
            'invoice' => true,
            'receipt' => true,
            'packaging' => true,
            'seal' => true,
            'box' => true,
            'accessories' => true,
        ],
    ];
    if (ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-CUST-20260722')->doesntExist()) {
        $wrongInvoice = $customerReturnBase;
        $wrongInvoice['return_number'] = 'RT-UAT-WRONG-INVOICE';
        $wrongInvoice['items'] = [[
            'sale_item_id' => $exchangeItem->id,
            'quantity' => 1,
            'reason_code' => $reasonCode,
            'reason' => 'Item berasal dari invoice berbeda.',
        ]];
        $harness->scenario('UAT-RETURN-WRONG-INVOICE', 'Menolak item dari invoice yang berbeda', $warehouseUser, 'POST', 'returns.store', payload: $wrongInvoice, expectedStatuses: [422]);
        $missingChecklist = $customerReturnBase;
        $missingChecklist['return_number'] = 'RT-UAT-CHECKLIST-REJECT';
        $missingChecklist['customer_checklist']['seal'] = false;
        $missingChecklist['items'] = [[
            'sale_item_id' => $sourceItem->id,
            'quantity' => 1,
            'reason_code' => $reasonCode,
            'reason' => 'Segel belum dapat diverifikasi.',
        ]];
        $harness->scenario('UAT-RETURN-CHECKLIST', 'Menolak retur ketika checklist wajib belum lengkap', $warehouseUser, 'POST', 'returns.store', payload: $missingChecklist, expectedStatuses: [422]);
        $validReturn = $customerReturnBase;
        $validReturn['idempotency_key'] = 'uat-customer-return-20260722';
        $validReturn['return_number'] = 'RT-UAT-CUST-20260722';
        $validReturn['items'] = [[
            'sale_item_id' => $sourceItem->id,
            'quantity' => 1,
            'reason_code' => $reasonCode,
            'reason' => 'Kemasan sekunder penyok; segel primer utuh.',
        ]];
        $harness->scenario('UAT-RETURN-CREATE', 'Warehouse membuat retur parsial near-expired dengan exchange', $warehouseUser, 'POST', 'returns.store', payload: $validReturn, expectedStatuses: [201]);
    }
    $customerReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-CUST-20260722')->firstOrFail();
    if ($customerReturn->status->value === 'draft') {
        $harness->scenario('UAT-RETURN-SUBMIT', 'Warehouse mengajukan retur customer', $warehouseUser, 'POST', 'returns.submit', [$customerReturn]);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'waiting_pharmacist_approval') {
        $harness->scenario('UAT-RETURN-SELF-APPROVAL', 'Pembuat retur tidak dapat menyetujui dokumennya sendiri', $warehouseUser, 'POST', 'returns.approve', [$customerReturn], ['approval_notes' => 'Percobaan self approval.'], [403]);
        $harness->scenario('UAT-RETURN-PHARMACIST', 'Apoteker menyetujui retur setelah review batch', $pharmacistUser, 'POST', 'returns.approve', [$customerReturn], ['approval_notes' => 'Retur dapat masuk pemeriksaan fisik.']);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'approved' && in_array($customerReturn->inspection_status, [null, 'waiting_inspection'], true)) {
        $harness->scenario('UAT-RETURN-INSPECTION-START', 'Warehouse memulai inspeksi retur', $warehouseUser, 'POST', 'returns.inspection.start', [$customerReturn], ['inspection_notes' => 'Batch, ED, kemasan, dan segel diperiksa.']);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'approved' && $customerReturn->inspection_status === 'inspection_in_progress') {
        $returnItem = $customerReturn->items()->firstOrFail();
        $harness->scenario('UAT-RETURN-QUARANTINE', 'Produk near-expired dengan kemasan rusak dipindahkan ke karantina', $warehouseUser, 'POST', 'returns.inspection.complete', [$customerReturn], [
            'inspection_notes' => 'Segel primer utuh tetapi kemasan sekunder rusak; karantina dipilih agar tidak dijual.',
            'items' => [[
                'id' => $returnItem->id,
                'inspection_result' => 'KARANTINA',
                'inspection_note' => 'Menunggu keputusan apoteker penanggung jawab.',
                'disposition_warehouse_id' => $quarantineWarehouse->id,
            ]],
        ]);
        $customerReturn->refresh();
    }
    $harness->verify('UAT-RETURN-001', $customerReturn->status->value === 'completed' && $customerReturn->items()->where('disposition', 'quarantined')->exists(), 'Retur parsial selesai dan item berada di karantina.', ['status' => $customerReturn->status->value, 'settlement' => $customerReturn->settlement_status]);
    $harness->verify('UAT-RETURN-002', app(InventoryEngine::class)->sellableStockQuery($branch->id, $fefoMedicine)->where('warehouse_id', $quarantineWarehouse->id)->doesntExist(), 'Stok karantina tidak muncul sebagai stok layak jual.');

    $openedSourceSale = $createSale('UAT-SALE-OPENED', 'SL-UAT-OPENED-20260722', $fefoMedicine, 1, 0, SalePaymentMethod::Transfer, 'Kamis: transaksi yang kemudian diretur penuh karena kemasan primer dibuka.');
    $maskMedicine = Medicine::query()->where('code', 'PRD-MASK')->firstOrFail();
    $openedExchangeSale = $createSale('UAT-SALE-OPENED-EXCHANGE', 'SL-UAT-OPENED-EX-20260722', $maskMedicine, 1, 0, SalePaymentMethod::Cash, 'Kamis: customer memilih produk pengganti yang lebih murah.');
    if (ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-OPENED-20260722')->doesntExist()) {
        $openedItem = $openedSourceSale->items()->firstOrFail();
        $harness->scenario('UAT-RETURN-OPENED-CREATE', 'Membuat retur penuh untuk produk yang sudah dibuka', $warehouseUser, 'POST', 'returns.store', payload: [
            ...$customerReturnBase,
            'idempotency_key' => 'uat-return-opened-20260722',
            'return_number' => 'RT-UAT-OPENED-20260722',
            'sale_id' => $openedSourceSale->id,
            'exchange_sale_id' => $openedExchangeSale->id,
            'return_note_number' => 'NR-UAT-OPENED-20260722',
            'notes' => 'Customer melaporkan kemasan primer telah terbuka.',
            'items' => [[
                'sale_item_id' => $openedItem->id,
                'quantity' => 1,
                'reason_code' => $reasonCode,
                'reason' => 'Kemasan primer terbuka dan tidak layak disimpan kembali.',
            ]],
        ], expectedStatuses: [201]);
    }
    $openedReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-OPENED-20260722')->firstOrFail();
    if ($openedReturn->status->value === 'draft') {
        $harness->scenario('UAT-RETURN-OPENED-SUBMIT', 'Mengajukan retur penuh produk terbuka', $warehouseUser, 'POST', 'returns.submit', [$openedReturn]);
        $openedReturn->refresh();
    }
    if ($openedReturn->status->value === 'waiting_pharmacist_approval') {
        $harness->scenario('UAT-RETURN-OPENED-APPROVE', 'Apoteker menyetujui pemeriksaan produk terbuka', $pharmacistUser, 'POST', 'returns.approve', [$openedReturn], ['approval_notes' => 'Produk wajib dimusnahkan setelah inspeksi.']);
        $openedReturn->refresh();
    }
    if ($openedReturn->status->value === 'approved' && in_array($openedReturn->inspection_status, [null, 'waiting_inspection'], true)) {
        $harness->scenario('UAT-RETURN-OPENED-START', 'Memulai inspeksi produk terbuka', $warehouseUser, 'POST', 'returns.inspection.start', [$openedReturn], ['inspection_notes' => 'Kondisi segel primer diverifikasi.']);
        $openedReturn->refresh();
    }
    if ($openedReturn->status->value === 'approved' && $openedReturn->inspection_status === 'inspection_in_progress') {
        $openedItem = $openedReturn->items()->firstOrFail();
        $harness->scenario('UAT-RETURN-OPENED-DESTROY', 'Produk terbuka ditetapkan untuk pemusnahan', $warehouseUser, 'POST', 'returns.inspection.complete', [$openedReturn], [
            'inspection_notes' => 'Segel primer terbuka; produk tidak boleh kembali ke stok.',
            'items' => [[
                'id' => $openedItem->id,
                'inspection_result' => 'MUSNAH',
                'inspection_note' => 'Dicatat dalam daftar pemusnahan.',
            ]],
        ]);
        $openedReturn->refresh();
    }
    $harness->verify('UAT-RETURN-003', $openedReturn->status->value === 'completed' && $openedReturn->items()->where('disposition', 'destroyed')->exists(), 'Retur penuh produk terbuka selesai tanpa mengembalikan stok layak jual.', ['settlement' => $openedReturn->settlement_status]);

    $voidSale = $createSale('UAT-SALE-VOID-CREATE', 'SL-UAT-VOID-20260722', $maskMedicine, 1, 0, SalePaymentMethod::Cash, 'Kasir salah memasukkan transaksi dan meminta void sebelum tutup kas.');
    if ($voidSale->status->value === 'paid') {
        $harness->scenario('UAT-SALE-VOID', 'Finance melakukan void dengan alasan yang dapat diaudit', $finance, 'DELETE', 'sales.destroy', [$voidSale], ['void_notes' => 'Double input ditemukan saat rekonsiliasi kas.']);
        $voidSale->refresh();
    }
    $harness->verify('UAT-VOID-001', $voidSale->status->value === 'voided' && StockMovement::query()->where('reference_number', $voidSale->sale_number)->where('movement_type', StockMovementType::SaleVoid->value)->exists(), 'Void memulihkan stok dan menghasilkan movement pembatalan.', ['status' => $voidSale->status->value]);

    $stockMinusApproval = ApprovalRequest::query()->where('module', 'inventory')->where('action', 'stock-minus')->where('payload->sale_number', 'SL-UAT-STOCK-MINUS')->latest('id')->first();
    if (! $stockMinusApproval instanceof ApprovalRequest) {
        $harness->scenario('UAT-STOCK-MINUS-REQUEST', 'Penjualan melebihi stok ditahan untuk approval', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'uat-stock-minus-20260722',
            'branch_id' => $branch->id,
            'patient_id' => null,
            'cash_session_id' => $cashSession->id,
            'sale_number' => 'SL-UAT-STOCK-MINUS',
            'sale_date' => $businessDate.' 12:30:00',
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 999999999,
            'notes' => 'Human error qty ekstrem harus ditahan.',
            'items' => [$saleItem($fefoMedicine, 999999)],
        ], expectedStatuses: [202]);
        $stockMinusApproval = ApprovalRequest::query()->where('module', 'inventory')->where('action', 'stock-minus')->where('payload->sale_number', 'SL-UAT-STOCK-MINUS')->latest('id')->firstOrFail();
    }
    if ($stockMinusApproval->status === 'pending') {
        $harness->scenario('UAT-STOCK-MINUS-REJECT', 'Supervisor menolak qty ekstrem dengan alasan', $supervisor, 'POST', 'approvals.reject', [$stockMinusApproval], ['approval_notes' => 'Qty tidak wajar dan stok minus tidak diizinkan.']);
    }
    $harness->verify('UAT-APPROVAL-001', Sale::query()->where('sale_number', 'SL-UAT-STOCK-MINUS')->doesntExist(), 'Transaksi stok minus yang ditolak tidak membentuk penjualan.');

    $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-UAT-20260722')->first();
    if (! $purchaseRequest instanceof PurchaseRequest) {
        $harness->scenario('UAT-PR-CREATE', 'Purchasing membuat PR karena stok produk monitoring di bawah minimum', $purchasing, 'POST', 'purchase-requests.store', payload: [
            'idempotency_key' => 'uat-pr-20260722',
            'request_number' => 'PR-UAT-20260722',
            'request_date' => $businessDate,
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'priority' => 'high',
            'estimated_needed_date' => now()->addDays(3)->toDateString(),
            'notes' => 'Restock berdasarkan stok aktif di bawah minimum dan tren penjualan vitamin.',
            'items' => [[
                'medicine_id' => $expiryMedicine->id,
                'unit_id' => $expiryMedicine->medicine_unit_id,
                'requested_quantity' => 30,
                'notes' => 'Kebutuhan akhir pekan setelah memperhitungkan batch expired.',
            ]],
        ], expectedStatuses: [201]);
        $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-UAT-20260722')->firstOrFail();
    }
    if ($purchaseRequest->status->value === 'draft') {
        $harness->scenario('UAT-PR-SUBMIT', 'Purchasing mengajukan PR', $purchasing, 'POST', 'purchase-requests.submit', [$purchaseRequest], ['notes' => 'Mohon verifikasi kebutuhan stok aktif.']);
        $purchaseRequest->refresh();
    }
    if ($purchaseRequest->status->value === 'waiting_approval') {
        $approval = ApprovalRequest::query()->where('approvable_type', PurchaseRequest::class)->where('approvable_id', $purchaseRequest->id)->latest('id')->firstOrFail();
        $harness->scenario('UAT-PR-APPROVE', 'Supervisor menyetujui PR berdasarkan stok aktif', $supervisor, 'POST', 'approvals.approve', [$approval], ['approval_notes' => 'Batch expired tidak dihitung sebagai stok jual.']);
        $purchaseRequest->refresh();
    }

    $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-UAT-20260722')->first();
    if (! $purchase instanceof PurchaseOrder) {
        $requestItem = $purchaseRequest->items()->firstOrFail();
        $harness->scenario('UAT-PO-CREATE', 'Purchasing mengonversi PR menjadi PO tempo 30 hari', $purchasing, 'POST', 'purchases.store', payload: [
            'idempotency_key' => 'uat-po-20260722',
            'source_mode' => 'purchase_request',
            'purchase_request_id' => $purchaseRequest->id,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-UAT-20260722',
            'purchase_date' => $businessDate,
            'invoice_date' => $businessDate,
            'due_date' => now()->addDays(30)->toDateString(),
            'salesman_name' => 'Rizky Aditya',
            'order_method' => 'whatsapp',
            'payment_method' => 'credit',
            'paid_amount' => 0,
            'cash_amount' => 0,
            'bank_amount' => 0,
            'credit_note_usage_mode' => 'none',
            'credit_note_usage_amount' => 0,
            'admin_fee' => 0,
            'shipping_cost' => 0,
            'notes' => 'PO UAT untuk pengiriman parsial supplier.',
            'items' => [[
                'medicine_id' => $expiryMedicine->id,
                'unit_id' => $expiryMedicine->medicine_unit_id,
                'batch_number' => 'PLAN-UAT-EXP',
                'expired_at' => now()->addDays(120)->toDateString(),
                'quantity' => (float) $requestItem->requested_quantity,
                'unit_price' => 3000,
                'discount_percent' => 0,
                'notes' => 'Supplier menyanggupi 30 tablet.',
            ]],
        ], expectedStatuses: [201]);
        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-UAT-20260722')->firstOrFail();
    }
    if ($purchase->status->value === 'draft') {
        $harness->scenario('UAT-PO-SUBMIT', 'Purchasing mengajukan PO', $purchasing, 'POST', 'purchases.submit', [$purchase], ['notes' => 'Harga dan termin sesuai penawaran.']);
        $purchase->refresh();
    }
    if ($purchase->status->value === 'submitted') {
        $harness->scenario('UAT-PO-APPROVE', 'Supervisor menyetujui PO', $supervisor, 'POST', 'purchases.approve', [$purchase], ['notes' => 'Kuantitas, harga, dan supplier disetujui.']);
        $purchase->refresh();
    }
    if ($purchase->status->value === 'approved') {
        $harness->scenario('UAT-PO-ORDER', 'Purchasing mengirim PO ke supplier', $purchasing, 'POST', 'purchases.order', [$purchase], ['notes' => 'PO dikirim melalui kanal resmi supplier.']);
        $purchase->refresh();
    }

    $purchaseItem = $purchase->items()->firstOrFail();
    $receipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', 'GR-UAT-20260722')->first();
    if (! $receipt instanceof GoodsReceipt) {
        $harness->scenario('UAT-GR-EXPIRED-REJECT', 'Warehouse menolak barang yang sudah kedaluwarsa', $warehouseUser, 'POST', 'purchases.receive', [$purchase], [
            'receipt_number' => 'GR-UAT-EXPIRED-REJECT',
            'receipt_date' => $businessDate,
            'check_product_match' => true,
            'check_qty_match' => false,
            'check_batch_match' => true,
            'check_expired_match' => false,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $purchaseItem->id,
                'received_quantity' => 1,
                'batch_number' => 'UAT-GR-EXPIRED',
                'expired_at' => now()->subDay()->toDateString(),
                'item_condition' => 'good',
            ]],
        ], [422]);
        $harness->scenario('UAT-GR-PARTIAL', 'Senin: warehouse menerima 28 dari 30 tablet dan mencatat kekurangan', $warehouseUser, 'POST', 'purchases.receive', [$purchase], [
            'idempotency_key' => 'uat-gr-20260722',
            'receipt_number' => 'GR-UAT-20260722',
            'receipt_date' => $businessDate,
            'supplier_invoice_number' => 'INV-UAT-20260722',
            'delivery_note_number' => 'SJ-UAT-20260722',
            'check_product_match' => true,
            'check_qty_match' => false,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $purchaseItem->id,
                'received_quantity' => 28,
                'batch_number' => 'UAT-EXP-GR-120',
                'expired_at' => now()->addDays(120)->toDateString(),
                'item_condition' => 'good',
                'notes' => 'Dua tablet kurang dan akan dikirim terpisah.',
            ]],
            'notes' => 'Pengiriman parsial diterima; selisih dicatat pada receiving.',
        ], [200]);
        $receipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', 'GR-UAT-20260722')->firstOrFail();
    }
    $harness->verify('UAT-GR-001', (float) $receipt->items()->sum('received_quantity') === 28.0, 'Goods receiving menyimpan kuantitas aktual 28, bukan kuantitas PO 30.', ['purchase_status' => $purchase->refresh()->status->value]);

    $invoice = SupplierInvoice::query()->withoutGlobalScopes()->where('invoice_number', 'INV-UAT-20260722')->first();
    if (! $invoice instanceof SupplierInvoice) {
        $harness->scenario('UAT-INVOICE-CREATE', 'Selasa: finance meregistrasi invoice setelah barang diterima', $finance, 'POST', 'supplier-invoices.store', payload: [
            'invoice_number' => 'INV-UAT-20260722',
            'goods_receipt_id' => $receipt->id,
            'invoice_date' => $businessDate,
            'due_date' => now()->addDays(30)->toDateString(),
            'other_cost' => 0,
            'notes' => 'Invoice tempo 30 hari diterima sehari setelah receiving.',
            'items' => $receipt->items()->get()->map(fn ($item): array => [
                'goods_receipt_item_id' => $item->id,
                'invoice_quantity' => $item->received_quantity,
            ])->all(),
        ], expectedStatuses: [201]);
        $invoice = SupplierInvoice::query()->withoutGlobalScopes()->where('invoice_number', 'INV-UAT-20260722')->firstOrFail();
        $harness->scenario('UAT-INVOICE-EARLY-PAYMENT', 'Invoice draft tidak dapat langsung dibayar', $finance, 'POST', 'supplier-invoices.awaiting-payment', [$invoice], [], [422]);
    }
    if ($invoice->status->value === 'draft') {
        $harness->scenario('UAT-INVOICE-REGISTER', 'Finance memeriksa identitas dokumen invoice', $finance, 'POST', 'supplier-invoices.register', [$invoice], ['notes' => 'Nomor invoice dan surat jalan sesuai.']);
        $invoice->refresh();
    }
    if ($invoice->status->value === 'registered') {
        $harness->scenario('UAT-INVOICE-VERIFY', 'Finance menyelesaikan three-way match', $finance, 'POST', 'supplier-invoices.verify', [$invoice], ['notes' => 'PO, penerimaan 28, dan invoice 28 sesuai.']);
        $invoice->refresh();
    }
    if ($invoice->status->value === 'verified') {
        $harness->scenario('UAT-INVOICE-AWAIT', 'Invoice masuk jadwal pembayaran tempo', $finance, 'POST', 'supplier-invoices.awaiting-payment', [$invoice], ['notes' => 'Jatuh tempo 30 hari.']);
        $invoice->refresh();
    }
    if ((float) $invoice->outstanding_amount > 0 && SupplierPayment::query()->where('payment_number', 'PAY-UAT-PARTIAL')->doesntExist()) {
        $harness->scenario('UAT-PAY-OVERPAY-REJECT', 'Finance menolak pembayaran melebihi outstanding', $finance, 'POST', 'supplier-payments.store', payload: [
            'payment_number' => 'PAY-UAT-OVERPAY',
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => $businessDate,
            'amount' => (float) $invoice->outstanding_amount + 1000,
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-UAT-OVERPAY',
            'notes' => 'Human error nominal lebih besar dari saldo.',
        ], expectedStatuses: [422]);
        $harness->scenario('UAT-PAY-CANCEL-CREATE', 'Finance membuat draft pembayaran dengan referensi salah', $finance, 'POST', 'supplier-payments.store', payload: [
            'payment_number' => 'PAY-UAT-CANCEL',
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => $businessDate,
            'amount' => 1000,
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-UAT-CANCEL',
            'notes' => 'Referensi salah untuk uji pembatalan sebelum settlement.',
        ], expectedStatuses: [201]);
        $cancelPayment = SupplierPayment::query()->where('payment_number', 'PAY-UAT-CANCEL')->firstOrFail();
        $harness->scenario('UAT-PAY-CANCEL', 'Draft pembayaran dibatalkan sebelum settlement', $finance, 'POST', 'supplier-payments.cancel', [$cancelPayment], ['reason' => 'Nomor rekening tujuan salah.']);
        $partialAmount = round((float) $invoice->outstanding_amount * 0.4, 2);
        $harness->scenario('UAT-PAY-PARTIAL-CREATE', 'Finance membuat pembayaran parsial 40 persen', $finance, 'POST', 'supplier-payments.store', payload: [
            'payment_number' => 'PAY-UAT-PARTIAL',
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => $businessDate,
            'amount' => $partialAmount,
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-UAT-PARTIAL',
            'notes' => 'Pembayaran termin pertama 40 persen.',
        ], expectedStatuses: [201]);
    }
    $partialPayment = SupplierPayment::query()->where('payment_number', 'PAY-UAT-PARTIAL')->firstOrFail();
    if ($partialPayment->status->value === 'draft') {
        $harness->scenario('UAT-PAY-PARTIAL-VERIFY', 'Supervisor memverifikasi mutasi pembayaran parsial', $supervisor, 'POST', 'supplier-payments.verify', [$partialPayment], ['notes' => 'Mutasi bank sesuai.']);
        $partialPayment->refresh();
    }
    if ($partialPayment->status->value === 'verified') {
        $harness->scenario('UAT-PAY-PARTIAL-SETTLE', 'Finance memposting settlement parsial', $finance, 'POST', 'supplier-payments.settle', [$partialPayment], ['notes' => 'Termin pertama diposting.']);
        $invoice->refresh();
    }
    if ((float) $invoice->outstanding_amount > 0 && SupplierPayment::query()->where('payment_number', 'PAY-UAT-FULL')->doesntExist()) {
        $harness->scenario('UAT-PAY-FULL-CREATE', 'Finance membuat pelunasan sisa invoice', $finance, 'POST', 'supplier-payments.store', payload: [
            'payment_number' => 'PAY-UAT-FULL',
            'supplier_invoice_id' => $invoice->id,
            'payment_date' => $businessDate,
            'amount' => (float) $invoice->outstanding_amount,
            'payment_method' => 'transfer',
            'reference_number' => 'TRF-UAT-FULL',
            'notes' => 'Pelunasan termin kedua.',
        ], expectedStatuses: [201]);
    }
    $fullPayment = SupplierPayment::query()->where('payment_number', 'PAY-UAT-FULL')->firstOrFail();
    if ($fullPayment->status->value === 'draft') {
        $harness->scenario('UAT-PAY-FULL-VERIFY', 'Supervisor memverifikasi pelunasan', $supervisor, 'POST', 'supplier-payments.verify', [$fullPayment], ['notes' => 'Nominal sisa sesuai outstanding.']);
        $fullPayment->refresh();
    }
    if ($fullPayment->status->value === 'verified') {
        $harness->scenario('UAT-PAY-FULL-SETTLE', 'Finance memposting pelunasan invoice', $finance, 'POST', 'supplier-payments.settle', [$fullPayment], ['notes' => 'Invoice dinyatakan lunas.']);
        $invoice->refresh();
    }
    $harness->verify('UAT-FINANCE-001', (float) $invoice->outstanding_amount === 0.0, 'Invoice supplier lunas setelah pembayaran parsial dan penuh.', ['status' => $invoice->status->value]);

    $receiptItem = $receipt->items()->firstOrFail();
    $supplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-SUP-20260722')->first();
    if (! $supplierReturn instanceof ReturnOrder) {
        $harness->scenario('UAT-SUP-RETURN-CREATE', 'Jumat: warehouse membuat retur supplier untuk dua kemasan rusak', $warehouseUser, 'POST', 'returns.store', payload: [
            'idempotency_key' => 'uat-supplier-return-20260722',
            'return_number' => 'RT-UAT-SUP-20260722',
            'type' => ReturnOrderType::Purchase->value,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'return_date' => $businessDate,
            'return_note_number' => 'NR-UAT-SUP-20260722',
            'notes' => 'Dua kemasan penyok ditemukan saat penataan rak.',
            'items' => [[
                'purchase_order_item_id' => $receiptItem->purchase_order_item_id,
                'goods_receipt_item_id' => $receiptItem->id,
                'quantity' => 2,
                'reason_code' => $reasonCode,
                'reason' => 'Kemasan sekunder rusak saat pengiriman.',
            ]],
        ], expectedStatuses: [201]);
        $supplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-SUP-20260722')->firstOrFail();
    }
    if ($supplierReturn->status->value === 'draft') {
        $harness->scenario('UAT-SUP-RETURN-SUBMIT', 'Warehouse mengajukan retur supplier', $warehouseUser, 'POST', 'returns.submit', [$supplierReturn]);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'waiting_approval') {
        $harness->scenario('UAT-SUP-RETURN-APPROVE', 'Supervisor menyetujui retur berdasarkan bukti receiving', $supervisor, 'POST', 'returns.approve', [$supplierReturn], ['approval_notes' => 'Kondisi barang dan dokumen sesuai.']);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'waiting_pickup') {
        $harness->scenario('UAT-SUP-RETURN-SEND', 'Warehouse mengirim barang retur ke supplier', $warehouseUser, 'POST', 'returns.send', [$supplierReturn], [
            'pickup_method' => 'courier',
            'courier_name' => 'Kurir Supplier UAT',
            'tracking_number' => 'TRACK-UAT-20260722',
            'pickup_date' => $businessDate,
            'shipping_date' => $businessDate,
        ]);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'shipping') {
        $harness->scenario('UAT-SUP-RETURN-RECEIVE', 'Supplier mengonfirmasi barang diterima', $warehouseUser, 'POST', 'returns.receive', [$supplierReturn], ['delivered_date' => now()->addDay()->toDateString()]);
        $supplierReturn->refresh();
    }
    if (in_array($supplierReturn->status->value, ['waiting_credit_note', 'received_by_supplier'], true) && ! $supplierReturn->hasRegisteredCreditNote()) {
        $harness->scenario('UAT-SUP-RETURN-CN', 'Finance meregistrasi credit note supplier', $finance, 'POST', 'returns.credit-note', [$supplierReturn], [
            'credit_note_number' => 'CN-UAT-SUP-20260722',
            'credit_note_date' => now()->addDay()->toDateString(),
            'credit_note_reference' => 'SUP-CN-UAT-20260722',
            'credit_note_amount' => (float) $supplierReturn->subtotal,
        ]);
        $supplierReturn->refresh();
        $harness->scenario('UAT-SUP-RETURN-CN-DUPLICATE', 'Credit note kedua untuk retur yang sama ditolak', $finance, 'POST', 'returns.credit-note', [$supplierReturn], [
            'credit_note_number' => 'CN-UAT-SUP-DUPLICATE',
            'credit_note_date' => now()->addDay()->toDateString(),
            'credit_note_amount' => (float) $supplierReturn->subtotal,
        ], [403]);
    }
    if ($supplierReturn->status->value === 'credit_note_registered') {
        $harness->scenario('UAT-SUP-RETURN-COMPLETE', 'Finance menyelesaikan retur dan memposting stock out', $finance, 'POST', 'returns.complete', [$supplierReturn], ['approval_notes' => 'Credit note tervalidasi.']);
        $supplierReturn->refresh();
    }
    $harness->verify('UAT-SUP-RETURN-001', $supplierReturn->status->value === 'completed' && CreditNote::query()->where('return_order_id', $supplierReturn->id)->exists(), 'Retur supplier selesai dengan credit note dan jejak finansial.', ['status' => $supplierReturn->status->value]);

    $rejectedSupplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-SUP-REJECT')->first();
    if (! $rejectedSupplierReturn instanceof ReturnOrder) {
        $harness->scenario('UAT-SUP-REJECT-CREATE', 'Warehouse membuat klaim retur supplier yang akan ditolak', $warehouseUser, 'POST', 'returns.store', payload: [
            'idempotency_key' => 'uat-supplier-return-reject',
            'return_number' => 'RT-UAT-SUP-REJECT',
            'type' => ReturnOrderType::Purchase->value,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'return_date' => $businessDate,
            'return_note_number' => 'NR-UAT-SUP-REJECT',
            'notes' => 'Klaim tidak memiliki bukti kerusakan yang cukup.',
            'items' => [[
                'purchase_order_item_id' => $receiptItem->purchase_order_item_id,
                'goods_receipt_item_id' => $receiptItem->id,
                'quantity' => 1,
                'reason_code' => $reasonCode,
                'reason' => 'Kemasan diduga rusak setelah penyimpanan.',
            ]],
        ], expectedStatuses: [201]);
        $rejectedSupplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-UAT-SUP-REJECT')->firstOrFail();
    }
    if ($rejectedSupplierReturn->status->value === 'draft') {
        $harness->scenario('UAT-SUP-REJECT-SUBMIT', 'Warehouse mengajukan klaim retur supplier', $warehouseUser, 'POST', 'returns.submit', [$rejectedSupplierReturn]);
        $rejectedSupplierReturn->refresh();
    }
    if ($rejectedSupplierReturn->status->value === 'waiting_approval') {
        $harness->scenario('UAT-SUP-REJECT-DECISION', 'Supervisor menolak klaim tanpa bukti yang memadai', $supervisor, 'POST', 'returns.reject', [$rejectedSupplierReturn], ['approval_notes' => 'Tidak ada bukti kerusakan saat penerimaan.']);
        $rejectedSupplierReturn->refresh();
    }
    $harness->verify('UAT-SUP-RETURN-002', $rejectedSupplierReturn->status->value === 'rejected', 'Jalur penolakan retur supplier menyimpan alasan dan tidak memposting stok.', ['status' => $rejectedSupplierReturn->status->value]);

    $harness->scenario('UAT-RETURN-SOURCE-SALE', 'Form retur memuat item hanya setelah invoice dipilih', $warehouseUser, 'GET', 'returns.source-items', [
        'type' => ReturnOrderType::Sale->value,
        'reference_id' => $fefoSale->id,
    ]);
    $harness->scenario('UAT-RETURN-SOURCE-PURCHASE', 'Form retur supplier memuat item hanya dari GR terpilih', $warehouseUser, 'GET', 'returns.source-items', [
        'type' => ReturnOrderType::Purchase->value,
        'reference_id' => $purchase->id,
        'goods_receipt_id' => $receipt->id,
    ]);

    $adjustmentStock = MedicineStock::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->where('medicine_id', $expiryMedicine->id)->where('batch_number', 'UAT-EXP-090')->firstOrFail();
    if (StockMovement::query()->where('reference_number', 'ADJ-UAT-20260722')->doesntExist()) {
        $harness->scenario('UAT-ADJUST-OVERDRAW', 'Warehouse tidak dapat mengurangi stok melebihi saldo batch', $warehouseUser, 'POST', 'stocks.adjustments.store', payload: [
            'idempotency_key' => 'uat-adjust-negative',
            'branch_id' => $branch->id,
            'medicine_id' => $expiryMedicine->id,
            'unit_id' => $expiryMedicine->medicine_unit_id,
            'batch_number' => $adjustmentStock->batch_number,
            'expired_at' => $adjustmentStock->expired_at?->toDateString(),
            'movement_type' => StockMovementType::AdjustmentOut->value,
            'quantity' => 999999,
            'reference_number' => 'ADJ-UAT-OVERDRAW',
            'notes' => 'Qty salah input pada adjustment.',
        ], expectedStatuses: [422]);
        $harness->scenario('UAT-ADJUST-IN', 'Warehouse mencatat satu tablet ditemukan saat penataan rak', $warehouseUser, 'POST', 'stocks.adjustments.store', payload: [
            'idempotency_key' => 'uat-adjust-in-20260722',
            'branch_id' => $branch->id,
            'medicine_id' => $expiryMedicine->id,
            'unit_id' => $expiryMedicine->medicine_unit_id,
            'batch_number' => $adjustmentStock->batch_number,
            'expired_at' => $adjustmentStock->expired_at?->toDateString(),
            'received_at' => $businessDate,
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 1,
            'reference_number' => 'ADJ-UAT-20260722',
            'notes' => 'Satu tablet ditemukan di rak display saat rekonsiliasi.',
        ], expectedStatuses: [201]);
    }

    $opnameStock = MedicineStock::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->where('medicine_id', $expiryMedicine->id)->where('batch_number', 'UAT-EXP-060')->firstOrFail();
    $opnameApproval = ApprovalRequest::query()->where('module', 'inventory')->where('action', 'stock-adjustment')->where('approvable_type', 'App\\Models\\StockOpname')->whereHasMorph('approvable', ['App\\Models\\StockOpname'], fn ($query) => $query->where('notes', 'REAL-UAT selisih satu tablet.'))->latest('id')->first();
    if (! $opnameApproval instanceof ApprovalRequest) {
        $harness->scenario('UAT-OPNAME-CREATE', 'Sabtu: warehouse mencatat selisih satu tablet pada stock opname', $warehouseUser, 'POST', 'stocks.opnames.store', payload: [
            'idempotency_key' => 'uat-opname-20260722',
            'medicine_stock_id' => $opnameStock->id,
            'unit_id' => $expiryMedicine->medicine_unit_id,
            'opname_date' => $businessDate,
            'counted_quantity' => max((float) $opnameStock->quantity - 1, 0),
            'notes' => 'REAL-UAT selisih satu tablet.',
        ], expectedStatuses: [201]);
        $opnameApproval = ApprovalRequest::query()->where('module', 'inventory')->where('action', 'stock-adjustment')->where('status', 'pending')->latest('id')->firstOrFail();
    }
    if ($opnameApproval->status === 'pending') {
        $harness->scenario('UAT-OPNAME-APPROVE', 'Supervisor menyetujui hasil hitung ulang fisik', $supervisor, 'POST', 'stocks.adjustments.approve', [$opnameApproval], ['approval_notes' => 'Berita acara dan hitung ulang sesuai.']);
    }
    $harness->verify('UAT-WAREHOUSE-001', StockMovement::query()->where('reference_number', 'ADJ-UAT-20260722')->exists() && $opnameApproval->refresh()->status === 'approved', 'Adjustment dan stock opname memiliki sumber, alasan, dan approval.');

    $transfer = WarehouseTransfer::query()->withoutGlobalScopes()->where('transfer_number', 'TRF-UAT-20260722')->first();
    if (! $transfer instanceof WarehouseTransfer) {
        $sourceStock = MedicineStock::query()->withoutGlobalScopes()->where('branch_id', $branch->id)->where('warehouse_id', $warehouse->id)->where('medicine_id', $fefoMedicine->id)->where('batch_number', 'UAT-FEFO-180')->firstOrFail();
        $harness->scenario('UAT-TRANSFER-CREATE', 'Warehouse pusat membuat transfer dua tablet ke cabang Sidoarjo', $finance, 'POST', 'warehouse-transfers.store', payload: [
            'source_warehouse_id' => $warehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'transfer_number' => 'TRF-UAT-20260722',
            'requested_at' => $businessDate.' 14:00:00',
            'notes' => 'Redistribusi stok FEFO berdasarkan permintaan cabang.',
            'items' => [[
                'source_stock_id' => $sourceStock->id,
                'unit_id' => $fefoMedicine->medicine_unit_id,
                'requested_quantity' => 2,
                'notes' => 'Batch sumber tercatat eksplisit.',
            ]],
        ], expectedStatuses: [201]);
        $transfer = WarehouseTransfer::query()->withoutGlobalScopes()->where('transfer_number', 'TRF-UAT-20260722')->firstOrFail();
    }
    if ($transfer->status->value === 'requested') {
        $harness->scenario('UAT-TRANSFER-APPROVE', 'Super admin menyetujui transfer lintas cabang', $admin, 'POST', 'warehouse-transfers.approve', [$transfer]);
        $transfer->refresh();
    }
    if ($transfer->status->value === 'approved') {
        $harness->scenario('UAT-TRANSFER-SHIP', 'Warehouse mengirim stok dari cabang sumber', $finance, 'POST', 'warehouse-transfers.ship', [$transfer]);
        $transfer->refresh();
    }
    if ($transfer->status->value === 'shipped') {
        $harness->scenario('UAT-TRANSFER-RECEIVE', 'Cabang tujuan menerima stok dengan batch yang sama', $finance, 'POST', 'warehouse-transfers.receive', [$transfer]);
        $transfer->refresh();
    }
    $destinationStock = MedicineStock::query()->withoutGlobalScopes()->where('branch_id', $secondaryBranch->id)->where('warehouse_id', $destinationWarehouse->id)->where('medicine_id', $fefoMedicine->id)->where('batch_number', 'UAT-FEFO-180')->first();
    $harness->verify('UAT-TRANSFER-001', $transfer->status->value === 'received' && $destinationStock instanceof MedicineStock && (float) $destinationStock->quantity >= 2, 'Transfer mempertahankan identitas batch dan menambah stok tujuan.', ['status' => $transfer->status->value, 'destination_qty' => $destinationStock?->quantity]);

    $harness->scenario('UAT-PRINT-RECEIPT', 'Kasir membuka preview struk transaksi FEFO', $cashier, 'GET', 'prints.preview', ['type' => 'sales.receipt', 'id' => $fefoSale->id]);
    $harness->scenario('UAT-OWNER-DASHBOARD', 'Owner meninjau dashboard setelah transaksi operasional', $owner, 'GET', 'dashboard');
    $harness->scenario('UAT-OWNER-ANALYTICS', 'Owner meninjau ringkasan analytics', $owner, 'GET', 'analytics.summary');
    $harness->scenario('UAT-OWNER-EXPIRY', 'Owner meninjau ringkasan near expired', $owner, 'GET', 'expired-products.summary');
    $harness->scenario('UAT-OWNER-PROCUREMENT', 'Owner meninjau KPI procurement', $owner, 'GET', 'procurement-dashboard.summary');
    $harness->scenario('UAT-OWNER-RETURNS', 'Owner meninjau dashboard retur', $owner, 'GET', 'returns.dashboard');
    $harness->scenario('UAT-AUDITOR-TRAIL', 'Auditor meninjau halaman audit trail', $owner, 'GET', 'audit-trails.index');
    $harness->scenario('UAT-AUDITOR-REPORTS', 'Auditor meninjau registry laporan', $owner, 'GET', 'reports.index');

    $cashSession->refresh();
    if ($cashSession->status->value === 'open') {
        $expectedCash = (float) $cashSession->expected_cash;
        $harness->scenario('UAT-CASH-CLOSE', 'Minggu: kasir menutup kas sesuai expected cash', $cashier, 'POST', 'cash.close', [$cashSession], [
            'expected_cash' => $expectedCash,
            'actual_cash' => $expectedCash,
            'closing_notes' => 'Rekonsiliasi REAL-UAT selesai tanpa selisih.',
        ]);
        $cashSession->refresh();
    }
    if ($cashSession->status->value === 'pending_approval') {
        $harness->scenario('UAT-CASH-APPROVE', 'Supervisor menyetujui penutupan kas', $supervisor, 'POST', 'cash.approve', [$cashSession], ['approval_notes' => 'Kas, void, retur, dan pembayaran telah direkonsiliasi.']);
    }
    $shiftSession->refresh();
    if ($shiftSession->status->value === 'open') {
        $harness->scenario('UAT-SHIFT-CLOSE', 'Warehouse supervisor menutup shift setelah kas disetujui', $warehouseUser, 'POST', 'shifts.sessions.close', [$shiftSession], ['closing_notes' => 'Serah terima stok, karantina, dan kas selesai.']);
    }

    $uatSaleIds = Sale::query()->withoutGlobalScopes()->where('sale_number', 'like', 'SL-UAT-%')->pluck('id');
    $uatReturnIds = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'like', 'RT-UAT-%')->pluck('id');
    $harness->verify('UAT-INTEGRITY-001', Sale::query()->withoutGlobalScopes()->whereIn('id', $uatSaleIds)->whereDoesntHave('items')->doesntExist(), 'Tidak ada penjualan UAT tanpa item.');
    $harness->verify('UAT-INTEGRITY-002', ReturnOrderItem::query()->whereIn('return_order_id', $uatReturnIds)->whereNull('medicine_id')->doesntExist(), 'Tidak ada item retur UAT tanpa produk.');
    $harness->verify('UAT-INTEGRITY-003', StockMovement::query()->where('reference_number', $fefoSale->sale_number)->count() === $fefoSale->items()->count(), 'Jumlah stock movement penjualan FEFO sama dengan jumlah batch sale item.', ['movements' => StockMovement::query()->where('reference_number', $fefoSale->sale_number)->count(), 'items' => $fefoSale->items()->count()]);
    $harness->verify('UAT-INTEGRITY-004', AuditLog::query()->where('auditable_type', Sale::class)->whereIn('auditable_id', $uatSaleIds)->distinct('auditable_id')->count('auditable_id') === $uatSaleIds->count(), 'Setiap penjualan UAT memiliki audit trail.', ['sales' => $uatSaleIds->count()]);
    $harness->verify('UAT-INTEGRITY-005', AuditLog::query()->where('auditable_type', ReturnOrder::class)->whereIn('auditable_id', $uatReturnIds)->distinct('auditable_id')->count('auditable_id') === $uatReturnIds->count(), 'Setiap retur UAT memiliki audit trail.', ['returns' => $uatReturnIds->count()]);

    $settingsAfter = SystemSetting::query()->whereIn('key', array_keys($settingsBefore))->pluck('value', 'key')->all();
    $harness->verify('UAT-GOVERNANCE-001', $settingsBefore === $settingsAfter, 'Cerita operasional tidak mengubah konfigurasi Dynamic Pricing.', ['before' => $settingsBefore, 'after' => $settingsAfter]);

    $countsAfter = [
        'sales' => Sale::query()->withoutGlobalScopes()->count(),
        'returns' => ReturnOrder::query()->withoutGlobalScopes()->count(),
        'purchase_requests' => PurchaseRequest::query()->withoutGlobalScopes()->count(),
        'purchase_orders' => PurchaseOrder::query()->withoutGlobalScopes()->count(),
        'goods_receipts' => GoodsReceipt::query()->withoutGlobalScopes()->count(),
        'supplier_invoices' => SupplierInvoice::query()->withoutGlobalScopes()->count(),
        'supplier_payments' => SupplierPayment::query()->withoutGlobalScopes()->count(),
        'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
        'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
        'audit_logs' => AuditLog::query()->withoutGlobalScopes()->count(),
    ];
    $evidence = [
        'status' => 'PASS',
        'php' => PHP_VERSION,
        'database' => DB::connection()->getDatabaseName(),
        'business_date' => $businessDate,
        'duration_seconds' => round(microtime(true) - $startedAt, 2),
        'persona_map' => $personaMap,
        'scenarios' => $harness->scenarios(),
        'assertions' => $harness->assertions(),
        'counts_before' => $countsBefore,
        'counts_after' => $countsAfter,
        'count_delta' => collect($countsAfter)->mapWithKeys(fn (int $value, string $key): array => [$key => $value - ($countsBefore[$key] ?? 0)])->all(),
        'uat_documents' => [
            'sales' => Sale::query()->withoutGlobalScopes()->where('sale_number', 'like', 'SL-UAT-%')->orderBy('id')->pluck('sale_number')->all(),
            'returns' => ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'like', 'RT-UAT-%')->orderBy('id')->pluck('return_number')->all(),
            'purchase_request' => $purchaseRequest->request_number,
            'purchase_order' => $purchase->purchase_number,
            'goods_receipt' => $receipt->receipt_number,
            'supplier_invoice' => $invoice->invoice_number,
            'warehouse_transfer' => $transfer->transfer_number,
        ],
        'settings_unchanged' => $settingsBefore === $settingsAfter,
    ];
    File::ensureDirectoryExists(dirname($evidencePath));
    File::put($evidencePath, json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);
    echo json_encode([
        'status' => 'PASS',
        'evidence' => $evidencePath,
        'scenario_count' => count($harness->scenarios()),
        'assertion_count' => count($harness->assertions()),
        'duration_seconds' => $evidence['duration_seconds'],
        'count_delta' => $evidence['count_delta'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $exception) {
    $failure = [
        'status' => 'FAIL',
        'php' => PHP_VERSION,
        'database' => DB::connection()->getDatabaseName(),
        'duration_seconds' => round(microtime(true) - $startedAt, 2),
        'error' => $exception->getMessage(),
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'scenarios' => $harness->scenarios(),
        'assertions' => $harness->assertions(),
    ];
    File::ensureDirectoryExists(dirname($evidencePath));
    File::put($evidencePath, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);
    fwrite(STDERR, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    exit(1);
}
