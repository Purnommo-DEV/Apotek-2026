<?php

namespace App\Services\Master;

use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DoctorService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return Builder<Doctor>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $specialization = null): Builder
    {
        return Doctor::query()
            ->with(['user:id,name,email', 'schedules.branch:id,code,name'])
            ->withCount('schedules')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($specialization !== null && $specialization !== '', fn (Builder $query) => $query->where('specialization', 'like', "%{$specialization}%"))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->whereHas(
                'schedules',
                fn (Builder $relation) => $relation->where('branch_id', $branchId)
            ))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Doctor
    {
        $this->authorizePayload($data, $actor, 'doctors.create');

        return DB::transaction(function () use ($data): Doctor {
            $doctor = Doctor::query()->create($this->doctorAttributes($data));

            $this->syncSchedules($doctor, $data['schedules']);

            return $doctor->load(['user', 'schedules.branch']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Doctor $doctor, array $data, User $actor): Doctor
    {
        $this->authorizeDoctor($doctor, $actor, 'doctors.edit');
        $this->authorizePayload($data, $actor, 'doctors.edit');

        return DB::transaction(function () use ($doctor, $data): Doctor {
            $doctor->fill($this->doctorAttributes($data, $doctor))->save();

            $this->syncSchedules($doctor, $data['schedules']);

            return $doctor->load(['user', 'schedules.branch']);
        });
    }

    public function delete(Doctor $doctor, User $actor): void
    {
        $this->authorizeDoctor($doctor, $actor, 'doctors.delete');

        DB::transaction(function () use ($doctor): void {
            $doctor->schedules()->delete();
            $doctor->delete();
        });
    }

    /**
     * @return array<int, string>
     */
    public function days(): array
    {
        return [
            0 => 'Minggu',
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function doctorAttributes(array $data, ?Doctor $doctor = null): array
    {
        return [
            'user_id' => $data['user_id'] ?? null,
            'code' => $this->codeGenerator->resolve('doctor', $data['code'] ?? null, 'doctors', 'code', $doctor?->id),
            'name' => $data['name'],
            'specialization' => $data['specialization'] ?? null,
            'sip_number' => $data['sip_number'],
            'str_number' => $data['str_number'],
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'service_fee' => $data['service_fee'],
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $schedules
     */
    private function syncSchedules(Doctor $doctor, array $schedules): void
    {
        $doctor->schedules()->delete();

        collect($schedules)
            ->map(fn (array $schedule): array => [
                'branch_id' => (int) $schedule['branch_id'],
                'day_of_week' => (int) $schedule['day_of_week'],
                'start_time' => $schedule['start_time'],
                'end_time' => $schedule['end_time'],
                'quota' => $schedule['quota'] ?? null,
                'is_active' => filter_var($schedule['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
            ])
            ->each(fn (array $schedule): DoctorSchedule => $doctor->schedules()->create($schedule));
    }

    /** @param array<string, mixed> $data */
    private function authorizePayload(array $data, User $actor, string $permission): void
    {
        $this->authorizePermission($actor, $permission);

        $schedules = $data['schedules'] ?? [];
        if (! $actor->canAccessAllBranches() && $schedules === []) {
            throw new AuthorizationException('Dokter cabang wajib memiliki jadwal pada cabang yang dapat diakses.');
        }

        foreach ($schedules as $schedule) {
            $actor->authorizeBranch($schedule['branch_id'] ?? null);
        }

        $userId = $data['user_id'] ?? null;
        if ($userId !== null) {
            $targetUser = User::query()->findOrFail($userId);

            if (! $actor->canAccessUser($targetUser)) {
                throw new AuthorizationException('Akun dokter berada di luar cabang yang dapat diakses.');
            }
        }
    }

    private function authorizeDoctor(Doctor $doctor, User $actor, string $permission): void
    {
        $this->authorizePermission($actor, $permission);

        if (! $doctor->isAccessibleTo($actor)) {
            throw new AuthorizationException('Dokter berada di luar cabang yang dapat diakses.');
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola dokter.');
        }
    }
}
