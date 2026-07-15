<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\CashSessionStatus;
use App\Enums\SaleStatus;
use App\Enums\ShiftSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\ApproveCashSessionRequest;
use App\Http\Requests\Cash\CloseCashSessionRequest;
use App\Http\Requests\Cash\OpenCashSessionRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Services\Master\CashService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class CashController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CashSession::class);

        return view('master.cash.index', [
            'statuses' => CashSessionStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'openShiftSessions' => ShiftSession::query()
                ->with(['branch:id,code,name', 'shift:id,code,name,start_time,end_time,is_cross_day', 'user:id,name,email'])
                ->where('status', ShiftSessionStatus::Open)
                ->whereDoesntHave('cashSession')
                ->latest('shift_date')
                ->latest('id')
                ->get(),
        ]);
    }

    public function datatable(Request $request, CashService $cashService): JsonResponse
    {
        Gate::authorize('viewAny', CashSession::class);

        return DataTables::eloquent($cashService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('cash_date')->toString()
        ))
            ->addColumn('cash_date_label', fn (CashSession $cashSession): string => date_id($cashSession->cash_date))
            ->addColumn('branch_name', fn (CashSession $cashSession): string => $cashSession->branch?->name ?? '-')
            ->addColumn('shift_name', fn (CashSession $cashSession): string => $cashSession->shiftSession?->shift?->name ?? '-')
            ->addColumn('shift_time_label', fn (CashSession $cashSession): string => $this->shiftTimeLabel($cashSession))
            ->addColumn('shift_user_name', fn (CashSession $cashSession): string => $cashSession->shiftSession?->user?->name ?? '-')
            ->addColumn('opening_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->opening_cash))
            ->addColumn('expected_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->expected_cash))
            ->addColumn('actual_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->actual_cash))
            ->addColumn('variance_label', fn (CashSession $cashSession): string => $this->money($cashSession->variance))
            ->addColumn('status_label', fn (CashSession $cashSession): string => $cashSession->status->label())
            ->addColumn('opened_at_label', fn (CashSession $cashSession): string => $this->dateTimeValue($cashSession->opened_at))
            ->addColumn('closed_at_label', fn (CashSession $cashSession): string => $this->dateTimeValue($cashSession->closed_at))
            ->addColumn('can_close', fn (CashSession $cashSession): bool => $request->user()->can('close', $cashSession) && $cashSession->isOpen())
            ->addColumn('can_approve', fn (CashSession $cashSession): bool => $request->user()->can('approve', $cashSession) && $cashSession->isPendingApproval())
            ->toJson();
    }

    public function store(OpenCashSessionRequest $request, CashService $cashService): JsonResponse
    {
        $cashSession = $cashService->open($request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil dibuka.',
            'data' => $this->payload($cashSession),
        ], 201);
    }

    public function show(CashSession $cashSession): JsonResponse
    {
        Gate::authorize('view', $cashSession);

        return response()->json([
            'data' => $this->payload($cashSession->load([
                'branch',
                'shiftSession.shift',
                'shiftSession.user',
                'opener',
                'closer',
                'approver',
                'sales.items.medicine',
                'sales.items.unit',
                'sales.payments',
            ])),
        ]);
    }

    public function close(CloseCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        $cashSession = $cashService->close($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil ditutup dan menunggu approval.',
            'data' => $this->payload($cashSession),
        ]);
    }

    public function approve(ApproveCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        Gate::authorize('approve', $cashSession);

        $cashSession = $cashService->approve($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil disetujui.',
            'data' => $this->payload($cashSession),
        ]);
    }

    public function reject(ApproveCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        Gate::authorize('approve', $cashSession);

        $cashSession = $cashService->reject($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil ditolak.',
            'data' => $this->payload($cashSession),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CashSession $cashSession): array
    {
        return [
            'id' => $cashSession->id,
            'branch_id' => $cashSession->branch_id,
            'branch_name' => $cashSession->branch?->name,
            'branch_code' => $cashSession->branch?->code,
            'shift_session_id' => $cashSession->shift_session_id,
            'shift_name' => $cashSession->shiftSession?->shift?->name,
            'shift_code' => $cashSession->shiftSession?->shift?->code,
            'shift_time_label' => $this->shiftTimeLabel($cashSession),
            'shift_user_name' => $cashSession->shiftSession?->user?->name,
            'cash_date' => $cashSession->cash_date?->toDateString(),
            'cash_date_label' => date_id($cashSession->cash_date),
            'opening_cash' => $cashSession->opening_cash,
            'opening_cash_label' => $this->money($cashSession->opening_cash),
            'expected_cash' => $cashSession->expected_cash,
            'expected_cash_label' => $this->money($cashSession->expected_cash),
            'actual_cash' => $cashSession->actual_cash,
            'actual_cash_label' => $this->money($cashSession->actual_cash),
            'variance' => $cashSession->variance,
            'variance_label' => $this->money($cashSession->variance),
            'status' => $cashSession->status->value,
            'status_label' => $cashSession->status->label(),
            'opened_by_name' => $cashSession->opener?->name,
            'closed_by_name' => $cashSession->closer?->name,
            'approved_by_name' => $cashSession->approver?->name,
            'opened_at' => $this->dateTimeValue($cashSession->opened_at),
            'closed_at' => $this->dateTimeValue($cashSession->closed_at),
            'approved_at' => $this->dateTimeValue($cashSession->approved_at),
            'rejected_at' => $this->dateTimeValue($cashSession->rejected_at),
            'opening_notes' => $cashSession->opening_notes,
            'closing_notes' => $cashSession->closing_notes,
            'approval_notes' => $cashSession->approval_notes,
            'sales_summary' => $this->salesSummary($cashSession),
            'can_close' => $cashSession->isOpen() && auth()->user()?->can('close', $cashSession),
            'can_approve' => $cashSession->isPendingApproval() && auth()->user()?->can('approve', $cashSession),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function salesSummary(CashSession $cashSession): array
    {
        $sales = $cashSession->sales
            ->filter(fn ($sale): bool => $sale->status === SaleStatus::Paid)
            ->values();

        $products = $sales
            ->flatMap(fn ($sale) => $sale->items)
            ->groupBy(fn ($item): string => (string) $item->medicine_id.'|'.(string) $item->unit_id.'|'.number_format((float) $item->unit_price, 2, '.', ''))
            ->map(function ($items): array {
                $first = $items->first();
                $qty = round((float) $items->sum(fn ($item): float => (float) $item->quantity), 2);
                $subtotal = round((float) $items->sum(fn ($item): float => (float) $item->line_total), 2);

                return [
                    'medicine_name' => $first?->medicine?->name ?? '-',
                    'quantity' => number($qty, 2),
                    'unit_symbol' => $first?->unit?->symbol ?? $first?->medicine?->unit?->symbol ?? 'Unit',
                    'unit_price_label' => $this->money($first?->unit_price ?? 0),
                    'subtotal_label' => $this->money($subtotal),
                ];
            })
            ->values();

        $paymentMethods = $sales
            ->flatMap(fn ($sale) => $sale->payments->isNotEmpty() ? $sale->payments : collect([$sale]))
            ->groupBy(fn ($payment): string => method_exists($payment->payment_method, 'label') ? $payment->payment_method->label() : (string) $payment->payment_method)
            ->map(fn ($payments, string $method): array => [
                'method' => $method ?: '-',
                'amount_label' => $this->money($payments->sum(fn ($payment): float => (float) ($payment->amount ?? $payment->paid_amount ?? 0))),
            ])
            ->values();

        return [
            'products' => $products,
            'payment_methods' => $paymentMethods,
            'total_qty' => number($sales->flatMap(fn ($sale) => $sale->items)->sum(fn ($item): float => (float) $item->quantity), 2),
            'total_sales_label' => $this->money($sales->sum(fn ($sale): float => (float) $sale->subtotal)),
            'discount_total_label' => $this->money($sales->sum(fn ($sale): float => (float) $sale->discount_total)),
            'tax_total_label' => $this->money($sales->sum(fn ($sale): float => (float) $sale->tax_total)),
            'grand_total_label' => $this->money($sales->sum(fn ($sale): float => (float) $sale->grand_total)),
        ];
    }

    private function shiftTimeLabel(CashSession $cashSession): string
    {
        $shift = $cashSession->shiftSession?->shift;

        if (! $shift instanceof Shift) {
            return '-';
        }

        $start = $this->timeValue($shift->start_time);
        $end = $this->timeValue($shift->end_time);

        if ($start === null || $end === null) {
            return '-';
        }

        return $start.' - '.$end.($shift->is_cross_day ? ' (+1)' : '');
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function timeValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i');
        }

        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
