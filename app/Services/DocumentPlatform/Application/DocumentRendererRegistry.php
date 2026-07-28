<?php

namespace App\Services\DocumentPlatform\Application;

use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentRendererPort;

final readonly class DocumentRendererRegistry
{
    /** @param iterable<DocumentRendererPort> $renderers */
    public function __construct(private iterable $renderers) {}

    public function rendererFor(string $format): DocumentRendererPort
    {
        foreach ($this->renderers as $renderer) {
            if ($renderer->supports($format)) {
                return $renderer;
            }
        }

        throw new DocumentPlatformException(
            'DOC.RENDERER.UNSUPPORTED_FORMAT',
            'Format dokumen tidak didukung oleh renderer platform.',
            ['format' => $format]
        );
    }
}
