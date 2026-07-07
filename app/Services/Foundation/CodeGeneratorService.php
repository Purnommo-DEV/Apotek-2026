<?php

namespace App\Services\Foundation;

use Carbon\CarbonInterface;

class CodeGeneratorService
{
    public function __construct(private readonly DocumentNumberService $documentNumberService)
    {
    }

    public function resolve(
        string $entity,
        mixed $manualValue,
        string $table,
        string $column = 'code',
        ?int $ignoreId = null,
        ?CarbonInterface $date = null,
        ?string $field = null
    ): string {
        return $this->documentNumberService->resolve(
            "code.{$entity}",
            $manualValue,
            $table,
            $column,
            $ignoreId,
            $date,
            $field ?? $column
        );
    }

    public function barcode(
        string $entity,
        mixed $manualValue,
        string $table,
        string $column,
        ?int $ignoreId = null,
        ?CarbonInterface $date = null,
        ?string $field = null
    ): string {
        return $this->documentNumberService->resolve(
            "barcode.{$entity}",
            $manualValue,
            $table,
            $column,
            $ignoreId,
            $date,
            $field ?? $column
        );
    }
}
