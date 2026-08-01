<?php

declare(strict_types=1);

use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);
ini_set('memory_limit', '1024M');

final class ErpV22ExploratoryChaosHarness extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $results = [];

    private string $csrfToken;

    public function bootHarness(): void
    {
        $this->setUp();
        DB::disableQueryLog();
        $this->csrfToken = Str::random(40);
    }

    public function rotateBrowserContext(): void
    {
        $this->csrfToken = Str::random(40);
    }

    /**
     * @param  array<int, int>  $expectedStatuses
     * @param  array<string, mixed>  $payload
     */
    public function scenario(
        string $id,
        string $category,
        string $description,
        ?User $actor,
        string $method,
        string $routeName,
        array $routeParameters = [],
        array $payload = [],
        array $expectedStatuses = [200],
        ?int $lastActivity = null
    ): TestResponse {
        $startedAt = microtime(true);
        if ($actor === null) {
            $this->app['auth']->guard()->logout();
        } else {
            $this->actingAs($actor);
        }

        $this->withSession([
            '_token' => $this->csrfToken,
            'auth_last_activity' => $lastActivity ?? now()->timestamp,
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
        $passed = in_array($status, $expectedStatuses, true) && $status < 500;
        $isJson = str_contains(strtolower((string) $response->headers->get('Content-Type')), 'json');
        $this->results[] = [
            'id' => $id,
            'category' => $category,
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

    /** @param array<string, mixed> $details */
    public function observation(
        string $id,
        string $category,
        string $description,
        bool $passed,
        array $details = []
    ): void {
        $this->results[] = [
            'id' => $id,
            'category' => $category,
            'description' => $description,
            'actor' => 'simulation',
            'method' => 'OBSERVE',
            'route' => null,
            'status' => $passed ? 200 : 500,
            'expected' => [200],
            'passed' => $passed,
            'duration_ms' => 0,
            'details' => $details,
        ];

        if (! $passed) {
            throw new RuntimeException($id.' gagal: '.$description);
        }
    }

    /** @return list<array<string, mixed>> */
    public function results(): array
    {
        return $this->results;
    }
}

/** @return array<string, int> */
function chaosCounts(): array
{
    return [
        'purchase_requests' => DB::table('purchase_requests')->count(),
        'purchase_orders' => DB::table('purchase_orders')->count(),
        'goods_receipts' => DB::table('goods_receipts')->count(),
        'supplier_invoices' => DB::table('supplier_invoices')->count(),
        'supplier_payments' => DB::table('supplier_payments')->count(),
        'sales' => DB::table('sales')->count(),
        'return_orders' => DB::table('return_orders')->count(),
        'stock_movements' => DB::table('stock_movements')->count(),
        'financial_records' => DB::table('financial_records')->count(),
        'audit_logs' => DB::table('audit_logs')->count(),
    ];
}

/** @return array<string, int> */
function chaosIntegrity(): array
{
    return [
        'negative_stock' => DB::table('medicine_stocks')->where('quantity', '<', 0)->count(),
        'stock_movement_arithmetic_mismatch' => DB::table('stock_movements')
            ->whereRaw('ABS((quantity_before + quantity_change) - quantity_after) > 0.0001')
            ->count(),
        'duplicate_purchase_request_number' => DB::query()->fromSub(
            DB::table('purchase_requests')
                ->select('request_number')
                ->whereNotNull('request_number')
                ->groupBy('request_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_purchase_order_number' => DB::query()->fromSub(
            DB::table('purchase_orders')
                ->select('purchase_number')
                ->whereNotNull('purchase_number')
                ->groupBy('purchase_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_payment_number' => DB::query()->fromSub(
            DB::table('supplier_payments')
                ->select('payment_number')
                ->whereNotNull('payment_number')
                ->groupBy('payment_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_stock_movement_reference' => DB::query()->fromSub(
            DB::table('stock_movements')
                ->select('reference_number', 'medicine_stock_id', 'movement_type', 'quantity_change')
                ->whereNotNull('reference_number')
                ->groupBy('reference_number', 'medicine_stock_id', 'movement_type', 'quantity_change')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'unfinished_idempotency' => DB::table('transaction_idempotencies')
            ->where('status', '!=', 'completed')
            ->count(),
    ];
}

$harness = new ErpV22ExploratoryChaosHarness('runTest');
$harness->bootHarness();
$startedAt = microtime(true);
$runId = 'CHAOS-'.now()->format('YmdHis');
$evidenceDirectory = storage_path('app/private/simulation/erp-v22-009');
$evidencePath = $evidenceDirectory.'/exploratory-chaos-'.$runId.'.json';
$countsBefore = chaosCounts();
$integrityBefore = chaosIntegrity();

try {
    $admin = User::query()->where('email', 'admin.simulasi@apotek.local')->firstOrFail();
    $purchasing = User::query()->where('email', 'purchasing@apotek.local')->firstOrFail();
    $warehouseUser = User::query()->where('email', 'warehouse@apotek.local')->firstOrFail();
    $finance = User::query()->where('email', 'finance@apotek.local')->firstOrFail();
    $cashier = User::query()->where('email', 'cashier@apotek.local')->firstOrFail();
    $supervisor = User::query()->where('email', 'supervisor@apotek.local')->firstOrFail();
    $owner = User::query()->where('email', 'owner@apotek.local')->firstOrFail();
    $branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
    $warehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'GDG-SBY-01')->firstOrFail();
    $supplier = Supplier::query()->withoutGlobalScopes()->where('code', 'SUP-ENSEVAL')->firstOrFail();
    $medicine = Medicine::query()->withoutGlobalScopes()->where('code', 'PRD-PCT500')->firstOrFail();

    $basePrPayload = [
        'request_date' => now()->toDateString(),
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'priority' => 'normal',
        'estimated_needed_date' => now()->addDays(3)->toDateString(),
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'requested_quantity' => 3,
            'notes' => 'Chaos validation item.',
        ]],
    ];

    $spamNumber = 'PR-'.$runId.'-SAVE';
    $spamPayload = [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-save',
        'request_number' => $spamNumber,
        'notes' => 'User menekan tombol simpan berulang karena respons dianggap lambat.',
    ];
    $harness->scenario('CHAOS-001', 'double-click', 'Save pertama membuat tepat satu PR.', $purchasing, 'POST', 'purchase-requests.store', payload: $spamPayload, expectedStatuses: [201]);
    for ($attempt = 1; $attempt <= 8; $attempt++) {
        $harness->scenario(
            'CHAOS-002-'.$attempt,
            'spam-save',
            'Spam Save ke-'.$attempt.' ditolak tanpa dokumen tambahan.',
            $purchasing,
            'POST',
            'purchase-requests.store',
            payload: $spamPayload,
            expectedStatuses: [422]
        );
    }
    $spamRequest = PurchaseRequest::query()->where('request_number', $spamNumber)->firstOrFail();
    $harness->observation(
        'CHAOS-003',
        'duplicate-request',
        'Double click menghasilkan tepat satu Purchase Request.',
        PurchaseRequest::query()->where('request_number', $spamNumber)->count() === 1
    );
    $harness->scenario('CHAOS-004', 'refresh-after-save', 'Refresh detail setelah Save tidak mengulang mutation.', $purchasing, 'GET', 'purchase-requests.show', [$spamRequest]);
    $harness->scenario('CHAOS-005', 'submit', 'PR chaos diajukan melalui workflow normal.', $purchasing, 'POST', 'purchase-requests.submit', [$spamRequest], ['notes' => 'Ajukan setelah spam save terkontrol.']);
    $spamApproval = ApprovalRequest::query()
        ->where('approvable_type', PurchaseRequest::class)
        ->where('approvable_id', $spamRequest->id)
        ->latest('id')
        ->firstOrFail();
    $harness->scenario('CHAOS-006', 'approve', 'Supervisor menyetujui sekali.', $supervisor, 'POST', 'approvals.approve', [$spamApproval], ['approval_notes' => 'Disetujui sekali.']);
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $harness->scenario(
            'CHAOS-007-'.$attempt,
            'spam-approve',
            'Approve terminal ke-'.$attempt.' ditolak.',
            $supervisor,
            'POST',
            'approvals.approve',
            [$spamApproval],
            ['approval_notes' => 'Spam approve harus ditolak.'],
            [422]
        );
    }

    $rejectNumber = 'PR-'.$runId.'-REJECT';
    $rejectPayload = [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-reject',
        'request_number' => $rejectNumber,
        'notes' => 'Permintaan duplikatif yang akan ditolak supervisor.',
    ];
    $harness->scenario('CHAOS-008', 'reject', 'Membuat PR untuk jalur reject.', $purchasing, 'POST', 'purchase-requests.store', payload: $rejectPayload, expectedStatuses: [201]);
    $rejectRequest = PurchaseRequest::query()->where('request_number', $rejectNumber)->firstOrFail();
    $harness->scenario('CHAOS-009', 'reject', 'Mengajukan PR untuk reject.', $purchasing, 'POST', 'purchase-requests.submit', [$rejectRequest]);
    $rejectApproval = ApprovalRequest::query()
        ->where('approvable_type', PurchaseRequest::class)
        ->where('approvable_id', $rejectRequest->id)
        ->latest('id')
        ->firstOrFail();
    $harness->scenario('CHAOS-010', 'reject', 'Supervisor menolak sekali dengan alasan.', $supervisor, 'POST', 'approvals.reject', [$rejectApproval], ['approval_notes' => 'Kebutuhan tidak mendesak.']);
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $harness->scenario(
            'CHAOS-011-'.$attempt,
            'spam-reject',
            'Reject terminal ke-'.$attempt.' ditolak.',
            $supervisor,
            'POST',
            'approvals.reject',
            [$rejectApproval],
            ['approval_notes' => 'Spam reject harus ditolak.'],
            [422]
        );
    }

    $paidPayment = SupplierPayment::query()->where('status', 'paid')->latest('id')->firstOrFail();
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $harness->scenario(
            'CHAOS-012-'.$attempt,
            'spam-payment',
            'Settlement pembayaran terminal ke-'.$attempt.' ditolak.',
            $finance,
            'POST',
            'supplier-payments.settle',
            [$paidPayment],
            ['notes' => 'Settlement tidak boleh diposting ulang.'],
            [403, 422]
        );
    }

    $completedReturn = ReturnOrder::query()->where('status', 'completed')->latest('id')->firstOrFail();
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $harness->scenario(
            'CHAOS-013-'.$attempt,
            'spam-return',
            'Complete retur terminal ke-'.$attempt.' ditolak.',
            $admin,
            'POST',
            'returns.complete',
            [$completedReturn],
            ['notes' => 'Retur tidak boleh diposting ulang.'],
            [403, 422]
        );
    }

    $tabNumber = 'PR-'.$runId.'-TABS';
    $tabPayload = [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-tabs',
        'request_number' => $tabNumber,
        'notes' => 'Dokumen yang sama dibuka dari dua tab dan dua window.',
    ];
    $harness->rotateBrowserContext();
    $harness->scenario('CHAOS-014', 'multi-tab', 'Tab pertama menyimpan PR.', $purchasing, 'POST', 'purchase-requests.store', payload: $tabPayload, expectedStatuses: [201]);
    $harness->rotateBrowserContext();
    $harness->scenario('CHAOS-015', 'multi-window', 'Window kedua ditolak saat menyimpan nomor sama.', $purchasing, 'POST', 'purchase-requests.store', payload: $tabPayload, expectedStatuses: [422]);
    $tabRequest = PurchaseRequest::query()->where('request_number', $tabNumber)->firstOrFail();
    foreach (['back', 'forward', 'refresh-during', 'refresh-after'] as $index => $navigation) {
        $harness->scenario(
            'CHAOS-016-'.($index + 1),
            'browser-navigation',
            ucfirst($navigation).' membaca resource yang sama tanpa mutation.',
            $purchasing,
            'GET',
            'purchase-requests.show',
            [$tabRequest]
        );
    }
    $harness->scenario('CHAOS-017', 'cleanup-workflow', 'Requester membatalkan PR multi-tab melalui workflow.', $purchasing, 'POST', 'purchase-requests.cancel', [$tabRequest], ['reason' => 'Skenario multi-tab telah selesai.']);

    $harness->scenario(
        'CHAOS-018',
        'session-expired',
        'Request dengan session kedaluwarsa dihentikan.',
        $purchasing,
        'GET',
        'dashboard',
        expectedStatuses: [419],
        lastActivity: now()->subMinutes(config('session.lifetime') + 1)->timestamp
    );
    $harness->scenario(
        'CHAOS-019',
        'idle-timeout',
        'Idle timeout kedua tetap fail-closed.',
        $cashier,
        'GET',
        'sales.index',
        expectedStatuses: [419],
        lastActivity: now()->subMinutes(config('session.lifetime') + 5)->timestamp
    );

    $crashNumber = 'PR-'.$runId.'-CRASH';
    $crashPayload = [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-crash',
        'request_number' => $crashNumber,
        'notes' => 'Draft ditinggalkan ketika browser crash.',
    ];
    $harness->scenario('CHAOS-020', 'browser-crash', 'Draft tersimpan sebelum browser crash.', $purchasing, 'POST', 'purchase-requests.store', payload: $crashPayload, expectedStatuses: [201]);
    $crashRequest = PurchaseRequest::query()->where('request_number', $crashNumber)->firstOrFail();
    $harness->observation('CHAOS-021', 'internet-disconnect', 'Tidak ada request saat koneksi terputus; draft tetap utuh.', $crashRequest->status->value === 'draft');
    $harness->scenario('CHAOS-022', 'logout-other-tab', 'Logout dari tab lain mengakhiri session server.', $purchasing, 'POST', 'logout');
    $harness->scenario('CHAOS-023', 'logout-other-tab', 'Tab lama tidak dapat memakai session yang telah logout.', null, 'GET', 'purchase-requests.show', [$crashRequest], expectedStatuses: [401]);
    $harness->scenario('CHAOS-024', 'login-retry', 'Login ulang dapat membuka draft yang belum selesai.', $purchasing, 'GET', 'purchase-requests.show', [$crashRequest]);
    DB::disconnect();
    $harness->scenario('CHAOS-025', 'reconnect', 'Aplikasi pulih setelah koneksi database diputus terkontrol.', $owner, 'GET', 'dashboard');
    $harness->scenario('CHAOS-026', 'cleanup-workflow', 'Draft crash dibatalkan setelah reconnect.', $purchasing, 'POST', 'purchase-requests.cancel', [$crashRequest], ['reason' => 'Draft ditutup setelah recovery browser.']);

    $poSourceNumber = 'PR-'.$runId.'-PO-SOURCE';
    $poSourcePayload = [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-po-source',
        'request_number' => $poSourceNumber,
        'notes' => 'PR sumber untuk receiving sebelum approval.',
    ];
    $harness->scenario('CHAOS-027', 'out-of-order', 'Membuat PR sumber PO chaos.', $purchasing, 'POST', 'purchase-requests.store', payload: $poSourcePayload, expectedStatuses: [201]);
    $poSource = PurchaseRequest::query()->where('request_number', $poSourceNumber)->firstOrFail();
    $harness->scenario('CHAOS-028', 'out-of-order', 'Mengajukan PR sumber PO.', $purchasing, 'POST', 'purchase-requests.submit', [$poSource]);
    $poSourceApproval = ApprovalRequest::query()
        ->where('approvable_type', PurchaseRequest::class)
        ->where('approvable_id', $poSource->id)
        ->latest('id')
        ->firstOrFail();
    $harness->scenario('CHAOS-029', 'out-of-order', 'Supervisor menyetujui PR sumber PO.', $supervisor, 'POST', 'approvals.approve', [$poSourceApproval], ['approval_notes' => 'Hanya untuk validasi urutan PO.']);
    $poSource->refresh();
    $poItem = $poSource->items()->with('medicine')->firstOrFail();
    $poNumber = 'PO-'.$runId.'-OOO';
    $harness->scenario('CHAOS-030', 'out-of-order', 'Membuat draft PO yang belum diajukan.', $purchasing, 'POST', 'purchases.store', payload: [
        'idempotency_key' => strtolower($runId).'-po',
        'source_mode' => 'purchase_request',
        'purchase_request_id' => $poSource->id,
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'purchase_number' => $poNumber,
        'purchase_date' => now()->toDateString(),
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(30)->toDateString(),
        'salesman_name' => 'Chaos Operator',
        'order_method' => 'email',
        'payment_method' => 'credit',
        'paid_amount' => 0,
        'cash_amount' => 0,
        'bank_amount' => 0,
        'credit_note_usage_mode' => 'none',
        'credit_note_usage_amount' => 0,
        'admin_fee' => 0,
        'shipping_cost' => 0,
        'notes' => 'Draft untuk negative workflow.',
        'items' => [[
            'medicine_id' => $poItem->medicine_id,
            'unit_id' => $poItem->unit_id ?: $poItem->medicine->medicine_unit_id,
            'batch_number' => 'PLAN-'.$runId,
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => $poItem->requested_quantity,
            'unit_price' => max((float) ($poItem->medicine->manual_cost_reference ?: 1000), 1),
            'discount_percent' => 0,
            'notes' => 'Item draft chaos.',
        ]],
    ], expectedStatuses: [201]);
    $draftPurchase = PurchaseOrder::query()->where('purchase_number', $poNumber)->firstOrFail();
    $draftPurchaseItem = $draftPurchase->items()->firstOrFail();
    $harness->scenario('CHAOS-031', 'receiving-before-approval', 'Receiving dari Draft memicu compatibility auto-transition yang dapat diaudit.', $warehouseUser, 'POST', 'purchases.receive', [$draftPurchase], [
        'idempotency_key' => strtolower($runId).'-early-receive',
        'receipt_number' => 'GR-'.$runId.'-EARLY',
        'receipt_date' => now()->toDateString(),
        'supplier_invoice_number' => 'INV-'.$runId.'-EARLY',
        'check_product_match' => true,
        'check_qty_match' => true,
        'check_batch_match' => true,
        'check_expired_match' => true,
        'check_packaging_good' => true,
        'check_not_damaged' => true,
        'items' => [[
            'purchase_order_item_id' => $draftPurchaseItem->id,
            'received_quantity' => 1,
            'batch_number' => 'EARLY-'.$runId,
            'expired_at' => now()->addYear()->toDateString(),
            'item_condition' => 'good',
        ]],
    ], [200]);
    $draftPurchase->refresh();
    $autoTransitions = $draftPurchase->statusHistories()
        ->whereIn('action', ['auto_submitted', 'auto_approved', 'auto_ordered'])
        ->count();
    $harness->observation(
        'CHAOS-031-A',
        'receiving-before-approval',
        'Compatibility flow mencatat auto-submit, auto-approve, dan auto-order sebelum receiving.',
        $autoTransitions === 3,
        ['auto_transition_count' => $autoTransitions, 'status' => $draftPurchase->status->value]
    );
    $harness->scenario('CHAOS-032', 'cleanup-workflow', 'PO yang sudah diterima sebagian tidak dapat dibatalkan.', $purchasing, 'DELETE', 'purchases.destroy', [$draftPurchase], ['notes' => 'Negative receiving selesai.'], [403, 422]);

    $harness->scenario('CHAOS-033', 'payment-before-invoice', 'Payment dengan invoice yang belum ada ditolak.', $finance, 'POST', 'supplier-payments.store', payload: [
        'payment_number' => 'PAY-'.$runId.'-EARLY',
        'supplier_invoice_id' => 2147483647,
        'payment_date' => now()->toDateString(),
        'amount' => 1000,
        'payment_method' => 'transfer',
        'reference_number' => 'EARLY-'.$runId,
    ], expectedStatuses: [403, 422]);
    $harness->scenario('CHAOS-034', 'return-before-sale', 'Customer return tanpa transaksi sumber ditolak.', $admin, 'POST', 'returns.store', payload: [
        'idempotency_key' => strtolower($runId).'-return-early',
        'return_number' => 'RT-'.$runId.'-EARLY',
        'type' => 'sale',
        'sale_id' => 2147483647,
        'exchange_sale_id' => 2147483646,
        'return_date' => now()->toDateString(),
        'items' => [[
            'sale_item_id' => 2147483647,
            'quantity' => 1,
            'reason_code' => 'WRONG_ITEM',
        ]],
    ], expectedStatuses: [403, 422]);

    $invalidCases = [
        ['ZERO-QTY', ['items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'requested_quantity' => 0,
        ]]]],
        ['NEGATIVE-QTY', ['items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'requested_quantity' => -1,
        ]]]],
        ['EMPTY', ['branch_id' => null, 'warehouse_id' => null, 'items' => []]],
        ['LONG-NUMBER', ['request_number' => str_repeat('X', 101)]],
        ['INVALID-DATE', ['request_date' => '9999-99-99', 'estimated_needed_date' => '1900-01-01']],
        ['WHITESPACE', ['priority' => '   ', 'notes' => str_repeat(' ', 6000)]],
    ];
    foreach ($invalidCases as $index => [$label, $overrides]) {
        $harness->scenario(
            'CHAOS-035-'.($index + 1),
            'extreme-invalid',
            $label.' ditolak oleh validation boundary.',
            $purchasing,
            'POST',
            'purchase-requests.store',
            payload: array_replace_recursive($basePrPayload, [
                'idempotency_key' => strtolower($runId).'-invalid-'.$index,
                'request_number' => 'PR-'.$runId.'-'.$label,
            ], $overrides),
            expectedStatuses: [422]
        );
    }

    $extremeNumber = 'PR-'.$runId.'-MAX';
    $harness->scenario('CHAOS-036', 'extreme-valid', 'Quantity besar, Unicode, dan emoji diproses tanpa encoding error.', $purchasing, 'POST', 'purchase-requests.store', payload: [
        ...$basePrPayload,
        'idempotency_key' => strtolower($runId).'-max',
        'request_number' => $extremeNumber,
        'notes' => "Uji Unicode: Caf\u{00E9}, obat \u{03B1}, emoji \u{1F4A5}, dan whitespace   terkontrol.",
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'requested_quantity' => 999999,
            'notes' => "Unicode \u{2713} tetap tersimpan.",
        ]],
    ], expectedStatuses: [201]);
    $extremeRequest = PurchaseRequest::query()->where('request_number', $extremeNumber)->firstOrFail();
    $harness->scenario('CHAOS-037', 'extreme-valid', 'PR quantity ekstrem dibatalkan tanpa side effect inventory.', $purchasing, 'POST', 'purchase-requests.cancel', [$extremeRequest], ['reason' => 'Nilai ekstrem hanya untuk boundary validation.']);

    $previewCases = [
        ['ZERO-PRICE', 1, 0, 0, [200]],
        ['FULL-DISCOUNT', 1, 10000, 100, [200]],
        ['NEGATIVE-DISCOUNT', 1, 10000, -1, [422]],
        ['HUGE-VALUE', 1000000, 999999999999.99, 0, [200]],
    ];
    foreach ($previewCases as $index => [$label, $quantity, $price, $discount, $statuses]) {
        $response = $harness->scenario(
            'CHAOS-038-'.($index + 1),
            'pricing-extreme',
            $label.' diproses sesuai validation dan calculation boundary.',
            $cashier,
            'POST',
            'sales.tax-preview',
            payload: ['items' => [[
                'row_index' => 0,
                'medicine_id' => $medicine->id,
                'quantity' => $quantity,
                'unit_price' => $price,
                'discount_percent' => $discount,
            ]]],
            expectedStatuses: $statuses
        );
        if ($response->isOk()) {
            $grandTotal = (float) $response->json('data.grand_total');
            $harness->observation(
                'CHAOS-039-'.($index + 1),
                'pricing-extreme',
                $label.' menghasilkan total finite dan non-negative.',
                is_finite($grandTotal) && $grandTotal >= 0,
                ['grand_total' => $grandTotal]
            );
        }
    }
    $harness->scenario('CHAOS-040', 'quantity-zero', 'Sale quantity nol ditolak sebelum mutation.', $cashier, 'POST', 'sales.store', payload: [
        'idempotency_key' => strtolower($runId).'-sale-zero',
        'branch_id' => $branch->id,
        'sale_number' => 'SL-'.$runId.'-ZERO',
        'sale_date' => now()->toDateTimeString(),
        'payment_method' => 'cash',
        'paid_amount' => 0,
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'quantity' => 0,
            'unit_price' => 0,
            'discount_percent' => 100,
        ]],
    ], expectedStatuses: [422]);

    $nearExpiryStock = MedicineStock::query()
        ->where('quantity', '>', 0)
        ->whereDate('expired_at', '>=', now()->toDateString())
        ->orderBy('expired_at')
        ->firstOrFail();
    $harness->scenario('CHAOS-041', 'near-expired-during-pos', 'Kasir membuka pricing preview ketika near-expired aktif.', $cashier, 'POST', 'sales.tax-preview', payload: ['items' => [[
        'row_index' => 0,
        'medicine_id' => $nearExpiryStock->medicine_id,
        'quantity' => 1,
        'unit_price' => 10000,
        'discount_percent' => 0,
    ]]]);
    $harness->scenario('CHAOS-042', 'near-expired-report', 'Supervisor membaca near-expiry report pada waktu yang sama.', $supervisor, 'GET', 'reports.stocks.near-expiry.datatable', [
        'draw' => 1,
        'start' => 0,
        'length' => 25,
    ]);
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        $harness->scenario('CHAOS-043-'.$attempt, 'dashboard-read', 'Owner refresh dashboard saat histori bertambah.', $owner, 'GET', 'dashboard');
        $harness->scenario('CHAOS-044-'.$attempt, 'report-read', 'Auditor refresh ringkasan laporan saat histori bertambah.', $owner, 'GET', 'reports.summary', [
            'date_from' => now()->subMonth()->toDateString(),
            'date_to' => now()->addMonth()->toDateString(),
        ]);
    }

    $countsAfter = chaosCounts();
    $integrityAfter = chaosIntegrity();
    $harness->observation(
        'CHAOS-045',
        'financial-integrity',
        'Chaos live tidak mengubah financial record.',
        $countsAfter['financial_records'] === $countsBefore['financial_records']
    );
    $harness->observation(
        'CHAOS-046',
        'inventory-integrity',
        'Chaos live menambah tepat satu stock movement dari compatibility receiving yang sah.',
        $countsAfter['stock_movements'] === $countsBefore['stock_movements'] + 1
    );
    $harness->observation(
        'CHAOS-047',
        'business-integrity',
        'Invalid chaos tidak membuat Sales, Payment, Return, atau Invoice baru; hanya satu compatibility Receiving yang sah.',
        $countsAfter['sales'] === $countsBefore['sales']
            && $countsAfter['supplier_payments'] === $countsBefore['supplier_payments']
            && $countsAfter['return_orders'] === $countsBefore['return_orders']
            && $countsAfter['supplier_invoices'] === $countsBefore['supplier_invoices']
            && $countsAfter['goods_receipts'] === $countsBefore['goods_receipts'] + 1
    );
    foreach ($integrityAfter as $check => $count) {
        $harness->observation(
            'CHAOS-048-'.strtoupper(str_replace('_', '-', $check)),
            'integrity',
            $check.' tetap nol.',
            $count === 0,
            ['count' => $count]
        );
    }

    $results = $harness->results();
    $durations = collect($results)->pluck('duration_ms')->map(fn ($value): float => (float) $value)->sort()->values();
    $percentile = static function (float $value) use ($durations): float {
        if ($durations->isEmpty()) {
            return 0;
        }

        return (float) $durations[max((int) ceil(($value / 100) * $durations->count()) - 1, 0)];
    };
    $evidence = [
        'status' => collect($results)->every(fn (array $result): bool => (bool) $result['passed']) ? 'PASS' : 'FAIL',
        'run_id' => $runId,
        'started_at' => now()->subSeconds((int) (microtime(true) - $startedAt))->toISOString(),
        'completed_at' => now()->toISOString(),
        'duration_seconds' => round(microtime(true) - $startedAt, 2),
        'scenario_count' => count($results),
        'category_counts' => collect($results)->countBy('category')->all(),
        'counts_before' => $countsBefore,
        'counts_after' => $countsAfter,
        'count_delta' => collect($countsAfter)->mapWithKeys(
            fn (int $value, string $key): array => [$key => $value - $countsBefore[$key]]
        )->all(),
        'integrity_before' => $integrityBefore,
        'integrity_after' => $integrityAfter,
        'performance' => [
            'average_ms' => round((float) $durations->average(), 2),
            'p50_ms' => $percentile(50),
            'p95_ms' => $percentile(95),
            'max_ms' => $durations->isEmpty() ? 0 : (float) $durations->last(),
        ],
        'business_mutation_path' => 'HTTP route -> controller -> existing service',
        'results' => $results,
    ];

    File::ensureDirectoryExists($evidenceDirectory);
    File::put($evidencePath, json_encode(
        $evidence,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ).PHP_EOL);
    echo json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
    exit($evidence['status'] === 'PASS' ? 0 : 1);
} catch (Throwable $exception) {
    $failure = [
        'status' => 'FAIL',
        'run_id' => $runId,
        'failed_at' => now()->toISOString(),
        'duration_seconds' => round(microtime(true) - $startedAt, 2),
        'error' => $exception::class.': '.$exception->getMessage(),
        'counts_before' => $countsBefore,
        'counts_current' => chaosCounts(),
        'integrity_current' => chaosIntegrity(),
        'results' => $harness->results(),
    ];
    File::ensureDirectoryExists($evidenceDirectory);
    File::put(
        $evidenceDirectory.'/exploratory-chaos-'.$runId.'-failed.json',
        json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL
    );
    fwrite(STDERR, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL);
    exit(1);
}
