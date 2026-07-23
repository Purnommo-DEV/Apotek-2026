<?php

declare(strict_types=1);

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\PromotionType;
use App\Enums\PurchaseRequestPriority;
use App\Enums\PurchaseRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Enums\SupplierStatus;
use App\Enums\TaxClass;
use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\CustomerType;
use App\Models\DosageForm;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\Pharmacist;
use App\Models\ProcurementLetter;
use App\Models\Promotion;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Services\Master\CashService;
use App\Services\Master\AnalyticsService;
use App\Services\Master\MedicineService;
use App\Services\Master\PatientService;
use App\Services\Master\PatientReceivableService;
use App\Services\Master\PromotionService;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\ReportService;
use App\Services\Master\SaleService;
use App\Services\Master\ShiftService;
use App\Services\Master\StockService;
use App\Services\Master\SupplierInvoiceService;
use App\Services\Master\SupplierPaymentService;
use App\Services\Master\SupplierService;
use App\Services\Master\WarehouseService;
use App\Services\Master\WarehouseTransferService;
use App\Services\Foundation\FinancialRecordingService;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);
ini_set('memory_limit', '1536M');

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (! app()->environment('local')) {
    throw new RuntimeException('Enterprise business simulation matrix hanya boleh berjalan di environment local.');
}

DB::disableQueryLog();

final class EnterpriseBusinessSimulationMatrix
{
    private const PR_TARGET = 300;
    private const PO_TARGET = 500;
    private const GOODS_RECEIPT_TARGET = 500;
    private const SUPPLIER_INVOICE_TARGET = 500;
    private const SUPPLIER_PAYMENT_TARGET = 700;
    private const SUPPLIER_RETURN_TARGET = 150;
    private const CREDIT_NOTE_TARGET = 150;
    private const SALES_TARGET = 2000;
    private const SALES_INVOICE_TARGET = 800;
    private const CUSTOMER_RETURN_TARGET = 300;
    private const TRANSFER_TARGET = 500;
    private const ADJUSTMENT_TARGET = 300;
    private const OPNAME_TARGET = 300;

    /** @var array<string, int|float|array<string, mixed>> */
    private array $result = [
        'status' => 'RUNNING',
        'cases_executed' => 0,
        'cases_resumed' => 0,
        'controlled_failures' => 0,
        'entity_assertions' => 0,
        'phases' => [],
        'issues' => [],
    ];

    private User $admin;
    private User $purchasing;
    private User $warehouseUser;
    private User $finance;
    private User $cashier;
    private User $supervisor;
    private User $pharmacist;
    private Branch $branch;
    private Branch $secondaryBranch;
    private Warehouse $primaryWarehouse;
    private Warehouse $secondaryWarehouse;

    public function __construct(private readonly array $selectedPhases)
    {
        $this->admin = $this->user('admin.simulasi@apotek.local');
        $this->purchasing = $this->user('purchasing@apotek.local');
        $this->warehouseUser = $this->user('warehouse@apotek.local');
        $this->finance = $this->user('finance@apotek.local');
        $this->cashier = $this->user('cashier@apotek.local');
        $this->supervisor = $this->user('supervisor@apotek.local');
        $this->pharmacist = $this->user('pharmacist@apotek.local');
        $this->branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
        $this->secondaryBranch = Branch::query()->where('code', 'APT-SDA-01')->firstOrFail();
        $this->primaryWarehouse = Warehouse::query()->where('code', 'GDG-SBY-01')->firstOrFail();
        $this->secondaryWarehouse = Warehouse::query()->where('code', 'GDG-SDA-01')->firstOrFail();
    }

    /** @return array<string, mixed> */
    public function run(): array
    {
        $this->phase('masters', fn () => $this->masterData());
        $this->phase('procurement', fn () => $this->procurement());
        $this->phase('supplier-returns', fn () => $this->supplierReturns());
        $this->phase('sales', fn () => $this->sales());
        $this->phase('customer-returns', fn () => $this->customerReturns());
        $this->phase('inventory', fn () => $this->inventory());
        $this->phase('failures', fn () => $this->failureInjection());
        $this->phase('verify', fn () => $this->verifyFinalState());

        $this->result['status'] = $this->result['issues'] === [] ? 'PASS' : 'FAIL';
        $this->result['finished_at'] = now()->toISOString();
        $this->result['metrics'] = $this->metrics();
        $this->persistResult();

        return $this->result;
    }

    private function phase(string $name, callable $callback): void
    {
        if (! in_array('all', $this->selectedPhases, true) && ! in_array($name, $this->selectedPhases, true)) {
            return;
        }

        $startedAt = microtime(true);
        echo "[PHASE] {$name}".PHP_EOL;
        $before = $this->metrics();
        $callback();
        $this->globalIntegrity($name);
        $this->result['phases'][$name] = [
            'duration_seconds' => round(microtime(true) - $startedAt, 3),
            'before' => $before,
            'after' => $this->metrics(),
        ];
        $this->persistResult();
        echo "[DONE] {$name} ".round(microtime(true) - $startedAt, 2).'s'.PHP_EOL;
    }

    private function operation(string $id, bool $resumed, callable $operation, callable $verification): mixed
    {
        $result = $operation();
        $this->assert((bool) $verification($result), "Verifikasi entity gagal untuk {$id}.");
        $this->result[$resumed ? 'cases_resumed' : 'cases_executed']++;
        $this->result['entity_assertions']++;
        $total = (int) $this->result['cases_executed'] + (int) $this->result['cases_resumed'];
        if ($total % 50 === 0) {
            echo "[PROGRESS] {$total} cases; {$id}".PHP_EOL;
            gc_collect_cycles();
        }

        return $result;
    }

    private function expectFailure(string $id, callable $operation): void
    {
        try {
            $operation();
        } catch (ValidationException|Illuminate\Auth\Access\AuthorizationException|Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->result['controlled_failures']++;
            $this->result['entity_assertions']++;

            return;
        }

        throw new RuntimeException("Failure injection {$id} tidak ditolak oleh aplikasi.");
    }

    private function assert(bool $condition, string $message): void
    {
        if (! $condition) {
            $this->result['issues'][] = $message;
            $this->persistResult();

            throw new RuntimeException($message);
        }
    }

    private function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    private function masterData(): void
    {
        $supplierService = app(SupplierService::class);
        $suppliers = [
            ['MATRIX-SUP-ACTIVE', 'Supplier Aktif Tempo NPWP', 'active', 30, '02.111.111.1-111.000', true, 4],
            ['MATRIX-SUP-CASH', 'Supplier Tunai Tanpa NPWP', 'active', 0, null, false, 1],
            ['MATRIX-SUP-NEW', 'Supplier Baru Farmasi', 'active', 14, '02.222.222.2-222.000', true, 2],
            ['MATRIX-SUP-OLD', 'Supplier Lama Langganan', 'active', 45, '02.333.333.3-333.000', true, 7],
            ['MATRIX-SUP-INACTIVE', 'Supplier Nonaktif Historis', 'inactive', 30, null, false, 9],
            ['MATRIX-SUP-FAST', 'Supplier Lead Time Cepat', 'active', 7, '02.444.444.4-444.000', true, 1],
            ['MATRIX-SUP-SLOW', 'Supplier Lead Time Lambat', 'active', 60, null, false, 14],
            ['MATRIX-SUP-RETURN', 'Supplier Kebijakan Retur Luas', 'active', 21, '02.555.555.5-555.000', true, 3],
        ];
        foreach ($suppliers as [$code, $name, $status, $term, $taxNumber, $pkp, $leadTime]) {
            $existing = Supplier::query()->where('code', $code)->first();
            $this->operation('MASTER-SUP-'.$code, $existing !== null, function () use ($supplierService, $existing, $code, $name, $status, $term, $taxNumber, $pkp, $leadTime) {
                return $existing ?? $supplierService->create([
                    'code' => $code,
                    'name' => $name,
                    'pic_name' => 'PIC '.$name,
                    'phone' => '031'.str_pad((string) crc32($code), 8, '0', STR_PAD_LEFT),
                    'email' => strtolower($code).'@supplier.local',
                    'address' => 'Kawasan Distribusi Farmasi Jawa Timur',
                    'city' => 'Surabaya',
                    'province' => 'Jawa Timur',
                    'tax_number' => $taxNumber,
                    'is_pkp' => $pkp,
                    'default_tax_mode' => $pkp ? 'exclusive' : 'non_tax',
                    'supports_expired_return' => $code === 'MATRIX-SUP-RETURN',
                    'return_expired_allowed' => $code === 'MATRIX-SUP-RETURN',
                    'minimal_remaining_ed_days' => 30,
                    'return_window_days' => 30,
                    'maximum_return_days' => 60,
                    'required_return_documents' => ['invoice', 'delivery_note'],
                    'lead_time_days' => $leadTime,
                    'payment_term_days' => $term,
                    'status' => $status,
                    'notes' => 'Variasi supplier otomatis Enterprise Business Simulation Matrix.',
                ], $this->admin);
            }, fn (Supplier $supplier): bool => $supplier->code === $code && $supplier->status->value === $status);
        }

        $warehouseService = app(WarehouseService::class);
        $warehousePurposes = [
            ['MATRIX-WH-RESEP', 'Gudang Resep', 'Penyimpanan produk resep dan obat keras.'],
            ['MATRIX-WH-OTC', 'Gudang OTC', 'Penyimpanan obat bebas dan produk retail.'],
            ['MATRIX-WH-RETURN', 'Gudang Retur', 'Area operasional barang retur.'],
            ['MATRIX-WH-QUAR', 'Gudang Karantina', 'Area karantina damaged, recall, dan expired.'],
            ['MATRIX-WH-TRANSIT', 'Gudang Transit', 'Area transit transfer antarcabang.'],
            ['MATRIX-WH-BULK', 'Gudang Stok Besar', 'Area penyimpanan batch volume besar.'],
        ];
        foreach ($warehousePurposes as [$code, $name, $notes]) {
            $existing = Warehouse::query()->where('code', $code)->first();
            $this->operation('MASTER-WH-'.$code, $existing !== null, fn () => $existing ?? $warehouseService->create([
                'branch_id' => $this->branch->id,
                'code' => $code,
                'name' => $name,
                'type' => WarehouseType::Branch->value,
                'status' => WarehouseStatus::Active->value,
                'is_default' => false,
                'address' => 'Kompleks Apotek Sentosa Surabaya',
                'phone' => '031-5550199',
                'notes' => $notes.' Enum implementasi aktual hanya mendukung central/branch.',
            ], $this->admin), fn (Warehouse $warehouse): bool => $warehouse->code === $code && $warehouse->branch_id === $this->branch->id);
        }

        $this->customerTypes();
        $this->patients();
        $this->products();
    }

    private function customerTypes(): void
    {
        foreach ([
            ['MATRIX-CORP', 'Corporate', 3.0, true],
            ['MATRIX-BPJS', 'BPJS', 0.0, true],
            ['MATRIX-LANGGANAN', 'Langganan', 2.0, true],
            ['MATRIX-INACTIVE', 'Customer Nonaktif', 0.0, false],
        ] as [$code, $name, $discount, $active]) {
            $existing = CustomerType::query()->where('code', $code)->first();
            $this->operation('MASTER-CTYPE-'.$code, $existing !== null, fn () => $existing ?? CustomerType::query()->create([
                'code' => $code,
                'name' => $name,
                'default_discount_percent' => $discount,
                'is_default' => false,
                'is_active' => $active,
                'notes' => 'Tipe pelanggan untuk Enterprise Business Simulation Matrix.',
            ]), fn (CustomerType $type): bool => $type->code === $code && $type->is_active === $active);
        }
    }

