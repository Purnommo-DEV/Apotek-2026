<?php

namespace App\Services\Policy\Batch\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class BatchTraceability implements Arrayable, JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  list<array<string, mixed>>  $links
     * @param  list<array<string, mixed>>  $orphanEvents
     */
    public function __construct(
        public string $stockIdentity,
        public array $nodes,
        public array $links,
        public array $orphanEvents
    ) {}

    public function complete(): bool
    {
        return $this->stockIdentity !== '' && $this->orphanEvents === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'stock_identity' => $this->stockIdentity,
            'complete' => $this->complete(),
            'node_count' => count($this->nodes),
            'link_count' => count($this->links),
            'orphan_event_count' => count($this->orphanEvents),
            'nodes' => $this->nodes,
            'links' => $this->links,
            'orphan_events' => $this->orphanEvents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
