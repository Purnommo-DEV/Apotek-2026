<?php

namespace App\Services\Master;

use App\Enums\PatientQueueStatus;
use App\Models\Doctor;
use App\Models\PatientQueue;
use App\Models\ShiftSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientQueueService
{
    /**
     * @return Builder<PatientQueue>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $doctorId = null, ?string $shiftSessionId = null, ?string $queueDate = null): Builder
    {
        return PatientQueue::query()
            ->with([
                'branch:id,code,name',
                'doctor:id,code,name,specialization',
                'patient:id,patient_number,name,phone',
                'visit:id,visit_number',
                'shiftSession.shift:id,code,name',
                'creator:id,name,email',
                'caller:id,name,email',
            ])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($doctorId !== null && $doctorId !== '', fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->when($shiftSessionId !== null && $shiftSessionId !== '', fn (Builder $query) => $query->where('shift_session_id', $shiftSessionId))
            ->whereDate('queue_date', $queueDate !== null && $queueDate !== '' ? $queueDate : now()->toDateString())
            ->orderBy('sequence')
            ->orderBy('id');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(?string $branchId = null, ?string $doctorId = null, ?string $shiftSessionId = null, ?string $queueDate = null): array
    {
        $query = $this->query(null, $branchId, $doctorId, $shiftSessionId, $queueDate);

        $active = (clone $query)
            ->whereIn('status', [PatientQueueStatus::Called, PatientQueueStatus::Serving])
            ->first();

        return [
            'active_number' => $active?->queue_number,
            'active_patient' => $active?->patient?->name,
            'waiting_total' => (clone $query)->where('status', PatientQueueStatus::Waiting)->count(),
            'finished_total' => (clone $query)->where('status', PatientQueueStatus::Finished)->count(),
            'skipped_total' => (clone $query)->where('status', PatientQueueStatus::Skipped)->count(),
            'cancelled_total' => (clone $query)->where('status', PatientQueueStatus::Cancelled)->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PatientQueue
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data, $actor): PatientQueue {
            $branchId = (int) $data['branch_id'];
            $doctor = $this->doctor($data['doctor_id'] ?? null);
            $shiftSession = $this->shiftSession($data['shift_session_id'] ?? null, $branchId);
            $queueDate = $data['queue_date'] ?? now()->toDateString();
            $sequence = $this->nextSequence($branchId, $doctor?->id, $shiftSession?->id, $queueDate);

            $queue = PatientQueue::query()->create([
                'branch_id' => $branchId,
                'doctor_id' => $doctor?->id,
                'patient_id' => $data['patient_id'],
                'patient_visit_id' => $data['patient_visit_id'] ?? null,
                'shift_session_id' => $shiftSession?->id,
                'created_by' => $actor->id,
                'queue_number' => $this->queueNumber($doctor, $shiftSession, $sequence),
                'queue_date' => $queueDate,
                'sequence' => $sequence,
                'status' => PatientQueueStatus::Waiting,
                'notes' => $data['notes'] ?? null,
            ]);

            return $queue->load(['branch', 'doctor', 'patient', 'visit', 'shiftSession.shift', 'creator', 'caller']);
        });
    }

    public function call(PatientQueue $queue, User $actor): PatientQueue
    {
        if (! $queue->canBeCalled()) {
            throw $this->statusException('Antrian hanya bisa dipanggil dari status menunggu atau dilewati.');
        }

        return $this->transition($queue, PatientQueueStatus::Called, $actor, [
            'called_at' => now(),
            'called_by' => $actor->id,
        ]);
    }

    public function recall(PatientQueue $queue, User $actor): PatientQueue
    {
        if (! $queue->canBeRecalled()) {
            throw $this->statusException('Antrian tidak bisa dipanggil ulang dari status saat ini.');
        }

        return $this->transition($queue, PatientQueueStatus::Called, $actor, [
            'called_at' => now(),
            'called_by' => $actor->id,
        ]);
    }

    public function serve(PatientQueue $queue, User $actor): PatientQueue
    {
        if (! $queue->canBeServed()) {
            throw $this->statusException('Antrian hanya bisa mulai dilayani setelah dipanggil.');
        }

        return $this->transition($queue, PatientQueueStatus::Serving, $actor, [
            'serving_at' => now(),
        ]);
    }

    public function skip(PatientQueue $queue, User $actor): PatientQueue
    {
        if (! $queue->canBeSkipped()) {
            throw $this->statusException('Antrian tidak bisa dilewati dari status saat ini.');
        }

        return $this->transition($queue, PatientQueueStatus::Skipped, $actor, [
            'skipped_at' => now(),
        ]);
    }

    public function finish(PatientQueue $queue, User $actor): PatientQueue
    {
        if (! $queue->canBeFinished()) {
            throw $this->statusException('Antrian hanya bisa diselesaikan setelah dipanggil atau dilayani.');
        }

        return $this->transition($queue, PatientQueueStatus::Finished, $actor, [
            'finished_at' => now(),
        ]);
    }

    public function cancel(PatientQueue $queue, User $actor): void
    {
        $actor->authorizeBranch($queue->branch_id);

        if (! $queue->canBeCancelled()) {
            throw $this->statusException('Antrian tidak bisa dibatalkan dari status saat ini.');
        }

        $queue->fill([
            'status' => PatientQueueStatus::Cancelled,
            'cancelled_at' => now(),
            'called_by' => $queue->called_by ?? $actor->id,
        ])->save();

        $queue->delete();
    }

    private function doctor(mixed $doctorId): ?Doctor
    {
        if ($doctorId === null || $doctorId === '') {
            return null;
        }

        return Doctor::query()->findOrFail($doctorId);
    }

    private function shiftSession(mixed $shiftSessionId, int $branchId): ?ShiftSession
    {
        if ($shiftSessionId === null || $shiftSessionId === '') {
            return null;
        }

        $shiftSession = ShiftSession::query()
            ->with('shift')
            ->findOrFail($shiftSessionId);

        if ((int) $shiftSession->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'shift_session_id' => 'Shift harian harus berada di cabang yang sama dengan antrian.',
            ]);
        }

        return $shiftSession;
    }

    private function nextSequence(int $branchId, ?int $doctorId, ?int $shiftSessionId, string $queueDate): int
    {
        $query = PatientQueue::withTrashed()
            ->where('branch_id', $branchId)
            ->whereDate('queue_date', $queueDate)
            ->when($doctorId === null, fn (Builder $query) => $query->whereNull('doctor_id'), fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->when($shiftSessionId === null, fn (Builder $query) => $query->whereNull('shift_session_id'), fn (Builder $query) => $query->where('shift_session_id', $shiftSessionId))
            ->lockForUpdate();

        return (int) $query->max('sequence') + 1;
    }

    private function queueNumber(?Doctor $doctor, ?ShiftSession $shiftSession, int $sequence): string
    {
        $doctorCode = $doctor?->code ?? 'UM';
        $doctorPart = preg_replace('/[^A-Z0-9]/', '', strtoupper($doctorCode)) ?: 'UM';
        $shiftCode = $shiftSession?->shift?->code ?? ($shiftSession ? 'S'.$shiftSession->id : 'NS');
        $shiftPart = preg_replace('/[^A-Z0-9]/', '', strtoupper($shiftCode)) ?: 'NS';

        return $doctorPart.'-'.$shiftPart.'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function transition(PatientQueue $queue, PatientQueueStatus $status, User $actor, array $attributes): PatientQueue
    {
        $actor->authorizeBranch($queue->branch_id);

        $queue->fill(array_merge([
            'status' => $status,
            'called_by' => $queue->called_by ?? $actor->id,
        ], $attributes))->save();

        return $queue->load(['branch', 'doctor', 'patient', 'visit', 'shiftSession.shift', 'creator', 'caller']);
    }

    private function statusException(string $message): ValidationException
    {
        return ValidationException::withMessages([
            'status' => $message,
        ]);
    }
}
