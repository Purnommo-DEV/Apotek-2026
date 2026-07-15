<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\StoreDoctorRequest;
use App\Http\Requests\Doctor\UpdateDoctorRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\User;
use App\Services\Master\DoctorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class DoctorController extends Controller
{
    public function index(DoctorService $doctorService): View
    {
        Gate::authorize('viewAny', Doctor::class);

        return view('master.doctors.index', [
            'statuses' => DoctorStatus::cases(),
            'days' => $doctorService->days(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'users' => User::query()->accessibleTo(request()->user())
                ->where('status', UserStatus::Active)
                ->whereHas('roles', fn ($query) => $query->where('name', 'dokter'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function datatable(Request $request, DoctorService $doctorService): JsonResponse
    {
        Gate::authorize('viewAny', Doctor::class);

        return DataTables::eloquent($doctorService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('specialization')->toString()
        ))
            ->addColumn('status_label', fn (Doctor $doctor): string => $doctor->status->label())
            ->addColumn('service_fee_label', fn (Doctor $doctor): string => currency($doctor->service_fee))
            ->addColumn('branch_names', fn (Doctor $doctor): string => $doctor->schedules
                ->pluck('branch.name')
                ->filter()
                ->unique()
                ->implode(', ') ?: '-')
            ->addColumn('schedule_count', fn (Doctor $doctor): int => (int) $doctor->schedules_count)
            ->addColumn('can_edit', fn (Doctor $doctor): bool => $request->user()->can('update', $doctor))
            ->addColumn('can_delete', fn (Doctor $doctor): bool => $request->user()->can('delete', $doctor))
            ->toJson();
    }

    public function store(StoreDoctorRequest $request, DoctorService $doctorService): JsonResponse
    {
        $doctor = $doctorService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Dokter berhasil ditambahkan.',
            'data' => $this->payload($doctor),
        ], 201);
    }

    public function show(Doctor $doctor, DoctorService $doctorService): JsonResponse
    {
        Gate::authorize('view', $doctor);

        return response()->json([
            'data' => $this->payload($doctor->load(['user', 'schedules.branch']), $doctorService),
        ]);
    }

    public function update(UpdateDoctorRequest $request, Doctor $doctor, DoctorService $doctorService): JsonResponse
    {
        $doctor = $doctorService->update($doctor, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Dokter berhasil diperbarui.',
            'data' => $this->payload($doctor, $doctorService),
        ]);
    }

    public function destroy(Doctor $doctor, DoctorService $doctorService): JsonResponse
    {
        Gate::authorize('delete', $doctor);

        $doctorService->delete($doctor, request()->user());

        return response()->json([
            'message' => 'Dokter berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Doctor $doctor, ?DoctorService $doctorService = null): array
    {
        $doctorService ??= app(DoctorService::class);
        $days = $doctorService->days();

        return [
            'id' => $doctor->id,
            'user_id' => $doctor->user_id,
            'code' => $doctor->code,
            'name' => $doctor->name,
            'specialization' => $doctor->specialization,
            'sip_number' => $doctor->sip_number,
            'str_number' => $doctor->str_number,
            'phone' => $doctor->phone,
            'email' => $doctor->email,
            'service_fee' => $doctor->service_fee,
            'status' => $doctor->status->value,
            'status_label' => $doctor->status->label(),
            'notes' => $doctor->notes,
            'user' => $doctor->user ? [
                'id' => $doctor->user->id,
                'name' => $doctor->user->name,
                'email' => $doctor->user->email,
            ] : null,
            'schedules' => $doctor->schedules
                ->sortBy(['day_of_week', 'start_time'])
                ->map(fn (DoctorSchedule $schedule): array => [
                    'id' => $schedule->id,
                    'branch_id' => $schedule->branch_id,
                    'branch_name' => $schedule->branch?->name,
                    'day_of_week' => $schedule->day_of_week,
                    'day_label' => $days[$schedule->day_of_week] ?? '-',
                    'start_time' => substr((string) $schedule->start_time, 0, 5),
                    'end_time' => substr((string) $schedule->end_time, 0, 5),
                    'quota' => $schedule->quota,
                    'is_active' => $schedule->is_active,
                ])
                ->values()
                ->all(),
        ];
    }
}
