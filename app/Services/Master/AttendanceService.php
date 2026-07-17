<?php

namespace App\Services\Master;

use App\Enums\AttendanceRecordStatus;
use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\ShiftSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    /**
     * @return Builder<AttendanceRecord>
     */
    public function recordsQuery(?string $status = null, ?string $branchId = null, ?string $userId = null, ?string $date = null): Builder
    {
        return AttendanceRecord::query()
            ->with(['user:id,name,email', 'branch:id,code,name', 'shift:id,code,name', 'shiftSession:id,shift_date'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($userId !== null && $userId !== '', fn (Builder $query) => $query->where('user_id', $userId))
            ->when($date !== null && $date !== '', fn (Builder $query) => $query->whereDate('attendance_date', $date))
            ->latest('attendance_date')
            ->latest('id');
    }

    /**
     * @return Builder<AttendanceRequest>
     */
    public function requestsQuery(?string $status = null, ?string $type = null, ?string $branchId = null, ?string $userId = null): Builder
    {
        return AttendanceRequest::query()
            ->with(['user:id,name,email', 'branch:id,code,name', 'shiftSession:id,shift_date', 'approver:id,name'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($userId !== null && $userId !== '', fn (Builder $query) => $query->where('user_id', $userId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function checkIn(array $data, User $actor): AttendanceRecord
    {
        return DB::transaction(function () use ($data, $actor): AttendanceRecord {
            $shiftSession = $this->shiftSession($data['shift_session_id'] ?? null);
            $attendanceDate = $data['attendance_date'];
            $userId = (int) ($data['user_id'] ?? $actor->id);
            $actor->authorizeBranch($shiftSession?->branch_id ?? ($data['branch_id'] ?? null));
            $this->authorizeTargetUser($actor, $userId);

            if (AttendanceRecord::query()->where('user_id', $userId)->whereDate('attendance_date', $attendanceDate)->exists()) {
                throw ValidationException::withMessages([
                    'attendance_date' => 'User ini sudah check in pada tanggal tersebut.',
                ]);
            }

            return AttendanceRecord::query()->create([
                'user_id' => $userId,
                'branch_id' => $shiftSession?->branch_id ?? $data['branch_id'],
                'shift_id' => $shiftSession?->shift_id ?? ($data['shift_id'] ?? null),
                'shift_session_id' => $shiftSession?->id,
                'attendance_date' => $attendanceDate,
                'status' => AttendanceRecordStatus::CheckedIn,
                'check_in_at' => $data['check_in_at'] ?? now(),
                'break_minutes' => 0,
                'overtime_minutes' => 0,
                'notes' => $data['notes'] ?? null,
            ])->load(['user', 'branch', 'shift', 'shiftSession']);
        });
    }

    public function startBreak(AttendanceRecord $record, User $actor): AttendanceRecord
    {
        $actor->authorizeBranch($record->branch_id);

        if (! $record->canStartBreak()) {
            throw ValidationException::withMessages([
                'status' => 'Istirahat hanya dapat dimulai setelah absen masuk dan sebelum absen pulang.',
            ]);
        }

        $record->fill([
            'status' => AttendanceRecordStatus::OnBreak,
            'break_started_at' => now(),
        ])->save();

        return $record->load(['user', 'branch', 'shift', 'shiftSession']);
    }

    public function endBreak(AttendanceRecord $record, User $actor): AttendanceRecord
    {
        $actor->authorizeBranch($record->branch_id);

        if (! $record->canEndBreak()) {
            throw ValidationException::withMessages([
                'status' => 'Tidak ada istirahat aktif untuk diselesaikan.',
            ]);
        }

        $endedAt = now();
        $startedAt = $record->break_started_at ?? $endedAt;
        $minutes = max((int) $startedAt->diffInMinutes($endedAt), 0);

        $record->fill([
            'status' => AttendanceRecordStatus::CheckedIn,
            'break_ended_at' => $endedAt,
            'break_minutes' => (int) $record->break_minutes + $minutes,
        ])->save();

        return $record->load(['user', 'branch', 'shift', 'shiftSession']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function checkOut(AttendanceRecord $record, User $actor, array $data = []): AttendanceRecord
    {
        $actor->authorizeBranch($record->branch_id);

        if (! $record->canCheckOut()) {
            throw ValidationException::withMessages([
                'status' => 'Absen pulang hanya dapat dilakukan dari status absen masuk.',
            ]);
        }

        $record->fill([
            'status' => AttendanceRecordStatus::CheckedOut,
            'check_out_at' => $data['check_out_at'] ?? now(),
            'overtime_minutes' => $data['overtime_minutes'] ?? $record->overtime_minutes,
            'notes' => $data['notes'] ?? $record->notes,
        ])->save();

        return $record->load(['user', 'branch', 'shift', 'shiftSession']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRequest(array $data, User $actor): AttendanceRequest
    {
        $branchId = $data['branch_id'] ?? $this->shiftSession($data['shift_session_id'] ?? null)?->branch_id;
        $actor->authorizeBranch($branchId);
        $this->authorizeTargetUser($actor, (int) ($data['user_id'] ?? $actor->id));

        return AttendanceRequest::query()->create([
            'user_id' => $data['user_id'] ?? $actor->id,
            'branch_id' => $data['branch_id'] ?? null,
            'shift_session_id' => $data['shift_session_id'] ?? null,
            'type' => $data['type'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'total_minutes' => $data['total_minutes'] ?? $this->minutesFromTimeRange($data['type'], $data['start_time'] ?? null, $data['end_time'] ?? null),
            'reason' => $data['reason'],
            'status' => AttendanceRequestStatus::Pending,
        ])->load(['user', 'branch', 'shiftSession', 'approver']);
    }

    public function approve(AttendanceRequest $attendanceRequest, User $actor, ?string $notes = null): AttendanceRequest
    {
        $actor->authorizeBranch($attendanceRequest->branch_id);

        if (! $attendanceRequest->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Pengajuan ini sudah diproses.',
            ]);
        }

        return DB::transaction(function () use ($attendanceRequest, $actor, $notes): AttendanceRequest {
            $attendanceRequest->fill([
                'status' => AttendanceRequestStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            if ($attendanceRequest->type === AttendanceRequestType::Overtime && $attendanceRequest->total_minutes !== null) {
                AttendanceRecord::query()
                    ->where('user_id', $attendanceRequest->user_id)
                    ->whereDate('attendance_date', $attendanceRequest->start_date)
                    ->update(['overtime_minutes' => $attendanceRequest->total_minutes]);
            }

            return $attendanceRequest->load(['user', 'branch', 'shiftSession', 'approver']);
        });
    }

    public function reject(AttendanceRequest $attendanceRequest, User $actor, ?string $notes = null): AttendanceRequest
    {
        $actor->authorizeBranch($attendanceRequest->branch_id);

        if (! $attendanceRequest->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Pengajuan ini sudah diproses.',
            ]);
        }

        $attendanceRequest->fill([
            'status' => AttendanceRequestStatus::Rejected,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ])->save();

        return $attendanceRequest->load(['user', 'branch', 'shiftSession', 'approver']);
    }

    private function shiftSession(mixed $shiftSessionId): ?ShiftSession
    {
        if ($shiftSessionId === null || $shiftSessionId === '') {
            return null;
        }

        return ShiftSession::query()->findOrFail($shiftSessionId);
    }

    private function minutesFromTimeRange(string $type, ?string $startTime, ?string $endTime): ?int
    {
        if ($type !== AttendanceRequestType::Overtime->value || $startTime === null || $endTime === null) {
            return null;
        }

        $start = Carbon::parse($startTime);
        $end = Carbon::parse($endTime);

        return max((int) $start->diffInMinutes($end), 0);
    }

    private function authorizeTargetUser(User $actor, int $userId): void
    {
        $target = User::query()->findOrFail($userId);

        if (! $actor->canAccessUser($target)) {
            throw new AuthorizationException('User absensi berada di luar cabang yang dapat diakses.');
        }
    }
}
