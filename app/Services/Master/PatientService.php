<?php

namespace App\Services\Master;

use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PatientService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly AuditTrailService $auditTrailService
    ) {}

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
    public function create(array $data, User $actor): Patient
    {
        $this->authorizePermission($actor, 'patients.create');
        $this->ensureActorHasBranchContext($actor);

        $patient = Patient::query()->create($this->patientAttributes($data));
        $this->auditTrailService->record(
            'patient.owner_assigned',
            'created',
            $actor->id,
            'patients',
            $patient,
            null,
            ['branch_ids' => $actor->accessibleBranchIds()],
            'Patient ownership assigned from creator branch access.'
        );

        return $patient;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Patient $patient, array $data, User $actor): Patient
    {
        $this->authorizePatient($patient, $actor, 'patients.edit');
        $patient->fill($this->patientAttributes($data, $patient))->save();

        return $patient->refresh();
    }

    public function delete(Patient $patient, User $actor): void
    {
        $this->authorizePatient($patient, $actor, 'patients.delete');
        $patient->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVisit(array $data, User $actor): PatientVisit
    {
        $this->authorizePermission($actor, 'patients.create');
        $actor->authorizeBranch($data['branch_id'] ?? null);
        $patient = Patient::query()
            ->withoutGlobalScope('accessible_patient')
            ->findOrFail($data['patient_id']);

        if (! $patient->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }

        return DB::transaction(function () use ($data, $actor): PatientVisit {
            return PatientVisit::query()
                ->create([
                    'patient_id' => $data['patient_id'],
                    'branch_id' => $data['branch_id'],
                    'doctor_id' => $data['doctor_id'] ?? null,
                    'created_by' => $actor->id,
                    'visit_number' => $this->documentNumberService->resolve(
                        'patient-visit',
                        $data['visit_number'] ?? null,
                        'patient_visits',
                        'visit_number',
                        null,
                        Carbon::parse($data['visit_date'])
                    ),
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
    private function patientAttributes(array $data, ?Patient $patient = null): array
    {
        return [
            'patient_number' => $this->documentNumberService->resolve(
                'patient',
                $data['patient_number'] ?? null,
                'patients',
                'patient_number',
                $patient?->id
            ),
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

    private function authorizePatient(Patient $patient, User $actor, string $permission): void
    {
        $this->authorizePermission($actor, $permission);

        if (! $patient->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola pasien.');
        }
    }

    private function ensureActorHasBranchContext(User $actor): void
    {
        if (! $actor->canAccessAllBranches() && $actor->accessibleBranchIds() === []) {
            throw new AuthorizationException('User tidak memiliki cabang aktif untuk membuat pasien.');
        }
    }
}