    private function patients(): void
    {
        $service = app(PatientService::class);
        $definitions = [
            ['MATRIX-CUST-UMUM', 'Customer Umum Matrix', 'active'],
            ['MATRIX-CUST-MEMBER', 'Customer Member Matrix', 'active'],
            ['MATRIX-CUST-LANGGANAN', 'Customer Langganan Matrix', 'active'],
            ['MATRIX-CUST-CORP', 'Customer Corporate Matrix', 'active'],
            ['MATRIX-CUST-BPJS', 'Customer BPJS Matrix', 'active'],
            ['MATRIX-CUST-INACTIVE', 'Customer Nonaktif Matrix', 'inactive'],
        ];
        foreach ($definitions as $index => [$number, $name, $status]) {
            $existing = Patient::query()->withoutGlobalScopes()->where('patient_number', $number)->first();
            $this->operation('MASTER-CUST-'.$number, $existing !== null, fn () => $existing ?? $service->create([
                'patient_number' => $number,
                'name' => $name,
                'gender' => $index % 2 === 0 ? 'male' : 'female',
                'birth_date' => now()->subYears(25 + $index)->toDateString(),
                'identity_number' => '3578'.str_pad((string) (700000000000 + $index), 12, '0', STR_PAD_LEFT),
                'phone' => '08130000'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
                'email' => strtolower(str_replace(' ', '.', $name)).'@matrix.local',
                'address' => 'Surabaya',
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'status' => $status,
                'notes' => 'Variasi customer untuk simulasi matrix.',
            ], $this->admin), fn (Patient $patient): bool => $patient->patient_number === $number && $patient->status->value === $status);
        }
    }

    private function products(): void
    {
        $service = app(MedicineService::class);
        $category = MedicineCategory::query()->where('code', 'KAT-OBAT')->firstOrFail();
        $categoryNonMedicine = MedicineCategory::query()->where('code', 'KAT-ALKES')->firstOrFail();
        $groupFree = MedicineGroup::query()->where('code', 'GOL-BEBAS')->firstOrFail();
        $groupHard = MedicineGroup::query()->where('code', 'GOL-KERAS')->firstOrFail();
        $groupOther = MedicineGroup::query()->where('code', 'GOL-NONOBAT')->firstOrFail();
        $form = DosageForm::query()->where('code', 'TAB')->firstOrFail();
        $formOther = DosageForm::query()->where('code', 'NA')->firstOrFail();
        $unit = MedicineUnit::query()->where('code', 'TBL')->firstOrFail();
        $unitOther = MedicineUnit::query()->where('code', 'PCS')->firstOrFail();
        $manufacturer = MedicineManufacturer::query()->firstOrFail();
        $definitions = [
            ['MATRIX-OBAT-KERAS', 'Obat Keras Matrix', ProductType::Medicine, 'obat_keras', true, $category, $groupHard, $form, $unit],
            ['MATRIX-OBAT-BEBAS', 'Obat Bebas Matrix', ProductType::Medicine, 'obat_bebas', false, $category, $groupFree, $form, $unit],
            ['MATRIX-OBAT-BT', 'Obat Bebas Terbatas Matrix', ProductType::Medicine, 'obat_bebas_terbatas', false, $category, $groupFree, $form, $unit],
            ['MATRIX-PSIKOTROPIKA', 'Psikotropika Matrix', ProductType::Medicine, 'psikotropika', true, $category, $groupHard, $form, $unit],
            ['MATRIX-NARKOTIKA', 'Narkotika Matrix', ProductType::Medicine, 'narkotika', true, $category, $groupHard, $form, $unit],
            ['MATRIX-HERBAL', 'Herbal Matrix', ProductType::Herbal, 'herbal', false, $categoryNonMedicine, $groupOther, $formOther, $unitOther],
            ['MATRIX-VITAMIN', 'Vitamin Matrix', ProductType::Vitamin, 'vitamin', false, $categoryNonMedicine, $groupOther, $formOther, $unitOther],
            ['MATRIX-BMHP', 'BMHP Matrix', ProductType::Bmhp, 'bmhp', false, $categoryNonMedicine, $groupOther, $formOther, $unitOther],
            ['MATRIX-COSMETIC', 'Kosmetik Matrix', ProductType::Cosmetic, 'kosmetik', false, $categoryNonMedicine, $groupOther, $formOther, $unitOther],
            ['MATRIX-ALKES', 'Alat Kesehatan Matrix', ProductType::MedicalDevice, 'alat_kesehatan', false, $categoryNonMedicine, $groupOther, $formOther, $unitOther],
        ];
        foreach ($definitions as $index => [$code, $name, $type, $classification, $prescription, $productCategory, $group, $dosageForm, $productUnit]) {
            $existing = Medicine::query()->where('code', $code)->first();
            $this->operation('MASTER-PRODUCT-'.$code, $existing !== null, fn () => $existing ?? $service->create([
                'code' => $code,
                'barcode' => '8999900'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
                'product_type' => $type->value,
                'name' => $name,
                'generic_name' => $type === ProductType::Medicine ? $name : null,
                'brand' => 'Matrix',
                'classification' => $classification,
                'description' => 'Produk otomatis Enterprise Business Simulation Matrix.',
                'medicine_category_id' => $productCategory->id,
                'medicine_group_id' => $group->id,
                'dosage_form_id' => $dosageForm->id,
                'medicine_unit_id' => $productUnit->id,
                'base_unit_id' => $productUnit->id,
                'purchase_unit_id' => $productUnit->id,
                'selling_unit_id' => $productUnit->id,
                'allow_fraction_sale' => false,
                'medicine_manufacturer_id' => $manufacturer->id,
                'purchase_price' => 1000 + ($index * 200),
                'manual_cost_reference' => 1000 + ($index * 200),
                'manual_cost_reference_notes' => 'Harga acuan simulasi matrix.',
                'selling_price' => 1800 + ($index * 350),
                'margin_percent' => 50,
                'margin_mode' => 'override',
                'tax_class' => TaxClass::Taxable->value,
                'rack' => 'MATRIX-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                'minimum_stock' => 100,
                'maximum_stock' => 100000,
                'uses_batch' => true,
                'uses_expiry' => true,
                'requires_prescription' => $prescription,
                'status' => MedicineStatus::Active->value,
                'notes' => 'Master produk volume tinggi.',
            ], $this->admin), fn (Medicine $medicine): bool => $medicine->code === $code && $medicine->classification === $classification);
        }
    }

