<?php

namespace App\Http\Resources\Api\V1;

use App\Http\Resources\Api\V1\Concerns\FormatsApiValues;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SaleResource extends JsonResource
{
    use FormatsApiValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sale_number' => $this->sale_number,
            'sale_date' => $this->dateTimeString($this->sale_date),
            'branch' => $this->whenLoaded('branch', fn () => [
                'id' => $this->branch?->id,
                'code' => $this->branch?->code,
                'name' => $this->branch?->name,
            ]),
            'patient' => $this->whenLoaded('patient', fn () => $this->patient ? [
                'id' => $this->patient->id,
                'patient_number' => $this->patient->patient_number,
                'name' => $this->patient->name,
            ] : null),
            'cashier' => $this->whenLoaded('cashier', fn () => $this->cashier ? [
                'id' => $this->cashier->id,
                'name' => $this->cashier->name,
                'email' => $this->cashier->email,
            ] : null),
            'payment_method' => $this->enum($this->payment_method),
            'totals' => [
                'subtotal' => $this->decimal($this->subtotal),
                'discount_total' => $this->decimal($this->discount_total),
                'promo_discount_amount' => $this->decimal($this->promo_discount_amount),
                'tax_total' => $this->decimal($this->tax_total),
                'grand_total' => $this->decimal($this->grand_total),
                'paid_amount' => $this->decimal($this->paid_amount),
                'change_amount' => $this->decimal($this->change_amount),
            ],
            'status' => $this->enum($this->status),
            'notes' => $this->notes,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'medicine' => $item->relationLoaded('medicine') && $item->medicine ? [
                    'id' => $item->medicine->id,
                    'name' => $item->medicine->name,
                    'barcode' => $item->medicine->barcode,
                ] : null,
                'batch_number' => $item->batch_number,
                'expired_at' => $this->dateString($item->expired_at),
                'quantity' => $this->decimal($item->quantity),
                'unit_price' => $this->decimal($item->unit_price),
                'discount_percent' => $this->decimal($item->discount_percent),
                'discount_amount' => $this->decimal($item->discount_amount),
                'tax_base' => $this->decimal($item->tax_base),
                'tax_percent' => $this->decimal($item->tax_percent),
                'tax_mode' => $item->tax_mode,
                'tax_amount' => $this->decimal($item->tax_amount),
                'line_total' => $this->decimal($item->line_total),
                'notes' => $item->notes,
            ])->values()),
            'created_at' => $this->dateTimeString($this->created_at),
            'updated_at' => $this->dateTimeString($this->updated_at),
        ];
    }
}
