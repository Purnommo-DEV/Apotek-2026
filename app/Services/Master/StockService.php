<?php

namespace App\Services\Master;

use App\Enums\StockMovementType;
use App\Enums\StockOpnameStatus;
use App\Models\ApprovalRequest;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\IdempotencyService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\System\SystemSettingService;
use App\Support\TransactionRetry;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly ApprovalEngine $approvalEngine,
        private readonly SystemSettingService $systemSettingService,
        private readonly IdempotencyService $idempotencyService,
        private readonly TransactionRetry $transactionRetry
    ) {}

    /**
     * @return Builder<MedicineStock>
     */
    public function query(?string $branchId = null, ?string $medicineId = null, ?string $expiryStatus = null, string $strategy = 'fefo'): Builder
    {
        $nearExpiredDays = $this->nearExpiredDays();

        $query = MedicineStock::query()
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'medicine:id,barcode,name,minimum_stock,medicine_unit_id', 'medicine.unit:id,name,symbol'])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_id', $medicineId))
            ->when($expiryStatus === 'expired', fn (Builder $query) => $query->whereDate('expired_at', '<', now()->toDateString()))
            ->when($expiryStatus === 'near_expiry', fn (Builder $query) => $query
                ->whereDate('expired_at', '>=', now()->toDateString())
                ->whereDate('expired_at', '<=', now()->addDays($nearExpiredDays)->toDateString()))
            ->when($expiryStatus === 'available', fn (Builder $query) => $query->whereDate('expired_at', '>=', now()->toDateString()));

        if ($strategy === 'fifo') {
            return $query->orderByRaw('received_at is null')
                ->orderBy('received_at')
                ->orderBy('id');
        }

        return $query->orderBy('expired_at')
            ->orderByRaw('received_at is null')
            ->orderBy('received_at')
            ->orderBy('id');
    }

    /**
     * @return Builder<StockMovement>
     */
    public function movementQuery(?string $branchId = null, ?string $medicineId = null, ?string $movementType = null): Builder
    {
        return StockMovement::query()
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'medicine:id,barcode,name,medicine_unit_id', 'medicine.unit:id,name,symbol', 'creator:id,name,email'])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_id', $medicineId))
            ->when($movementType !== null && $movementType !== '', fn (Builder $query) => $query->where('movement_type', $movementType))
            ->latest('movement_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function adjust(array $data, User $actor): MedicineStock
    {
        $this->authorizeMutation($actor, $data['branch_id'] ?? null, 'stocks.approve');

        /** @var MedicineStock $stock */
        $stock = $this->idempotencyService->execute(
            'stock-adjustment:create',
            $data['idempotency_key'] ?? null,
            $actor,
            $data,
            fn (): MedicineStock => $this->applyAdjustment($data, $actor),
            'quantity'
        );

        return $stock->load(['branch', 'warehouse', 'medicine.unit']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function requestAdjustment(array $data, User $actor, ?StockOpname $opname = null, ?string $reason = null): ApprovalRequest
    {
        $this->authorizeMutation($actor, $data['branch_id'] ?? $opname?->branch_id, 'stocks.edit');

        return $this->approvalEngine->request(
            'inventory',
            'stock-adjustment',
            $actor,
            $opname,
            $data,
            $reason ?? 'Stock adjustment membutuhkan approval.'
        );
    }

    public function canApplyAdjustment(User $actor): bool
    {
        return $actor->hasPermission('stocks.approve')
            || $this->approvalEngine->canApprove($actor, 'inventory', 'stock-adjustment');
    }

    public function approveAdjustmentRequest(ApprovalRequest $approvalRequest, User $actor, ?string $notes = null): MedicineStock
    {
        if (! $approvalRequest->isAccessibleTo($actor)) {
            throw new AuthorizationException('Approval stock berada di luar cabang yang dapat diakses.');
        }

        if ($approvalRequest->module !== 'inventory' || $approvalRequest->action !== 'stock-adjustment') {
            throw ValidationException::withMessages([
                'approval_request' => 'Approval request bukan untuk stock adjustment.',
            ]);
        }

        if ($approvalRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'approval_request' => 'Approval request sudah diproses.',
            ]);
        }

        if (! $this->canApplyAdjustment($actor)) {
            throw ValidationException::withMessages([
                'approval_request' => 'User tidak memiliki hak approval stock adjustment.',
            ]);
        }

        return $this->transactionRetry->run(function () use ($approvalRequest, $actor, $notes): MedicineStock {
            $approvalRequest = ApprovalRequest::query()->lockForUpdate()->findOrFail($approvalRequest->id);
            if ($approvalRequest->module !== 'inventory' || $approvalRequest->action !== 'stock-adjustment') {
                throw ValidationException::withMessages([
                    'approval_request' => 'Approval request bukan untuk stock adjustment.',
                ]);
            }

            if ($approvalRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'approval_request' => 'Approval request sudah diproses.',
                ]);
            }

            $opname = $this->lockAndValidateOpnameSnapshot($approvalRequest);
            $stock = $this->applyAdjustment((array) $approvalRequest->payload, $actor);

            $approvalRequest->fill([
                'status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            if ($opname instanceof StockOpname) {
                $opname->fill([
                    'status' => StockOpnameStatus::Completed,
                    'completed_at' => now(),
                ])->save();
            }

            return $stock;
        }, 'approval_request');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyAdjustment(array $data, User $actor): MedicineStock
    {
        $this->validateAdjustmentTraceability($data);

        return DB::transaction(function () use ($data, $actor): MedicineStock {
            $stock = $this->inventoryEngine->findOrCreateStock($data, $actor);
            $stock->loadMissing('medicine');
            $unit = $this->unitConversionService->toBase($stock->medicine, $data['quantity'], $data['unit_id'] ?? null, 'stock');

            $movementType = StockMovementType::from($data['movement_type']);
            $quantity = (float) $unit['base_quantity'];
            $options = [
                'received_at' => $data['received_at'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'unit_id' => $unit['unit_id'],
                'unit_quantity' => (float) $data['quantity'],
                'conversion_factor' => $unit['conversion_factor'],
            ];

            $stock = match ($movementType) {
                StockMovementType::AdjustmentIn => $this->inventoryEngine->increase(array_replace($data, [
                    'quantity' => $quantity,
                ], $options), $movementType, $actor),
                StockMovementType::AdjustmentOut => $this->inventoryEngine->decrease(array_replace($data, [
                    'quantity' => $quantity,
                ], $options), $movementType, $actor),
                StockMovementType::Correction => $this->inventoryEngine->correct(array_replace($data, [
                    'quantity' => $quantity,
                ], $options), $movementType, $actor),
                default => throw ValidationException::withMessages([
                    'movement_type' => 'Jenis mutasi tidak valid untuk penyesuaian stok.',
                ]),
            };

            return $stock->load(['branch', 'medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function opname(array $data, User $actor): StockOpname
    {
        /** @var StockOpname $opname */
        $opname = $this->idempotencyService->execute(
            'stock-opname:create',
            $data['idempotency_key'] ?? null,
            $actor,
            $data,
            function () use ($data, $actor): StockOpname {
                $stock = MedicineStock::query()
                    ->with(['branch', 'medicine'])
                    ->lockForUpdate()
                    ->findOrFail($data['medicine_stock_id']);

                $this->authorizeMutation($actor, $stock->branch_id, 'stocks.edit');

                $before = (float) $stock->quantity;
                $unit = $this->unitConversionService->toBase($stock->medicine, $data['counted_quantity'], $data['unit_id'] ?? null, 'stock');
                $counted = (float) $unit['base_quantity'];
                $difference = $counted - $before;

                if (blank($data['notes'] ?? null)) {
                    throw ValidationException::withMessages([
                        'notes' => 'Alasan atau hasil pemeriksaan stock opname wajib diisi.',
                    ]);
                }

                $opname = StockOpname::query()->create([
                    'branch_id' => $stock->branch_id,
                    'created_by' => $actor->id,
                    'opname_number' => $this->nextOpnameNumber(),
                    'opname_date' => $data['opname_date'],
                    'status' => round($difference, 2) === 0.0 ? StockOpnameStatus::Completed : StockOpnameStatus::PendingApproval,
                    'notes' => $data['notes'] ?? null,
                    'completed_at' => round($difference, 2) === 0.0 ? now() : null,
                ]);

                $opname->items()->create([
                    'medicine_stock_id' => $stock->id,
                    'medicine_id' => $stock->medicine_id,
                    'batch_number' => $stock->batch_number,
                    'expired_at' => $stock->expired_at,
                    'system_quantity' => $before,
                    'counted_quantity' => $counted,
                    'difference_quantity' => $difference,
                    'notes' => $data['notes'] ?? null,
                ]);

                if (round($difference, 2) !== 0.0) {
                    $this->requestAdjustment([
                        'branch_id' => $stock->branch_id,
                        'medicine_id' => $stock->medicine_id,
                        'batch_number' => $stock->batch_number,
                        'expired_at' => $stock->expired_at?->toDateString(),
                        'received_at' => $stock->received_at?->toDateString(),
                        'movement_type' => StockMovementType::Correction->value,
                        'quantity' => $data['counted_quantity'],
                        'unit_id' => $unit['unit_id'],
                        'reference_number' => $opname->opname_number,
                        'notes' => $data['notes'] ?? 'Adjustment dari stock opname.',
                    ], $actor, $opname, "Selisih stock opname {$opname->opname_number}.");
                }

                return $opname->load(['branch', 'creator', 'items.medicine', 'items.stock']);
            },
            'medicine_stock_id'
        );

        return $opname->load(['branch', 'creator', 'items.medicine', 'items.stock']);
    }

    private function lockAndValidateOpnameSnapshot(ApprovalRequest $approvalRequest): ?StockOpname
    {
        $approvable = $approvalRequest->approvable;
        if (! $approvable instanceof StockOpname) {
            return null;
        }

        $opname = StockOpname::query()
            ->with('items')
            ->lockForUpdate()
            ->findOrFail($approvable->id);

        foreach ($opname->items as $item) {
            $stock = MedicineStock::query()->lockForUpdate()->findOrFail($item->medicine_stock_id);
            if (abs((float) $stock->quantity - (float) $item->system_quantity) <= 0.000001) {
                continue;
            }

            throw ValidationException::withMessages([
                'approval_request' => "Saldo batch {$item->batch_number} berubah setelah opname. Tolak approval ini dan lakukan penghitungan ulang.",
            ]);
        }

        return $opname;
    }

    /** @param array<string, mixed> $data */
    private function validateAdjustmentTraceability(array $data): void
    {
        $errors = [];

        if (blank($data['reference_number'] ?? null)) {
            $errors['reference_number'] = 'Nomor referensi penyesuaian stok wajib diisi.';
        }

        if (blank($data['notes'] ?? null)) {
            $errors['notes'] = 'Alasan penyesuaian stok wajib diisi.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function nextOpnameNumber(): string
    {
        return $this->documentNumberService->resolve(
            'stock-opname',
            null,
            'stock_opnames',
            'opname_number',
            null,
            Carbon::now()
        );
    }

    private function nearExpiredDays(): int
    {
        $configured = (int) ($this->systemSettingService->values()['expired_warning_days'] ?? 90);

        return max(1, $configured);
    }

    private function authorizeMutation(User $actor, mixed $branchId, string $permission): void
    {
        $actor->authorizeBranch($branchId);

        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengubah stok.');
        }
    }
}
