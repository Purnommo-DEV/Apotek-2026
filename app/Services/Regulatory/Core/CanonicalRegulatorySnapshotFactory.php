<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPackage;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPlan;
use App\Services\Regulatory\Contracts\RegulatoryResolutionPlan;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final class CanonicalRegulatorySnapshotFactory
{
    public function make(
        CanonicalSourceSnapshot $source,
        RegulatoryResolutionPlan $resolution,
        RegulatoryDocumentPackage $package
    ): CanonicalRegulatorySnapshot {
        $sourceLines = collect($source->lines)->keyBy(fn (array $line): string => (string) $line['line_id']);
        $decisions = collect($resolution->lineDecisions)
            ->keyBy(fn ($decision): string => $decision->lineId);
        $documents = array_map(
            function (RegulatoryDocumentPlan $plan) use ($sourceLines, $decisions, $package): array {
                $items = collect($plan->sourceLineIds)
                    ->map(function (string $lineId) use ($sourceLines, $decisions): array {
                        $line = $sourceLines->get($lineId, []);
                        $decision = $decisions->get($lineId);

                        return [
                            'line_id' => $lineId,
                            'product' => [
                                'medicine_id' => $line['medicine_id'] ?? null,
                                'code' => $line['product_code'] ?? null,
                                'name' => $line['product_name'] ?? null,
                                'generic_name' => $line['generic_name'] ?? null,
                                'legal_product_family' => $line['legal_product_family'] ?? null,
                                'registration_number' => $line['registration_number'] ?? null,
                            ],
                            'dosage_form' => $line['dosage_form'] ?? null,
                            'strength' => $line['strength'] ?? null,
                            'quantity' => (string) ($line['quantity'] ?? '0'),
                            'unit' => $line['unit'] ?? null,
                            'conversion_factor' => (string) ($line['conversion_factor'] ?? '1'),
                            'package_content' => $line['package_content'] ?? null,
                            'regulatory_identity' => $decision?->regulatoryIdentity,
                            'regulatory_category_code' => $decision?->regulatoryCategoryCode,
                            'decision_id' => $decision?->decisionId,
                            'rule_code' => $decision?->ruleCode,
                            'rule_version' => $decision?->ruleVersion,
                            'reason_code' => $decision?->reasonCode,
                        ];
                    })
                    ->values()
                    ->all();
                $payload = [
                    'document_uid' => $plan->documentUid,
                    'state' => 'planned',
                    'document_type_id' => $plan->documentTypeId,
                    'document_type_code' => $plan->documentTypeCode,
                    'document_number' => null,
                    'grouping_key' => $plan->groupingKey,
                    'source_reference' => [
                        'source_type' => $package->sourceType,
                        'source_id' => $package->sourceId,
                        'source_number' => $package->sourceNumber,
                    ],
                    'facility' => [],
                    'supplier' => [],
                    'authority' => null,
                    'items' => $items,
                    'regulatory_routes' => $plan->regulatoryRoutes,
                    'rule_references' => $plan->ruleReferences,
                    'retention_days' => $plan->retentionDays,
                    'template_pins' => [],
                    'artifacts' => [],
                ];
                $payload['content_hash'] = RegulatoryPayloadHasher::hash($payload);

                return $payload;
            },
            $package->documents
        );
        $facility = is_array($source->parties['facility'] ?? null)
            ? $source->parties['facility']
            : [];
        $parties = [
            'supplier' => is_array($source->parties['supplier'] ?? null)
                ? $source->parties['supplier']
                : [],
        ];
        $authority = is_array($source->parties['responsible_professional'] ?? null)
            ? $source->parties['responsible_professional']
            : null;

        foreach ($documents as &$document) {
            $document['facility'] = $facility;
            $document['supplier'] = $parties['supplier'];
            $document['authority'] = $authority;
            $document['content_hash'] = RegulatoryPayloadHasher::hash(
                collect($document)->except('content_hash')->all()
            );
        }
        unset($document);

        $snapshotUid = 'RGS-'.strtoupper(substr(RegulatoryPayloadHasher::hash([
            'source_snapshot_hash' => $source->sourceHash,
            'resolution_hash' => $resolution->resolutionHash,
            'package_hash' => $package->packageHash,
        ]), 0, 24));
        $integrity = [
            'source_snapshot_hash' => $source->sourceHash,
            'rule_set_hash' => $resolution->ruleSetHash,
            'resolution_hash' => $resolution->resolutionHash,
            'package_hash' => $package->packageHash,
            'document_content_hashes' => collect($documents)
                ->mapWithKeys(fn (array $document): array => [
                    $document['document_uid'] => $document['content_hash'],
                ])
                ->all(),
        ];
        $payload = [
            'schema_version' => $source->schemaVersion,
            'canonicalization_version' => $source->canonicalizationVersion,
            'snapshot_uid' => $snapshotUid,
            'state' => 'planned',
            'captured_at' => $source->capturedAt->toIso8601String(),
            'effective_at' => $source->effectiveAt->toIso8601String(),
            'locale' => (string) ($source->scope['locale'] ?? 'id_ID'),
            'source_lineage' => [
                'snapshot_id' => $source->snapshotId,
                'source_type' => $source->sourceType,
                'source_id' => $source->sourceId,
                'source_number' => $source->sourceNumber,
                'source_version' => $source->sourceVersion,
                'source_hash' => $source->sourceHash,
            ],
            'resolution_lineage' => [
                'resolution_id' => $resolution->resolutionId,
                'resolution_hash' => $resolution->resolutionHash,
                'rule_set_hash' => $resolution->ruleSetHash,
                'rule_versions' => $resolution->ruleVersions,
            ],
            'package' => [
                'package_uid' => $package->packageUid,
                'version' => $package->version,
                'revision' => $package->revision,
                'status' => $package->status,
                'package_hash' => $package->packageHash,
            ],
            'facility' => $facility,
            'parties' => $parties,
            'authority' => $authority,
            'documents' => $documents,
            'evidence' => $source->evidence,
            'integrity' => $integrity,
        ];

        return new CanonicalRegulatorySnapshot(
            schemaVersion: $source->schemaVersion,
            canonicalizationVersion: $source->canonicalizationVersion,
            snapshotUid: $snapshotUid,
            state: 'planned',
            capturedAt: $source->capturedAt,
            effectiveAt: $source->effectiveAt,
            locale: (string) ($source->scope['locale'] ?? 'id_ID'),
            sourceLineage: $payload['source_lineage'],
            resolutionLineage: $payload['resolution_lineage'],
            package: $payload['package'],
            facility: $facility,
            parties: $parties,
            authority: $authority,
            documents: $documents,
            evidence: $source->evidence,
            integrity: $integrity,
            snapshotHash: RegulatoryPayloadHasher::hash($payload)
        );
    }
}
