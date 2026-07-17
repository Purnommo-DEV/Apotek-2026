<?php

declare(strict_types=1);

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\SalePaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\PurchaseRequest;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\System\SystemSettingService;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class ErpSim004PolicyHarness extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $results = [];

    private string $csrfToken;

    public function bootHarness(): void
    {
        $this->setUp();
        $this->csrfToken = Str::random(40);
    }

    /**
     * @param  array<string, mixed>  $routeParameters
     * @param  array<string, mixed>  $payload
     * @param  list<int>  $expectedStatuses
     */
    public function scenario(
        string $id,
        string $description,
        User $actor,
        string $method,
        string $routeName,
        array $routeParameters = [],
        array $payload = [],
        array $expectedStatuses = [200]
    ): TestResponse {
        $startedAt = microtime(true);
        $this->actingAs($actor)
            ->withSession([
                '_token' => $this->csrfToken,
                'auth_last_activity' => now()->timestamp,
            ])
            ->withHeader('X-CSRF-TOKEN', $this->csrfToken);

        if (strtoupper($method) !== 'GET') {
            $payload = ['_token' => $this->csrfToken, ...$payload];
        }

        $response = match (strtoupper($method)) {
            'GET' => $this->getJson(route($routeName, $routeParameters)),
            'POST' => $this->postJson(route($routeName, $routeParameters), $payload),
            default => throw new InvalidArgumentException("HTTP method {$method} tidak didukung."),
        };

        $status = $response->getStatusCode();
        $passed = in_array($status, $expectedStatuses, true);
        $this->results[] = [
            'id' => $id,
            'description' => $description,
            'actor' => $actor->email,
            'method' => strtoupper($method),
            'route' => $routeName,
            'status' => $status,
            'expected' => $expectedStatuses,
            'passed' => $passed,
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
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

    /** @return list<array<string, mixed>> */
    public function results(): array
    {
        return $this->results;
    }
}

$harness = new ErpSim004PolicyHarness('runTest');
$harness->bootHarness();
$startedAt = microtime(true);

try {
    $admin = User::query()->where('email', 'admin.simulasi@apotek.local')->firstOrFail();
    $purchasing = User::query()->where('email', 'purchasing@apotek.local')->firstOrFail();
    $supervisor = User::query()->where('email', 'supervisor@apotek.local')->firstOrFail();
    $cashier = User::query()->where('email', 'cashier@apotek.local')->firstOrFail();
    $branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
    $warehouse = Warehouse::query()->where('code', 'GDG-SBY-01')->firstOrFail();

    $approvedRequest = PurchaseRequest::query()
        ->where('request_number', 'PR-SIM004-APPROVED-001')
        ->first();

    if ($approvedRequest === null) {
        $requestProduct = Medicine::query()->where('code', 'PRD-VITC')->firstOrFail();
        $harness->scenario(
            'SIM004-PR-APPROVED-CREATE',
            'Membuat Purchase Request khusus yang akan dipertahankan pada status Disetujui',
            $purchasing,
            'POST',
            'purchase-requests.store',
            payload: [
                'idempotency_key' => 'sim004-pr-approved-001',
                'request_number' => 'PR-SIM004-APPROVED-001',
                'request_date' => now()->toDateString(),
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'priority' => 'normal',
                'estimated_needed_date' => now()->addDays(5)->toDateString(),
                'notes' => 'Permintaan disetujui dan menunggu proses Purchase Order berikutnya.',
                'items' => [[
                    'medicine_id' => $requestProduct->id,
                    'unit_id' => $requestProduct->medicine_unit_id,
                    'requested_quantity' => 12,
                    'notes' => 'Buffer operasional untuk validasi status siap dibuatkan PO.',
                ]],
            ],
            expectedStatuses: [201]
        );
        $approvedRequest = PurchaseRequest::query()
            ->where('request_number', 'PR-SIM004-APPROVED-001')
            ->firstOrFail();
    }

    if ($approvedRequest->status->value === 'draft') {
        $harness->scenario(
            'SIM004-PR-APPROVED-SUBMIT',
            'Mengajukan Purchase Request khusus untuk approval',
            $purchasing,
            'POST',
            'purchase-requests.submit',
            [$approvedRequest],
            ['notes' => 'Kebutuhan dan stok minimum telah diverifikasi.']
        );
        $approvedRequest->refresh();
    }

    if ($approvedRequest->status->value === 'waiting_approval') {
        $approval = ApprovalRequest::query()
            ->where('approvable_type', PurchaseRequest::class)
            ->where('approvable_id', $approvedRequest->id)
            ->where('status', 'pending')
            ->latest('id')
            ->firstOrFail();
        $harness->scenario(
            'SIM004-PR-APPROVED-DECISION',
            'Supervisor menyetujui Purchase Request dan membiarkannya siap dibuatkan PO',
            $supervisor,
            'POST',
            'approvals.approve',
            [$approval],
            ['approval_notes' => 'Disetujui untuk proses Purchase Order berikutnya.']
        );
        $approvedRequest->refresh();
    }

    if ($approvedRequest->status->value !== 'approved') {
        throw new RuntimeException('Purchase Request bukti harus berstatus approved, aktual '.$approvedRequest->status->value.'.');
    }

    $medicine = Medicine::query()->where('code', 'PRD-SIM004-FEFO')->first();
    if ($medicine === null) {
        $category = MedicineCategory::query()->where('code', 'KAT-OBAT')->firstOrFail();
        $group = MedicineGroup::query()->where('code', 'GOL-BEBAS')->firstOrFail();
        $form = DosageForm::query()->where('code', 'TAB')->firstOrFail();
        $unit = MedicineUnit::query()->where('code', 'TBL')->firstOrFail();
        $manufacturer = MedicineManufacturer::query()->where('code', 'KALBE')->firstOrFail();

        $harness->scenario(
            'SIM004-FEFO-PRODUCT',
            'Membuat produk khusus validasi FEFO melalui MedicineController',
            $admin,
            'POST',
            'medicines.store',
            payload: [
                'code' => 'PRD-SIM004-FEFO',
                'barcode' => '8991002199008',
                'product_type' => ProductType::Medicine->value,
                'name' => 'Produk Validasi FEFO SIM004',
                'generic_name' => 'Produk Uji FEFO',
                'brand' => 'SIM004',
                'classification' => 'obat_bebas',
                'description' => 'Produk operasional khusus validasi FEFO dan monitoring kedaluwarsa.',
                'medicine_category_id' => $category->id,
                'medicine_group_id' => $group->id,
                'dosage_form_id' => $form->id,
                'medicine_unit_id' => $unit->id,
                'base_unit_id' => $unit->id,
                'purchase_unit_id' => $unit->id,
                'selling_unit_id' => $unit->id,
                'allow_fraction_sale' => false,
                'medicine_manufacturer_id' => $manufacturer->id,
                'purchase_price' => 7000,
                'manual_cost_reference' => 7000,
                'manual_cost_reference_notes' => 'Harga acuan untuk skenario validasi kebijakan.',
                'selling_price' => 10000,
                'margin_percent' => 42.86,
                'margin_mode' => 'override',
                'tax_class' => TaxClass::Taxable->value,
                'rack' => 'RAK-SIM-004',
                'minimum_stock' => 5,
                'maximum_stock' => 100,
                'uses_batch' => true,
                'uses_expiry' => true,
                'requires_prescription' => false,
                'status' => MedicineStatus::Active->value,
                'notes' => 'Dibuat melalui workflow master produk ERP-SIM-004.',
            ],
            expectedStatuses: [201]
        );
        $medicine = Medicine::query()->where('code', 'PRD-SIM004-FEFO')->firstOrFail();
    }

    $batchDefinitions = [
        ['SIM004-FEFO-EXP', -1, 2.0],
        ['SIM004-FEFO-D007', 7, 3.0],
        ['SIM004-FEFO-D015', 15, 3.0],
        ['SIM004-FEFO-D030', 30, 3.0],
        ['SIM004-FEFO-D060', 60, 3.0],
        ['SIM004-FEFO-D090', 90, 3.0],
        ['SIM004-FEFO-D180', 180, 3.0],
    ];

    foreach ($batchDefinitions as [$batchNumber, $days, $quantity]) {
        $reference = 'ADJ-'.$batchNumber;
        if (StockMovement::query()->where('reference_number', $reference)->exists()) {
            continue;
        }

        $harness->scenario(
            'SIM004-STOCK-'.$batchNumber,
            "Mencatat batch {$batchNumber} melalui workflow stock adjustment",
            $admin,
            'POST',
            'stocks.adjustments.store',
            payload: [
                'idempotency_key' => strtolower($reference),
                'branch_id' => $branch->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'batch_number' => $batchNumber,
                'expired_at' => now()->addDays($days)->toDateString(),
                'received_at' => now()->subDays(2)->toDateString(),
                'movement_type' => StockMovementType::AdjustmentIn->value,
                'quantity' => $quantity,
                'reference_number' => $reference,
                'notes' => 'Hasil stock count untuk validasi kebijakan FEFO ERP-SIM-004.',
            ],
            expectedStatuses: [201]
        );
    }

    $beforeSaleSummary = $harness->scenario(
        'SIM004-EXPIRY-SUMMARY-BEFORE',
        'Membaca ringkasan monitoring kedaluwarsa sebelum penjualan FEFO',
        $admin,
        'GET',
        'expired-products.summary',
        ['branch_id' => $branch->id]
    )->json('data');

    $sale = Sale::query()->where('sale_number', 'SL-SIM004-FEFO-001')->first();
    if ($sale === null) {
        $patient = Patient::query()->where('patient_number', 'RM-SBY-0001')->firstOrFail();
        $preview = $harness->scenario(
            'SIM004-FEFO-TAX-PREVIEW',
            'Menghitung total POS untuk penjualan lintas lima batch',
            $cashier,
            'POST',
            'sales.tax-preview',
            payload: [
                'items' => [[
                    'row_index' => 0,
                    'medicine_id' => $medicine->id,
                    'quantity' => 15,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                ]],
            ]
        );
        $grandTotal = (float) $preview->json('data.grand_total');

        $harness->scenario(
            'SIM004-FEFO-SALE',
            'Menjual 15 unit dalam satu transaksi agar aplikasi mengalokasikan lima batch secara FEFO',
            $cashier,
            'POST',
            'sales.store',
            payload: [
                'idempotency_key' => 'sim004-fefo-sale-001',
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'cash_session_id' => null,
                'sale_number' => 'SL-SIM004-FEFO-001',
                'sale_date' => now()->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => $grandTotal,
                'notes' => 'Penjualan multi-batch untuk validasi FEFO ERP-SIM-004.',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $medicine->medicine_unit_id,
                    'quantity' => 15,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'notes' => 'Alokasi otomatis harus mengikuti FEFO.',
                ]],
            ],
            expectedStatuses: [201]
        );
        $sale = Sale::query()->where('sale_number', 'SL-SIM004-FEFO-001')->firstOrFail();
    }

    $remainingReference = 'ADJ-SIM004-FEFO-REMAIN-D030';
    if (StockMovement::query()->where('reference_number', $remainingReference)->doesntExist()) {
        $harness->scenario(
            'SIM004-STOCK-REMAINING-NEAR-EXPIRY',
            'Menyisakan satu batch near-expiry agar dashboard dan laporan tetap dapat dipantau',
            $admin,
            'POST',
            'stocks.adjustments.store',
            payload: [
                'idempotency_key' => strtolower($remainingReference),
                'branch_id' => $branch->id,
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->medicine_unit_id,
                'batch_number' => 'SIM004-FEFO-REMAIN-D030',
                'expired_at' => now()->addDays(30)->toDateString(),
                'received_at' => now()->toDateString(),
                'movement_type' => StockMovementType::AdjustmentIn->value,
                'quantity' => 1,
                'reference_number' => $remainingReference,
                'notes' => 'Saldo near-expiry untuk validasi monitoring setelah transaksi FEFO.',
            ],
            expectedStatuses: [201]
        );
    }

    $afterSaleSummary = $harness->scenario(
        'SIM004-EXPIRY-SUMMARY-AFTER',
        'Membaca ulang ringkasan monitoring kedaluwarsa setelah penjualan FEFO',
        $admin,
        'GET',
        'expired-products.summary',
        ['branch_id' => $branch->id]
    )->json('data');

    $nearExpiryRows = $harness->scenario(
        'SIM004-EXPIRY-DATATABLE',
        'Memastikan batch near-expiry tersedia pada laporan operasional',
        $admin,
        'GET',
        'expired-products.datatable',
        [
            'branch_id' => $branch->id,
            'status_ed' => 'near_expired',
            'start' => 0,
            'length' => 1000,
        ]
    )->json('data') ?? [];

    $saleItems = $sale->items()->orderBy('id')->get();
    $actualBatches = $saleItems->pluck('batch_number')->values()->all();
    $expectedBatches = [
        'SIM004-FEFO-D007',
        'SIM004-FEFO-D015',
        'SIM004-FEFO-D030',
        'SIM004-FEFO-D060',
        'SIM004-FEFO-D090',
    ];
    if ($actualBatches !== $expectedBatches) {
        throw new RuntimeException('Urutan FEFO tidak sesuai. Expected '.json_encode($expectedBatches).', actual '.json_encode($actualBatches).'.');
    }

    $expiredStock = MedicineStock::query()
        ->where('medicine_id', $medicine->id)
        ->where('batch_number', 'SIM004-FEFO-EXP')
        ->firstOrFail();
    $normalStock = MedicineStock::query()
        ->where('medicine_id', $medicine->id)
        ->where('batch_number', 'SIM004-FEFO-D180')
        ->firstOrFail();
    if ((float) $expiredStock->quantity !== 2.0 || (float) $normalStock->quantity !== 3.0) {
        throw new RuntimeException('Batch expired atau batch normal ikut terkonsumsi oleh penjualan FEFO.');
    }

    if ($saleItems->contains(fn ($item): bool => (float) $item->discount_percent !== 0.0 || (float) $item->discount_amount !== 0.0)) {
        throw new RuntimeException('Diskon otomatis muncul walaupun implementasi tidak memiliki policy diskon umur batch.');
    }

    $nearExpiryVisible = collect($nearExpiryRows)
        ->contains(fn (array $row): bool => ($row['medicine_name'] ?? null) === $medicine->name
            && ($row['status_ed'] ?? null) === 'near_expired');
    if (! $nearExpiryVisible) {
        throw new RuntimeException('Batch near-expiry produk SIM004 tidak ditemukan pada datatable monitoring.');
    }

    $settings = app(SystemSettingService::class)->values();
    $policy = [
        'default_fefo' => (bool) ($settings['default_fefo'] ?? false),
        'block_expired_medicine' => (bool) ($settings['block_expired_medicine'] ?? false),
        'expired_warning_days' => (int) ($settings['expired_warning_days'] ?? 0),
        'require_batch' => (bool) ($settings['require_batch'] ?? false),
        'require_expiry' => (bool) ($settings['require_expiry'] ?? false),
        'automatic_expiry_discount_tiers' => false,
    ];
    if (! $policy['default_fefo'] || ! $policy['block_expired_medicine'] || $policy['expired_warning_days'] !== 90) {
        throw new RuntimeException('Konfigurasi kebijakan inventory aktual tidak sesuai baseline simulasi.');
    }

    $evidence = [
        'status' => 'PASS',
        'executed_at' => now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'scenarios' => $harness->results(),
        'purchase_request' => [
            'number' => $approvedRequest->request_number,
            'status' => $approvedRequest->status->value,
        ],
        'policy' => $policy,
        'fefo' => [
            'product_code' => $medicine->code,
            'sale_number' => $sale->sale_number,
            'expected_batch_order' => $expectedBatches,
            'actual_batch_order' => $actualBatches,
            'expired_batch_remaining' => (float) $expiredStock->quantity,
            'normal_batch_remaining' => (float) $normalStock->quantity,
            'discount_percentages' => $saleItems->pluck('discount_percent')->map(fn ($value): float => (float) $value)->all(),
        ],
        'monitoring' => [
            'before_sale' => $beforeSaleSummary,
            'after_sale' => $afterSaleSummary,
            'near_expiry_product_visible' => $nearExpiryVisible,
        ],
        'audit' => [
            'sale_audit_count' => AuditLog::query()->where('auditable_type', Sale::class)->where('auditable_id', $sale->id)->count(),
            'purchase_request_audit_count' => AuditLog::query()->where('auditable_type', PurchaseRequest::class)->where('auditable_id', $approvedRequest->id)->count(),
            'stock_movement_count' => StockMovement::query()->where('medicine_id', $medicine->id)->count(),
        ],
    ];

    $outputDirectory = storage_path('app/private/simulation');
    if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0775, true) && ! is_dir($outputDirectory)) {
        throw new RuntimeException("Tidak dapat membuat direktori {$outputDirectory}.");
    }
    file_put_contents(
        $outputDirectory.'/erp-sim-004-policy-validation.json',
        json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL
    );

    fwrite(STDOUT, json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
    exit(0);
} catch (Throwable $throwable) {
    $failure = [
        'status' => 'FAIL',
        'executed_at' => now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'message' => $throwable->getMessage(),
        'file' => $throwable->getFile(),
        'line' => $throwable->getLine(),
        'scenarios' => $harness->results(),
    ];
    fwrite(STDERR, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
    exit(1);
}
