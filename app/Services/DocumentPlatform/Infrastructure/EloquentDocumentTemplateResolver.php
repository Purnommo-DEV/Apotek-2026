<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\DocumentPlatformTemplateStatus;
use App\Models\DocumentPlatformTemplate;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentTemplateResolverPort;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentDocumentTemplateResolver implements DocumentTemplateResolverPort
{
    public function resolve(
        CanonicalRegulatorySnapshot $snapshot,
        array $document,
        string $format
    ): DocumentTemplateProfile {
        $effectiveDate = $snapshot->effectiveAt->toDateString();
        $documentTypeId = isset($document['document_type_id'])
            ? (int) $document['document_type_id']
            : null;

        $candidates = DocumentPlatformTemplate::query()
            ->where('status', DocumentPlatformTemplateStatus::Active->value)
            ->where('active', true)
            ->whereDate('effective_from', '<=', $effectiveDate)
            ->where(function (Builder $query) use ($effectiveDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $effectiveDate);
            })
            ->when(
                $documentTypeId !== null,
                fn (Builder $query): Builder => $query->where('document_type_id', $documentTypeId)
            )
            ->orderBy('template_code')
            ->orderBy('template_version')
            ->get();

        $branchId = $this->intValue($snapshot->facility['branch_id'] ?? null);
        $supplier = is_array($snapshot->parties['supplier'] ?? null)
            ? $snapshot->parties['supplier']
            : [];
        $supplierId = $this->intValue($supplier['id'] ?? null);
        $supplierCode = (string) ($supplier['code'] ?? '');
        $locale = $snapshot->locale;
        $templateScopeCodes = $this->templateScopeCodes($document);
        $scored = [];

        foreach ($candidates as $candidate) {
            $formats = is_array($candidate->supported_formats) ? $candidate->supported_formats : [];
            if (! in_array($format, $formats, true)) {
                continue;
            }

            $branchMatch = $this->scopeMatch($candidate->branch_scope, $branchId, 'branch_ids');
            $supplierMatch = $this->supplierScopeMatch(
                $candidate->distributor_scope,
                $supplierId,
                $supplierCode
            );
            $localeMatch = $this->localeScopeMatch($candidate->metadata, $locale);
            $regulatoryMatch = $this->regulatoryScopeMatch(
                $candidate->regulatory_scope,
                $templateScopeCodes
            );

            if (! $branchMatch['eligible']
                || ! $supplierMatch['eligible']
                || ! $localeMatch['eligible']
                || ! $regulatoryMatch['eligible']) {
                continue;
            }

            $score = 600;
            if ($supplierMatch['specific']) {
                $score = 900;
            }
            if ($branchMatch['specific'] && $supplierMatch['specific']) {
                $score = 1000;
            } elseif ($branchMatch['specific']) {
                $score = 800;
            } elseif ($localeMatch['specific']) {
                $score = max($score, 700);
            }
            if ($regulatoryMatch['specific']) {
                $score += 10;
            }
            $score += (int) (($candidate->metadata ?? [])['priority'] ?? 0);

            $scored[] = ['model' => $candidate, 'score' => $score];
        }

        if ($scored === []) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.NOT_FOUND',
                'Tidak ada template aktif dan efektif untuk dokumen serta format yang diminta.',
                [
                    'document_type_id' => $documentTypeId,
                    'document_type_code' => $document['document_type_code'] ?? null,
                    'format' => $format,
                    'effective_at' => $effectiveDate,
                ]
            );
        }

        $maxScore = max(array_column($scored, 'score'));
        $winners = array_values(array_filter(
            $scored,
            static fn (array $entry): bool => $entry['score'] === $maxScore
        ));
        if (count($winners) !== 1) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.RESOLUTION_CONFLICT',
                'Resolusi template menghasilkan lebih dari satu kandidat dengan prioritas yang sama.',
                [
                    'document_type_code' => $document['document_type_code'] ?? null,
                    'format' => $format,
                    'template_codes' => array_map(
                        static fn (array $entry): string => (string) $entry['model']->template_code,
                        $winners
                    ),
                ]
            );
        }

        return $this->profile($winners[0]['model']);
    }

    public function resolvePinned(array $pin): DocumentTemplateProfile
    {
        $code = trim((string) ($pin['template_code'] ?? ''));
        $version = trim((string) ($pin['template_version'] ?? ''));
        $hash = trim((string) ($pin['template_hash'] ?? ''));

        if ($code === '' || $version === '' || $hash === '') {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.PIN_INVALID',
                'Pinned template metadata tidak lengkap.'
            );
        }

        $template = DocumentPlatformTemplate::query()
            ->where('template_code', $code)
            ->where('template_version', $version)
            ->where('template_hash', $hash)
            ->first();
        if (! $template instanceof DocumentPlatformTemplate) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.PIN_NOT_FOUND',
                'Pinned template version tidak ditemukan dan tidak dapat dirender ulang.',
                ['template_code' => $code, 'template_version' => $version]
            );
        }

        return $this->profile($template);
    }

    private function profile(DocumentPlatformTemplate $template): DocumentTemplateProfile
    {
        return new DocumentTemplateProfile(
            id: (int) $template->id,
            documentTypeId: $template->document_type_id === null ? null : (int) $template->document_type_id,
            templateCode: (string) $template->template_code,
            templateName: (string) $template->template_name,
            templateVersion: (string) $template->template_version,
            templateType: (string) $template->template_type,
            active: (bool) $template->active,
            effectiveFrom: CarbonImmutable::instance($template->effective_from),
            effectiveUntil: $template->effective_until === null
                ? null
                : CarbonImmutable::instance($template->effective_until),
            branchScope: is_array($template->branch_scope) ? $template->branch_scope : null,
            distributorScope: is_array($template->distributor_scope) ? $template->distributor_scope : null,
            regulatoryScope: is_array($template->regulatory_scope) ? $template->regulatory_scope : null,
            layoutVersion: (string) $template->layout_version,
            supportedFormats: is_array($template->supported_formats)
                ? array_values(array_map('strval', $template->supported_formats))
                : [],
            paperSize: (string) ($template->paper_size ?: 'A4'),
            orientation: (string) ($template->orientation ?: 'portrait'),
            layoutProfile: is_array($template->layout_profile) ? $template->layout_profile : [],
            existingTemplateKey: filled($template->existing_template_key)
                ? (string) $template->existing_template_key
                : null,
            existingTemplateId: $template->existing_template_id === null
                ? null
                : (int) $template->existing_template_id,
            mapping: is_array($template->mapping) ? $template->mapping : [],
            templateHash: (string) $template->template_hash,
            metadata: is_array($template->metadata) ? $template->metadata : []
        );
    }

    /**
     * @param  array<string, mixed>|null  $scope
     * @return array{eligible: bool, specific: bool}
     */
    private function scopeMatch(?array $scope, ?int $value, string $key): array
    {
        if ($scope === null || $scope === []) {
            return ['eligible' => true, 'specific' => false];
        }

        $values = $scope[$key]
            ?? $scope[str_replace('_ids', '_id', $key)]
            ?? $scope;
        if (! is_array($values)) {
            $values = [$values];
        }
        $normalized = array_values(array_filter(
            array_map(
                static fn (mixed $candidate): ?int => is_numeric($candidate) ? (int) $candidate : null,
                $values
            ),
            static fn (?int $candidate): bool => $candidate !== null
        ));

        return [
            'eligible' => $value !== null && in_array($value, $normalized, true),
            'specific' => true,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $scope
     * @return array{eligible: bool, specific: bool}
     */
    private function supplierScopeMatch(?array $scope, ?int $id, string $code): array
    {
        if ($scope === null || $scope === []) {
            return ['eligible' => true, 'specific' => false];
        }

        $ids = $scope['supplier_ids'] ?? $scope['distributor_ids'] ?? null;
        $codes = $scope['supplier_codes'] ?? $scope['distributor_codes'] ?? null;
        if ($ids === null && $codes === null && array_is_list($scope)) {
            $ids = $scope;
        }
        $ids ??= [];
        $codes ??= [];
        if (! is_array($ids)) {
            $ids = [$ids];
        }
        if (! is_array($codes)) {
            $codes = [$codes];
        }

        $normalizedIds = array_values(array_filter(
            array_map(
                static fn (mixed $candidate): ?int => is_numeric($candidate) ? (int) $candidate : null,
                $ids
            ),
            static fn (?int $candidate): bool => $candidate !== null
        ));
        $normalizedCodes = array_map('strval', $codes);
        $eligible = ($id !== null && in_array($id, $normalizedIds, true))
            || ($code !== '' && in_array($code, $normalizedCodes, true));

        return ['eligible' => $eligible, 'specific' => true];
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     * @return array{eligible: bool, specific: bool}
     */
    private function localeScopeMatch(?array $metadata, string $locale): array
    {
        $locales = $metadata['locales'] ?? null;
        if ($locales === null || $locales === []) {
            return ['eligible' => true, 'specific' => false];
        }
        if (! is_array($locales)) {
            $locales = [$locales];
        }

        return [
            'eligible' => in_array(
                $this->normalizeLocale($locale),
                array_map(fn (mixed $candidate): string => $this->normalizeLocale((string) $candidate), $locales),
                true
            ),
            'specific' => true,
        ];
    }

    private function normalizeLocale(string $locale): string
    {
        return strtolower(str_replace('_', '-', trim($locale)));
    }

    /**
     * @param  array<string, mixed>|null  $scope
     * @param  list<string>  $codes
     * @return array{eligible: bool, specific: bool}
     */
    private function regulatoryScopeMatch(?array $scope, array $codes): array
    {
        if ($scope === null || $scope === []) {
            return ['eligible' => true, 'specific' => false];
        }
        $allowed = $scope['category_codes'] ?? $scope['regulatory_categories'] ?? $scope;
        if (! is_array($allowed)) {
            $allowed = [$allowed];
        }

        return [
            'eligible' => array_intersect($codes, array_map('strval', $allowed)) !== [],
            'specific' => true,
        ];
    }

    /** @return list<string> */
    private function templateScopeCodes(array $document): array
    {
        $codes = [];
        foreach (($document['items'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            foreach (['template_scope_code', 'regulatory_category_code', 'regulatory_identity'] as $key) {
                if (filled($item[$key] ?? null)) {
                    $codes[] = (string) $item[$key];
                }
            }
        }

        return array_values(array_unique($codes));
    }

    private function intValue(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
