<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\CashSessionStatus;
use App\Enums\MedicineStatus;
use App\Enums\PatientStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sale\StoreSaleRequest;
use App\Http\Requests\Sale\VoidSaleRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Prescription;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Master\SaleService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class SaleController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Sale::class);

        return view('master.sales.index', [
            'statuses' => SaleStatus::cases(),
            'paymentMethods' => SalePaymentMethod::cases(),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
            'prescriptions' => Prescription::query()
                ->with('patient:id,patient_number,name')
                ->where('status', PrescriptionStatus::Verified)
                ->latest('prescription_date')
                ->limit(200)
                ->get(['id', 'branch_id', 'patient_id', 'prescription_number', 'prescription_date']),
            'cashSessions' => CashSession::query()
                ->with(['branch:id,code,name', 'shiftSession.shift:id,name,code'])
                ->where('status', CashSessionStatus::Open)
                ->latest('id')
                ->get(['id', 'branch_id', 'shift_session_id', 'cash_date', 'status']),
            'medicines' => Medicine::query()
                ->with('unit:id,name,symbol')
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'barcode', 'name', 'medicine_unit_id', 'selling_price', 'tax_percent']),
        ]);
    }

    public function datatable(Request $request, SaleService $saleService): JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        return DataTables::eloquent($saleService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('payment_method')->toString()
        ))
            ->addColumn('sale_date_label', fn (Sale $sale): string => $this->dateTimeValue($sale->sale_date))
            ->addColumn('branch_name', fn (Sale $sale): string => $sale->branch?->name ?? '-')
            ->addColumn('patient_name', fn (Sale $sale): string => $sale->patient?->name ?? '-')
            ->addColumn('prescription_number', fn (Sale $sale): string => $sale->prescription?->prescription_number ?? '-')
            ->addColumn('cashier_name', fn (Sale $sale): string => $sale->cashier?->name ?? '-')
            ->addColumn('payment_method_label', fn (Sale $sale): string => $sale->payment_method->label())
            ->addColumn('subtotal_label', fn (Sale $sale): string => $this->money($sale->subtotal))
            ->addColumn('discount_total_label', fn (Sale $sale): string => $this->money($sale->discount_total))
            ->addColumn('tax_total_label', fn (Sale $sale): string => $this->money($sale->tax_total))
            ->addColumn('grand_total_label', fn (Sale $sale): string => $this->money($sale->grand_total))
            ->addColumn('paid_amount_label', fn (Sale $sale): string => $this->money($sale->paid_amount))
            ->addColumn('change_amount_label', fn (Sale $sale): string => $this->money($sale->change_amount))
            ->addColumn('status_label', fn (Sale $sale): string => $sale->status->label())
            ->addColumn('can_void', fn (Sale $sale): bool => $sale->isPaid() && $request->user()->can('delete', $sale))
            ->toJson();
    }

    public function store(StoreSaleRequest $request, SaleService $saleService): JsonResponse
    {
        $sale = $saleService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Penjualan berhasil disimpan.',
            'data' => $this->payload($sale),
        ], 201);
    }

    public function show(Sale $sale): JsonResponse
    {
        Gate::authorize('view', $sale);

        return response()->json([
            'data' => $this->payload($sale->load(['branch', 'patient', 'prescription', 'cashSession', 'cashier', 'voider', 'items.medicine.unit', 'items.stock'])),
        ]);
    }

    public function destroy(VoidSaleRequest $request, Sale $sale, SaleService $saleService): JsonResponse
    {
        $sale = $saleService->void($sale, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Penjualan berhasil dibatalkan dan stok dikembalikan.',
            'data' => $this->payload($sale),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'branch_id' => $sale->branch_id,
            'branch_name' => $sale->branch?->name,
            'branch_code' => $sale->branch?->code,
            'patient_id' => $sale->patient_id,
            'patient_number' => $sale->patient?->patient_number,
            'patient_name' => $sale->patient?->name,
            'patient_phone' => $sale->patient?->phone,
            'prescription_id' => $sale->prescription_id,
            'prescription_number' => $sale->prescription?->prescription_number,
            'cash_session_id' => $sale->cash_session_id,
            'cashier_name' => $sale->cashier?->name,
            'voided_by_name' => $sale->voider?->name,
            'sale_number' => $sale->sale_number,
            'sale_date' => $sale->sale_date?->format('Y-m-d\TH:i'),
            'sale_date_label' => $this->dateTimeValue($sale->sale_date),
            'payment_method' => $sale->payment_method->value,
            'payment_method_label' => $sale->payment_method->label(),
            'subtotal' => $sale->subtotal,
            'subtotal_label' => $this->money($sale->subtotal),
            'discount_total' => $sale->discount_total,
            'discount_total_label' => $this->money($sale->discount_total),
            'tax_total' => $sale->tax_total,
            'tax_total_label' => $this->money($sale->tax_total),
            'grand_total' => $sale->grand_total,
            'grand_total_label' => $this->money($sale->grand_total),
            'paid_amount' => $sale->paid_amount,
            'paid_amount_label' => $this->money($sale->paid_amount),
            'change_amount' => $sale->change_amount,
            'change_amount_label' => $this->money($sale->change_amount),
            'status' => $sale->status->value,
            'status_label' => $sale->status->label(),
            'voided_at' => $this->dateTimeValue($sale->voided_at),
            'notes' => $sale->notes,
            'void_notes' => $sale->void_notes,
            'items' => $sale->items->map(fn (SaleItem $item): array => [
                'id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'medicine_barcode' => $item->medicine?->barcode,
                'unit_symbol' => $item->medicine?->unit?->symbol,
                'medicine_stock_id' => $item->medicine_stock_id,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'expired_at_label' => $item->expired_at?->format('d/m/Y'),
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'unit_price_label' => $this->money($item->unit_price),
                'discount_percent' => $item->discount_percent,
                'discount_amount_label' => $this->money($item->discount_amount),
                'tax_percent' => $item->tax_percent,
                'tax_amount_label' => $this->money($item->tax_amount),
                'line_total' => $item->line_total,
                'line_total_label' => $this->money($item->line_total),
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    private function money(mixed $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
