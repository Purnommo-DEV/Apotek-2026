<?php

namespace App\Services\DocumentPlatform\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class DocumentPlatformException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(
        public readonly string $reasonCode,
        string $message,
        public readonly array $details = []
    ) {
        parent::__construct($message);
    }

    public function httpStatus(): int
    {
        if (str_starts_with($this->reasonCode, 'DOC.SECURITY.')) {
            return Response::HTTP_FORBIDDEN;
        }
        if (str_contains($this->reasonCode, 'NOT_FOUND')) {
            return Response::HTTP_NOT_FOUND;
        }
        if (str_starts_with($this->reasonCode, 'DOC.LIFECYCLE.')
            || str_contains($this->reasonCode, 'CONFLICT')
            || str_contains($this->reasonCode, 'REUSED_WITH_DIFFERENT_CONTENT')) {
            return Response::HTTP_CONFLICT;
        }
        if (str_starts_with($this->reasonCode, 'DOC.RENDER.')
            || str_starts_with($this->reasonCode, 'DOC.ARTIFACT.STORAGE_')
            || str_starts_with($this->reasonCode, 'DOC.BATCH.')) {
            return Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }
}
