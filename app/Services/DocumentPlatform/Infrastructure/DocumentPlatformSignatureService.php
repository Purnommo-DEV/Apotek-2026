<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Models\DocumentPlatformDocument;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

final class DocumentPlatformSignatureService
{
    /**
     * This is signature evidence metadata. It does not claim cryptographic
     * signing and never stores a private key.
     *
     * @return array<string, mixed>
     */
    public function evidence(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context
    ): array {
        $documentPayload = is_array($document->document_payload)
            ? $document->document_payload
            : [];
        $snapshotPayload = is_array($document->snapshot_payload)
            ? $document->snapshot_payload
            : [];
        $authority = is_array($documentPayload['authority'] ?? null)
            ? $documentPayload['authority']
            : ($snapshotPayload['authority'] ?? null);
        $authority = is_array($authority) ? $authority : [];
        $canonicalSnapshotHash = (string) (
            $document->snapshot_payload['snapshot_hash']
            ?? $document->source_snapshot_hash
        );
        $payload = [
            'document_id' => (int) $document->id,
            'document_uid' => $document->document_uid,
            'document_number' => $document->official_document_number,
            'snapshot_hash' => $canonicalSnapshotHash,
            'source_snapshot_hash' => $document->source_snapshot_hash,
            'content_hash' => $document->canonical_document_hash,
            'revision' => (int) $document->revision,
            'actor_identifier' => $context->actorIdentifier(),
            'authority' => [
                'assignment_id' => $authority['assignment_id'] ?? null,
                'assignment_version' => $authority['assignment_version'] ?? null,
                'authority_role' => $authority['authority_role'] ?? null,
                'pharmacist_id' => $authority['pharmacist_id'] ?? null,
                'user_id' => $authority['user_id'] ?? null,
                'name' => $authority['name'] ?? null,
                'license_number' => $authority['license_number'] ?? null,
                'effective_from' => $authority['effective_from'] ?? null,
                'effective_until' => $authority['effective_until'] ?? null,
                'evidence_reference' => $authority['evidence_reference'] ?? null,
                'authority_hash' => $authority['authority_hash'] ?? null,
            ],
            'signed_at' => $context->requestedAt->toIso8601String(),
        ];
        $qrPayload = 'ERP-DOC|'.$document->document_uid.'|'
            .(string) $document->official_document_number.'|'
            .$document->canonical_document_hash;
        $evidence = [
            ...$payload,
            'signature_method' => 'enterprise_actor_evidence',
            'signature_hash' => RegulatoryPayloadHasher::hash($payload),
            'qr_code_payload' => $qrPayload,
            'qr_code_hash' => hash('sha256', $qrPayload),
            'verification_status' => 'metadata_only',
            'generated_by' => $context->actorIdentifier(),
            'generated_at' => $context->requestedAt->toIso8601String(),
            'document_id_reference' => 'DPR-'.$document->document_uid,
        ];

        try {
            $result = (new Builder(
                writer: new PngWriter,
                validateResult: false,
                data: $qrPayload,
                encoding: new Encoding('UTF-8'),
                errorCorrectionLevel: ErrorCorrectionLevel::Medium,
                size: 180,
                margin: 8,
                roundBlockSizeMode: RoundBlockSizeMode::Margin
            ))->build();
            $evidence['qr_code_data_uri'] = $result->getDataUri();
        } catch (\Throwable) {
            $evidence['qr_code_data_uri'] = null;
            $evidence['qr_generation_warning'] = 'QR data URI tidak tersedia pada runtime ini.';
        }

        return $evidence;
    }
}
