<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final class DocumentArtifactIdentity
{
    public static function contentHash(
        DocumentProjection $projection,
        DocumentRenderContext $context
    ): string {
        return RegulatoryPayloadHasher::hash([
            'projection' => $projection->parityPayload(),
            'state' => $context->state,
            'metadata' => $context->metadata,
        ]);
    }

    public static function artifactUid(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): string {
        return 'DPA-'.strtoupper(substr(
            RegulatoryPayloadHasher::hash([
                'document_uid' => $projection->documentUid,
                'format' => $context->format,
                'content_hash' => self::contentHash($projection, $context),
                'template_hash' => $template->templateHash,
            ]),
            0,
            28
        ));
    }
}
