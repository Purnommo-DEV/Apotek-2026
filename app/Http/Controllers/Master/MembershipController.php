<?php

namespace App\Http\Controllers\Master;

use App\Enums\MembershipStatus;
use App\Enums\PatientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Membership\StoreMembershipLevelRequest;
use App\Http\Requests\Membership\StorePatientMembershipRequest;
use App\Http\Requests\Membership\UpdateMembershipLevelRequest;
use App\Http\Requests\Membership\UpdatePatientMembershipRequest;
use App\Models\MembershipHistory;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Services\Master\MembershipService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class MembershipController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PatientMembership::class);

        return view('master.memberships.index', [
            'statuses' => MembershipStatus::cases(),
            'levels' => MembershipLevel::query()->where('is_active', true)->orderBy('min_points')->get(['id', 'code', 'name']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
        ]);
    }

    public function levelsDatatable(Request $request, MembershipService $membershipService): JsonResponse
    {
        Gate::authorize('viewAny', MembershipLevel::class);

        return DataTables::eloquent($membershipService->levelQuery($request->string('active')->toString()))
            ->addColumn('discount_label', fn (MembershipLevel $level): string => percentage($level->discount_percent, 2))
            ->addColumn('default_label', fn (MembershipLevel $level): string => $level->is_default ? 'Default' : '-')
            ->addColumn('active_label', fn (MembershipLevel $level): string => $level->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('can_edit', fn (MembershipLevel $level): bool => $request->user()->can('update', $level))
            ->addColumn('can_delete', fn (MembershipLevel $level): bool => $request->user()->can('delete', $level))
            ->toJson();
    }

    public function datatable(Request $request, MembershipService $membershipService): JsonResponse
    {
        Gate::authorize('viewAny', PatientMembership::class);

        return DataTables::eloquent($membershipService->membershipQuery(
            $request->string('status')->toString(),
            $request->string('level_id')->toString()
        ))
            ->addColumn('patient_number', fn (PatientMembership $membership): string => $membership->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (PatientMembership $membership): string => $membership->patient?->name ?? '-')
            ->addColumn('patient_phone', fn (PatientMembership $membership): string => $membership->patient?->phone ?? '-')
            ->addColumn('level_name', fn (PatientMembership $membership): string => $membership->level?->name ?? '-')
            ->addColumn('status_label', fn (PatientMembership $membership): string => $membership->status->label())
            ->addColumn('registered_label', fn (PatientMembership $membership): string => $this->dateValue($membership->registered_at))
            ->addColumn('expired_label', fn (PatientMembership $membership): string => $this->dateValue($membership->expired_at))
            ->addColumn('can_edit', fn (PatientMembership $membership): bool => $request->user()->can('update', $membership))
            ->addColumn('can_delete', fn (PatientMembership $membership): bool => $request->user()->can('delete', $membership))
            ->toJson();
    }

    public function historiesDatatable(Request $request, MembershipService $membershipService): JsonResponse
    {
        Gate::authorize('viewAny', PatientMembership::class);

        return DataTables::eloquent($membershipService->historyQuery($request->string('patient_id')->toString()))
            ->addColumn('patient_number', fn (MembershipHistory $history): string => $history->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (MembershipHistory $history): string => $history->patient?->name ?? '-')
            ->addColumn('level_name', fn (MembershipHistory $history): string => $history->level?->name ?? '-')
            ->addColumn('status_label', fn (MembershipHistory $history): string => $history->status->label())
            ->addColumn('started_label', fn (MembershipHistory $history): string => $this->dateValue($history->started_at))
            ->addColumn('ended_label', fn (MembershipHistory $history): string => $this->dateValue($history->ended_at))
            ->addColumn('changed_by_name', fn (MembershipHistory $history): string => $history->changer?->name ?? '-')
            ->toJson();
    }

    public function storeLevel(StoreMembershipLevelRequest $request, MembershipService $membershipService): JsonResponse
    {
        $level = $membershipService->createLevel($request->validated(), $request->user());

        return response()->json([
            'message' => 'Level member berhasil ditambahkan.',
            'data' => $this->levelPayload($level),
        ], 201);
    }

    public function showLevel(MembershipLevel $level): JsonResponse
    {
        Gate::authorize('view', $level);

        return response()->json(['data' => $this->levelPayload($level)]);
    }

    public function updateLevel(UpdateMembershipLevelRequest $request, MembershipLevel $level, MembershipService $membershipService): JsonResponse
    {
        $level = $membershipService->updateLevel($level, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Level member berhasil diperbarui.',
            'data' => $this->levelPayload($level),
        ]);
    }

    public function destroyLevel(MembershipLevel $level, MembershipService $membershipService): JsonResponse
    {
        Gate::authorize('delete', $level);

        $membershipService->deleteLevel($level, request()->user());

        return response()->json(['message' => 'Level member berhasil dihapus.']);
    }

    public function store(StorePatientMembershipRequest $request, MembershipService $membershipService): JsonResponse
    {
        $membership = $membershipService->register($request->validated(), $request->user());

        return response()->json([
            'message' => 'Member pasien berhasil didaftarkan.',
            'data' => $this->membershipPayload($membership),
        ], 201);
    }

    public function show(PatientMembership $membership): JsonResponse
    {
        Gate::authorize('view', $membership);

        return response()->json([
            'data' => $this->membershipPayload($membership->load(['patient', 'level'])),
        ]);
    }

    public function update(UpdatePatientMembershipRequest $request, PatientMembership $membership, MembershipService $membershipService): JsonResponse
    {
        $membership = $membershipService->updateMembership($membership, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Member pasien berhasil diperbarui.',
            'data' => $this->membershipPayload($membership),
        ]);
    }

    public function destroy(PatientMembership $membership, MembershipService $membershipService): JsonResponse
    {
        Gate::authorize('delete', $membership);

        $membershipService->deleteMembership($membership, request()->user());

        return response()->json(['message' => 'Member pasien berhasil dinonaktifkan.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function levelPayload(MembershipLevel $level): array
    {
        return [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'min_points' => $level->min_points,
            'discount_percent' => $level->discount_percent,
            'is_default' => $level->is_default,
            'is_active' => $level->is_active,
            'notes' => $level->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function membershipPayload(PatientMembership $membership): array
    {
        return [
            'id' => $membership->id,
            'patient_id' => $membership->patient_id,
            'patient_number' => $membership->patient?->patient_number,
            'patient_name' => $membership->patient?->name,
            'membership_level_id' => $membership->membership_level_id,
            'level_name' => $membership->level?->name,
            'member_number' => $membership->member_number,
            'registered_at' => $membership->registered_at?->toDateString(),
            'registered_label' => $this->dateValue($membership->registered_at),
            'expired_at' => $membership->expired_at?->toDateString(),
            'expired_label' => $this->dateValue($membership->expired_at),
            'status' => $membership->status->value,
            'status_label' => $membership->status->label(),
            'point_balance' => $membership->point_balance,
            'notes' => $membership->notes,
        ];
    }

    private function dateValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return date_id($value);
        }

        return '-';
    }
}
