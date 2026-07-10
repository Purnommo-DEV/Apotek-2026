<?php

namespace App\Services\Master;

use App\Enums\MedicineStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SupplierStatus;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\DocumentRegistry;
use App\Models\DosageForm;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\DocumentNumberService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportExportService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly DocumentNumberService $documentNumberService,
        private readonly CostReferenceEngine $costReferenceEngine,
        private readonly AnalyticsService $analyticsService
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
            'receives' => 'Goods Receiving',
            'supplier-returns' => 'Supplier Return',
            'credit-notes' => 'Credit Note',
            'supplier-debts' => 'Supplier Debt',
            'supplier-account-statements' => 'Supplier Account Statement',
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
            'receives' => 'goods-receiving.report',
            'supplier-returns' => 'supplier-returns.report',
            'credit-notes' => 'credit-notes.report',
            'supplier-debts' => 'supplier-debts.report',
            'supplier-account-statements' => 'supplier-account-statements.report',
            'reports' => 'reports.registry',
            'document-registry' => 'documents.registry',
            'business-intelligence' => 'analytics.dashboard',
            'dashboard' => 'dashboard.enterprise',
            default => 'master-data.'.$target,
        };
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
                'headers' => ['purchase_number', 'purchase_date', 'supplier', 'branch', 'invoice', 'status', 'subtotal', 'tax_total', 'grand_total', 'payment_status'],
                'rows' => PurchaseOrder::query()->with(['supplier:id,name', 'branch:id,name'])->latest('purchase_date')->limit(2000)->get()->map(fn (PurchaseOrder $purchase): array => [
                    $purchase->purchase_number,
                    $purchase->purchase_date?->toDateString(),
                    $purchase->supplier?->name,
                    $purchase->branch?->name,
                    $purchase->supplier_invoice_number,
                    $this->enumLabel($purchase->status),
                    $purchase->subtotal,
                    $purchase->tax_total,
                    $purchase->grand_total,
                    $purchase->payment_status,
                ])->all(),
                'filename' => 'purchases',
            ],
            'receives' => [
                'headers' => ['receipt_number', 'receipt_date', 'purchase_number', 'supplier', 'branch', 'supplier_invoice_number', 'received_qty', 'remaining_qty'],
                'rows' => GoodsReceipt::query()->with(['purchaseOrder:id,purchase_number', 'supplier:id,name', 'branch:id,name'])->latest('receipt_date')->limit(2000)->get()->map(fn (GoodsReceipt $receipt): array => [
                    $receipt->receipt_number,
                    $receipt->receipt_date?->toDateString(),
                    $receipt->purchaseOrder?->purchase_number,
                    $receipt->supplier?->name,
                    $receipt->branch?->name,
                    $receipt->supplier_invoice_number,
                    $receipt->total_received_qty,
                    $receipt->total_remaining_qty,
                ])->all(),
                'filename' => 'goods-receipts',
            ],
            'supplier-returns' => [
                'headers' => ['return_number', 'return_date', 'supplier', 'purchase_number', 'receipt_number', 'invoice', 'status', 'subtotal', 'credit_note_number', 'outstanding_credit_amount'],
                'rows' => ReturnOrder::query()->with(['supplier:id,name', 'purchaseOrder:id,purchase_number', 'goodsReceipt:id,receipt_number'])->latest('return_date')->limit(2000)->get()->map(fn (ReturnOrder $returnOrder): array => [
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
                'rows' => CreditNote::query()->with(['supplier:id,name', 'returnOrder:id,return_number', 'purchaseOrder:id,purchase_number'])->latest('issued_date')->limit(2000)->get()->map(fn (CreditNote $creditNote): array => [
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
                'rows' => SupplierDebt::query()->with(['supplier:id,name', 'purchaseOrder:id,purchase_number'])->latest('invoice_date')->limit(2000)->get()->map(fn (SupplierDebt $debt): array => [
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
                'rows' => DocumentRegistry::query()->latest('generated_at')->limit(2000)->get()->map(fn (DocumentRegistry $registry): array => [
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

    public function excelHtml(array $headers, array $rows): string
    {
        $html = '<table><thead><tr>';
        foreach ($headers as $header) {
            $html .= '<th>'.e($header).'</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $value) {
                $html .= '<td>'.e((string) $value).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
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

    private function purchaseDetailRows(int|string $id): array
    {
        $purchase = PurchaseOrder::query()
            ->with(['branch:id,name', 'supplier:id,name', 'procurementLetter:id,code,name', 'items.medicine:id,name', 'items.unit:id,symbol'])
            ->findOrFail($id);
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

    private function receiveDetailRows(int|string $id): array
    {
        $receipt = GoodsReceipt::query()
            ->with(['purchaseOrder:id,purchase_number', 'supplier:id,name', 'branch:id,name', 'items.medicine:id,name', 'items.unit:id,symbol'])
            ->findOrFail($id);
        $rows = $this->keyValueRows('receive', [
            'receipt_number' => $receipt->receipt_number,
            'receipt_date' => $receipt->receipt_date?->toDateString(),
            'purchase_number' => $receipt->purchaseOrder?->purchase_number,
            'supplier' => $receipt->supplier?->name,
            'branch' => $receipt->branch?->name,
            'supplier_invoice_number' => $receipt->supplier_invoice_number,
            'total_ordered_qty' => $receipt->total_ordered_qty,
            'total_received_qty' => $receipt->total_received_qty,
            'total_remaining_qty' => $receipt->total_remaining_qty,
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
            'rows' => Supplier::query()->orderBy('name')->limit(2000)->get()->map(function (Supplier $supplier): array {
                $debtAmount = (float) SupplierDebt::query()->where('supplier_id', $supplier->id)->sum('amount');
                $remainingDebt = (float) SupplierDebt::query()->where('supplier_id', $supplier->id)->sum('remaining_amount');
                $creditBalance = (float) CreditNoteLedger::query()->where('supplier_id', $supplier->id)->sum(DB::raw('credit_amount - debit_amount'));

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
        $summary = $this->analyticsService->summary($filters['from'] ?? null, $filters['to'] ?? null, $filters['branch_id'] ?? null);

        return [
            'headers' => ['recommendation', 'reason', 'evidence', 'confidence'],
            'rows' => collect($summary['recommendations'] ?? [])->map(fn (array $row): array => [
                $row['recommendation'] ?? '-',
                $row['reason'] ?? '-',
                $row['evidence'] ?? '-',
                $row['confidence'] ?? '-',
            ])->all(),
            'filename' => 'business-intelligence',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    private function dashboardCards(array $filters): array
    {
        $summary = $this->analyticsService->summary($filters['from'] ?? null, $filters['to'] ?? null, $filters['branch_id'] ?? null);

        return [
            'headers' => ['metric', 'value'],
            'rows' => collect($summary['cards'] ?? [])->map(fn (mixed $value, string $key): array => [$key, $value])->values()->all(),
            'filename' => 'dashboard',
        ];
    }

    public function pdf(array $headers, array $rows): string
    {
        $lines = [implode(' | ', $headers)];
        foreach (array_slice($rows, 0, 40) as $row) {
            $lines[] = implode(' | ', array_map(fn ($value): string => (string) $value, $row));
        }

        $text = '';
        $y = 760;
        foreach ($lines as $line) {
            $text .= '50 '.$y.' Td ('.$this->pdfText(substr($line, 0, 110)).") Tj\n0 -16 Td ";
            $y -= 16;
        }

        $stream = "BT /F1 9 Tf {$text}ET";
        $objects = [
            '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj',
            '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj',
            '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >> endobj',
            '4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj',
            '5 0 obj << /Length '.strlen($stream).' >> stream '.$stream.' endstream endobj',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object."\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $pdf .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }
        $pdf .= 'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";

        return $pdf;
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

    private function pdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
