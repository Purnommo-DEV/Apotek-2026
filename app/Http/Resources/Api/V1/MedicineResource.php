<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\Api\V1\Concerns\FormatsApiValues;
use App\Services\Foundation\CostReferenceEngine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicineResource extends JsonResource
{
    use FormatsApiValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $costReference = app(CostReferenceEngine::class)->forMedicine($this->resource);

        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'generic_name' => $this->generic_name,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'name' => $this->category?->name,
            ]),
            'group' => $this->whenLoaded('group', fn () => [
                'id' => $this->group?->id,
                'name' => $this->group?->name,
            ]),
            'dosage_form' => $this->whenLoaded('dosageForm', fn () => [
                'id' => $this->dosageForm?->id,
                'name' => $this->dosageForm?->name,
            ]),
            'unit' => $this->whenLoaded('unit', fn () => [
                'id' => $this->unit?->id,
                'name' => $this->unit?->name,
            ]),
            'manufacturer' => $this->whenLoaded('manufacturer', fn () => [
                'id' => $this->manufacturer?->id,
                'name' => $this->manufacturer?->name,
            ]),
            'prices' => [
                'cost_reference' => $this->decimal($costReference['value']),
                'cost_reference_source' => $costReference['source'],
                'manual_cost_reference' => $this->decimal($this->manual_cost_reference),
                'purchase_price' => $this->decimal($this->purchase_price),
                'selling_price' => $this->decimal($this->selling_price),
                'margin_percent' => $this->decimal($this->margin_percent),
            ],
            'tax' => [
                'class' => $this->tax_class?->value,
                'class_label' => $this->tax_class?->label(),
                'legacy_tax_percent' => $this->decimal($this->tax_percent),
            ],
            'rack' => $this->rack,
            'minimum_stock' => (int) $this->minimum_stock,
            'total_stock' => $this->decimal($this->total_stock ?? null),
            'status' => $this->enum($this->status),
            'notes' => $this->notes,
            'created_at' => $this->dateTimeString($this->created_at),
            'updated_at' => $this->dateTimeString($this->updated_at),
        ];
    }
}
