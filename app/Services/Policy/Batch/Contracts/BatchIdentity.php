<?php

namespace App\Services\Policy\Batch\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use RuntimeException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class BatchIdentity implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $supplierPaymentReferences
     */
    public function __construct(
        public int $medicineStockId,
        public string $batchIdentity,
        public string $stockIdentity,
        public string $batchNumber,
        public string $lotNumber,
        public int $medicineId,
        public ?int $supplierId,
        public ?string $purchaseReference,
        public ?string $receivingReference,
        public ?string $supplierInvoiceReference,
        public array $supplierPaymentReferences,
        public ?int $warehouseId,
        public ?string $rackReference,
        public ?string $manufacturedAt,
        public ?string $expiredAt,
        public float $initialQuantity,
        public float $currentQuantity,
        public float $reservedQuantity,
        public float $soldQuantity,
        public float $returnedQuantity,
        public float $destroyedQuantity,
        public string $policyVersion,
        public string $pricingVersion,
        public string $lifecycleVersion
    ) {
        if ($this->batchIdentity === '' || ! hash_equals($this->stockIdentity, $this->batchIdentity)) {
            throw new RuntimeException('Batch identity must reuse the canonical stock identity.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            medicineStockId: (int) ($payload['medicine_stock_id'] ?? 0),
            batchIdentity: (string) ($payload['batch_identity'] ?? ''),
            stockIdentity: (string) ($payload['stock_identity'] ?? ''),
            batchNumber: (string) ($payload['batch_number'] ?? ''),
            lotNumber: (string) ($payload['lot_number'] ?? ''),
            medicineId: (int) ($payload['medicine_id'] ?? 0),
            supplierId: isset($payload['supplier_id']) ? (int) $payload['supplier_id'] : null,
            purchaseReference: isset($payload['purchase_reference']) ? (string) $payload['purchase_reference'] : null,
            receivingReference: isset($payload['receiving_reference']) ? (string) $payload['receiving_reference'] : null,
            supplierInvoiceReference: isset($payload['supplier_invoice_reference']) ? (string) $payload['supplier_invoice_reference'] : null,
            supplierPaymentReferences: array_values(array_map(
                static fn (mixed $reference): string => (string) $reference,
                (array) ($payload['supplier_payment_references'] ?? [])
            )),
            warehouseId: isset($payload['warehouse_id']) ? (int) $payload['warehouse_id'] : null,
            rackReference: isset($payload['rack_reference']) ? (string) $payload['rack_reference'] : null,
            manufacturedAt: isset($payload['manufactured_at']) ? (string) $payload['manufactured_at'] : null,
            expiredAt: isset($payload['expired_at']) ? (string) $payload['expired_at'] : null,
            initialQuantity: round((float) ($payload['initial_quantity'] ?? 0), 2),
            currentQuantity: round((float) ($payload['current_quantity'] ?? 0), 2),
            reservedQuantity: round((float) ($payload['reserved_quantity'] ?? 0), 2),
            soldQuantity: round((float) ($payload['sold_quantity'] ?? 0), 2),
            returnedQuantity: round((float) ($payload['returned_quantity'] ?? 0), 2),
            destroyedQuantity: round((float) ($payload['destroyed_quantity'] ?? 0), 2),
            policyVersion: (string) ($payload['policy_version'] ?? 'unknown'),
            pricingVersion: (string) ($payload['pricing_version'] ?? 'unknown'),
            lifecycleVersion: (string) ($payload['lifecycle_version'] ?? 'unknown')
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'medicine_stock_id' => $this->medicineStockId,
            'batch_identity' => $this->batchIdentity,
            'stock_identity' => $this->stockIdentity,
            'batch_number' => $this->batchNumber,
            'lot_number' => $this->lotNumber,
            'lot_number_source' => 'medicine_stocks.batch_number',
            'medicine_id' => $this->medicineId,
            'supplier_id' => $this->supplierId,
            'purchase_reference' => $this->purchaseReference,
            'receiving_reference' => $this->receivingReference,
            'supplier_invoice_reference' => $this->supplierInvoiceReference,
            'supplier_payment_references' => $this->supplierPaymentReferences,
            'warehouse_id' => $this->warehouseId,
            'rack_reference' => $this->rackReference,
            'manufactured_at' => $this->manufacturedAt,
            'expired_at' => $this->expiredAt,
            'initial_quantity' => $this->initialQuantity,
            'current_quantity' => $this->currentQuantity,
            'reserved_quantity' => $this->reservedQuantity,
            'sold_quantity' => $this->soldQuantity,
            'returned_quantity' => $this->returnedQuantity,
            'destroyed_quantity' => $this->destroyedQuantity,
            'policy_version' => $this->policyVersion,
            'pricing_version' => $this->pricingVersion,
            'lifecycle_version' => $this->lifecycleVersion,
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
