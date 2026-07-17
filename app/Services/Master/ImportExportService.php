<?php

namespace App\Services\Master;

use App\Enums\MedicineStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\SupplierStatus;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\DocumentRegistry;
use App\Models\DosageForm;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\DocumentNumberService;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as SpreadsheetDate;
use PhpOffice\PhpSpreadsheet\Shared\StringHelper;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Pdf\Tcpdf as PdfWriter;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ImportExportService
{
    public const EXCEL_EXTENSION = 'xlsx';

    public const EXCEL_MIME_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const LARGE_PDF_ROW_THRESHOLD = 500;

    private const SYNCHRONOUS_PDF_ROW_LIMIT = 2000;

    private const LARGE_PDF_MEMORY_LIMIT = '384M';

    private const LARGE_PDF_MAX_EXECUTION_TIME = 120;

    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly DocumentNumberService $documentNumberService,
        private readonly CostReferenceEngine $costReferenceEngine,
        private readonly AnalyticsService $analyticsService,
        private readonly ReportService $reportService
    ) {}

    /**
     * @return array<string, string>
     */
    public function exportTargets(): array
    {
        return [
            'patients' => 'Pasien',
            'medicines' => 'Produk',
            'suppliers' => 'Supplier',
            'purchases' => 'Purchase',
            'purchase-requests' => 'Permintaan Pembelian',
            'receives' => 'Goods Receiving',
            'supplier-returns' => 'Supplier Return',
            'credit-notes' => 'Credit Note',
            'supplier-debts' => 'Supplier Debt',
            'supplier-account-statements' => 'Supplier Account Statement',
            'customer-return-reports' => 'Laporan Retur Pelanggan',
            'reports' => 'Report Registry',
            'document-registry' => 'Document Registry',
            'business-intelligence' => 'Business Intelligence',
            'dashboard' => 'Dashboard',
        ];
    }

    public function reportKeyForTarget(string $target): string
    {
        return match ($target) {
            'patients', 'medicines', 'suppliers' => 'master-data.'.$target,
            'purchases' => 'procurement.operational',
            'purchase-requests' => 'procurement.purchase-requests',
            'receives' => 'goods-receiving.report',
            'supplier-returns' => 'supplier-returns.report',
            'credit-notes' => 'credit-notes.report',
            'supplier-debts' => 'supplier-debts.report',
            'supplier-account-statements' => 'supplier-account-statements.report',
            'customer-return-reports' => 'reports.customer-returns',
            'reports' => 'reports.registry',
            'document-registry' => 'documents.registry',
            'business-intelligence' => 'analytics.customer-returns.insights',
            'dashboard' => 'analytics.customer-returns.dashboard',
            default => 'master-data.'.$target,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{title: string, filters: array<string, mixed>}
     */
    public function exportOptions(string $target, array $filters = []): array
    {
        return [
            'title' => ($this->exportTargets()[$target] ?? Str::headline($target)),
            'filters' => $filters,
        ];
    }

    /**
     * @return array{success: int, failed: int, errors: array<int, string>}
     */
    public function import(string $target, UploadedFile $file): array
    {
        $rows = $this->csvRows($file->getRealPath());
        $success = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            try {
                match ($target) {
                    'patients' => $this->importPatient($row, $index),
                    'medicines' => $this->importMedicine($row, $index),
                    'suppliers' => $this->importSupplier($row, $index),
                };
                $success++;
            } catch (\Throwable $exception) {
                $errors[] = 'Baris '.($index + 2).': '.$exception->getMessage();
            }
        }

        return [
            'success' => $success,
            'failed' => count($errors),
            'errors' => $errors,
        ];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function exportRows(string $target, array $filters = []): array
    {
        return match ($target) {
            'patients' => [
                'headers' => ['patient_number', 'name', 'gender', 'birth_date', 'phone', 'email', 'city', 'status'],
                'rows' => Patient::query()->orderBy('id')->get()->map(fn (Patient $patient): array => [
                    $patient->patient_number,
                    $patient->name,
                    $patient->gender->value,
                    $patient->birth_date?->toDateString(),
                    $patient->phone,
                    $patient->email,
                    $patient->city,
                    $patient->status->value,
                ])->all(),
                'filename' => 'patients',
            ],
            'medicines' => [
                'headers' => ['barcode', 'name', 'generic_name', 'cost_reference', 'cost_reference_source', 'last_purchase_price', 'manual_cost_reference', 'selling_price', 'minimum_stock', 'status'],
                'rows' => Medicine::query()->orderBy('id')->get()->map(function (Medicine $medicine): array {
                    $reference = $this->costReferenceEngine->forMedicine($medicine);

                    return [
                        $medicine->barcode,
                        $medicine->name,
                        $medicine->generic_name,
                        $reference['value'] ?? 0,
                        $reference['source'],
                        $this->latestPurchasePrice($medicine),
                        $medicine->manual_cost_reference,
                        $medicine->selling_price,
                        $medicine->minimum_stock,
                        $medicine->status->value,
                    ];
                })->all(),
                'filename' => 'medicines',
            ],
            'suppliers' => [
                'headers' => ['code', 'name', 'pic_name', 'phone', 'email', 'city', 'payment_term_days', 'status'],
                'rows' => Supplier::query()->orderBy('id')->get()->map(fn (Supplier $supplier): array => [
                    $supplier->code,
                    $supplier->name,
                    $supplier->pic_name,
                    $supplier->phone,
                    $supplier->email,
                    $supplier->city,
                    $supplier->payment_term_days,
                    $supplier->status->value,
                ])->all(),
                'filename' => 'suppliers',
            ],
            'purchases' => [
                'headers' => ['purchase_number', 'purchase_date', 'supplier', 'branch', 'invoice', 'status', 'qty_ordered', 'qty_received', 'qty_returned', 'qty_net_receive', 'outstanding_receive', 'over_delivery', 'partial_receive', 'subtotal', 'tax_total', 'grand_total', 'payment_status'],
                'rows' => PurchaseOrder::query()
                    ->with(['supplier:id,name', 'branch:id,name', 'items.goodsReceiptItems.returnItems.returnOrder'])
                    ->latest('purchase_date')
                    ->get()
                    ->map(function (PurchaseOrder $purchase): array {
                        $summary = $this->purchaseDeliverySummary($purchase);

                        return [
                            $purchase->purchase_number,
                            $purchase->purchase_date?->toDateString(),
                            $purchase->supplier?->name,
                            $purchase->branch?->name,
                            $purchase->supplier_invoice_number,
                            $this->enumLabel($purchase->status),
                            $summary['ordered'],
                            $summary['received'],
                            $summary['returned'],
                            $summary['net_receive'],
                            $summary['outstanding'],
                            $summary['over_delivery'] ? 'YES' : 'NO',
                            $summary['partial_receive'] ? 'YES' : 'NO',
                            $purchase->subtotal,
                            $purchase->tax_total,
                            $purchase->grand_total,
                            $purchase->payment_status,
                        ];
                    })->all(),
                'filename' => 'purchases',
            ],
            'purchase-requests' => [
                'headers' => ['request_number', 'request_date', 'requester', 'branch', 'warehouse', 'product_count', 'total_quantity', 'priority', 'status', 'estimated_value'],
                'rows' => PurchaseRequest::query()
                    ->with(['requester:id,name', 'branch:id,name', 'warehouse:id,name'])
                    ->latest('request_date')
                    ->get()
                    ->map(fn (PurchaseRequest $request): array => [
                        $request->request_number,
                        $request->request_date?->toDateString(),
                        $request->requester?->name,
                        $request->branch?->name,
                        $request->warehouse?->name,
                        $request->product_count,
                        $request->total_quantity,
                        $request->priority->label(),
                        $request->status->label(),
                        $request->estimated_value,
                    ])->all(),
                'filename' => 'purchase-requests',
            ],
            'receives' => [
                'headers' => ['receipt_number', 'receipt_date', 'purchase_number', 'supplier', 'branch', 'supplier_invoice_number', 'ordered_qty', 'received_qty', 'returned_qty', 'net_receive_qty', 'outstanding_qty', 'over_delivery', 'partial_receive'],
                'rows' => GoodsReceipt::query()
                    ->with(['purchaseOrder:id,purchase_number', 'supplier:id,name', 'branch:id,name', 'items.returnItems.returnOrder'])
                    ->latest('receipt_date')
                    ->get()
                    ->map(function (GoodsReceipt $receipt): array {
                        $summary = $this->receiptDeliverySummary($receipt);

                        return [
                            $receipt->receipt_number,
                            $receipt->receipt_date?->toDateString(),
                            $receipt->purchaseOrder?->purchase_number,
                            $receipt->supplier?->name,
                            $receipt->branch?->name,
                            $receipt->supplier_invoice_number,
                            $summary['ordered'],
                            $summary['received'],
                            $summary['returned'],
                            $summary['net_receive'],
                            $summary['outstanding'],
                            $summary['over_delivery'] ? 'YES' : 'NO',
                            $summary['partial_receive'] ? 'YES' : 'NO',
                        ];
                    })->all(),
                'filename' => 'goods-receipts',
            ],
            'supplier-returns' => [
                'headers' => ['return_number', 'return_date', 'supplier', 'purchase_number', 'receipt_number', 'invoice', 'status', 'subtotal', 'credit_note_number', 'outstanding_credit_amount'],
                'rows' => ReturnOrder::query()->with(['supplier:id,name', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number'])->latest('return_date')->get()->map(fn (ReturnOrder $returnOrder): array => [
                    $returnOrder->return_number,
                    $returnOrder->return_date?->toDateString(),
                    $returnOrder->supplier?->name,
                    $returnOrder->purchaseOrder?->purchase_number,
                    $returnOrder->goodsReceipt?->receipt_number,
                    $returnOrder->supplier_invoice_number,
                    $this->enumLabel($returnOrder->status),
                    $returnOrder->subtotal,
                    $returnOrder->credit_note_number,
                    $returnOrder->outstanding_credit_amount,
                ])->all(),
                'filename' => 'supplier-returns',
            ],
            'credit-notes' => [
                'headers' => ['credit_note_number', 'supplier', 'return_number', 'purchase_number', 'issued_date', 'expired_at', 'initial_amount', 'balance', 'status'],
                'rows' => CreditNote::query()
                    ->with(['supplier:id,name', 'returnOrder:id,return_number', 'purchaseOrder:id,purchase_number'])
                    ->withSum('ledgers as ledger_credit_total', 'credit_amount')
                    ->withSum('ledgers as ledger_debit_total', 'debit_amount')
                    ->latest('issued_date')
                    ->get()
                    ->map(fn (CreditNote $creditNote): array => [
                        $creditNote->credit_note_number,
                        $creditNote->supplier?->name,
                        $creditNote->returnOrder?->return_number,
                        $creditNote->purchaseOrder?->purchase_number,
                        $creditNote->issued_date?->toDateString(),
                        $creditNote->expired_at?->toDateString(),
                        $creditNote->initial_amount,
                        $this->creditNoteBalance($creditNote),
                        $this->enumLabel($creditNote->status),
                    ])->all(),
                'filename' => 'credit-notes',
            ],
            'supplier-debts' => [
                'headers' => ['invoice_number', 'invoice_date', 'supplier', 'purchase_number', 'amount', 'paid_amount', 'remaining_amount', 'due_date', 'status'],
                'rows' => SupplierDebt::query()->with(['supplier:id,name', 'purchaseOrder:id,purchase_number'])->latest('invoice_date')->get()->map(fn (SupplierDebt $debt): array => [
                    $debt->invoice_number,
                    $debt->invoice_date?->toDateString(),
                    $debt->supplier?->name,
                    $debt->purchaseOrder?->purchase_number,
                    $debt->amount,
                    $debt->paid_amount,
                    $debt->remaining_amount,
                    $debt->due_date?->toDateString(),
                    $this->enumLabel($debt->status),
                ])->all(),
                'filename' => 'supplier-debts',
            ],
            'supplier-account-statements' => $this->supplierStatementRows(),
            'customer-return-reports' => $this->reportService->customerReturnExportRows($filters),
            'reports' => [
                'headers' => ['report_key', 'report_name', 'category', 'source_module', 'formats', 'permission', 'last_generated_at', 'last_exported_at'],
                'rows' => ReportRegistry::query()->orderBy('report_key')->get()->map(fn (ReportRegistry $registry): array => [
                    $registry->report_key,
                    $registry->report_name,
                    $registry->report_category,
                    $registry->source_module,
                    implode(',', $registry->export_formats ?? []),
                    $registry->permission,
                    $registry->last_generated_at?->toDateTimeString(),
                    $registry->last_exported_at?->toDateTimeString(),
                ])->all(),
                'filename' => 'report-registry',
            ],
            'document-registry' => [
                'headers' => ['document_number', 'document_type', 'source_module', 'source_number', 'version', 'status', 'print_count', 'generated_at', 'storage_path'],
                'rows' => DocumentRegistry::query()->latest('generated_at')->get()->map(fn (DocumentRegistry $registry): array => [
                    $registry->document_number,
                    $registry->document_type,
                    $registry->source_module,
                    $registry->source_number,
                    $registry->version,
                    $this->enumLabel($registry->status),
                    $registry->print_count,
                    $registry->generated_at?->toDateTimeString(),
                    $registry->storage_path,
                ])->all(),
                'filename' => 'document-registry',
            ],
            'business-intelligence' => $this->analyticsRecommendations($filters),
            'dashboard' => $this->dashboardCards($filters),
        };
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function exportDetailRows(string $target, int|string $id): array
    {
        return match ($target) {
            'purchases' => $this->purchaseDetailRows($id),
            'purchase-requests' => $this->purchaseRequestDetailRows($id),
            'receives' => $this->receiveDetailRows($id),
            'supplier-returns' => $this->returnDetailRows($id),
            'credit-notes' => $this->creditNoteDetailRows($id),
            'supplier-debts' => $this->supplierDebtDetailRows($id),
            'supplier-account-statements' => $this->supplierStatementDetailRows($id),
            'reports' => $this->reportRegistryDetailRows($id),
            'document-registry' => $this->documentRegistryDetailRows($id),
            default => throw new \InvalidArgumentException('Target detail export tidak didukung.'),
        };
    }

    public function csv(array $headers, array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        rewind($handle);
        $contents = stream_get_contents($handle);
        fclose($handle);

        return $contents ?: '';
    }

    public function excelHtml(array $headers, array $rows, array $options = []): string
    {
        $spreadsheet = $this->exportSpreadsheet($headers, $rows, $options);
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);

        try {
            return $this->writerOutput($writer, self::EXCEL_EXTENSION);
        } finally {
            unset($writer);
            $this->releaseSpreadsheet($spreadsheet);
        }
    }

    /**
     * @param  array<string, mixed>  $pairs
     * @return array<int, array<int, mixed>>
     */
    private function keyValueRows(string $section, array $pairs): array
    {
        return collect($pairs)
            ->map(fn (mixed $value, string $field): array => [$section, $field, $value, null])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    private function detailExport(string $filename, array $rows): array
    {
        return [
            'headers' => ['section', 'field', 'value', 'notes'],
            'rows' => $rows,
            'filename' => $filename,
        ];
    }

    /**
     * @return array<string, float|bool>
     */
    private function purchaseDeliverySummary(PurchaseOrder $purchase): array
    {
        $ordered = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->quantity), 2);
        $received = round($purchase->items->sum(fn (PurchaseOrderItem $item): float => (float) $item->received_quantity), 2);
        $returned = round($purchase->items->sum(function (PurchaseOrderItem $item): float {
            $item->loadMissing('goodsReceiptItems.returnItems.returnOrder');

            return $item->goodsReceiptItems->sum(fn (GoodsReceiptItem $receiptItem): float => $this->returnedQuantityForGoodsReceiptItem($receiptItem));
        }), 2);
        $netReceive = max(round($received - $returned, 2), 0);
        $outstanding = max(round($ordered - $netReceive, 2), 0);
        $overReceive = max(round($netReceive - $ordered, 2), 0);

        return [
            'ordered' => $ordered,
            'received' => $received,
            'returned' => $returned,
            'net_receive' => $netReceive,
            'outstanding' => $outstanding,
            'over_delivery' => $overReceive > 0,
            'partial_receive' => $outstanding > 0 && $received > 0,
        ];
    }

    /**
     * @return array<string, float|bool>
     */
    private function receiptDeliverySummary(GoodsReceipt $receipt): array
    {
        $returned = round($receipt->items->sum(fn (GoodsReceiptItem $item): float => $this->returnedQuantityForGoodsReceiptItem($item)), 2);
        $received = round((float) $receipt->total_received_qty, 2);
        $ordered = round((float) $receipt->total_ordered_qty, 2);
        $previous = round((float) $receipt->total_previous_received_qty, 2);
        $grossAfterReceive = round($previous + $received, 2);
        $netAfterReceive = max(round($grossAfterReceive - $returned, 2), 0);
        $outstanding = max(round($ordered - $netAfterReceive, 2), 0);
        $overReceive = max(round($netAfterReceive - $ordered, 2), 0);

        return [
            'ordered' => $ordered,
            'received' => $received,
            'returned' => $returned,
            'net_receive' => max(round($received - $returned, 2), 0),
            'outstanding' => $outstanding,
            'over_delivery' => $grossAfterReceive > $ordered + 0.000001 || $overReceive > 0,
            'partial_receive' => $outstanding > 0 && $received > 0,
        ];
    }

    private function returnedQuantityForGoodsReceiptItem(GoodsReceiptItem $item): float
    {
        $item->loadMissing('returnItems.returnOrder');

        return round($item->returnItems
            ->filter(fn (ReturnOrderItem $returnItem): bool => $returnItem->returnOrder?->status?->isOpenReturnable() === true || $returnItem->returnOrder?->status === ReturnOrderStatus::Completed)
            ->sum(fn (ReturnOrderItem $returnItem): float => (float) $returnItem->quantity), 2);
    }

    private function purchaseDetailRows(int|string $id): array
    {
        $purchase = PurchaseOrder::query()
            ->with(['branch:id,name', 'supplier:id,name', 'procurementLetter:id,code,name', 'items.medicine:id,name', 'items.unit:id,symbol', 'items.goodsReceiptItems.returnItems.returnOrder'])
            ->findOrFail($id);
        $summary = $this->purchaseDeliverySummary($purchase);
        $rows = $this->keyValueRows('purchase', [
            'purchase_number' => $purchase->purchase_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'supplier' => $purchase->supplier?->name,
            'branch' => $purchase->branch?->name,
            'procurement_letter' => $purchase->procurementLetter?->code.' - '.$purchase->procurementLetter?->name,
            'invoice' => $purchase->supplier_invoice_number,
            'status' => $this->enumLabel($purchase->status),
            'subtotal' => $purchase->subtotal,
            'tax_total' => $purchase->tax_total,
            'grand_total' => $purchase->grand_total,
            'payment_status' => $purchase->payment_status,
            'qty_ordered' => $summary['ordered'],
            'qty_received' => $summary['received'],
            'qty_returned' => $summary['returned'],
            'qty_net_receive' => $summary['net_receive'],
            'outstanding_receive' => $summary['outstanding'],
            'over_delivery' => $summary['over_delivery'] ? 'YES' : 'NO',
            'partial_receive' => $summary['partial_receive'] ? 'YES' : 'NO',
        ]);

        foreach ($purchase->items as $item) {
            $rows[] = [
                'items',
                $item->medicine?->name ?? '-',
                (float) $item->quantity.' '.($item->unit?->symbol ?? ''),
                'Batch '.$item->batch_number.' | Exp '.$item->expired_at?->toDateString().' | Total '.$item->line_total,
            ];
        }

        return $this->detailExport('purchase-'.$purchase->purchase_number, $rows);
    }

    private function purchaseRequestDetailRows(int|string $id): array
    {
        $request = PurchaseRequest::query()
            ->with(['requester:id,name', 'branch:id,name', 'warehouse:id,name', 'items.medicine:id,code,name', 'items.unit:id,symbol'])
            ->findOrFail($id);
        $rows = $this->keyValueRows('purchase_request', [
            'request_number' => $request->request_number,
            'request_date' => $request->request_date?->toDateString(),
            'requester' => $request->requester?->name,
            'branch' => $request->branch?->name,
            'warehouse' => $request->warehouse?->name,
            'priority' => $request->priority->label(),
            'status' => $request->status->label(),
            'product_count' => $request->product_count,
            'total_quantity' => $request->total_quantity,
            'estimated_value' => $request->estimated_value,
        ]);

        foreach ($request->items as $item) {
            $rows[] = [
                'items',
                ($item->medicine?->code ?? '-').' - '.($item->medicine?->name ?? '-'),
                (float) $item->requested_quantity.' '.($item->unit?->symbol ?? ''),
                'Estimasi '.currency($item->estimated_value).' | '.$item->notes,
            ];
        }

        return $this->detailExport('purchase-request-'.$request->request_number, $rows);
    }

    private function receiveDetailRows(int|string $id): array
    {
        $receipt = GoodsReceipt::query()
            ->with(['purchaseOrder:id,purchase_number', 'supplier:id,name', 'branch:id,name', 'items.medicine:id,name', 'items.unit:id,symbol', 'items.returnItems.returnOrder'])
            ->findOrFail($id);
        $summary = $this->receiptDeliverySummary($receipt);
        $rows = $this->keyValueRows('receive', [
            'receipt_number' => $receipt->receipt_number,
            'receipt_date' => $receipt->receipt_date?->toDateString(),
            'purchase_number' => $receipt->purchaseOrder?->purchase_number,
            'supplier' => $receipt->supplier?->name,
            'branch' => $receipt->branch?->name,
            'supplier_invoice_number' => $receipt->supplier_invoice_number,
            'total_ordered_qty' => $receipt->total_ordered_qty,
            'total_received_qty' => $receipt->total_received_qty,
            'total_returned_qty' => $summary['returned'],
            'total_net_receive_qty' => $summary['net_receive'],
            'total_remaining_qty' => $receipt->total_remaining_qty,
            'outstanding_qty' => $summary['outstanding'],
            'over_delivery' => $summary['over_delivery'] ? 'YES' : 'NO',
            'partial_receive' => $summary['partial_receive'] ? 'YES' : 'NO',
        ]);

        foreach ($receipt->items as $item) {
            $rows[] = [
                'items',
                $item->medicine?->name ?? '-',
                (float) $item->received_quantity.' '.($item->unit?->symbol ?? ''),
                'Batch '.$item->batch_number.' | Exp '.$item->expired_at?->toDateString().' | Kondisi '.$item->item_condition,
            ];
        }

        return $this->detailExport('receive-'.$receipt->receipt_number, $rows);
    }

    private function returnDetailRows(int|string $id): array
    {
        $returnOrder = ReturnOrder::query()
            ->with(['supplier:id,name', 'patient:id,name', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number', 'items.medicine:id,name', 'items.unit:id,symbol'])
            ->findOrFail($id);
        $rows = $this->keyValueRows('return', [
            'return_number' => $returnOrder->return_number,
            'return_date' => $returnOrder->return_date?->toDateString(),
            'type' => $this->enumLabel($returnOrder->type),
            'party' => $returnOrder->supplier?->name ?? $returnOrder->patient?->name,
            'purchase_number' => $returnOrder->purchaseOrder?->purchase_number,
            'receipt_number' => $returnOrder->goodsReceipt?->receipt_number,
            'supplier_invoice_number' => $returnOrder->supplier_invoice_number,
            'status' => $this->enumLabel($returnOrder->status),
            'subtotal' => $returnOrder->subtotal,
            'credit_note_number' => $returnOrder->credit_note_number,
            'outstanding_credit_amount' => $returnOrder->outstanding_credit_amount,
        ]);

        foreach ($returnOrder->items as $item) {
            $rows[] = [
                'items',
                $item->medicine?->name ?? '-',
                (float) $item->quantity.' '.($item->unit?->symbol ?? ''),
                'Alasan '.$item->reason_code.' | Total '.$item->line_total,
            ];
        }

        return $this->detailExport('return-'.$returnOrder->return_number, $rows);
    }

    private function creditNoteDetailRows(int|string $id): array
    {
        $creditNote = CreditNote::query()
            ->with(['supplier:id,name', 'returnOrder:id,return_number', 'purchaseOrder:id,purchase_number', 'ledgers'])
            ->findOrFail($id);
        $rows = $this->keyValueRows('credit_note', [
            'credit_note_number' => $creditNote->credit_note_number,
            'supplier' => $creditNote->supplier?->name,
            'return_number' => $creditNote->returnOrder?->return_number,
            'purchase_number' => $creditNote->purchaseOrder?->purchase_number,
            'issued_date' => $creditNote->issued_date?->toDateString(),
            'expired_at' => $creditNote->expired_at?->toDateString(),
            'initial_amount' => $creditNote->initial_amount,
            'balance' => $this->creditNoteBalance($creditNote),
            'status' => $this->enumLabel($creditNote->status),
        ]);

        foreach ($creditNote->ledgers as $ledger) {
            $rows[] = [
                'ledger',
                $this->enumLabel($ledger->entry_type),
                (float) $ledger->credit_amount - (float) $ledger->debit_amount,
                'Balance after '.$ledger->balance_after.' | Ref '.$ledger->reference_number,
            ];
        }

        return $this->detailExport('credit-note-'.$creditNote->credit_note_number, $rows);
    }

    private function supplierDebtDetailRows(int|string $id): array
    {
        $debt = SupplierDebt::query()
            ->with(['supplier:id,name', 'branch:id,name', 'purchaseOrder:id,purchase_number', 'payments.payer:id,name'])
            ->findOrFail($id);
        $rows = $this->keyValueRows('supplier_debt', [
            'invoice_number' => $debt->invoice_number,
            'invoice_date' => $debt->invoice_date?->toDateString(),
            'supplier' => $debt->supplier?->name,
            'branch' => $debt->branch?->name,
            'purchase_number' => $debt->purchaseOrder?->purchase_number,
            'amount' => $debt->amount,
            'paid_amount' => $debt->paid_amount,
            'remaining_amount' => $debt->remaining_amount,
            'due_date' => $debt->due_date?->toDateString(),
            'status' => $this->enumLabel($debt->status),
        ]);

        foreach ($debt->payments as $payment) {
            $rows[] = [
                'payments',
                $payment->payment_date?->toDateString() ?? '-',
                $payment->amount,
                $payment->payment_method.' | '.$payment->reference_number.' | '.$payment->payer?->name,
            ];
        }

        return $this->detailExport('supplier-debt-'.$debt->invoice_number, $rows);
    }

    private function supplierStatementDetailRows(int|string $id): array
    {
        $supplier = Supplier::query()->findOrFail($id);
        $rows = $this->keyValueRows('supplier_statement', [
            'supplier_code' => $supplier->code,
            'supplier_name' => $supplier->name,
            'remaining_debt' => SupplierDebt::query()->where('supplier_id', $supplier->id)->sum('remaining_amount'),
            'credit_balance' => CreditNoteLedger::query()->where('supplier_id', $supplier->id)->sum(DB::raw('credit_amount - debit_amount')),
        ]);

        SupplierDebt::query()
            ->where('supplier_id', $supplier->id)
            ->latest('invoice_date')
            ->limit(100)
            ->get()
            ->each(function (SupplierDebt $debt) use (&$rows): void {
                $rows[] = ['debts', $debt->invoice_number, $debt->remaining_amount, $this->enumLabel($debt->status)];
            });

        CreditNote::query()
            ->where('supplier_id', $supplier->id)
            ->latest('issued_date')
            ->limit(100)
            ->get()
            ->each(function (CreditNote $creditNote) use (&$rows): void {
                $rows[] = ['credit_notes', $creditNote->credit_note_number, $this->creditNoteBalance($creditNote), $this->enumLabel($creditNote->status)];
            });

        return $this->detailExport('supplier-account-statement-'.$supplier->code, $rows);
    }

    private function reportRegistryDetailRows(int|string $id): array
    {
        $registry = ReportRegistry::query()->with(['generator:id,name', 'lastExporter:id,name'])->findOrFail($id);

        return $this->detailExport('report-registry-'.$registry->report_key, $this->keyValueRows('report_registry', [
            'report_key' => $registry->report_key,
            'report_name' => $registry->report_name,
            'category' => $registry->report_category,
            'source_module' => $registry->source_module,
            'filters' => implode(',', $registry->available_filters ?? []),
            'formats' => implode(',', $registry->export_formats ?? []),
            'permission' => $registry->permission,
            'last_generated_at' => $registry->last_generated_at?->toDateTimeString(),
            'generated_by' => $registry->generator?->name,
            'last_exported_at' => $registry->last_exported_at?->toDateTimeString(),
            'last_exported_by' => $registry->lastExporter?->name,
        ]));
    }

    private function documentRegistryDetailRows(int|string $id): array
    {
        $registry = DocumentRegistry::query()->with(['documentType:id,name', 'generatedBy:id,name', 'printHistories.printedBy:id,name'])->findOrFail($id);
        $rows = $this->keyValueRows('document_registry', [
            'document_number' => $registry->document_number,
            'document_type' => $registry->documentType?->name ?? $registry->document_type,
            'source_module' => $registry->source_module,
            'source_number' => $registry->source_number,
            'version' => $registry->version,
            'status' => $this->enumLabel($registry->status),
            'print_count' => $registry->print_count,
            'generated_at' => $registry->generated_at?->toDateTimeString(),
            'generated_by' => $registry->generatedBy?->name,
            'storage_path' => $registry->storage_path,
        ]);

        foreach ($registry->printHistories as $history) {
            $rows[] = [
                'print_history',
                $history->printed_at?->toDateTimeString() ?? '-',
                $history->status,
                $history->action.' | '.$history->printer.' | '.$history->printedBy?->name,
            ];
        }

        return $this->detailExport('document-registry-'.$registry->document_number, $rows);
    }

    private function latestPurchasePrice(Medicine $medicine): float
    {
        $history = ProductPriceHistory::query()
            ->where('medicine_id', $medicine->id)
            ->whereNotNull('purchase_order_id')
            ->whereNotNull('purchase_order_item_id')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', PurchaseStatus::receivedValues()))
            ->orderByDesc('effective_date')
            ->orderByDesc('id')
            ->first();

        return round((float) ($history?->new_purchase_price ?? 0), 2);
    }

    private function enumLabel(mixed $value): string
    {
        if (is_object($value) && method_exists($value, 'label')) {
            return (string) $value->label();
        }

        return is_object($value) && property_exists($value, 'value') ? (string) $value->value : (string) ($value ?? '-');
    }

    private function creditNoteBalance(CreditNote $creditNote): float
    {
        if (array_key_exists('ledger_credit_total', $creditNote->getAttributes())
            && array_key_exists('ledger_debit_total', $creditNote->getAttributes())) {
            return round((float) $creditNote->ledger_credit_total - (float) $creditNote->ledger_debit_total, 2);
        }

        return round((float) CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->sum(DB::raw('credit_amount - debit_amount')), 2);
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    private function supplierStatementRows(): array
    {
        return [
            'headers' => ['supplier_code', 'supplier_name', 'debt_amount', 'remaining_debt', 'credit_balance', 'net_position'],
            'rows' => Supplier::query()
                ->withSum('debts as debt_amount_total', 'amount')
                ->withSum('debts as remaining_debt_total', 'remaining_amount')
                ->withSum('creditNoteLedgers as credit_amount_total', 'credit_amount')
                ->withSum('creditNoteLedgers as debit_amount_total', 'debit_amount')
                ->orderBy('name')
                ->get()
                ->map(function (Supplier $supplier): array {
                    $debtAmount = (float) ($supplier->debt_amount_total ?? 0);
                    $remainingDebt = (float) ($supplier->remaining_debt_total ?? 0);
                    $creditBalance = (float) ($supplier->credit_amount_total ?? 0) - (float) ($supplier->debit_amount_total ?? 0);

                    return [
                        $supplier->code,
                        $supplier->name,
                        round($debtAmount, 2),
                        round($remainingDebt, 2),
                        round($creditBalance, 2),
                        round($remainingDebt - $creditBalance, 2),
                    ];
                })->all(),
            'filename' => 'supplier-account-statements',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    private function analyticsRecommendations(array $filters): array
    {
        $summary = $this->analyticsService->summary($filters['from'] ?? null, $filters['to'] ?? null, $filters['branch_id'] ?? null, $filters);
        $customerReturnRecommendations = collect($summary['customer_returns']['recommendations'] ?? []);
        $customerReturnInsights = collect($summary['customer_returns']['insights'] ?? [])->map(fn (array $row): array => [
            'recommendation' => $row['title'] ?? 'Customer Return Insight',
            'reason' => $row['message'] ?? '-',
            'evidence' => $row['evidence'] ?? '-',
            'confidence' => $row['confidence'] ?? '-',
        ]);

        return [
            'headers' => ['recommendation', 'reason', 'evidence', 'confidence'],
            'rows' => collect($summary['recommendations'] ?? [])
                ->merge($customerReturnRecommendations)
                ->merge($customerReturnInsights)
                ->map(fn (array $row): array => [
                    $row['recommendation'] ?? '-',
                    $row['reason'] ?? '-',
                    $row['evidence'] ?? '-',
                    $row['confidence'] ?? '-',
                ])->values()->all(),
            'filename' => 'business-intelligence',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    private function dashboardCards(array $filters): array
    {
        $summary = $this->analyticsService->summary($filters['from'] ?? null, $filters['to'] ?? null, $filters['branch_id'] ?? null, $filters);
        $customerReturn = collect($summary['customer_returns']['summary'] ?? [])->mapWithKeys(fn (mixed $value, string $key): array => ['customer_return_'.$key => $value]);

        return [
            'headers' => ['metric', 'value'],
            'rows' => collect($summary['cards'] ?? [])
                ->merge($customerReturn)
                ->map(fn (mixed $value, string $key): array => [$key, $value])
                ->values()
                ->all(),
            'filename' => 'dashboard',
        ];
    }

    public function pdf(array $headers, array $rows, array $options = []): string
    {
        if (count($rows) > self::SYNCHRONOUS_PDF_ROW_LIMIT) {
            throw ValidationException::withMessages([
                'export' => 'PDF sinkron dibatasi maksimal '.number_format(self::SYNCHRONOUS_PDF_ROW_LIMIT, 0, ',', '.').' baris. Gunakan filter atau Export Excel untuk seluruh data; data tidak dipotong.',
            ]);
        }

        $runtime = $this->beginPdfRuntimeGuard(count($rows));

        try {
            $spreadsheet = $this->exportSpreadsheet($headers, $rows, [
                ...$options,
                'visible_footer' => false,
            ]);

            try {
                $writer = new class($spreadsheet) extends PdfWriter
                {
                    protected bool $writeFooter = true;

                    protected function createExternalWriterInstance(string $orientation, string $unit, $paperSize): \TCPDF
                    {
                        $this->defines();

                        return new class($orientation, $unit, $paperSize) extends \TCPDF
                        {
                            private const HEADER_ONLY_PAGE_MAX_BYTES = 10000;

                            /** @var array<int, int> */
                            private array $contentBytes = [];

                            public function __construct($orientation, $unit, $format)
                            {
                                parent::__construct($orientation, $unit, $format);
                                $this->tcpdflink = false;
                            }

                            public function Footer(): void
                            {
                                $this->contentBytes[$this->getPage()] = strlen($this->getPageBuffer($this->getPage()));
                                $this->SetY(-24);
                                $this->SetFont('dejavusans', '', 7);
                                $this->SetTextColor(100, 116, 139);
                                $this->Cell(
                                    0,
                                    10,
                                    config('app.name', 'Apotek Klinik').' | Halaman '.$this->getAliasNumPage().' dari '.$this->getAliasNbPages(),
                                    0,
                                    0,
                                    'R'
                                );
                            }

                            public function endPage($tocpage = false)
                            {
                                $page = $this->getPage();
                                parent::endPage($tocpage);

                                if ($page > 1
                                    && ($this->contentBytes[$page] ?? PHP_INT_MAX) < self::HEADER_ONLY_PAGE_MAX_BYTES
                                    && $page === $this->getNumPages()) {
                                    $this->deletePage($page);
                                }
                            }
                        };
                    }
                };
                $writer->setSheetIndex(0);
                $writer->setFont('dejavusans');
                $writer->setPreCalculateFormulas(false);

                $decimalSeparator = StringHelper::getDecimalSeparator();
                $thousandsSeparator = StringHelper::getThousandsSeparator();
                StringHelper::setDecimalSeparator(',');
                StringHelper::setThousandsSeparator('.');

                try {
                    return $this->writerOutput($writer, 'pdf');
                } finally {
                    StringHelper::setDecimalSeparator($decimalSeparator);
                    StringHelper::setThousandsSeparator($thousandsSeparator);
                }
            } finally {
                unset($writer);
                $this->releaseSpreadsheet($spreadsheet);
            }
        } finally {
            $this->restorePdfRuntimeGuard($runtime);
        }
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, mixed>>  $rows
     * @param  array{title?: string, filters?: array<string, mixed>|string, orientation?: string, visible_footer?: bool}  $options
     */
    private function exportSpreadsheet(array $headers, array $rows, array $options = []): Spreadsheet
    {
        if ($headers === []) {
            throw new \InvalidArgumentException('Export membutuhkan minimal satu kolom.');
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setCreator(config('app.name', 'Apotek Klinik'))
            ->setTitle((string) ($options['title'] ?? 'Enterprise Data Export'))
            ->setSubject('Enterprise PDF dan Excel Export')
            ->setDescription('Dihasilkan melalui PHPOffice PhpSpreadsheet.');
        $spreadsheet->getDefaultStyle()->getFont()->setName('DejaVu Sans')->setSize(9);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Export');
        $sheet->getDefaultRowDimension()->setRowHeight(15);

        $columnCount = count($headers);
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);
        $title = StringHelper::sanitizeUTF8((string) ($options['title'] ?? 'Laporan Data Enterprise'));
        $exportedAt = now();
        $filterText = $this->exportFilterText($options['filters'] ?? []);
        $headerRow = 6;
        $firstDataRow = $headerRow + 1;

        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->setCellValue('A1', config('app.name', 'Apotek Klinik'));
        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->setCellValue('A2', $title);
        $sheet->mergeCells("A3:{$lastColumn}3");
        $sheet->setCellValue('A3', 'Tanggal Export: '.$exportedAt->format('d/m/Y H:i:s'));
        $sheet->mergeCells("A4:{$lastColumn}4");
        $sheet->setCellValue('A4', 'Filter: '.$filterText);

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '064E3B']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(26);
        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A'], 'size' => 12],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D1FAE5']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getStyle("A3:{$lastColumn}4")->applyFromArray([
            'font' => ['color' => ['rgb' => '475569'], 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);

        foreach ($headers as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValue("{$column}{$headerRow}", $this->exportHeaderLabel((string) $header));
        }

        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F766E']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ],
        ]);
        $sheet->getRowDimension($headerRow)->setRowHeight(28);

        $rowCount = count($rows);
        $largeDataset = $rowCount >= 1000;
        $totals = array_fill(0, $columnCount, null);
        $hasDecimal = array_fill(0, $columnCount, false);
        $maxLengths = array_map(
            fn (string $header): int => $this->textLength($this->exportHeaderLabel($header)),
            array_map('strval', $headers)
        );
        $writeRow = $firstDataRow;
        $writeChunk = [];

        foreach ($rows as $rowIndex => $row) {
            $excelRow = $firstDataRow + $rowIndex;
            $normalizedRow = [];

            foreach ($headers as $columnIndex => $header) {
                $value = $row[$columnIndex] ?? null;
                $normalizedRow[] = $this->normalizeExportValue((string) $header, $value);
                $maxLengths[$columnIndex] = max(
                    $maxLengths[$columnIndex],
                    min(60, $this->textLength($value))
                );

                if ($this->isSummableHeader((string) $header) && is_numeric($this->numericValue($value))) {
                    $number = (float) $this->numericValue($value, 0);
                    $totals[$columnIndex] = (float) ($totals[$columnIndex] ?? 0) + $number;
                    $hasDecimal[$columnIndex] = $hasDecimal[$columnIndex]
                        || abs($number - round($number)) > 0.000001;
                }
            }

            $writeChunk[] = $normalizedRow;
            if (count($writeChunk) === 500) {
                $sheet->fromArray($writeChunk, null, "A{$writeRow}", true);
                $writeRow += count($writeChunk);
                $writeChunk = [];
            }

            if (! $largeDataset && $rowIndex % 2 === 1) {
                $sheet->getStyle("A{$excelRow}:{$lastColumn}{$excelRow}")
                    ->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F8FAFC');
            }
        }

        if ($writeChunk !== []) {
            $sheet->fromArray($writeChunk, null, "A{$writeRow}", true);
        }

        $lastDataRow = max($headerRow, $firstDataRow + count($rows) - 1);
        if ($rows === []) {
            $sheet->mergeCells("A{$firstDataRow}:{$lastColumn}{$firstDataRow}");
            $sheet->setCellValue("A{$firstDataRow}", 'Tidak ada data untuk filter yang dipilih.');
            $sheet->getStyle("A{$firstDataRow}:{$lastColumn}{$firstDataRow}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $lastDataRow = $firstDataRow;
        }

        $summaryRow = $lastDataRow + 1;
        $sheet->setCellValue("A{$summaryRow}", 'TOTAL / '.count($rows).' DATA');
        foreach ($totals as $columnIndex => $total) {
            if ($columnIndex === 0 || $total === null) {
                continue;
            }

            $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
            $sheet->setCellValueExplicit("{$column}{$summaryRow}", round($total, 2), DataType::TYPE_NUMERIC);
            $sheet->getStyle("{$column}{$summaryRow}")->getNumberFormat()->setFormatCode(
                $this->isCurrencyHeader((string) $headers[$columnIndex])
                    ? '"Rp" #,##0.00;[Red]-"Rp" #,##0.00'
                    : $this->exportNumberFormat((float) $total)
            );
        }
        $sheet->getStyle("A{$summaryRow}:{$lastColumn}{$summaryRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F172A'], 'size' => 8],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E2E8F0']],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
            ],
        ]);
        $sheet->getRowDimension($summaryRow)->setRowHeight(18);

        $footerRow = $summaryRow;
        if ($options['visible_footer'] ?? true) {
            $footerRow = $summaryRow + 2;
            $sheet->mergeCells("A{$footerRow}:{$lastColumn}{$footerRow}");
            $sheet->setCellValue("A{$footerRow}", 'Dokumen dibuat otomatis oleh sistem pada '.$exportedAt->format('d/m/Y H:i:s').'.');
            $sheet->getStyle("A{$footerRow}:{$lastColumn}{$footerRow}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => '64748B'], 'size' => 8],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
        }

        $tableEndRow = $lastDataRow;
        $sheet->getStyle("A{$firstDataRow}:{$lastColumn}{$tableEndRow}")->applyFromArray([
            'font' => ['size' => 8.5],
            'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']],
            ],
        ]);

        foreach ($headers as $columnIndex => $header) {
            $column = Coordinate::stringFromColumnIndex($columnIndex + 1);
            $range = "{$column}{$firstDataRow}:{$column}{$summaryRow}";

            if ($this->isDateHeader((string) $header)) {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode(
                    $this->isDateTimeHeader((string) $header) ? 'dd/mm/yyyy hh:mm' : 'dd/mm/yyyy'
                );
                $sheet->getStyle($range)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setWrapText(false);
            } elseif ($this->isCurrencyHeader((string) $header) || $this->isSummableHeader((string) $header)) {
                $sheet->getStyle($range)->getNumberFormat()->setFormatCode(
                    $this->isCurrencyHeader((string) $header)
                        ? '"Rp" #,##0.00;[Red]-"Rp" #,##0.00'
                        : ($hasDecimal[$columnIndex] ? '#,##0.00' : '#,##0')
                );
                $sheet->getStyle($range)->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
                    ->setWrapText(false);
            }
        }

        foreach (range(1, $columnCount) as $columnIndex) {
            $dimension = $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex));
            $header = (string) $headers[$columnIndex - 1];

            if ($largeDataset && $this->isCurrencyHeader($header)) {
                $dimension->setAutoSize(false)->setWidth(20);
            } elseif ($largeDataset && $this->isDateHeader($header)) {
                $dimension->setAutoSize(false)->setWidth(18);
            } elseif ($largeDataset && $this->isSummableHeader($header)) {
                $dimension->setAutoSize(false)->setWidth(14);
            } elseif ($largeDataset) {
                $dimension->setAutoSize(false)->setWidth(min(42, max(12, $maxLengths[$columnIndex - 1] + 2)));
            } elseif ($columnCount <= 7 && $this->isCurrencyHeader($header)) {
                $dimension->setAutoSize(false)->setWidth(22);
            } elseif ($columnCount <= 7 && $this->isSummableHeader($header)) {
                $dimension->setAutoSize(false)->setWidth(13);
            } else {
                $dimension->setAutoSize(true);
            }
        }

        $sheet->freezePane("A{$firstDataRow}");
        $sheet->setAutoFilter("A{$headerRow}:{$lastColumn}{$lastDataRow}");
        $sheet->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setOrientation($this->exportOrientation($columnCount, $options['orientation'] ?? null))
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, $headerRow)
            ->setPrintArea("A1:{$lastColumn}{$footerRow}")
            ->setHorizontalCentered(true);
        $sheet->getPageMargins()
            ->setTop(0.35)
            ->setRight(0.25)
            ->setBottom(0.5)
            ->setLeft(0.25)
            ->setHeader(0.15)
            ->setFooter(0.2);
        $sheet->getHeaderFooter()
            ->setOddHeader('&L&B'.$title.'&R'.$exportedAt->format('d/m/Y H:i'))
            ->setOddFooter('&L'.config('app.name', 'Apotek Klinik').'&CHalaman &P dari &N&REnterprise Export');

        return $spreadsheet;
    }

    private function normalizeExportValue(string $header, mixed $value): float|string
    {
        if ($this->isDateHeader($header) && ($date = $this->exportDateValue($value)) !== null) {
            return SpreadsheetDate::PHPToExcel($date);
        }

        if (! $this->isTextHeader($header) && is_numeric($value)) {
            return (float) $value;
        }

        return $value === null || $value === ''
            ? '-'
            : StringHelper::sanitizeUTF8((string) $value);
    }

    private function textLength(mixed $value): int
    {
        if ($value === null || $value === '') {
            return 1;
        }

        $text = is_scalar($value) || $value instanceof \Stringable
            ? (string) $value
            : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return mb_strlen((string) $text);
    }

    private function writerOutput(object $writer, string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'enterprise-export-');
        if ($path === false) {
            throw new \RuntimeException('File sementara export tidak dapat dibuat.');
        }

        $target = $path.'.'.$extension;
        @unlink($path);

        try {
            $writer->save($target);
            $contents = file_get_contents($target);
            if ($contents === false || $contents === '') {
                throw new \RuntimeException('Hasil export kosong.');
            }

            if ($extension === 'pdf' && (! str_starts_with($contents, '%PDF-') || strlen($contents) < 1000)) {
                throw new \RuntimeException('Hasil PDF tidak valid.');
            }

            return $contents;
        } finally {
            @unlink($target);
        }
    }

    private function releaseSpreadsheet(Spreadsheet $spreadsheet): void
    {
        $spreadsheet->disconnectWorksheets();
        gc_collect_cycles();

        if (function_exists('gc_mem_caches')) {
            gc_mem_caches();
        }
    }

    /**
     * @return array{memory_limit: string|false, max_execution_time: string|false}
     */
    private function beginPdfRuntimeGuard(int $rowCount): array
    {
        $runtime = [
            'memory_limit' => false,
            'max_execution_time' => false,
        ];

        if ($rowCount < self::LARGE_PDF_ROW_THRESHOLD) {
            return $runtime;
        }

        $memoryLimit = (string) ini_get('memory_limit');
        if ($this->iniBytes($memoryLimit) < $this->iniBytes(self::LARGE_PDF_MEMORY_LIMIT)) {
            $runtime['memory_limit'] = @ini_set('memory_limit', self::LARGE_PDF_MEMORY_LIMIT);

            if ($this->iniBytes((string) ini_get('memory_limit')) < $this->iniBytes(self::LARGE_PDF_MEMORY_LIMIT)) {
                throw new \RuntimeException('PDF dataset besar membutuhkan memory_limit minimal '.self::LARGE_PDF_MEMORY_LIMIT.'.');
            }
        }

        $maxExecutionTime = (int) ini_get('max_execution_time');
        if ($maxExecutionTime > 0 && $maxExecutionTime < self::LARGE_PDF_MAX_EXECUTION_TIME) {
            $runtime['max_execution_time'] = @ini_set('max_execution_time', (string) self::LARGE_PDF_MAX_EXECUTION_TIME);
        }

        return $runtime;
    }

    /**
     * @param  array{memory_limit: string|false, max_execution_time: string|false}  $runtime
     */
    private function restorePdfRuntimeGuard(array $runtime): void
    {
        if ($runtime['memory_limit'] !== false) {
            @ini_set('memory_limit', $runtime['memory_limit']);
        }

        if ($runtime['max_execution_time'] !== false) {
            @ini_set('max_execution_time', $runtime['max_execution_time']);
        }
    }

    private function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '-1') {
            return PHP_INT_MAX;
        }

        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private function exportHeaderLabel(string $header): string
    {
        return Str::of($header)->replace(['_', '-'], ' ')->squish()->title()->toString();
    }

    private function exportFilterText(array|string $filters): string
    {
        if (is_string($filters)) {
            return trim($filters) !== '' ? StringHelper::sanitizeUTF8(trim($filters)) : 'Semua data';
        }

        $active = collect($filters)
            ->reject(fn (mixed $value): bool => $value === null || $value === '' || $value === [])
            ->map(fn (mixed $value, string $key): string => $this->exportHeaderLabel($key).': '.(is_array($value) ? implode(', ', $value) : (string) $value))
            ->values()
            ->all();

        return $active === [] ? 'Semua data sesuai hak akses' : StringHelper::sanitizeUTF8(implode(' | ', $active));
    }

    private function exportOrientation(int $columnCount, ?string $orientation): string
    {
        if (in_array($orientation, [PageSetup::ORIENTATION_LANDSCAPE, PageSetup::ORIENTATION_PORTRAIT], true)) {
            return $orientation;
        }

        return $columnCount > 7 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT;
    }

    private function exportDateValue(mixed $value): ?DateTimeInterface
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }

        $text = trim((string) $value);
        if ($text === '' || preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $text) !== 1) {
            return null;
        }

        try {
            return new DateTimeImmutable($text);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizedExportHeader(string $header): string
    {
        return Str::of($header)->lower()->replace([' ', '-'], '_')->toString();
    }

    private function exportNumberFormat(float $value): string
    {
        return abs($value - round($value)) < 0.000001 ? '#,##0' : '#,##0.##';
    }

    private function isTextHeader(string $header): bool
    {
        return preg_match('/(code|number|nomor|invoice|barcode|phone|telepon|document|dokumen|batch|reference|referensi|status)/', $this->normalizedExportHeader($header)) === 1;
    }

    private function isDateHeader(string $header): bool
    {
        return preg_match('/(date|tanggal|expired|expiry|due|generated_at|exported_at|created_at|updated_at)/', $this->normalizedExportHeader($header)) === 1;
    }

    private function isDateTimeHeader(string $header): bool
    {
        return preg_match('/(_at$|datetime|waktu|jam)/', $this->normalizedExportHeader($header)) === 1;
    }

    private function isCurrencyHeader(string $header): bool
    {
        return preg_match('/(amount|price|cost|subtotal|tax|total|balance|debt|credit|debit|paid|remaining|outstanding|net_position|nilai|saldo|harga|pajak|diskon)/', $this->normalizedExportHeader($header)) === 1;
    }

    private function isSummableHeader(string $header): bool
    {
        if ($this->isTextHeader($header) || $this->isDateHeader($header)) {
            return false;
        }

        return $this->isCurrencyHeader($header)
            || preg_match('/(qty|quantity|count|jumlah|percent|percentage)/', $this->normalizedExportHeader($header)) === 1;
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function csvRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new \RuntimeException('File tidak bisa dibaca.');
        }

        $headers = fgetcsv($handle);
        if ($headers === false) {
            fclose($handle);

            return [];
        }

        $headers = array_map(fn (string $header): string => Str::of($header)->trim()->snake()->toString(), $headers);
        $rows = [];

        while (($values = fgetcsv($handle)) !== false) {
            if ($values === [null] || $values === false) {
                continue;
            }

            $rows[] = array_combine($headers, array_pad($values, count($headers), '')) ?: [];
        }

        fclose($handle);

        return $rows;
    }

    private function importPatient(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama pasien wajib diisi.');
        }

        $number = trim((string) ($row['patient_number'] ?? '')) ?: $this->documentNumberService->resolve('patient', null, 'patients', 'patient_number');

        Patient::query()->updateOrCreate(['patient_number' => $number], [
            'name' => $name,
            'gender' => trim((string) ($row['gender'] ?? '')) ?: PatientGender::Other->value,
            'birth_date' => $row['birth_date'] ?: null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'city' => $row['city'] ?? null,
            'status' => trim((string) ($row['status'] ?? '')) ?: PatientStatus::Active->value,
        ]);
    }

    private function importSupplier(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama supplier wajib diisi.');
        }

        $code = trim((string) ($row['code'] ?? '')) ?: $this->codeGenerator->resolve('supplier', null, 'suppliers', 'code');

        Supplier::query()->updateOrCreate(['code' => $code], [
            'name' => $name,
            'pic_name' => $row['pic_name'] ?? null,
            'phone' => $row['phone'] ?? null,
            'email' => $row['email'] ?? null,
            'city' => $row['city'] ?? null,
            'payment_term_days' => (int) ($row['payment_term_days'] ?? 0),
            'status' => trim((string) ($row['status'] ?? '')) ?: SupplierStatus::Active->value,
        ]);
    }

    private function importMedicine(array $row, int $index): void
    {
        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Nama obat wajib diisi.');
        }

        $defaults = $this->medicineDefaults();
        $barcode = trim((string) ($row['barcode'] ?? '')) ?: $this->codeGenerator->barcode('product', null, 'medicines', 'internal_barcode');
        $existingMedicine = Medicine::query()->where('barcode', $barcode)->first();
        $code = trim((string) ($row['code'] ?? '')) ?: ($existingMedicine?->code ?: $this->codeGenerator->resolve('product', null, 'medicines', 'code'));

        Medicine::query()->updateOrCreate(['barcode' => $barcode], [
            'code' => $code,
            'internal_barcode' => $barcode,
            'product_type' => $row['product_type'] ?? 'medicine',
            'name' => $name,
            'generic_name' => $row['generic_name'] ?? null,
            'brand' => $row['brand'] ?? null,
            'manufacturer_barcode' => $row['manufacturer_barcode'] ?? null,
            'medicine_category_id' => $row['medicine_category_id'] ?? $defaults['category_id'],
            'medicine_group_id' => $row['medicine_group_id'] ?? $defaults['group_id'],
            'dosage_form_id' => $row['dosage_form_id'] ?? $defaults['dosage_form_id'],
            'medicine_unit_id' => $row['medicine_unit_id'] ?? $defaults['unit_id'],
            'base_unit_id' => $row['base_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'purchase_unit_id' => $row['purchase_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'selling_unit_id' => $row['selling_unit_id'] ?? ($row['medicine_unit_id'] ?? $defaults['unit_id']),
            'allow_fraction_sale' => filter_var($row['allow_fraction_sale'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'medicine_manufacturer_id' => $row['medicine_manufacturer_id'] ?? $defaults['manufacturer_id'],
            'purchase_price' => $existingMedicine?->purchase_price ?? 0,
            'manual_cost_reference' => $this->numericValue($row['manual_cost_reference'] ?? null, $existingMedicine?->manual_cost_reference),
            'manual_cost_reference_notes' => $row['manual_cost_reference_notes'] ?? $existingMedicine?->manual_cost_reference_notes,
            'selling_price' => $this->numericValue($row['selling_price'] ?? null, 0),
            'margin_percent' => $this->numericValue($row['margin_percent'] ?? null, 0),
            'tax_percent' => 0,
            'tax_class' => $row['tax_class'] ?? $existingMedicine?->tax_class?->value ?? 'taxable',
            'minimum_stock' => (int) ($row['minimum_stock'] ?? 0),
            'status' => trim((string) ($row['status'] ?? '')) ?: MedicineStatus::Active->value,
        ]);
    }

    /**
     * @return array<string, int|null>
     */
    private function medicineDefaults(): array
    {
        return [
            'category_id' => MedicineCategory::query()->value('id') ?? MedicineCategory::query()->create(['code' => 'IMP', 'name' => 'Import', 'status' => MedicineStatus::Active])->id,
            'group_id' => MedicineGroup::query()->value('id') ?? MedicineGroup::query()->create(['code' => 'IMP', 'name' => 'Import', 'requires_prescription' => false, 'status' => MedicineStatus::Active])->id,
            'dosage_form_id' => DosageForm::query()->value('id') ?? DosageForm::query()->create(['code' => 'IMP', 'name' => 'Import', 'status' => MedicineStatus::Active])->id,
            'unit_id' => MedicineUnit::query()->value('id') ?? MedicineUnit::query()->create(['code' => 'PCS', 'name' => 'Pieces', 'symbol' => 'pcs', 'status' => MedicineStatus::Active])->id,
            'manufacturer_id' => MedicineManufacturer::query()->value('id'),
        ];
    }

    private function numericValue(mixed $value, mixed $fallback = null): ?float
    {
        if ($value === null || $value === '') {
            return $fallback === null ? null : (float) $fallback;
        }

        $text = trim((string) $value);

        if (str_contains($text, ',')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $text) === 1) {
            $text = str_replace('.', '', $text);
        }

        $text = preg_replace('/[^0-9.-]/', '', $text) ?? '';

        return $text === '' ? ($fallback === null ? null : (float) $fallback) : (float) $text;
    }
}
