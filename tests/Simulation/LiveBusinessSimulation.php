<?php

declare(strict_types=1);

use App\Enums\BranchStatus;
use App\Enums\OpeningStockSource;
use App\Enums\PharmacistStatus;
use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\ShiftStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierStatus;
use App\Enums\TaxClass;
use App\Enums\UserStatus;
use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\ApprovalRequest;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\DosageForm;
use App\Models\FinancialRecord;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\GoodsReceipt;
use App\Models\OpeningStock;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\Pharmacist;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use App\Models\WarehouseTransfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);
ini_set('memory_limit', '1536M');

final class LiveBusinessSimulationHarness extends Tests\TestCase
{
    /** @var list<array<string, mixed>> */
    private array $results = [];

    private string $csrfToken;

    public function bootHarness(): void
    {
        $this->setUp();
        DB::disableQueryLog();
        $this->csrfToken = Str::random(40);
    }

    public function scenario(
        string $id,
        string $description,
        ?User $actor,
        string $method,
        string $routeName,
        array $routeParameters = [],
        array $payload = [],
        array $expectedStatuses = [200]
    ): TestResponse {
        $startedAt = microtime(true);
        if ($actor === null) {
            $this->app['auth']->guard()->logout();
        } else {
            $this->actingAs($actor);
        }

        $this->withSession([
            '_token' => $this->csrfToken,
            'auth_last_activity' => now()->timestamp,
        ])->withHeader('X-CSRF-TOKEN', $this->csrfToken);

        if (strtoupper($method) !== 'GET') {
            $payload = ['_token' => $this->csrfToken, ...$payload];
        }

        $response = match (strtoupper($method)) {
            'GET' => $this->getJson(route($routeName, $routeParameters)),
            'POST' => $this->postJson(route($routeName, $routeParameters), $payload),
            'PUT' => $this->putJson(route($routeName, $routeParameters), $payload),
            'PATCH' => $this->patchJson(route($routeName, $routeParameters), $payload),
            'DELETE' => $this->deleteJson(route($routeName, $routeParameters), $payload),
            default => throw new InvalidArgumentException("HTTP method {$method} tidak didukung."),
        };

        $status = $response->getStatusCode();
        $passed = in_array($status, $expectedStatuses, true);
        $isJson = str_contains(strtolower((string) $response->headers->get('Content-Type')), 'json');
        $this->results[] = [
            'id' => $id,
            'description' => $description,
            'actor' => $actor?->email ?? 'guest',
            'method' => strtoupper($method),
            'route' => $routeName,
            'status' => $status,
            'expected' => $expectedStatuses,
            'passed' => $passed,
            'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            'message' => $isJson ? $response->json('message') : null,
            'errors' => $passed || ! $isJson ? null : $response->json('errors'),
        ];
        if (count($this->results) % 25 === 0) {
            gc_collect_cycles();
        }

        if (! $passed) {
            throw new RuntimeException(sprintf(
                '%s gagal: HTTP %d, expected %s, body %s',
                $id,
                $status,
                implode('/', $expectedStatuses),
                $response->getContent()
            ));
        }

        return $response;
    }

    /** @return list<array<string, mixed>> */
    public function results(): array
    {
        return $this->results;
    }
}

$harness = new LiveBusinessSimulationHarness('runTest');
$harness->bootHarness();

