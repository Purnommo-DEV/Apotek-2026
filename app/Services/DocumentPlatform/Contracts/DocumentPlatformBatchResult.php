<?php

namespace App\Services\DocumentPlatform\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentPlatformBatchResult implements Arrayable, JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function __construct(
        public string $batchUid,
        public string $status,
        public int $total,
        public int $success,
        public int $failure,
        public ?string $zipPath,
        public ?string $zipChecksum,
        public array $items
    ) {}

    public function toArray(): array
    {
        return [
            'batch_uid' => $this->batchUid,
            'status' => $this->status,
            'total' => $this->total,
            'success' => $this->success,
            'failure' => $this->failure,
            'zip_path' => $this->zipPath,
            'zip_checksum' => $this->zipChecksum,
            'items' => $this->items,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