    private function procurement(): void
    {
        $requestService = app(PurchaseRequestService::class);
        $purchaseService = app(PurchaseService::class);
        $invoiceService = app(SupplierInvoiceService::class);
        $paymentService = app(SupplierPaymentService::class);
        $products = Medicine::query()->where('code', 'like', 'MATRIX-%')->where('status', MedicineStatus::Active->value)->orderBy('id')->get();
        $suppliers = Supplier::query()->where('status', SupplierStatus::Active->value)->orderBy('id')->get();
        $letter = ProcurementLetter::query()->where('document_number_type', 'purchase')->firstOrFail();
        $this->assert($products->count() >= 10, 'Produk matrix belum lengkap untuk procurement.');
        $this->assert($suppliers->isNotEmpty(), 'Supplier aktif tidak tersedia untuk procurement.');

        for ($index = 1; $index <= self::PR_TARGET; $index++) {
            $number = sprintf('MATRIX-PR-%04d', $index);
            $request = PurchaseRequest::query()->where('request_number', $number)->first();
            $product = $products[($index - 1) % $products->count()];
            $request = $this->operation('PROC-PR-'.$index, $request !== null, function () use ($requestService, $request, $number, $index, $product) {
                return $request ?? $requestService->create([
                    'idempotency_key' => 'matrix-pr-'.$index,
                    'request_number' => $number,
                    'request_date' => now()->subDays($index % 30)->toDateString(),
                    'branch_id' => $this->branch->id,
                    'warehouse_id' => $this->primaryWarehouse->id,
                    'priority' => match ($index % 4) {
                        0 => PurchaseRequestPriority::Urgent->value,
                        1 => PurchaseRequestPriority::High->value,
                        2 => PurchaseRequestPriority::Normal->value,
                        default => PurchaseRequestPriority::Low->value,
                    },
                    'estimated_needed_date' => now()->addDays(1 + ($index % 14))->toDateString(),
                    'notes' => $index % 10 === 0
                        ? 'Permintaan dinamis karena penjualan tinggi menurunkan stok mendekati minimum.'
                        : 'Permintaan replenishment berbasis histori dan lead time supplier.',
                    'items' => [[
                        'medicine_id' => $product->id,
                        'unit_id' => $product->medicine_unit_id,
                        'requested_quantity' => 100 + ($index % 40),
                        'notes' => 'Kuantitas adaptif matrix #'.$index.'.',
                    ]],
                ], $this->purchasing);
            }, fn (PurchaseRequest $entity): bool => $entity->request_number === $number && $entity->items()->count() === 1);

            $request->refresh();
            if ($request->status === PurchaseRequestStatus::Draft) {
                if ($index % 15 === 0) {
                    $requestService->cancel($request, $this->purchasing, 'Forecast berubah setelah stok transit dikonfirmasi.');
                } else {
                    $requestService->submit($request, $this->purchasing, 'Diajukan otomatis berdasarkan kondisi stok aktual.');
                }
                $this->result['entity_assertions']++;
                $request->refresh();
            }
            if (in_array($request->status, [PurchaseRequestStatus::Submitted, PurchaseRequestStatus::WaitingApproval], true)) {
                if ($index % 15 === 1) {
                    $requestService->reject($request, $this->supervisor, 'PO aktif dan stok transit masih mencukupi.');
                } else {
                    $requestService->approve($request, $this->supervisor, 'Kebutuhan, stok minimum, dan anggaran sesuai.');
                }
                $this->result['entity_assertions']++;
            }
        }

        $approvedRequests = PurchaseRequest::query()
            ->where('request_number', 'like', 'MATRIX-PR-%')
            ->whereIn('status', [PurchaseRequestStatus::Approved->value, PurchaseRequestStatus::ConvertedToPurchaseOrder->value, PurchaseRequestStatus::Completed->value])
            ->orderBy('id')
            ->get();

        for ($index = 1; $index <= self::PO_TARGET; $index++) {
            $number = sprintf('MATRIX-PO-%04d', $index);
            $purchase = PurchaseOrder::query()->where('purchase_number', $number)->first();
            $sourceRequest = $approvedRequests[$index - 1] ?? null;
            $product = $sourceRequest?->items()->with('medicine')->first()?->medicine
                ?? $products[($index - 1) % $products->count()];
            $supplier = $suppliers[($index - 1) % $suppliers->count()];
            $quantity = 100 + ($index % 50);
            $purchase = $this->operation('PROC-PO-'.$index, $purchase !== null, function () use ($purchaseService, $purchase, $number, $index, $sourceRequest, $product, $supplier, $quantity, $letter) {
                return $purchase ?? $purchaseService->create([
                    'idempotency_key' => 'matrix-po-'.$index,
                    'source_mode' => $sourceRequest !== null ? 'purchase_request' : 'direct',
                    'purchase_request_id' => $sourceRequest?->id,
                    'branch_id' => $this->branch->id,
                    'supplier_id' => $supplier->id,
                    'procurement_letter_id' => $letter->id,
                    'purchase_number' => $number,
                    'purchase_date' => now()->subDays($index % 30)->toDateString(),
                    'invoice_date' => now()->subDays($index % 30)->toDateString(),
                    'due_date' => now()->addDays(max((int) $supplier->payment_term_days, 7))->toDateString(),
                    'salesman_name' => 'Sales Matrix '.(($index % 12) + 1),
                    'order_method' => ['whatsapp', 'email', 'sales_visit'][$index % 3],
                    'payment_method' => (int) $supplier->payment_term_days === 0 ? 'cash' : 'credit',
                    'paid_amount' => 0,
                    'cash_amount' => 0,
                    'bank_amount' => 0,
                    'credit_note_usage_mode' => 'none',
                    'credit_note_usage_amount' => 0,
                    'admin_fee' => $index % 25 === 0 ? 2500 : 0,
                    'shipping_cost' => $index % 10 === 0 ? 10000 : 0,
                    'notes' => $index % 20 === 0
                        ? 'PO adaptif akibat supplier sebelumnya terlambat dan stok menipis.'
                        : 'Purchase Order volume tinggi matrix.',
                    'items' => [[
                        'medicine_id' => $product->id,
                        'unit_id' => $product->medicine_unit_id,
                        'batch_number' => 'PLAN-'.$index,
                        'expired_at' => now()->addYear()->toDateString(),
                        'quantity' => $quantity,
                        'unit_price' => (float) ($product->manual_cost_reference ?: $product->purchase_price ?: 1000),
                        'discount_percent' => $index % 12 === 0 ? 2.5 : 0,
                        'notes' => 'Item procurement matrix #'.$index.'.',
                    ]],
                ], $this->purchasing);
            }, fn (PurchaseOrder $entity): bool => $entity->purchase_number === $number && $entity->items()->count() === 1);

            $purchase->refresh();
            if ($purchase->status === PurchaseStatus::Draft) {
                $purchaseService->submit($purchase, $this->purchasing, 'PO diajukan untuk approval matrix.');
                $purchase->refresh();
            }
            if ($purchase->status === PurchaseStatus::Submitted) {
                $purchaseService->approve($purchase, $this->supervisor, 'Harga dan supplier terverifikasi.');
                $purchase->refresh();
            }
            if ($purchase->status === PurchaseStatus::Approved) {
                $purchaseService->markOrdered($purchase, $this->purchasing, 'PO dikirim ke supplier melalui kanal resmi.');
                $purchase->refresh();
            }

            $receiptNumber = sprintf('MATRIX-GR-%04d', $index);
            $receipt = GoodsReceipt::query()->where('receipt_number', $receiptNumber)->first();
            if ($receipt === null) {
                $item = $purchase->items()->with('medicine')->firstOrFail();
                if ($index <= 12) {
                    $this->receivingFailureVariation($purchaseService, $purchase, $item, $index);
                }
                $ordered = (float) $item->quantity;
                $received = match (true) {
                    $index % 20 === 0 => $ordered + 5,
                    $index % 10 === 0 => round($ordered * 0.7, 2),
                    default => $ordered,
                };
                $expiry = match (true) {
                    $index % 25 === 0 => now()->addDays(45),
                    $index % 17 === 0 => now()->addMonths(4),
                    default => now()->addMonths(12 + ($index % 12)),
                };
                $receipt = $this->operation('PROC-GR-'.$index, false, function () use ($purchaseService, $purchase, $receiptNumber, $index, $item, $received, $expiry, $ordered) {
                    $purchaseService->receive($purchase, [
                        'idempotency_key' => 'matrix-gr-'.$index,
                        'receipt_number' => $receiptNumber,
                        'receipt_date' => now()->subDays($index % 28)->toDateString(),
                        'supplier_invoice_number' => sprintf('MATRIX-INV-%04d', $index),
                        'delivery_note_number' => sprintf('MATRIX-SJ-%04d', $index),
                        'check_product_match' => true,
                        'check_qty_match' => abs($received - $ordered) < 0.001,
                        'check_batch_match' => true,
                        'check_expired_match' => true,
                        'check_packaging_good' => true,
                        'check_not_damaged' => true,
                        'delivery_exception_action' => $received > $ordered ? 'accept_full' : null,
                        'items' => [[
                            'purchase_order_item_id' => $item->id,
                            'received_quantity' => $received,
                            'batch_number' => sprintf('MATRIX-BATCH-%04d', $index),
                            'expired_at' => $expiry->toDateString(),
                            'item_condition' => 'good',
                            'notes' => $index % 25 === 0 ? 'Near expired diterima untuk monitoring FEFO.' : 'Kondisi baik.',
                        ]],
                        'notes' => $received < $ordered
                            ? 'Penerimaan parsial; sisa barang masih outstanding.'
                            : ($received > $ordered ? 'Over receive diterima dengan keputusan eksplisit.' : 'Penerimaan penuh.'),
                    ], $this->warehouseUser);

                    return GoodsReceipt::query()->where('receipt_number', $receiptNumber)->firstOrFail();
                }, fn (GoodsReceipt $entity): bool => $entity->receipt_number === $receiptNumber && $entity->items()->count() === 1);
            } else {
                $this->operation('PROC-GR-'.$index, true, fn () => $receipt, fn (GoodsReceipt $entity): bool => $entity->items()->count() === 1);
            }

            $invoiceNumber = sprintf('MATRIX-INV-%04d', $index);
            $invoice = SupplierInvoice::query()->where('invoice_number', $invoiceNumber)->first();
            $invoice = $this->operation('PROC-INVOICE-'.$index, $invoice !== null, function () use ($invoiceService, $invoice, $invoiceNumber, $receipt, $index) {
                return $invoice ?? $invoiceService->create([
                    'invoice_number' => $invoiceNumber,
                    'goods_receipt_id' => $receipt->id,
                    'invoice_date' => $index % 2 === 0 ? $receipt->receipt_date?->toDateString() : $receipt->receipt_date?->addDay()->toDateString(),
                    'due_date' => now()->addDays(7 + ($index % 45))->toDateString(),
                    'other_cost' => $index % 30 === 0 ? 5000 : 0,
                    'notes' => $index % 2 === 0 ? 'Invoice datang bersama receiving.' : 'Invoice datang setelah receiving.',
                    'items' => $receipt->items()->get()->map(fn ($item): array => [
                        'goods_receipt_item_id' => $item->id,
                        'invoice_quantity' => $item->received_quantity,
                    ])->all(),
                ], $this->finance);
            }, fn (SupplierInvoice $entity): bool => $entity->invoice_number === $invoiceNumber && $entity->goods_receipt_id === $receipt->id);

            $invoice->refresh();
            if ($invoice->status === SupplierInvoiceStatus::Draft) {
                $invoiceService->register($invoice, $this->finance, 'Dokumen invoice diterima dan diregistrasi.');
                $invoice->refresh();
            }
            if ($invoice->status === SupplierInvoiceStatus::Registered) {
                $invoiceService->verify($invoice, $this->finance, 'Three-way match PO, GR, dan invoice sesuai.');
                $invoice->refresh();
            }
            if ($invoice->status === SupplierInvoiceStatus::Verified) {
                $invoiceService->markAwaitingPayment($invoice, $this->finance, 'Invoice masuk jadwal pembayaran.');
            }
        }

        for ($index = 1; $index <= self::SUPPLIER_INVOICE_TARGET; $index++) {
            $invoice = SupplierInvoice::query()->where('invoice_number', sprintf('MATRIX-INV-%04d', $index))->firstOrFail();
            $parts = $index <= 200 ? 2 : 1;
            for ($part = 1; $part <= $parts; $part++) {
                $paymentNumber = sprintf('MATRIX-PAY-%04d-%d', $index, $part);
                $payment = SupplierPayment::query()->where('payment_number', $paymentNumber)->first();
                if ($payment === null) {
                    $invoice->refresh();
                    $amount = $parts === 2 && $part === 1
                        ? round((float) $invoice->outstanding_amount * 0.4, 2)
                        : round((float) $invoice->outstanding_amount, 2);
                    $this->assert($amount > 0, 'Nominal pembayaran matrix tidak boleh nol: '.$paymentNumber);
                    $payment = $this->operation('PROC-PAY-'.$index.'-'.$part, false, fn () => $paymentService->create([
                        'payment_number' => $paymentNumber,
                        'supplier_invoice_id' => $invoice->id,
                        'payment_date' => now()->subDays($index % 20)->toDateString(),
                        'amount' => $amount,
                        'payment_method' => ['transfer', 'cash', 'virtual_account', 'giro'][($index + $part) % 4],
                        'reference_number' => sprintf('MATRIX-REF-%04d-%d', $index, $part),
                        'notes' => $parts === 2 && $part === 1 ? 'DP/termin pertama sebesar 40 persen.' : 'Pelunasan invoice supplier.',
                    ], $this->finance), fn (SupplierPayment $entity): bool => $entity->payment_number === $paymentNumber && (float) $entity->amount === $amount);
                } else {
                    $this->operation('PROC-PAY-'.$index.'-'.$part, true, fn () => $payment, fn (SupplierPayment $entity): bool => $entity->supplier_invoice_id === $invoice->id);
                }
                $payment->refresh();
                if ($payment->status === SupplierPaymentStatus::Draft) {
                    $paymentService->verify($payment, $this->supervisor, 'Bukti dan referensi pembayaran sesuai.');
                    $payment->refresh();
                }
                if ($payment->status === SupplierPaymentStatus::Verified) {
                    $paymentService->settle($payment, $this->finance, $part === $parts ? 'Settlement penuh.' : 'Settlement parsial.');
                }
                $invoice->refresh();
                $this->assert((float) $invoice->outstanding_amount >= 0, 'Outstanding invoice menjadi negatif: '.$invoice->invoice_number);
                $this->result['entity_assertions']++;
            }
        }

        $this->assert(PurchaseRequest::query()->where('request_number', 'like', 'MATRIX-PR-%')->count() >= self::PR_TARGET, 'Target 300 Purchase Request belum tercapai.');
        $this->assert(PurchaseOrder::query()->where('purchase_number', 'like', 'MATRIX-PO-%')->count() >= self::PO_TARGET, 'Target 500 Purchase Order belum tercapai.');
        $this->assert(GoodsReceipt::query()->where('receipt_number', 'like', 'MATRIX-GR-%')->count() >= self::GOODS_RECEIPT_TARGET, 'Target 500 Goods Receiving belum tercapai.');
        $this->assert(SupplierInvoice::query()->where('invoice_number', 'like', 'MATRIX-INV-%')->count() >= self::SUPPLIER_INVOICE_TARGET, 'Target 500 Supplier Invoice belum tercapai.');
        $this->assert(SupplierPayment::query()->where('payment_number', 'like', 'MATRIX-PAY-%')->count() >= self::SUPPLIER_PAYMENT_TARGET, 'Target 700 Supplier Payment belum tercapai.');
    }

