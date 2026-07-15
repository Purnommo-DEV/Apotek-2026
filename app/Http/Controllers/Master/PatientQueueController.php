<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Enums\PatientQueueStatus;
use App\Enums\PatientStatus;
use App\Enums\ShiftSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Queue\PatientQueueActionRequest;
use App\Http\Requests\Queue\StorePatientQueueRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Models\ShiftSession;
use App\Services\Master\PatientQueueService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PatientQueueController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PatientQueue::class);

        return view('master.queues.index', [
            'statuses' => PatientQueueStatus::cases(),
            'today' => now()->toDateString(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'doctors' => Doctor::query()
                ->where('status', DoctorStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'specialization']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
            'shiftSessions' => ShiftSession::query()
                ->with(['branch:id,code,name', 'shift:id,code,name'])
                ->where('status', ShiftSessionStatus::Open)
                ->latest('id')
                ->get(['id', 'branch_id', 'shift_id', 'shift_date', 'status']),
        ]);
    }

    public function summary(Request $request, PatientQueueService $queueService): JsonResponse
    {
        Gate::authorize('viewAny', PatientQueue::class);

        return response()->json([
            'data' => $queueService->summary(
                $request->string('branch_id')->toString(),
                $request->string('doctor_id')->toString(),
                $request->string('shift_session_id')->toString(),
                $request->string('queue_date')->toString()
            ),
        ]);
    }

    public function datatable(Request $request, PatientQueueService $queueService): JsonResponse
    {
        Gate::authorize('viewAny', PatientQueue::class);

        return DataTables::eloquent($queueService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('doctor_id')->toString(),
            $request->string('shift_session_id')->toString(),
            $request->string('queue_date')->toString()
        ))
            ->addColumn('queue_date_label', fn (PatientQueue $queue): string => $queue->queue_date?->format('d/m/Y') ?? '-')
            ->addColumn('branch_name', fn (PatientQueue $queue): string => $queue->branch?->name ?? '-')
            ->addColumn('doctor_name', fn (PatientQueue $queue): string => $queue->doctor?->name ?? '-')
            ->addColumn('patient_number', fn (PatientQueue $queue): string => $queue->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (PatientQueue $queue): string => $queue->patient?->name ?? '-')
            ->addColumn('patient_phone', fn (PatientQueue $queue): string => $queue->patient?->phone ?? '-')
            ->addColumn('shift_name', fn (PatientQueue $queue): string => $queue->shiftSession?->shift?->name ?? '-')
            ->addColumn('status_label', fn (PatientQueue $queue): string => $queue->status->label())
            ->addColumn('called_at_label', fn (PatientQueue $queue): string => $this->dateTimeValue($queue->called_at))
            ->addColumn('finished_at_label', fn (PatientQueue $queue): string => $this->dateTimeValue($queue->finished_at))
            ->addColumn('can_call', fn (PatientQueue $queue): bool => $queue->canBeCalled() && $request->user()->can('update', $queue))
            ->addColumn('can_recall', fn (PatientQueue $queue): bool => $queue->canBeRecalled() && $request->user()->can('update', $queue))
            ->addColumn('can_serve', fn (PatientQueue $queue): bool => $queue->canBeServed() && $request->user()->can('update', $queue))
            ->addColumn('can_skip', fn (PatientQueue $queue): bool => $queue->canBeSkipped() && $request->user()->can('update', $queue))
            ->addColumn('can_finish', fn (PatientQueue $queue): bool => $queue->canBeFinished() && $request->user()->can('update', $queue))
            ->addColumn('can_delete', fn (PatientQueue $queue): bool => $queue->canBeCancelled() && $request->user()->can('delete', $queue))
            ->toJson();
    }

    public function store(StorePatientQueueRequest $request, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Nomor antrian berhasil dibuat.',
            'data' => $this->payload($queue),
        ], 201);
    }

    public function show(PatientQueue $queue): JsonResponse
    {
        Gate::authorize('view', $queue);

        return response()->json([
            'data' => $this->payload($queue->load(['branch', 'doctor', 'patient', 'visit', 'shiftSession.shift', 'creator', 'caller'])),
        ]);
    }

    public function call(PatientQueueActionRequest $request, PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->call($queue, $request->user());

        return response()->json([
            'message' => 'Antrian berhasil dipanggil.',
            'data' => $this->payload($queue),
        ]);
    }

    public function recall(PatientQueueActionRequest $request, PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->recall($queue, $request->user());

        return response()->json([
            'message' => 'Antrian berhasil dipanggil ulang.',
            'data' => $this->payload($queue),
        ]);
    }

    public function serve(PatientQueueActionRequest $request, PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->serve($queue, $request->user());

        return response()->json([
            'message' => 'Antrian mulai dilayani.',
            'data' => $this->payload($queue),
        ]);
    }

    public function skip(PatientQueueActionRequest $request, PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->skip($queue, $request->user());

        return response()->json([
            'message' => 'Antrian berhasil dilewati.',
            'data' => $this->payload($queue),
        ]);
    }

    public function finish(PatientQueueActionRequest $request, PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        $queue = $queueService->finish($queue, $request->user());

        return response()->json([
            'message' => 'Antrian berhasil diselesaikan.',
            'data' => $this->payload($queue),
        ]);
    }

    public function destroy(PatientQueue $queue, PatientQueueService $queueService): JsonResponse
    {
        Gate::authorize('delete', $queue);

        $queueService->cancel($queue, request()->user());

        return response()->json([
            'message' => 'Antrian berhasil dibatalkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PatientQueue $queue): array
    {
        return [
            'id' => $queue->id,
            'branch_id' => $queue->branch_id,
            'branch_name' => $queue->branch?->name,
            'branch_code' => $queue->branch?->code,
            'doctor_id' => $queue->doctor_id,
            'doctor_name' => $queue->doctor?->name,
            'doctor_code' => $queue->doctor?->code,
            'patient_id' => $queue->patient_id,
            'patient_number' => $queue->patient?->patient_number,
            'patient_name' => $queue->patient?->name,
            'patient_phone' => $queue->patient?->phone,
            'patient_visit_id' => $queue->patient_visit_id,
            'visit_number' => $queue->visit?->visit_number,
            'shift_session_id' => $queue->shift_session_id,
            'shift_name' => $queue->shiftSession?->shift?->name,
            'queue_number' => $queue->queue_number,
            'queue_date' => $queue->queue_date?->toDateString(),
            'queue_date_label' => $queue->queue_date?->format('d/m/Y'),
            'sequence' => $queue->sequence,
            'status' => $queue->status->value,
            'status_label' => $queue->status->label(),
            'called_at' => $this->dateTimeValue($queue->called_at),
            'serving_at' => $this->dateTimeValue($queue->serving_at),
            'finished_at' => $this->dateTimeValue($queue->finished_at),
            'skipped_at' => $this->dateTimeValue($queue->skipped_at),
            'cancelled_at' => $this->dateTimeValue($queue->cancelled_at),
            'created_by_name' => $queue->creator?->name,
            'called_by_name' => $queue->caller?->name,
            'notes' => $queue->notes,
        ];
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
