<?php

namespace App\Services\Master;

use App\Enums\CreditNoteStatus;
use App\Enums\MedicineStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Models\CreditNote;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Services\Foundation\InventoryEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

class ProcurementDashboardService
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly SupplierService $supplierService,
        private readonly InventoryEngine $inventoryEngine
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(array $filters = []): array
    {
        $context = $this->context($filters);
        $from = $context['from_date'];
        $to = $context['to_date'];
        $branchId = $context['branch_id'];
        $today = CarbonImmutable::today();
        $monthFrom = $today->startOfMonth();
        $monthTo = $today->endOfMonth();
        $previousMonthFrom = $monthFrom->subMonthNoOverflow()->startOfMonth();
        $previousMonthTo = $monthFrom->subMonthNoOverflow()->endOfMonth();

        $moduleHealth = $this->moduleHealth($branchId, $from, $to);
        $aging = $this->invoiceAging($branchId, $today);
        $outstanding = $this->outstandingSummary($branchId, $today, $aging);
        $stock = $this->stockHealth($branchId);
        $month = $this->monthSummary($branchId, $monthFrom, $monthTo, $outstanding);
        $comparison = $this->monthComparison($branchId, $monthFrom, $monthTo, $previousMonthFrom, $previousMonthTo);

        return [
            'meta' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'period' => $context['period'],
                'branch_id' => $branchId,
                'branch_name' => $filters['branch_name'] ?? null,
                'generated_at' => now()->toIso8601String(),
                'is_read_only' => true,
            ],
            'executive' => $this->executiveSummary($branchId, $from, $to, $today, $month),
            'today' => $this->todaySummary($branchId, $today),
            'month' => $month,
            'pipeline' => $this->pipeline($branchId, $from, $to),
            'modules' => $moduleHealth,
            'outstanding' => $outstanding,
            'payment_health' => $this->paymentHealth($branchId, $today),
            'invoice_aging' => $aging,
            'supplier_performance' => $this->supplierPerformance($branchId, $from, $to),
            'top_products' => $this->topProducts($branchId, $from, $to),
            'trend' => $this->trend($branchId, $from, $to, $context['period']),
            'stock' => $stock,
            'insights' => $this->insights($comparison, $outstanding),
            'recommendations' => $this->recommendations($moduleHealth, $outstanding, $stock),
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    public function exportRows(array $summary): array
    {
        $rows = [];
        $appendMetrics = function (string $section, array $metrics) use (&$rows): void {
            foreach ($metrics as $metric) {
                $format = (string) ($metric['format'] ?? 'number');
                $rows[] = [
                    $section,
                    $metric['label'] ?? '-',
                    $format === 'money' ? null : ($metric['value'] ?? null),
                    $format === 'money' ? ($metric['value'] ?? null) : null,
                    $metric['caption'] ?? null,
                ];
            }
        };

        $appendMetrics('Ringkasan Eksekutif', $summary['executive'] ?? []);
        $appendMetrics('Hari Ini', $summary['today'] ?? []);
        $appendMetrics('Bulan Ini', $summary['month'] ?? []);
        $appendMetrics('Belum Selesai', $summary['outstanding'] ?? []);
        $appendMetrics('Kesehatan Pembayaran', $summary['payment_health'] ?? []);
        $appendMetrics('Umur Faktur', $summary['invoice_aging'] ?? []);

        foreach ($summary['modules'] ?? [] as $module) {
            $appendMetrics((string) ($module['label'] ?? 'Status Modul'), $module['items'] ?? []);
        }

        foreach ($summary['supplier_performance'] ?? [] as $supplier) {
            $rows[] = [
                'Kinerja Supplier',
                $supplier['supplier_name'] ?? '-',
                $supplier['purchase_count'] ?? 0,
                $supplier['purchase_total'] ?? 0,
                'Waktu tunggu '.($supplier['average_lead_time_label'] ?? '-').'; tepat waktu '.($supplier['on_time_delivery_label'] ?? '-').'; retur '.($supplier['return_rate_label'] ?? '-').'; penilaian '.($supplier['rating_label'] ?? '-'),
            ];
        }

        foreach (['purchased' => 'Produk Paling Banyak Dibeli', 'returned' => 'Produk Paling Sering Diretur', 'stockouts' => 'Produk Paling Sering Habis'] as $key => $section) {
            foreach ($summary['top_products'][$key] ?? [] as $product) {
                $rows[] = [
                    $section,
                    $product['product_name'] ?? '-',
                    $product['quantity'] ?? $product['events'] ?? 0,
                    $product['value'] ?? null,
                    $product['document_count_label'] ?? null,
                ];
            }
        }

        foreach ($summary['stock']['items'] ?? [] as $item) {
            $rows[] = [
                'Low Stock',
                $item['product_name'] ?? '-',
                $item['quantity'] ?? 0,
                null,
                'Minimum '.($item['minimum_stock'] ?? 0).'; maksimum '.($item['maximum_stock'] ?? 0).'; '.$item['status_label'],
            ];
        }

        foreach (['insights' => 'Smart Information', 'recommendations' => 'Rekomendasi Sistem'] as $key => $section) {
            foreach ($summary[$key] ?? [] as $item) {
                $rows[] = [$section, $item['title'] ?? '-', null, null, $item['message'] ?? null];
            }
        }

        return [
            'headers' => ['Bagian', 'Indikator', 'Jumlah', 'Nilai Rupiah', 'Keterangan'],
            'rows' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function documentPayload(array $summary, array $filters): array
    {
        $stableSummary = $summary;
        unset($stableSummary['meta']['generated_at']);
        $branchKey = filled($filters['branch_id'] ?? null) ? 'B'.(int) $filters['branch_id'] : 'ALL';
        $number = 'PROC-DASH-'.str_replace('-', '', (string) $summary['meta']['from']).'-'.str_replace('-', '', (string) $summary['meta']['to']).'-'.$branchKey;

        return [
            'type' => 'reports.procurement-dashboard',
            'type_label' => 'Dashboard Pengadaan',
            'number' => $number,
            'title' => 'Pusat Kendali Pengadaan Enterprise',
            'subtitle' => 'Dashboard Eksekutif dan Inteligensi Bisnis',
            'template' => [
                'key' => 'procurement-dashboard-a4',
                'label' => 'Dashboard Pengadaan A4',
                'paper_size' => 'A4',
            ],
            'data' => $stableSummary,
        ];
    }

    /** @return array{from_date: CarbonImmutable, to_date: CarbonImmutable, branch_id: ?int, period: string} */
    private function context(array $filters): array
    {
        $from = CarbonImmutable::parse($filters['from'] ?? now()->startOfMonth()->toDateString())->startOfDay();
        $to = CarbonImmutable::parse($filters['to'] ?? now()->toDateString())->endOfDay();

        return [
            'from_date' => $from,
            'to_date' => $to,
            'branch_id' => filled($filters['branch_id'] ?? null) ? (int) $filters['branch_id'] : null,
            'period' => in_array($filters['period'] ?? null, ['daily', 'weekly', 'monthly', 'yearly'], true) ? (string) $filters['period'] : 'daily',
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function executiveSummary(?int $branchId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today, array $month): array
    {
        $invoiceBase = $this->branch(SupplierInvoice::query(), $branchId)
            ->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)
            ->where('outstanding_amount', '>', 0);

        return [
            $this->metric('purchase_requests', 'Permintaan Pembelian', $this->periodCount($this->activePurchaseRequests($branchId), 'request_date', $from, $to), 'number', 'Permintaan pada periode aktif', 'blue'),
            $this->metric('purchase_orders', 'Pesanan Pembelian', $this->periodCount($this->activePurchases($branchId), 'purchase_date', $from, $to), 'number', 'Pesanan pada periode aktif', 'indigo'),
            $this->metric('goods_receiving', 'Penerimaan Barang', $this->periodCount($this->branch(GoodsReceipt::query(), $branchId), 'receipt_date', $from, $to), 'number', 'Penerimaan pada periode aktif', 'emerald'),
            $this->metric('supplier_invoices', 'Faktur Supplier', $this->periodCount($this->activeInvoices($branchId), 'invoice_date', $from, $to), 'number', 'Faktur pada periode aktif', 'cyan'),
            $this->metric('supplier_payments', 'Pembayaran Supplier', $this->periodCount($this->activePayments($branchId), 'payment_date', $from, $to), 'number', 'Pembayaran pada periode aktif', 'teal'),
            $this->metric('supplier_returns', 'Retur Supplier', $this->periodCount($this->supplierReturns($branchId), 'return_date', $from, $to), 'number', 'Retur pada periode aktif', 'amber'),
            $this->metric('credit_notes', 'Nota Kredit', $this->periodCount($this->activeCreditNotes($branchId), 'issued_date', $from, $to), 'number', 'Nota Kredit pada periode aktif', 'violet'),
            $this->metric('outstanding_invoice', 'Sisa Faktur', round((float) (clone $invoiceBase)->sum('outstanding_amount'), 2), 'money', 'Saldo faktur berjalan', 'rose'),
            $this->metric('invoice_due', 'Jatuh Tempo 7 Hari', (clone $invoiceBase)->whereDate('due_date', '>=', $today->toDateString())->whereDate('due_date', '<=', $today->addDays(7)->toDateString())->count(), 'number', 'Perlu disiapkan minggu ini', 'amber'),
            $this->metric('invoice_overdue', 'Faktur Lewat Jatuh Tempo', (clone $invoiceBase)->whereDate('due_date', '<', $today->toDateString())->count(), 'number', 'Melewati tanggal jatuh tempo', 'rose'),
            $this->metric('month_payment', 'Pembayaran Bulan Ini', $this->metricValue($month, 'month_payments'), 'money', 'Penyelesaian bulan berjalan', 'emerald'),
            $this->metric('month_purchase', 'Pembelian Bulan Ini', $this->metricValue($month, 'month_purchases'), 'money', 'Nilai PO bulan berjalan', 'blue'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function todaySummary(?int $branchId, CarbonImmutable $today): array
    {
        $from = $today->startOfDay();
        $to = $today->endOfDay();

        return [
            $this->metric('today_pr', 'Permintaan Pembelian', $this->periodCount($this->activePurchaseRequests($branchId), 'request_date', $from, $to), 'number', 'Hari ini', 'blue'),
            $this->metric('today_po', 'Pesanan Pembelian', $this->periodCount($this->activePurchases($branchId), 'purchase_date', $from, $to), 'number', 'Hari ini', 'indigo'),
            $this->metric('today_receive', 'Penerimaan', $this->periodCount($this->branch(GoodsReceipt::query(), $branchId), 'receipt_date', $from, $to), 'number', 'Hari ini', 'emerald'),
            $this->metric('today_invoice', 'Faktur', $this->periodCount($this->activeInvoices($branchId), 'invoice_date', $from, $to), 'number', 'Hari ini', 'cyan'),
            $this->metric('today_payment', 'Pembayaran', $this->periodCount($this->activePayments($branchId), 'payment_date', $from, $to), 'number', 'Hari ini', 'teal'),
            $this->metric('today_return', 'Retur', $this->periodCount($this->supplierReturns($branchId), 'return_date', $from, $to), 'number', 'Hari ini', 'amber'),
            $this->metric('today_credit_note', 'Nota Kredit', $this->periodCount($this->activeCreditNotes($branchId), 'issued_date', $from, $to), 'number', 'Hari ini', 'violet'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function monthSummary(?int $branchId, CarbonImmutable $from, CarbonImmutable $to, array $outstanding): array
    {
        $purchases = $this->periodSum($this->activePurchases($branchId), 'purchase_date', 'grand_total', $from, $to);
        $payments = $this->periodSum(
            $this->branch(SupplierPayment::query(), $branchId)->whereIn('status', [SupplierPaymentStatus::PartiallyPaid->value, SupplierPaymentStatus::Paid->value]),
            'payment_date',
            'amount',
            $from,
            $to
        );
        $returns = $this->periodSum(
            $this->supplierReturns($branchId),
            'return_date',
            'subtotal',
            $from,
            $to
        );
        $creditNotes = $this->periodSum($this->activeCreditNotes($branchId), 'issued_date', 'initial_amount', $from, $to);

        return [
            $this->metric('month_purchases', 'Total Pembelian', $purchases, 'money', 'PO bulan berjalan', 'blue'),
            $this->metric('month_payments', 'Total Pembayaran', $payments, 'money', 'Penyelesaian bulan berjalan', 'emerald'),
            $this->metric('month_outstanding', 'Sisa Tagihan', $this->metricValue($outstanding, 'outstanding_invoice'), 'money', 'Saldo faktur saat ini', 'rose'),
            $this->metric('month_returns', 'Retur Supplier', $returns, 'money', 'Nilai retur bulan berjalan', 'amber'),
            $this->metric('month_credit_notes', 'Nota Kredit', $creditNotes, 'money', 'Nilai awal Nota Kredit bulan berjalan', 'violet'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function pipeline(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $prTotal = $this->periodCount($this->activePurchaseRequests($branchId), 'request_date', $from, $to);
        $prCompleted = $this->period($this->activePurchaseRequests($branchId), 'request_date', $from, $to)->whereNotNull('converted_purchase_order_id')->count();
        $poTotal = $this->periodCount($this->activePurchases($branchId), 'purchase_date', $from, $to);
        $poCompleted = $this->period($this->activePurchases($branchId), 'purchase_date', $from, $to)->whereIn('status', PurchaseStatus::receivedValues())->count();
        $receiptTotal = $this->periodCount($this->branch(GoodsReceipt::query(), $branchId), 'receipt_date', $from, $to);
        $invoiceTotal = $this->periodCount($this->activeInvoices($branchId), 'invoice_date', $from, $to);
        $invoicePaid = $this->period($this->activeInvoices($branchId), 'invoice_date', $from, $to)->where('status', SupplierInvoiceStatus::Paid->value)->count();
        $paymentTotal = $this->periodCount($this->activePayments($branchId), 'payment_date', $from, $to);
        $paymentSettled = $this->period($this->activePayments($branchId), 'payment_date', $from, $to)->whereIn('status', [SupplierPaymentStatus::PartiallyPaid->value, SupplierPaymentStatus::Paid->value])->count();
        $returnTotal = $this->periodCount($this->supplierReturns($branchId), 'return_date', $from, $to);
        $returnCompleted = $this->period($this->supplierReturns($branchId), 'return_date', $from, $to)->where('status', ReturnOrderStatus::Completed->value)->count();
        $creditTotal = $this->periodCount($this->activeCreditNotes($branchId), 'issued_date', $from, $to);
        $creditUsed = $this->period($this->activeCreditNotes($branchId), 'issued_date', $from, $to)->where('status', CreditNoteStatus::Used->value)->count();

        return [
            $this->pipelineStep('Permintaan Pembelian', $prTotal, $prCompleted, 'file-text', 'blue'),
            $this->pipelineStep('Pesanan Pembelian', $poTotal, $poCompleted, 'shopping-cart', 'indigo'),
            $this->pipelineStep('Penerimaan Barang', $receiptTotal, $receiptTotal, 'package', 'emerald'),
            $this->pipelineStep('Faktur Supplier', $invoiceTotal, $invoicePaid, 'receipt', 'cyan'),
            $this->pipelineStep('Pembayaran Supplier', $paymentTotal, $paymentSettled, 'cash', 'teal'),
            $this->pipelineStep('Retur Supplier', $returnTotal, $returnCompleted, 'repeat', 'amber'),
            $this->pipelineStep('Nota Kredit', $creditTotal, $creditUsed, 'file-text', 'violet'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function moduleHealth(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $pr = $this->statusCounts($this->branch(PurchaseRequest::query(), $branchId));
        $po = $this->statusCounts($this->branch(PurchaseOrder::query(), $branchId));
        $invoice = $this->statusCounts($this->branch(SupplierInvoice::query(), $branchId));
        $payment = $this->statusCounts($this->branch(SupplierPayment::query(), $branchId));
        $returns = $this->statusCounts($this->branch(ReturnOrder::query()->where('type', ReturnOrderType::Purchase->value), $branchId));
        $credit = $this->statusCounts($this->branch(CreditNote::query(), $branchId));
        $delivery = $this->reportService->deliveryExceptionSummary($from->toDateString(), $to->toDateString(), $branchId ? (string) $branchId : null);

        return [
            $this->module('Permintaan Pembelian', 'file-text', 'blue', [
                $this->metric('pr_draft', 'Draf', $this->statusValue($pr, PurchaseRequestStatus::Draft->value)),
                $this->metric('pr_waiting', 'Menunggu Persetujuan', $this->statusValue($pr, [PurchaseRequestStatus::Submitted->value, PurchaseRequestStatus::WaitingApproval->value])),
                $this->metric('pr_approved', 'Disetujui', $this->statusValue($pr, PurchaseRequestStatus::Approved->value)),
                $this->metric('pr_unprocessed', 'Belum Diproses', $this->branch(PurchaseRequest::query(), $branchId)->where('status', PurchaseRequestStatus::Approved->value)->whereNull('converted_purchase_order_id')->count()),
                $this->metric('pr_converted', 'Sudah Menjadi PO', $this->branch(PurchaseRequest::query(), $branchId)->whereNotNull('converted_purchase_order_id')->count()),
            ]),
            $this->module('Pesanan Pembelian', 'shopping-cart', 'indigo', [
                $this->metric('po_draft', 'Draf', $this->statusValue($po, PurchaseStatus::Draft->value)),
                $this->metric('po_approved', 'Disetujui', $this->statusValue($po, PurchaseStatus::Approved->value)),
                $this->metric('po_waiting_receive', 'Menunggu Penerimaan', $this->statusValue($po, [PurchaseStatus::Approved->value, PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])),
                $this->metric('po_completed', 'Selesai', $this->statusValue($po, PurchaseStatus::receivedValues())),
            ]),
            $this->module('Penerimaan Barang', 'package', 'emerald', [
                $this->metric('gr_waiting', 'Menunggu', $this->statusValue($po, [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])),
                $this->metric('gr_completed', 'Selesai', (int) $delivery['receipt_count']),
                $this->metric('gr_over', 'Penerimaan Lebih', (int) $delivery['over_delivery_count']),
                $this->metric('gr_under', 'Penerimaan Kurang', (int) $delivery['partial_receive_count']),
            ]),
            $this->module('Faktur Supplier', 'receipt', 'cyan', [
                $this->metric('invoice_draft', 'Draf', $this->statusValue($invoice, SupplierInvoiceStatus::Draft->value)),
                $this->metric('invoice_registered', 'Diregistrasi', $this->statusValue($invoice, SupplierInvoiceStatus::Registered->value)),
                $this->metric('invoice_verified', 'Diverifikasi', $this->statusValue($invoice, SupplierInvoiceStatus::Verified->value)),
                $this->metric('invoice_waiting', 'Menunggu Pembayaran', $this->statusValue($invoice, SupplierInvoiceStatus::AwaitingPayment->value)),
                $this->metric('invoice_partial', 'Dibayar Sebagian', $this->statusValue($invoice, SupplierInvoiceStatus::PartiallyPaid->value)),
                $this->metric('invoice_paid', 'Lunas', $this->statusValue($invoice, SupplierInvoiceStatus::Paid->value)),
                $this->metric('invoice_overdue', 'Jatuh Tempo', $this->branch(SupplierInvoice::query(), $branchId)->where('outstanding_amount', '>', 0)->whereDate('due_date', '<', now()->toDateString())->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)->count()),
            ]),
            $this->module('Pembayaran Supplier', 'cash', 'teal', [
                $this->metric('payment_draft', 'Draf', $this->statusValue($payment, SupplierPaymentStatus::Draft->value)),
                $this->metric('payment_verified', 'Diverifikasi', $this->statusValue($payment, SupplierPaymentStatus::Verified->value)),
                $this->metric('payment_partial', 'Sebagian', $this->statusValue($payment, SupplierPaymentStatus::PartiallyPaid->value)),
                $this->metric('payment_paid', 'Lunas', $this->statusValue($payment, SupplierPaymentStatus::Paid->value)),
            ]),
            $this->module('Retur Supplier', 'repeat', 'amber', [
                $this->metric('return_waiting_approval', 'Menunggu Persetujuan', $this->statusValue($returns, [ReturnOrderStatus::Draft->value, ReturnOrderStatus::Submitted->value, ReturnOrderStatus::WaitingApproval->value, ReturnOrderStatus::WaitingPharmacistApproval->value, ReturnOrderStatus::WaitingOwnerApproval->value])),
                $this->metric('return_shipping', 'Sedang Dikirim', $this->statusValue($returns, [ReturnOrderStatus::WaitingPickup->value, ReturnOrderStatus::Shipping->value, ReturnOrderStatus::SentToSupplier->value])),
                $this->metric('return_waiting_cn', 'Menunggu Nota Kredit', $this->statusValue($returns, [ReturnOrderStatus::ReceivedBySupplier->value, ReturnOrderStatus::WaitingCreditNote->value])),
                $this->metric('return_cn_registered', 'Nota Kredit Terdaftar', $this->statusValue($returns, ReturnOrderStatus::CreditNoteRegistered->value)),
                $this->metric('return_completed', 'Selesai', $this->statusValue($returns, ReturnOrderStatus::Completed->value)),
            ]),
            $this->module('Nota Kredit Supplier', 'file-text', 'violet', [
                $this->metric('cn_outstanding', 'Belum Digunakan', $this->statusValue($credit, [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])),
                $this->metric('cn_used', 'Terpakai', $this->statusValue($credit, CreditNoteStatus::Used->value)),
                $this->metric('cn_expired', 'Kedaluwarsa', $this->statusValue($credit, CreditNoteStatus::Expired->value) + $this->branch(CreditNote::query(), $branchId)->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])->whereDate('expired_at', '<', now()->toDateString())->count()),
            ]),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function outstandingSummary(?int $branchId, CarbonImmutable $today, array $aging): array
    {
        $invoice = $this->branch(SupplierInvoice::query(), $branchId)
            ->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)
            ->where('outstanding_amount', '>', 0);
        $creditBalance = $this->branch(
            CreditNote::query()
                ->leftJoin('credit_note_ledgers', 'credit_note_ledgers.credit_note_id', '=', 'credit_notes.id')
                ->whereIn('credit_notes.status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value]),
            $branchId,
            'credit_notes.branch_id'
        )->selectRaw('COALESCE(SUM(credit_note_ledgers.credit_amount - credit_note_ledgers.debit_amount), 0) balance')->value('balance');

        return [
            $this->metric('outstanding_invoice', 'Sisa Faktur', round((float) (clone $invoice)->sum('outstanding_amount'), 2), 'money', 'Saldo tagihan supplier saat ini', 'rose'),
            $this->metric('outstanding_credit_note', 'Sisa Nota Kredit', round((float) $creditBalance, 2), 'money', 'Saldo Nota Kredit aktif', 'violet'),
            $this->metric('invoice_due_today', 'Faktur Jatuh Tempo Hari Ini', (clone $invoice)->whereDate('due_date', $today->toDateString())->count(), 'number', 'Jatuh tempo hari ini', 'amber'),
            $this->metric('invoice_due_7', 'Faktur Jatuh Tempo 7 Hari', (clone $invoice)->whereDate('due_date', '>', $today->toDateString())->whereDate('due_date', '<=', $today->addDays(7)->toDateString())->count(), 'number', 'Jatuh tempo tujuh hari ke depan', 'yellow'),
            $this->metric('invoice_overdue', 'Faktur Lewat Jatuh Tempo', collect($aging)->whereIn('key', ['aging_1_7', 'aging_8_30', 'aging_over_30'])->sum('value'), 'number', 'Perlu tindak lanjut', 'rose'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function paymentHealth(?int $branchId, CarbonImmutable $today): array
    {
        $invoice = $this->branch(SupplierInvoice::query(), $branchId);

        return [
            $this->metric('health_paid', 'Lunas', (clone $invoice)->where('status', SupplierInvoiceStatus::Paid->value)->count(), 'number', 'Faktur selesai', 'emerald'),
            $this->metric('health_partial', 'Dibayar Sebagian', (clone $invoice)->where('status', SupplierInvoiceStatus::PartiallyPaid->value)->count(), 'number', 'Sebagian dibayar', 'amber'),
            $this->metric('health_outstanding', 'Masih Terutang', (clone $invoice)->where('outstanding_amount', '>', 0)->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)->count(), 'number', 'Masih memiliki saldo', 'blue'),
            $this->metric('health_overdue', 'Lewat Jatuh Tempo', (clone $invoice)->where('outstanding_amount', '>', 0)->whereDate('due_date', '<', $today->toDateString())->where('status', '!=', SupplierInvoiceStatus::Cancelled->value)->count(), 'number', 'Melewati jatuh tempo', 'rose'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function invoiceAging(?int $branchId, CarbonImmutable $today): array
    {
        $base = $this->branch(SupplierInvoice::query(), $branchId)
            ->where('outstanding_amount', '>', 0)
            ->where('status', '!=', SupplierInvoiceStatus::Cancelled->value);

        return [
            $this->agingMetric('aging_not_due', 'Belum Jatuh Tempo', (clone $base)->whereDate('due_date', '>=', $today->toDateString())),
            $this->agingMetric('aging_1_7', '1-7 Hari', (clone $base)->whereDate('due_date', '>=', $today->subDays(7)->toDateString())->whereDate('due_date', '<', $today->toDateString())),
            $this->agingMetric('aging_8_30', '8-30 Hari', (clone $base)->whereDate('due_date', '>=', $today->subDays(30)->toDateString())->whereDate('due_date', '<', $today->subDays(7)->toDateString())),
            $this->agingMetric('aging_over_30', '>30 Hari', (clone $base)->whereDate('due_date', '<', $today->subDays(30)->toDateString())),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function supplierPerformance(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $top = $this->period(
            $this->branch(PurchaseOrder::query(), $branchId, 'purchase_orders.branch_id')->where('purchase_orders.status', '!=', PurchaseStatus::Cancelled->value),
            'purchase_orders.purchase_date',
            $from,
            $to
        )
            ->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')
            ->selectRaw('purchase_orders.supplier_id, suppliers.name supplier_name, COUNT(purchase_orders.id) purchase_count, COALESCE(SUM(purchase_orders.grand_total), 0) purchase_total')
            ->groupBy('purchase_orders.supplier_id', 'suppliers.name')
            ->orderByDesc('purchase_total')
            ->limit(5)
            ->get();
        $supplierIds = $top->pluck('supplier_id')->map(fn ($id): int => (int) $id)->all();

        if ($supplierIds === []) {
            return [];
        }

        $suppliers = Supplier::query()->whereIn('id', $supplierIds)->get()->sortBy(fn (Supplier $supplier): int => array_search($supplier->id, $supplierIds, true))->values();
        $snapshots = $this->supplierService->procurementSnapshots($suppliers);
        $onTime = $this->onTimeDelivery($supplierIds, $branchId, $from, $to);

        return $top->map(function (mixed $row) use ($snapshots, $onTime): array {
            $supplierId = (int) $row->supplier_id;
            $snapshot = $snapshots[$supplierId] ?? [];
            $onTimeValue = $onTime[$supplierId] ?? null;

            return [
                'supplier_id' => $supplierId,
                'supplier_name' => (string) $row->supplier_name,
                'purchase_count' => (int) $row->purchase_count,
                'purchase_total' => round((float) $row->purchase_total, 2),
                'average_lead_time_days' => (float) ($snapshot['average_lead_time_days'] ?? 0),
                'average_lead_time_label' => $snapshot['average_lead_time_label'] ?? '-',
                'on_time_delivery' => $onTimeValue,
                'on_time_delivery_label' => $onTimeValue === null ? '-' : number($onTimeValue, 2).'%',
                'supplier_returns' => (int) ($snapshot['supplier_returns'] ?? 0),
                'return_rate' => (float) ($snapshot['return_rate'] ?? 0),
                'return_rate_label' => $snapshot['return_rate_label'] ?? '-',
                'rating' => (float) ($snapshot['rating'] ?? 0),
                'rating_label' => $snapshot['rating_label'] ?? '-',
                'performance_label' => $snapshot['performance_label'] ?? '-',
            ];
        })->all();
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function topProducts(?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $purchased = PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->join('medicines', 'medicines.id', '=', 'purchase_order_items.medicine_id')
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('medicines.deleted_at')
            ->where('purchase_orders.status', '!=', PurchaseStatus::Cancelled->value)
            ->whereDate('purchase_orders.purchase_date', '>=', $from->toDateString())
            ->whereDate('purchase_orders.purchase_date', '<=', $to->toDateString())
            ->when($branchId, fn ($query) => $query->where('purchase_orders.branch_id', $branchId))
            ->selectRaw('purchase_order_items.medicine_id, medicines.name product_name, COUNT(DISTINCT purchase_orders.id) document_count, COALESCE(SUM(purchase_order_items.base_quantity), 0) quantity, COALESCE(SUM(purchase_order_items.line_total), 0) value')
            ->groupBy('purchase_order_items.medicine_id', 'medicines.name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn (mixed $row): array => [
                'product_name' => (string) $row->product_name,
                'quantity' => round((float) $row->quantity, 2),
                'value' => round((float) $row->value, 2),
                'document_count' => (int) $row->document_count,
                'document_count_label' => (int) $row->document_count.' PO',
            ])->all();

        $returned = ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->join('medicines', 'medicines.id', '=', 'return_order_items.medicine_id')
            ->whereNull('return_orders.deleted_at')
            ->whereNull('medicines.deleted_at')
            ->where('return_orders.type', ReturnOrderType::Purchase->value)
            ->whereNotIn('return_orders.status', [ReturnOrderStatus::Cancelled->value, ReturnOrderStatus::Rejected->value])
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when($branchId, fn ($query) => $query->where('return_orders.branch_id', $branchId))
            ->selectRaw('return_order_items.medicine_id, medicines.name product_name, COUNT(DISTINCT return_orders.id) document_count, COALESCE(SUM(return_order_items.base_quantity), 0) quantity, COALESCE(SUM(return_order_items.line_total), 0) value')
            ->groupBy('return_order_items.medicine_id', 'medicines.name')
            ->orderByDesc('quantity')
            ->limit(8)
            ->get()
            ->map(fn (mixed $row): array => [
                'product_name' => (string) $row->product_name,
                'quantity' => round((float) $row->quantity, 2),
                'value' => round((float) $row->value, 2),
                'document_count' => (int) $row->document_count,
                'document_count_label' => (int) $row->document_count.' retur',
            ])->all();

        $stockouts = StockMovement::query()
            ->join('medicines', 'medicines.id', '=', 'stock_movements.medicine_id')
            ->whereNull('medicines.deleted_at')
            ->where('stock_movements.quantity_before', '>', 0)
            ->where('stock_movements.quantity_after', '<=', 0)
            ->whereDate('stock_movements.movement_at', '>=', $from->toDateString())
            ->whereDate('stock_movements.movement_at', '<=', $to->toDateString())
            ->when($branchId, fn ($query) => $query->where('stock_movements.branch_id', $branchId))
            ->selectRaw('stock_movements.medicine_id, medicines.name product_name, COUNT(stock_movements.id) events')
            ->groupBy('stock_movements.medicine_id', 'medicines.name')
            ->orderByDesc('events')
            ->limit(8)
            ->get()
            ->map(fn (mixed $row): array => [
                'product_name' => (string) $row->product_name,
                'events' => (int) $row->events,
                'document_count_label' => (int) $row->events.' kejadian',
            ])->all();

        return compact('purchased', 'returned', 'stockouts');
    }

    /** @return array<string, mixed> */
    private function trend(?int $branchId, CarbonImmutable $from, CarbonImmutable $to, string $period): array
    {
        $buckets = $this->trendBuckets($from, $to, $period);
        $series = [
            $this->trendSeries('Permintaan Pembelian', $this->dailyCounts($this->activePurchaseRequests($branchId), 'request_date', $from, $to), $buckets, $period, '#2563eb'),
            $this->trendSeries('Pesanan Pembelian', $this->dailyCounts($this->activePurchases($branchId), 'purchase_date', $from, $to), $buckets, $period, '#4f46e5'),
            $this->trendSeries('Penerimaan', $this->dailyCounts($this->branch(GoodsReceipt::query(), $branchId), 'receipt_date', $from, $to), $buckets, $period, '#059669'),
            $this->trendSeries('Faktur', $this->dailyCounts($this->activeInvoices($branchId), 'invoice_date', $from, $to), $buckets, $period, '#0891b2'),
            $this->trendSeries('Pembayaran', $this->dailyCounts($this->activePayments($branchId), 'payment_date', $from, $to), $buckets, $period, '#0f766e'),
            $this->trendSeries('Retur', $this->dailyCounts($this->supplierReturns($branchId), 'return_date', $from, $to), $buckets, $period, '#d97706'),
            $this->trendSeries('Nota Kredit', $this->dailyCounts($this->activeCreditNotes($branchId), 'issued_date', $from, $to), $buckets, $period, '#7c3aed'),
        ];

        return [
            'period' => $period,
            'labels' => array_values($buckets),
            'series' => $series,
        ];
    }

    /** @return array<string, mixed> */
    private function stockHealth(?int $branchId): array
    {
        $quarantineWarehouseIds = $this->inventoryEngine->quarantineWarehouseIds();

        $rows = Medicine::query()
            ->leftJoin('medicine_stocks', function (JoinClause $join) use ($branchId, $quarantineWarehouseIds): void {
                $join->on('medicine_stocks.medicine_id', '=', 'medicines.id');
                if ($branchId) {
                    $join->where('medicine_stocks.branch_id', $branchId);
                }
                if ($quarantineWarehouseIds !== []) {
                    $join->where(function (JoinClause $scope) use ($quarantineWarehouseIds): void {
                        $scope->whereNull('medicine_stocks.warehouse_id')
                            ->orWhereNotIn('medicine_stocks.warehouse_id', $quarantineWarehouseIds);
                    });
                }
            })
            ->where('medicines.status', MedicineStatus::Active->value)
            ->selectRaw(
                'medicines.id, medicines.code, medicines.name, medicines.minimum_stock, medicines.maximum_stock, COALESCE(SUM(CASE WHEN medicines.uses_expiry = 0 OR medicine_stocks.expired_at >= ? THEN medicine_stocks.quantity ELSE 0 END), 0) quantity',
                [now()->toDateString()]
            )
            ->groupBy('medicines.id', 'medicines.code', 'medicines.name', 'medicines.minimum_stock', 'medicines.maximum_stock')
            ->get()
            ->map(function (mixed $row): array {
                $quantity = round((float) $row->quantity, 2);
                $minimum = (float) $row->minimum_stock;
                $maximum = (float) $row->maximum_stock;
                $status = match (true) {
                    $quantity <= 0 => ['out', 'Habis'],
                    $quantity <= $minimum => ['minimum', 'Minimum Stok'],
                    $maximum > 0 && $quantity > $maximum => ['over', 'Overstock'],
                    default => ['normal', 'Normal'],
                };

                return [
                    'medicine_id' => (int) $row->id,
                    'code' => (string) $row->code,
                    'product_name' => (string) $row->name,
                    'quantity' => $quantity,
                    'minimum_stock' => $minimum,
                    'maximum_stock' => $maximum,
                    'status' => $status[0],
                    'status_label' => $status[1],
                ];
            });

        return [
            'minimum_count' => $rows->where('status', 'minimum')->count(),
            'out_count' => $rows->where('status', 'out')->count(),
            'over_count' => $rows->where('status', 'over')->count(),
            'items' => $rows->whereIn('status', ['out', 'minimum', 'over'])
                ->sortBy(fn (array $item): int => ['out' => 0, 'minimum' => 1, 'over' => 2][$item['status']] ?? 3)
                ->take(10)
                ->values()
                ->all(),
        ];
    }

    /** @return array<string, float|int> */
    private function monthComparison(?int $branchId, CarbonImmutable $currentFrom, CarbonImmutable $currentTo, CarbonImmutable $previousFrom, CarbonImmutable $previousTo): array
    {
        return [
            'purchase_current' => $this->periodSum($this->activePurchases($branchId), 'purchase_date', 'grand_total', $currentFrom, $currentTo),
            'purchase_previous' => $this->periodSum($this->activePurchases($branchId), 'purchase_date', 'grand_total', $previousFrom, $previousTo),
            'return_current' => $this->periodCount($this->supplierReturns($branchId), 'return_date', $currentFrom, $currentTo),
            'return_previous' => $this->periodCount($this->supplierReturns($branchId), 'return_date', $previousFrom, $previousTo),
            'outstanding_current' => $this->periodSum($this->activeInvoices($branchId)->where('outstanding_amount', '>', 0), 'invoice_date', 'outstanding_amount', $currentFrom, $currentTo),
            'outstanding_previous' => $this->periodSum($this->activeInvoices($branchId)->where('outstanding_amount', '>', 0), 'invoice_date', 'outstanding_amount', $previousFrom, $previousTo),
        ];
    }

    /** @return array<int, array<string, string>> */
    private function insights(array $comparison, array $outstanding): array
    {
        $items = [];
        $purchaseDelta = $this->changePercent((float) $comparison['purchase_current'], (float) $comparison['purchase_previous']);
        $outstandingDelta = $this->changePercent((float) $comparison['outstanding_current'], (float) $comparison['outstanding_previous']);

        $items[] = [
            'tone' => $purchaseDelta > 0 ? 'info' : 'success',
            'title' => 'Nilai pembelian bulan ini '.($purchaseDelta > 0 ? 'meningkat' : ($purchaseDelta < 0 ? 'menurun' : 'stabil')),
            'message' => 'Perubahan '.number(abs($purchaseDelta), 2).'% dibanding bulan sebelumnya berdasarkan Pesanan Pembelian yang ada.',
        ];

        if ($outstandingDelta > 0) {
            $items[] = [
                'tone' => 'warning',
                'title' => 'Sisa faktur baru meningkat',
                'message' => 'Faktur yang masih bersaldo dan dibuat bulan ini naik '.number($outstandingDelta, 2).'% dibanding bulan sebelumnya.',
            ];
        }

        if ((int) $comparison['return_current'] > (int) $comparison['return_previous']) {
            $items[] = [
                'tone' => 'warning',
                'title' => 'Retur Supplier lebih tinggi',
                'message' => 'Terdapat '.(int) $comparison['return_current'].' retur bulan ini, dibanding '.(int) $comparison['return_previous'].' pada bulan sebelumnya.',
            ];
        }

        $overdue = (int) $this->metricValue($outstanding, 'invoice_overdue');
        $items[] = $overdue > 0
            ? ['tone' => 'danger', 'title' => 'Faktur lewat jatuh tempo perlu ditindaklanjuti', 'message' => $overdue.' faktur telah melewati jatuh tempo dan masih memiliki saldo.']
            : ['tone' => 'success', 'title' => 'Tidak ada faktur lewat jatuh tempo', 'message' => 'Seluruh faktur yang masih bersaldo berada dalam jadwal pembayaran.'];

        return $items;
    }

    /** @return array<int, array<string, string>> */
    private function recommendations(array $modules, array $outstanding, array $stock): array
    {
        $items = [];
        $due = (int) $this->metricValue($outstanding, 'invoice_due_7') + (int) $this->metricValue($outstanding, 'invoice_due_today');
        $prUnprocessed = (int) $this->moduleMetricValue($modules, 'pr_unprocessed');
        $waitingCreditNote = (int) $this->moduleMetricValue($modules, 'return_waiting_cn');

        if ($due > 0) {
            $items[] = ['tone' => 'warning', 'title' => 'Siapkan penyelesaian faktur', 'message' => $due.' faktur jatuh tempo dalam tujuh hari. Tinjau bukti dan jadwal pembayaran.'];
        }
        if ($prUnprocessed > 0) {
            $items[] = ['tone' => 'info', 'title' => 'Proses Permintaan Pembelian yang disetujui', 'message' => $prUnprocessed.' Permintaan Pembelian telah disetujui tetapi belum dibuatkan Pesanan Pembelian.'];
        }
        if ($waitingCreditNote > 0) {
            $items[] = ['tone' => 'warning', 'title' => 'Tindak lanjuti Nota Kredit supplier', 'message' => $waitingCreditNote.' Retur Supplier sedang menunggu dokumen Nota Kredit.'];
        }
        if ((int) $stock['out_count'] > 0 || (int) $stock['minimum_count'] > 0) {
            $items[] = ['tone' => 'danger', 'title' => 'Tinjau kebutuhan pengadaan stok', 'message' => (int) $stock['out_count'].' produk habis dan '.(int) $stock['minimum_count'].' produk berada pada stok minimum.'];
        }

        return $items ?: [[
            'tone' => 'success',
            'title' => 'Tidak ada prioritas pengadaan mendesak',
            'message' => 'Indikator jatuh tempo, Permintaan Pembelian, Retur Supplier, dan stok berada dalam kondisi terkendali.',
        ]];
    }

    /** @return array<int, float|null> */
    private function onTimeDelivery(array $supplierIds, ?int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $receipts = GoodsReceipt::query()
            ->with(['purchaseOrder:id,supplier_id,purchase_date', 'supplier:id,lead_time_days'])
            ->whereIn('supplier_id', $supplierIds)
            ->whereDate('receipt_date', '>=', $from->toDateString())
            ->whereDate('receipt_date', '<=', $to->toDateString())
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->get();

        return $receipts->groupBy('supplier_id')->map(function (Collection $supplierReceipts): ?float {
            $eligible = $supplierReceipts->filter(fn (GoodsReceipt $receipt): bool => (int) ($receipt->supplier?->lead_time_days ?? 0) > 0 && $receipt->purchaseOrder?->purchase_date !== null && $receipt->receipt_date !== null);
            if ($eligible->isEmpty()) {
                return null;
            }

            $onTime = $eligible->filter(function (GoodsReceipt $receipt): bool {
                $actual = $receipt->purchaseOrder->purchase_date->diffInDays($receipt->receipt_date);

                return $actual <= (int) $receipt->supplier->lead_time_days;
            })->count();

            return round(($onTime / $eligible->count()) * 100, 2);
        })->all();
    }

    private function activePurchaseRequests(?int $branchId): Builder
    {
        return $this->branch(PurchaseRequest::query(), $branchId)->where('status', '!=', PurchaseRequestStatus::Cancelled->value);
    }

    private function activePurchases(?int $branchId): Builder
    {
        return $this->branch(PurchaseOrder::query(), $branchId)->where('status', '!=', PurchaseStatus::Cancelled->value);
    }

    private function activeInvoices(?int $branchId): Builder
    {
        return $this->branch(SupplierInvoice::query(), $branchId)->where('status', '!=', SupplierInvoiceStatus::Cancelled->value);
    }

    private function activePayments(?int $branchId): Builder
    {
        return $this->branch(SupplierPayment::query(), $branchId)->where('status', '!=', SupplierPaymentStatus::Cancelled->value);
    }

    private function supplierReturns(?int $branchId): Builder
    {
        return $this->branch(ReturnOrder::query(), $branchId)
            ->where('type', ReturnOrderType::Purchase->value)
            ->where('status', '!=', ReturnOrderStatus::Cancelled->value);
    }

    private function activeCreditNotes(?int $branchId): Builder
    {
        return $this->branch(CreditNote::query(), $branchId)->where('status', '!=', CreditNoteStatus::Cancelled->value);
    }

    private function branch(Builder $query, ?int $branchId, string $column = 'branch_id'): Builder
    {
        return $query->when($branchId, fn (Builder $builder) => $builder->where($column, $branchId));
    }

    private function period(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $query->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString());
    }

    private function periodCount(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return $this->period($query, $column, $from, $to)->count();
    }

    private function periodSum(Builder $query, string $dateColumn, string $valueColumn, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return round((float) $this->period($query, $dateColumn, $from, $to)->sum($valueColumn), 2);
    }

    /** @return array<string, int> */
    private function statusCounts(Builder $query): array
    {
        return $query->selectRaw('status, COUNT(*) total')->groupBy('status')->pluck('total', 'status')->map(fn ($value): int => (int) $value)->all();
    }

    private function statusValue(array $counts, string|array $statuses): int
    {
        return collect((array) $statuses)->sum(fn (string $status): int => (int) ($counts[$status] ?? 0));
    }

    /** @return array<string, mixed> */
    private function metric(string $key, string $label, int|float $value, string $format = 'number', ?string $caption = null, string $tone = 'slate'): array
    {
        return compact('key', 'label', 'value', 'format', 'caption', 'tone');
    }

    /** @return array<string, mixed> */
    private function agingMetric(string $key, string $label, Builder $query): array
    {
        $totals = (clone $query)
            ->selectRaw('COUNT(*) as total_count, COALESCE(SUM(outstanding_amount), 0) as total_amount')
            ->first();
        $count = (int) ($totals?->total_count ?? 0);
        $amount = round((float) ($totals?->total_amount ?? 0), 2);

        return [
            'key' => $key,
            'label' => $label,
            'value' => $count,
            'amount' => $amount,
            'format' => 'number',
            'caption' => 'Sisa '.currency($amount),
            'tone' => $key === 'aging_not_due' ? 'emerald' : ($key === 'aging_over_30' ? 'rose' : 'amber'),
        ];
    }

    /** @return array<string, mixed> */
    private function module(string $label, string $icon, string $tone, array $items): array
    {
        return compact('label', 'icon', 'tone', 'items');
    }

    /** @return array<string, mixed> */
    private function pipelineStep(string $label, int $total, int $completed, string $icon, string $tone): array
    {
        return [
            'label' => $label,
            'total' => $total,
            'completed' => $completed,
            'progress' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
            'icon' => $icon,
            'tone' => $tone,
        ];
    }

    private function metricValue(array $metrics, string $key): int|float
    {
        return collect($metrics)->firstWhere('key', $key)['value'] ?? 0;
    }

    private function moduleMetricValue(array $modules, string $key): int|float
    {
        foreach ($modules as $module) {
            $metric = collect($module['items'] ?? [])->firstWhere('key', $key);
            if ($metric !== null) {
                return $metric['value'] ?? 0;
            }
        }

        return 0;
    }

    /** @return array<string, int> */
    private function dailyCounts(Builder $query, string $column, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->period($query, $column, $from, $to)
            ->selectRaw("DATE({$column}) day, COUNT(*) total")
            ->groupByRaw("DATE({$column})")
            ->orderBy('day')
            ->pluck('total', 'day')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    /** @return array<string, string> */
    private function trendBuckets(CarbonImmutable $from, CarbonImmutable $to, string $period): array
    {
        $cursor = match ($period) {
            'weekly' => $from->startOfWeek(),
            'monthly' => $from->startOfMonth(),
            'yearly' => $from->startOfYear(),
            default => $from->startOfDay(),
        };
        $end = match ($period) {
            'weekly' => $to->startOfWeek(),
            'monthly' => $to->startOfMonth(),
            'yearly' => $to->startOfYear(),
            default => $to->startOfDay(),
        };
        $buckets = [];
        $guard = 0;

        while ($cursor->lte($end) && $guard < 400) {
            $key = $this->bucketKey($cursor, $period);
            $buckets[$key] = match ($period) {
                'weekly' => 'Minggu '.$cursor->format('d M Y'),
                'monthly' => $cursor->locale('id')->translatedFormat('M Y'),
                'yearly' => $cursor->format('Y'),
                default => $cursor->locale('id')->translatedFormat('d M'),
            };
            $cursor = match ($period) {
                'weekly' => $cursor->addWeek(),
                'monthly' => $cursor->addMonth(),
                'yearly' => $cursor->addYear(),
                default => $cursor->addDay(),
            };
            $guard++;
        }

        return $buckets;
    }

    /** @return array<string, mixed> */
    private function trendSeries(string $label, array $daily, array $buckets, string $period, string $color): array
    {
        $values = array_fill_keys(array_keys($buckets), 0);
        foreach ($daily as $date => $count) {
            $key = $this->bucketKey(CarbonImmutable::parse($date), $period);
            if (array_key_exists($key, $values)) {
                $values[$key] += (int) $count;
            }
        }

        return ['label' => $label, 'data' => array_values($values), 'color' => $color];
    }

    private function bucketKey(CarbonImmutable $date, string $period): string
    {
        return match ($period) {
            'weekly' => $date->startOfWeek()->format('o-W'),
            'monthly' => $date->format('Y-m'),
            'yearly' => $date->format('Y'),
            default => $date->toDateString(),
        };
    }

    private function changePercent(float $current, float $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 2);
    }
}
