<?php

namespace App\Services\DocumentPlatform\Ports;

use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;

interface DocumentTemplateResolverPort
{
    /**
     * @param  array<string, mixed>  $document
     */
    public function resolve(
        CanonicalRegulatorySnapshot $snapshot,
        array $document,
        string $format
    ): DocumentTemplateProfile;

    /**
     * Reuse the exact immutable template pinned by a generated document.
     *
     * @param  array<string, mixed>  $pin
     */
    public function resolvePinned(array $pin): DocumentTemplateProfile;
}
