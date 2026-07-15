<?php

namespace App\Services\Master;

use App\Models\MembershipHistory;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MembershipService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly DocumentNumberService $documentNumberService
    ) {}

    /**
     * @return Builder<MembershipLevel>
     */
    public function levelQuery(?string $active = null): Builder
    {
        return MembershipLevel::query()
            ->withCount('memberships')
            ->when($active === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($active === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->orderByDesc('is_default')
            ->orderBy('min_points')
            ->orderBy('name');
    }

    /**
     * @return Builder<PatientMembership>
     */
    public function membershipQuery(?string $status = null, ?string $levelId = null): Builder
    {
        return PatientMembership::query()
            ->with(['patient:id,patient_number,name,phone', 'level:id,code,name,discount_percent'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($levelId !== null && $levelId !== '', fn (Builder $query) => $query->where('membership_level_id', $levelId))
            ->latest('id');
    }

    /**
     * @return Builder<MembershipHistory>
     */
    public function historyQuery(?string $patientId = null): Builder
    {
        return MembershipHistory::query()
            ->with(['patient:id,patient_number,name', 'level:id,code,name', 'changer:id,name,email'])
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->latest('started_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createLevel(array $data, User $actor): MembershipLevel
    {
        $this->authorizePermission($actor, 'memberships.create');

        return DB::transaction(function () use ($data): MembershipLevel {
            if ($data['is_default']) {
                MembershipLevel::query()->update(['is_default' => false]);
            }

            return MembershipLevel::query()->create($this->levelAttributes($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateLevel(MembershipLevel $level, array $data, User $actor): MembershipLevel
    {
        $this->authorizePermission($actor, 'memberships.edit');

        return DB::transaction(function () use ($level, $data): MembershipLevel {
            if ($data['is_default']) {
                MembershipLevel::query()
                    ->whereKeyNot($level->id)
                    ->update(['is_default' => false]);
            }

            $level->fill($this->levelAttributes($data, $level))->save();

            return $level->refresh();
        });
    }

    public function deleteLevel(MembershipLevel $level, User $actor): void
    {
        $this->authorizePermission($actor, 'memberships.delete');
        $level->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data, User $actor): PatientMembership
    {
        $this->authorizePermission($actor, 'memberships.create');
        $patient = Patient::query()->withoutGlobalScope('accessible_patient')->findOrFail($data['patient_id']);
        if (! $patient->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }

        return DB::transaction(function () use ($data, $actor): PatientMembership {
            $data['member_number'] = $this->documentNumberService->resolve(
                'membership-member',
                $data['member_number'] ?? null,
                'patient_memberships',
                'member_number',
                null,
                Carbon::parse($data['registered_at']),
                'member_number'
            );

            $membership = PatientMembership::query()->create($this->membershipAttributes($data));
            $this->recordHistory($membership, $actor, $data['notes'] ?? 'Registrasi member.');

            return $membership->load(['patient', 'level']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateMembership(PatientMembership $membership, array $data, User $actor): PatientMembership
    {
        $this->authorizePermission($actor, 'memberships.edit');

        if (! $membership->patient?->isAccessibleTo($actor)) {
            throw new AuthorizationException('Membership pasien berada di luar cabang yang dapat diakses.');
        }

        return DB::transaction(function () use ($membership, $data, $actor): PatientMembership {
            $data['member_number'] = $data['member_number'] ?: $membership->member_number;
            $changed = (int) $membership->membership_level_id !== (int) $data['membership_level_id']
                || $membership->status->value !== $data['status']
                || $membership->registered_at?->toDateString() !== $data['registered_at']
                || $membership->expired_at?->toDateString() !== ($data['expired_at'] ?? null);

            $membership->fill($this->membershipAttributes($data))->save();

            if ($changed) {
                MembershipHistory::query()
                    ->where('patient_id', $membership->patient_id)
                    ->whereNull('ended_at')
                    ->update(['ended_at' => now()->toDateString()]);

                $this->recordHistory($membership->refresh(), $actor, $data['notes'] ?? 'Perubahan membership.');
            }

            return $membership->refresh()->load(['patient', 'level']);
        });
    }

    public function deleteMembership(PatientMembership $membership, User $actor): void
    {
        $this->authorizePermission($actor, 'memberships.delete');

        if (! $membership->patient?->isAccessibleTo($actor)) {
            throw new AuthorizationException('Membership pasien berada di luar cabang yang dapat diakses.');
        }

        DB::transaction(function () use ($membership, $actor): void {
            $membership->fill(['status' => 'inactive'])->save();

            MembershipHistory::query()
                ->where('patient_id', $membership->patient_id)
                ->whereNull('ended_at')
                ->update(['ended_at' => now()->toDateString()]);

            $this->recordHistory($membership, $actor, 'Membership dinonaktifkan.');
            $membership->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function levelAttributes(array $data, ?MembershipLevel $level = null): array
    {
        return [
            'code' => $this->codeGenerator->resolve('membership', $data['code'] ?? null, 'membership_levels', 'code', $level?->id),
            'name' => $data['name'],
            'min_points' => $data['min_points'],
            'discount_percent' => $data['discount_percent'],
            'is_default' => $data['is_default'],
            'is_active' => $data['is_active'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function membershipAttributes(array $data): array
    {
        return [
            'patient_id' => $data['patient_id'],
            'membership_level_id' => $data['membership_level_id'],
            'member_number' => $data['member_number'],
            'registered_at' => $data['registered_at'],
            'expired_at' => $data['expired_at'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function recordHistory(PatientMembership $membership, User $actor, ?string $notes = null): MembershipHistory
    {
        return MembershipHistory::query()->create([
            'patient_id' => $membership->patient_id,
            'membership_level_id' => $membership->membership_level_id,
            'changed_by' => $actor->id,
            'member_number' => $membership->member_number,
            'status' => $membership->status,
            'started_at' => $membership->registered_at ?? now()->toDateString(),
            'ended_at' => $membership->expired_at,
            'notes' => $notes,
        ]);
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola membership.');
        }
    }
}