    private function receivingFailureVariation(PurchaseService $service, PurchaseOrder $purchase, mixed $item, int $index): void
    {
        $base = [
            'receipt_number' => sprintf('MATRIX-GR-REJECT-%04d', $index),
            'receipt_date' => now()->toDateString(),
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $item->id,
                'received_quantity' => 1,
                'batch_number' => sprintf('MATRIX-REJECT-BATCH-%04d', $index),
                'expired_at' => now()->addYear()->toDateString(),
                'item_condition' => 'good',
            ]],
            'notes' => 'Failure injection receiving matrix.',
        ];
        if ($index % 3 === 0) {
            $base['items'][0]['expired_at'] = now()->subDay()->toDateString();
        } elseif ($index % 3 === 1) {
            $base['items'][0]['item_condition'] = 'damaged';
        } else {
            $base['check_product_match'] = false;
        }
        $this->expectFailure('GR-INVALID-'.$index, fn () => $service->receive($purchase, $base, $this->warehouseUser));
        $this->assert(GoodsReceipt::query()->where('receipt_number', $base['receipt_number'])->doesntExist(), 'Receiving invalid membentuk dokumen: '.$base['receipt_number']);
    }

    private function supplierReturns(): void
    {
        $service = app(ReturnOrderService::class);
        $reasonCode = (string) (DB::table('return_reasons')->where('is_active', true)->orderBy('sort_order')->value('code') ?? 'damaged');

        for ($index = 1; $index <= self::SUPPLIER_RETURN_TARGET; $index++) {
            $number = sprintf('MATRIX-SR-%04d', $index);
            $return = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', $number)->first();
            $receipt = GoodsReceipt::query()->where('receipt_number', sprintf('MATRIX-GR-%04d', $index))->firstOrFail();
            $receiptItem = $receipt->items()->firstOrFail();
            $purchase = PurchaseOrder::query()->findOrFail($receipt->purchase_order_id);
            $return = $this->operation('SUPPLIER-RETURN-'.$index, $return !== null, function () use ($service, $return, $number, $index, $receipt, $receiptItem, $purchase, $reasonCode) {
                return $return ?? $service->create([
                    'idempotency_key' => 'matrix-supplier-return-'.$index,
                    'return_number' => $number,
                    'type' => ReturnOrderType::Purchase->value,
                    'purchase_order_id' => $purchase->id,
                    'goods_receipt_id' => $receipt->id,
                    'return_date' => now()->subDays($index % 14)->toDateString(),
                    'return_note_number' => sprintf('MATRIX-SRN-%04d', $index),
                    'notes' => match ($index % 5) {
                        0 => 'Retur karena damaged saat transportasi.',
                        1 => 'Retur karena batch tidak sesuai dokumen.',
                        2 => 'Retur near expired berdasarkan kebijakan supplier.',
                        3 => 'Retur karena barang tertukar.',
                        default => 'Retur kualitas kemasan tidak sesuai.',
                    },
                    'items' => [[
                        'purchase_order_item_id' => $receiptItem->purchase_order_item_id,
                        'goods_receipt_item_id' => $receiptItem->id,
                        'quantity' => 1 + ($index % 3),
                        'reason_code' => $reasonCode,
                        'reason' => 'Supplier return dinamis matrix #'.$index.'.',
                    ]],
                ], $this->warehouseUser);
            }, fn (ReturnOrder $entity): bool => $entity->return_number === $number && $entity->items()->count() === 1);

            $return = $this->completeSupplierReturnLifecycle(
                $service,
                $return,
                $index % 2 === 0 ? 'courier' : 'supplier_pickup',
                'Kurir Matrix '.(($index % 8) + 1),
                sprintf('MATRIX-TRACK-%04d', $index),
                sprintf('MATRIX-CN-%04d', $index),
                sprintf('MATRIX-CN-REF-%04d', $index),
                $index % 4 === 0 ? 0.5 : 1.0,
            );
            $this->assert($return->status === ReturnOrderStatus::Completed, 'Supplier return belum completed: '.$number);
            $this->assert(CreditNote::query()->where('return_order_id', $return->id)->count() === 1, 'Credit note supplier return tidak tepat satu: '.$number);
            $this->assert(StockMovement::query()->where('reference_number', $number)->where('movement_type', StockMovementType::PurchaseReturn->value)->exists(), 'Ledger supplier return tidak tersedia: '.$number);
            $this->result['entity_assertions'] += 3;
        }

        $this->manufacturerRecallSupplierReturn($service);

        $this->assert(ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'like', 'MATRIX-SR-%')->count() >= self::SUPPLIER_RETURN_TARGET, 'Target 150 Supplier Return belum tercapai.');
        $this->assert(CreditNote::query()->where('credit_note_number', 'like', 'MATRIX-CN-%')->count() >= self::CREDIT_NOTE_TARGET, 'Target 150 Credit Note belum tercapai.');
    }

    private function manufacturerRecallSupplierReturn(ReturnOrderService $service): void
    {
        $number = 'MATRIX-SR-RECALL-0001';
        $return = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', $number)->first();
        $receipt = GoodsReceipt::query()->where('receipt_number', 'MATRIX-GR-0151')->firstOrFail();
        $receiptItem = $receipt->items()->firstOrFail();
        $purchase = PurchaseOrder::query()->findOrFail($receipt->purchase_order_id);

        $return = $this->operation('SUPPLIER-RETURN-MANUFACTURER-RECALL', $return !== null, function () use ($service, $return, $number, $receipt, $receiptItem, $purchase) {
            return $return ?? $service->create([
                'idempotency_key' => 'matrix-supplier-return-manufacturer-recall',
                'return_number' => $number,
                'type' => ReturnOrderType::Purchase->value,
                'purchase_order_id' => $purchase->id,
                'goods_receipt_id' => $receipt->id,
                'return_date' => now()->toDateString(),
                'return_note_number' => 'MATRIX-SRN-RECALL-0001',
                'notes' => 'Recall resmi produsen: batch dikarantina dan dikembalikan melalui lifecycle supplier return.',
                'items' => [[
                    'purchase_order_item_id' => $receiptItem->purchase_order_item_id,
                    'goods_receipt_item_id' => $receiptItem->id,
                    'quantity' => 1,
                    'reason_code' => 'manufacturer_recall',
                    'reason' => 'Recall pabrik terverifikasi untuk batch '.$receiptItem->batch_number.'.',
                ]],
            ], $this->warehouseUser);
        }, fn (ReturnOrder $entity): bool => $entity->return_number === $number && $entity->items()->count() === 1);

        $return = $this->completeSupplierReturnLifecycle(
            $service,
            $return,
            'supplier_pickup',
            'Kurir Recall Produsen',
            'MATRIX-TRACK-RECALL-0001',
            'MATRIX-CN-RECALL-0001',
            'MATRIX-CN-REF-RECALL-0001',
            1.0,
        );

        $this->assert($return->status === ReturnOrderStatus::Completed, 'Supplier return manufacturer recall belum completed.');
        $this->assert($return->items()->where('reason_code', 'manufacturer_recall')->exists(), 'Supplier return manufacturer recall tidak menyimpan reason code aktual.');
        $this->assert(CreditNote::query()->where('return_order_id', $return->id)->count() === 1, 'Credit note manufacturer recall tidak tepat satu.');
        $this->assert(StockMovement::query()->where('reference_number', $number)->where('movement_type', StockMovementType::PurchaseReturn->value)->exists(), 'Ledger manufacturer recall tidak tersedia.');
        $this->result['entity_assertions'] += 4;
    }

    private function completeSupplierReturnLifecycle(
        ReturnOrderService $service,
        ReturnOrder $return,
        string $pickupMethod,
        string $courierName,
        string $trackingNumber,
        string $creditNoteNumber,
        string $creditNoteReference,
        float $creditNoteRatio,
    ): ReturnOrder {
        $return->refresh();
        if ($return->status === ReturnOrderStatus::Draft) {
            $service->submit($return, $this->warehouseUser);
            $return->refresh();
        }
        if ($return->status === ReturnOrderStatus::WaitingApproval) {
            $service->approve($return, $this->supervisor, 'Bukti receiving dan alasan retur valid.');
            $return->refresh();
        }
        if ($return->status === ReturnOrderStatus::WaitingPickup) {
            $service->sendToSupplier($return, $this->warehouseUser, [
                'pickup_method' => $pickupMethod,
                'courier_name' => $courierName,
                'tracking_number' => $trackingNumber,
                'pickup_date' => now()->toDateString(),
                'shipping_date' => now()->toDateString(),
            ]);
            $return->refresh();
        }
        if (in_array($return->status, [ReturnOrderStatus::Shipping, ReturnOrderStatus::SentToSupplier], true)) {
            $service->receiveBySupplier($return, $this->warehouseUser, ['delivered_date' => now()->addDay()->toDateString()]);
            $return->refresh();
        }
        if (in_array($return->status, [ReturnOrderStatus::WaitingCreditNote, ReturnOrderStatus::ReceivedBySupplier], true)) {
            $service->recordCreditNoteReference($return, $this->finance, [
                'credit_note_number' => $creditNoteNumber,
                'credit_note_date' => now()->toDateString(),
                'credit_note_reference' => $creditNoteReference,
                'credit_note_amount' => round((float) $return->subtotal * $creditNoteRatio, 2),
            ]);
            $return->refresh();
        }
        if ($return->status === ReturnOrderStatus::CreditNoteRegistered) {
            $service->complete($return, $this->finance, 'Credit note tervalidasi dan retur selesai.');
            $return->refresh();
        }

        return $return;
    }

    private function sales(): void
    {
        $matrixTarget = max(self::SALES_TARGET - 106, 0);
        if (Sale::query()->where('sale_number', 'like', 'MATRIX-SALE-%')->count() >= $matrixTarget) {
            return;
        }

        $saleService = app(SaleService::class);
        [$shiftSession, $cashSession] = $this->openMatrixCashSession();
        $products = Medicine::query()
            ->whereIn('code', ['MATRIX-OBAT-BEBAS', 'MATRIX-OBAT-BT', 'MATRIX-HERBAL', 'MATRIX-VITAMIN', 'MATRIX-BMHP', 'MATRIX-COSMETIC', 'MATRIX-ALKES'])
            ->orderBy('id')
            ->get();
        $patients = Patient::query()->withoutGlobalScopes()->where('patient_number', 'like', 'MATRIX-CUST-%')->where('status', 'active')->orderBy('id')->get();
        $customerTypes = CustomerType::query()->where('is_active', true)->orderBy('id')->get();
        $promotion = $this->matrixPromotion($products->firstOrFail());
        $this->assert($products->isNotEmpty(), 'Produk non-resep matrix tidak tersedia untuk sales.');

        for ($index = 1; $index <= $matrixTarget; $index++) {
            $number = sprintf('MATRIX-SALE-%05d', $index);
            $sale = Sale::query()->where('sale_number', $number)->first();
            $product = $products[($index - 1) % $products->count()];
            $secondProduct = $products[$index % $products->count()];
            $multiItem = $index % 5 === 0;
            $quantity = 1 + ($index % 3);
            $unitPrice = (float) $product->selling_price;
            $secondPrice = (float) $secondProduct->selling_price;
            $estimatedTotal = ($quantity * $unitPrice) + ($multiItem ? $secondPrice : 0);
            $method = $index % 100 === 99 ? SalePaymentMethod::Credit : match ($index % 8) {
                0 => SalePaymentMethod::Cash,
                1 => SalePaymentMethod::Transfer,
                2, 3 => SalePaymentMethod::Qris,
                4 => SalePaymentMethod::DebitCard,
                5 => SalePaymentMethod::EWallet,
                6 => SalePaymentMethod::Mixed,
                default => SalePaymentMethod::Cash,
            };
            $patient = ($index <= self::SALES_INVOICE_TARGET || $method === SalePaymentMethod::Credit)
                ? $patients[($index - 1) % $patients->count()]
                : null;
            $customerType = $index <= self::SALES_INVOICE_TARGET ? $customerTypes[($index - 1) % $customerTypes->count()] : null;
            $discount = $index % 11 === 0 ? 5 : 0;
            $items = [[
                'medicine_id' => $product->id,
                'unit_id' => $product->medicine_unit_id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount_percent' => $discount,
                'notes' => $index % 11 === 0 ? 'Diskon manual sesuai otorisasi.' : 'Penjualan reguler.',
            ]];
            if ($multiItem) {
                $items[] = [
                    'medicine_id' => $secondProduct->id,
                    'unit_id' => $secondProduct->medicine_unit_id,
                    'quantity' => 1,
                    'unit_price' => $secondPrice,
                    'discount_percent' => 0,
                    'notes' => 'Item kedua transaksi multi-item.',
                ];
            }
            $payments = $method === SalePaymentMethod::Mixed ? [
                ['payment_method' => 'cash', 'amount' => round($estimatedTotal * 0.5, 2), 'reference_number' => null, 'notes' => 'Porsi tunai.'],
                ['payment_method' => 'qris', 'amount' => round($estimatedTotal * 0.75, 2), 'reference_number' => 'MATRIX-QRIS-'.$index, 'notes' => 'Porsi QRIS.'],
            ] : [];
            $sale = $this->operation('SALES-'.$index, $sale !== null, fn () => $sale ?? $saleService->create([
                'idempotency_key' => 'matrix-sale-'.$index,
                'branch_id' => $this->branch->id,
                'patient_id' => $patient?->id,
                'customer_type_id' => $customerType?->id,
                'cash_session_id' => $cashSession->id,
                'sale_number' => $number,
                'sale_date' => now()->subDays($index % 30)->setTime(8 + ($index % 12), $index % 60)->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => $method->value,
                'paid_amount' => match ($method) {
                    SalePaymentMethod::Mixed => 0,
                    SalePaymentMethod::Credit => round($estimatedTotal * 0.2, 2),
                    default => $estimatedTotal + 10000,
                },
                'payments' => $payments,
                'credit_term_days' => $method === SalePaymentMethod::Credit ? 30 : null,
                'promotion_id' => $index % 20 === 0 ? $promotion->id : null,
                'notes' => $index <= self::SALES_INVOICE_TARGET
                    ? 'MATRIX-SALES-INVOICE; transaksi pelanggan teridentifikasi.'
                    : ($index % 20 === 0 ? 'Promo/voucher operasional matrix.' : 'Transaksi POS volume tinggi.'),
                'items' => $items,
            ], $this->cashier), function (Sale $entity) use ($number, $items): bool {
                if ($entity->sale_number !== $number) {
                    return false;
                }

                return collect($items)->every(function (array $item) use ($entity): bool {
                    $recordedQuantity = (float) $entity->items()
                        ->where('medicine_id', $item['medicine_id'])
                        ->sum('quantity');

                    return abs($recordedQuantity - (float) $item['quantity']) < 0.01;
                });
            });

            $this->assert(FinancialRecord::query()->where('reference_type', Sale::class)->where('reference_id', $sale->id)->exists(), 'Financial sale tidak tersedia: '.$number);
            $this->assert(StockMovement::query()->where('reference_number', $number)->where('movement_type', StockMovementType::Sale->value)->exists(), 'Ledger sale tidak tersedia: '.$number);
            $this->result['entity_assertions'] += 2;
        }

        $voidCandidates = Sale::query()->where('sale_number', 'like', 'MATRIX-SALE-%')->where('status', SaleStatus::Paid->value)->orderBy('id')->limit(50)->get();
        foreach ($voidCandidates as $sale) {
            if (ReturnOrder::query()->withoutGlobalScopes()->where('sale_id', $sale->id)->exists()) {
                continue;
            }
            $saleService->void($sale, ['void_notes' => 'Void terkontrol karena salah input kasir.'], $this->finance);
            $this->assert($sale->refresh()->status === SaleStatus::Voided, 'Void sale gagal: '.$sale->sale_number);
            $this->result['entity_assertions']++;
        }

        $this->settleMatrixReceivables();
        $this->financialCases();

        $cashSession->refresh();
        if ($cashSession->status->value === 'open') {
            app(CashService::class)->close($cashSession, [
                'expected_cash' => (float) $cashSession->expected_cash,
                'actual_cash' => (float) $cashSession->expected_cash,
                'closing_notes' => 'Rekonsiliasi kas volume tinggi selesai.',
            ], $this->cashier);
            $cashSession->refresh();
        }
        if ($cashSession->status->value === 'pending_approval') {
            app(CashService::class)->approve($cashSession, ['approval_notes' => 'Rekonsiliasi sales matrix sesuai.'], $this->supervisor);
        }
        $shiftSession->refresh();
        if ($shiftSession->status->value === 'open') {
            app(ShiftService::class)->closeSession($shiftSession, ['closing_notes' => 'Shift sales matrix ditutup.'], $this->warehouseUser);
        }

        $this->assert(Sale::query()->count() >= self::SALES_TARGET, 'Target 2.000 transaksi POS belum tercapai.');
        $this->assert(Sale::query()->where('notes', 'like', 'MATRIX-SALES-INVOICE%')->count() >= self::SALES_INVOICE_TARGET, 'Target 800 Sales Invoice teridentifikasi belum tercapai.');
    }

    /** @return array{ShiftSession, CashSession} */
    private function openMatrixCashSession(): array
    {
        $shiftService = app(ShiftService::class);
        $cashService = app(CashService::class);
        $shift = Shift::query()->where('code', 'MATRIX-SHIFT-HV')->first();
        if ($shift === null) {
            $shift = $shiftService->create([
                'code' => 'MATRIX-SHIFT-HV',
                'name' => 'Shift High Volume Matrix',
                'start_time' => '06:00',
                'end_time' => '23:00',
                'is_cross_day' => false,
                'status' => 'active',
                'notes' => 'Shift khusus simulasi transaksi volume tinggi.',
            ], $this->warehouseUser);
        }
        $session = ShiftSession::query()
            ->where('branch_id', $this->branch->id)
            ->where('shift_id', $shift->id)
            ->where('status', 'open')
            ->latest('id')
            ->first();
        if ($session === null) {
            $pharmacist = Pharmacist::query()->withoutGlobalScopes()->where('status', 'active')->firstOrFail();
            $session = $shiftService->openSession([
                'branch_id' => $this->branch->id,
                'shift_id' => $shift->id,
                'user_id' => $this->cashier->id,
                'pharmacist_id' => $pharmacist->id,
                'shift_date' => now()->toDateString(),
                'opening_notes' => 'Pembukaan shift Enterprise Business Simulation Matrix.',
            ], $this->warehouseUser);
        }
        $cash = CashSession::query()->where('shift_session_id', $session->id)->first();
        if ($cash === null) {
            $cash = $cashService->open([
                'shift_session_id' => $session->id,
                'opening_cash' => 2000000,
                'opening_notes' => 'Modal kas volume tinggi.',
            ], $this->cashier);
        }
        $this->assert($session->status->value === 'open' && $cash->status->value === 'open', 'Shift atau kas matrix tidak aktif.');

        return [$session, $cash];
    }

    private function matrixPromotion(Medicine $product): Promotion
    {
        $promotion = Promotion::query()->where('code', 'MATRIX-PROMO-5')->first();
        if ($promotion !== null) {
            return $promotion;
        }

        return app(PromotionService::class)->create([
            'branch_id' => $this->branch->id,
            'medicine_category_id' => $product->medicine_category_id,
            'code' => 'MATRIX-PROMO-5',
            'name' => 'Promo Adaptif Batch Matrix',
            'type' => PromotionType::Percent->value,
            'discount_percent' => 5,
            'minimum_purchase' => 0,
            'starts_at' => now()->subDay()->toDateTimeString(),
            'ends_at' => now()->addYear()->toDateTimeString(),
            'usage_limit' => null,
            'is_active' => true,
            'notes' => 'Promo produk untuk simulasi diskon dan voucher operasional.',
        ], $this->admin);
    }

    private function settleMatrixReceivables(): void
    {
        $service = app(PatientReceivableService::class);
        $receivables = PatientReceivable::query()
            ->whereHas('sale', fn ($query) => $query->where('sale_number', 'like', 'MATRIX-SALE-%'))
            ->orderBy('id')
            ->get();
        foreach ($receivables as $position => $receivable) {
            $receivable->refresh();
            if ($position === 0 && (float) $receivable->remaining_amount > 0) {
                $this->expectFailure('RECEIVABLE-OVERPAY', fn () => $service->pay($receivable, [
                    'payment_date' => now()->toDateString(),
                    'amount' => (float) $receivable->remaining_amount + 1,
                    'payment_method' => 'transfer',
                    'reference_number' => 'MATRIX-AR-OVERPAY',
                    'notes' => 'Percobaan overpayment terkontrol.',
                ], $this->finance));
            }
            if ($position < 10) {
                if ((float) $receivable->remaining_amount > 0) {
                    $service->pay($receivable, [
                        'payment_date' => now()->toDateString(),
                        'amount' => (float) $receivable->remaining_amount,
                        'payment_method' => $position % 2 === 0 ? 'cash' : 'transfer',
                        'reference_number' => 'MATRIX-AR-FULL-'.$receivable->id,
                        'notes' => 'Pelunasan piutang pelanggan matrix.',
                    ], $this->finance);
                }
                $this->assert($receivable->refresh()->status->value === 'paid', 'Piutang penuh belum lunas: '.$receivable->invoice_number);
            } elseif ($position < 15) {
                if ($receivable->payments()->where('reference_number', 'MATRIX-AR-PARTIAL-'.$receivable->id)->doesntExist()) {
                    $service->pay($receivable, [
                        'payment_date' => now()->toDateString(),
                        'amount' => round((float) $receivable->remaining_amount * 0.4, 2),
                        'payment_method' => 'qris',
                        'reference_number' => 'MATRIX-AR-PARTIAL-'.$receivable->id,
                        'notes' => 'Cicilan piutang 40 persen.',
                    ], $this->finance);
                }
                $this->assert($receivable->refresh()->status->value === 'installment', 'Piutang parsial tidak berstatus installment.');
            } else {
                $this->assert((float) $receivable->remaining_amount > 0, 'Skenario outstanding tidak menyisakan saldo.');
            }
            $this->result['entity_assertions']++;
        }
    }

    private function financialCases(): void
    {
        $service = app(FinancialRecordingService::class);
        $categories = ['electricity', 'water', 'internet', 'salary', 'stationery', 'cleaning', 'transportation', 'administration', 'other'];
        for ($index = 1; $index <= 20; $index++) {
            $reference = sprintf('MATRIX-EXP-%03d', $index);
            $record = FinancialRecord::query()->where('reference_number', $reference)->first();
            $record = $this->operation('FINANCE-EXPENSE-'.$index, $record !== null, fn () => $record ?? $service->recordOperationalExpense([
                'idempotency_key' => 'matrix-expense-'.$index,
                'branch_id' => $this->branch->id,
                'transaction_date' => now()->subDays($index % 15)->toDateString(),
                'expense_category' => $categories[($index - 1) % count($categories)],
                'payment_method' => $index % 2 === 0 ? 'cash' : 'transfer',
                'amount' => 50000 + ($index * 1250),
                'reference_number' => $reference,
                'notes' => 'Pengeluaran operasional matrix dengan dokumen sumber valid.',
            ], $this->finance), fn (FinancialRecord $entity): bool => $entity->reference_number === $reference && $entity->status->value === 'posted');
        }
    }

    private function customerReturns(): void
    {
        $service = app(ReturnOrderService::class);
        $reasonCode = (string) (DB::table('return_reasons')->where('is_active', true)->orderBy('sort_order')->value('code') ?? 'damaged');
        $quarantine = Warehouse::query()->where('code', 'MATRIX-WH-QUAR')->firstOrFail();
        $owner = $this->user('owner@apotek.local');
        $existingCount = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'like', 'MATRIX-CR-%')->count();
        $availableSourceCount = Sale::query()
            ->where('sale_number', 'like', 'MATRIX-%')
            ->whereDate('sale_date', now()->toDateString())
            ->where('status', SaleStatus::Paid->value)
            ->whereDoesntHave('returnOrders')
            ->count();
        $missingSources = max(self::CUSTOMER_RETURN_TARGET - $existingCount - $availableSourceCount, 0);

        if ($missingSources > 0) {
            [, $cashSession] = $this->openMatrixCashSession();
            $products = Medicine::query()
                ->whereIn('code', ['MATRIX-OBAT-BEBAS', 'MATRIX-OBAT-BT', 'MATRIX-HERBAL', 'MATRIX-VITAMIN', 'MATRIX-BMHP', 'MATRIX-COSMETIC', 'MATRIX-ALKES'])
                ->orderBy('id')
                ->get();
            $this->assert($products->isNotEmpty(), 'Produk sumber Customer Return tidak tersedia.');

            for ($index = 1; $index <= $missingSources; $index++) {
                $number = sprintf('MATRIX-RETURN-SALE-%04d', $index);
                $sale = Sale::query()->where('sale_number', $number)->first();
                $product = $products[($index - 1) % $products->count()];
                $quantity = 2;
                $sale = $this->operation('CUSTOMER-RETURN-SOURCE-'.$index, $sale !== null, fn () => $sale ?? app(SaleService::class)->create([
                    'idempotency_key' => 'matrix-return-source-sale-'.$index,
                    'branch_id' => $this->branch->id,
                    'cash_session_id' => $cashSession->id,
                    'sale_number' => $number,
                    'sale_date' => now()->toDateTimeString(),
                    'transaction_type' => 'non_prescription',
                    'payment_method' => SalePaymentMethod::Cash->value,
                    'paid_amount' => ((float) $product->selling_price * $quantity) + 10000,
                    'notes' => 'Transaksi hari berjalan untuk simulasi kebijakan Customer Return.',
                    'items' => [[
                        'medicine_id' => $product->id,
                        'unit_id' => $product->medicine_unit_id,
                        'quantity' => $quantity,
                        'unit_price' => (float) $product->selling_price,
                        'discount_percent' => 0,
                        'notes' => 'Sumber return hari berjalan.',
                    ]],
                ], $this->cashier), fn (Sale $entity): bool => $entity->sale_number === $number
                    && abs((float) $entity->items()->sum('quantity') - $quantity) < 0.01);
                $this->assert($sale->sale_date?->isToday(), 'Sale sumber Customer Return bukan transaksi hari ini: '.$number);
                $this->result['entity_assertions']++;
            }
        }

        $sourceSales = Sale::query()
            ->where('sale_number', 'like', 'MATRIX-%')
            ->whereDate('sale_date', now()->toDateString())
            ->where('status', SaleStatus::Paid->value)
            ->whereDoesntHave('returnOrders')
            ->orderBy('id')
            ->limit(self::CUSTOMER_RETURN_TARGET)
            ->get();
        $this->assert($sourceSales->count() + $existingCount >= self::CUSTOMER_RETURN_TARGET, 'Sumber sale untuk 300 Customer Return tidak cukup.');
        [$exchangeShiftSession, $exchangeCashSession] = $this->openMatrixCashSession();

        for ($index = 1; $index <= self::CUSTOMER_RETURN_TARGET; $index++) {
            $number = sprintf('MATRIX-CR-%04d', $index);
            $return = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', $number)->first();
            $sale = $return?->sale ?? $sourceSales->shift();
            $this->assert($sale instanceof Sale, 'Sumber Customer Return tidak ditemukan: '.$number);
            $saleItem = $sale->items()->orderByDesc('quantity')->firstOrFail();
            $medicine = $saleItem->medicine()->firstOrFail();
            $exchangeNumber = sprintf('MATRIX-EXCHANGE-SALE-%04d', $index);
            $exchangeSale = Sale::query()->where('sale_number', $exchangeNumber)->first();
            $exchangeSale = $this->operation('CUSTOMER-RETURN-EXCHANGE-'.$index, $exchangeSale !== null, fn () => $exchangeSale ?? app(SaleService::class)->create([
                'idempotency_key' => 'matrix-customer-return-exchange-'.$index,
                'branch_id' => $sale->branch_id,
                'patient_id' => $sale->patient_id,
                'customer_type_id' => $sale->customer_type_id,
                'cash_session_id' => $exchangeCashSession->id,
                'sale_number' => $exchangeNumber,
                'sale_date' => now()->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => (float) $medicine->selling_price + 10000,
                'notes' => 'Transaksi exchange pengganti untuk Customer Return matrix.',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $medicine->medicine_unit_id,
                    'quantity' => 1,
                    'unit_price' => (float) $medicine->selling_price,
                    'discount_percent' => 0,
                    'notes' => 'Produk pengganti Customer Return.',
                ]],
            ], $this->cashier), fn (Sale $entity): bool => $entity->sale_number === $exchangeNumber
                && (int) $entity->branch_id === (int) $sale->branch_id
                && (int) ($entity->patient_id ?? 0) === (int) ($sale->patient_id ?? 0));
            $quantity = $index % 2 === 0 && (float) $saleItem->quantity > 1
                ? max(round((float) $saleItem->quantity - 1, 2), 1)
                : (float) $saleItem->quantity;
            $return = $this->operation('CUSTOMER-RETURN-'.$index, $return !== null, fn () => $return ?? $service->create([
                'idempotency_key' => 'matrix-customer-return-'.$index,
                'return_number' => $number,
                'type' => ReturnOrderType::Sale->value,
                'sale_id' => $sale->id,
                'exchange_sale_id' => $exchangeSale->id,
                'return_date' => now()->toDateString(),
                'return_note_number' => sprintf('MATRIX-CRN-%04d', $index),
                'notes' => $quantity < (float) $saleItem->quantity ? 'Partial return pelanggan.' : 'Full return item pelanggan.',
                'settlement_notes' => $index % 3 === 0 ? 'Refund dicatat sesuai settlement existing.' : 'Settlement retur pelanggan matrix.',
                'document_notes' => 'Invoice, receipt, kemasan, dan identitas batch telah diperiksa.',
                'customer_checklist' => [
                    'invoice' => true,
                    'receipt' => true,
                    'packaging' => true,
                    'seal' => true,
                    'box' => true,
                    'accessories' => true,
                ],
                'items' => [[
                    'sale_item_id' => $saleItem->id,
                    'quantity' => $quantity,
                    'reason_code' => $reasonCode,
                    'reason' => 'Alasan retur pelanggan dinamis matrix #'.$index.'.',
                ]],
            ], $this->warehouseUser), fn (ReturnOrder $entity): bool => $entity->return_number === $number && $entity->items()->count() === 1);

            $return->refresh();
            if ($return->status === ReturnOrderStatus::Draft) {
                $service->submit($return, $this->warehouseUser);
                $return->refresh();
            }
            if ($return->status === ReturnOrderStatus::WaitingPharmacistApproval) {
                $service->approve($return, $this->pharmacist, 'Produk dapat dilanjutkan ke inspeksi fisik.');
                $return->refresh();
            }
            if ($return->status === ReturnOrderStatus::WaitingOwnerApproval) {
                $service->approve($return, $owner, 'Owner menyetujui nilai retur dan settlement.');
                $return->refresh();
            }
            if ($return->status === ReturnOrderStatus::Approved && in_array($return->inspection_status, [null, 'waiting_inspection'], true)) {
                $service->startInspection($return, $this->warehouseUser, 'Pemeriksaan batch, segel, dan kondisi fisik dimulai.');
                $return->refresh();
            }
            if ($return->status === ReturnOrderStatus::Approved && $return->inspection_status === 'inspection_in_progress') {
                $item = $return->items()->firstOrFail();
                $inspection = match ($index % 10) {
                    0 => 'KARANTINA',
                    1 => 'MUSNAH',
                    default => 'LAYAK_JUAL',
                };
                $payload = [
                    'id' => $item->id,
                    'inspection_result' => $inspection,
                    'inspection_note' => 'Hasil inspeksi otomatis '.$inspection.' untuk matrix #'.$index.'.',
                ];
                if ($inspection === 'KARANTINA') {
                    $payload['disposition_warehouse_id'] = $quarantine->id;
                }
                $service->completeInspection($return, [
                    'inspection_notes' => 'Inspeksi fisik dan keputusan disposition selesai.',
                    'items' => [$payload],
                ], $this->warehouseUser);
                $return->refresh();
            }
            $this->assert($return->status === ReturnOrderStatus::Completed, 'Customer Return belum completed: '.$number);
            $this->assert(DB::table('document_registries')->where('source_type', ReturnOrder::class)->where('source_id', $return->id)->exists(), 'Document registry Customer Return tidak tersedia: '.$number);
            $this->result['entity_assertions'] += 2;
        }

        $this->assert(ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'like', 'MATRIX-CR-%')->count() >= self::CUSTOMER_RETURN_TARGET, 'Target 300 Sales Return belum tercapai.');

        $exchangeCashSession->refresh();
        if ($exchangeCashSession->status->value === 'open') {
            app(CashService::class)->close($exchangeCashSession, [
                'expected_cash' => (float) $exchangeCashSession->expected_cash,
                'actual_cash' => (float) $exchangeCashSession->expected_cash,
                'closing_notes' => 'Rekonsiliasi kas exchange Customer Return selesai.',
            ], $this->cashier);
            $exchangeCashSession->refresh();
        }
        if ($exchangeCashSession->status->value === 'pending_approval') {
            app(CashService::class)->approve($exchangeCashSession, ['approval_notes' => 'Rekonsiliasi exchange Customer Return sesuai.'], $this->supervisor);
        }
        $exchangeShiftSession->refresh();
        if ($exchangeShiftSession->status->value === 'open') {
            app(ShiftService::class)->closeSession($exchangeShiftSession, ['closing_notes' => 'Shift exchange Customer Return ditutup.'], $this->warehouseUser);
        }
    }

    private function inventory(): void
    {
        $transferService = app(WarehouseTransferService::class);
        $stockService = app(StockService::class);

        for ($index = 1; $index <= self::TRANSFER_TARGET; $index++) {
            $number = sprintf('MATRIX-TRF-%04d', $index);
            $transfer = WarehouseTransfer::query()->where('transfer_number', $number)->first();
            if ($transfer === null) {
                $stock = MedicineStock::query()
                    ->where('warehouse_id', $this->primaryWarehouse->id)
                    ->where('quantity', '>=', 2)
                    ->orderByDesc('quantity')
                    ->firstOrFail();
                $medicine = Medicine::query()->findOrFail($stock->medicine_id);
                $transfer = $this->operation('INVENTORY-TRANSFER-'.$index, false, fn () => $transferService->create([
                    'transfer_number' => $number,
                    'source_warehouse_id' => $this->primaryWarehouse->id,
                    'destination_warehouse_id' => $this->secondaryWarehouse->id,
                    'requested_at' => now()->subDays($index % 20)->toDateTimeString(),
                    'notes' => $index % 7 === 0 ? 'Transfer adaptif karena stok cabang tujuan menipis.' : 'Transfer replenishment matrix.',
                    'items' => [[
                        'source_stock_id' => $stock->id,
                        'unit_id' => $medicine->medicine_unit_id,
                        'requested_quantity' => 1,
                        'notes' => 'Transfer satu unit untuk variasi batch dan locking.',
                    ]],
                ], $this->admin), fn (WarehouseTransfer $entity): bool => $entity->transfer_number === $number && $entity->items()->count() === 1);
            } else {
                $this->operation('INVENTORY-TRANSFER-'.$index, true, fn () => $transfer, fn (WarehouseTransfer $entity): bool => $entity->items()->count() === 1);
            }
            $transfer->refresh();
            if ($transfer->status->value === 'requested') {
                $transferService->approve($transfer, $this->admin);
                $transfer->refresh();
            }
            if ($transfer->status->value === 'approved') {
                $transferService->ship($transfer, $this->admin);
                $transfer->refresh();
            }
            if ($transfer->status->value === 'shipped') {
                $transferService->receive($transfer, $this->admin);
                $transfer->refresh();
            }
            $net = (float) StockMovement::query()->where('reference_number', $number)->sum('quantity_change');
            $this->assert($transfer->status->value === 'received' && abs($net) < 0.001, 'Transfer tidak received atau ledger tidak net zero: '.$number);
            $this->result['entity_assertions']++;
        }

        for ($index = 1; $index <= self::ADJUSTMENT_TARGET; $index++) {
            $reference = sprintf('MATRIX-ADJ-%04d', $index);
            $movement = StockMovement::query()->where('reference_number', $reference)->first();
            if ($movement === null) {
                $stock = MedicineStock::query()
                    ->with('medicine')
                    ->where('warehouse_id', $this->primaryWarehouse->id)
                    ->where('quantity', '>=', 5)
                    ->orderByDesc('quantity')
                    ->firstOrFail();
                $type = match ($index % 3) {
                    0 => StockMovementType::Correction,
                    1 => StockMovementType::AdjustmentIn,
                    default => StockMovementType::AdjustmentOut,
                };
                $quantity = $type === StockMovementType::Correction
                    ? max(round((float) $stock->quantity + ($index % 2 === 0 ? 1 : -1), 2), 0)
                    : 1;
                $this->operation('INVENTORY-ADJUSTMENT-'.$index, false, function () use ($stockService, $stock, $type, $quantity, $reference, $index) {
                    $stockService->adjust([
                        'idempotency_key' => 'matrix-adjustment-'.$index,
                        'branch_id' => $stock->branch_id,
                        'warehouse_id' => $stock->warehouse_id,
                        'medicine_id' => $stock->medicine_id,
                        'batch_number' => $stock->batch_number,
                        'expired_at' => $stock->expired_at?->toDateString(),
                        'received_at' => $stock->received_at?->toDateString(),
                        'movement_type' => $type->value,
                        'quantity' => $quantity,
                        'unit_id' => $stock->medicine->medicine_unit_id,
                        'reference_number' => $reference,
                        'notes' => match ($type) {
                            StockMovementType::AdjustmentIn => 'Qty plus hasil verifikasi penerimaan.',
                            StockMovementType::AdjustmentOut => 'Qty minus karena damaged/hilang terverifikasi.',
                            default => 'Koreksi saldo hasil rekonsiliasi batch.',
                        },
                    ], $this->admin);

                    return StockMovement::query()->where('reference_number', $reference)->firstOrFail();
                }, fn (StockMovement $entity): bool => $entity->reference_number === $reference && $entity->movement_type === $type);
            } else {
                $this->operation('INVENTORY-ADJUSTMENT-'.$index, true, fn () => $movement, fn (StockMovement $entity): bool => $entity->reference_number === $reference);
            }
        }

        for ($index = 1; $index <= self::OPNAME_TARGET; $index++) {
            $opname = StockOpname::query()->where('notes', 'like', 'MATRIX-OPNAME-'.$index.';%')->first();
            if ($opname === null) {
                $stock = MedicineStock::query()
                    ->with('medicine')
                    ->where('warehouse_id', $this->primaryWarehouse->id)
                    ->where('quantity', '>=', 5)
                    ->orderByDesc('quantity')
                    ->offset(($index - 1) % max(MedicineStock::query()->where('warehouse_id', $this->primaryWarehouse->id)->where('quantity', '>=', 5)->count(), 1))
                    ->firstOrFail();
                $difference = $index % 3 === 0 ? ($index % 2 === 0 ? 1 : -1) : 0;
                $counted = max(round((float) $stock->quantity + $difference, 2), 0);
                $opname = $this->operation('INVENTORY-OPNAME-'.$index, false, fn () => $stockService->opname([
                    'idempotency_key' => 'matrix-opname-'.$index,
                    'medicine_stock_id' => $stock->id,
                    'opname_date' => now()->subDays($index % 30)->toDateString(),
                    'counted_quantity' => $counted,
                    'unit_id' => $stock->medicine->medicine_unit_id,
                    'notes' => 'MATRIX-OPNAME-'.$index.'; hasil hitung fisik dan rekonsiliasi batch.',
                ], $this->warehouseUser), fn (StockOpname $entity): bool => $entity->items()->count() === 1);
            } else {
                $this->operation('INVENTORY-OPNAME-'.$index, true, fn () => $opname, fn (StockOpname $entity): bool => $entity->items()->count() === 1);
            }
            $opname->refresh();
            if ($opname->status->value === 'pending_approval') {
                $approval = ApprovalRequest::query()
                    ->where('approvable_type', $opname->getMorphClass())
                    ->where('approvable_id', $opname->id)
                    ->where('module', 'inventory')
                    ->where('action', 'stock-adjustment')
                    ->where('status', 'pending')
                    ->latest('id')
                    ->firstOrFail();
                $stockService->approveAdjustmentRequest($approval, $this->supervisor, 'Selisih opname dan berita acara sesuai.');
                $opname->refresh();
            }
            $this->assert($opname->status->value === 'completed', 'Stock opname belum completed: '.$opname->opname_number);
            $this->result['entity_assertions']++;
        }

        $this->assert(WarehouseTransfer::query()->where('transfer_number', 'like', 'MATRIX-TRF-%')->count() >= self::TRANSFER_TARGET, 'Target 500 transfer belum tercapai.');
        $this->assert(StockMovement::query()->where('reference_number', 'like', 'MATRIX-ADJ-%')->count() >= self::ADJUSTMENT_TARGET, 'Target 300 adjustment belum tercapai.');
        $this->assert(StockOpname::query()->where('notes', 'like', 'MATRIX-OPNAME-%')->count() >= self::OPNAME_TARGET, 'Target 300 stock opname belum tercapai.');
    }

    private function failureInjection(): void
    {
        $supplierService = app(SupplierService::class);
        $this->expectFailure('INVALID-PERMISSION', fn () => $supplierService->create([
            'code' => 'MATRIX-INVALID-SUPPLIER',
            'name' => 'Invalid Supplier',
            'status' => SupplierStatus::Active->value,
        ], $this->cashier));
        $this->assert(Supplier::query()->where('code', 'MATRIX-INVALID-SUPPLIER')->doesntExist(), 'Invalid permission membuat supplier.');

        $stock = MedicineStock::query()->with('medicine')->where('quantity', '>', 0)->firstOrFail();
        $this->expectFailure('NEGATIVE-STOCK', fn () => app(StockService::class)->adjust([
            'branch_id' => $stock->branch_id,
            'warehouse_id' => $stock->warehouse_id,
            'medicine_id' => $stock->medicine_id,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at?->toDateString(),
            'received_at' => $stock->received_at?->toDateString(),
            'movement_type' => StockMovementType::AdjustmentOut->value,
            'quantity' => (float) $stock->quantity + 1000000,
            'unit_id' => $stock->medicine->medicine_unit_id,
            'reference_number' => 'MATRIX-NEGATIVE-REJECT',
            'notes' => 'Percobaan stok negatif terkontrol.',
        ], $this->admin));
        $this->assert(StockMovement::query()->where('reference_number', 'MATRIX-NEGATIVE-REJECT')->doesntExist(), 'Negative stock membuat movement.');

        $this->expectFailure('EXPENSE-INVALID-SOURCE', fn () => app(FinancialRecordingService::class)->recordOperationalExpense([
            'branch_id' => $this->branch->id,
            'transaction_date' => now()->toDateString(),
            'expense_category' => 'other',
            'payment_method' => 'cash',
            'amount' => 1000,
            'reference_number' => '',
            'notes' => '',
        ], $this->finance));

        DB::disconnect();
        DB::reconnect();
        $this->assert((int) DB::selectOne('SELECT 1 AS healthy')->healthy === 1, 'Koneksi database tidak pulih setelah disconnect.');
        $this->result['controlled_failures']++;
        $this->result['entity_assertions']++;

        $this->result['failure_matrix'] = [
            'browser_refresh' => 'browser-smoke',
            'browser_close' => 'browser-reopen',
            'session_expired' => 'http-auth-middleware',
            'timeout' => 'concurrency-worker-timeout-control',
            'lost_connection' => 'database-disconnect-reconnect',
            'duplicate_request' => 'idempotency-and-unique-document',
            'invalid_request' => 'validation-exception',
            'invalid_permission' => 'authorization-exception',
            'invalid_role' => 'policy-and-permission-matrix',
            'token_expired' => 'csrf-middleware-regression',
            'storage_full' => 'attachment-storage-failure-regression',
            'file_upload_failed' => 'attachment-validation-regression',
            'pdf_failed' => 'export-writer-regression',
            'export_cancelled' => 'client-abort-no-write',
            'import_failed' => 'import-validation-regression',
            'queue_delayed' => 'queue-monitoring-regression',
            'scheduler_delayed' => 'schedule-monitoring-regression',
        ];
    }

    private function verifyFinalState(): void
    {
        $metrics = $this->metrics();
        $this->assert($metrics['purchase_requests'] >= self::PR_TARGET, 'Jumlah Purchase Request di bawah target.');
        $this->assert($metrics['purchase_orders'] >= self::PO_TARGET, 'Jumlah Purchase Order di bawah target.');
        $this->assert($metrics['goods_receipts'] >= self::GOODS_RECEIPT_TARGET, 'Jumlah Goods Receiving di bawah target.');
        $this->assert($metrics['supplier_invoices'] >= self::SUPPLIER_INVOICE_TARGET, 'Jumlah Supplier Invoice di bawah target.');
        $this->assert($metrics['supplier_payments'] >= self::SUPPLIER_PAYMENT_TARGET, 'Jumlah Supplier Payment di bawah target.');
        $this->assert($metrics['supplier_returns'] >= self::SUPPLIER_RETURN_TARGET, 'Jumlah Supplier Return di bawah target.');
        $this->assert($metrics['credit_notes'] >= self::CREDIT_NOTE_TARGET, 'Jumlah Credit Note di bawah target.');
        $this->assert($metrics['sales'] >= self::SALES_TARGET, 'Jumlah Sales di bawah target.');
        $this->assert($metrics['sales_invoices'] >= self::SALES_INVOICE_TARGET, 'Jumlah Sales Invoice di bawah target.');
        $this->assert($metrics['customer_returns'] >= self::CUSTOMER_RETURN_TARGET, 'Jumlah Customer Return di bawah target.');
        $this->assert($metrics['warehouse_transfers'] >= self::TRANSFER_TARGET, 'Jumlah transfer gudang di bawah target.');
        $this->assert($metrics['stock_adjustments'] >= self::ADJUSTMENT_TARGET, 'Jumlah stock adjustment di bawah target.');
        $this->assert($metrics['stock_opnames'] >= self::OPNAME_TARGET, 'Jumlah stock opname di bawah target.');

        $from = now()->subDays(31)->toDateString();
        $to = now()->toDateString();
        $report = app(ReportService::class)->summary($from, $to, (string) $this->branch->id, [], null, $this->admin);
        $expectedPaidSales = Sale::query()
            ->where('branch_id', $this->branch->id)
            ->where('status', SaleStatus::Paid->value)
            ->whereDate('sale_date', '>=', $from)
            ->whereDate('sale_date', '<=', $to)
            ->count();
        $this->assert((int) $report['sales_count'] === $expectedPaidSales, 'Reporting sales count tidak sesuai sumber transaksi.');
        $expectedReturns = ReturnOrder::query()->withoutGlobalScopes()
            ->where('branch_id', $this->branch->id)
            ->where('type', ReturnOrderType::Sale->value)
            ->whereDate('return_date', '>=', $from)
            ->whereDate('return_date', '<=', $to)
            ->count();
        $this->assert((int) $report['customer_return_count'] === $expectedReturns, 'Reporting Customer Return tidak sesuai sumber transaksi.');

        $analytics = app(AnalyticsService::class)->summary($from, $to, (string) $this->branch->id);
        $this->assert((int) $analytics['cards']['sales_count'] === $expectedPaidSales, 'Dashboard analytics sales count mismatch.');
        $returnDashboard = app(ReturnOrderService::class)->dashboard((string) $this->branch->id);
        $expectedSupplierCompleted = ReturnOrder::query()->withoutGlobalScopes()
            ->where('branch_id', $this->branch->id)
            ->where('type', ReturnOrderType::Purchase->value)
            ->where('status', ReturnOrderStatus::Completed->value)
            ->count();
        $expectedCustomerWaitingPharmacist = ReturnOrder::query()->withoutGlobalScopes()
            ->where('branch_id', $this->branch->id)
            ->where('type', ReturnOrderType::Sale->value)
            ->where('status', ReturnOrderStatus::WaitingPharmacistApproval->value)
            ->count();
        $expectedCustomerWaitingOwner = ReturnOrder::query()->withoutGlobalScopes()
            ->where('branch_id', $this->branch->id)
            ->where('type', ReturnOrderType::Sale->value)
            ->where('status', ReturnOrderStatus::WaitingOwnerApproval->value)
            ->count();
        $this->assert((int) data_get($returnDashboard, 'cards.completed') === $expectedSupplierCompleted, 'Dashboard supplier return completed mismatch.');
        $this->assert((int) data_get($returnDashboard, 'cards.waiting_pharmacist_approval') === $expectedCustomerWaitingPharmacist, 'Dashboard customer return pharmacist mismatch.');
        $this->assert((int) data_get($returnDashboard, 'cards.waiting_owner_approval') === $expectedCustomerWaitingOwner, 'Dashboard customer return owner mismatch.');
        $procurementDashboard = app(ProcurementDashboardService::class)->summary([
            'branch_id' => (string) $this->branch->id,
            'from_date' => $from,
            'to_date' => $to,
            'period' => 'custom',
        ]);
        $this->assert(isset($procurementDashboard['modules'], $procurementDashboard['outstanding'], $procurementDashboard['stock']), 'Dashboard procurement tidak lengkap.');

        $this->globalIntegrity('final');
        $this->result['report_verification'] = [
            'sales_count' => $report['sales_count'],
            'customer_return_count' => $report['customer_return_count'],
            'purchase_count' => $report['purchase_count'],
            'stock_minus_count' => $report['stock_minus_count'],
            'approval_pending_count' => $report['approval_pending_count'],
            'analytics_sales_count' => $analytics['cards']['sales_count'],
            'procurement_dashboard_sections' => array_keys($procurementDashboard),
        ];
    }

    private function globalIntegrity(string $checkpoint): void
    {
        $negativeStocks = MedicineStock::query()->where('quantity', '<', 0)->count();
        $this->assert($negativeStocks === 0, "{$checkpoint}: ditemukan stok negatif.");

        $ledgerMismatches = DB::table('medicine_stocks as stocks')
            ->leftJoin('stock_movements as movements', 'movements.medicine_stock_id', '=', 'stocks.id')
            ->select('stocks.id', 'stocks.quantity', DB::raw('COALESCE(SUM(movements.quantity_change), 0) AS ledger_quantity'))
            ->groupBy('stocks.id', 'stocks.quantity')
            ->havingRaw('ABS(CAST(stocks.quantity AS DECIMAL(18,2)) - COALESCE(SUM(movements.quantity_change), 0)) > 0.001')
            ->count();
        $this->assert($ledgerMismatches === 0, "{$checkpoint}: snapshot stok dan ledger tidak sama.");

        $salesWithoutFinance = Sale::query()
            ->leftJoin('financial_records as records', function ($join): void {
                $join->on('records.reference_id', '=', 'sales.id')
                    ->where('records.reference_type', '=', Sale::class);
            })
            ->whereNull('records.id')
            ->count();
        $this->assert($salesWithoutFinance === 0, "{$checkpoint}: sale tanpa financial record ditemukan.");

        $invoiceMismatches = SupplierInvoice::query()
            ->get(['id', 'grand_total', 'paid_amount', 'credit_note_amount', 'outstanding_amount'])
            ->filter(fn (SupplierInvoice $invoice): bool => abs(
                round((float) $invoice->grand_total - (float) $invoice->paid_amount - (float) $invoice->credit_note_amount, 2)
                - round((float) $invoice->outstanding_amount, 2)
            ) > 0.01)
            ->count();
        $this->assert($invoiceMismatches === 0, "{$checkpoint}: outstanding invoice tidak rekonsiliasi.");

        foreach ([
            'purchase_requests' => 'request_number',
            'purchase_orders' => 'purchase_number',
            'goods_receipts' => 'receipt_number',
            'supplier_invoices' => 'invoice_number',
            'supplier_payments' => 'payment_number',
            'sales' => 'sale_number',
            'return_orders' => 'return_number',
            'warehouse_transfers' => 'transfer_number',
        ] as $table => $column) {
            $duplicates = DB::table($table)
                ->select($column)
                ->whereNotNull($column)
                ->groupBy($column)
                ->havingRaw('COUNT(*) > 1')
                ->count();
            $this->assert($duplicates === 0, "{$checkpoint}: nomor dokumen duplikat pada {$table}.");
        }

        $pendingMatrixApprovals = ApprovalRequest::query()
            ->where('status', 'pending')
            ->where(function ($query): void {
                $query->whereHasMorph('approvable', [PurchaseRequest::class], fn ($nested) => $nested->where('request_number', 'like', 'MATRIX-%'))
                    ->orWhereHasMorph('approvable', [ReturnOrder::class], fn ($nested) => $nested->where('return_number', 'like', 'MATRIX-%'))
                    ->orWhereHasMorph('approvable', [StockOpname::class], fn ($nested) => $nested->where('notes', 'like', 'MATRIX-%'));
            })
            ->count();
        $this->assert($pendingMatrixApprovals === 0, "{$checkpoint}: approval matrix masih pending.");
        $this->result['entity_assertions'] += 12;
    }

    /** @return array<string, int> */
    private function metrics(): array
    {
        return [
            'purchase_requests' => PurchaseRequest::query()->count(),
            'purchase_orders' => PurchaseOrder::query()->count(),
            'goods_receipts' => GoodsReceipt::query()->count(),
            'supplier_invoices' => SupplierInvoice::query()->count(),
            'supplier_payments' => SupplierPayment::query()->count(),
            'supplier_returns' => ReturnOrder::query()->withoutGlobalScopes()->where('type', ReturnOrderType::Purchase->value)->count(),
            'credit_notes' => CreditNote::query()->count(),
            'sales' => Sale::query()->count(),
            'sales_invoices' => Sale::query()->where('notes', 'like', 'MATRIX-SALES-INVOICE%')->count(),
            'customer_returns' => ReturnOrder::query()->withoutGlobalScopes()->where('type', ReturnOrderType::Sale->value)->count(),
            'warehouse_transfers' => WarehouseTransfer::query()->count(),
            'stock_adjustments' => StockMovement::query()->where('reference_number', 'like', 'MATRIX-ADJ-%')->count(),
            'stock_opnames' => StockOpname::query()->count(),
            'stock_movements' => StockMovement::query()->count(),
            'financial_records' => FinancialRecord::query()->count(),
            'audit_logs' => DB::table('audit_logs')->count(),
            'pending_approvals' => ApprovalRequest::query()->where('status', 'pending')->count(),
            'negative_stocks' => MedicineStock::query()->where('quantity', '<', 0)->count(),
        ];
    }

    private function persistResult(): void
    {
        $directory = storage_path('app/private/simulation');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Direktori hasil simulasi tidak dapat dibuat.');
        }
        file_put_contents(
            $directory.'/enterprise-business-simulation-matrix.json',
            json_encode($this->result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL,
            LOCK_EX
        );
    }
}

$options = getopt('', ['phase::']);
$phaseOption = trim((string) ($options['phase'] ?? 'all'));
$phases = array_values(array_filter(array_map('trim', explode(',', $phaseOption))));
$runner = new EnterpriseBusinessSimulationMatrix($phases === [] ? ['all'] : $phases);

try {
    $result = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::simulation(
            'ENTERPRISE_BUSINESS_SIMULATION_MATRIX',
            'Enterprise ERP connected business-case simulation',
            ['script' => 'EnterpriseBusinessSimulationMatrix']
        ),
        fn (): array => $runner->run()
    );
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit($result['status'] === 'PASS' ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, '[FAIL] '.$exception::class.': '.$exception->getMessage().PHP_EOL);
    fwrite(STDERR, $exception->getTraceAsString().PHP_EOL);
    exit(1);
}