try {
    $admin = User::query()->where('email', 'admin.simulasi@apotek.local')->firstOrFail();
    $initialAdminPassword = (string) getenv('INITIAL_ADMIN_PASSWORD');
    if ($initialAdminPassword === '') {
        throw new RuntimeException('INITIAL_ADMIN_PASSWORD wajib tersedia untuk simulasi greenfield.');
    }
    $rotatedAdminPassword = $initialAdminPassword.'-Rotated';

    $harness->scenario(
        'SIM-AUTH-INITIAL-LOGIN',
        'Admin bootstrap login menggunakan kredensial instalasi baru',
        null,
        'POST',
        'login.store',
        payload: [
            'email' => $admin->email,
            'password' => $initialAdminPassword,
        ],
        expectedStatuses: [200]
    );
    $harness->scenario(
        'SIM-AUTH-FORCED-PASSWORD-CHANGE',
        'Admin bootstrap mengganti password sebelum mengakses operasional',
        $admin,
        'PUT',
        'password.force.update',
        payload: [
            'current_password' => $initialAdminPassword,
            'password' => $rotatedAdminPassword,
            'password_confirmation' => $rotatedAdminPassword,
        ],
        expectedStatuses: [200]
    );
    $admin->refresh();
    if ($admin->force_password_change || $admin->password_changed_at === null) {
        throw new RuntimeException('Perubahan password wajib admin greenfield tidak tersimpan.');
    }

    $branchPayload = [
        'code' => 'APT-SBY-01',
        'name' => 'Apotek Sentosa Surabaya',
        'phone' => '031-5678901',
        'address' => 'Jl. Raya Darmo No. 88',
        'city' => 'Surabaya',
        'province' => 'Jawa Timur',
        'postal_code' => '60241',
        'status' => BranchStatus::Active->value,
        'user_ids' => [$admin->id],
        'primary_user_id' => $admin->id,
        'operating_hours' => collect(range(0, 6))->map(fn (int $day): array => [
            'day_of_week' => $day,
            'open_time' => $day === 0 ? '09:00' : '08:00',
            'close_time' => $day === 0 ? '20:00' : '21:00',
            'is_closed' => false,
        ])->all(),
    ];

    $branch = Branch::query()->where('code', 'APT-SBY-01')->first();
    if ($branch === null) {
        $harness->scenario(
            'SIM-INIT-001',
            'Membuat cabang operasional melalui BranchController',
            $admin,
            'POST',
            'branches.store',
            payload: $branchPayload,
            expectedStatuses: [201]
        );
        $branch = Branch::query()->where('code', 'APT-SBY-01')->firstOrFail();
    }

    if ($branch->operatingHours()->count() !== 7) {
        throw new RuntimeException('Jam operasional cabang tidak lengkap.');
    }

    $secondaryBranch = Branch::query()->where('code', 'APT-SDA-01')->first();
    if ($secondaryBranch === null) {
        $secondaryPayload = array_replace($branchPayload, [
            'code' => 'APT-SDA-01',
            'name' => 'Apotek Sentosa Sidoarjo',
            'phone' => '031-8965412',
            'address' => 'Jl. Pahlawan No. 27',
            'city' => 'Sidoarjo',
            'postal_code' => '61213',
        ]);
        $harness->scenario('SIM-INIT-002', 'Membuat cabang kedua untuk transfer antar gudang', $admin, 'POST', 'branches.store', payload: $secondaryPayload, expectedStatuses: [201]);
        $secondaryBranch = Branch::query()->where('code', 'APT-SDA-01')->firstOrFail();
    }

    $roleIds = Role::query()->pluck('id', 'name');
    $users = [
        ['purchasing@apotek.local', 'Ratna Wulandari', 'purchasing'],
        ['warehouse@apotek.local', 'Dimas Pratama', 'admin-cabang'],
        ['finance@apotek.local', 'Lestari Handayani', 'admin-pusat'],
        ['cashier@apotek.local', 'Nabila Putri', 'kasir'],
        ['supervisor@apotek.local', 'Arif Kurniawan', 'supervisor'],
        ['owner@apotek.local', 'Maya Santoso', 'owner'],
        ['pharmacist@apotek.local', 'apt. Sari Puspitasari', 'apoteker'],
    ];
    foreach ($users as [$email, $name, $role]) {
        if (User::query()->where('email', $email)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-USER-'.strtoupper(strtok($email, '@')),
            "Membuat user operasional {$role} melalui UserController",
            $admin,
            'POST',
            'users.store',
            payload: [
                'name' => $name,
                'email' => $email,
                'password' => 'Operasional!2026',
                'password_confirmation' => 'Operasional!2026',
                'status' => UserStatus::Active->value,
                'force_password_change' => false,
                'role_ids' => [(int) $roleIds[$role]],
                'branch_ids' => [$branch->id],
                'primary_branch_id' => $branch->id,
            ],
            expectedStatuses: [201]
        );
    }

    $warehouseDefinitions = [
        ['GDG-PUSAT-01', 'Gudang Distribusi Sentosa', WarehouseType::Central->value, null, true, 'Jl. Margomulyo Indah Blok C-12'],
        ['GDG-SBY-01', 'Gudang Apotek Surabaya', WarehouseType::Branch->value, $branch->id, true, 'Jl. Raya Darmo No. 88'],
        ['GDG-SDA-01', 'Gudang Apotek Sidoarjo', WarehouseType::Branch->value, $secondaryBranch->id, true, 'Jl. Pahlawan No. 27'],
    ];
    foreach ($warehouseDefinitions as [$code, $name, $type, $branchId, $isDefault, $address]) {
        if (Warehouse::query()->where('code', $code)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-WH-'.$code,
            "Membuat {$name} melalui WarehouseController",
            $admin,
            'POST',
            'warehouses.store',
            payload: [
                'branch_id' => $branchId,
                'code' => $code,
                'name' => $name,
                'type' => $type,
                'status' => WarehouseStatus::Active->value,
                'is_default' => $isDefault,
                'address' => $address,
                'phone' => '031-5550100',
                'notes' => 'Gudang aktif untuk simulasi bisnis lokal.',
            ],
            expectedStatuses: [201]
        );
    }

    foreach ([
        [$branch, Warehouse::query()->where('code', 'GDG-SBY-01')->firstOrFail()],
        [$secondaryBranch, Warehouse::query()->where('code', 'GDG-SDA-01')->firstOrFail()],
    ] as [$mappingBranch, $mappingWarehouse]) {
        if (WarehouseMapping::query()->where('branch_id', $mappingBranch->id)->where('warehouse_id', $mappingWarehouse->id)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-WH-MAP-'.$mappingBranch->code,
            'Menetapkan gudang utama cabang melalui workflow mapping',
            $admin,
            'POST',
            'warehouses.mappings.store',
            payload: [
                'branch_id' => $mappingBranch->id,
                'warehouse_id' => $mappingWarehouse->id,
                'is_primary' => true,
                'notes' => 'Gudang utama cabang untuk operasional harian.',
            ],
            expectedStatuses: [201]
        );
    }

    $supports = [
        ['categories', 'KAT-OBAT', 'Obat dan Farmasi', []],
        ['categories', 'KAT-VIT', 'Vitamin dan Suplemen', []],
        ['categories', 'KAT-ALKES', 'Alat Kesehatan dan BMHP', []],
        ['groups', 'GOL-BEBAS', 'Obat Bebas', ['requires_prescription' => false]],
        ['groups', 'GOL-KERAS', 'Obat Keras', ['requires_prescription' => true]],
        ['groups', 'GOL-NONOBAT', 'Produk Non Obat', ['requires_prescription' => false]],
        ['dosage-forms', 'TAB', 'Tablet', []],
        ['dosage-forms', 'KAP', 'Kapsul', []],
        ['dosage-forms', 'CAIR', 'Cairan', []],
        ['dosage-forms', 'NA', 'Tidak Berlaku', []],
        ['units', 'TBL', 'Tablet', ['symbol' => 'tablet', 'is_smallest' => true, 'sort_order' => 10]],
        ['units', 'STRIP', 'Strip', ['symbol' => 'strip', 'is_smallest' => false, 'sort_order' => 20]],
        ['units', 'BOX', 'Box', ['symbol' => 'box', 'is_smallest' => false, 'sort_order' => 30]],
        ['units', 'BTL', 'Botol', ['symbol' => 'botol', 'is_smallest' => true, 'sort_order' => 40]],
        ['units', 'PCS', 'Pcs', ['symbol' => 'pcs', 'is_smallest' => true, 'sort_order' => 50]],
        ['manufacturers', 'KALBE', 'PT Kalbe Farma Tbk', ['phone' => '021-42873888', 'email' => 'layanan@kalbe.local', 'address' => 'Jakarta']],
        ['manufacturers', 'KIMIA', 'PT Kimia Farma Tbk', ['phone' => '021-3847709', 'email' => 'layanan@kimiafarma.local', 'address' => 'Jakarta']],
        ['manufacturers', 'SIDO', 'PT Industri Jamu dan Farmasi Sido Muncul Tbk', ['phone' => '024-8667455', 'email' => 'layanan@sidomuncul.local', 'address' => 'Semarang']],
    ];
    $supportModels = [
        'categories' => MedicineCategory::class,
        'groups' => MedicineGroup::class,
        'dosage-forms' => DosageForm::class,
        'units' => MedicineUnit::class,
        'manufacturers' => MedicineManufacturer::class,
    ];
    foreach ($supports as [$type, $code, $name, $extra]) {
        $model = $supportModels[$type];
        if ($model::query()->where('code', $code)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-MASTER-'.$code,
            "Membuat master {$name} melalui MedicineSupportController",
            $admin,
            'POST',
            'medicine-supports.store',
            ['type' => $type],
            [
                'code' => $code,
                'name' => $name,
                'description' => "Referensi operasional {$name}.",
                'status' => MedicineStatus::Active->value,
                ...$extra,
            ],
            [201]
        );
    }

    $suppliers = [
        ['SUP-ENSEVAL', 'PT Enseval Putera Megatrading Tbk', 'Rizky Aditya', '031-7491122', 'distribusi.enseval@apotek.local', 30],
        ['SUP-APL', 'PT Anugerah Pharmindo Lestari', 'Dewi Maharani', '031-8536000', 'distribusi.apl@apotek.local', 21],
        ['SUP-KIMIA', 'PT Kimia Farma Trading & Distribution', 'Fajar Nugroho', '031-5031120', 'distribusi.kftd@apotek.local', 14],
    ];
    foreach ($suppliers as [$code, $name, $pic, $phone, $email, $term]) {
        if (Supplier::query()->where('code', $code)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-SUP-'.$code,
            "Membuat supplier {$name} melalui SupplierController",
            $admin,
            'POST',
            'suppliers.store',
            payload: [
                'code' => $code,
                'name' => $name,
                'pic_name' => $pic,
                'phone' => $phone,
                'email' => $email,
                'address' => 'Kawasan Industri Rungkut, Surabaya',
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'postal_code' => '60293',
                'tax_number' => '01.234.567.8-609.000',
                'payment_term_days' => $term,
                'status' => SupplierStatus::Active->value,
                'notes' => 'Distributor farmasi aktif dan terverifikasi.',
            ],
            expectedStatuses: [201]
        );
    }

    $patients = [
        ['RM-SBY-0001', 'Budi Hartono', 'male', '1985-04-12', '3578011204850001', '081234560101'],
        ['RM-SBY-0002', 'Siti Rahmawati', 'female', '1992-09-21', '3578016109920002', '081234560102'],
        ['RM-SBY-0003', 'Andi Saputra', 'male', '1978-12-03', '3578010312780003', '081234560103'],
    ];
    foreach ($patients as [$number, $name, $gender, $birthDate, $identity, $phone]) {
        if (Patient::query()->where('patient_number', $number)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-CUST-'.$number,
            "Membuat customer {$name} melalui PatientController",
            $admin,
            'POST',
            'patients.store',
            payload: [
                'patient_number' => $number,
                'name' => $name,
                'gender' => $gender,
                'birth_date' => $birthDate,
                'identity_number' => $identity,
                'phone' => $phone,
                'email' => strtolower(str_replace(' ', '.', $name)).'@example.local',
                'address' => 'Surabaya, Jawa Timur',
                'city' => 'Surabaya',
                'province' => 'Jawa Timur',
                'postal_code' => '60241',
                'emergency_contact_name' => 'Keluarga '.$name,
                'emergency_contact_phone' => '081234569999',
                'allergy_notes' => $number === 'RM-SBY-0002' ? 'Alergi penisilin.' : null,
                'status' => 'active',
                'notes' => 'Customer operasional Apotek Sentosa.',
            ],
            expectedStatuses: [201]
        );
    }

    $categoryIds = MedicineCategory::query()->pluck('id', 'code');
    $groupIds = MedicineGroup::query()->pluck('id', 'code');
    $formIds = DosageForm::query()->pluck('id', 'code');
    $unitIds = MedicineUnit::query()->pluck('id', 'code');
    $manufacturerIds = MedicineManufacturer::query()->pluck('id', 'code');
    $products = [
        ['PRD-PCT500', '8991002100011', 'Paracetamol 500 mg Tablet', 'Paracetamol', 'KAT-OBAT', 'GOL-BEBAS', 'TAB', 'TBL', 'KALBE', ProductType::Medicine->value, 'obat_bebas', 800, 1000, 30, true, true, false, 'RAK-A-01'],
        ['PRD-AMX500', '8991002100028', 'Amoxicillin 500 mg Kapsul', 'Amoxicillin', 'KAT-OBAT', 'GOL-KERAS', 'KAP', 'TBL', 'KIMIA', ProductType::Medicine->value, 'antibiotik', 1200, 1750, 20, true, true, true, 'RAK-B-02'],
        ['PRD-VITC', '8991002100035', 'Vitamin C 500 mg Tablet', 'Ascorbic Acid', 'KAT-VIT', 'GOL-BEBAS', 'TAB', 'TBL', 'SIDO', ProductType::Vitamin->value, 'vitamin', 900, 1400, 25, true, true, false, 'RAK-C-01'],
        ['PRD-ORS', '8991002100042', 'Oralit 200 ml Sachet', 'Oral Rehydration Salts', 'KAT-OBAT', 'GOL-BEBAS', 'CAIR', 'PCS', 'KIMIA', ProductType::Medicine->value, 'obat_bebas', 1500, 2200, 15, true, true, false, 'RAK-A-03'],
        ['PRD-PVI60', '8991002100059', 'Povidone Iodine 10% 60 ml', 'Povidone Iodine', 'KAT-OBAT', 'GOL-BEBAS', 'CAIR', 'BTL', 'KIMIA', ProductType::Medicine->value, 'obat_bebas', 11000, 15500, 12, true, true, false, 'RAK-D-01'],
        ['PRD-MASK', '8991002100066', 'Masker Medis 3 Ply', null, 'KAT-ALKES', 'GOL-NONOBAT', 'NA', 'PCS', 'KALBE', ProductType::Bmhp->value, 'bmhp', 700, 1500, 100, false, false, false, 'RAK-E-01'],
        ['PRD-THERMO', '8991002100073', 'Termometer Digital Flex Tip', null, 'KAT-ALKES', 'GOL-NONOBAT', 'NA', 'PCS', 'KALBE', ProductType::MedicalDevice->value, 'alkes', 35000, 55000, 5, false, false, false, 'RAK-E-02'],
        ['PRD-HERBAL', '8991002100080', 'Tolak Angin Cair 15 ml', null, 'KAT-VIT', 'GOL-NONOBAT', 'CAIR', 'PCS', 'SIDO', ProductType::Herbal->value, 'herbal', 2500, 4000, 40, true, true, false, 'RAK-C-03'],
    ];
    foreach ($products as [$code, $barcode, $name, $generic, $categoryCode, $groupCode, $formCode, $unitCode, $manufacturerCode, $productType, $classification, $cost, $price, $minimum, $usesBatch, $usesExpiry, $requiresPrescription, $rack]) {
        if (Medicine::query()->where('code', $code)->exists()) {
            continue;
        }
        $harness->scenario(
            'SIM-PRD-'.$code,
            "Membuat produk {$name} melalui MedicineController",
            $admin,
            'POST',
            'medicines.store',
            payload: [
                'code' => $code,
                'barcode' => $barcode,
                'product_type' => $productType,
                'name' => $name,
                'generic_name' => $generic,
                'brand' => $manufacturerCode,
                'classification' => $classification,
                'description' => 'Produk operasional Apotek Sentosa.',
                'medicine_category_id' => (int) $categoryIds[$categoryCode],
                'medicine_group_id' => (int) $groupIds[$groupCode],
                'dosage_form_id' => (int) $formIds[$formCode],
                'medicine_unit_id' => (int) $unitIds[$unitCode],
                'base_unit_id' => (int) $unitIds[$unitCode],
                'purchase_unit_id' => (int) $unitIds[$unitCode],
                'selling_unit_id' => (int) $unitIds[$unitCode],
                'allow_fraction_sale' => false,
                'medicine_manufacturer_id' => (int) $manufacturerIds[$manufacturerCode],
                'purchase_price' => $cost,
                'manual_cost_reference' => $cost,
                'manual_cost_reference_notes' => 'Harga acuan awal sebelum histori pembelian.',
                'selling_price' => $price,
                'margin_percent' => round((($price - $cost) / max(1, $cost)) * 100, 2),
                'margin_mode' => 'override',
                'tax_class' => TaxClass::Taxable->value,
                'rack' => $rack,
                'minimum_stock' => $minimum,
                'maximum_stock' => $minimum * 10,
                'uses_batch' => $usesBatch,
                'uses_expiry' => $usesExpiry,
                'requires_prescription' => $requiresPrescription,
                'status' => MedicineStatus::Active->value,
                'notes' => 'Master produk realistis untuk simulasi multi-hari.',
            ],
            expectedStatuses: [201]
        );
    }

    $purchasing = User::query()->where('email', 'purchasing@apotek.local')->firstOrFail();
    $warehouseUser = User::query()->where('email', 'warehouse@apotek.local')->firstOrFail();
    $finance = User::query()->where('email', 'finance@apotek.local')->firstOrFail();
    $supervisor = User::query()->where('email', 'supervisor@apotek.local')->firstOrFail();
    $branchWarehouse = Warehouse::query()->where('code', 'GDG-SBY-01')->firstOrFail();
    $enseval = Supplier::query()->where('code', 'SUP-ENSEVAL')->firstOrFail();
    $procurementProducts = Medicine::query()->whereIn('code', ['PRD-PCT500', 'PRD-AMX500', 'PRD-VITC'])->get()->keyBy('code');

    $purchaseRequestPayload = [
        'idempotency_key' => 'sim-pr-day1-restock',
        'request_number' => 'PR-SIM-20260716-001',
        'request_date' => now()->toDateString(),
        'branch_id' => $branch->id,
        'warehouse_id' => $branchWarehouse->id,
        'priority' => 'high',
        'estimated_needed_date' => now()->addDays(3)->toDateString(),
        'notes' => 'Restock menjelang akhir pekan berdasarkan minimum stock dan tren penjualan.',
        'items' => [
            ['medicine_id' => $procurementProducts['PRD-PCT500']->id, 'unit_id' => $procurementProducts['PRD-PCT500']->medicine_unit_id, 'requested_quantity' => 200, 'notes' => 'Buffer analgesik harian.'],
            ['medicine_id' => $procurementProducts['PRD-AMX500']->id, 'unit_id' => $procurementProducts['PRD-AMX500']->medicine_unit_id, 'requested_quantity' => 100, 'notes' => 'Antibiotik untuk resep valid.'],
            ['medicine_id' => $procurementProducts['PRD-VITC']->id, 'unit_id' => $procurementProducts['PRD-VITC']->medicine_unit_id, 'requested_quantity' => 150, 'notes' => 'Permintaan vitamin meningkat.'],
        ],
    ];
    $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-SIM-20260716-001')->first();
    if ($purchaseRequest === null) {
        $harness->scenario('SIM-PR-001', 'Membuat Purchase Request multi-produk', $purchasing, 'POST', 'purchase-requests.store', payload: $purchaseRequestPayload, expectedStatuses: [201]);
        $purchaseRequest = PurchaseRequest::query()->where('request_number', 'PR-SIM-20260716-001')->firstOrFail();
    }
    if ($purchaseRequest->status->value === 'draft') {
        $harness->scenario('SIM-PR-DOUBLE-001', 'Mengulang request yang sama untuk simulasi double click dan memastikan penolakan aman', $purchasing, 'POST', 'purchase-requests.store', payload: $purchaseRequestPayload, expectedStatuses: [422]);
        if (PurchaseRequest::query()->where('request_number', 'PR-SIM-20260716-001')->count() !== 1) {
            throw new RuntimeException('Double click membuat Purchase Request duplikat.');
        }
        $harness->scenario('SIM-PR-SUBMIT-001', 'Mengajukan Purchase Request untuk persetujuan', $purchasing, 'POST', 'purchase-requests.submit', [$purchaseRequest], ['notes' => 'Mohon persetujuan supervisor.']);
        $purchaseRequest->refresh();
    }
    if ($purchaseRequest->status->value === 'waiting_approval') {
        $approval = ApprovalRequest::query()
            ->where('approvable_type', PurchaseRequest::class)
            ->where('approvable_id', $purchaseRequest->id)
            ->latest('id')
            ->firstOrFail();
        $harness->scenario('SIM-PR-APPROVE-001', 'Supervisor menyetujui Purchase Request', $supervisor, 'POST', 'approvals.approve', [$approval], ['approval_notes' => 'Kebutuhan dan anggaran sesuai.']);
        $purchaseRequest->refresh();
    }

    $rejectedRequest = PurchaseRequest::query()->where('request_number', 'PR-SIM-REJECT-001')->first();
    if ($rejectedRequest === null) {
        $rejectPayload = array_replace($purchaseRequestPayload, [
            'idempotency_key' => 'sim-pr-reject-1',
            'request_number' => 'PR-SIM-REJECT-001',
            'priority' => 'normal',
            'notes' => 'Permintaan tambahan termometer padahal PO aktif masih berjalan.',
            'items' => [[
                'medicine_id' => Medicine::query()->where('code', 'PRD-THERMO')->value('id'),
                'unit_id' => Medicine::query()->where('code', 'PRD-THERMO')->value('medicine_unit_id'),
                'requested_quantity' => 3,
                'notes' => 'Permintaan yang akan ditolak karena belum mendesak.',
            ]],
        ]);
        $harness->scenario('SIM-PR-REJECT-CREATE', 'Membuat Purchase Request untuk jalur penolakan', $purchasing, 'POST', 'purchase-requests.store', payload: $rejectPayload, expectedStatuses: [201]);
        $rejectedRequest = PurchaseRequest::query()->where('request_number', 'PR-SIM-REJECT-001')->firstOrFail();
        $harness->scenario('SIM-PR-REJECT-SUBMIT', 'Mengajukan Purchase Request yang tidak mendesak', $purchasing, 'POST', 'purchase-requests.submit', [$rejectedRequest]);
        $rejectedApproval = ApprovalRequest::query()->where('approvable_type', PurchaseRequest::class)->where('approvable_id', $rejectedRequest->id)->latest('id')->firstOrFail();
        $harness->scenario('SIM-PR-REJECT-DECISION', 'Supervisor menolak Purchase Request dengan alasan operasional', $supervisor, 'POST', 'approvals.reject', [$rejectedApproval], ['approval_notes' => 'PO aktif masih mencukupi; evaluasi ulang setelah barang datang.']);
    }

    if (! PurchaseRequest::query()->where('request_number', 'PR-SIM-CANCEL-001')->exists()) {
        $cancelPayload = array_replace($purchaseRequestPayload, [
            'idempotency_key' => 'sim-pr-cancel-1',
            'request_number' => 'PR-SIM-CANCEL-001',
            'notes' => 'Kebutuhan sementara yang dibatalkan requester.',
            'items' => [[
                'medicine_id' => $procurementProducts['PRD-ORS']->id ?? Medicine::query()->where('code', 'PRD-ORS')->value('id'),
                'unit_id' => Medicine::query()->where('code', 'PRD-ORS')->value('medicine_unit_id'),
                'requested_quantity' => 10,
                'notes' => 'Permintaan dibatalkan setelah koreksi forecast.',
            ]],
        ]);
        $harness->scenario('SIM-PR-CANCEL-CREATE', 'Membuat Purchase Request untuk jalur pembatalan', $purchasing, 'POST', 'purchase-requests.store', payload: $cancelPayload, expectedStatuses: [201]);
        $cancelRequest = PurchaseRequest::query()->where('request_number', 'PR-SIM-CANCEL-001')->firstOrFail();
        $harness->scenario('SIM-PR-CANCEL-DECISION', 'Requester membatalkan Purchase Request draf', $purchasing, 'POST', 'purchase-requests.cancel', [$cancelRequest], ['reason' => 'Forecast dikoreksi setelah pengecekan stok fisik.']);
    }

    $purchasePayload = [
        'idempotency_key' => 'sim-po-day1-enseval',
        'source_mode' => 'purchase_request',
        'purchase_request_id' => $purchaseRequest->id,
        'branch_id' => $branch->id,
        'supplier_id' => $enseval->id,
        'purchase_number' => 'PO-SIM-20260716-001',
        'purchase_date' => now()->toDateString(),
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(30)->toDateString(),
        'salesman_name' => 'Rizky Aditya',
        'order_method' => 'whatsapp',
        'payment_method' => 'credit',
        'paid_amount' => 0,
        'cash_amount' => 0,
        'bank_amount' => 0,
        'credit_note_usage_mode' => 'none',
        'credit_note_usage_amount' => 0,
        'admin_fee' => 0,
        'shipping_cost' => 25000,
        'notes' => 'PO hasil Purchase Request restock akhir pekan.',
        'items' => $purchaseRequest->items()->with('medicine')->get()->map(fn ($item): array => [
            'medicine_id' => $item->medicine_id,
            'unit_id' => $item->unit_id ?: $item->medicine->medicine_unit_id,
            'batch_number' => 'PLAN-'.$item->medicine->code,
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => $item->requested_quantity,
            'unit_price' => (float) ($item->medicine->manual_cost_reference ?: 1000),
            'discount_percent' => $item->medicine->code === 'PRD-PCT500' ? 2 : 0,
            'notes' => $item->notes,
        ])->all(),
    ];
    $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-SIM-20260716-001')->first();
    if ($purchase === null) {
        $harness->scenario('SIM-PO-001', 'Mengonversi Purchase Request disetujui menjadi Purchase Order', $purchasing, 'POST', 'purchases.store', payload: $purchasePayload, expectedStatuses: [201]);
        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-SIM-20260716-001')->firstOrFail();
    }
    if ($purchase->status->value === 'draft') {
        $harness->scenario('SIM-PO-DOUBLE-001', 'Mengulang POST PO dan memastikan dokumen kedua ditolak', $purchasing, 'POST', 'purchases.store', payload: $purchasePayload, expectedStatuses: [422]);
        if (PurchaseOrder::query()->where('purchase_number', 'PO-SIM-20260716-001')->count() !== 1) {
            throw new RuntimeException('Double click membuat Purchase Order duplikat.');
        }
        $harness->scenario('SIM-PO-SUBMIT-001', 'Purchasing mengajukan Purchase Order', $purchasing, 'POST', 'purchases.submit', [$purchase], ['notes' => 'PO siap diverifikasi.']);
        $purchase->refresh();
    }
    if ($purchase->status->value === 'submitted') {
        $harness->scenario('SIM-PO-APPROVE-001', 'Supervisor menyetujui Purchase Order', $supervisor, 'POST', 'purchases.approve', [$purchase], ['notes' => 'Harga, kuantitas, dan supplier disetujui.']);
        $purchase->refresh();
    }
    if ($purchase->status->value === 'approved') {
        $harness->scenario('SIM-PO-ORDER-001', 'Purchasing menandai PO telah dikirim ke supplier', $purchasing, 'POST', 'purchases.order', [$purchase], ['notes' => 'PO dikirim melalui WhatsApp resmi supplier.']);
        $purchase->refresh();
    }

    $purchaseItems = $purchase->items()->with('medicine')->get()->keyBy(fn ($item): string => $item->medicine->code);
    if (GoodsReceipt::query()->where('receipt_number', 'GR-SIM-20260716-001')->doesntExist()) {
        $pctItem = $purchaseItems['PRD-PCT500'];
        $expiredAttempt = [
            'receipt_number' => 'GR-SIM-EXPIRED-REJECT',
            'receipt_date' => now()->toDateString(),
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $pctItem->id,
                'received_quantity' => 1,
                'batch_number' => 'PCT-EXP-REJECT',
                'expired_at' => now()->subDay()->toDateString(),
                'item_condition' => 'good',
            ]],
        ];
        $harness->scenario('SIM-GR-EXPIRED-REJECT', 'Menolak batch yang sudah kedaluwarsa saat receiving', $warehouseUser, 'POST', 'purchases.receive', [$purchase], $expiredAttempt, [422]);
        $damagedAttempt = $expiredAttempt;
        $damagedAttempt['receipt_number'] = 'GR-SIM-DAMAGED-REJECT';
        $damagedAttempt['items'][0]['batch_number'] = 'PCT-DMG-REJECT';
        $damagedAttempt['items'][0]['expired_at'] = now()->addYear()->toDateString();
        $damagedAttempt['items'][0]['item_condition'] = 'damaged';
        $harness->scenario('SIM-GR-DAMAGED-REJECT', 'Menolak barang rusak dari posting stok', $warehouseUser, 'POST', 'purchases.receive', [$purchase], $damagedAttempt, [422]);

        $firstReceiptItems = [
            ['purchase_order_item_id' => $purchaseItems['PRD-PCT500']->id, 'received_quantity' => 120, 'batch_number' => 'PCT240716-A', 'expired_at' => now()->addMonths(9)->toDateString(), 'item_condition' => 'good', 'notes' => 'Diterima baik.'],
            ['purchase_order_item_id' => $purchaseItems['PRD-AMX500']->id, 'received_quantity' => 60, 'batch_number' => 'AMX240716-A', 'expired_at' => now()->addMonths(12)->toDateString(), 'item_condition' => 'good', 'notes' => 'Segel utuh.'],
            ['purchase_order_item_id' => $purchaseItems['PRD-VITC']->id, 'received_quantity' => 100, 'batch_number' => 'VTC240716-NE', 'expired_at' => now()->addDays(45)->toDateString(), 'item_condition' => 'good', 'notes' => 'Near expired disetujui dengan monitoring FEFO.'],
        ];
        $harness->scenario('SIM-GR-PARTIAL-001', 'Menerima pengiriman pertama secara parsial dan multi-batch', $warehouseUser, 'POST', 'purchases.receive', [$purchase], [
            'idempotency_key' => 'sim-gr-day1-partial',
            'receipt_number' => 'GR-SIM-20260716-001',
            'receipt_date' => now()->toDateString(),
            'supplier_invoice_number' => 'INV-DELIVERY-ENSEVAL-01',
            'delivery_note_number' => 'SJ-ENSEVAL-160716-01',
            'check_product_match' => true,
            'check_qty_match' => false,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => $firstReceiptItems,
            'notes' => 'Pengiriman pertama kurang dari PO; sisa dijanjikan pada pengiriman kedua.',
        ]);
        $purchase->refresh();
    }

    if (GoodsReceipt::query()->where('receipt_number', 'GR-SIM-20260716-002')->doesntExist()) {
        $overAttempt = [
            'receipt_number' => 'GR-SIM-OVER-REJECT',
            'receipt_date' => now()->toDateString(),
            'check_product_match' => true,
            'check_qty_match' => false,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $purchaseItems['PRD-VITC']->id,
                'received_quantity' => 55,
                'batch_number' => 'VTC240716-B',
                'expired_at' => now()->addMonths(10)->toDateString(),
                'item_condition' => 'good',
            ]],
        ];
        $harness->scenario('SIM-GR-OVER-CONFIRM-REQUIRED', 'Menolak over-delivery tanpa keputusan eksplisit', $warehouseUser, 'POST', 'purchases.receive', [$purchase], $overAttempt, [422]);
        $harness->scenario('SIM-GR-FINAL-002', 'Menerima pengiriman kedua dengan over-delivery terkonfirmasi', $warehouseUser, 'POST', 'purchases.receive', [$purchase], [
            'idempotency_key' => 'sim-gr-day1-final',
            'receipt_number' => 'GR-SIM-20260716-002',
            'receipt_date' => now()->toDateString(),
            'supplier_invoice_number' => 'INV-DELIVERY-ENSEVAL-02',
            'delivery_note_number' => 'SJ-ENSEVAL-160716-02',
            'check_product_match' => true,
            'check_qty_match' => false,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'delivery_exception_action' => 'accept_full',
            'items' => [
                ['purchase_order_item_id' => $purchaseItems['PRD-PCT500']->id, 'received_quantity' => 80, 'batch_number' => 'PCT240716-B', 'expired_at' => now()->addMonths(11)->toDateString(), 'item_condition' => 'good'],
                ['purchase_order_item_id' => $purchaseItems['PRD-AMX500']->id, 'received_quantity' => 40, 'batch_number' => 'AMX240716-B', 'expired_at' => now()->addMonths(14)->toDateString(), 'item_condition' => 'good'],
                ['purchase_order_item_id' => $purchaseItems['PRD-VITC']->id, 'received_quantity' => 55, 'batch_number' => 'VTC240716-B', 'expired_at' => now()->addMonths(10)->toDateString(), 'item_condition' => 'good'],
            ],
            'notes' => 'Sisa pengiriman diterima; kelebihan lima tablet vitamin diterima dan diaudit.',
        ]);
        $purchase->refresh();
    }

    foreach (GoodsReceipt::query()->where('purchase_order_id', $purchase->id)->orderBy('id')->get() as $receiptIndex => $receipt) {
        $invoiceNumber = (string) $receipt->supplier_invoice_number;
        $invoice = SupplierInvoice::query()->where('invoice_number', $invoiceNumber)->first();
        if ($invoice === null) {
            $harness->scenario('SIM-INV-IDENTITY-REJECT-'.($receiptIndex + 1), 'Menolak nomor invoice yang tidak sama dengan identitas pada Goods Receiving', $finance, 'POST', 'supplier-invoices.store', payload: [
                'invoice_number' => sprintf('INV-MISMATCH-%03d', $receiptIndex + 1),
                'goods_receipt_id' => $receipt->id,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'other_cost' => 0,
                'notes' => 'Simulasi salah input nomor invoice.',
                'items' => $receipt->items()->get()->map(fn ($item): array => [
                    'goods_receipt_item_id' => $item->id,
                    'invoice_quantity' => $item->received_quantity,
                ])->all(),
            ], expectedStatuses: [422]);
            $harness->scenario('SIM-INV-CREATE-'.($receiptIndex + 1), 'Finance meregistrasi draft invoice dari Goods Receiving', $finance, 'POST', 'supplier-invoices.store', payload: [
                'invoice_number' => $invoiceNumber,
                'goods_receipt_id' => $receipt->id,
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(30)->toDateString(),
                'other_cost' => $receiptIndex === 1 ? 15000 : 0,
                'notes' => $receiptIndex === 1 ? 'Invoice pengiriman kedua diterima terlambat satu hari.' : 'Invoice pengiriman pertama diterima bersama barang.',
                'items' => $receipt->items()->get()->map(fn ($item): array => [
                    'goods_receipt_item_id' => $item->id,
                    'invoice_quantity' => $item->received_quantity,
                ])->all(),
            ], expectedStatuses: [201]);
            $invoice = SupplierInvoice::query()->where('invoice_number', $invoiceNumber)->firstOrFail();
            $harness->scenario('SIM-INV-EARLY-AWAIT-'.($receiptIndex + 1), 'Menolak invoice draf yang langsung dikirim ke pembayaran', $finance, 'POST', 'supplier-invoices.awaiting-payment', [$invoice], [], [422]);
        }
        if ($invoice->status->value === 'draft') {
            $harness->scenario('SIM-INV-REGISTER-'.($receiptIndex + 1), 'Meregistrasi dokumen invoice supplier', $finance, 'POST', 'supplier-invoices.register', [$invoice], ['notes' => 'Dokumen fisik dan nomor invoice diterima.']);
            $invoice->refresh();
        }
        if ($invoice->status->value === 'registered') {
            $harness->scenario('SIM-INV-VERIFY-'.($receiptIndex + 1), 'Verifikasi three-way match invoice', $finance, 'POST', 'supplier-invoices.verify', [$invoice], ['notes' => 'PO, GR, dan invoice telah diperiksa.']);
            $invoice->refresh();
        }
        if ($invoice->status->value === 'verified') {
            $harness->scenario('SIM-INV-AWAIT-'.($receiptIndex + 1), 'Menandai invoice siap dibayar', $finance, 'POST', 'supplier-invoices.awaiting-payment', [$invoice], ['notes' => 'Masuk jadwal pembayaran supplier.']);
            $invoice->refresh();
        }

        if ($receiptIndex === 0) {
            $firstPayment = SupplierPayment::query()->where('reference_number', 'TRF-SIM-PARTIAL-001')->first();
            if ($firstPayment === null && (float) $invoice->outstanding_amount > 0) {
                $partialAmount = round((float) $invoice->outstanding_amount * 0.4, 2);
                $harness->scenario('SIM-PAY-PARTIAL-CREATE', 'Membuat pembayaran parsial invoice supplier', $finance, 'POST', 'supplier-payments.store', payload: [
                    'payment_number' => 'PAY-SIM-PARTIAL-001',
                    'supplier_invoice_id' => $invoice->id,
                    'payment_date' => now()->toDateString(),
                    'amount' => $partialAmount,
                    'payment_method' => 'transfer',
                    'reference_number' => 'TRF-SIM-PARTIAL-001',
                    'notes' => 'Pembayaran 40 persen sesuai termin pertama.',
                ], expectedStatuses: [201]);
                $firstPayment = SupplierPayment::query()->where('reference_number', 'TRF-SIM-PARTIAL-001')->firstOrFail();
            }
            if ($firstPayment !== null && $firstPayment->status->value === 'draft') {
                $harness->scenario('SIM-PAY-PARTIAL-VERIFY', 'Verifikasi bukti pembayaran parsial', $supervisor, 'POST', 'supplier-payments.verify', [$firstPayment], ['notes' => 'Mutasi bank sesuai.']);
                $firstPayment->refresh();
            }
            if ($firstPayment !== null && $firstPayment->status->value === 'verified') {
                $harness->scenario('SIM-PAY-PARTIAL-SETTLE', 'Posting settlement pembayaran parsial', $finance, 'POST', 'supplier-payments.settle', [$firstPayment], ['notes' => 'Pembayaran parsial diposting.']);
                $invoice->refresh();
            }
            if ((float) $invoice->outstanding_amount > 0 && SupplierPayment::query()->where('reference_number', 'VA-SIM-FULL-001')->doesntExist()) {
                $harness->scenario('SIM-PAY-FULL-CREATE', 'Membuat pembayaran pelunasan invoice pertama', $finance, 'POST', 'supplier-payments.store', payload: [
                    'payment_number' => 'PAY-SIM-FULL-001',
                    'supplier_invoice_id' => $invoice->id,
                    'payment_date' => now()->toDateString(),
                    'amount' => (float) $invoice->outstanding_amount,
                    'payment_method' => 'virtual_account',
                    'reference_number' => 'VA-SIM-FULL-001',
                    'notes' => 'Pelunasan sisa invoice termin pertama.',
                ], expectedStatuses: [201]);
                $fullPayment = SupplierPayment::query()->where('reference_number', 'VA-SIM-FULL-001')->firstOrFail();
                $harness->scenario('SIM-PAY-FULL-VERIFY', 'Verifikasi pembayaran pelunasan', $supervisor, 'POST', 'supplier-payments.verify', [$fullPayment], ['notes' => 'Nominal pelunasan valid.']);
                $harness->scenario('SIM-PAY-FULL-SETTLE', 'Posting pelunasan invoice pertama', $finance, 'POST', 'supplier-payments.settle', [$fullPayment], ['notes' => 'Invoice pertama lunas.']);
            }
        } else {
            if ((float) $invoice->outstanding_amount > 0 && SupplierPayment::query()->where('payment_number', 'PAY-SIM-CANCEL-001')->doesntExist()) {
                $harness->scenario('SIM-PAY-CANCEL-CREATE', 'Membuat draft pembayaran yang kemudian dibatalkan', $finance, 'POST', 'supplier-payments.store', payload: [
                    'payment_number' => 'PAY-SIM-CANCEL-001',
                    'supplier_invoice_id' => $invoice->id,
                    'payment_date' => now()->toDateString(),
                    'amount' => min(50000, (float) $invoice->outstanding_amount),
                    'payment_method' => 'giro',
                    'reference_number' => 'GIRO-SIM-CANCEL-001',
                    'notes' => 'Giro salah referensi.',
                ], expectedStatuses: [201]);
                $cancelPayment = SupplierPayment::query()->where('payment_number', 'PAY-SIM-CANCEL-001')->firstOrFail();
                $harness->scenario('SIM-PAY-CANCEL-ACTION', 'Membatalkan draft pembayaran sebelum settlement', $finance, 'POST', 'supplier-payments.cancel', [$cancelPayment], ['reason' => 'Nomor giro salah dan belum dicairkan.']);
            }
            $invoice->refresh();
            if ((float) $invoice->outstanding_amount > 0 && SupplierPayment::query()->where('reference_number', 'TRF-SIM-INVOICE-002')->doesntExist()) {
                $harness->scenario('SIM-PAY-INVOICE2-CREATE', 'Membuat pembayaran penuh pengganti untuk invoice kedua', $finance, 'POST', 'supplier-payments.store', payload: [
                    'payment_number' => 'PAY-SIM-INVOICE-002',
                    'supplier_invoice_id' => $invoice->id,
                    'payment_date' => now()->toDateString(),
                    'amount' => (float) $invoice->outstanding_amount,
                    'payment_method' => 'transfer',
                    'reference_number' => 'TRF-SIM-INVOICE-002',
                    'notes' => 'Pembayaran penuh setelah koreksi referensi.',
                ], expectedStatuses: [201]);
                $payment = SupplierPayment::query()->where('reference_number', 'TRF-SIM-INVOICE-002')->firstOrFail();
                $harness->scenario('SIM-PAY-INVOICE2-VERIFY', 'Verifikasi pembayaran invoice kedua', $supervisor, 'POST', 'supplier-payments.verify', [$payment]);
                $harness->scenario('SIM-PAY-INVOICE2-SETTLE', 'Posting pembayaran penuh invoice kedua', $finance, 'POST', 'supplier-payments.settle', [$payment]);
            }
        }
    }

    $cashier = User::query()->where('email', 'cashier@apotek.local')->firstOrFail();
    $pharmacistUser = User::query()->where('email', 'pharmacist@apotek.local')->firstOrFail();

    $pharmacist = Pharmacist::query()
        ->withoutGlobalScopes()
        ->where('code', 'APT-SIM-001')
        ->first();
    if ($pharmacist === null) {
        $harness->scenario('SIM-PHARM-001', 'Meregistrasi apoteker penanggung jawab melalui PharmacistController', $admin, 'POST', 'pharmacists.store', payload: [
            'user_id' => $pharmacistUser->id,
            'code' => 'APT-SIM-001',
            'name' => 'apt. Sari Puspitasari, S.Farm.',
            'sip_number' => 'SIPA-SBY-2025-001',
            'str_number' => 'STRA-3578-2025-001',
            'phone' => '081234560107',
            'email' => 'pharmacist@apotek.local',
            'address' => 'Surabaya, Jawa Timur',
            'status' => PharmacistStatus::Active->value,
            'notes' => 'Apoteker penanggung jawab operasional simulasi.',
            'sip_histories' => [[
                'sip_number' => 'SIPA-SBY-2025-001',
                'issued_at' => '2025-01-01',
                'expired_at' => '2030-01-01',
                'is_active' => true,
                'notes' => 'SIP aktif dan telah diverifikasi.',
            ]],
        ], expectedStatuses: [201]);
        $pharmacist = Pharmacist::query()->withoutGlobalScopes()->where('code', 'APT-SIM-001')->firstOrFail();
    }

    $shift = Shift::query()->where('code', 'SHIFT-PAGI-SBY')->first();
    if ($shift === null) {
        $harness->scenario('SIM-SHIFT-MASTER-001', 'Membuat master shift pagi operasional', $warehouseUser, 'POST', 'shifts.store', payload: [
            'code' => 'SHIFT-PAGI-SBY',
            'name' => 'Shift Pagi Surabaya',
            'start_time' => '08:00',
            'end_time' => '16:00',
            'is_cross_day' => false,
            'status' => ShiftStatus::Active->value,
            'notes' => 'Shift utama kasir dan apoteker.',
        ], expectedStatuses: [201]);
        $shift = Shift::query()->where('code', 'SHIFT-PAGI-SBY')->firstOrFail();
    }

    $openingDefinitions = [
        ['PRD-ORS', 'OPEN-SIM-ORS-001', 'ORS-OPEN-2607', 300, 1500, now()->addMonths(18)->toDateString()],
        ['PRD-PVI60', 'OPEN-SIM-PVI-001', 'PVI-OPEN-2607', 100, 11000, now()->addMonths(20)->toDateString()],
        ['PRD-MASK', 'OPEN-SIM-MASK-001', null, 500, 700, null],
        ['PRD-THERMO', 'OPEN-SIM-THERMO-001', null, 50, 35000, null],
        ['PRD-HERBAL', 'OPEN-SIM-HERBAL-001', 'HRB-OPEN-2607', 200, 2500, now()->addMonths(14)->toDateString()],
    ];
    foreach ($openingDefinitions as [$productCode, $openingNumber, $batchNumber, $quantity, $cost, $expiredAt]) {
        if (OpeningStock::query()->where('opening_number', $openingNumber)->exists()) {
            continue;
        }

        $medicine = Medicine::query()->where('code', $productCode)->firstOrFail();
        $harness->scenario('SIM-OPEN-'.$productCode, "Mencatat saldo awal {$medicine->name} melalui opening stock", $warehouseUser, 'POST', 'opening-stocks.store', payload: [
            'opening_number' => $openingNumber,
            'opening_date' => now()->subDays(5)->toDateString(),
            'branch_id' => $branch->id,
            'warehouse_id' => $branchWarehouse->id,
            'medicine_id' => $medicine->id,
            'unit_id' => $medicine->medicine_unit_id,
            'source' => OpeningStockSource::InitialStock->value,
            'batch_number' => $batchNumber,
            'expired_at' => $expiredAt,
            'quantity' => $quantity,
            'acquisition_cost' => $cost,
            'notes' => 'Saldo awal tervalidasi untuk simulasi operasional multi-hari.',
        ], expectedStatuses: [201]);
    }

    $volumeMedicine = Medicine::query()->where('code', 'PRD-MASK')->firstOrFail();
    for ($daysAgo = 4; $daysAgo >= 1; $daysAgo--) {
        $businessDate = now()->subDays($daysAgo);
        $shiftSession = ShiftSession::query()
            ->where('branch_id', $branch->id)
            ->where('shift_id', $shift->id)
            ->whereDate('shift_date', $businessDate->toDateString())
            ->first();
        if ($shiftSession === null) {
            $harness->scenario("SIM-DAY-{$daysAgo}-SHIFT-OPEN", "Membuka shift operasional H-{$daysAgo}", $warehouseUser, 'POST', 'shifts.sessions.store', payload: [
                'branch_id' => $branch->id,
                'shift_id' => $shift->id,
                'user_id' => $cashier->id,
                'pharmacist_id' => $pharmacist->id,
                'shift_date' => $businessDate->toDateString(),
                'opening_notes' => "Pembukaan shift simulasi H-{$daysAgo}.",
            ], expectedStatuses: [201]);
            $shiftSession = ShiftSession::query()
                ->where('branch_id', $branch->id)
                ->where('shift_id', $shift->id)
                ->whereDate('shift_date', $businessDate->toDateString())
                ->firstOrFail();
        }

        $cashSession = CashSession::query()->where('shift_session_id', $shiftSession->id)->first();
        if ($cashSession === null) {
            $harness->scenario("SIM-DAY-{$daysAgo}-CASH-OPEN", "Membuka kas H-{$daysAgo}", $cashier, 'POST', 'cash.store', payload: [
                'shift_session_id' => $shiftSession->id,
                'opening_cash' => 500000,
                'opening_notes' => "Modal kas simulasi H-{$daysAgo}.",
            ], expectedStatuses: [201]);
            $cashSession = CashSession::query()->where('shift_session_id', $shiftSession->id)->firstOrFail();
        }

        for ($sequence = 1; $sequence <= 25; $sequence++) {
            $saleNumber = sprintf('SL-SIM-VOL-D%d-%03d', $daysAgo, $sequence);
            if (Sale::query()->where('sale_number', $saleNumber)->exists()) {
                continue;
            }
            if ($cashSession->status->value !== 'open') {
                throw new RuntimeException("Kas H-{$daysAgo} sudah ditutup sebelum seluruh transaksi volume terbentuk.");
            }

            $harness->scenario("SIM-DAY-{$daysAgo}-SALE-{$sequence}", "Transaksi volume POS H-{$daysAgo} nomor {$sequence}", $cashier, 'POST', 'sales.store', payload: [
                'idempotency_key' => strtolower($saleNumber),
                'branch_id' => $branch->id,
                'patient_id' => null,
                'cash_session_id' => $cashSession->id,
                'sale_number' => $saleNumber,
                'sale_date' => $businessDate->copy()->setTime(9 + intdiv($sequence - 1, 6), (($sequence - 1) % 6) * 10)->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => SalePaymentMethod::Qris->value,
                'paid_amount' => 100000,
                'notes' => 'Transaksi QRIS untuk uji volume operasional.',
                'items' => [[
                    'medicine_id' => $volumeMedicine->id,
                    'unit_id' => $volumeMedicine->medicine_unit_id,
                    'quantity' => 1,
                    'unit_price' => (float) $volumeMedicine->selling_price,
                    'discount_percent' => 0,
                    'notes' => 'Penjualan masker volume normal.',
                ]],
            ], expectedStatuses: [201]);
        }

        $cashSession->refresh();
        if ($cashSession->status->value === 'open') {
            $expectedCash = (float) $cashSession->expected_cash;
            $harness->scenario("SIM-DAY-{$daysAgo}-CASH-CLOSE", "Menutup kas H-{$daysAgo} tanpa selisih", $cashier, 'POST', 'cash.close', [$cashSession], [
                'expected_cash' => $expectedCash,
                'actual_cash' => $expectedCash,
                'closing_notes' => 'Rekonsiliasi transaksi volume selesai tanpa selisih.',
            ]);
            $cashSession->refresh();
        }
        if ($cashSession->status->value === 'pending_approval') {
            $harness->scenario("SIM-DAY-{$daysAgo}-CASH-APPROVE", "Supervisor menyetujui rekonsiliasi kas H-{$daysAgo}", $supervisor, 'POST', 'cash.approve', [$cashSession], [
                'approval_notes' => 'Rekonsiliasi kas dan transaksi QRIS valid.',
            ]);
        }
        $shiftSession->refresh();
        if ($shiftSession->status->value === 'open') {
            $harness->scenario("SIM-DAY-{$daysAgo}-SHIFT-CLOSE", "Menutup shift H-{$daysAgo}", $warehouseUser, 'POST', 'shifts.sessions.close', [$shiftSession], [
                'closing_notes' => 'Operasional harian selesai dan kas telah disetujui.',
            ]);
        }
    }

    $currentShiftSession = ShiftSession::query()
        ->where('branch_id', $branch->id)
        ->where('shift_id', $shift->id)
        ->whereDate('shift_date', now()->toDateString())
        ->first();
    if ($currentShiftSession === null) {
        $currentShiftPayload = [
            'branch_id' => $branch->id,
            'shift_id' => $shift->id,
            'user_id' => $cashier->id,
            'pharmacist_id' => $pharmacist->id,
            'shift_date' => now()->toDateString(),
            'opening_notes' => 'Pembukaan shift hari simulasi utama.',
        ];
        $harness->scenario('SIM-CURRENT-SHIFT-OPEN', 'Membuka shift hari simulasi utama', $warehouseUser, 'POST', 'shifts.sessions.store', payload: $currentShiftPayload, expectedStatuses: [201]);
        $harness->scenario('SIM-CURRENT-SHIFT-DUPLICATE', 'Menolak pembukaan shift ganda pada cabang, shift, dan tanggal yang sama', $warehouseUser, 'POST', 'shifts.sessions.store', payload: $currentShiftPayload, expectedStatuses: [422]);
        $currentShiftSession = ShiftSession::query()
            ->where('branch_id', $branch->id)
            ->where('shift_id', $shift->id)
            ->whereDate('shift_date', now()->toDateString())
            ->firstOrFail();
    }

    $currentCashSession = CashSession::query()->where('shift_session_id', $currentShiftSession->id)->first();
    if ($currentCashSession === null) {
        $currentCashPayload = [
            'shift_session_id' => $currentShiftSession->id,
            'opening_cash' => 500000,
            'opening_notes' => 'Modal kas awal Rp500.000.',
        ];
        $harness->scenario('SIM-CURRENT-CASH-OPEN', 'Kasir membuka sesi kas hari utama', $cashier, 'POST', 'cash.store', payload: $currentCashPayload, expectedStatuses: [201]);
        $harness->scenario('SIM-CURRENT-CASH-DUPLICATE', 'Menolak pembukaan kas kedua untuk shift yang sama', $cashier, 'POST', 'cash.store', payload: $currentCashPayload, expectedStatuses: [422]);
        $currentCashSession = CashSession::query()->where('shift_session_id', $currentShiftSession->id)->firstOrFail();
    }

    $patientsByNumber = Patient::query()->whereIn('patient_number', ['RM-SBY-0001', 'RM-SBY-0002', 'RM-SBY-0003'])->get()->keyBy('patient_number');
    $salesProducts = Medicine::query()->whereIn('code', ['PRD-PCT500', 'PRD-VITC', 'PRD-ORS', 'PRD-PVI60', 'PRD-MASK', 'PRD-THERMO'])->get()->keyBy('code');
    $previewTotal = function (string $scenarioId, array $items) use ($harness, $cashier): float {
        $response = $harness->scenario($scenarioId, 'Menghitung ulang total POS melalui tax preview', $cashier, 'POST', 'sales.tax-preview', payload: [
            'items' => collect($items)->values()->map(fn (array $item, int $index): array => [
                'row_index' => $index,
                'medicine_id' => $item['medicine_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_percent' => $item['discount_percent'] ?? 0,
            ])->all(),
        ]);

        return (float) $response->json('data.grand_total');
    };
    $saleItem = static fn (Medicine $medicine, float $quantity, float $discount = 0): array => [
        'medicine_id' => $medicine->id,
        'unit_id' => $medicine->medicine_unit_id,
        'quantity' => $quantity,
        'unit_price' => (float) $medicine->selling_price,
        'discount_percent' => $discount,
        'notes' => 'Item transaksi simulasi operasional.',
    ];

    $cashSale = Sale::query()->where('sale_number', 'SL-SIM-CASH-001')->first();
    if ($cashSale === null) {
        $items = [
            $saleItem($salesProducts['PRD-PCT500'], 2),
            $saleItem($salesProducts['PRD-MASK'], 2),
        ];
        $total = $previewTotal('SIM-SALE-CASH-PREVIEW', $items);
        $harness->scenario('SIM-SALE-CASH-001', 'Kasir memproses penjualan tunai multi-produk', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-cash-001',
            'branch_id' => $branch->id,
            'patient_id' => $patientsByNumber['RM-SBY-0001']->id,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-CASH-001',
            'sale_date' => now()->setTime(9, 15)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => $total,
            'notes' => 'Penjualan tunai reguler customer Budi Hartono.',
            'items' => $items,
        ], expectedStatuses: [201]);
        $cashSale = Sale::query()->where('sale_number', 'SL-SIM-CASH-001')->firstOrFail();
    }

    $mixedSale = Sale::query()->where('sale_number', 'SL-SIM-MIXED-001')->first();
    if ($mixedSale === null) {
        $items = [
            $saleItem($salesProducts['PRD-VITC'], 3, 5),
            $saleItem($salesProducts['PRD-ORS'], 1),
        ];
        $total = $previewTotal('SIM-SALE-MIXED-PREVIEW', $items);
        $cashPart = floor($total / 2);
        $harness->scenario('SIM-SALE-MIXED-001', 'Kasir memproses pembayaran campuran tunai dan QRIS', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-mixed-001',
            'branch_id' => $branch->id,
            'patient_id' => $patientsByNumber['RM-SBY-0002']->id,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-MIXED-001',
            'sale_date' => now()->setTime(10, 5)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Mixed->value,
            'paid_amount' => 0,
            'payments' => [
                ['payment_method' => SalePaymentMethod::Cash->value, 'amount' => $cashPart, 'notes' => 'Porsi tunai.'],
                ['payment_method' => SalePaymentMethod::Qris->value, 'amount' => $total - $cashPart, 'reference_number' => 'QRIS-SIM-MIXED-001', 'notes' => 'Porsi QRIS.'],
            ],
            'notes' => 'Pembayaran campuran dengan diskon item terkontrol.',
            'items' => $items,
        ], expectedStatuses: [201]);
        $mixedSale = Sale::query()->where('sale_number', 'SL-SIM-MIXED-001')->firstOrFail();
    }

    $creditSale = Sale::query()->where('sale_number', 'SL-SIM-CREDIT-001')->first();
    if ($creditSale === null) {
        $items = [$saleItem($salesProducts['PRD-THERMO'], 1)];
        $total = $previewTotal('SIM-SALE-CREDIT-PREVIEW', $items);
        if ($total <= 10000) {
            throw new RuntimeException('Total penjualan kredit tidak cukup untuk membentuk piutang simulasi.');
        }
        $harness->scenario('SIM-SALE-CREDIT-001', 'Kasir memproses penjualan kredit dengan uang muka', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-credit-001',
            'branch_id' => $branch->id,
            'patient_id' => $patientsByNumber['RM-SBY-0003']->id,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-CREDIT-001',
            'sale_date' => now()->setTime(11, 0)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Credit->value,
            'paid_amount' => 10000,
            'credit_term_days' => 14,
            'credit_due_date' => now()->addDays(14)->toDateString(),
            'notes' => 'Penjualan kredit customer Andi Saputra dengan uang muka.',
            'items' => $items,
        ], expectedStatuses: [201]);
        $creditSale = Sale::query()->where('sale_number', 'SL-SIM-CREDIT-001')->firstOrFail();
    }

    $receivable = PatientReceivable::query()->where('sale_id', $creditSale->id)->firstOrFail();
    if ((float) $receivable->remaining_amount > 0 && $receivable->payments()->count() === 0) {
        $harness->scenario('SIM-AR-OVERPAY-REJECT', 'Finance menolak pembayaran piutang melebihi saldo', $finance, 'POST', 'patient-receivables.payments.store', [$receivable], [
            'payment_date' => now()->toDateString(),
            'amount' => (float) $receivable->remaining_amount + 1000,
            'payment_method' => 'transfer',
            'reference_number' => 'AR-SIM-OVERPAY-REJECT',
        ], [422]);
        $partialAmount = round((float) $receivable->remaining_amount * 0.4, 2);
        $harness->scenario('SIM-AR-PARTIAL-001', 'Finance mencatat pembayaran parsial piutang pasien', $finance, 'POST', 'patient-receivables.payments.store', [$receivable], [
            'payment_date' => now()->toDateString(),
            'amount' => $partialAmount,
            'payment_method' => 'transfer',
            'reference_number' => 'AR-SIM-PARTIAL-001',
        ], [201]);
        $receivable->refresh();
    }
    if ((float) $receivable->remaining_amount > 0) {
        $harness->scenario('SIM-AR-SETTLE-001', 'Finance melunasi sisa piutang pasien', $finance, 'POST', 'patient-receivables.payments.store', [$receivable], [
            'payment_date' => now()->addDay()->toDateString(),
            'amount' => (float) $receivable->remaining_amount,
            'payment_method' => 'transfer',
            'reference_number' => 'AR-SIM-SETTLE-001',
        ], [201]);
        $receivable->refresh();
    }

    $voidSale = Sale::query()->where('sale_number', 'SL-SIM-VOID-001')->first();
    if ($voidSale === null) {
        $items = [$saleItem($salesProducts['PRD-MASK'], 1)];
        $total = $previewTotal('SIM-SALE-VOID-PREVIEW', $items);
        $harness->scenario('SIM-SALE-VOID-CREATE', 'Kasir membuat transaksi yang akan dibatalkan', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-void-001',
            'branch_id' => $branch->id,
            'patient_id' => $patientsByNumber['RM-SBY-0001']->id,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-VOID-001',
            'sale_date' => now()->setTime(11, 30)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => $total,
            'notes' => 'Transaksi salah input untuk uji void.',
            'items' => $items,
        ], expectedStatuses: [201]);
        $voidSale = Sale::query()->where('sale_number', 'SL-SIM-VOID-001')->firstOrFail();
    }
    if ($voidSale->status->value === 'paid') {
        $harness->scenario('SIM-SALE-VOID-ACTION', 'Supervisor membatalkan transaksi salah input dan memulihkan stok', $finance, 'DELETE', 'sales.destroy', [$voidSale], [
            'void_notes' => 'Transaksi dibuat dua kali oleh kasir dan dibatalkan sebelum tutup kas.',
        ]);
        $voidSale->refresh();
    }

    $exchangeSale = Sale::query()->where('sale_number', 'SL-SIM-EXCHANGE-001')->first();
    if ($exchangeSale === null) {
        $items = [$saleItem($salesProducts['PRD-PVI60'], 1)];
        $total = $previewTotal('SIM-SALE-EXCHANGE-PREVIEW', $items);
        $harness->scenario('SIM-SALE-EXCHANGE-001', 'Kasir membuat transaksi pengganti untuk customer return', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-exchange-001',
            'branch_id' => $branch->id,
            'patient_id' => $patientsByNumber['RM-SBY-0001']->id,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-EXCHANGE-001',
            'sale_date' => now()->setTime(12, 0)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => $total,
            'notes' => 'Transaksi exchange pengganti customer return.',
            'items' => $items,
        ], expectedStatuses: [201]);
        $exchangeSale = Sale::query()->where('sale_number', 'SL-SIM-EXCHANGE-001')->firstOrFail();
    }

    $idempotentSale = Sale::query()->where('notes', 'SIM-IDEMPOTENCY-SALE-001')->first();
    if ($idempotentSale === null) {
        $items = [$saleItem($salesProducts['PRD-ORS'], 1)];
        $total = $previewTotal('SIM-SALE-IDEMP-PREVIEW', $items);
        $payload = [
            'idempotency_key' => 'sim-idempotency-sale-001',
            'branch_id' => $branch->id,
            'patient_id' => null,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => null,
            'sale_date' => now()->setTime(12, 15)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Qris->value,
            'paid_amount' => $total,
            'notes' => 'SIM-IDEMPOTENCY-SALE-001',
            'items' => $items,
        ];
        $firstResponse = $harness->scenario('SIM-SALE-IDEMP-FIRST', 'Menyimpan transaksi dengan idempotency key', $cashier, 'POST', 'sales.store', payload: $payload, expectedStatuses: [201]);
        $secondResponse = $harness->scenario('SIM-SALE-IDEMP-REPLAY', 'Mengulang request identik tanpa membuat transaksi kedua', $cashier, 'POST', 'sales.store', payload: $payload, expectedStatuses: [201]);
        if ($firstResponse->json('data.id') !== $secondResponse->json('data.id') || Sale::query()->where('notes', 'SIM-IDEMPOTENCY-SALE-001')->count() !== 1) {
            throw new RuntimeException('Idempotency penjualan tidak mempertahankan satu transaksi yang sama.');
        }
    }

    $stockMinusApproval = ApprovalRequest::query()
        ->where('module', 'inventory')
        ->where('action', 'stock-minus')
        ->where('payload->sale_number', 'SL-SIM-STOCK-MINUS-REJECT')
        ->latest('id')
        ->first();
    if ($stockMinusApproval === null) {
        $harness->scenario('SIM-SALE-STOCK-MINUS-REQUEST', 'Menahan penjualan yang melampaui stok untuk approval', $cashier, 'POST', 'sales.store', payload: [
            'idempotency_key' => 'sim-sale-stock-minus-reject',
            'branch_id' => $branch->id,
            'patient_id' => null,
            'cash_session_id' => $currentCashSession->id,
            'sale_number' => 'SL-SIM-STOCK-MINUS-REJECT',
            'sale_date' => now()->setTime(12, 30)->toDateTimeString(),
            'transaction_type' => 'non_prescription',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 999999999,
            'notes' => 'Simulasi permintaan stok minus yang harus ditolak.',
            'items' => [[
                ...$saleItem($salesProducts['PRD-MASK'], 999999),
            ]],
        ], expectedStatuses: [202]);
        $stockMinusApproval = ApprovalRequest::query()
            ->where('module', 'inventory')
            ->where('action', 'stock-minus')
            ->where('payload->sale_number', 'SL-SIM-STOCK-MINUS-REJECT')
            ->latest('id')
            ->firstOrFail();
    }
    if ($stockMinusApproval->status === 'pending') {
        $harness->scenario('SIM-SALE-STOCK-MINUS-REJECT', 'Supervisor menolak transaksi stok minus ekstrem', $supervisor, 'POST', 'approvals.reject', [$stockMinusApproval], [
            'approval_notes' => 'Kuantitas tidak wajar dan tidak boleh menyebabkan stok negatif.',
        ]);
    }
    if (Sale::query()->where('sale_number', 'SL-SIM-STOCK-MINUS-REJECT')->exists()) {
        throw new RuntimeException('Penjualan stok minus yang ditolak tetap terbentuk.');
    }

    $destinationWarehouse = Warehouse::query()->withoutGlobalScopes()->where('code', 'GDG-SDA-01')->firstOrFail();
    $transfer = WarehouseTransfer::query()->withoutGlobalScopes()->where('transfer_number', 'TRF-SIM-001')->first();
    if ($transfer === null) {
        $transferStock = MedicineStock::query()->withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('warehouse_id', $branchWarehouse->id)
            ->where('medicine_id', $salesProducts['PRD-ORS']->id)
            ->where('quantity', '>=', 20)
            ->orderByDesc('quantity')
            ->firstOrFail();
        $duplicatePayload = [
            'source_warehouse_id' => $branchWarehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'transfer_number' => 'TRF-SIM-DUPLICATE-REJECT',
            'requested_at' => now()->setTime(13, 0)->toDateTimeString(),
            'notes' => 'Validasi batch sumber duplikat.',
            'items' => [
                ['source_stock_id' => $transferStock->id, 'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id, 'requested_quantity' => 2],
                ['source_stock_id' => $transferStock->id, 'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id, 'requested_quantity' => 3],
            ],
        ];
        $harness->scenario('SIM-TRANSFER-DUPLICATE-REJECT', 'Menolak batch sumber ganda tanpa mengubah stok', $finance, 'POST', 'warehouse-transfers.store', payload: $duplicatePayload, expectedStatuses: [422]);
        $harness->scenario('SIM-TRANSFER-CREATE', 'Admin pusat membuat transfer stok antar cabang', $finance, 'POST', 'warehouse-transfers.store', payload: [
            'source_warehouse_id' => $branchWarehouse->id,
            'destination_warehouse_id' => $destinationWarehouse->id,
            'transfer_number' => 'TRF-SIM-001',
            'requested_at' => now()->setTime(13, 5)->toDateTimeString(),
            'notes' => 'Redistribusi Oralit ke cabang Sidoarjo.',
            'items' => [[
                'source_stock_id' => $transferStock->id,
                'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id,
                'requested_quantity' => 10,
                'notes' => 'Batch dengan masa simpan terdekat didahulukan.',
            ]],
        ], expectedStatuses: [201]);
        $transfer = WarehouseTransfer::query()->withoutGlobalScopes()->where('transfer_number', 'TRF-SIM-001')->firstOrFail();
    }
    if ($transfer->status->value === 'requested') {
        $harness->scenario('SIM-TRANSFER-APPROVE', 'Super-admin menyetujui transfer lintas cabang', $admin, 'POST', 'warehouse-transfers.approve', [$transfer]);
        $transfer->refresh();
    }
    if ($transfer->status->value === 'approved') {
        $harness->scenario('SIM-TRANSFER-SHIP', 'Admin pusat mengirim stok dari gudang sumber', $finance, 'POST', 'warehouse-transfers.ship', [$transfer]);
        $transfer->refresh();
    }
    if ($transfer->status->value === 'shipped') {
        $harness->scenario('SIM-TRANSFER-RECEIVE', 'Admin pusat menerima stok di gudang tujuan', $finance, 'POST', 'warehouse-transfers.receive', [$transfer]);
        $transfer->refresh();
    }

    if (StockMovement::query()->where('reference_number', 'ADJ-SIM-IN-001')->doesntExist()) {
        $harness->scenario('SIM-ADJUST-MISSING-SOURCE', 'Menolak adjustment tanpa referensi dan alasan', $warehouseUser, 'POST', 'stocks.adjustments.store', payload: [
            'branch_id' => $branch->id,
            'medicine_id' => $salesProducts['PRD-ORS']->id,
            'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id,
            'batch_number' => 'ORS-OPEN-2607',
            'expired_at' => now()->addMonths(18)->toDateString(),
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 5,
        ], expectedStatuses: [422]);
        $harness->scenario('SIM-ADJUST-IN', 'Petugas gudang mencatat penambahan hasil hitung ulang', $warehouseUser, 'POST', 'stocks.adjustments.store', payload: [
            'idempotency_key' => 'sim-adjust-in-001',
            'branch_id' => $branch->id,
            'medicine_id' => $salesProducts['PRD-ORS']->id,
            'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id,
            'batch_number' => 'ORS-OPEN-2607',
            'expired_at' => now()->addMonths(18)->toDateString(),
            'received_at' => now()->subDays(5)->toDateString(),
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 5,
            'reference_number' => 'ADJ-SIM-IN-001',
            'notes' => 'Lima sachet ditemukan pada rak display saat rekonsiliasi.',
        ], expectedStatuses: [201]);
        $harness->scenario('SIM-ADJUST-NEGATIVE-REJECT', 'Menolak pengurangan stok melebihi saldo tersedia', $warehouseUser, 'POST', 'stocks.adjustments.store', payload: [
            'idempotency_key' => 'sim-adjust-negative-reject',
            'branch_id' => $branch->id,
            'medicine_id' => $salesProducts['PRD-ORS']->id,
            'unit_id' => $salesProducts['PRD-ORS']->medicine_unit_id,
            'batch_number' => 'ORS-OPEN-2607',
            'expired_at' => now()->addMonths(18)->toDateString(),
            'movement_type' => StockMovementType::AdjustmentOut->value,
            'quantity' => 999999,
            'reference_number' => 'ADJ-SIM-OUT-REJECT',
            'notes' => 'Simulasi pengurangan tidak wajar.',
        ], expectedStatuses: [422]);
    }

    $maskStock = MedicineStock::query()->withoutGlobalScopes()
        ->where('branch_id', $branch->id)
        ->where('warehouse_id', $branchWarehouse->id)
        ->where('medicine_id', $salesProducts['PRD-MASK']->id)
        ->firstOrFail();
    $opnameApproval = ApprovalRequest::query()
        ->where('module', 'inventory')
        ->where('action', 'stock-adjustment')
        ->where('approvable_type', 'App\\Models\\StockOpname')
        ->whereHasMorph('approvable', ['App\\Models\\StockOpname'], fn ($query) => $query->where('notes', 'Selisih dua pcs akibat kemasan display rusak.'))
        ->latest('id')
        ->first();
    if ($opnameApproval === null) {
        $harness->scenario('SIM-OPNAME-CREATE', 'Petugas gudang mencatat selisih stock opname', $warehouseUser, 'POST', 'stocks.opnames.store', payload: [
            'idempotency_key' => 'sim-opname-001',
            'medicine_stock_id' => $maskStock->id,
            'unit_id' => $salesProducts['PRD-MASK']->medicine_unit_id,
            'opname_date' => now()->toDateString(),
            'counted_quantity' => max((float) $maskStock->quantity - 2, 0),
            'notes' => 'Selisih dua pcs akibat kemasan display rusak.',
        ], expectedStatuses: [201]);
        $opnameApproval = ApprovalRequest::query()
            ->where('module', 'inventory')
            ->where('action', 'stock-adjustment')
            ->where('status', 'pending')
            ->latest('id')
            ->firstOrFail();
    }
    if ($opnameApproval->status === 'pending') {
        $harness->scenario('SIM-OPNAME-APPROVE', 'Supervisor menyetujui selisih stock opname', $supervisor, 'POST', 'stocks.adjustments.approve', [$opnameApproval], [
            'approval_notes' => 'Berita acara dan hitung ulang fisik telah sesuai.',
        ]);
    }

    $returnReasonCode = (string) (DB::table('return_reasons')->where('code', 'damaged')->where('is_active', true)->value('code')
        ?? DB::table('return_reasons')->where('is_active', true)->orderBy('sort_order')->value('code'));
    if ($returnReasonCode === '') {
        throw new RuntimeException('Master alasan retur aktif tidak tersedia.');
    }

    $customerReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-SIM-CUSTOMER-001')->first();
    if ($customerReturn === null) {
        $sourceSaleItem = $cashSale->items()->where('medicine_id', $salesProducts['PRD-PCT500']->id)->firstOrFail();
        $harness->scenario('SIM-CUSTOMER-RETURN-CREATE', 'Petugas membuat customer return dengan checklist lengkap', $warehouseUser, 'POST', 'returns.store', payload: [
            'idempotency_key' => 'sim-customer-return-001',
            'return_number' => 'RT-SIM-CUSTOMER-001',
            'type' => ReturnOrderType::Sale->value,
            'sale_id' => $cashSale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'return_date' => now()->toDateString(),
            'return_note_number' => 'NR-SIM-CUSTOMER-001',
            'notes' => 'Customer mengembalikan satu tablet karena strip penyok.',
            'settlement_notes' => 'Selisih exchange dibayar pada transaksi pengganti.',
            'document_notes' => 'Invoice dan kondisi kemasan telah diperiksa.',
            'customer_checklist' => [
                'invoice' => true,
                'receipt' => true,
                'packaging' => true,
                'seal' => true,
                'box' => true,
                'accessories' => true,
            ],
            'items' => [[
                'sale_item_id' => $sourceSaleItem->id,
                'quantity' => 1,
                'reason_code' => $returnReasonCode,
                'reason' => 'Strip luar penyok, tablet dan segel primer masih utuh.',
            ]],
        ], expectedStatuses: [201]);
        $customerReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-SIM-CUSTOMER-001')->firstOrFail();
    }
    if ($customerReturn->status->value === 'draft') {
        $harness->scenario('SIM-CUSTOMER-RETURN-SUBMIT', 'Petugas mengajukan customer return', $warehouseUser, 'POST', 'returns.submit', [$customerReturn]);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'waiting_pharmacist_approval') {
        $harness->scenario('SIM-CUSTOMER-RETURN-CREATOR-REJECT', 'Mencegah pembuat retur menyetujui dokumennya sendiri', $warehouseUser, 'POST', 'returns.approve', [$customerReturn], [
            'approval_notes' => 'Percobaan self approval.',
        ], [403]);
        $harness->scenario('SIM-CUSTOMER-RETURN-PHARM-APPROVE', 'Apoteker menyetujui customer return', $pharmacistUser, 'POST', 'returns.approve', [$customerReturn], [
            'approval_notes' => 'Produk aman untuk menjalani inspeksi fisik.',
        ]);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'approved' && in_array($customerReturn->inspection_status, [null, 'waiting_inspection'], true)) {
        $harness->scenario('SIM-CUSTOMER-RETURN-INSPECTION-START', 'Petugas memulai inspeksi fisik customer return', $warehouseUser, 'POST', 'returns.inspection.start', [$customerReturn], [
            'inspection_notes' => 'Segel primer, batch, dan tanggal kedaluwarsa diperiksa.',
        ]);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'approved' && $customerReturn->inspection_status === 'inspection_in_progress') {
        $returnItem = $customerReturn->items()->firstOrFail();
        $harness->scenario('SIM-CUSTOMER-RETURN-INSPECTION-COMPLETE', 'Petugas menyelesaikan inspeksi dan mengembalikan item layak jual ke stok', $warehouseUser, 'POST', 'returns.inspection.complete', [$customerReturn], [
            'inspection_notes' => 'Tablet, segel primer, dan identitas batch layak dijual kembali.',
            'items' => [[
                'id' => $returnItem->id,
                'inspection_result' => 'LAYAK_JUAL',
                'inspection_note' => 'Produk layak jual; hanya kemasan sekunder yang penyok.',
            ]],
        ]);
        $customerReturn->refresh();
    }
    if ($customerReturn->status->value === 'completed') {
        $harness->scenario('SIM-CUSTOMER-RETURN-SOURCE-VOID-REJECT', 'Menolak void invoice yang sudah memiliki customer return selesai', $finance, 'DELETE', 'sales.destroy', [$cashSale], [
            'void_notes' => 'Percobaan void setelah retur selesai.',
        ], [422]);
    }

    $supplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-SIM-SUPPLIER-001')->first();
    if ($supplierReturn === null) {
        $sourceReceipt = GoodsReceipt::query()->withoutGlobalScopes()->where('receipt_number', 'GR-SIM-20260716-001')->firstOrFail();
        $sourceReceiptItem = $sourceReceipt->items()
            ->where('medicine_id', $salesProducts['PRD-VITC']->id)
            ->firstOrFail();
        $harness->scenario('SIM-SUPPLIER-RETURN-CREATE', 'Petugas membuat supplier return dari Goods Receiving', $warehouseUser, 'POST', 'returns.store', payload: [
            'idempotency_key' => 'sim-supplier-return-001',
            'return_number' => 'RT-SIM-SUPPLIER-001',
            'type' => ReturnOrderType::Purchase->value,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $sourceReceipt->id,
            'return_date' => now()->toDateString(),
            'return_note_number' => 'NR-SIM-SUPPLIER-001',
            'notes' => 'Lima tablet dikembalikan karena kemasan luar rusak saat transportasi.',
            'items' => [[
                'purchase_order_item_id' => $sourceReceiptItem->purchase_order_item_id,
                'goods_receipt_item_id' => $sourceReceiptItem->id,
                'quantity' => 5,
                'reason_code' => $returnReasonCode,
                'reason' => 'Kemasan sekunder rusak dan disepakati untuk retur supplier.',
            ]],
        ], expectedStatuses: [201]);
        $supplierReturn = ReturnOrder::query()->withoutGlobalScopes()->where('return_number', 'RT-SIM-SUPPLIER-001')->firstOrFail();
    }
    if ($supplierReturn->status->value === 'draft') {
        $harness->scenario('SIM-SUPPLIER-RETURN-SUBMIT', 'Petugas mengajukan supplier return', $warehouseUser, 'POST', 'returns.submit', [$supplierReturn]);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'waiting_approval') {
        $harness->scenario('SIM-SUPPLIER-RETURN-APPROVE', 'Supervisor menyetujui supplier return', $supervisor, 'POST', 'returns.approve', [$supplierReturn], [
            'approval_notes' => 'Bukti receiving dan kondisi kemasan sesuai.',
        ]);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'waiting_pickup') {
        $harness->scenario('SIM-SUPPLIER-RETURN-SEND', 'Petugas mengirim supplier return melalui kurir', $warehouseUser, 'POST', 'returns.send', [$supplierReturn], [
            'pickup_method' => 'courier',
            'courier_name' => 'JNE Simulasi',
            'tracking_number' => 'JNE-SIM-RET-001',
            'pickup_date' => now()->toDateString(),
            'shipping_date' => now()->toDateString(),
        ]);
        $supplierReturn->refresh();
    }
    if ($supplierReturn->status->value === 'shipping') {
        $harness->scenario('SIM-SUPPLIER-RETURN-RECEIVE', 'Petugas mencatat barang diterima supplier', $warehouseUser, 'POST', 'returns.receive', [$supplierReturn], [
            'delivered_date' => now()->addDay()->toDateString(),
        ]);
        $supplierReturn->refresh();
    }
    if (in_array($supplierReturn->status->value, ['waiting_credit_note', 'received_by_supplier'], true) && ! $supplierReturn->hasRegisteredCreditNote()) {
        $harness->scenario('SIM-SUPPLIER-RETURN-CREDIT-NOTE', 'Finance meregistrasi credit note supplier', $finance, 'POST', 'returns.credit-note', [$supplierReturn], [
            'credit_note_number' => 'CN-SIM-SUPPLIER-001',
            'credit_note_date' => now()->addDay()->toDateString(),
            'credit_note_reference' => 'ENSEVAL-CN-SIM-001',
            'credit_note_amount' => (float) $supplierReturn->subtotal,
        ]);
        $supplierReturn->refresh();
        $harness->scenario('SIM-SUPPLIER-RETURN-CREDIT-NOTE-REPLAY', 'Menolak registrasi credit note kedua pada retur yang sama', $finance, 'POST', 'returns.credit-note', [$supplierReturn], [
            'credit_note_number' => 'CN-SIM-SUPPLIER-REPLAY',
            'credit_note_date' => now()->addDay()->toDateString(),
            'credit_note_amount' => (float) $supplierReturn->subtotal,
        ], [403]);
    }
    if ($supplierReturn->status->value === 'credit_note_registered') {
        $harness->scenario('SIM-SUPPLIER-RETURN-COMPLETE', 'Finance menyelesaikan supplier return dan memposting pengurangan stok', $finance, 'POST', 'returns.complete', [$supplierReturn], [
            'approval_notes' => 'Credit note tervalidasi dan stok retur siap diposting.',
        ]);
        $supplierReturn->refresh();
    }

    $expensePayload = [
        'idempotency_key' => 'sim-expense-electricity-001',
        'branch_id' => $branch->id,
        'transaction_date' => now()->toDateString(),
        'expense_category' => 'electricity',
        'payment_method' => 'transfer',
        'amount' => 275000,
        'reference_number' => 'PLN-SIM-20260716-001',
        'notes' => 'Tagihan listrik cabang berdasarkan invoice resmi.',
    ];
    if (FinancialRecord::query()->where('reference_number', 'PLN-SIM-20260716-001')->doesntExist()) {
        $invalidExpense = $expensePayload;
        unset($invalidExpense['reference_number'], $invalidExpense['notes']);
        $harness->scenario('SIM-EXPENSE-SOURCE-REJECT', 'Menolak biaya operasional tanpa sumber dan alasan', $finance, 'POST', 'financial-records.operational-expenses.store', payload: $invalidExpense, expectedStatuses: [422]);
        $firstExpense = $harness->scenario('SIM-EXPENSE-CREATE', 'Finance mencatat biaya listrik cabang', $finance, 'POST', 'financial-records.operational-expenses.store', payload: $expensePayload, expectedStatuses: [201]);
        $replayedExpense = $harness->scenario('SIM-EXPENSE-IDEMPOTENT-REPLAY', 'Mengulang biaya dengan idempotency key tanpa duplikasi', $finance, 'POST', 'financial-records.operational-expenses.store', payload: $expensePayload, expectedStatuses: [201]);
        if ($firstExpense->json('data.id') !== $replayedExpense->json('data.id') || FinancialRecord::query()->where('reference_number', 'PLN-SIM-20260716-001')->count() !== 1) {
            throw new RuntimeException('Idempotency biaya operasional gagal mencegah duplikasi.');
        }
    }

    if (in_array('--create-recovery-sentinel', $argv, true)
        && FinancialRecord::query()->where('reference_number', 'RECOVERY-SENTINEL-001')->doesntExist()) {
        $harness->scenario('SIM-RECOVERY-SENTINEL', 'Membuat transaksi sentinel setelah backup melalui workflow finance', $finance, 'POST', 'financial-records.operational-expenses.store', payload: [
            'idempotency_key' => 'sim-recovery-sentinel-001',
            'branch_id' => $branch->id,
            'transaction_date' => now()->toDateString(),
            'expense_category' => 'other',
            'payment_method' => 'transfer',
            'amount' => 12345,
            'reference_number' => 'RECOVERY-SENTINEL-001',
            'notes' => 'Transaksi sementara untuk membuktikan restore recovery point.',
        ], expectedStatuses: [201]);
    }

    $currentCashSession->refresh();
    if ($currentCashSession->status->value === 'open') {
        $expectedCash = (float) $currentCashSession->expected_cash;
        $harness->scenario('SIM-CURRENT-CASH-CLOSE', 'Kasir menutup kas utama dengan selisih kecil terdokumentasi', $cashier, 'POST', 'cash.close', [$currentCashSession], [
            'expected_cash' => $expectedCash,
            'actual_cash' => max($expectedCash - 500, 0),
            'closing_notes' => 'Selisih Rp500 dicatat untuk evaluasi supervisor.',
        ]);
        $currentCashSession->refresh();
    }
    if ($currentCashSession->status->value === 'pending_approval') {
        $harness->scenario('SIM-CURRENT-CASH-APPROVE', 'Supervisor menyetujui penutupan kas utama', $supervisor, 'POST', 'cash.approve', [$currentCashSession], [
            'approval_notes' => 'Selisih kecil dapat dijelaskan dan bukti transaksi lengkap.',
        ]);
    }
    $currentShiftSession->refresh();
    if ($currentShiftSession->status->value === 'open') {
        $harness->scenario('SIM-CURRENT-SHIFT-CLOSE', 'Petugas menutup shift hari simulasi utama', $warehouseUser, 'POST', 'shifts.sessions.close', [$currentShiftSession], [
            'closing_notes' => 'Kas disetujui, serah terima stok dan operasional selesai.',
        ]);
    }

    DB::disconnect();
    $owner = User::query()->where('email', 'owner@apotek.local')->firstOrFail();
    $harness->scenario('SIM-DB-RECONNECT', 'Memastikan aplikasi pulih setelah koneksi database diputus terkontrol', $owner, 'GET', 'dashboard');
    $harness->scenario('SIM-AUTH-LOGOUT', 'Admin mengakhiri sesi operasional secara resmi', $admin, 'POST', 'logout');

    echo json_encode([
        'status' => 'PASS',
        'results' => $harness->results(),
        'branch_id' => $branch->id,
        'secondary_branch_id' => $secondaryBranch->id,
        'counts' => [
            'users' => User::query()->count(),
            'warehouses' => Warehouse::query()->count(),
            'suppliers' => Supplier::query()->count(),
            'customers' => Patient::query()->count(),
            'products' => Medicine::query()->count(),
            'purchase_requests' => PurchaseRequest::query()->count(),
            'purchase_orders' => PurchaseOrder::query()->count(),
            'goods_receipts' => GoodsReceipt::query()->count(),
            'supplier_invoices' => SupplierInvoice::query()->count(),
            'supplier_payments' => SupplierPayment::query()->count(),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally {
    // Process termination releases the local test kernel without mutating data.
}
