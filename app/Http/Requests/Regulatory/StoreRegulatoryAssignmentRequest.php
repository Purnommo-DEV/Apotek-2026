<?php

namespace App\Http\Requests\Regulatory;

use App\Enums\RegulatoryMasterStatus;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryRule;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreRegulatoryAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('regulatory.rules.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $effectiveDate = $this->normalizedEffectiveDate();

        return [
            'medicine_id' => [
                'required',
                'integer',
                Rule::exists('medicines', 'id')->where(
                    fn (Builder $query): Builder => $query->whereNull('deleted_at')
                ),
            ],
            'regulatory_rule_id' => [
                'required',
                'integer',
                Rule::exists('regulatory_rules', 'id')->where(
                    fn (Builder $query): Builder => $query
                        ->where('status', RegulatoryMasterStatus::Active->value)
                        ->where('source_intent', PurchaseOrderSnapshotProvider::INTENT)
                        ->whereDate('effective_from', '<=', $effectiveDate)
                        ->where(function (Builder $period) use ($effectiveDate): void {
                            $period->whereNull('effective_until')
                                ->orWhereDate('effective_until', '>=', $effectiveDate);
                        })
                ),
            ],
            'legal_source_id' => [
                'required',
                'integer',
                Rule::exists('regulatory_legal_sources', 'id')->where(
                    fn (Builder $query): Builder => $query
                        ->where('status', RegulatoryMasterStatus::Active->value)
                        ->whereDate('effective_from', '<=', $effectiveDate)
                        ->where(function (Builder $period) use ($effectiveDate): void {
                            $period->whereNull('effective_until')
                                ->orWhereDate('effective_until', '>=', $effectiveDate);
                        })
                ),
            ],
            'version' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'evidence_reference' => ['required', 'string', 'max:255'],
            'regulatory_identity' => ['nullable', 'string', 'max:180'],
            'priority' => ['required', 'integer', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny([
                'medicine_id',
                'regulatory_rule_id',
                'version',
                'effective_from',
            ])) {
                return;
            }

            $effectiveDate = $this->normalizedEffectiveDate();
            $rule = RegulatoryRule::query()
                ->with(['category', 'documentType', 'legalSource'])
                ->find($this->integer('regulatory_rule_id'));

            if (! $rule instanceof RegulatoryRule
                || $rule->status !== RegulatoryMasterStatus::Active
                || $rule->source_intent !== PurchaseOrderSnapshotProvider::INTENT
                || ! $this->isEffective($rule->effective_from, $rule->effective_until, $effectiveDate)
                || $rule->category?->status !== RegulatoryMasterStatus::Active
                || ! $this->isEffective(
                    $rule->category?->effective_from,
                    $rule->category?->effective_until,
                    $effectiveDate
                )
                || $rule->legalSource?->status !== RegulatoryMasterStatus::Active
                || ! $this->isEffective(
                    $rule->legalSource?->effective_from,
                    $rule->legalSource?->effective_until,
                    $effectiveDate
                )
                || ! (bool) $rule->documentType?->is_active) {
                $validator->errors()->add(
                    'regulatory_rule_id',
                    'Regulatory Rule tidak aktif atau tidak berlaku pada tanggal efektif yang dipilih.'
                );

                return;
            }

            $duplicate = RegulatoryAssignment::query()
                ->where('medicine_id', $this->integer('medicine_id'))
                ->where('regulatory_category_id', $rule->regulatory_category_id)
                ->where('version', trim((string) $this->input('version')))
                ->exists();

            if ($duplicate) {
                $validator->errors()->add(
                    'version',
                    'Versi assignment untuk produk dan kategori regulasi tersebut sudah tersedia.'
                );
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'regulatory_rule_id.required' => 'Regulatory Rule wajib dipilih.',
            'regulatory_rule_id.exists' => 'Regulatory Rule tidak aktif atau tidak berlaku pada tanggal efektif yang dipilih.',
            'legal_source_id.required' => 'Legal Source wajib dipilih.',
            'legal_source_id.exists' => 'Legal Source tidak aktif atau tidak berlaku pada tanggal efektif yang dipilih.',
            'evidence_reference.required' => 'Referensi evidence wajib diisi sebelum assignment dibuat.',
            'version.regex' => 'Versi hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'medicine_id' => 'produk',
            'regulatory_rule_id' => 'Regulatory Rule',
            'legal_source_id' => 'Legal Source',
            'version' => 'versi',
            'effective_from' => 'tanggal mulai berlaku',
            'effective_until' => 'tanggal akhir berlaku',
            'evidence_reference' => 'referensi evidence',
            'regulatory_identity' => 'identitas regulasi',
            'priority' => 'prioritas',
            'notes' => 'catatan',
        ];
    }

    private function normalizedEffectiveDate(): string
    {
        $value = (string) $this->input('effective_from', '');

        try {
            return CarbonImmutable::parse($value)->toDateString();
        } catch (\Throwable) {
            return now()->toDateString();
        }
    }

    private function isEffective(mixed $from, mixed $until, string $effectiveDate): bool
    {
        if ($from === null || CarbonImmutable::parse($from)->toDateString() > $effectiveDate) {
            return false;
        }

        return $until === null || CarbonImmutable::parse($until)->toDateString() >= $effectiveDate;
    }
}
