<?php

namespace App\Services\Printing;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\CashSession;
use App\Models\DocumentSignature;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Master\AuditTrailService;
use App\Services\System\SystemSettingService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Picqer\Barcode\Renderers\SvgRenderer;
use Picqer\Barcode\Types\TypeCode128;

class ReceiptService
{
    public const SALES_RECEIPT = 'sales.receipt';

    public const SALES_INVOICE = 'sales.invoice';

    public const PURCHASE_ORDER = 'purchases.order';

    public const PURCHASE_RECEIPT = 'purchases.receipt';

    public const RETURN_RECEIPT = 'returns.receipt';

    public const CUSTOMER_RETURN_NOTE = 'returns.customer-return-note';

    public const EXCHANGE_SETTLEMENT_NOTE = 'returns.exchange-settlement-note';

    public const CASH_SESSION = 'cash.session';

    public const PRESCRIPTION_RECEIPT = 'prescriptions.receipt';

    public const PRESCRIPTION_LABEL = 'prescriptions.label';

    public const STOCK_OPNAME = 'stocks.opname';

    public const REPORT_SUMMARY = 'reports.summary';

    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditTrailService $auditTrailService,
        private readonly DocumentNumberService $documentNumberService
    ) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    public function templates(): array
    {
        return [
            'thermal-58' => [
                'label' => 'Template A - Thermal 58 mm',
                'paper_size' => '58mm',
                'width_mm' => 58,
                'font_size' => 10,
            ],
            'thermal-80' => [
                'label' => 'Template B - Thermal 80 mm',
                'paper_size' => '80mm',
                'width_mm' => 80,
                'font_size' => 11,
            ],
            'a4' => [
                'label' => 'Template C - A4',
                'paper_size' => 'A4',
                'width_mm' => 210,
                'font_size' => 12,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function printerDrivers(): array
    {
        return [
            'browser' => 'Browser Print',
            'pdf' => 'PDF',
            'thermal_58' => 'Thermal 58 mm',
            'thermal_80' => 'Thermal 80 mm',
            'a4' => 'Printer A4',
            'network' => 'Network Printer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function clientConfig(): array
    {
        $settings = $this->settings();

        return [
            'auto_print' => $settings['auto_print'],
            'preview_before_print' => $settings['preview_before_print'],
            'default_printer' => $settings['default_printer'],
            'default_template' => $settings['receipt_template'],
            'default_paper_size' => $settings['paper_size'],
            'copy_count' => $settings['copy_count'],
            'status_url' => route('prints.status'),
            'templates' => $this->templates(),
            'printers' => $this->printerDrivers(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $values = $this->systemSettingService->values();
        $paperSize = $values['receipt_paper_size'] ?? $values['thermal_paper_size'] ?? '80mm';

        return [
            'company_name' => $values['company_name'] ?? config('app.name', 'Apotek Klinik'),
            'pharmacy_name' => $values['pharmacy_clinic_name'] ?? config('app.name', 'Apotek Klinik'),
            'company_address' => $values['company_address'] ?? null,
            'company_phone' => $values['company_phone'] ?? null,
            'company_email' => $values['company_email'] ?? null,
            'company_website' => $values['company_website'] ?? null,
            'company_tax_number' => $values['company_tax_number'] ?? null,
            'receipt_logo_url' => $this->publicUrl($values['receipt_logo'] ?? null),
            'receipt_header' => $values['receipt_header'] ?? null,
            'receipt_footer' => $values['receipt_footer'] ?? 'Terima kasih atas kunjungan Anda.',
            'default_printer' => $values['print_default_printer'] ?? 'Browser Print',
            'receipt_template' => $values['receipt_template'] ?? 'thermal-80',
            'paper_size' => $paperSize,
            'auto_print' => $this->boolValue($values['print_auto_print'] ?? false),
            'preview_before_print' => $this->boolValue($values['print_preview_before_print'] ?? true),
            'margin_mm' => max(0, (float) ($values['receipt_margin_mm'] ?? 4)),
            'copy_count' => max(1, min(5, (int) ($values['receipt_copy_count'] ?? 1))),
            'show_qr' => $this->boolValue($values['receipt_show_qr'] ?? true),
            'show_barcode' => $this->boolValue($values['receipt_show_barcode'] ?? true),
            'network_printer_host' => $values['network_printer_host'] ?? null,
            'label_width_mm' => max(20, (float) ($values['label_width_mm'] ?? 50)),
            'label_height_mm' => max(15, (float) ($values['label_height_mm'] ?? 30)),
            'label_margin_mm' => max(0, (float) ($values['label_margin_mm'] ?? 2)),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function document(string $type, int|string $id, array $options = []): array
    {
        $document = match ($type) {
            self::SALES_RECEIPT, self::SALES_INVOICE => $this->saleDocument($type, (int) $id, $options),
            self::PURCHASE_ORDER, self::PURCHASE_RECEIPT => $this->purchaseDocument($type, (int) $id, $options),
            self::RETURN_RECEIPT => $this->returnDocument((int) $id, $options),
            self::CUSTOMER_RETURN_NOTE => $this->customerReturnDocument(self::CUSTOMER_RETURN_NOTE, (int) $id, $options),
            self::EXCHANGE_SETTLEMENT_NOTE => $this->customerReturnDocument(self::EXCHANGE_SETTLEMENT_NOTE, (int) $id, $options),
            self::CASH_SESSION, 'cash.in', 'cash.out' => $this->cashDocument($type, (int) $id, $options),
            self::PRESCRIPTION_RECEIPT => $this->prescriptionReceiptDocument((int) $id, $options),
            self::PRESCRIPTION_LABEL => $this->prescriptionLabelDocument((int) $id, $options),
            self::STOCK_OPNAME => $this->stockOpnameDocument((int) $id, $options),
            self::REPORT_SUMMARY => $this->reportSummaryDocument((string) $id, $options),
            default => abort(404, 'Jenis cetakan tidak didukung.'),
        };

        return $this->applyRuntimeOptions($document, $options);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function applyRuntimeOptions(array $document, array $options): array
    {
        $document['copy_count'] = $this->copyCount($options, $document['settings'] ?? []);
        $document['print_layout'] = $this->printLayout($document);

        return $document;
    }

    /**
     * @param  array<string, mixed>  $options
     * @param  array<string, mixed>  $settings
     */
    private function copyCount(array $options, array $settings): int
    {
        $copyCount = $options['copy_count'] ?? $settings['copy_count'] ?? 1;

        return max(1, min(10, (int) $copyCount));
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function printLayout(array $document): array
    {
        $settings = $document['settings'] ?? [];
        $template = $document['template'] ?? [];
        $isLabel = ($document['kind'] ?? null) === 'label';
        $paperSize = (string) ($template['paper_size'] ?? '80mm');
        $width = $isLabel ? (float) ($settings['label_width_mm'] ?? 50) : (float) ($template['width_mm'] ?? 80);
        $height = match (true) {
            $isLabel => (float) ($settings['label_height_mm'] ?? 30),
            $paperSize === 'A4' => 297.0,
            default => $this->thermalPdfHeightMm($document),
        };
        $cssSize = match (true) {
            $isLabel => $width.'mm '.$height.'mm',
            $paperSize === 'A4' => 'A4',
            default => $width.'mm '.$height.'mm',
        };

        return [
            'width_mm' => $width,
            'height_mm' => $height,
            'css_size' => $cssSize,
            'is_continuous' => ! $isLabel && $paperSize !== 'A4',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function recordReprint(string $type, int|string $id, ?User $user, array $options = []): array
    {
        $document = $this->document($type, $id, $options);
        $auditable = $document['auditable'] ?? null;

        $this->auditTrailService->record(
            'print.reprint',
            'reprint',
            $user?->id,
            'printing',
            $auditable instanceof Model ? $auditable : null,
            null,
            [
                'type' => $type,
                'document_number' => $document['number'] ?? null,
                'template' => $document['template']['key'] ?? null,
                'paper_size' => $document['paper_size'] ?? null,
                'printer' => $options['printer'] ?? $document['settings']['default_printer'] ?? null,
                'status' => 'reprint',
                'copy_count' => $document['copy_count'] ?? 1,
            ],
            'Cetak ulang '.$this->typeLabel($type).' '.$document['number']
        );

        return $document;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function recordPrintActivity(string $type, int|string $id, ?User $user, array $options = []): array
    {
        $document = $this->document($type, $id, $options);
        $auditable = $document['auditable'] ?? null;
        $status = (string) ($options['status'] ?? 'attempt');
        $printer = (string) ($options['printer'] ?? $document['settings']['default_printer'] ?? 'browser');
        $copyCount = $this->copyCount($options, $document['settings'] ?? []);
        $event = match ($status) {
            'success', 'sent' => 'print.success',
            'failed', 'error' => 'print.failed',
            default => 'print.attempt',
        };
        $descriptionStatus = match ($event) {
            'print.success' => 'berhasil dicetak',
            'print.failed' => 'gagal dicetak',
            default => 'mulai dicetak',
        };

        $this->auditTrailService->record(
            $event,
            $status,
            $user?->id,
            'printing',
            $auditable instanceof Model ? $auditable : null,
            null,
            [
                'type' => $type,
                'document_number' => $document['number'] ?? null,
                'template' => $document['template']['key'] ?? null,
                'paper_size' => $document['paper_size'] ?? null,
                'printer' => $printer,
                'status' => $status,
                'copy_count' => $copyCount,
                'message' => $options['message'] ?? null,
                'error' => $options['error'] ?? null,
                'printed_at' => now()->toDateTimeString(),
            ],
            $this->typeLabel($type).' '.$document['number'].' '.$descriptionStatus
        );

        return $document;
    }

    /**
     * @return array<string, mixed>
     */
    public function printerStatus(?string $printer = null): array
    {
        $settings = $this->settings();
        $driver = $this->normalizePrinterDriver($printer ?: (string) $settings['default_printer']);

        if ($driver !== 'network') {
            return [
                'status' => 'connected',
                'driver' => $driver,
                'label' => $this->printerDrivers()[$driver] ?? 'Browser Print',
                'message' => 'Printer siap digunakan.',
            ];
        }

        $target = $this->networkTarget((string) ($settings['network_printer_host'] ?? ''));
        if ($target === null) {
            return [
                'status' => 'offline',
                'driver' => 'network',
                'label' => 'Network Printer',
                'message' => 'Printer network belum dikonfigurasi.',
            ];
        }

        $socket = @fsockopen($target['host'], $target['port'], $errno, $errstr, 1.5);
        if (! is_resource($socket)) {
            return [
                'status' => 'offline',
                'driver' => 'network',
                'label' => 'Network Printer',
                'message' => $this->networkErrorMessage($errno, $errstr),
            ];
        }

        fclose($socket);

        return [
            'status' => 'connected',
            'driver' => 'network',
            'label' => 'Network Printer',
            'message' => 'Printer network terhubung.',
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function networkPrint(string $type, int|string $id, ?User $user, array $options = []): array
    {
        $document = $this->recordPrintActivity($type, $id, $user, [
            ...$options,
            'printer' => 'network',
            'status' => 'attempt',
            'message' => 'Sedang menghubungkan printer.',
        ]);
        $settings = $document['settings'];
        $target = $this->networkTarget((string) ($settings['network_printer_host'] ?? ''));

        if ($target === null) {
            $message = 'Printer network belum dikonfigurasi.';
            $this->recordPrintActivity($type, $id, $user, [
                ...$options,
                'printer' => 'network',
                'status' => 'failed',
                'error' => $message,
            ]);

            return [
                'ok' => false,
                'status' => 'offline',
                'message' => $message,
            ];
        }

        $socket = @fsockopen($target['host'], $target['port'], $errno, $errstr, 5);
        if (! is_resource($socket)) {
            $message = $this->networkErrorMessage($errno, $errstr);
            $this->recordPrintActivity($type, $id, $user, [
                ...$options,
                'printer' => 'network',
                'status' => 'failed',
                'error' => $message,
            ]);

            return [
                'ok' => false,
                'status' => 'offline',
                'message' => $message,
            ];
        }

        stream_set_timeout($socket, 5);
        $payload = $this->networkPrintPayload($document);
        $written = @fwrite($socket, $payload);
        $meta = stream_get_meta_data($socket);
        fclose($socket);

        if ($written === false || ($meta['timed_out'] ?? false)) {
            $message = ($meta['timed_out'] ?? false) ? 'Timeout saat mengirim data ke printer.' : 'Koneksi printer terputus.';
            $this->recordPrintActivity($type, $id, $user, [
                ...$options,
                'printer' => 'network',
                'status' => 'failed',
                'error' => $message,
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => $message,
            ];
        }

        $this->recordPrintActivity($type, $id, $user, [
            ...$options,
            'printer' => 'network',
            'status' => 'success',
            'message' => 'Struk berhasil dikirim ke printer.',
        ]);

        return [
            'ok' => true,
            'status' => 'success',
            'message' => 'Struk berhasil dicetak.',
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function receiptHtml(array $document): string
    {
        return view('prints.receipt', [
            'document' => $document,
        ])->render();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function pdf(array $document): string
    {
        $this->preparePdfRuntime();

        $options = new Options;
        $options->setChroot([base_path(), public_path(), storage_path('app/public')]);
        $options->setDefaultFont('DejaVu Sans Mono');
        $options->setDefaultMediaType('print');
        $options->setDpi(96);
        $options->setIsRemoteEnabled(true);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper($this->pdfPaper($document), 'portrait');
        $dompdf->loadHtml($this->standaloneReceiptHtml($document), 'UTF-8');
        $dompdf->render();

        return $dompdf->output();
    }

    private function preparePdfRuntime(): void
    {
        if (ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '512M');
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function saleDocument(string $type, int $id, array $options): array
    {
        $sale = Sale::query()
            ->with([
                'branch',
                'patient',
                'customerType',
                'prescription.doctor',
                'prescription.pharmacist',
                'promotion',
                'cashSession.shiftSession.shift',
                'cashier',
                'payments',
                'items.medicine.unit',
                'items.unit',
                'items.stock',
            ])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);
        $branch = $sale->branch;
        $prescription = $sale->prescription;
        $shift = $sale->cashSession?->shiftSession?->shift;

        $meta = [
            ['label' => 'Nomor Invoice', 'value' => $sale->sale_number],
            ['label' => 'Tanggal', 'value' => date_id($sale->sale_date)],
            ['label' => 'Jam', 'value' => $sale->sale_date?->format('H:i') ?? '-'],
            ['label' => 'Shift', 'value' => $shift?->name ?? '-'],
            ['label' => 'Kasir', 'value' => $sale->cashier?->name ?? '-'],
            ['label' => 'Pasien', 'value' => $sale->patient?->name ?? 'Umum'],
        ];

        if ($prescription?->doctor) {
            $meta[] = ['label' => 'Dokter', 'value' => $prescription->doctor->name];
            $meta[] = ['label' => 'SIP Dokter', 'value' => $prescription->doctor->sip_number ?? '-'];
        }

        if ($prescription?->pharmacist) {
            $meta[] = ['label' => 'Apoteker', 'value' => $prescription->pharmacist->name];
            $meta[] = ['label' => 'SIP Apoteker', 'value' => $prescription->pharmacist->sip_number ?? '-'];
        }

        return [
            'type' => $type,
            'type_label' => $this->typeLabel($type),
            'kind' => 'receipt',
            'number' => $sale->sale_number,
            'title' => $type === self::SALES_INVOICE ? 'Invoice Penjualan' : 'Struk Penjualan',
            'auditable' => $sale,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $branch?->name, $branch?->address, $branch?->phone),
            'meta' => $meta,
            'items' => $sale->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
                'batch' => $item->batch_number ?? '-',
                'expired' => date_id($item->expired_at),
                'price' => currency($item->unit_price),
                'discount' => ((float) $item->discount_amount > 0) ? currency($item->discount_amount) : '-',
                'tax' => ((float) $item->tax_amount > 0) ? currency($item->tax_amount) : '-',
                'subtotal' => currency($item->line_total),
                'notes' => $item->notes,
            ])->values()->all(),
            'totals' => [
                ['label' => 'Subtotal', 'value' => currency($sale->subtotal)],
                ...$this->saleDiscountTotalRows($sale),
                ['label' => 'Pajak', 'value' => currency($sale->tax_total)],
                ['label' => 'Pembulatan', 'value' => currency($this->saleRoundingAmount($sale))],
                ['label' => 'Grand Total', 'value' => currency($sale->grand_total), 'strong' => true],
                ['label' => 'Nominal Bayar', 'value' => currency($sale->paid_amount)],
                ['label' => 'Kembalian', 'value' => currency($sale->change_amount)],
            ],
            'payments' => $this->paymentRows($sale),
            'qr' => $this->documentQr($type, $sale->id),
            'barcode' => [
                'value' => $sale->sale_number,
                'svg' => $this->code39Svg($sale->sale_number),
            ],
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions($type, $sale->id),
        ];
    }

    /**
     * @return list<array{label: string, value: string}>
     */
    private function saleDiscountTotalRows(Sale $sale): array
    {
        $rows = [];
        $manualDiscount = round((float) $sale->items->sum(fn ($item): float => (float) $item->discount_amount), 2);
        $customerTypeDiscount = round($sale->items->sum(function ($item): float {
            $regularPrice = (float) ($item->medicine?->selling_price ?? 0);
            $unitPrice = (float) $item->unit_price;

            if ($regularPrice <= 0 || $unitPrice >= $regularPrice) {
                return 0.0;
            }

            return ($regularPrice - $unitPrice) * (float) $item->quantity;
        }), 2);
        $promoDiscount = round((float) $sale->promo_discount_amount, 2);

        if ($manualDiscount > 0) {
            $rows[] = ['label' => 'Diskon Manual', 'value' => currency($manualDiscount)];
        }

        if ($customerTypeDiscount > 0) {
            $rows[] = [
                'label' => 'Diskon Customer Type'.($sale->customerType?->name ? ' - '.$sale->customerType->name : ''),
                'value' => currency($customerTypeDiscount),
            ];
        }

        if ($promoDiscount > 0) {
            $rows[] = [
                'label' => 'Diskon Promo'.($sale->promotion?->name ? ' - '.$sale->promotion->name : ''),
                'value' => currency($promoDiscount),
            ];
        }

        $rows[] = ['label' => 'Total Diskon', 'value' => currency($sale->discount_total)];

        return $rows;
    }

    private function saleRoundingAmount(Sale $sale): float
    {
        $beforeRounding = max(round((float) $sale->subtotal + (float) $sale->tax_total - (float) $sale->discount_total, 2), 0);

        return round((float) $sale->grand_total - $beforeRounding, 2);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function purchaseDocument(string $type, int $id, array $options): array
    {
        $purchase = PurchaseOrder::query()
            ->with(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.unit'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);

        return [
            'type' => $type,
            'type_label' => $this->typeLabel($type),
            'kind' => 'receipt',
            'number' => $purchase->purchase_number,
            'title' => $this->typeLabel($type),
            'auditable' => $purchase,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $purchase->branch?->name, $purchase->branch?->address, $purchase->branch?->phone),
            'meta' => [
                ['label' => 'Nomor', 'value' => $purchase->purchase_number],
                ['label' => 'Tanggal', 'value' => date_id($purchase->purchase_date)],
                ['label' => 'Supplier', 'value' => $purchase->supplier?->name ?? '-'],
                ['label' => 'Cabang', 'value' => $purchase->branch?->name ?? '-'],
                ['label' => 'Status', 'value' => $purchase->status->label()],
                ['label' => 'Dibuat Oleh', 'value' => $purchase->creator?->name ?? '-'],
                ['label' => 'Diterima Oleh', 'value' => $purchase->receiver?->name ?? '-'],
            ],
            'items' => $purchase->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
                'batch' => $item->batch_number ?? '-',
                'expired' => date_id($item->expired_at),
                'price' => currency($item->unit_price),
                'discount' => ((float) $item->discount_amount > 0) ? currency($item->discount_amount) : '-',
                'tax' => ((float) $item->tax_amount > 0) ? currency($item->tax_amount) : '-',
                'subtotal' => currency($item->line_total),
                'notes' => $item->notes,
            ])->values()->all(),
            'totals' => [
                ['label' => 'Subtotal', 'value' => currency($purchase->subtotal)],
                ['label' => 'Diskon', 'value' => currency($purchase->discount_total)],
                ['label' => 'Pajak', 'value' => currency($purchase->tax_total)],
                ['label' => 'Grand Total', 'value' => currency($purchase->grand_total), 'strong' => true],
            ],
            'payments' => [['method' => 'Pembelian', 'amount' => currency($purchase->grand_total), 'reference' => $purchase->purchase_number]],
            'qr' => $this->documentQr($type, $purchase->id),
            'barcode' => $this->documentBarcode($purchase->purchase_number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions($type, $purchase->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function returnDocument(int $id, array $options): array
    {
        $returnOrder = ReturnOrder::query()
            ->with(['branch', 'patient', 'supplier', 'creator', 'approver', 'exchangeSale.items.medicine.unit', 'exchangeSale.items.stock', 'exchangeSale.items.unit', 'items.medicine.unit', 'items.unit'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);
        $hasExchangeSettlement = $returnOrder->exchange_sale_id !== null;
        $returnAmount = (float) ($returnOrder->return_amount ?: $returnOrder->subtotal);
        $exchangeAmount = (float) $returnOrder->exchange_amount;
        $differenceAmount = (float) $returnOrder->difference_amount;

        return [
            'type' => self::RETURN_RECEIPT,
            'type_label' => $this->typeLabel(self::RETURN_RECEIPT),
            'kind' => 'receipt',
            'number' => $returnOrder->return_number,
            'title' => 'Retur',
            'auditable' => $returnOrder,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $returnOrder->branch?->name, $returnOrder->branch?->address, $returnOrder->branch?->phone),
            'meta' => [
                ['label' => 'Nomor Retur', 'value' => $returnOrder->return_number],
                ['label' => 'Tanggal', 'value' => date_id($returnOrder->return_date)],
                ['label' => 'Tipe', 'value' => $returnOrder->type->label()],
                ['label' => 'Pasien', 'value' => $returnOrder->patient?->name ?? '-'],
                ['label' => 'Supplier', 'value' => $returnOrder->supplier?->name ?? '-'],
                ['label' => 'Status', 'value' => $returnOrder->status->label()],
                ['label' => 'Exchange Sale', 'value' => $returnOrder->exchangeSale?->sale_number ?? '-'],
                ['label' => 'Dibuat Oleh', 'value' => $returnOrder->creator?->name ?? '-'],
                ['label' => 'Disetujui Oleh', 'value' => $returnOrder->approver?->name ?? '-'],
            ],
            'items' => $returnOrder->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
                'batch' => $item->stock?->batch_number ?? '-',
                'expired' => date_id($item->stock?->expired_at),
                'price' => currency($item->unit_price),
                'discount' => '-',
                'tax' => '-',
                'subtotal' => currency($item->line_total),
                'notes' => $item->reason,
            ])->values()->all(),
            'exchange_items' => $returnOrder->exchangeSale?->items?->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
                'batch' => $item->stock?->batch_number ?? '-',
                'expired' => date_id($item->stock?->expired_at),
                'price' => currency($item->unit_price),
                'discount' => '-',
                'tax' => '-',
                'subtotal' => currency($item->line_total),
                'notes' => $item->notes,
            ])->values()->all() ?? [],
            'settlement' => $hasExchangeSettlement ? [
                'return_amount' => currency($returnAmount),
                'exchange_amount' => currency($exchangeAmount),
                'difference_amount' => currency($differenceAmount),
                'difference_type' => $this->exchangeDifferenceTypeLabel($returnOrder->difference_type),
                'settlement_status' => $this->exchangeSettlementStatusLabel($returnOrder->settlement_status),
                'settlement_date' => $returnOrder->settled_at ? datetime_id($returnOrder->settled_at) : '-',
                'notes' => $returnOrder->settlement_notes,
            ] : null,
            'totals' => [
                ['label' => 'Total Retur', 'value' => currency($returnAmount), 'strong' => ! $hasExchangeSettlement],
                ...($hasExchangeSettlement ? [
                    ['label' => 'Total Exchange', 'value' => currency($exchangeAmount)],
                    ['label' => 'Selisih', 'value' => currency($differenceAmount), 'strong' => true],
                ] : []),
            ],
            'payments' => [['method' => 'Retur', 'amount' => currency($returnAmount), 'reference' => $returnOrder->return_number]],
            'qr' => $this->documentQr(self::RETURN_RECEIPT, $returnOrder->id),
            'barcode' => $this->documentBarcode($returnOrder->return_number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions(self::RETURN_RECEIPT, $returnOrder->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function customerReturnDocument(string $type, int $id, array $options): array
    {
        $returnOrder = ReturnOrder::query()
            ->with([
                'branch',
                'sale.cashier',
                'patient',
                'creator',
                'submitter',
                'approver',
                'pharmacistApprover',
                'ownerApprover',
                'inspector',
                'exchangeSale.items.medicine.unit',
                'exchangeSale.items.stock',
                'exchangeSale.items.unit',
                'items.medicine.unit',
                'items.unit',
                'items.stock',
                'items.dispositionWarehouse',
            ])
            ->findOrFail($id);

        abort_unless($returnOrder->type === ReturnOrderType::Sale, 404, 'Dokumen Customer Return hanya tersedia untuk retur penjualan.');

        $settings = $this->settings();
        $template = $this->template($options['template'] ?? 'a4', $settings);
        $isSettlementNote = $type === self::EXCHANGE_SETTLEMENT_NOTE;
        $number = $this->officialCustomerReturnDocumentNumber(
            $returnOrder,
            $isSettlementNote ? 'exchange_settlement_note_number' : 'customer_return_note_number',
            $isSettlementNote ? 'exchange-settlement-note' : 'customer-return-note'
        );
        $returnAmount = (float) ($returnOrder->return_amount ?: $returnOrder->subtotal);
        $exchangeAmount = (float) $returnOrder->exchange_amount;
        $differenceAmount = (float) $returnOrder->difference_amount;
        $paidDifference = max($differenceAmount, 0);
        $refundDifference = max($differenceAmount * -1, 0);
        $hasExchangeSettlement = $returnOrder->exchange_sale_id !== null;
        $title = $isSettlementNote ? 'Exchange Settlement Note' : 'Customer Return Note';

        return [
            'type' => $type,
            'type_label' => $this->typeLabel($type),
            'template_document_type' => $type,
            'template_document_key' => $isSettlementNote ? 'exchange-settlement-note' : 'customer-return-note',
            'kind' => 'receipt',
            'number' => $number,
            'title' => $title,
            'auditable' => $returnOrder,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $returnOrder->branch?->name, $returnOrder->branch?->address, $returnOrder->branch?->phone),
            'meta' => [
                ['label' => 'Nomor Dokumen', 'value' => $number],
                ['label' => 'Tanggal', 'value' => date_id($returnOrder->return_date)],
                ['label' => 'Nomor Return', 'value' => $returnOrder->return_number],
                ['label' => 'Nomor Invoice Penjualan', 'value' => $returnOrder->sale?->sale_number ?? '-'],
                ['label' => 'Customer', 'value' => $returnOrder->patient?->name ?? 'Umum'],
                ['label' => 'Kasir', 'value' => $returnOrder->sale?->cashier?->name ?? $returnOrder->creator?->name ?? '-'],
                ['label' => 'Apoteker', 'value' => $returnOrder->pharmacistApprover?->name ?? $returnOrder->approver?->name ?? '-'],
                ['label' => 'Status Return', 'value' => $returnOrder->status->label()],
            ],
            'items' => $this->customerReturnItems($returnOrder),
            'exchange_items' => $this->customerReturnExchangeItems($returnOrder),
            'settlement' => [
                'return_amount' => currency($returnAmount),
                'exchange_amount' => currency($exchangeAmount),
                'difference_amount' => currency($differenceAmount),
                'difference_type' => $this->exchangeDifferenceTypeLabel($returnOrder->difference_type),
                'settlement_type' => $this->customerReturnSettlementTypeLabel($returnOrder->difference_type),
                'paid_difference' => currency($paidDifference),
                'refund_difference' => currency($refundDifference),
                'settlement_status' => $this->exchangeSettlementStatusLabel($returnOrder->settlement_status),
                'settlement_date' => $returnOrder->settled_at ? datetime_id($returnOrder->settled_at) : '-',
                'notes' => $returnOrder->settlement_notes,
            ],
            'approval_rows' => $this->customerReturnApprovalRows($returnOrder),
            'inspection_rows' => $this->customerReturnInspectionRows($returnOrder),
            'inspection_items' => $this->customerReturnInspectionItems($returnOrder),
            'signatures' => $this->customerReturnSignatures($returnOrder),
            'totals' => [
                ['label' => 'Total Return', 'value' => currency($returnAmount), 'strong' => ! $hasExchangeSettlement],
                ...($hasExchangeSettlement ? [
                    ['label' => 'Total Exchange', 'value' => currency($exchangeAmount)],
                    ['label' => 'Difference', 'value' => currency($differenceAmount), 'strong' => true],
                    ['label' => 'Paid Difference', 'value' => currency($paidDifference)],
                    ['label' => 'Refund Difference', 'value' => currency($refundDifference)],
                ] : []),
            ],
            'payments' => $this->customerReturnPaymentRows($returnOrder, $returnAmount, $differenceAmount),
            'qr' => $this->documentQr($type, $returnOrder->id),
            'qr_label' => 'QR Dokumen',
            'barcode' => $this->documentBarcode($number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions($type, $returnOrder->id),
        ];
    }

    private function officialCustomerReturnDocumentNumber(ReturnOrder $returnOrder, string $field, string $sequenceType): string
    {
        if (filled($returnOrder->{$field})) {
            return (string) $returnOrder->{$field};
        }

        return DB::transaction(function () use ($returnOrder, $field, $sequenceType): string {
            $locked = ReturnOrder::query()->lockForUpdate()->findOrFail($returnOrder->id);

            if (filled($locked->{$field})) {
                $returnOrder->forceFill([$field => $locked->{$field}]);

                return (string) $locked->{$field};
            }

            $number = $this->documentNumberService->resolve(
                $sequenceType,
                null,
                'return_orders',
                $field,
                (int) $locked->id,
                $locked->return_date ?? now(),
                $field
            );

            $locked->forceFill([$field => $number])->save();
            $returnOrder->forceFill([$field => $number]);

            return $number;
        });
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function customerReturnItems(ReturnOrder $returnOrder): array
    {
        return $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
            'name' => $item->medicine?->name ?? '-',
            'quantity' => number($item->quantity, 2),
            'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
            'batch' => $item->stock?->batch_number ?? '-',
            'expired' => date_id($item->stock?->expired_at),
            'price' => currency($item->unit_price),
            'discount' => '-',
            'tax' => '-',
            'subtotal' => currency($item->line_total),
            'reason' => $item->reason ?: $item->reason_code ?: '-',
            'notes' => 'Reason: '.($item->reason ?: $item->reason_code ?: '-'),
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function customerReturnExchangeItems(ReturnOrder $returnOrder): array
    {
        return $returnOrder->exchangeSale?->items?->map(fn ($item): array => [
            'name' => $item->medicine?->name ?? '-',
            'quantity' => number($item->quantity, 2),
            'unit' => $item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit',
            'batch' => $item->stock?->batch_number ?? '-',
            'expired' => date_id($item->stock?->expired_at),
            'price' => currency($item->unit_price),
            'discount' => '-',
            'tax' => '-',
            'subtotal' => currency($item->line_total),
            'notes' => $item->notes,
        ])->values()->all() ?? [];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function customerReturnApprovalRows(ReturnOrder $returnOrder): array
    {
        $rows = [
            ['label' => 'Submitted By', 'value' => $returnOrder->submitter?->name ?? $returnOrder->creator?->name ?? '-'],
            ['label' => 'Submitted At', 'value' => $returnOrder->submitted_at ? datetime_id($returnOrder->submitted_at) : '-'],
            ['label' => 'Approved by Pharmacist', 'value' => trim(($returnOrder->pharmacistApprover?->name ?? '-').' / '.($returnOrder->pharmacist_approved_at ? datetime_id($returnOrder->pharmacist_approved_at) : '-'))],
        ];

        if ($returnOrder->owner_approved_by !== null || $returnOrder->owner_approved_at !== null) {
            $rows[] = ['label' => 'Disetujui Pemilik', 'value' => trim(($returnOrder->ownerApprover?->name ?? '-').' / '.($returnOrder->owner_approved_at ? datetime_id($returnOrder->owner_approved_at) : '-'))];
        }

        $rows[] = ['label' => 'Final Approved By', 'value' => trim(($returnOrder->approver?->name ?? '-').' / '.($returnOrder->approved_at ? datetime_id($returnOrder->approved_at) : '-'))];

        return $rows;
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function customerReturnInspectionRows(ReturnOrder $returnOrder): array
    {
        if ($returnOrder->inspection_status === null && $returnOrder->inspected_by === null) {
            return [];
        }

        return [
            ['label' => 'Inspector', 'value' => $returnOrder->inspector?->name ?? '-'],
            ['label' => 'Result', 'value' => $this->dispositionSummaryLabel($returnOrder->disposition_summary ?? [])],
            ['label' => 'Disposition', 'value' => $this->dispositionSummaryLabel($returnOrder->disposition_summary ?? [])],
            ['label' => 'Date', 'value' => $returnOrder->inspection_completed_at ? datetime_id($returnOrder->inspection_completed_at) : ($returnOrder->inspection_started_at ? datetime_id($returnOrder->inspection_started_at) : '-')],
            ['label' => 'Notes', 'value' => $returnOrder->inspection_notes ?: '-'],
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function customerReturnInspectionItems(ReturnOrder $returnOrder): array
    {
        if ($returnOrder->inspection_status === null && $returnOrder->inspected_by === null) {
            return [];
        }

        return $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
            'name' => $item->medicine?->name ?? '-',
            'quantity' => number($item->quantity, 2),
            'batch' => $item->stock?->batch_number ?? '-',
            'expired' => date_id($item->stock?->expired_at),
            'inspection_result' => $this->inspectionResultLabel($item->inspection_result),
            'disposition' => $this->dispositionLabel($item->disposition),
            'date' => $item->inventory_posted_at ? datetime_id($item->inventory_posted_at) : ($returnOrder->inspection_completed_at ? datetime_id($returnOrder->inspection_completed_at) : '-'),
            'notes' => $item->inspection_note ?: '-',
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function customerReturnSignatures(ReturnOrder $returnOrder): array
    {
        $signatures = [];

        if ($returnOrder->status !== ReturnOrderStatus::Draft || $returnOrder->submitted_at !== null || $returnOrder->approved_at !== null) {
            $signatures[] = [
                'role' => 'Customer',
                'name' => $returnOrder->patient?->name ?? 'Customer',
                'signature_url' => null,
                'signed_at' => null,
            ];
        }

        $pharmacist = $returnOrder->pharmacistApprover ?? $returnOrder->approver;
        $pharmacistSignedAt = $returnOrder->pharmacist_approved_at ?? $returnOrder->approved_at;
        if ($pharmacist instanceof User && $pharmacistSignedAt !== null) {
            $signatures[] = $this->signaturePayload($pharmacist, 'Apoteker', $pharmacistSignedAt);
        }

        if ($returnOrder->ownerApprover instanceof User && $returnOrder->owner_approved_at !== null) {
            $signatures[] = $this->signaturePayload($returnOrder->ownerApprover, 'Pemilik', $returnOrder->owner_approved_at);
        }

        return array_values(array_filter($signatures));
    }

    /**
     * @return array<string, string|null>
     */
    private function signaturePayload(User $user, string $role, mixed $signedAt): array
    {
        $signature = DocumentSignature::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('valid_from')->orWhereDate('valid_from', '<=', today());
            })
            ->where(function ($query): void {
                $query->whereNull('valid_until')->orWhereDate('valid_until', '>=', today());
            })
            ->latest('id')
            ->first();

        return [
            'role' => $signature?->role_label ?: $role,
            'name' => $signature?->name ?: $user->name,
            'signature_url' => $this->publicUrl($signature?->signature_path),
            'signed_at' => $signedAt ? datetime_id($signedAt) : null,
        ];
    }

    /**
     * @return array<int, array{method: string, amount: string, reference: string|null}>
     */
    private function customerReturnPaymentRows(ReturnOrder $returnOrder, float $returnAmount, float $differenceAmount): array
    {
        if ($returnOrder->exchange_sale_id === null) {
            return [['method' => 'Customer Return', 'amount' => currency($returnAmount), 'reference' => $returnOrder->return_number]];
        }

        if ($differenceAmount > 0) {
            return [['method' => 'Paid Difference', 'amount' => currency($differenceAmount), 'reference' => $returnOrder->exchangeSale?->sale_number]];
        }

        if ($differenceAmount < 0) {
            return [['method' => 'Refund Difference', 'amount' => currency(abs($differenceAmount)), 'reference' => $returnOrder->return_number]];
        }

        return [['method' => 'Balanced Exchange', 'amount' => currency(0), 'reference' => $returnOrder->exchangeSale?->sale_number]];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function cashDocument(string $type, int $id, array $options): array
    {
        $cashSession = CashSession::query()
            ->with(['branch', 'shiftSession.shift', 'opener', 'closer', 'approver'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);
        $number = 'CASH-'.$cashSession->id;

        return [
            'type' => $type,
            'type_label' => $this->typeLabel($type),
            'kind' => 'receipt',
            'number' => $number,
            'title' => 'Kas Harian',
            'auditable' => $cashSession,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $cashSession->branch?->name, $cashSession->branch?->address, $cashSession->branch?->phone),
            'meta' => [
                ['label' => 'Tanggal Kas', 'value' => date_id($cashSession->cash_date)],
                ['label' => 'Shift', 'value' => $cashSession->shiftSession?->shift?->name ?? '-'],
                ['label' => 'Status', 'value' => $cashSession->status->label()],
                ['label' => 'Dibuka Oleh', 'value' => $cashSession->opener?->name ?? '-'],
                ['label' => 'Ditutup Oleh', 'value' => $cashSession->closer?->name ?? '-'],
                ['label' => 'Disetujui Oleh', 'value' => $cashSession->approver?->name ?? '-'],
            ],
            'items' => [[
                'name' => 'Rekap Kas Harian',
                'quantity' => '1',
                'unit' => 'Sesi',
                'batch' => '-',
                'expired' => '-',
                'price' => currency($cashSession->opening_cash),
                'discount' => '-',
                'tax' => '-',
                'subtotal' => currency($cashSession->expected_cash),
                'notes' => $cashSession->closing_notes,
            ]],
            'totals' => [
                ['label' => 'Kas Awal', 'value' => currency($cashSession->opening_cash)],
                ['label' => 'Kas Sistem', 'value' => currency($cashSession->expected_cash)],
                ['label' => 'Kas Aktual', 'value' => currency($cashSession->actual_cash)],
                ['label' => 'Selisih', 'value' => currency($cashSession->variance), 'strong' => true],
            ],
            'payments' => [['method' => 'Kas', 'amount' => currency($cashSession->expected_cash), 'reference' => $number]],
            'qr' => $this->documentQr($type, $cashSession->id),
            'barcode' => $this->documentBarcode($number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions($type, $cashSession->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function prescriptionReceiptDocument(int $id, array $options): array
    {
        $prescription = Prescription::query()
            ->with(['branch', 'patient', 'doctor', 'pharmacist', 'items.medicine.unit'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);

        return [
            'type' => self::PRESCRIPTION_RECEIPT,
            'type_label' => $this->typeLabel(self::PRESCRIPTION_RECEIPT),
            'kind' => 'receipt',
            'number' => $prescription->prescription_number,
            'title' => 'Resep',
            'auditable' => $prescription,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $prescription->branch?->name, $prescription->branch?->address, $prescription->branch?->phone),
            'meta' => [
                ['label' => 'No. Resep', 'value' => $prescription->prescription_number],
                ['label' => 'Tanggal', 'value' => date_id($prescription->prescription_date)],
                ['label' => 'Pasien', 'value' => $prescription->patient?->name ?? '-'],
                ['label' => 'Dokter', 'value' => $prescription->doctor?->name ?? '-'],
                ['label' => 'Apoteker', 'value' => $prescription->pharmacist?->name ?? '-'],
                ['label' => 'Status', 'value' => $prescription->status->label()],
            ],
            'items' => $prescription->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->medicine?->unit?->symbol ?? 'Unit',
                'batch' => '-',
                'expired' => '-',
                'price' => '-',
                'discount' => '-',
                'tax' => '-',
                'subtotal' => '-',
                'notes' => trim(($item->dose ?: '').' '.($item->usage_rule ?: '').' '.($item->duration ?: '')),
            ])->values()->all(),
            'totals' => [['label' => 'Total Item', 'value' => number($prescription->items->count(), 0), 'strong' => true]],
            'payments' => [['method' => 'Resep', 'amount' => '-', 'reference' => $prescription->prescription_number]],
            'qr' => $this->documentQr(self::PRESCRIPTION_RECEIPT, $prescription->id),
            'barcode' => $this->documentBarcode($prescription->prescription_number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions(self::PRESCRIPTION_RECEIPT, $prescription->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function prescriptionLabelDocument(int $id, array $options): array
    {
        $prescription = Prescription::query()
            ->with(['branch', 'patient', 'doctor', 'pharmacist', 'items.medicine.unit'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = [
            'key' => 'medicine-label',
            'label' => 'Label Resep',
            'paper_size' => 'label',
            'width_mm' => $settings['label_width_mm'],
            'height_mm' => $settings['label_height_mm'],
            'font_size' => 9,
        ];

        return [
            'type' => self::PRESCRIPTION_LABEL,
            'type_label' => $this->typeLabel(self::PRESCRIPTION_LABEL),
            'kind' => 'label',
            'number' => $prescription->prescription_number,
            'title' => 'Label Resep',
            'auditable' => $prescription,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => 'label',
            'copy_count' => 1,
            'header' => $this->header($settings, $prescription->branch?->name, $prescription->branch?->address, $prescription->branch?->phone),
            'meta' => [
                ['label' => 'Pasien', 'value' => $prescription->patient?->name ?? '-'],
                ['label' => 'Dokter', 'value' => $prescription->doctor?->name ?? '-'],
                ['label' => 'No. Resep', 'value' => $prescription->prescription_number],
                ['label' => 'Tanggal', 'value' => date_id($prescription->prescription_date)],
            ],
            'items' => $prescription->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->quantity, 2),
                'unit' => $item->medicine?->unit?->symbol ?? 'Unit',
                'price' => '-',
                'discount' => '-',
                'tax' => '-',
                'subtotal' => '-',
                'dose' => $item->dose ?: '-',
                'usage_rule' => $item->usage_rule ?: '-',
                'duration' => $item->duration ?: '-',
                'doctor' => $prescription->doctor?->name ?? '-',
                'prescription_number' => $prescription->prescription_number,
                'date' => date_id($prescription->prescription_date),
                'patient' => $prescription->patient?->name ?? '-',
            ])->values()->all(),
            'totals' => [],
            'payments' => [],
            'qr' => $this->documentQr(self::PRESCRIPTION_LABEL, $prescription->id),
            'barcode' => [
                'value' => $prescription->prescription_number,
                'svg' => $this->code39Svg($prescription->prescription_number),
            ],
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions(self::PRESCRIPTION_LABEL, $prescription->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function stockOpnameDocument(int $id, array $options): array
    {
        $opname = StockOpname::query()
            ->with(['branch', 'creator', 'items.medicine'])
            ->findOrFail($id);
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? null, $settings);

        return [
            'type' => self::STOCK_OPNAME,
            'type_label' => $this->typeLabel(self::STOCK_OPNAME),
            'kind' => 'receipt',
            'number' => $opname->opname_number,
            'title' => 'Stock Opname',
            'auditable' => $opname,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => $settings['copy_count'],
            'header' => $this->header($settings, $opname->branch?->name, $opname->branch?->address, $opname->branch?->phone),
            'meta' => [
                ['label' => 'Nomor Opname', 'value' => $opname->opname_number],
                ['label' => 'Tanggal', 'value' => date_id($opname->opname_date)],
                ['label' => 'Cabang', 'value' => $opname->branch?->name ?? '-'],
                ['label' => 'Status', 'value' => $opname->status->label()],
                ['label' => 'Petugas', 'value' => $opname->creator?->name ?? '-'],
            ],
            'items' => $opname->items->map(fn ($item): array => [
                'name' => $item->medicine?->name ?? '-',
                'quantity' => number($item->counted_quantity, 2),
                'unit' => 'Hitung',
                'batch' => $item->batch_number ?? '-',
                'expired' => date_id($item->expired_at),
                'price' => 'Sistem '.number($item->system_quantity, 2),
                'discount' => '-',
                'tax' => '-',
                'subtotal' => 'Selisih '.number($item->difference_quantity, 2),
                'notes' => $item->notes,
            ])->values()->all(),
            'totals' => [
                ['label' => 'Total Item', 'value' => number($opname->items->count(), 0)],
                ['label' => 'Total Selisih', 'value' => number($opname->items->sum(fn ($item): float => (float) $item->difference_quantity), 2), 'strong' => true],
            ],
            'payments' => [['method' => 'Stock Opname', 'amount' => number($opname->items->count(), 0).' item', 'reference' => $opname->opname_number]],
            'qr' => $this->documentQr(self::STOCK_OPNAME, $opname->id),
            'barcode' => $this->documentBarcode($opname->opname_number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions(self::STOCK_OPNAME, $opname->id),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function reportSummaryDocument(string $id, array $options): array
    {
        $settings = $this->settings();
        $template = $this->template($options['template'] ?? 'a4', $settings);
        $number = 'REPORT-'.strtoupper($id ?: now()->format('Ymd'));

        return [
            'type' => self::REPORT_SUMMARY,
            'type_label' => $this->typeLabel(self::REPORT_SUMMARY),
            'kind' => 'receipt',
            'number' => $number,
            'title' => 'Laporan',
            'auditable' => null,
            'settings' => $settings,
            'template' => $template,
            'paper_size' => $template['paper_size'],
            'copy_count' => 1,
            'header' => $this->header($settings, null, null, null),
            'meta' => [
                ['label' => 'Nomor Laporan', 'value' => $number],
                ['label' => 'Dicetak', 'value' => datetime_id(now())],
                ['label' => 'Periode', 'value' => $id ?: now()->toDateString()],
            ],
            'items' => [[
                'name' => 'Ringkasan Laporan',
                'quantity' => '1',
                'unit' => 'Dokumen',
                'batch' => '-',
                'expired' => '-',
                'price' => '-',
                'discount' => '-',
                'tax' => '-',
                'subtotal' => '-',
                'notes' => 'Konten laporan detail dapat menggunakan ReceiptService::document untuk menjaga template print tetap konsisten.',
            ]],
            'totals' => [['label' => 'Status', 'value' => 'Siap Cetak', 'strong' => true]],
            'payments' => [['method' => 'Laporan', 'amount' => '-', 'reference' => $number]],
            'qr' => $this->documentQr(self::REPORT_SUMMARY, $id),
            'barcode' => $this->documentBarcode($number),
            'footer_lines' => $this->footerLines($settings),
            'actions' => $this->actions(self::REPORT_SUMMARY, $id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function template(?string $template, array $settings): array
    {
        $templates = $this->templates();
        $key = $template ?: (string) $settings['receipt_template'];

        if (! isset($templates[$key])) {
            $key = 'thermal-80';
        }

        $definition = $templates[$key];
        $definition['key'] = $key;

        if (($settings['paper_size'] ?? null) === '58mm') {
            $definition['paper_size'] = '58mm';
            $definition['width_mm'] = 58;
        } elseif (($settings['paper_size'] ?? null) === 'A4') {
            $definition['paper_size'] = 'A4';
            $definition['width_mm'] = 210;
        }

        return $definition;
    }

    /**
     * @return array<string, mixed>
     */
    private function header(array $settings, ?string $branchName, ?string $branchAddress, ?string $branchPhone): array
    {
        return [
            'logo_url' => $settings['receipt_logo_url'],
            'title' => $settings['pharmacy_name'] ?: $settings['company_name'],
            'subtitle' => $branchName,
            'lines' => array_values(array_filter([
                $settings['receipt_header'],
                $branchAddress ?: $settings['company_address'],
                $branchPhone ?: $settings['company_phone'],
                $settings['company_email'],
                $settings['company_tax_number'] ? 'NPWP '.$settings['company_tax_number'] : null,
            ], fn ($line): bool => filled($line))),
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function paymentRows(Sale $sale): array
    {
        if ($sale->payments->isEmpty()) {
            return [[
                'method' => $sale->payment_method->label(),
                'amount' => currency($sale->paid_amount),
                'reference' => null,
            ]];
        }

        return $sale->payments->map(fn ($payment): array => [
            'method' => $payment->payment_method->label(),
            'amount' => currency($payment->amount),
            'reference' => $payment->reference_number,
        ])->values()->all();
    }

    /**
     * @return array<string, string>
     */
    private function documentQr(string $type, int|string $id): array
    {
        $url = route('prints.preview', ['type' => $type, 'id' => $id]);
        $svg = $this->qrSvg($url);

        return [
            'payload' => $url,
            'svg' => $svg,
            'image_data_uri' => $this->qrPngDataUri($url),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function documentBarcode(string $value): array
    {
        return [
            'value' => $value,
            'svg' => $this->code39Svg($value),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function actions(string $type, int|string $id): array
    {
        return [
            'preview_url' => route('prints.preview', ['type' => $type, 'id' => $id]),
            'pdf_url' => route('prints.pdf', ['type' => $type, 'id' => $id]),
            'excel_url' => route('prints.excel', ['type' => $type, 'id' => $id]),
            'activity_url' => route('prints.activity', ['type' => $type, 'id' => $id]),
            'network_url' => route('prints.network', ['type' => $type, 'id' => $id]),
            'reprint_url' => route('prints.reprint', ['type' => $type, 'id' => $id]),
            'status_url' => route('prints.status'),
        ];
    }

    private function normalizePrinterDriver(string $printer): string
    {
        $printer = str($printer)->lower()->replace([' ', '-'], '_')->toString();

        return match ($printer) {
            'network', 'network_printer', 'lan', 'ethernet' => 'network',
            'thermal_58', '58mm' => 'thermal_58',
            'thermal_80', '80mm' => 'thermal_80',
            'a4', 'printer_a4' => 'a4',
            'pdf' => 'pdf',
            default => 'browser',
        };
    }

    /**
     * @return array{host: string, port: int}|null
     */
    private function networkTarget(string $value): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (str_contains($value, '://')) {
            $parts = parse_url($value);
            $host = $parts['host'] ?? null;
            $port = (int) ($parts['port'] ?? 9100);
        } else {
            [$host, $port] = array_pad(explode(':', $value, 2), 2, 9100);
            $port = (int) $port;
        }

        $host = trim((string) $host);
        if ($host === '') {
            return null;
        }

        return [
            'host' => $host,
            'port' => $port > 0 ? $port : 9100,
        ];
    }

    private function networkErrorMessage(int $errno, string $errstr): string
    {
        $error = str($errstr)->lower()->toString();

        if ($errno === 111 || str_contains($error, 'refused')) {
            return 'Printer offline atau koneksi ditolak.';
        }

        if ($errno === 110 || str_contains($error, 'timed out') || str_contains($error, 'timeout')) {
            return 'Timeout saat menghubungkan printer.';
        }

        if ($errno === 13 || str_contains($error, 'permission')) {
            return 'Hak akses printer ditolak.';
        }

        if (str_contains($error, 'getaddrinfo') || str_contains($error, 'name') || str_contains($error, 'host')) {
            return 'Printer tidak ditemukan.';
        }

        return $errstr !== '' ? $errstr : 'Koneksi printer terputus.';
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function networkPrintPayload(array $document): string
    {
        $lines = $this->plainTextLines($document);
        $payload = "\x1B@";
        $payload .= implode("\n", $lines);
        $payload .= "\n\n\n\x1DVA\x00";

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<int, string>
     */
    private function plainTextLines(array $document): array
    {
        $lines = [];
        $width = ((float) ($document['template']['width_mm'] ?? 80)) <= 58 ? 32 : 42;
        $copyCount = max(1, (int) ($document['copy_count'] ?? 1));

        for ($copy = 1; $copy <= $copyCount; $copy++) {
            if ($copy > 1) {
                $lines[] = '';
                $lines[] = str_repeat('=', $width);
            }

            $lines[] = $document['header']['title'] ?? $document['title'];
            foreach (($document['header']['lines'] ?? []) as $line) {
                $lines[] = $line;
            }
            $lines[] = str_repeat('-', $width);

            foreach (($document['meta'] ?? []) as $row) {
                $lines[] = $this->plainTextPair($row['label'] ?? '', $row['value'] ?? '', $width);
            }
            $lines[] = str_repeat('-', $width);

            foreach (($document['items'] ?? []) as $item) {
                $lines[] = $this->plainTextWrap((string) ($item['name'] ?? '-'), $width);
                $lines[] = trim(($item['quantity'] ?? '').' '.($item['unit'] ?? '').' x '.($item['price'] ?? ''));
                $lines[] = $this->plainTextPair('Subtotal', (string) ($item['subtotal'] ?? '-'), $width);
                if (! empty($item['notes'])) {
                    $lines[] = $this->plainTextWrap((string) $item['notes'], $width);
                }
            }

            foreach (($document['exchange_items'] ?? []) as $item) {
                $lines[] = $this->plainTextWrap('Exchange: '.(string) ($item['name'] ?? '-'), $width);
                $lines[] = trim(($item['quantity'] ?? '').' '.($item['unit'] ?? '').' x '.($item['price'] ?? ''));
                $lines[] = $this->plainTextPair('Subtotal', (string) ($item['subtotal'] ?? '-'), $width);
            }

            if (($document['kind'] ?? 'receipt') !== 'label') {
                $lines[] = str_repeat('-', $width);
                foreach (($document['totals'] ?? []) as $row) {
                    $lines[] = $this->plainTextPair($row['label'] ?? '', $row['value'] ?? '', $width);
                }
                foreach (($document['approval_rows'] ?? []) as $row) {
                    $lines[] = $this->plainTextPair($row['label'] ?? '', $row['value'] ?? '', $width);
                }
                foreach (($document['inspection_rows'] ?? []) as $row) {
                    $lines[] = $this->plainTextPair($row['label'] ?? '', $row['value'] ?? '', $width);
                }
                foreach (($document['signatures'] ?? []) as $signature) {
                    $lines[] = $this->plainTextPair($signature['role'] ?? 'Signature', $signature['name'] ?? '-', $width);
                }
                $lines[] = str_repeat('-', $width);
                $lines[] = 'Pembayaran';
                foreach (($document['payments'] ?? []) as $payment) {
                    $label = trim(($payment['method'] ?? '').(($payment['reference'] ?? null) ? ' / '.$payment['reference'] : ''));
                    $lines[] = $this->plainTextPair($label, (string) ($payment['amount'] ?? '-'), $width);
                }
            }

            foreach (($document['footer_lines'] ?? []) as $line) {
                $lines[] = $line;
            }
        }

        return array_values(array_filter($lines, fn (string $line): bool => trim($line) !== ''));
    }

    private function plainTextPair(string $left, string $right, int $width): string
    {
        $left = Str::ascii($left);
        $right = Str::ascii($right);
        $space = max(1, $width - strlen($left) - strlen($right));

        return substr($left, 0, max(1, $width - strlen($right) - 1)).str_repeat(' ', $space).$right;
    }

    private function plainTextWrap(string $value, int $width): string
    {
        return wordwrap(Str::ascii($value), $width, "\n", true);
    }

    /**
     * @return array<int, string>
     */
    private function footerLines(array $settings): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) ($settings['receipt_footer'] ?? '')))
            ->map(fn (string $line): string => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    private function publicUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    private function boolValue(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function typeLabel(string $type): string
    {
        return [
            self::SALES_RECEIPT => 'Struk Penjualan',
            self::SALES_INVOICE => 'Invoice Penjualan',
            self::PURCHASE_ORDER => 'Purchase Order',
            self::PURCHASE_RECEIPT => 'Pembelian',
            self::RETURN_RECEIPT => 'Retur',
            self::CUSTOMER_RETURN_NOTE => 'Customer Return Note',
            self::EXCHANGE_SETTLEMENT_NOTE => 'Exchange Settlement Note',
            self::CASH_SESSION => 'Kas Harian',
            'cash.in' => 'Kas Masuk',
            'cash.out' => 'Kas Keluar',
            self::PRESCRIPTION_RECEIPT => 'Resep',
            self::PRESCRIPTION_LABEL => 'Label Resep',
            'medical-records.summary' => 'Rekam Medis',
            self::REPORT_SUMMARY => 'Laporan',
            self::STOCK_OPNAME => 'Stock Opname',
        ][$type] ?? Str::headline(str_replace('.', ' ', $type));
    }

    private function exchangeDifferenceTypeLabel(?string $type): string
    {
        return match ($type) {
            'MORE_EXPENSIVE' => 'Lebih Mahal',
            'CHEAPER' => 'Lebih Murah',
            'EQUAL' => 'Seimbang',
            default => '-',
        };
    }

    private function customerReturnSettlementTypeLabel(?string $type): string
    {
        return match ($type) {
            'MORE_EXPENSIVE' => 'Customer Paid Difference',
            'CHEAPER' => 'Refund Difference',
            'EQUAL' => 'Balanced Exchange',
            default => 'Return Only',
        };
    }

    private function exchangeSettlementStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Perhitungan',
            'balanced' => 'Seimbang',
            'additional_payment_required' => 'Pembayaran Tambahan Tercatat',
            'refund_difference' => 'Selisih Refund Tercatat (Belum Dibayar)',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => '-',
        };
    }

    private function inspectionResultLabel(?string $result): string
    {
        return match ($result) {
            'LAYAK_JUAL' => 'Layak Jual',
            'KARANTINA' => 'Karantina',
            'MUSNAH' => 'Musnah',
            default => '-',
        };
    }

    private function dispositionLabel(?string $disposition): string
    {
        return match ($disposition) {
            'returned_to_stock' => 'Returned to Stock',
            'quarantined' => 'Karantina',
            'destroyed' => 'Musnah',
            default => '-',
        };
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function dispositionSummaryLabel(array $summary): string
    {
        if ($summary === []) {
            return '-';
        }

        return collect([
            'Layak Jual' => $summary['layak_jual'] ?? null,
            'Karantina' => $summary['karantina'] ?? null,
            'Musnah' => $summary['musnah'] ?? null,
        ])
            ->filter(fn ($value): bool => $value !== null)
            ->map(fn ($value, string $label): string => $label.' '.number($value, 2))
            ->implode(', ') ?: '-';
    }

    private function qrSvg(string $payload): string
    {
        try {
            $result = (new SvgWriter)->write($this->qrCode($payload), null, null, [
                SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true,
                SvgWriter::WRITER_OPTION_EXCLUDE_SVG_WIDTH_AND_HEIGHT => true,
            ]);

            return str_replace(
                '<svg ',
                '<svg role="img" aria-label="QR invoice" data-payload="'.e($payload).'" ',
                $result->getString()
            );
        } catch (\Throwable) {
            return '<svg viewBox="0 0 180 180" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="QR invoice"><rect width="180" height="180" fill="#fff"/><text x="90" y="92" text-anchor="middle" font-size="10">QR</text></svg>';
        }
    }

    private function qrPngDataUri(string $payload): string
    {
        try {
            return (new PngWriter)->write($this->qrCode($payload))->getDataUri();
        } catch (\Throwable) {
            return 'data:image/svg+xml;base64,'.base64_encode($this->qrSvg($payload));
        }
    }

    private function qrCode(string $payload): QrCode
    {
        return new QrCode(
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 180,
            margin: 8,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255)
        );
    }

    private function code39Svg(string $value): string
    {
        try {
            $barcode = (new TypeCode128)->getBarcode($value);
            $renderer = new SvgRenderer;
            $renderer->setSvgType(SvgRenderer::TYPE_SVG_INLINE);

            return '<div role="img" aria-label="Barcode faktur">'.$renderer->render($barcode, 220, 40).'<div style="font-size:8px;text-align:center;margin-top:2px">'.e($value).'</div></div>';
        } catch (\Throwable) {
            return '<svg viewBox="0 0 220 44" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Barcode faktur"><rect width="220" height="44" fill="#fff"/><text x="110" y="24" text-anchor="middle" font-size="9">'.e($value).'</text></svg>';
        }
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function standaloneReceiptHtml(array $document): string
    {
        return '<!DOCTYPE html><html lang="'.e(str_replace('_', '-', app()->getLocale())).'"><head><meta charset="utf-8"><title>'
            .e($document['title'].' '.$document['number'])
            .'</title><base href="'.e(url('/')).'/"></head><body class="receipt-pdf-body">'.$this->receiptHtml($document).'</body></html>';
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<int, float>|string
     */
    private function pdfPaper(array $document): array|string
    {
        $layout = $document['print_layout'] ?? null;

        if ($document['kind'] === 'label') {
            $settings = $document['settings'];

            return [
                0,
                0,
                $this->pointsFromMm((float) $settings['label_width_mm']),
                $this->pointsFromMm((float) $settings['label_height_mm']),
            ];
        }

        $template = $document['template'];
        if (($template['paper_size'] ?? null) === 'A4') {
            return 'a4';
        }

        return [
            0,
            0,
            $this->pointsFromMm((float) ($layout['width_mm'] ?? $template['width_mm'])),
            $this->pointsFromMm((float) ($layout['height_mm'] ?? $this->thermalPdfHeightMm($document))),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function thermalPdfHeightMm(array $document): float
    {
        $width = (float) ($document['template']['width_mm'] ?? 80);
        $margin = max(0.0, (float) ($document['settings']['margin_mm'] ?? 4));
        $charsPerLine = match (true) {
            $width <= 58 => 24,
            $width >= 200 => 92,
            default => 38,
        };
        $lineHeight = match (true) {
            $width <= 58 => 3.7,
            $width >= 200 => 4.2,
            default => 3.95,
        };
        $lineCount = 22;

        $lineCount += count($document['meta'] ?? []);
        $lineCount += count($document['totals'] ?? []) + count($document['payments'] ?? []) + count($document['footer_lines'] ?? []);

        foreach (($document['items'] ?? []) as $item) {
            $lineCount += 3;
            $lineCount += max(1, (int) ceil(mb_strlen((string) ($item['name'] ?? '')) / $charsPerLine));

            if (! empty($item['notes'])) {
                $lineCount += max(1, (int) ceil(mb_strlen((string) $item['notes']) / $charsPerLine));
            }
        }

        $base = (2 * $margin) + 14.0 + ($lineCount * $lineHeight);

        if ($document['settings']['show_qr'] ?? false) {
            $base += match (true) {
                $width <= 58 => 25.0,
                $width >= 200 => 30.0,
                default => 28.0,
            };
        }

        $base *= max(1, (int) ($document['copy_count'] ?? 1));

        // Dompdf keeps the QR footer intact, so account for section/divider spacing
        // that is not represented by wrapped text lines on continuous paper.
        return max($width <= 58 ? 128.0 : 148.0, min(6000.0, $base + 64.0));
    }

    private function pointsFromMm(float $millimeters): float
    {
        return $millimeters * 72 / 25.4;
    }
}
