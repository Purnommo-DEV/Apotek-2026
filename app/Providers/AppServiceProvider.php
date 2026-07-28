<?php

namespace App\Providers;

use App\Enums\CashSessionStatus;
use App\Enums\CreditNoteStatus;
use App\Enums\MedicineStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierDebtStatus;
use App\Models\ApprovalRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\Doctor;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Models\DocumentSignature;
use App\Models\DocumentTemplate;
use App\Models\LoyaltyPointTransaction;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\PatientQueue;
use App\Models\PatientReceivable;
use App\Models\Permission;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\ProcurementLetter;
use App\Models\Promotion;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\StockOpnameItem;
use App\Models\StockReservation;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use App\Models\WarehouseTransfer;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\AttendanceRequestPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\BranchPolicy;
use App\Policies\CashSessionPolicy;
use App\Policies\CreditNotePolicy;
use App\Policies\DoctorPolicy;
use App\Policies\DocumentRegistryPolicy;
use App\Policies\DocumentSignaturePolicy;
use App\Policies\DocumentTemplatePolicy;
use App\Policies\LoyaltyPointTransactionPolicy;
use App\Policies\MedicalExaminationPolicy;
use App\Policies\MedicalRecordAttachmentPolicy;
use App\Policies\MedicinePolicy;
use App\Policies\MedicineStockPolicy;
use App\Policies\MembershipLevelPolicy;
use App\Policies\PatientMembershipPolicy;
use App\Policies\PatientPolicy;
use App\Policies\PatientQueuePolicy;
use App\Policies\PatientReceivablePolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PharmacistPolicy;
use App\Policies\PrescriptionPolicy;
use App\Policies\ProcurementLetterPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\PurchaseRequestPolicy;
use App\Policies\ReturnOrderPolicy;
use App\Policies\ReturnReasonPolicy;
use App\Policies\RolePolicy;
use App\Policies\SalePolicy;
use App\Policies\ShiftPolicy;
use App\Policies\SupplierDebtPolicy;
use App\Policies\SupplierInvoicePolicy;
use App\Policies\SupplierPaymentPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\SystemSettingPolicy;
use App\Policies\UserPolicy;
use App\Policies\WarehouseMappingPolicy;
use App\Policies\WarehousePolicy;
use App\Policies\WarehouseTransferPolicy;
use App\Services\DocumentPlatform\Application\DocumentPlatformBatchService;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\DocumentPlatform\Application\DocumentRendererRegistry;
use App\Services\DocumentPlatform\Infrastructure\DocumentPlatformArtifactStorage;
use App\Services\DocumentPlatform\Infrastructure\EloquentDocumentTemplateResolver;
use App\Services\DocumentPlatform\Infrastructure\ExistingDocumentPlatformRegistryAdapter;
use App\Services\DocumentPlatform\Infrastructure\LaravelDocumentPlatformTelemetryAdapter;
use App\Services\DocumentPlatform\Infrastructure\PrintFriendlyDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetDocumentWorkbookBuilder;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetPdfDocumentRenderer;
use App\Services\DocumentPlatform\Ports\DocumentArtifactStoragePort;
use App\Services\DocumentPlatform\Ports\DocumentPlatformRegistryPort;
use App\Services\DocumentPlatform\Ports\DocumentPlatformTelemetryPort;
use App\Services\DocumentPlatform\Ports\DocumentTemplateResolverPort;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\AuditTrailService;
use App\Services\Policy\Batch\EnterpriseBatchLifecycleService;
use App\Services\Policy\Support\PolicyFactCache;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;
use App\Services\Regulatory\Infrastructure\EloquentRegulatoryRuleProvider;
use App\Services\Regulatory\Infrastructure\ExistingDocumentNumberAdapter;
use App\Services\Regulatory\Infrastructure\ExistingDocumentRegistryAdapter;
use App\Services\Regulatory\Infrastructure\LaravelRegulatoryAuditAdapter;
use App\Services\Regulatory\Infrastructure\LaravelRegulatoryTelemetryAdapter;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Ports\RegulatoryDocumentNumberPort;
use App\Services\Regulatory\Ports\RegulatoryDocumentRegistryPort;
use App\Services\Regulatory\Ports\RegulatoryRuleProvider;
use App\Services\Regulatory\Ports\RegulatorySourceSnapshotProvider;
use App\Services\Regulatory\Ports\RegulatoryTelemetryPort;
use App\Services\System\SystemSettingService;
use App\Support\Audit\EnterpriseActorContext;
use App\Support\FormatterService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FormatterService::class, fn (): FormatterService => new FormatterService);
        $this->app->scoped(
            EnterpriseActorContext::class,
            fn ($app): EnterpriseActorContext => new EnterpriseActorContext($app->make(AuthFactory::class))
        );
        $this->app->scoped(
            AuditTrailService::class,
            fn ($app): AuditTrailService => new AuditTrailService($app->make(EnterpriseActorContext::class))
        );
        $this->app->scoped(PolicyFactCache::class, fn (): PolicyFactCache => new PolicyFactCache);
        $this->app->scoped(
            ReadOnlyPolicyEngine::class,
            fn ($app): ReadOnlyPolicyEngine => new ReadOnlyPolicyEngine(
                $app->make(SystemSettingService::class),
                $app->make(PolicyFactCache::class)
            )
        );
        $this->app->scoped(RegulatorySourceSnapshotProvider::class, PurchaseOrderSnapshotProvider::class);
        $this->app->scoped(RegulatoryRuleProvider::class, EloquentRegulatoryRuleProvider::class);
        $this->app->scoped(RegulatoryDocumentNumberPort::class, ExistingDocumentNumberAdapter::class);
        $this->app->scoped(RegulatoryDocumentRegistryPort::class, ExistingDocumentRegistryAdapter::class);
        $this->app->scoped(RegulatoryAuditPort::class, LaravelRegulatoryAuditAdapter::class);
        $this->app->scoped(RegulatoryTelemetryPort::class, LaravelRegulatoryTelemetryAdapter::class);
        $this->app->scoped(DocumentTemplateResolverPort::class, EloquentDocumentTemplateResolver::class);
        $this->app->scoped(DocumentArtifactStoragePort::class, DocumentPlatformArtifactStorage::class);
        $this->app->scoped(DocumentPlatformRegistryPort::class, ExistingDocumentPlatformRegistryAdapter::class);
        $this->app->scoped(DocumentPlatformTelemetryPort::class, LaravelDocumentPlatformTelemetryAdapter::class);
        $this->app->scoped(SpreadsheetDocumentWorkbookBuilder::class);
        $this->app->tag([
            SpreadsheetPdfDocumentRenderer::class,
            SpreadsheetDocumentRenderer::class,
            PrintFriendlyDocumentRenderer::class,
        ], 'document-platform.renderers');
        $this->app->scoped(
            DocumentRendererRegistry::class,
            fn ($app): DocumentRendererRegistry => new DocumentRendererRegistry(
                $app->tagged('document-platform.renderers')
            )
        );
        $this->app->scoped(DocumentPlatformService::class);
        $this->app->scoped(DocumentPlatformBatchService::class);

        if (config('cache.stores.recovery.driver') !== 'database') {
            return;
        }

        $connectionName = (string) config('cache.stores.recovery.connection', 'recovery_lock');
        if (config("database.connections.{$connectionName}") !== null) {
            return;
        }

        $defaultConnection = (string) config('database.default');
        $connection = config("database.connections.{$defaultConnection}");
        if (is_array($connection)) {
            config(["database.connections.{$connectionName}" => $connection]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $view->with('operationalNotifications', $user ? $this->operationalNotifications($user) : collect());
        });

        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(SystemSetting::class, SystemSettingPolicy::class);
        Gate::policy(SupplierDebt::class, SupplierDebtPolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(LoyaltyPointTransaction::class, LoyaltyPointTransactionPolicy::class);
        Gate::policy(Pharmacist::class, PharmacistPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Medicine::class, MedicinePolicy::class);
        Gate::policy(MembershipLevel::class, MembershipLevelPolicy::class);
        Gate::policy(PatientMembership::class, PatientMembershipPolicy::class);
        Gate::policy(MedicalExamination::class, MedicalExaminationPolicy::class);
        Gate::policy(MedicalRecordAttachment::class, MedicalRecordAttachmentPolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(CashSession::class, CashSessionPolicy::class);
        Gate::policy(CreditNote::class, CreditNotePolicy::class);
        Gate::policy(DocumentRegistry::class, DocumentRegistryPolicy::class);
        Gate::policy(DocumentSignature::class, DocumentSignaturePolicy::class);
        Gate::policy(DocumentTemplate::class, DocumentTemplatePolicy::class);
        Gate::policy(MedicineStock::class, MedicineStockPolicy::class);
        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(PatientQueue::class, PatientQueuePolicy::class);
        Gate::policy(PatientReceivable::class, PatientReceivablePolicy::class);
        Gate::policy(ProcurementLetter::class, ProcurementLetterPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(PurchaseRequest::class, PurchaseRequestPolicy::class);
        Gate::policy(SupplierInvoice::class, SupplierInvoicePolicy::class);
        Gate::policy(SupplierPayment::class, SupplierPaymentPolicy::class);
        Gate::policy(Prescription::class, PrescriptionPolicy::class);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(ReturnOrder::class, ReturnOrderPolicy::class);
        Gate::policy(ReturnReason::class, ReturnReasonPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(AttendanceRequest::class, AttendanceRequestPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(WarehouseMapping::class, WarehouseMappingPolicy::class);
        Gate::policy(WarehouseTransfer::class, WarehouseTransferPolicy::class);

        Gate::define('permission', function (User $user, string $permission): bool {
            return $user->hasPermission($permission);
        });

        Event::listen(Login::class, function (Login $event): void {
            app(AuditTrailService::class)->record(
                'auth.login',
                'login',
                (int) $event->user->id,
                'auth',
                null,
                null,
                ['email' => $event->user->email],
                'User login.'
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user === null) {
                return;
            }

            app(AuditTrailService::class)->record(
                'auth.logout',
                'logout',
                (int) $event->user->id,
                'auth',
                null,
                null,
                ['email' => $event->user->email],
                'User logout.'
            );
        });

        Event::listen('eloquent.created: '.StockMovement::class, function (StockMovement $movement): void {
            app(EnterpriseBatchLifecycleService::class)->recordMovement($movement);
        });

        Event::listen('eloquent.created: '.StockReservation::class, function (StockReservation $reservation): void {
            app(EnterpriseBatchLifecycleService::class)->recordReservation($reservation);
        });

        Event::listen('eloquent.updated: '.StockReservation::class, function (StockReservation $reservation): void {
            if ($reservation->wasChanged('status')) {
                app(EnterpriseBatchLifecycleService::class)->recordReservation($reservation);
            }
        });

        Event::listen('eloquent.updated: '.ReturnOrderItem::class, function (ReturnOrderItem $item): void {
            if ($item->wasChanged('disposition') && filled($item->disposition)) {
                app(EnterpriseBatchLifecycleService::class)->recordDisposition($item);
            }
        });

        Event::listen('eloquent.created: '.SupplierInvoice::class, function (SupplierInvoice $invoice): void {
            app(EnterpriseBatchLifecycleService::class)->recordSupplierInvoice($invoice);
        });

        Event::listen('eloquent.updated: '.SupplierInvoice::class, function (SupplierInvoice $invoice): void {
            if ($invoice->wasChanged([
                'status',
                'payment_status',
                'matching_status',
                'grand_total',
                'credit_note_amount',
                'paid_amount',
                'outstanding_amount',
            ])) {
                app(EnterpriseBatchLifecycleService::class)->recordSupplierInvoice($invoice);
            }
        });

        Event::listen('eloquent.created: '.SupplierPayment::class, function (SupplierPayment $payment): void {
            app(EnterpriseBatchLifecycleService::class)->recordSupplierPayment($payment);
        });

        Event::listen('eloquent.updated: '.SupplierPayment::class, function (SupplierPayment $payment): void {
            if ($payment->wasChanged([
                'status',
                'amount',
                'outstanding_before',
                'outstanding_after',
                'reference_number',
            ])) {
                app(EnterpriseBatchLifecycleService::class)->recordSupplierPayment($payment);
            }
        });

        Event::listen('eloquent.created: '.CreditNote::class, function (CreditNote $creditNote): void {
            app(EnterpriseBatchLifecycleService::class)->recordCreditNote($creditNote);
        });

        Event::listen('eloquent.updated: '.CreditNote::class, function (CreditNote $creditNote): void {
            if ($creditNote->wasChanged([
                'status',
                'initial_amount',
                'effective_date',
                'expired_at',
            ])) {
                app(EnterpriseBatchLifecycleService::class)->recordCreditNote($creditNote);
            }
        });

        Event::listen('eloquent.created: '.StockOpnameItem::class, function (StockOpnameItem $item): void {
            app(EnterpriseBatchLifecycleService::class)->recordStockOpnameItem($item);
        });

        Event::listen('eloquent.created: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });

        Event::listen('eloquent.updated: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });

        Event::listen('eloquent.deleted: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function operationalNotifications(User $user): Collection
    {
        try {
            $user->loadMissing(['roles.permissions', 'branches']);
            $primaryBranch = $user->branches->first(fn (Branch $branch): bool => (bool) ($branch->pivot?->is_primary ?? false))
                ?? $user->branches->first();
            $branchId = $primaryBranch?->id;
            $notifications = collect();
            $branchScope = fn ($query) => $branchId ? $query->where('branch_id', $branchId) : $query;
            $add = function (string $permission, string $route, int|float $count, string $title, string $message, string $severity = 'info') use ($user, $notifications): void {
                if ($count <= 0 || ! $user->hasPermission($permission) || ! Route::has($route)) {
                    return;
                }

                $notifications->push([
                    'type' => $severity,
                    'title' => $title,
                    'message' => $message,
                    'count' => $count,
                    'url' => route($route),
                ]);
            };

            if ($user->hasPermission('stocks.view')) {
                $nearExpiredDays = max(1, (int) (app(SystemSettingService::class)->values()['expired_warning_days'] ?? 90));
                $stockBase = MedicineStock::query()->where('quantity', '>', 0);
                $branchScope($stockBase);
                $expired = (clone $stockBase)->whereNotNull('expired_at')->whereDate('expired_at', '<', now()->toDateString())->count();
                $nearExpired = (clone $stockBase)->whereNotNull('expired_at')
                    ->whereDate('expired_at', '>=', now()->toDateString())
                    ->whereDate('expired_at', '<=', now()->addDays($nearExpiredDays)->toDateString())
                    ->count();
                $quarantineWarehouseIds = app(InventoryEngine::class)->quarantineWarehouseIds();
                $lowStock = MedicineStock::query()
                    ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
                    ->when($branchId, fn ($query) => $query->where('medicine_stocks.branch_id', $branchId))
                    ->where('medicines.status', MedicineStatus::Active->value)
                    ->where(function ($query): void {
                        $query->where('medicines.uses_expiry', false)
                            ->orWhereDate('medicine_stocks.expired_at', '>=', now()->toDateString());
                    })
                    ->when($quarantineWarehouseIds !== [], function ($query) use ($quarantineWarehouseIds): void {
                        $query->where(function ($scope) use ($quarantineWarehouseIds): void {
                            $scope->whereNull('medicine_stocks.warehouse_id')
                                ->orWhereNotIn('medicine_stocks.warehouse_id', $quarantineWarehouseIds);
                        });
                    })
                    ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
                    ->count();

                $add('stocks.view', 'expired-products.index', $expired, 'Produk sudah kedaluwarsa', "{$expired} batch perlu dipisahkan dari stok jual dan ditinjau.", 'error');
                $add('stocks.view', 'expired-products.index', $nearExpired, 'Produk mendekati kedaluwarsa', "{$nearExpired} batch akan kedaluwarsa dalam {$nearExpiredDays} hari. Tinjau FEFO dan rencana retur.", 'warning');
                $add('stocks.view', 'stocks.index', $lowStock, 'Stok minimum tercapai', "{$lowStock} stok produk berada pada atau di bawah batas minimum. Tinjau kebutuhan pembelian.", 'warning');
            }

            if ($user->hasPermission('purchases.view')) {
                $purchaseBase = PurchaseOrder::query()->whereIn('status', [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value]);
                $branchScope($purchaseBase);
                $pendingPurchase = (clone $purchaseBase)->count();
                $outstandingQty = (float) PurchaseOrderItem::query()
                    ->whereHas('purchaseOrder', function ($query) use ($branchId): void {
                        $query->whereIn('status', [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])
                            ->when($branchId, fn ($nested) => $nested->where('branch_id', $branchId));
                    })
                    ->selectRaw('COALESCE(SUM(CASE WHEN quantity > received_quantity THEN quantity - received_quantity ELSE 0 END), 0) AS outstanding')
                    ->value('outstanding');

                $add('purchases.view', 'purchases.index', $pendingPurchase, 'Pembelian belum diterima penuh', "{$pendingPurchase} Purchase Order masih menunggu penerimaan barang.", 'info');
                $add('purchases.view', 'purchases.index', $outstandingQty, 'Outstanding Receive', number_format($outstandingQty, 2, ',', '.').' unit masih belum diterima. Tinjau Purchase dan Goods Receive.', 'warning');
            }

            if ($user->hasPermission('returns.view')) {
                $supplierWaiting = ReturnOrder::query()
                    ->where('type', ReturnOrderType::Purchase->value)
                    ->whereIn('status', [ReturnOrderStatus::ReceivedBySupplier->value, ReturnOrderStatus::WaitingCreditNote->value]);
                $branchScope($supplierWaiting);
                $customerApproval = ReturnOrder::query()
                    ->where('type', ReturnOrderType::Sale->value)
                    ->whereIn('status', [ReturnOrderStatus::WaitingApproval->value, ReturnOrderStatus::Submitted->value, ReturnOrderStatus::WaitingPharmacistApproval->value, ReturnOrderStatus::WaitingOwnerApproval->value]);
                $branchScope($customerApproval);
                $customerInspection = ReturnOrder::query()
                    ->where('type', ReturnOrderType::Sale->value)
                    ->where('status', ReturnOrderStatus::Approved->value)
                    ->where(fn ($query) => $query->whereNull('inspection_status')->orWhere('inspection_status', 'waiting_inspection'));
                $branchScope($customerInspection);

                $add('returns.view', 'returns.index', (clone $supplierWaiting)->count(), 'Menunggu Credit Note supplier', 'Supplier telah menerima barang retur. Catat Credit Note saat dokumen supplier tersedia.', 'warning');
                $add('returns.view', 'returns.index', (clone $customerApproval)->count(), 'Customer Return menunggu persetujuan', 'Tinjau bukti transaksi dan alasan retur sebelum memberikan keputusan.', 'warning');
                $add('returns.view', 'returns.index', (clone $customerInspection)->count(), 'Customer Return menunggu pemeriksaan', 'Barang belum kembali menjadi stok. Lakukan pemeriksaan kondisi dan disposisi.', 'info');
            }

            if ($user->hasPermission('credit-notes.view')) {
                $creditNotes = CreditNote::query()
                    ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
                    ->whereNotNull('expired_at')
                    ->whereDate('expired_at', '>=', now()->toDateString())
                    ->whereDate('expired_at', '<=', now()->addDays(30)->toDateString());
                $branchScope($creditNotes);
                $add('credit-notes.view', 'credit-notes.index', (clone $creditNotes)->count(), 'Credit Note segera kedaluwarsa', 'Gunakan saldo yang masih tersedia sebelum tanggal kedaluwarsa.', 'warning');
            }

            if ($user->hasPermission('supplier-debts.view')) {
                $debts = SupplierDebt::query()
                    ->whereIn('status', [SupplierDebtStatus::Unpaid->value, SupplierDebtStatus::Partial->value, SupplierDebtStatus::Overdue->value])
                    ->where('remaining_amount', '>', 0)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<=', now()->addDays(7)->toDateString());
                $branchScope($debts);
                $add('supplier-debts.view', 'supplier-debts.index', (clone $debts)->count(), 'Hutang supplier mendekati jatuh tempo', 'Tinjau tagihan dan siapkan pembayaran atau penggunaan Credit Note.', 'warning');
            }

            if ($user->hasPermission('stocks.approve') || $user->hasPermission('sales.approve') || $user->hasPermission('returns.approve')) {
                $pendingApprovals = ApprovalRequest::query()->accessibleTo($user)->where('status', 'pending')->count();
                if ($pendingApprovals > 0 && Route::has('approvals.index')) {
                    $notifications->push([
                        'type' => 'warning',
                        'title' => 'Persetujuan menunggu keputusan',
                        'message' => "{$pendingApprovals} permintaan perlu ditinjau. Baca konteks dan catatan sebelum memutuskan.",
                        'count' => $pendingApprovals,
                        'url' => route('approvals.index'),
                    ]);
                }
            }

            if ($user->hasPermission('documents.view')) {
                $failedPrints = DocumentPrintHistory::query()
                    ->whereIn('status', ['failed', 'error'])
                    ->where('printed_at', '>=', now()->subDays(7))
                    ->count();
                $add('documents.view', 'documents.index', $failedPrints, 'Dokumen gagal dicetak', 'Periksa koneksi printer dan buka riwayat dokumen untuk mencoba kembali.', 'error');
            }

            if ($user->hasRole('kasir') && $user->hasPermission('cash.view')) {
                $cashBase = CashSession::query()->when($branchId, fn ($query) => $query->where('branch_id', $branchId));
                $openToday = (clone $cashBase)->whereDate('cash_date', now()->toDateString())->where('status', CashSessionStatus::Open->value)->exists();
                $staleOpen = (clone $cashBase)->whereDate('cash_date', '<', now()->toDateString())->where('status', CashSessionStatus::Open->value)->count();
                if (! $openToday && Route::has('cash.index')) {
                    $notifications->prepend([
                        'type' => 'warning',
                        'title' => 'Kas hari ini belum dibuka',
                        'message' => 'Lakukan Open Cash sebelum memulai penjualan.',
                        'count' => 1,
                        'url' => route('cash.index'),
                    ]);
                }
                $add('cash.view', 'cash.index', $staleOpen, 'Kas operasional belum ditutup', 'Terdapat sesi kas hari sebelumnya yang masih aktif. Tinjau dan tutup sesuai prosedur.', 'error');
            }

            return $notifications->take(12)->values();
        } catch (\Throwable) {
            return collect();
        }
    }
}
