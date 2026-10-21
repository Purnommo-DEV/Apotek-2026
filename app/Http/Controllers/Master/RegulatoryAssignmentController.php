<?php

namespace App\Http\Controllers\Master;

use App\Enums\RegulatoryMasterStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Regulatory\StoreRegulatoryAssignmentRequest;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryLegalSource;
use App\Models\RegulatoryRule;
use App\Services\Regulatory\Application\RegulatoryMasterService;
use App\Services\Regulatory\Application\RegulatoryOperationContextFactory;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Support\FormatterService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class RegulatoryAssignmentController extends Controller
{
    public function index(Request $request, FormatterService $formatter): View
    {
        $search = trim($request->string('q')->toString());
        $assignmentStatus = $request->string('assignment_status')->toString();
        $productCategoryId = $request->integer('product_category_id') ?: null;
        $regulatoryCategoryId = $request->integer('regulatory_category_id') ?: null;
        $operationalTimezone = (string) $formatter->javascriptConfig()['timezone'];
        $effectiveDate = now($operationalTimezone)->toDateString();
        $activeAt = $this->activeAt($effectiveDate);

        $products = Medicine::query()
            ->with([
                'category:id,code,name',
                'regulatoryAssignments' => fn ($query) => $query
                    ->with(['category', 'expectedDocumentType', 'legalSource', 'verifier:id,name'])
                    ->latest('id'),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhereHas('category', fn (Builder $category): Builder => $category
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('code', 'like', "%{$search}%"));
                });
            })
            ->when($productCategoryId !== null, fn (Builder $query): Builder => $query
                ->where('medicine_category_id', $productCategoryId))
            ->when($regulatoryCategoryId !== null, fn (Builder $query): Builder => $query
                ->whereHas('regulatoryAssignments', fn (Builder $assignment): Builder => $assignment
                    ->where('regulatory_category_id', $regulatoryCategoryId)))
            ->when($assignmentStatus === 'missing', fn (Builder $query): Builder => $query
                ->whereDoesntHave('regulatoryAssignments'))
            ->when(
                in_array($assignmentStatus, array_column(RegulatoryMasterStatus::cases(), 'value'), true),
                fn (Builder $query): Builder => $query->whereHas(
                    'regulatoryAssignments',
                    fn (Builder $assignment): Builder => $assignment->where('status', $assignmentStatus)
                )
            )
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $selectedProductId = $request->integer('product') ?: null;
        $selectedProduct = $selectedProductId === null
            ? null
            : Medicine::query()
                ->with([
                    'category:id,code,name',
                    'regulatoryAssignments' => fn ($query) => $query
                        ->with(['category', 'expectedDocumentType', 'legalSource', 'verifier:id,name'])
                        ->latest('id'),
                ])
                ->findOrFail($selectedProductId);

        $activeRules = RegulatoryRule::query()
            ->with(['category', 'documentType', 'legalSource'])
            ->where('source_intent', PurchaseOrderSnapshotProvider::INTENT)
            ->tap($activeAt)
            ->whereHas('category', $activeAt)
            ->whereHas('legalSource', $activeAt)
            ->whereHas('documentType', fn (Builder $query): Builder => $query->where('is_active', true))
            ->orderBy('rule_code')
            ->get();

        $legalSources = RegulatoryLegalSource::query()
            ->tap($activeAt)
            ->orderBy('code')
            ->get();

        $activeAssignmentQuery = fn (Builder $query): Builder => $query
            ->tap($activeAt)
            ->whereNotNull('verified_at')
            ->whereNotNull('evidence_reference')
            ->whereHas('category', $activeAt)
            ->whereHas('legalSource', $activeAt);

        return view('master.regulatory-assignments.index', [
            'products' => $products,
            'selectedProduct' => $selectedProduct,
            'productCategories' => MedicineCategory::query()->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name']),
            'regulatoryCategories' => $activeRules->pluck('category')->filter()->unique('id')->sortBy('name')->values(),
            'activeRules' => $activeRules,
            'rulesByRoute' => $activeRules->groupBy(
                fn (RegulatoryRule $rule): string => $rule->regulatory_category_id.':'.$rule->document_type_id
            ),
            'legalSources' => $legalSources,
            'statusOptions' => RegulatoryMasterStatus::cases(),
            'effectiveDate' => $effectiveDate,
            'readiness' => [
                'products' => Medicine::query()->count(),
                'products_with_active_assignment' => Medicine::query()
                    ->whereHas('regulatoryAssignments', $activeAssignmentQuery)
                    ->count(),
                'active_assignments' => RegulatoryAssignment::query()
                    ->tap($activeAssignmentQuery)
                    ->count(),
                'active_rules' => $activeRules->count(),
                'active_legal_sources' => $legalSources->count(),
            ],
        ]);
    }

    public function store(
        StoreRegulatoryAssignmentRequest $request,
        RegulatoryMasterService $masterService,
        RegulatoryOperationContextFactory $contexts
    ): RedirectResponse {
        $validated = $request->validated();
        $rule = RegulatoryRule::query()
            ->with(['category', 'documentType'])
            ->findOrFail((int) $validated['regulatory_rule_id']);

        try {
            $assignment = $masterService->createDraft(
                RegulatoryAssignment::class,
                [
                    'medicine_id' => (int) $validated['medicine_id'],
                    'regulatory_category_id' => (int) $rule->regulatory_category_id,
                    'expected_document_type_id' => (int) $rule->document_type_id,
                    'legal_source_id' => (int) $validated['legal_source_id'],
                    'version' => trim((string) $validated['version']),
                    'effective_from' => $validated['effective_from'],
                    'effective_until' => $validated['effective_until'] ?? null,
                    'evidence_reference' => trim((string) $validated['evidence_reference']),
                    'regulatory_identity' => filled($validated['regulatory_identity'] ?? null)
                        ? trim((string) $validated['regulatory_identity'])
                        : null,
                    'priority' => (int) $validated['priority'],
                    'exclusivity_group' => $rule->exclusivity_group,
                    'facts' => null,
                    'notes' => filled($validated['notes'] ?? null)
                        ? trim((string) $validated['notes'])
                        : null,
                ],
                $contexts->make(
                    mode: 'generate',
                    intent: 'regulatory.master.assignment',
                    idempotencyKey: 'regulatory-assignment:create:'.(int) $validated['medicine_id'].':'.trim((string) $validated['version'])
                )
            );
        } catch (RegulatoryException $exception) {
            return $this->failed($request, $exception, (int) $validated['medicine_id']);
        }

        return $this->toProduct((int) $assignment->medicine_id)
            ->with('success', 'Regulatory Assignment berhasil dibuat sebagai Draf. Ajukan untuk verifikasi sebelum aktivasi.');
    }

    public function submitForReview(
        Request $request,
        RegulatoryAssignment $regulatoryAssignment,
        RegulatoryMasterService $masterService,
        RegulatoryOperationContextFactory $contexts
    ): RedirectResponse {
        try {
            $masterService->submitForReview(
                $regulatoryAssignment,
                $contexts->make(
                    mode: 'generate',
                    intent: 'regulatory.master.assignment',
                    idempotencyKey: 'regulatory-assignment:review:'.$regulatoryAssignment->id
                )
            );
        } catch (RegulatoryException $exception) {
            return $this->failed($request, $exception, (int) $regulatoryAssignment->medicine_id);
        }

        return $this->toProduct((int) $regulatoryAssignment->medicine_id)
            ->with('success', 'Regulatory Assignment diajukan dan sekarang menunggu verifikasi.');
    }

    public function activate(
        Request $request,
        RegulatoryAssignment $regulatoryAssignment,
        RegulatoryMasterService $masterService,
        RegulatoryOperationContextFactory $contexts
    ): RedirectResponse {
        if ($regulatoryAssignment->status !== RegulatoryMasterStatus::UnderReview) {
            return $this->toProduct((int) $regulatoryAssignment->medicine_id)
                ->with('error', 'Assignment harus berstatus Menunggu Verifikasi sebelum dapat diaktifkan.');
        }

        try {
            $masterService->activate(
                $regulatoryAssignment,
                $contexts->make(
                    mode: 'generate',
                    intent: 'regulatory.master.assignment',
                    idempotencyKey: 'regulatory-assignment:activate:'.$regulatoryAssignment->id
                )
            );
        } catch (RegulatoryException $exception) {
            return $this->failed($request, $exception, (int) $regulatoryAssignment->medicine_id);
        }

        return $this->toProduct((int) $regulatoryAssignment->medicine_id)
            ->with('success', 'Regulatory Assignment berhasil diverifikasi dan diaktifkan.');
    }

    public function suspend(
        Request $request,
        RegulatoryAssignment $regulatoryAssignment,
        RegulatoryMasterService $masterService,
        RegulatoryOperationContextFactory $contexts
    ): RedirectResponse {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Alasan penangguhan wajib diisi.',
        ]);

        try {
            $masterService->suspend(
                $regulatoryAssignment,
                trim((string) $validated['reason']),
                $contexts->make(
                    mode: 'generate',
                    intent: 'regulatory.master.assignment',
                    idempotencyKey: 'regulatory-assignment:suspend:'.$regulatoryAssignment->id
                )
            );
        } catch (RegulatoryException $exception) {
            return $this->failed($request, $exception, (int) $regulatoryAssignment->medicine_id);
        }

        return $this->toProduct((int) $regulatoryAssignment->medicine_id)
            ->with('success', 'Regulatory Assignment berhasil ditangguhkan. Riwayat tetap tersimpan.');
    }

    /**
     * @return \Closure(Builder): Builder
     */
    private function activeAt(string $effectiveDate): \Closure
    {
        return static fn (Builder $query): Builder => $query
            ->where('status', RegulatoryMasterStatus::Active->value)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function (Builder $period) use ($effectiveDate): void {
                $period->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveDate);
            });
    }

    private function failed(
        Request $request,
        RegulatoryException $exception,
        int $medicineId
    ): RedirectResponse {
        Log::channel('regulatory')->warning('regulatory.assignment.ui_failed', [
            'reason_code' => $exception->reasonCode,
            'medicine_id' => $medicineId,
            'user_id' => $request->user()?->id,
            'context' => $exception->context,
        ]);

        return $this->toProduct($medicineId)
            ->withInput()
            ->with('error', $this->friendlyMessage($exception));
    }

    private function friendlyMessage(RegulatoryException $exception): string
    {
        return match ($exception->reasonCode) {
            'REG.MASTER.EVIDENCE_REQUIRED' => 'Referensi evidence wajib tersedia sebelum assignment dapat diproses.',
            'REG.MASTER.EFFECTIVE_OVERLAP' => 'Periode assignment bertumpang tindih dengan assignment aktif. Tangguhkan versi aktif atau sesuaikan periode.',
            'REG.MASTER.LEGAL_SOURCE_INACTIVE' => 'Legal Source belum aktif atau sudah tidak berlaku.',
            'REG.MASTER.INVALID_TRANSITION' => 'Status assignment sudah berubah. Muat ulang halaman dan periksa status terbaru.',
            'REG.MASTER.REASON_REQUIRED' => 'Alasan penangguhan wajib diisi.',
            'REG.SECURITY.HUMAN_APPROVER_REQUIRED' => 'Aktivasi harus dilakukan oleh pengguna yang dapat dipertanggungjawabkan.',
            'REG.SECURITY.PERMISSION_DENIED' => 'Anda tidak memiliki hak untuk mengelola Regulatory Assignment.',
            default => 'Regulatory Assignment belum dapat diproses. Periksa master, evidence, tanggal efektif, dan statusnya.',
        };
    }

    private function toProduct(int $medicineId): RedirectResponse
    {
        return redirect(route('regulatory-assignments.index', [
            'product' => $medicineId,
        ]).'#assignment-detail');
    }
}
