<?php

namespace App\Services\Master;

use App\Enums\MedicalExaminationStatus;
use App\Enums\PrescriptionStatus;
use App\Models\MedicalExamination;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Foundation\TaxEngine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrescriptionService
{
    public function __construct(
        private readonly MedicalRecordAuditService $auditService,
        private readonly DocumentNumberService $documentNumberService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly PolicyEngine $policyEngine,
        private readonly TaxEngine $taxEngine
    ) {}

    /**
     * @return Builder<Prescription>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $patientId = null): Builder
    {
        return Prescription::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name,phone', 'visit:id,visit_number', 'examination:id,examination_number', 'doctor:id,code,name', 'pharmacist:id,code,name', 'creator:id,name,email', 'verifier:id,name,email'])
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
            $examination = $this->examination($data['medical_examination_id'] ?? null);
            $payload = $this->payload($data, $examination);
            $actor->authorizeBranch($payload['branch_id'] ?? null);

            $prescription = Prescription::query()->create([
                'branch_id' => $payload['branch_id'],
                'patient_id' => $payload['patient_id'],
                'patient_visit_id' => $payload['patient_visit_id'],
                'medical_examination_id' => $payload['medical_examination_id'],
                'doctor_id' => $payload['doctor_id'],
                'pharmacist_id' => $payload['pharmacist_id'],
                'created_by' => $actor->id,
                'prescription_number' => $this->documentNumberService->resolve(
                    'prescription',
                    $data['prescription_number'] ?? null,
                    'prescriptions',
                    'prescription_number',
                    null,
                    Carbon::parse($data['prescription_date'])
                ),
                'prescription_date' => $data['prescription_date'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($prescription, $data['items']);

            $this->auditService->record(
                (int) $prescription->patient_id,
                'prescription.created',
                $actor,
                $prescription,
                null,
                $this->auditPayload($prescription->load('items')),
                'Resep dibuat.'
            );

            return $prescription->load(['branch', 'patient', 'visit', 'examination', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Prescription $prescription, array $data, User $actor): Prescription
    {
        $actor->authorizeBranch($prescription->branch_id);

        if (! $prescription->canBeEdited()) {
            throw ValidationException::withMessages([
                'prescription_number' => 'Resep yang sudah diverifikasi atau dibatalkan tidak bisa diperbarui.',
            ]);
        }

        return DB::transaction(function () use ($prescription, $data, $actor): Prescription {
            $before = $this->auditPayload($prescription->load('items'));
            $examination = $this->examination($data['medical_examination_id'] ?? null);
            $payload = $this->payload($data, $examination);
            $actor->authorizeBranch($payload['branch_id'] ?? null);

            $prescription->fill([
                'branch_id' => $payload['branch_id'],
                'patient_id' => $payload['patient_id'],
                'patient_visit_id' => $payload['patient_visit_id'],
                'medical_examination_id' => $payload['medical_examination_id'],
                'doctor_id' => $payload['doctor_id'],
                'pharmacist_id' => $payload['pharmacist_id'],
                'prescription_number' => $this->documentNumberService->resolve(
                    'prescription',
                    $data['prescription_number'] ?? null,
                    'prescriptions',
                    'prescription_number',
                    $prescription->id,
                    Carbon::parse($data['prescription_date'])
                ),
                'prescription_date' => $data['prescription_date'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $prescription->items()->delete();
            $this->syncItems($prescription, $data['items']);

            $this->auditService->record(
                (int) $prescription->patient_id,
                'prescription.updated',
                $actor,
                $prescription,
                $before,
                $this->auditPayload($prescription->load('items')),
                'Resep diperbarui.'
            );

            return $prescription->load(['branch', 'patient', 'visit', 'examination', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function generateFromExamination(MedicalExamination $examination, array $data, User $actor): Prescription
    {
        $actor->authorizeBranch($examination->branch_id);

        if ($examination->status !== MedicalExaminationStatus::Completed) {
            throw ValidationException::withMessages([
                'medical_examination_id' => 'Resep hanya bisa dibuat dari pemeriksaan yang sudah selesai.',
            ]);
        }

        return $this->create(array_merge($data, [
            'branch_id' => $examination->branch_id,
            'patient_id' => $examination->patient_id,
            'patient_visit_id' => $examination->patient_visit_id,
            'medical_examination_id' => $examination->id,
            'doctor_id' => $examination->doctor_id,
            'notes' => $data['notes'] ?? $examination->plan_medication,
        ]), $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function verify(Prescription $prescription, array $data, User $actor): Prescription
    {
        $actor->authorizeBranch($prescription->branch_id);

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

        $this->auditService->record(
            (int) $prescription->patient_id,
            'prescription.verified',
            $actor,
            $prescription,
            null,
            $this->auditPayload($prescription->load('items')),
            'Resep diverifikasi apoteker.'
        );

        return $prescription->load(['branch', 'patient', 'visit', 'examination', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit']);
    }

    public function cancel(Prescription $prescription, User $actor): void
    {
        $actor->authorizeBranch($prescription->branch_id);

        if (! $prescription->canBeEdited()) {
            throw ValidationException::withMessages([
                'prescription_number' => 'Resep yang sudah diverifikasi tidak bisa dibatalkan.',
            ]);
        }

        $before = $this->auditPayload($prescription->load('items'));

        $prescription->fill([
            'status' => PrescriptionStatus::Cancelled,
        ])->save();

        $this->auditService->record(
            (int) $prescription->patient_id,
            'prescription.cancelled',
            $actor,
            $prescription,
            $before,
            $this->auditPayload($prescription->load('items')),
            'Resep dibatalkan.'
        );

        $prescription->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function saleDraft(Prescription $prescription): array
    {
        if (! $prescription->canBeSold()) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Hanya resep terverifikasi yang bisa ditarik ke penjualan.',
            ]);
        }

        $prescription->load(['patient:id,patient_number,name', 'branch:id,code,name', 'items.medicine.unit']);

        return [
            'branch_id' => $prescription->branch_id,
            'branch_name' => $prescription->branch?->name,
            'patient_id' => $prescription->patient_id,
            'patient_name' => $prescription->patient?->name,
            'prescription_id' => $prescription->id,
            'prescription_number' => $prescription->prescription_number,
            'items' => $prescription->items->map(fn (PrescriptionItem $item): array => [
                'prescription_item_id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'quantity' => $item->quantity,
                'unit_price' => $item->medicine?->selling_price ?? 0,
                'discount_percent' => 0,
                'tax_percent' => $item->medicine ? $this->taxEngine->salesTaxPercentFor($item->medicine) : 0,
                'notes' => trim(collect([$item->dose, $item->usage_rule, $item->duration, $item->notes])->filter()->implode(' | ')),
            ])->values(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Prescription $prescription, array $items): void
    {
        foreach ($items as $index => $item) {
            $this->validateQuantityPolicy($prescription, $item, $index);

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

    /**
     * @param  array<string, mixed>  $item
     */
    private function validateQuantityPolicy(Prescription $prescription, array $item, int $index): void
    {
        $medicine = Medicine::query()->findOrFail($item['medicine_id']);
        $quantity = round((float) $item['quantity'], 2);

        if (! $medicine->allow_fraction_sale && abs($quantity - round($quantity)) > 0.000001) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => "{$medicine->name} tidak mendukung qty pecahan. Gunakan bilangan bulat.",
            ]);
        }

        $shortage = $this->inventoryEngine->shortage((int) $prescription->branch_id, $medicine, $quantity);

        $policy = $this->policyEngine->stockMinusPolicy();

        if ($shortage['shortage'] <= 0 || $policy !== 'deny') {
            return;
        }

        throw ValidationException::withMessages([
            "items.{$index}.quantity" => "Qty {$medicine->name} melebihi stok. Tersedia ".number($shortage['available'], 2).', diminta '.number($shortage['requested'], 2).', selisih '.number($shortage['shortage'], 2).'. Stock Policy Deny menolak resep ini.',
        ]);
    }

    private function examination(mixed $examinationId): ?MedicalExamination
    {
        if ($examinationId === null || $examinationId === '') {
            return null;
        }

        return MedicalExamination::query()->findOrFail($examinationId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data, ?MedicalExamination $examination): array
    {
        return [
            'branch_id' => $examination?->branch_id ?? $data['branch_id'],
            'patient_id' => $examination?->patient_id ?? $data['patient_id'],
            'patient_visit_id' => $examination?->patient_visit_id ?? ($data['patient_visit_id'] ?? null),
            'medical_examination_id' => $examination?->id ?? ($data['medical_examination_id'] ?? null),
            'doctor_id' => $examination?->doctor_id ?? ($data['doctor_id'] ?? null),
            'pharmacist_id' => $data['pharmacist_id'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditPayload(Prescription $prescription): array
    {
        return [
            'prescription_number' => $prescription->prescription_number,
            'prescription_date' => $prescription->prescription_date?->toDateString(),
            'status' => $prescription->status?->value,
            'medical_examination_id' => $prescription->medical_examination_id,
            'items_count' => $prescription->items->count(),
            'notes' => $prescription->notes,
            'verified_at' => $prescription->verified_at?->toDateTimeString(),
        ];
    }
}
