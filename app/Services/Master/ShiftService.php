<?php

namespace App\Services\Master;

use App\Enums\ShiftSessionStatus;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return Builder<Shift>
     */
    public function query(?string $status = null): Builder
    {
        return Shift::query()
            ->withCount('sessions')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->latest('id');
    }

    /**
     * @return Builder<ShiftSession>
     */
    public function sessionQuery(?string $status = null, ?string $branchId = null, ?string $shiftDate = null): Builder
    {
        return ShiftSession::query()
            ->with(['branch:id,name,code', 'shift:id,name,code,start_time,end_time,is_cross_day', 'user:id,name,email', 'pharmacist:id,name,sip_number'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($shiftDate !== null && $shiftDate !== '', fn (Builder $query) => $query->whereDate('shift_date', $shiftDate))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Shift
    {
        $this->authorizePermission($actor, 'shifts.create');

        return Shift::query()->create($this->shiftAttributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Shift $shift, array $data, User $actor): Shift
    {
        $this->authorizePermission($actor, 'shifts.edit');

        $shift->fill($this->shiftAttributes($data, $shift))->save();

        return $shift->refresh();
    }

    public function delete(Shift $shift, User $actor): void
    {
        $this->authorizePermission($actor, 'shifts.delete');
        $shift->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function openSession(array $data, User $actor): ShiftSession
    {
        $this->authorizePermission($actor, 'shifts.create');
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data): ShiftSession {
            $duplicateExists = ShiftSession::query()
                ->where('branch_id', $data['branch_id'])
                ->where('shift_id', $data['shift_id'])
                ->whereDate('shift_date', $data['shift_date'])
                ->where('status', ShiftSessionStatus::Open)
                ->exists();

            if ($duplicateExists) {
                throw ValidationException::withMessages([
                    'shift_id' => 'Shift ini masih aktif untuk cabang dan tanggal yang dipilih.',
                ]);
            }

            return ShiftSession::query()
                ->create([
                    'branch_id' => $data['branch_id'],
                    'shift_id' => $data['shift_id'],
                    'user_id' => $data['user_id'],
                    'pharmacist_id' => $data['pharmacist_id'] ?? null,
                    'shift_date' => $data['shift_date'],
                    'status' => ShiftSessionStatus::Open,
                    'opened_at' => now(),
                    'opening_notes' => $data['opening_notes'] ?? null,
                ])
                ->load(['branch', 'shift', 'user', 'pharmacist']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function closeSession(ShiftSession $session, array $data, User $actor): ShiftSession
    {
        $this->authorizePermission($actor, 'shifts.edit');
        $actor->authorizeBranch($session->branch_id);

        if (! $session->isOpen()) {
            throw ValidationException::withMessages([
                'closing_notes' => 'Shift harian sudah ditutup.',
            ]);
        }

        $session->fill([
            'status' => ShiftSessionStatus::Closed,
            'closed_at' => now(),
            'closing_notes' => $data['closing_notes'] ?? null,
        ])->save();

        return $session->load(['branch', 'shift', 'user', 'pharmacist']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function shiftAttributes(array $data, ?Shift $shift = null): array
    {
        return [
            'code' => $this->codeGenerator->resolve('shift', $data['code'] ?? null, 'shifts', 'code', $shift?->id),
            'name' => $data['name'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'is_cross_day' => filter_var($data['is_cross_day'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola shift.');
        }
    }
}
