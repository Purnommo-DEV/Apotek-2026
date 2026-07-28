<?php

declare(strict_types=1);

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class ErpV22FinalGreenfieldSupplementHarness extends Tests\TestCase
{
    /** @var list<array<string, mixed>> */
    private array $scenarios = [];

    private string $csrfToken;

    public function bootHarness(): void
    {
        $this->setUp();
        $this->csrfToken = Str::random(40);
    }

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
        $this->scenarios[] = [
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
    public function scenarios(): array
    {
        return $this->scenarios;
    }
}

$harness = new ErpV22FinalGreenfieldSupplementHarness('runTest');
$harness->bootHarness();
$startedAt = microtime(true);
$evidencePath = storage_path('app/private/simulation/erp-v22-008/multi-supplier-supplement.json');

try {
    $purchasing = User::query()->where('email', 'purchasing@apotek.local')->firstOrFail();
    $supervisor = User::query()->where('email', 'supervisor@apotek.local')->firstOrFail();
    $branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
    $warehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'GDG-SBY-01')->firstOrFail();
    $supplier = Supplier::query()->withoutGlobalScopes()->where('code', 'SUP-APL')->firstOrFail();
    $medicine = Medicine::query()->withoutGlobalScopes()->where('code', 'PRD-MASK')->firstOrFail();

    $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-V22-MULTI-SUP-001')->first();
    if (! $purchaseRequest instanceof PurchaseRequest) {
        $harness->scenario(
            'V22-SUP-PR-CREATE',
            'Purchasing membuat PR untuk kebutuhan masker dari supplier alternatif.',
            $purchasing,
            'POST',
            'purchase-requests.store',
            payload: [
                'idempotency_key' => 'v22-multi-supplier-pr-001',
                'request_number' => 'PR-V22-MULTI-SUP-001',
                'request_date' => now()->toDateString(),
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'priority' => 'normal',
                'estimated_needed_date' => now()->addDays(5)->toDateString(),
                'notes' => 'Diversifikasi pasokan masker untuk mengurangi ketergantungan satu distributor.',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $medicine->medicine_unit_id,
                    'requested_quantity' => 25,
                    'notes' => 'Kebutuhan operasional cabang.',
                ]],
            ],
            expectedStatuses: [201]
        );
        $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-V22-MULTI-SUP-001')->firstOrFail();
    }

    if ($purchaseRequest->status->value === 'draft') {
        $harness->scenario(
            'V22-SUP-PR-SUBMIT',
            'Purchasing mengajukan PR supplier alternatif.',
            $purchasing,
            'POST',
            'purchase-requests.submit',
            [$purchaseRequest],
            ['notes' => 'Mohon verifikasi kebutuhan dan diversifikasi supplier.']
        );
        $purchaseRequest->refresh();
    }

    if ($purchaseRequest->status->value === 'waiting_approval') {
        $approval = ApprovalRequest::query()
            ->where('approvable_type', PurchaseRequest::class)
            ->where('approvable_id', $purchaseRequest->id)
            ->latest('id')
            ->firstOrFail();
        $harness->scenario(
            'V22-SUP-PR-APPROVE',
            'Supervisor menyetujui PR supplier alternatif.',
            $supervisor,
            'POST',
            'approvals.approve',
            [$approval],
            ['approval_notes' => 'Kebutuhan wajar dan supplier alternatif telah terdaftar.']
        );
        $purchaseRequest->refresh();
    }

    $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-V22-APL-001')->first();
    if (! $purchase instanceof PurchaseOrder) {
        $requestItem = $purchaseRequest->items()->with('medicine')->firstOrFail();
        $harness->scenario(
            'V22-SUP-PO-CREATE',
            'Purchasing mengonversi PR menjadi PO untuk supplier kedua.',
            $purchasing,
            'POST',
            'purchases.store',
            payload: [
                'idempotency_key' => 'v22-multi-supplier-po-001',
                'source_mode' => 'purchase_request',
                'purchase_request_id' => $purchaseRequest->id,
                'branch_id' => $branch->id,
                'supplier_id' => $supplier->id,
                'purchase_number' => 'PO-V22-APL-001',
                'purchase_date' => now()->toDateString(),
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'salesman_name' => 'Andi Prasetyo',
                'order_method' => 'email',
                'payment_method' => 'credit',
                'paid_amount' => 0,
                'cash_amount' => 0,
                'bank_amount' => 0,
                'credit_note_usage_mode' => 'none',
                'credit_note_usage_amount' => 0,
                'admin_fee' => 0,
                'shipping_cost' => 0,
                'notes' => 'PO supplier kedua untuk validasi multi-supplier.',
                'items' => [[
                    'medicine_id' => $requestItem->medicine_id,
                    'unit_id' => $requestItem->unit_id ?: $requestItem->medicine->medicine_unit_id,
                    'batch_number' => 'PLAN-APL-MASK-001',
                    'expired_at' => now()->addYear()->toDateString(),
                    'quantity' => (float) $requestItem->requested_quantity,
                    'unit_price' => max((float) ($requestItem->medicine->manual_cost_reference ?: 1000), 1),
                    'discount_percent' => 0,
                    'notes' => 'Pasokan alternatif yang masih menunggu pengiriman.',
                ]],
            ],
            expectedStatuses: [201]
        );
        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-V22-APL-001')->firstOrFail();
    }

    if ($purchase->status->value === 'draft') {
        $harness->scenario(
            'V22-SUP-PO-SUBMIT',
            'Purchasing mengajukan PO supplier kedua.',
            $purchasing,
            'POST',
            'purchases.submit',
            [$purchase],
            ['notes' => 'PO supplier alternatif siap diverifikasi.']
        );
        $purchase->refresh();
    }

    if ($purchase->status->value === 'submitted') {
        $harness->scenario(
            'V22-SUP-PO-APPROVE',
            'Supervisor menyetujui PO supplier kedua.',
            $supervisor,
            'POST',
            'purchases.approve',
            [$purchase],
            ['notes' => 'Harga, jumlah, dan supplier alternatif disetujui.']
        );
        $purchase->refresh();
    }

    if ($purchase->status->value === 'approved') {
        $harness->scenario(
            'V22-SUP-PO-ORDER',
            'Purchasing mengirim PO ke supplier kedua.',
            $purchasing,
            'POST',
            'purchases.order',
            [$purchase],
            ['notes' => 'PO dikirim melalui email resmi supplier.']
        );
        $purchase->refresh();
    }

    $supplierCoverage = PurchaseOrder::query()
        ->withoutGlobalScopes()
        ->whereNull('deleted_at')
        ->distinct()
        ->count('supplier_id');
    if ($supplierCoverage < 2) {
        throw new RuntimeException('Coverage multi-supplier belum mencapai dua supplier berbeda.');
    }

    $evidence = [
        'status' => 'PASS',
        'validated_at' => now()->toISOString(),
        'duration_seconds' => round(microtime(true) - $startedAt, 2),
        'scenarios' => $harness->scenarios(),
        'purchase_order' => [
            'number' => $purchase->purchase_number,
            'status' => $purchase->status->value,
            'supplier_code' => $supplier->code,
        ],
        'distinct_purchase_order_suppliers' => $supplierCoverage,
        'business_mutation_path' => 'HTTP route -> controller -> existing service',
    ];
    File::ensureDirectoryExists(dirname($evidencePath));
    File::put($evidencePath, json_encode(
        $evidence,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ).PHP_EOL);
    echo json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, json_encode([
        'status' => 'FAIL',
        'error' => $exception->getMessage(),
        'scenarios' => $harness->scenarios(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    exit(1);
}
