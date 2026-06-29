<?php

namespace App\Services\Master;

use App\Enums\PrescriptionStatus;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrescriptionService
{
    /**
     * @return Builder<Prescription>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $patientId = null): Builder
    {
        return Prescription::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name,phone', 'doctor:id,code,name', 'pharmacist:id,code,name', 'creator:id,name,email', 'verifier:id,name,email'])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Prescription
    {
        return DB::transaction(function () use ($data, $actor): Prescription {
            $prescription = Prescription::query()->create([
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'patient_visit_id' => $data['patient_visit_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'pharmacist_id' => $data['pharmacist_id'] ?? null,
                'created_by' => $actor->id,
                'prescription_number' => $data['prescription_number'],
                'prescription_date' => $data['prescription_date'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($prescription, $data['items']);

            return $prescription->load(['branch', 'patient', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Prescription $prescription, array $data): Prescription
    {
        if (! $prescription->canBeEdited()) {
            throw ValidationException::withMessages([
                'prescription_number' => 'Resep yang sudah diverifikasi atau dibatalkan tidak bisa diperbarui.',
            ]);
        }

        return DB::transaction(function () use ($prescription, $data): Prescription {
            $prescription->fill([
                'branch_id' => $data['branch_id'],
                'patient_id' => $data['patient_id'],
                'patient_visit_id' => $data['patient_visit_id'] ?? null,
                'doctor_id' => $data['doctor_id'] ?? null,
                'pharmacist_id' => $data['pharmacist_id'] ?? null,
                'prescription_number' => $data['prescription_number'],
                'prescription_date' => $data['prescription_date'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $prescription->items()->delete();
            $this->syncItems($prescription, $data['items']);

            return $prescription->load(['branch', 'patient', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function verify(Prescription $prescription, array $data, User $actor): Prescription
    {
        if (! $prescription->canBeVerified()) {
            throw ValidationException::withMessages([
                'verification_notes' => 'Hanya resep dengan status menunggu verifikasi yang bisa diverifikasi.',
            ]);
        }

        $prescription->fill([
            'pharmacist_id' => $data['pharmacist_id'] ?? $prescription->pharmacist_id,
            'verified_by' => $actor->id,
            'verified_at' => now(),
            'status' => PrescriptionStatus::Verified,
            'verification_notes' => $data['verification_notes'] ?? null,
        ])->save();

        return $prescription->load(['branch', 'patient', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
    }

    public function cancel(Prescription $prescription): void
    {
        if (! $prescription->canBeEdited()) {
            throw ValidationException::withMessages([
                'prescription_number' => 'Resep yang sudah diverifikasi tidak bisa dibatalkan.',
            ]);
        }

        $prescription->fill([
            'status' => PrescriptionStatus::Cancelled,
        ])->save();

        $prescription->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Prescription $prescription, array $items): void
    {
        foreach ($items as $item) {
            $prescription->items()->create([
                'medicine_id' => $item['medicine_id'],
                'quantity' => $item['quantity'],
                'dose' => $item['dose'],
                'usage_rule' => $item['usage_rule'],
                'duration' => $item['duration'] ?? null,
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }
}
