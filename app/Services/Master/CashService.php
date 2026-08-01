<?php

namespace App\Services\Master;

use App\Enums\CashSessionStatus;
use App\Models\CashSession;
use App\Models\ShiftSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashService
{
    /**
     * @return Builder<CashSession>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $cashDate = null): Builder
    {
        return CashSession::query()
            ->with([
                'branch:id,name,code',
                'shiftSession.shift:id,name,code,start_time,end_time,is_cross_day',
                'shiftSession.user:id,name,email',
                'opener:id,name,email',
                'closer:id,name,email',
                'approver:id,name,email',
            ])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($cashDate !== null && $cashDate !== '', fn (Builder $query) => $query->whereDate('cash_date', $cashDate))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function open(array $data, User $actor): CashSession
    {
        return DB::transaction(function () use ($data, $actor): CashSession {
            $shiftSession = ShiftSession::query()
                ->with(['branch', 'shift', 'user'])
                ->lockForUpdate()
                ->findOrFail($data['shift_session_id']);

            $actor->authorizeBranch($shiftSession->branch_id);

            if (! $shiftSession->isOpen()) {
                throw ValidationException::withMessages([
                    'shift_session_id' => 'Shift harian harus aktif untuk membuka kas.',
                ]);
            }

            $cashExists = CashSession::query()
                ->where('shift_session_id', $shiftSession->id)
                ->exists();

            if ($cashExists) {
                throw ValidationException::withMessages([
                    'shift_session_id' => 'Kas untuk shift harian ini sudah dibuka.',
                ]);
            }

            return CashSession::query()
                ->create([
                    'branch_id' => $shiftSession->branch_id,
                    'shift_session_id' => $shiftSession->id,
                    'opened_by' => $actor->id,
                    'cash_date' => $shiftSession->shift_date,
                    'opening_cash' => $data['opening_cash'],
                    'status' => CashSessionStatus::Open,
                    'opened_at' => now(),
                    'opening_notes' => $data['opening_notes'] ?? null,
                ])
                ->load(['branch', 'shiftSession.shift', 'shiftSession.user', 'opener', 'closer', 'approver']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function close(CashSession $cashSession, array $data, User $actor): CashSession
    {
        return DB::transaction(function () use ($cashSession, $data, $actor): CashSession {
            $cashSession = CashSession::query()->lockForUpdate()->findOrFail($cashSession->id);
            $actor->authorizeBranch($cashSession->branch_id);

            if (! $cashSession->isOpen()) {
                throw ValidationException::withMessages([
                    'actual_cash' => 'Kas hanya bisa ditutup dari status aktif.',
                ]);
            }

            $expectedCash = (float) $data['expected_cash'];
            $actualCash = (float) $data['actual_cash'];

            $cashSession->fill([
                'closed_by' => $actor->id,
                'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash,
                'variance' => $actualCash - $expectedCash,
                'status' => CashSessionStatus::PendingApproval,
                'closed_at' => now(),
                'closing_notes' => $data['closing_notes'] ?? null,
            ])->save();

            return $cashSession->load(['branch', 'shiftSession.shift', 'shiftSession.user', 'opener', 'closer', 'approver']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function approve(CashSession $cashSession, array $data, User $actor): CashSession
    {
        return DB::transaction(function () use ($cashSession, $data, $actor): CashSession {
            $cashSession = CashSession::query()->lockForUpdate()->findOrFail($cashSession->id);
            $actor->authorizeBranch($cashSession->branch_id);
            $this->ensurePendingApproval($cashSession);

            $cashSession->fill([
                'approved_by' => $actor->id,
                'status' => CashSessionStatus::Approved,
                'approved_at' => now(),
                'rejected_at' => null,
                'approval_notes' => $data['approval_notes'] ?? null,
            ])->save();

            return $cashSession->load(['branch', 'shiftSession.shift', 'shiftSession.user', 'opener', 'closer', 'approver']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function reject(CashSession $cashSession, array $data, User $actor): CashSession
    {
        return DB::transaction(function () use ($cashSession, $data, $actor): CashSession {
            $cashSession = CashSession::query()->lockForUpdate()->findOrFail($cashSession->id);
            $actor->authorizeBranch($cashSession->branch_id);
            $this->ensurePendingApproval($cashSession);

            $cashSession->fill([
                'approved_by' => $actor->id,
                'status' => CashSessionStatus::Rejected,
                'approved_at' => null,
                'rejected_at' => now(),
                'approval_notes' => $data['approval_notes'] ?? null,
            ])->save();

            return $cashSession->load(['branch', 'shiftSession.shift', 'shiftSession.user', 'opener', 'closer', 'approver']);
        });
    }

    private function ensurePendingApproval(CashSession $cashSession): void
    {
        if (! $cashSession->isPendingApproval()) {
            throw ValidationException::withMessages([
                'approval_notes' => 'Kas hanya bisa diproses dari status menunggu approval.',
            ]);
        }
    }
}
