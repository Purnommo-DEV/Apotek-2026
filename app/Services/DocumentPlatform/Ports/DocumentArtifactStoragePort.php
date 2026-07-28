<?php

namespace App\Services\DocumentPlatform\Ports;

use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;

interface DocumentArtifactStoragePort
{
    public function store(
        DocumentPlatformDocument $document,
        DocumentArtifactResult $artifact,
        bool $preview
    ): DocumentPlatformArtifact;

    public function read(DocumentPlatformArtifact $artifact): string;

    public function copyToLocalPath(
        DocumentPlatformArtifact $artifact,
        string $targetPath
    ): void;
}
