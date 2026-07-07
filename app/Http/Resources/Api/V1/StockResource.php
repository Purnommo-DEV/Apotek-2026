<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\Api\V1\Concerns\FormatsApiValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockResource extends JsonResource
{
    use FormatsApiValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'code' => $this->warehouse->code,
                'name' => $this->warehouse->name,
                'type' => $this->enum($this->warehouse->type),
            ] : null),
            'medicine' => $this->whenLoaded('medicine', fn () => [
                'id' => $this->medicine?->id,
                'barcode' => $this->medicine?->barcode,
                'name' => $this->medicine?->name,
                'minimum_stock' => $this->medicine?->minimum_stock,
            ]),
            'batch_number' => $this->batch_number,
            'expired_at' => $this->dateString($this->expired_at),
            'received_at' => $this->dateString($this->received_at),
            'quantity' => $this->decimal($this->quantity),
            'flags' => [
                'is_expired' => $this->isExpired(),
                'is_low_stock' => $this->isLowStock(),
            ],
            'created_at' => $this->dateTimeString($this->created_at),
            'updated_at' => $this->dateTimeString($this->updated_at),
        ];
    }
}
