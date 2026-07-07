<?php

namespace App\Http\Controllers\Master;

use App\Enums\LoyaltyPointTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoyaltyPoint\StoreLoyaltyPointTransactionRequest;
use App\Models\LoyaltyPointTransaction;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Services\Master\LoyaltyPointService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class LoyaltyPointController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', LoyaltyPointTransaction::class);

        return view('master.loyalty-points.index', [
            'types' => LoyaltyPointTransactionType::cases(),
            'memberships' => PatientMembership::query()
                ->with(['patient:id,patient_number,name', 'level:id,code,name'])
                ->orderByDesc('id')
                ->get(['id', 'patient_id', 'membership_level_id', 'member_number', 'point_balance']),
            'patients' => Patient::query()
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name']),
        ]);
    }

    public function datatable(Request $request, LoyaltyPointService $loyaltyPointService): JsonResponse
    {
        Gate::authorize('viewAny', LoyaltyPointTransaction::class);

        return DataTables::eloquent($loyaltyPointService->query(
            $request->string('type')->toString(),
            $request->string('patient_id')->toString()
        ))
            ->addColumn('patient_number', fn (LoyaltyPointTransaction $transaction): string => $transaction->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (LoyaltyPointTransaction $transaction): string => $transaction->patient?->name ?? '-')
            ->addColumn('member_number', fn (LoyaltyPointTransaction $transaction): string => $transaction->membership?->member_number ?? '-')
            ->addColumn('sale_number', fn (LoyaltyPointTransaction $transaction): string => $transaction->sale?->sale_number ?? '-')
            ->addColumn('type_label', fn (LoyaltyPointTransaction $transaction): string => $transaction->type->label())
            ->addColumn('points_label', fn (LoyaltyPointTransaction $transaction): string => number($transaction->points))
            ->addColumn('expires_label', fn (LoyaltyPointTransaction $transaction): string => $this->dateValue($transaction->expires_at))
            ->addColumn('occurred_label', fn (LoyaltyPointTransaction $transaction): string => $this->dateTimeValue($transaction->occurred_at))
            ->addColumn('created_by_name', fn (LoyaltyPointTransaction $transaction): string => $transaction->creator?->name ?? '-')
            ->toJson();
    }

    public function store(StoreLoyaltyPointTransactionRequest $request, LoyaltyPointService $loyaltyPointService): JsonResponse
    {
        $transaction = $loyaltyPointService->createManual($request->validated(), $request->user());

        return response()->json([
            'message' => 'Transaksi poin berhasil dicatat.',
            'data' => $this->payload($transaction->load(['patient', 'membership', 'sale', 'creator'])),
        ], 201);
    }

    public function expire(Request $request, LoyaltyPointService $loyaltyPointService): JsonResponse
    {
        Gate::authorize('create', LoyaltyPointTransaction::class);

        $points = $loyaltyPointService->expireDuePoints($request->user());

        return response()->json([
            'message' => "Kadaluarsa poin selesai. Total {$points} poin diproses.",
            'expired_points' => $points,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(LoyaltyPointTransaction $transaction): array
    {
        return [
            'id' => $transaction->id,
            'patient_id' => $transaction->patient_id,
            'patient_name' => $transaction->patient?->name,
            'member_number' => $transaction->membership?->member_number,
            'type' => $transaction->type->value,
            'type_label' => $transaction->type->label(),
            'points' => $transaction->points,
            'balance_before' => $transaction->balance_before,
            'balance_after' => $transaction->balance_after,
            'expires_at' => $transaction->expires_at?->toDateString(),
            'occurred_at' => $transaction->occurred_at?->toDateTimeString(),
            'reference_number' => $transaction->reference_number,
            'description' => $transaction->description,
        ];
    }

    private function dateValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return date_id($value);
        }

        return '-';
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
