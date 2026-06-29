<?php

namespace App\Services\Master;

use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ReportService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $sales = $this->salesQuery($dateFrom, $dateTo, $branchId);
        $purchases = $this->purchasesQuery($dateFrom, $dateTo, $branchId);
        $prescriptions = $this->prescriptionsQuery($dateFrom, $dateTo, $branchId);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'sales_count' => (clone $sales)->count(),
            'sales_total' => round((float) (clone $sales)->sum('grand_total'), 2),
            'purchase_count' => (clone $purchases)->count(),
            'purchase_total' => round((float) (clone $purchases)->sum('grand_total'), 2),
            'prescription_count' => (clone $prescriptions)->count(),
            'prescription_pending' => (clone $prescriptions)->where('status', PrescriptionStatus::PendingVerification)->count(),
            'prescription_verified' => (clone $prescriptions)->where('status', PrescriptionStatus::Verified)->count(),
            'low_stock_count' => $this->lowStocksQuery($branchId)->count(),
            'near_expiry_count' => $this->nearExpiryQuery($branchId)->count(),
        ];
    }

    /**
     * @return Builder<Sale>
     */
    public function salesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return Sale::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name', 'cashier:id,name,email'])
            ->where('status', SaleStatus::Paid)
            ->whereBetween('sale_date', [$from->startOfDay(), $to->endOfDay()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('sale_date')
            ->latest('id');
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function lowStocksQuery(?string $branchId = null): Builder
    {
        return MedicineStock::query()
            ->select('medicine_stocks.*')
            ->with(['branch:id,code,name', 'medicine:id,barcode,name,minimum_stock,medicine_unit_id', 'medicine.unit:id,name,symbol'])
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->whereNull('medicines.deleted_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId))
            ->orderBy('medicine_stocks.quantity')
            ->orderBy('medicine_stocks.expired_at');
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function nearExpiryQuery(?string $branchId = null): Builder
    {
        return MedicineStock::query()
            ->with(['branch:id,code,name', 'medicine:id,barcode,name,medicine_unit_id', 'medicine.unit:id,name,symbol'])
            ->where('quantity', '>', 0)
            ->whereDate('expired_at', '>=', now()->toDateString())
            ->whereDate('expired_at', '<=', now()->addDays(90)->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->orderBy('expired_at')
            ->orderBy('id');
    }

    /**
     * @return Builder<PurchaseOrder>
     */
    private function purchasesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return PurchaseOrder::query()
            ->where('status', PurchaseStatus::Received)
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return Builder<Prescription>
     */
    private function prescriptionsQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return Prescription::query()
            ->whereBetween('prescription_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(?string $dateFrom, ?string $dateTo): array
    {
        $from = $dateFrom !== null && $dateFrom !== '' ? CarbonImmutable::parse($dateFrom) : now()->toImmutable()->startOfMonth();
        $to = $dateTo !== null && $dateTo !== '' ? CarbonImmutable::parse($dateTo) : now()->toImmutable();

        if ($from->greaterThan($to)) {
            return [$to, $from];
        }

        return [$from, $to];
    }
}
