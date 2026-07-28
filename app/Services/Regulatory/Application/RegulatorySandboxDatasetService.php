<?php

namespace App\Services\Regulatory\Application;

use App\Models\Branch;
use App\Models\DocumentType;
use App\Models\Medicine;
use App\Models\Pharmacist;
use App\Models\ProcurementLetter;
use App\Models\PurchaseOrder;
use App\Models\RegulatoryAssignment;
use App\Models\RegulatoryAuthorityAssignment;
use App\Models\RegulatoryCategory;
use App\Models\RegulatoryFacilityProfile;
use App\Models\RegulatoryLegalSource;
use App\Models\RegulatoryProductProfile;
use App\Models\RegulatoryRule;
use App\Models\RegulatorySupplierQualification;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

final readonly class RegulatorySandboxDatasetService
{
    private const EFFECTIVE_FROM = '2026-01-01';

    private const VERSION = 'sandbox-005b-1.0';

    public function __construct(private RegulatoryMasterService $masterService) {}

    /**
     * @return array<string, mixed>
     */
    public function install(?int $targetPurchaseOrders = null): array
    {
        RegulatorySandboxMarker::assertRuntime();
        $targetPurchaseOrders ??= (int) config('regulatory.sandbox.target_purchase_orders', 1000);
        $targetPurchaseOrders = max(1, $targetPurchaseOrders);
        $this->assertPlatformBaseline();

        $routes = $this->routeProducts();
        $this->clearRegulatoryRuntime();
        $this->anonymizeOperationalMaster();
        $actors = $this->actors();
        $this->installEnvironmentMarkers();
        $letters = $this->procurementLetters();
        $this->routePurchaseOrders($routes, $letters);
        $purchaseOrderCounts = $this->expandPurchaseOrders($targetPurchaseOrders);
        $this->markPurchaseOrders();

        $authorContext = $this->context((int) $actors['master_author']->id, 'master-author');
        $approverContext = $this->context((int) $actors['master_approver']->id, 'master-approver');
        $source = $this->legalSource($authorContext, $approverContext);
        $categories = $this->categories($source, $authorContext, $approverContext);
        $documentTypes = DocumentType::query()
            ->whereIn('code', $this->documentTypeCodes())
            ->get()
            ->keyBy('code');

        $this->rules($source, $categories, $documentTypes, $authorContext, $approverContext);
        $this->productProfilesAndAssignments(
            $source,
            $categories,
            $documentTypes,
            $routes,
            $authorContext,
            $approverContext
        );
        $this->supplierQualifications(
            $source,
            $categories,
            $authorContext,
            $approverContext
        );
        $this->facilityProfiles(
            $source,
            $authorContext,
            $approverContext
        );
        $this->authorityAssignments(
            $source,
            (int) $actors['apj']->id,
            $authorContext,
            $approverContext
        );

        return [
            'status' => 'PASS',
            'database' => DB::connection()->getDatabaseName(),
            'marker' => RegulatorySandboxMarker::expected(),
            'target_purchase_orders' => $targetPurchaseOrders,
            'purchase_orders_before' => $purchaseOrderCounts['before'],
            'purchase_orders_created' => $purchaseOrderCounts['created'],
            'purchase_orders_after' => $purchaseOrderCounts['after'],
            'actors' => collect($actors)
                ->map(fn (User $user): array => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->roles->pluck('name')->values()->all(),
                ])
                ->all(),
            'coverage' => $this->coverage(),
            'route_distribution' => $this->routeDistribution(),
        ];
    }

    private function assertPlatformBaseline(): void
    {
        foreach ($this->documentTypeCodes() as $code) {
            if (! DocumentType::query()->where('code', $code)->where('is_active', true)->exists()) {
                throw new RegulatoryException(
                    'REG.SANDBOX.DOCUMENT_TYPE_MISSING',
                    'The sandbox requires the approved Document Type baseline.',
                    ['document_type_code' => $code]
                );
            }
        }

        if (! Schema::hasTable('document_platform_templates')
            || DB::table('document_platform_templates')->where('active', true)->count() < 8) {
            throw new RegulatoryException(
                'REG.SANDBOX.TEMPLATE_BASELINE_MISSING',
                'The sandbox requires the approved Enterprise Document Platform templates.'
            );
        }
    }

    /**
     * @return array<int, string>
     */
    private function routeProducts(): array
    {
        $explicit = [
            'PRD-PCT500' => 'regular_drug',
            'PRD-AMX500' => 'regular_drug',
            'PRD-VITC' => 'regular_drug',
            'PRD-ORS' => 'quasi_drug',
            'PRD-PVI60' => 'pkrt',
            'PRD-MASK' => 'bmhp',
            'PRD-THERMO' => 'medical_device',
            'PRD-HERBAL' => 'natural_medicine',
            'MATRIX-OBAT-KERAS' => 'regular_drug',
            'MATRIX-OBAT-BEBAS' => 'oot',
            'MATRIX-OBAT-BT' => 'precursor',
            'MATRIX-PSIKOTROPIKA' => 'psychotropic',
            'MATRIX-NARKOTIKA' => 'narcotic',
            'MATRIX-HERBAL' => 'natural_medicine',
            'MATRIX-VITAMIN' => 'health_supplement',
            'MATRIX-BMHP' => 'bmhp',
            'MATRIX-COSMETIC' => 'cosmetic',
            'MATRIX-ALKES' => 'medical_device',
            'PRD-SIM004-FEFO' => 'non_regulated_procurement',
            'V21-BATCH-LIVE-20260718-001' => 'regular_drug',
        ];
        $products = Medicine::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'code']);
        if ($products->isEmpty()) {
            throw new RegulatoryException(
                'REG.SANDBOX.PRODUCT_MISSING',
                'The source clone does not contain products for regulatory onboarding.'
            );
        }

        $parents = $products->mapWithKeys(fn (Medicine $product): array => [
            (int) $product->id => (int) $product->id,
        ])->all();
        $find = function (int $id) use (&$parents, &$find): int {
            if ($parents[$id] !== $id) {
                $parents[$id] = $find($parents[$id]);
            }

            return $parents[$id];
        };
        $union = function (int $left, int $right) use (&$parents, $find): void {
            $leftRoot = $find($left);
            $rightRoot = $find($right);
            if ($leftRoot !== $rightRoot) {
                $parents[$rightRoot] = $leftRoot;
            }
        };
        DB::table('purchase_order_items')
            ->select('purchase_order_id')
            ->selectRaw('GROUP_CONCAT(DISTINCT medicine_id ORDER BY medicine_id) AS medicine_ids')
            ->groupBy('purchase_order_id')
            ->orderBy('purchase_order_id')
            ->get()
            ->each(function (object $row) use ($union): void {
                $ids = array_values(array_filter(array_map('intval', explode(',', (string) $row->medicine_ids))));
                foreach (array_slice($ids, 1) as $id) {
                    $union($ids[0], $id);
                }
            });

        $components = [];
        foreach (array_keys($parents) as $productId) {
            $components[$find($productId)][] = $productId;
        }
        $productsById = $products->keyBy(fn (Medicine $product): int => (int) $product->id);
        $fallbackRoutes = array_keys($this->routeDefinitions());
        $routes = [];
        $fallbackIndex = 0;
        foreach ($components as $component) {
            $explicitRoutes = collect($component)
                ->map(fn (int $id): ?string => $explicit[(string) $productsById[$id]->code] ?? null)
                ->filter()
                ->unique()
                ->values();
            if ($explicitRoutes->count() > 1) {
                throw new RegulatoryException(
                    'REG.SANDBOX.MIXED_LEGACY_ROUTE',
                    'A source Purchase Order component maps to multiple legacy routes.',
                    ['medicine_ids' => $component, 'routes' => $explicitRoutes->all()]
                );
            }
            $route = $explicitRoutes->first()
                ?? $fallbackRoutes[$fallbackIndex++ % count($fallbackRoutes)];
            foreach ($component as $medicineId) {
                $routes[$medicineId] = $route;
            }
        }
        ksort($routes);

        return $routes;
    }

    private function clearRegulatoryRuntime(): void
    {
        $tables = [
            'document_platform_batch_items',
            'document_platform_batches',
            'document_platform_activities',
            'document_platform_artifacts',
            'document_platform_documents',
            'document_registry_evidence',
            'document_registry_activities',
            'document_registry_artifacts',
            'regulatory_document_instances',
            'regulatory_document_packages',
            'regulatory_shadow_comparisons',
            'regulatory_operation_metrics',
            'document_registries',
            'document_number_sequences',
            'regulatory_rules',
            'regulatory_authority_assignments',
            'regulatory_facility_profiles',
            'regulatory_supplier_qualifications',
            'regulatory_assignments',
            'regulatory_product_profiles',
            'regulatory_categories',
            'regulatory_legal_sources',
            'audit_logs',
        ];

        Schema::disableForeignKeyConstraints();
        try {
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function anonymizeOperationalMaster(): void
    {
        $marker = $this->markerText();
        $this->anonymizeTable('users', 'User', [
            'name' => fn (int $id): string => "SANDBOX User {$id}",
            'email' => fn (int $id): string => "sandbox.user.{$id}@example.invalid",
            'remember_token' => fn (): null => null,
        ]);
        $this->anonymizeTable('branches', 'Facility', [
            'code' => fn (int $id): string => sprintf('SBX-BR-%03d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Facility %03d', $id),
            'phone' => fn (int $id): string => sprintf('000-SBX-BR-%03d', $id),
            'address' => fn (int $id): string => "SANDBOX Address Facility {$id}",
            'city' => fn (): string => 'SANDBOX City',
            'province' => fn (): string => 'SANDBOX Province',
            'postal_code' => fn (int $id): string => sprintf('9%04d', $id % 10000),
        ], forceActive: true);
        $this->anonymizeTable('suppliers', 'Distributor', [
            'code' => fn (int $id): string => sprintf('SBX-SUP-%04d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Distributor %04d', $id),
            'pic_name' => fn (int $id): string => "SANDBOX PIC {$id}",
            'phone' => fn (int $id): string => sprintf('000-SBX-SUP-%04d', $id),
            'email' => fn (int $id): string => "sandbox.supplier.{$id}@example.invalid",
            'address' => fn (int $id): string => "SANDBOX Distributor Address {$id}",
            'city' => fn (): string => 'SANDBOX City',
            'province' => fn (): string => 'SANDBOX Province',
            'postal_code' => fn (int $id): string => sprintf('8%04d', $id % 10000),
            'tax_number' => fn (int $id): string => sprintf('SANDBOX-NPWP-%06d', $id),
            'notes' => fn (): string => $marker,
        ], forceActive: true);
        $this->anonymizeTable('medicines', 'Product', [
            'code' => fn (int $id): string => sprintf('SBX-MED-%05d', $id),
            'barcode' => fn (int $id): string => sprintf('SBXBAR%08d', $id),
            'internal_barcode' => fn (int $id): string => sprintf('SBXINT%08d', $id),
            'manufacturer_barcode' => fn (int $id): string => sprintf('SBXMFG%08d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Product %05d', $id),
            'generic_name' => fn (int $id): string => sprintf('SANDBOX Generic %05d', $id),
            'brand' => fn (int $id): string => sprintf('SANDBOX Brand %05d', $id),
            'description' => fn (): string => $marker,
            'notes' => fn (): string => $marker,
        ], forceActive: true);
        $this->anonymizeTable('pharmacists', 'APJ', [
            'code' => fn (int $id): string => sprintf('SBX-APJ-%03d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX APJ %03d', $id),
            'sip_number' => fn (int $id): string => sprintf('SANDBOX-SIPA-%06d', $id),
            'str_number' => fn (int $id): string => sprintf('SANDBOX-STRA-%06d', $id),
            'phone' => fn (int $id): string => sprintf('000-SBX-APJ-%03d', $id),
            'email' => fn (int $id): string => "sandbox.apj.{$id}@example.invalid",
            'address' => fn (int $id): string => "SANDBOX APJ Address {$id}",
            'notes' => fn (): string => $marker,
        ], forceActive: true);
        $this->anonymizeTable('doctors', 'Doctor', [
            'code' => fn (int $id): string => sprintf('SBX-DOC-%04d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Doctor %04d', $id),
            'sip_number' => fn (int $id): string => sprintf('SANDBOX-SIPD-%06d', $id),
            'phone' => fn (int $id): string => sprintf('000-SBX-DOC-%04d', $id),
            'email' => fn (int $id): string => "sandbox.doctor.{$id}@example.invalid",
            'address' => fn (int $id): string => "SANDBOX Doctor Address {$id}",
        ]);
        $this->anonymizeTable('patients', 'Patient', [
            'medical_record_number' => fn (int $id): string => sprintf('SBX-MRN-%07d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Patient %06d', $id),
            'phone' => fn (int $id): string => sprintf('000-SBX-PAT-%06d', $id),
            'email' => fn (int $id): string => "sandbox.patient.{$id}@example.invalid",
            'address' => fn (int $id): string => "SANDBOX Patient Address {$id}",
        ]);
        $this->anonymizeTable('medicine_manufacturers', 'Manufacturer', [
            'code' => fn (int $id): string => sprintf('SBX-MFG-%04d', $id),
            'name' => fn (int $id): string => sprintf('SANDBOX Manufacturer %04d', $id),
            'phone' => fn (int $id): string => sprintf('000-SBX-MFG-%04d', $id),
            'email' => fn (int $id): string => "sandbox.manufacturer.{$id}@example.invalid",
            'address' => fn (int $id): string => "SANDBOX Manufacturer Address {$id}",
        ]);

        if (Schema::hasTable('purchase_order_status_histories')
            && Schema::hasColumn('purchase_order_status_histories', 'notes')) {
            DB::table('purchase_order_status_histories')->update(['notes' => $marker]);
        }
    }

    /**
     * @param  array<string, callable(int): mixed>  $values
     */
    private function anonymizeTable(
        string $table,
        string $label,
        array $values,
        bool $forceActive = false
    ): void {
        if (! Schema::hasTable($table)) {
            return;
        }

        DB::table($table)->orderBy('id')->get(['id'])->each(
            function (object $row) use ($table, $values, $forceActive): void {
                $attributes = [];
                foreach ($values as $column => $factory) {
                    if (Schema::hasColumn($table, $column)) {
                        $attributes[$column] = $factory((int) $row->id);
                    }
                }
                if ($forceActive && Schema::hasColumn($table, 'status')) {
                    $attributes['status'] = 'active';
                }
                if (Schema::hasColumn($table, 'deleted_at')) {
                    $attributes['deleted_at'] = null;
                }
                if ($attributes === []) {
                    return;
                }
                DB::table($table)->where('id', $row->id)->update($attributes);
            }
        );
    }

    /**
     * @return array<string, User>
     */
    private function actors(): array
    {
        $definitions = [
            'master_author' => ['Master Author', 'super-admin'],
            'master_approver' => ['Master Approver', 'super-admin'],
            'purchasing' => ['Purchasing', 'purchasing'],
            'warehouse' => ['Warehouse', 'admin-cabang'],
            'finance' => ['Finance', 'admin-pusat'],
            'apj' => ['APJ', 'apoteker'],
            'owner' => ['Owner', 'owner'],
            'auditor' => ['Auditor', 'supervisor'],
        ];
        $actors = [];
        $branchIds = Branch::query()->where('status', 'active')->pluck('id')->map('intval')->all();
        foreach ($definitions as $key => [$label, $roleName]) {
            $role = Role::query()->where('name', $roleName)->first();
            if (! $role instanceof Role) {
                throw new RegulatoryException(
                    'REG.SANDBOX.ROLE_MISSING',
                    'A required sandbox persona role is missing.',
                    ['role' => $roleName]
                );
            }
            $user = User::query()->updateOrCreate([
                'email' => "sandbox.actor.{$key}@example.invalid",
            ], [
                'name' => "SANDBOX {$label}",
                'password' => Hash::make('Sandbox-Only-005B!'),
                'status' => 'active',
                'force_password_change' => true,
                'email_verified_at' => now(),
            ]);
            $user->roles()->sync([$role->id]);
            if ($branchIds !== []) {
                $pivot = collect($branchIds)->mapWithKeys(fn (int $branchId, int $index): array => [
                    $branchId => [
                        'is_primary' => $index === 0,
                        'status' => 'active',
                    ],
                ])->all();
                $user->branches()->syncWithoutDetaching($pivot);
            }
            $actors[$key] = $user->load('roles.permissions');
        }

        if (! Pharmacist::query()->withoutGlobalScopes()->whereNull('deleted_at')->exists()) {
            Pharmacist::query()->withoutGlobalScopes()->create([
                'user_id' => $actors['apj']->id,
                'code' => 'SBX-APJ-001',
                'name' => 'SANDBOX APJ 001',
                'sip_number' => 'SANDBOX-SIPA-000001',
                'str_number' => 'SANDBOX-STRA-000001',
                'phone' => '000-SBX-APJ-001',
                'email' => 'sandbox.apj.1@example.invalid',
                'address' => 'SANDBOX APJ Address 1',
                'status' => 'active',
                'notes' => $this->markerText(),
            ]);
        }
        DB::table('pharmacists')
            ->whereNull('deleted_at')
            ->update(['user_id' => $actors['apj']->id, 'status' => 'active']);

        return $actors;
    }

    private function installEnvironmentMarkers(): void
    {
        foreach ([
            'sandbox_environment' => 'sandbox',
            'sandbox_status' => 'dummy',
            'sandbox_verified' => 'sandbox',
            'sandbox_dataset' => (string) config('regulatory.sandbox.dataset', 'ERP-V22-005B'),
            'sandbox_production_eligible' => 'false',
        ] as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'group' => 'regulatory_sandbox',
                    'label' => ucwords(str_replace('_', ' ', $key)),
                    'type' => 'text',
                    'value' => $value,
                    'options' => RegulatorySandboxMarker::expected(),
                    'sort_order' => 0,
                ]
            );
        }
    }

    /**
     * @return array<string, ProcurementLetter>
     */
    private function procurementLetters(): array
    {
        ProcurementLetter::query()->withTrashed()->orderBy('id')->get()->each(
            function (ProcurementLetter $letter): void {
                $letter->forceFill([
                    'code' => sprintf('SBX-LEGACY-%04d', $letter->id),
                    'name' => sprintf('SANDBOX Legacy Letter %04d', $letter->id),
                    'letter_category' => 'sandbox_legacy',
                    'description' => $this->markerText(),
                    'template_document' => null,
                    'document_number_type' => sprintf('sandbox.legacy.%04d', $letter->id),
                    'number_prefix' => 'SBX',
                    'notes' => $this->markerText(),
                    'is_active' => false,
                ])->save();
            }
        );

        $letters = [];
        foreach ($this->routeDefinitions() as $route => $definition) {
            $letters[$route] = ProcurementLetter::query()->create([
                'code' => 'SBX-'.strtoupper(str_replace('_', '-', $route)),
                'name' => 'SANDBOX '.$definition['document_type_code'],
                'letter_category' => $definition['legacy_category'],
                'description' => $this->markerText(),
                'is_active' => true,
                'template_document' => null,
                'document_number_type' => 'sandbox.regulatory.'.$route,
                'number_prefix' => 'SBX',
                'number_format' => '{prefix}-{date}-{number}',
                'number_reset_period' => 'monthly',
                'number_length' => 6,
                'include_date' => true,
                'date_format' => 'Ym',
                'notes' => $this->markerText(),
            ]);
        }

        return $letters;
    }

    /**
     * @param  array<int, string>  $routes
     * @param  array<string, ProcurementLetter>  $letters
     */
    private function routePurchaseOrders(array $routes, array $letters): void
    {
        PurchaseOrder::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->with(['items' => fn ($query) => $query->withoutGlobalScopes()])
            ->orderBy('id')
            ->chunkById(100, function ($purchaseOrders) use ($routes, $letters): void {
                foreach ($purchaseOrders as $purchaseOrder) {
                    $poRoutes = $purchaseOrder->items
                        ->map(fn ($item): ?string => $routes[(int) $item->medicine_id] ?? null)
                        ->filter()
                        ->unique()
                        ->values();
                    if ($poRoutes->count() !== 1) {
                        throw new RegulatoryException(
                            'REG.SANDBOX.PO_ROUTE_INVALID',
                            'Every sandbox Purchase Order must resolve to one legacy compatibility route.',
                            [
                                'purchase_order_id' => (int) $purchaseOrder->id,
                                'routes' => $poRoutes->all(),
                            ]
                        );
                    }
                    $purchaseOrder->forceFill([
                        'procurement_letter_id' => $letters[(string) $poRoutes->first()]->id,
                    ])->save();
                }
            });
    }

    /**
     * @return array{before: int, created: int, after: int}
     */
    private function expandPurchaseOrders(int $target): array
    {
        $eligible = PurchaseOrder::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('status', config('regulatory.eligible_purchase_statuses', []))
            ->with(['items' => fn ($query) => $query->withoutGlobalScopes()])
            ->oldest('id')
            ->get();
        $before = $eligible->count();
        if ($before === 0) {
            throw new RegulatoryException(
                'REG.SANDBOX.PURCHASE_ORDER_MISSING',
                'The source clone has no eligible Purchase Orders for replay.'
            );
        }

        $created = 0;
        while ($before + $created < $target) {
            $source = $eligible[$created % $before];
            $clone = $source->replicate();
            $sequence = $before + $created + 1;
            $clone->purchase_number = sprintf('SBX-PO-EXP-%07d', $sequence);
            $clone->supplier_invoice_number = null;
            $clone->delivery_note_number = sprintf('SBX-DN-EXP-%07d', $sequence);
            $clone->payment_reference_number = null;
            $clone->notes = $this->markerText();
            $clone->created_at = now();
            $clone->updated_at = now();
            $clone->save();
            foreach ($source->items as $item) {
                $itemClone = $item->replicate();
                $itemClone->purchase_order_id = $clone->id;
                $itemClone->created_at = now();
                $itemClone->updated_at = now();
                $itemClone->save();
            }
            $created++;
        }

        return [
            'before' => $before,
            'created' => $created,
            'after' => $before + $created,
        ];
    }

    private function markPurchaseOrders(): void
    {
        PurchaseOrder::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->chunkById(100, function ($purchaseOrders): void {
                foreach ($purchaseOrders as $purchaseOrder) {
                    $purchaseOrder->forceFill([
                        'purchase_number' => sprintf('SBX-PO-%07d', $purchaseOrder->id),
                        'supplier_invoice_number' => null,
                        'delivery_note_number' => sprintf('SBX-DN-%07d', $purchaseOrder->id),
                        'salesman_name' => 'SANDBOX Sales Representative',
                        'payment_reference_number' => null,
                        'notes' => $this->markerText(),
                    ])->save();
                }
            });
    }

    private function legalSource(
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): RegulatoryLegalSource {
        /** @var RegulatoryLegalSource $source */
        $source = $this->createAndActivate(RegulatoryLegalSource::class, [
            'code' => 'SANDBOX_REGULATORY_BASELINE',
            'version' => self::VERSION,
            'title' => 'SANDBOX Dummy Regulatory Baseline',
            'authority' => 'SANDBOX QA Authority - Not a Regulator',
            'reference_number' => 'SANDBOX-LEGAL-ERP-V22-005B',
            'effective_from' => self::EFFECTIVE_FROM,
            'effective_until' => null,
            'source_url' => RegulatorySandboxMarker::reference('legal-source'),
            'notes' => 'Dummy evidence for test, UAT, training, and QA only. Not legally valid.',
            'metadata' => RegulatorySandboxMarker::metadata([
                'purpose' => ['functional_test', 'integration_test', 'uat', 'training', 'qa'],
                'legal_validity' => 'none',
            ]),
        ], $author, $approver);

        return $source;
    }

    /**
     * @return array<string, RegulatoryCategory>
     */
    private function categories(
        RegulatoryLegalSource $source,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): array {
        $definitions = [
            'regular_drug' => ['SANDBOX Obat Reguler', false],
            'oot' => ['SANDBOX Obat-Obat Tertentu', true],
            'precursor' => ['SANDBOX Prekursor', true],
            'psychotropic' => ['SANDBOX Psikotropika', true],
            'narcotic' => ['SANDBOX Narkotika', true],
            'medical_device' => ['SANDBOX Alkes dan BMHP', false],
            'natural_medicine' => ['SANDBOX Obat Bahan Alam', false],
            'cosmetic' => ['SANDBOX Kosmetik', false],
            'health_supplement' => ['SANDBOX Suplemen Kesehatan', false],
            'quasi_drug' => ['SANDBOX Obat Kuasi', false],
            'pkrt' => ['SANDBOX PKRT', false],
            'non_regulated_procurement' => ['SANDBOX Non-Regulasi Khusus', false],
        ];
        $categories = [];
        foreach ($definitions as $code => [$name, $controlled]) {
            /** @var RegulatoryCategory $category */
            $category = $this->createAndActivate(RegulatoryCategory::class, [
                'legal_source_id' => $source->id,
                'code' => $code,
                'version' => self::VERSION,
                'name' => $name,
                'description' => 'Dummy regulatory category for ERP-V22-005B only.',
                'exclusivity_group' => 'purchase-regulatory-route',
                'is_controlled' => $controlled,
                'effective_from' => self::EFFECTIVE_FROM,
                'effective_until' => null,
                'legal_reference' => 'SANDBOX-LEGAL-ERP-V22-005B',
                'notes' => $this->markerText(),
                'metadata' => RegulatorySandboxMarker::metadata([
                    'category_code' => $code,
                ]),
            ], $author, $approver);
            $categories[$code] = $category;
        }

        return $categories;
    }

    /**
     * @param  array<string, RegulatoryCategory>  $categories
     * @param  Collection<string, DocumentType>  $documentTypes
     */
    private function rules(
        RegulatoryLegalSource $source,
        array $categories,
        $documentTypes,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): void {
        foreach ($this->routeDefinitions() as $route => $definition) {
            $categoryCode = $definition['category_code'];
            $documentCode = $definition['document_type_code'];
            $isStandard = $documentCode === 'STANDARD_PURCHASE_ORDER';
            $groupingFields = [
                'source.id',
                'parties.supplier.id',
                'parties.facility.branch_id',
            ];
            if (! $isStandard) {
                $groupingFields[] = 'regulatory.category_code';
            }
            if ($categoryCode === 'narcotic') {
                $groupingFields[] = 'regulatory.regulatory_identity';
            }

            $this->createAndActivate(RegulatoryRule::class, [
                'rule_code' => 'SBX.REG.PURCHASE.'.strtoupper($route).'.'.$documentCode,
                'version' => self::VERSION,
                'regulatory_category_id' => $categories[$categoryCode]->id,
                'document_type_id' => $documentTypes[$documentCode]->id,
                'document_type_code' => $documentCode,
                'legal_source_id' => $source->id,
                'source_intent' => PurchaseOrderSnapshotProvider::INTENT,
                'effective_from' => self::EFFECTIVE_FROM,
                'effective_until' => null,
                'predicate' => [
                    'all' => [
                        [
                            'field' => 'regulatory.category_code',
                            'operator' => 'equals',
                            'value' => $categoryCode,
                        ],
                        [
                            'field' => 'regulatory.expected_document_type_code',
                            'operator' => 'equals',
                            'value' => $documentCode,
                        ],
                        [
                            'field' => 'line.product_profile_verified',
                            'operator' => 'equals',
                            'value' => true,
                        ],
                        [
                            'field' => 'parties.facility.verified',
                            'operator' => 'equals',
                            'value' => true,
                        ],
                    ],
                ],
                'separation_key' => $isStandard ? 'commercial-standard' : 'route:'.$route,
                'grouping_fields' => $groupingFields,
                'max_distinct_products' => $categoryCode === 'narcotic' ? 1 : null,
                'required_facts' => [
                    'parties.facility.profile_id',
                    'parties.facility.license_number',
                    'parties.supplier.id',
                    'line.product_profile_id',
                    'regulatory.assignment_id',
                    'regulatory.evidence.reference',
                ],
                'required_authority' => in_array($categoryCode, [
                    'regular_drug',
                    'oot',
                    'precursor',
                    'psychotropic',
                    'narcotic',
                ], true) ? ['roles' => ['APJ']] : [],
                'supplier_qualification_required' => true,
                'retention_days' => null,
                'priority' => 500,
                'exclusivity_group' => 'purchase-regulatory-route',
                'severity' => 'error',
                'reason_code' => 'SBX.REG.ROUTE.'.strtoupper($route).'.'.$documentCode,
                'message_key' => 'sandbox.regulatory.route.'.strtolower($route),
                'notes' => 'Declarative dummy rule for ERP-V22-005B. Not production eligible.',
                'metadata' => RegulatorySandboxMarker::metadata([
                    'route' => $route,
                    'authoritative_scope' => 'sandbox_only',
                ]),
            ], $author, $approver);
        }
    }

    /**
     * @param  array<string, RegulatoryCategory>  $categories
     * @param  Collection<string, DocumentType>  $documentTypes
     * @param  array<int, string>  $routes
     */
    private function productProfilesAndAssignments(
        RegulatoryLegalSource $source,
        array $categories,
        $documentTypes,
        array $routes,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): void {
        Medicine::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->with('dosageForm')
            ->oldest('id')
            ->get()
            ->each(function (Medicine $medicine) use (
                $source,
                $categories,
                $documentTypes,
                $routes,
                $author,
                $approver
            ): void {
                $route = $routes[(int) $medicine->id] ?? null;
                $definition = $route === null ? null : $this->routeDefinitions()[$route] ?? null;
                if (! is_array($definition)) {
                    throw new RegulatoryException(
                        'REG.SANDBOX.PRODUCT_ROUTE_MISSING',
                        'Every sandbox product requires an explicit test route.',
                        ['medicine_id' => (int) $medicine->id]
                    );
                }
                $reference = RegulatorySandboxMarker::reference('product', (int) $medicine->id);
                $this->createAndActivate(RegulatoryProductProfile::class, [
                    'medicine_id' => $medicine->id,
                    'legal_source_id' => $source->id,
                    'version' => self::VERSION,
                    'legal_product_family' => 'sandbox_'.$definition['category_code'],
                    'registration_number' => sprintf('SANDBOX-NIE-%08d', $medicine->id),
                    'registration_holder' => sprintf('SANDBOX Holder %05d', $medicine->id),
                    'active_ingredients' => [[
                        'name' => sprintf('SANDBOX Active Substance %05d', $medicine->id),
                        'strength' => '1',
                        'unit' => 'sandbox-unit',
                    ]],
                    'dosage_form' => $medicine->dosageForm?->name ?? 'SANDBOX Form',
                    'strength' => '1',
                    'strength_unit' => 'sandbox-unit',
                    'package_content' => '1 SANDBOX package',
                    'effective_from' => self::EFFECTIVE_FROM,
                    'effective_until' => null,
                    'evidence_reference' => $reference,
                    'metadata' => RegulatorySandboxMarker::metadata([
                        'route' => $route,
                    ]),
                ], $author, $approver);
                $this->createAndActivate(RegulatoryAssignment::class, [
                    'medicine_id' => $medicine->id,
                    'regulatory_category_id' => $categories[$definition['category_code']]->id,
                    'expected_document_type_id' => $documentTypes[$definition['document_type_code']]->id,
                    'legal_source_id' => $source->id,
                    'version' => self::VERSION,
                    'effective_from' => self::EFFECTIVE_FROM,
                    'effective_until' => null,
                    'evidence_reference' => $reference.'/assignment',
                    'regulatory_identity' => sprintf(
                        'SANDBOX-%s-%08d',
                        strtoupper($route),
                        $medicine->id
                    ),
                    'priority' => 500,
                    'exclusivity_group' => 'purchase-regulatory-route',
                    'facts' => RegulatorySandboxMarker::metadata([
                        'classification_basis' => 'explicit_sandbox_fixture',
                        'route' => $route,
                    ]),
                    'notes' => $this->markerText(),
                ], $author, $approver);
            });
    }

    /**
     * @param  array<string, RegulatoryCategory>  $categories
     */
    private function supplierQualifications(
        RegulatoryLegalSource $source,
        array $categories,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): void {
        Supplier::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->oldest('id')
            ->get()
            ->each(function (Supplier $supplier) use ($source, $categories, $author, $approver): void {
                foreach ($categories as $code => $category) {
                    $reference = RegulatorySandboxMarker::reference(
                        'supplier/'.$supplier->id,
                        $code
                    );
                    $this->createAndActivate(RegulatorySupplierQualification::class, [
                        'supplier_id' => $supplier->id,
                        'regulatory_category_id' => $category->id,
                        'legal_source_id' => $source->id,
                        'version' => self::VERSION,
                        'effective_from' => self::EFFECTIVE_FROM,
                        'effective_until' => null,
                        'license_number' => sprintf('SANDBOX-PBF-%05d-%s', $supplier->id, strtoupper($code)),
                        'evidence_reference' => $reference,
                        'qualification_scope' => RegulatorySandboxMarker::metadata([
                            'category_codes' => [$code],
                            'scope' => 'sandbox_only',
                        ]),
                        'document_profile' => RegulatorySandboxMarker::metadata([
                            'supported_formats' => ['pdf', 'xlsx', 'print_html'],
                            'acceptance' => 'dummy',
                        ]),
                        'mixed_po_policy' => 'allow',
                    ], $author, $approver);
                }
            });
    }

    private function facilityProfiles(
        RegulatoryLegalSource $source,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): void {
        Branch::query()
            ->where('status', 'active')
            ->oldest('id')
            ->get()
            ->each(function (Branch $branch) use ($source, $author, $approver): void {
                $this->createAndActivate(RegulatoryFacilityProfile::class, [
                    'branch_id' => $branch->id,
                    'legal_source_id' => $source->id,
                    'version' => self::VERSION,
                    'legal_name' => $branch->name,
                    'license_number' => sprintf('SANDBOX-SIA-%06d', $branch->id),
                    'legal_address' => $branch->address ?: "SANDBOX Facility Address {$branch->id}",
                    'city' => $branch->city ?: 'SANDBOX City',
                    'phone' => $branch->phone,
                    'email' => "sandbox.facility.{$branch->id}@example.invalid",
                    'effective_from' => self::EFFECTIVE_FROM,
                    'effective_until' => null,
                    'evidence_reference' => RegulatorySandboxMarker::reference(
                        'facility',
                        (int) $branch->id
                    ),
                    'metadata' => RegulatorySandboxMarker::metadata([
                        'facility_scope' => 'sandbox_only',
                    ]),
                ], $author, $approver);
            });
    }

    private function authorityAssignments(
        RegulatoryLegalSource $source,
        int $apjUserId,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): void {
        /** @var Pharmacist $pharmacist */
        $pharmacist = Pharmacist::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->oldest('id')
            ->firstOrFail();
        $pharmacist->forceFill([
            'user_id' => $apjUserId,
            'sip_number' => sprintf('SANDBOX-SIPA-%06d', $pharmacist->id),
            'str_number' => sprintf('SANDBOX-STRA-%06d', $pharmacist->id),
        ])->save();

        Branch::query()
            ->where('status', 'active')
            ->oldest('id')
            ->get()
            ->each(function (Branch $branch) use (
                $source,
                $pharmacist,
                $author,
                $approver
            ): void {
                $this->createAndActivate(RegulatoryAuthorityAssignment::class, [
                    'pharmacist_id' => $pharmacist->id,
                    'branch_id' => $branch->id,
                    'legal_source_id' => $source->id,
                    'version' => self::VERSION,
                    'authority_role' => 'APJ',
                    'license_number' => sprintf('SANDBOX-SIPA-%06d-B%03d', $pharmacist->id, $branch->id),
                    'effective_from' => self::EFFECTIVE_FROM,
                    'effective_until' => null,
                    'evidence_reference' => RegulatorySandboxMarker::reference(
                        'authority/'.$pharmacist->id,
                        (int) $branch->id
                    ),
                    'metadata' => RegulatorySandboxMarker::metadata([
                        'authority_scope' => 'sandbox_only',
                        'stra_number' => $pharmacist->str_number,
                    ]),
                ], $author, $approver);
            });
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $modelClass
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function createAndActivate(
        string $modelClass,
        array $attributes,
        RegulatoryOperationContext $author,
        RegulatoryOperationContext $approver
    ): Model {
        $draft = $this->masterService->createDraft($modelClass, $attributes, $author);
        $reviewed = $this->masterService->submitForReview($draft, $author);

        return $this->masterService->activate($reviewed, $approver);
    }

    private function context(int $userId, string $key): RegulatoryOperationContext
    {
        $at = CarbonImmutable::now();

        return new RegulatoryOperationContext(
            mode: 'generate',
            intent: PurchaseOrderSnapshotProvider::INTENT,
            requestId: 'REQ-SBX-'.strtoupper($key),
            correlationId: 'CORR-ERP-V22-005B-MASTER',
            idempotencyKey: 'IDEMP-SBX-'.$key.'-'.$userId,
            requestedAt: $at,
            effectiveAt: $at,
            actor: [
                'type' => 'human',
                'identifier' => 'SANDBOX_USER:'.$userId,
                'user_id' => $userId,
                'metadata' => RegulatorySandboxMarker::expected(),
            ],
            permissions: ['*'],
            scope: ['all_branches' => true],
            options: ['sandbox' => RegulatorySandboxMarker::expected()]
        );
    }

    /**
     * @return array<string, array{
     *     category_code: string,
     *     document_type_code: string,
     *     legacy_category: string
     * }>
     */
    private function routeDefinitions(): array
    {
        return [
            'regular_drug' => [
                'category_code' => 'regular_drug',
                'document_type_code' => 'REGULAR_DRUG_ORDER',
                'legacy_category' => 'regular',
            ],
            'oot' => [
                'category_code' => 'oot',
                'document_type_code' => 'OOT_ORDER',
                'legacy_category' => 'oot',
            ],
            'precursor' => [
                'category_code' => 'precursor',
                'document_type_code' => 'PRECURSOR_ORDER',
                'legacy_category' => 'precursor',
            ],
            'psychotropic' => [
                'category_code' => 'psychotropic',
                'document_type_code' => 'PSYCHOTROPIC_ORDER',
                'legacy_category' => 'psychotropic',
            ],
            'narcotic' => [
                'category_code' => 'narcotic',
                'document_type_code' => 'NARCOTIC_ORDER',
                'legacy_category' => 'narcotic',
            ],
            'medical_device' => [
                'category_code' => 'medical_device',
                'document_type_code' => 'MEDICAL_DEVICE_ORDER',
                'legacy_category' => 'medical_device',
            ],
            'bmhp' => [
                'category_code' => 'medical_device',
                'document_type_code' => 'BMHP_ORDER',
                'legacy_category' => 'bmhp',
            ],
            'natural_medicine' => [
                'category_code' => 'natural_medicine',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'natural_medicine',
            ],
            'cosmetic' => [
                'category_code' => 'cosmetic',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'cosmetic',
            ],
            'health_supplement' => [
                'category_code' => 'health_supplement',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'health_supplement',
            ],
            'quasi_drug' => [
                'category_code' => 'quasi_drug',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'quasi_drug',
            ],
            'pkrt' => [
                'category_code' => 'pkrt',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'pkrt',
            ],
            'non_regulated_procurement' => [
                'category_code' => 'non_regulated_procurement',
                'document_type_code' => 'STANDARD_PURCHASE_ORDER',
                'legacy_category' => 'non_regulated_procurement',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    private function documentTypeCodes(): array
    {
        return [
            'REGULAR_DRUG_ORDER',
            'OOT_ORDER',
            'PRECURSOR_ORDER',
            'PSYCHOTROPIC_ORDER',
            'NARCOTIC_ORDER',
            'MEDICAL_DEVICE_ORDER',
            'BMHP_ORDER',
            'STANDARD_PURCHASE_ORDER',
        ];
    }

    /**
     * @return array<string, int|bool>
     */
    private function coverage(): array
    {
        $products = Medicine::query()->withoutGlobalScopes()->whereNull('deleted_at')->count();
        $suppliers = Supplier::query()->withoutGlobalScopes()->whereNull('deleted_at')->count();
        $facilities = Branch::query()->where('status', 'active')->count();
        $profiles = RegulatoryProductProfile::query()
            ->where('status', 'active')
            ->distinct('medicine_id')
            ->count('medicine_id');
        $assignments = RegulatoryAssignment::query()
            ->where('status', 'active')
            ->distinct('medicine_id')
            ->count('medicine_id');
        $qualifiedSuppliers = RegulatorySupplierQualification::query()
            ->where('status', 'active')
            ->distinct('supplier_id')
            ->count('supplier_id');
        $facilityProfiles = RegulatoryFacilityProfile::query()
            ->where('status', 'active')
            ->distinct('branch_id')
            ->count('branch_id');
        $authorityBranches = RegulatoryAuthorityAssignment::query()
            ->where('status', 'active')
            ->distinct('branch_id')
            ->count('branch_id');

        return [
            'products' => $products,
            'product_profiles' => $profiles,
            'product_profile_complete' => $products === $profiles,
            'product_assignments' => $assignments,
            'product_assignment_complete' => $products === $assignments,
            'suppliers' => $suppliers,
            'qualified_suppliers' => $qualifiedSuppliers,
            'supplier_qualification_complete' => $suppliers === $qualifiedSuppliers,
            'supplier_qualification_rows' => RegulatorySupplierQualification::query()
                ->where('status', 'active')
                ->count(),
            'facilities' => $facilities,
            'facility_profiles' => $facilityProfiles,
            'facility_profile_complete' => $facilities === $facilityProfiles,
            'authority_branches' => $authorityBranches,
            'authority_complete' => $facilities === $authorityBranches,
            'categories' => RegulatoryCategory::query()->where('status', 'active')->count(),
            'rules' => RegulatoryRule::query()->where('status', 'active')->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function routeDistribution(): array
    {
        return DB::table('purchase_orders as po')
            ->join('procurement_letters as pl', 'pl.id', '=', 'po.procurement_letter_id')
            ->whereNull('po.deleted_at')
            ->whereIn('po.status', config('regulatory.eligible_purchase_statuses', []))
            ->selectRaw('pl.letter_category, COUNT(*) AS aggregate')
            ->groupBy('pl.letter_category')
            ->orderBy('pl.letter_category')
            ->pluck('aggregate', 'letter_category')
            ->map(fn ($count): int => (int) $count)
            ->all();
    }

    private function markerText(): string
    {
        return implode(';', [
            'dataset='.(string) config('regulatory.sandbox.dataset', 'ERP-V22-005B'),
            'environment=sandbox',
            'status=dummy',
            'verified=sandbox',
            'production_eligible=false',
        ]);
    }
}
