<?php

namespace App\Services\Master;

use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PatientService
{
    /**
     * @return Builder<Patient>
     */
    public function query(?string $status = null, ?string $gender = null, ?string $city = null): Builder
    {
        return Patient::query()
            ->withCount('visits')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($gender !== null && $gender !== '', fn (Builder $query) => $query->where('gender', $gender))
            ->when($city !== null && $city !== '', fn (Builder $query) => $query->where('city', 'like', "%{$city}%"))
            ->latest('id');
    }

    /**
     * @return Builder<PatientVisit>
     */
    public function visitQuery(?string $patientId = null, ?string $branchId = null, ?string $status = null): Builder
    {
        return PatientVisit::query()
            ->with(['patient:id,patient_number,name,phone', 'branch:id,code,name', 'doctor:id,code,name', 'creator:id,name,email'])
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->latest('visit_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Patient
    {
        return Patient::query()->create($this->patientAttributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Patient $patient, array $data): Patient
    {
        $patient->fill($this->patientAttributes($data))->save();

        return $patient->refresh();
    }

    public function delete(Patient $patient): void
    {
        $patient->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVisit(array $data, User $actor): PatientVisit
    {
        return DB::transaction(function () use ($data, $actor): PatientVisit {
            return PatientVisit::query()
                ->create([
                    'patient_id' => $data['patient_id'],
                    'branch_id' => $data['branch_id'],
                    'doctor_id' => $data['doctor_id'] ?? null,
                    'created_by' => $actor->id,
                    'visit_number' => $data['visit_number'],
                    'visit_date' => $data['visit_date'],
                    'complaint' => $data['complaint'] ?? null,
                    'diagnosis' => $data['diagnosis'] ?? null,
                    'treatment_notes' => $data['treatment_notes'] ?? null,
                    'status' => $data['status'],
                    'notes' => $data['notes'] ?? null,
                ])
                ->load(['patient', 'branch', 'doctor', 'creator']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function patientAttributes(array $data): array
    {
        return [
            'patient_number' => $data['patient_number'],
            'name' => $data['name'],
            'gender' => $data['gender'],
            'birth_date' => $data['birth_date'] ?? null,
            'identity_number' => $data['identity_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
            'allergy_notes' => $data['allergy_notes'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
