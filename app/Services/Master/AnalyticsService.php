<?php

namespace App\Services\Master;

use App\Enums\SaleStatus;
use App\Models\MedicalExamination;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(?string $from = null, ?string $to = null, ?string $branchId = null): array
    {
        $fromDate = $from ?: now()->subDays(6)->toDateString();
        $toDate = $to ?: now()->toDateString();

        $salesByDate = $this->salesByDate($fromDate, $toDate, $branchId);
        $examinationsByDate = $this->examinationsByDate($fromDate, $toDate, $branchId);
        $patientsByDate = $this->patientsByDate($fromDate, $toDate);
        $topMedicines = $this->topMedicines($fromDate, $toDate, $branchId);
        $topDoctors = $this->topDoctors($fromDate, $toDate, $branchId);
        $lowStocks = $this->lowStocks($branchId);
        $expiredStocks = $this->expiredStocks($branchId);
        $cards = [
            'sales_count' => (int) $salesByDate->sum('count'),
            'revenue_total' => round((float) $salesByDate->sum('revenue'), 2),
            'examinations_count' => (int) $examinationsByDate->sum('count'),
            'patients_count' => (int) $patientsByDate->sum('count'),
            'low_stock_count' => $lowStocks->count(),
            'expired_stock_count' => $expiredStocks->count(),
        ];

        return [
            'cards' => $cards,
            'charts' => [
                'sales' => $this->chartRows($salesByDate, 'count'),
                'revenue' => $this->chartRows($salesByDate, 'revenue'),
                'examinations' => $this->chartRows($examinationsByDate, 'count'),
                'patients' => $this->chartRows($patientsByDate, 'count'),
            ],
            'tables' => [
                'top_medicines' => $topMedicines,
                'top_doctors' => $topDoctors,
                'low_stocks' => $lowStocks->take(10)->values(),
                'expired_stocks' => $expiredStocks->take(10)->values(),
            ],
            'recommendations' => $this->recommendations($cards, $topMedicines, $lowStocks, $expiredStocks),
        ];
    }

    private function salesByDate(string $from, string $to, ?string $branchId): Collection
    {
        return Sale::query()
            ->selectRaw('DATE(sale_date) as label, COUNT(*) as count, COALESCE(SUM(grand_total), 0) as revenue')
            ->where('status', SaleStatus::Paid)
            ->whereDate('sale_date', '>=', $from)
            ->whereDate('sale_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('branch_id', $branchId))
            ->groupByRaw('DATE(sale_date)')
            ->orderBy('label')
            ->get();
    }

    private function examinationsByDate(string $from, string $to, ?string $branchId): Collection
    {
        return MedicalExamination::query()
            ->selectRaw('DATE(examination_date) as label, COUNT(*) as count')
            ->whereDate('examination_date', '>=', $from)
            ->whereDate('examination_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('branch_id', $branchId))
            ->groupByRaw('DATE(examination_date)')
            ->orderBy('label')
            ->get();
    }

    private function patientsByDate(string $from, string $to): Collection
    {
        return Patient::query()
            ->selectRaw('DATE(created_at) as label, COUNT(*) as count')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->groupByRaw('DATE(created_at)')
            ->orderBy('label')
            ->get();
    }

    /**
     * @return array{labels: array<int, string>, data: array<int, float|int>}
     */
    private function chartRows(Collection $rows, string $field): array
    {
        return [
            'labels' => $rows->pluck('label')->map(fn ($value): string => (string) $value)->values()->all(),
            'data' => $rows->pluck($field)->map(fn ($value): float|int => is_numeric($value) ? (float) $value : 0)->values()->all(),
        ];
    }

    private function topMedicines(string $from, string $to, ?string $branchId): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->selectRaw('medicines.name, SUM(sale_items.quantity) as quantity, SUM(sale_items.line_total) as total')
            ->where('sales.status', SaleStatus::Paid)
            ->whereDate('sales.sale_date', '>=', $from)
            ->whereDate('sales.sale_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('sales.branch_id', $branchId))
            ->groupBy('medicines.id', 'medicines.name')
            ->orderByDesc('quantity')
            ->limit(10)
            ->get();
    }

    private function topDoctors(string $from, string $to, ?string $branchId): Collection
    {
        return MedicalExamination::query()
            ->join('doctors', 'doctors.id', '=', 'medical_examinations.doctor_id')
            ->selectRaw('doctors.name, COUNT(*) as total')
            ->whereDate('medical_examinations.examination_date', '>=', $from)
            ->whereDate('medical_examinations.examination_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('medical_examinations.branch_id', $branchId))
            ->groupBy('doctors.id', 'doctors.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
    }

    private function lowStocks(?string $branchId): Collection
    {
        return MedicineStock::query()
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->join('branches', 'branches.id', '=', 'medicine_stocks.branch_id')
            ->selectRaw('medicine_stocks.id, medicines.name as medicine_name, branches.name as branch_name, medicine_stocks.quantity, medicines.minimum_stock, medicine_stocks.expired_at')
            ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('medicine_stocks.branch_id', $branchId))
            ->orderBy('medicine_stocks.quantity')
            ->limit(20)
            ->get();
    }

    private function expiredStocks(?string $branchId): Collection
    {
        return MedicineStock::query()
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->join('branches', 'branches.id', '=', 'medicine_stocks.branch_id')
            ->selectRaw('medicine_stocks.id, medicines.name as medicine_name, branches.name as branch_name, medicine_stocks.quantity, medicine_stocks.expired_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereDate('medicine_stocks.expired_at', '<', now()->toDateString())
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('medicine_stocks.branch_id', $branchId))
            ->orderBy('medicine_stocks.expired_at')
            ->limit(20)
            ->get();
    }

    /**
     * @param  array<string, int|float>  $cards
     * @return array<int, array<string, mixed>>
     */
    private function recommendations(array $cards, Collection $topMedicines, Collection $lowStocks, Collection $expiredStocks): array
    {
        $recommendations = [];

        if ((int) $cards['expired_stock_count'] > 0) {
            $firstExpired = $expiredStocks->first();
            $recommendations[] = [
                'recommendation' => 'Prioritaskan review dan tindak lanjut produk expired.',
                'reason' => 'Stok expired tidak boleh dibiarkan menjadi stok operasional.',
                'evidence' => (int) $cards['expired_stock_count'].' batch expired terdeteksi'.($firstExpired ? ', contoh '.$firstExpired->medicine_name.' di '.$firstExpired->branch_name : '').'.',
                'confidence' => 'High',
            ];
        }

        if ((int) $cards['low_stock_count'] > 0) {
            $firstLowStock = $lowStocks->first();
            $recommendations[] = [
                'recommendation' => 'Buat daftar pembelian untuk produk yang sudah mencapai minimum stock.',
                'reason' => 'Quantity stok berada di bawah atau sama dengan minimum stock.',
                'evidence' => (int) $cards['low_stock_count'].' stok menipis terdeteksi'.($firstLowStock ? ', contoh '.$firstLowStock->medicine_name.' di '.$firstLowStock->branch_name : '').'.',
                'confidence' => (int) $cards['low_stock_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        $topMedicine = $topMedicines->first();
        if ($topMedicine !== null) {
            $recommendations[] = [
                'recommendation' => 'Pantau ketersediaan produk terlaris pada cycle pembelian berikutnya.',
                'reason' => 'Produk dengan penjualan tinggi lebih berisiko stockout bila tidak dipantau.',
                'evidence' => $topMedicine->name.' terjual '.number($topMedicine->quantity ?? 0, 2).' dengan nilai '.currency($topMedicine->total ?? 0).'.',
                'confidence' => 'Medium',
            ];
        }

        if ((float) $cards['revenue_total'] <= 0 && (int) $cards['sales_count'] <= 0) {
            $recommendations[] = [
                'recommendation' => 'Review aktivitas penjualan pada periode filter.',
                'reason' => 'Tidak ada penjualan paid pada rentang tanggal yang dipilih.',
                'evidence' => 'Jumlah penjualan 0 dan pendapatan '.currency(0).'.',
                'confidence' => 'Medium',
            ];
        }

        return $recommendations;
    }
}
