<?php

namespace App\Services\DocumentPlatform\Ports;

use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;
use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;

interface DocumentRendererPort
{
    public function supports(string $format): bool;

    public function render(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): DocumentArtifactResult;
}
