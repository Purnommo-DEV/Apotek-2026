@extends('layouts.app')

@section('breadcrumb', 'Kasir / POS')
@section('page-title', 'Kasir / POS')

@section('content')
    @php
        $cashierMode = auth()->user()?->hasRole('kasir') && ! auth()->user()?->isSuperAdmin();
        $paymentMethodOptions = collect($paymentMethods)
            ->map(fn ($method) => ['value' => $method->value, 'label' => $method->label()])
            ->values();
        $customerTypeOptions = $customerTypes
            ->map(fn ($type) => [
                'id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'discount' => $type->default_discount_percent,
            ])
            ->values();
        $activeCashSession = $cashSessions->first();
        $activeShift = $activeCashSession?->shiftSession?->shift;
        $activeBranch = $activeCashSession?->branch;
        $lowStockProductIds = $medicines
            ->filter(function ($medicine): bool {
                $activeStock = (float) $medicine->stocks
                    ->reject(fn ($stock): bool => $stock->isExpired())
                    ->sum(fn ($stock): float => (float) $stock->quantity);

                return (float) $medicine->minimum_stock > 0
                    && $activeStock <= (float) $medicine->minimum_stock;
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->flip();
        $lowStockCount = $lowStockProductIds->count();
        $expiryTrackedCount = $productCards
            ->filter(fn (array $product): bool => filled($product['expired_at']))
            ->count();
        $operationalReminder = $cashSessions->isEmpty()
            ? 'Buka kas sebelum transaksi'
            : 'Tutup kas setelah shift selesai';
    @endphp

    <script>
        window.SaleModule = {
            datatableUrl: @json(route('sales.datatable')),
            storeUrl: @json(route('sales.store')),
            taxPreviewUrl: @json(route('sales.tax-preview')),
            baseUrl: @json(url('sales')),
            cashIndexUrl: @json(route('cash.index')),
            cashAvailable: @json($cashSessions->isNotEmpty()),
            prescriptionBaseUrl: @json(url('prescriptions')),
            now: @json(input_datetime(now())),
            products: @json($productCards),
            cashierMode: @json($cashierMode),
            paymentMethods: @json($paymentMethodOptions),
            customerTypes: @json($customerTypeOptions),
            stockMinusPolicy: @json($stockMinusPolicy),
            prescriptionPolicy: @json($prescriptionPolicy),
            salesDiscountEnabled: @json($salesDiscountEnabled),
            pricingPolicyStatus: @json($pricingPolicyStatus),
            print: {
                config: @json($printConfig),
                receiptType: 'sales.receipt',
                previewUrl: @json(route('prints.preview', ['type' => 'sales.receipt', 'id' => '__ID__'])),
                reprintUrl: @json(route('prints.reprint', ['type' => 'sales.receipt', 'id' => '__ID__'])),
                pdfUrl: @json(route('prints.pdf', ['type' => 'sales.receipt', 'id' => '__ID__'])),
                activityUrl: @json(route('prints.activity', ['type' => 'sales.receipt', 'id' => '__ID__'])),
                networkUrl: @json(route('prints.network', ['type' => 'sales.receipt', 'id' => '__ID__'])),
                statusUrl: @json(route('prints.status')),
            },
        };
    </script>

    @if ($cashSessions->isEmpty())
        <div data-open-cash-reminder class="mx-4 mt-4 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-950 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <x-ui.icon name="alert-triangle" class="mt-0.5 size-5 shrink-0 text-amber-700" />
                <div>
                    <p class="text-sm font-extrabold">Kas belum dibuka</p>
                    <p class="mt-1 text-xs font-medium text-amber-800">Buka kas aktif sebelum menyimpan transaksi penjualan agar pencatatan kas tetap lengkap.</p>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
                @can('permission', 'cash.create')
                    <a href="{{ route('cash.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-amber-700 px-3 py-2 text-xs font-extrabold text-white transition hover:bg-amber-800">
                        <x-ui.icon name="cash" class="size-4" />
                        Buka Kas
                    </a>
                @endcan
                @can('permission', 'shifts.view')
                    <a href="{{ route('shifts.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-extrabold text-amber-800 transition hover:bg-amber-100">
                        <x-ui.icon name="calendar" class="size-4" />
                        Cek Shift
                    </a>
                @endcan
            </div>
        </div>
    @endif

    @if ($pricingPolicyStatus['enabled'] && ! $pricingPolicyStatus['approval_thresholds_configured'])
        <div data-pricing-approval-warning class="mx-4 mt-4 flex flex-col gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-amber-950 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3">
                <x-ui.icon name="alert-triangle" class="mt-0.5 size-5 shrink-0 text-amber-700" />
                <div>
                    <p class="text-sm font-extrabold">Ambang persetujuan diskon belum dikonfigurasi</p>
                    <p class="mt-1 text-xs font-medium text-amber-800">Diskon manual hingga {{ number($pricingPolicyStatus['maximum_discount_percent'], 2) }}% dapat diproses tanpa approval harga. Verifikasi kebijakan dengan supervisor sebelum memberi diskon besar.</p>
                </div>
            </div>
            @can('permission', 'settings.view')
                <a href="{{ route('settings.index') }}" class="inline-flex shrink-0 items-center gap-2 rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-extrabold text-amber-800 transition hover:bg-amber-100">
                    <x-ui.icon name="settings" class="size-4" />
                    Lihat Kebijakan
                </a>
            @endcan
        </div>
    @endif

    <section class="pos-shell pos-next-workspace pos-mode-workspace pos-final-workspace min-h-[calc(100vh-3.5rem)] bg-slate-100">
        <form method="POST" action="{{ route('sales.store') }}" data-sale-form data-pos-layout="enterprise-pos-mode-60-40" class="pos-workspace-grid">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" data-sale-idempotency-key>
            <input type="hidden" id="sale-transaction-type" name="transaction_type" value="non_prescription">

            <header data-pos-region="status" class="pos-operation-bar">
                <div class="pos-operation-title">
                    <span class="pos-operation-icon"><x-ui.icon name="shopping-cart" class="size-5" /></span>
                    <div>
                        <p class="text-xs font-extrabold uppercase text-emerald-700">Ruang Kasir</p>
                        <h1 class="mt-0.5 text-lg font-extrabold text-slate-950">Kasir / POS</h1>
                    </div>
                </div>

                <div class="pos-operation-facts" aria-label="Ringkasan operasional kasir">
                    <div class="pos-operation-fact">
                        <span class="pos-operation-label">Kas Hari Ini</span>
                        <strong class="{{ $activeCashSession ? 'text-emerald-700' : 'text-amber-700' }}">
                            <span class="mr-1 inline-block size-2 rounded-full {{ $activeCashSession ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                            {{ $activeCashSession?->status?->label() ?? 'Belum Dibuka' }}
                        </strong>
                    </div>
                    <div class="pos-operation-fact">
                        <span class="pos-operation-label">Kasir Aktif</span>
                        <strong title="{{ auth()->user()?->name }}">{{ auth()->user()?->name }}</strong>
                    </div>
                    <div class="pos-operation-fact">
                        <span class="pos-operation-label">Cabang</span>
                        <strong title="{{ $activeBranch?->name ?? 'Belum dipilih' }}">{{ $activeBranch?->name ?? 'Belum dipilih' }}</strong>
                    </div>
                    <div class="pos-operation-fact">
                        <span class="pos-operation-label">Shift</span>
                        <strong>{{ $activeShift?->name ?? 'Belum aktif' }}</strong>
                    </div>
                    <div class="pos-operation-fact pos-operation-time">
                        <span class="pos-operation-label">Tanggal &amp; Jam</span>
                        <strong data-current-time>{{ datetime_id(now()) }}</strong>
                    </div>
                </div>

                <div class="pos-operation-ready" aria-label="Status workspace">
                    <span class="pos-operation-ready-icon"><x-ui.icon name="bell" class="size-4" /></span>
                    <span>
                        <small>Status Operasional</small>
                        <strong>{{ $activeCashSession ? 'Siap Transaksi' : 'Perlu Buka Kas' }}</strong>
                    </span>
                </div>
            </header>

            <nav data-pos-region="toolbar" class="pos-command-bar" aria-label="Akses cepat kasir">
                <a href="#pos-product-search" class="pos-command-item">
                    <x-ui.icon name="search" class="size-4" />
                    <span><strong>Cari Produk</strong><small>Nama, kode, barcode</small></span>
                </a>
                <a href="#pos-barcode" class="pos-command-item">
                    <x-ui.icon name="receipt" class="size-4" />
                    <span><strong>Scan Barcode</strong><small>F8 untuk fokus</small></span>
                </a>
                <a href="#sale-patient-id" class="pos-command-item">
                    <x-ui.icon name="users" class="size-4" />
                    <span><strong>Pelanggan</strong><small>Umum atau pasien</small></span>
                </a>
                <a href="#pos-category-filter" class="pos-command-item">
                    <x-ui.icon name="filter" class="size-4" />
                    <span><strong>Filter</strong><small>Kategori dan jenis</small></span>
                </a>
                <a href="#sale-promotion-id" class="pos-command-item">
                    <x-ui.icon name="badge-percent" class="size-4" />
                    <span><strong>Promo</strong><small>Promosi aktif</small></span>
                </a>
                <a href="#sale-prescription-id" class="pos-command-item">
                    <x-ui.icon name="stethoscope" class="size-4" />
                    <span><strong>Resep</strong><small>Resep terverifikasi</small></span>
                </a>
                <div class="pos-command-item pos-command-shortcut">
                    <x-ui.icon name="activity" class="size-4" />
                    <span><strong>Pintasan</strong><small>F2 Cari - F4 Bayar</small></span>
                </div>
            </nav>

            <aside data-pos-region="products" class="pos-product-panel pos-catalog-panel flex min-h-0 flex-col bg-white">
                <div class="pos-panel-heading pos-catalog-heading p-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Ruang Kasir</p>
                            <h2 class="mt-1 text-xl font-extrabold">Katalog Produk</h2>
                        </div>
                        <span class="rounded-full border border-emerald-200 bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">{{ $productCards->count() }} item</span>
                    </div>

                    <div class="pos-product-search-grid mt-3 grid gap-2 md:grid-cols-2">
                        <div>
                            <label for="pos-barcode" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                Scan Barcode
                                <span title="Cursor otomatis kembali ke sini setelah transaksi. Gunakan F8 untuk fokus cepat." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-100 text-[10px] text-slate-500" aria-label="Informasi scan barcode">i</span>
                            </label>
                            <div class="relative">
                                <x-ui.icon name="receipt" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-emerald-600" />
                                <input id="pos-barcode" type="text" data-sale-barcode-scan placeholder="Scan atau ketik barcode lalu Enter" autocomplete="off" class="w-full rounded-xl border-slate-300 bg-slate-50 py-3 pl-10 pr-3 text-sm font-semibold text-slate-900 placeholder:text-slate-400 focus:border-emerald-400 focus:bg-white focus:ring-4 focus:ring-emerald-400/15">
                            </div>
                        </div>

                        <div>
                            <label for="pos-product-search" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                Cari Produk
                                <span title="Ketik nama produk, barcode, atau kode produk. Gunakan F2 untuk fokus cepat." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-100 text-[10px] text-slate-500" aria-label="Informasi pencarian produk">i</span>
                            </label>
                            <div class="relative">
                                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-emerald-600" />
                                <input id="pos-product-search" type="search" data-pos-product-search placeholder="Contoh: Paracetamol / PRD-001" autocomplete="off" class="w-full rounded-xl border-slate-300 bg-slate-50 py-3 pl-10 pr-3 text-sm font-semibold text-slate-900 placeholder:text-slate-400 focus:border-emerald-400 focus:bg-white focus:ring-4 focus:ring-emerald-400/15">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pos-product-filters space-y-2 border-b border-slate-200 p-3">
                    <div class="grid gap-2 sm:grid-cols-2">
                        <div>
                            <label for="pos-category-filter" class="mb-1 block text-xs font-bold text-slate-600">Kategori</label>
                            <select id="pos-category-filter" data-pos-category-filter class="w-full rounded-xl border-slate-300 text-sm">
                                <option value="">Semua Kategori</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="pos-type-filter" class="mb-1 block text-xs font-bold text-slate-600">Jenis Produk</label>
                            <select id="pos-type-filter" data-pos-type-filter class="w-full rounded-xl border-slate-300 text-sm">
                                <option value="">Semua Jenis</option>
                                @foreach ($productTypes as $type)
                                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <p class="mb-2 text-xs font-bold text-slate-600">Akses Cepat</p>
                        <div class="pos-product-quick-actions flex flex-wrap gap-2 pb-1">
                            @foreach ([
                                ['key' => '', 'label' => 'Semua'],
                                ['key' => 'favorite', 'label' => 'Favorit'],
                                ['key' => 'top', 'label' => 'Terlaris'],
                                ['key' => 'latest', 'label' => 'Terbaru'],
                                ['key' => 'free', 'label' => 'Bebas Resep'],
                                ['key' => 'medical_device', 'label' => 'Alkes'],
                                ['key' => 'vitamin', 'label' => 'Vitamin'],
                                ['key' => 'herbal', 'label' => 'Herbal'],
                            ] as $action)
                                <button type="button" data-pos-quick="{{ $action['key'] }}" class="shrink-0 rounded-full border border-slate-200 px-3 py-2 text-xs font-extrabold text-slate-600 transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700">
                                    {{ $action['label'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <div class="grid gap-3" data-pos-products>
                        @foreach ($productCards as $product)
                            @php($isLowStock = $lowStockProductIds->has((int) $product['id']))
                            <button
                                type="button"
                                data-pos-product-card
                                data-product-id="{{ $product['id'] }}"
                                data-search="{{ str($product['name'].' '.$product['code'].' '.$product['barcode'].' '.$product['internal_barcode'].' '.$product['manufacturer_barcode'].' '.$product['brand'])->lower() }}"
                                data-category="{{ $product['category_id'] }}"
                                data-type="{{ $product['product_type'] }}"
                                data-favorite="{{ $product['is_favorite'] ? '1' : '0' }}"
                                data-top="{{ $product['is_top_seller'] ? '1' : '0' }}"
                                data-latest="{{ $product['is_latest'] ? '1' : '0' }}"
                                data-free="{{ $product['is_free_medicine'] ? '1' : '0' }}"
                                class="pos-product-card group rounded-lg border border-slate-200 bg-white p-3 text-left shadow-sm transition"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-extrabold text-slate-950">{{ $product['name'] }}</p>
                                        <p class="mt-1 truncate text-xs font-semibold text-slate-500">{{ $product['code'] ?: ($product['barcode'] ?: 'Tanpa kode') }} - {{ $product['category_name'] ?: $product['product_type_label'] }}</p>
                                    </div>
                                    <span class="pos-product-add">
                                        <x-ui.icon name="plus" class="size-3.5" />
                                        Tambah
                                    </span>
                                </div>

                                <div class="pos-product-price-row">
                                    <strong>{{ currency($product['price']) }}</strong>
                                    <span>{{ $product['unit_symbol'] ?: 'unit' }}</span>
                                </div>

                                <div class="pos-product-badges">
                                    <span class="pos-product-badge pos-product-badge-stock">Stok {{ $product['stock_label'] }}</span>
                                    <span class="pos-product-badge">{{ $product['product_type_label'] }}</span>
                                    @if ($product['expired_at'])
                                        <span class="pos-product-badge pos-product-badge-expiry">ED {{ $product['expired_at_label'] }}</span>
                                    @endif
                                    @if ($isLowStock)
                                        <span class="pos-product-badge pos-product-badge-low">Stok menipis</span>
                                    @endif
                                    @if ($product['requires_prescription'])
                                        <span class="pos-product-badge pos-product-badge-prescription">Wajib resep</span>
                                    @endif
                                </div>

                                <p class="pos-product-meta">{{ $product['batch_number'] ?: 'Tanpa batch aktif' }} - {{ $product['barcode'] ?: 'Tanpa barcode' }}</p>
                                @if ($product['warnings']['out_of_stock'] || $product['warnings']['missing_price'] || $product['warnings']['expired_only'])
                                    <div class="pos-product-warning">
                                        @if ($product['warnings']['missing_price'])
                                            Harga belum diatur.
                                        @elseif ($product['warnings']['expired_only'])
                                            Stok aktif habis, batch tersisa sudah kedaluwarsa.
                                        @else
                                            Stok aktif habis.
                                        @endif
                                    </div>
                                @endif
                            </button>
                        @endforeach
                    </div>

                    <div data-pos-empty-products class="hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                        <p class="text-sm font-extrabold text-slate-700">Produk tidak ditemukan</p>
                        <p class="mt-1 text-xs text-slate-500">Coba ubah kata kunci, kategori, atau jenis produk.</p>
                    </div>
                </div>
            </aside>

            <main data-pos-region="cart" class="pos-cart-panel flex min-h-0 flex-col bg-white">
                <div class="pos-panel-heading pos-cart-heading px-5 py-4">
                    <div class="flex items-center justify-between gap-4">
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase text-sky-700">Transaksi Aktif</p>
                            <h2 class="mt-1 text-xl font-extrabold text-slate-950">Keranjang Belanja</h2>
                            <p class="mt-1 truncate text-xs font-semibold text-slate-500">Produk, jumlah, diskon, dan subtotal dalam satu alur.</p>
                        </div>
                        <span class="pos-cart-counter" data-sale-summary-count>0 item</span>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-5">
                    <div data-sale-items class="space-y-3"></div>
                    <div data-sale-empty-cart class="flex min-h-[420px] items-center justify-center rounded-lg border border-dashed border-slate-300 bg-white">
                        <div class="max-w-sm p-6 text-center">
                            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                                <x-ui.icon name="shopping-cart" class="size-7" />
                            </div>
                            <h3 class="mt-4 text-lg font-extrabold text-slate-950">Keranjang masih kosong</h3>
                            <p class="mt-2 text-sm leading-6 text-slate-500">Silakan cari produk atau scan barcode untuk memulai transaksi. Produk yang sama otomatis menambah jumlah.</p>
                            <a href="#pos-product-search" class="mt-4 inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-extrabold text-emerald-700 hover:bg-emerald-100">
                                <x-ui.icon name="search" class="size-4" />
                                Cari Produk
                            </a>
                        </div>
                    </div>
                </div>
            </main>

            <aside data-pos-region="checkout" class="pos-checkout-panel min-h-0 bg-white">
                <div class="pos-checkout-body min-h-0">
                    <div class="pos-checkout-heading flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700"><x-ui.icon name="receipt" class="size-5" /></span>
                        <div>
                            <p class="text-xs font-bold uppercase text-emerald-700">Finalisasi Transaksi</p>
                            <h2 class="text-sm font-extrabold text-slate-950">Ringkasan &amp; Pembayaran</h2>
                        </div>
                        </div>
                        <a href="#pos-transaction-history" title="Buka riwayat transaksi" class="inline-flex size-9 items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50">
                            <x-ui.icon name="history" class="size-4" />
                        </a>
                    </div>
                    <section data-pos-region="summary" class="pos-summary-band" aria-labelledby="pos-summary-title">
                        <div class="pos-summary-heading">
                            <span><x-ui.icon name="analytics" class="size-4" /></span>
                            <div>
                                <p>Ringkasan Belanja</p>
                                <h2 id="pos-summary-title">Total transaksi aktif</h2>
                            </div>
                        </div>
                        <div class="pos-summary-metrics">
                            <article class="pos-summary-metric">
                                <span>Jumlah / Total Qty</span>
                                <strong data-sale-summary-count>0 item</strong>
                            </article>
                            <article class="pos-summary-metric">
                                <span>Subtotal</span>
                                <strong data-sale-summary-subtotal>{{ currency(0) }}</strong>
                            </article>
                            <article class="pos-summary-metric">
                                <span>Diskon</span>
                                <strong data-sale-summary-discount>{{ currency(0) }}</strong>
                            </article>
                            <article class="pos-summary-metric">
                                <span>Pajak</span>
                                <strong data-sale-summary-tax>{{ currency(0) }}</strong>
                            </article>
                            <article class="pos-summary-total">
                                <span>Total Akhir</span>
                                <strong data-sale-summary-total>{{ currency(0) }}</strong>
                                <small data-sale-summary-change>Kembali {{ currency(0) }}</small>
                            </article>
                        </div>
                        <div class="pos-summary-details">
                            <span>DPP <strong data-sale-summary-dpp>{{ currency(0) }}</strong></span>
                            <span>Pembulatan <strong data-sale-summary-rounding>{{ currency(0) }}</strong></span>
                            <span data-sale-summary-tax-info>Tidak Dikenakan Pajak / Non Tax.</span>
                            <div data-sale-discount-breakdown class="hidden"></div>
                        </div>
                    </section>

                    <div class="pos-checkout-content mt-4 space-y-4">
                        <div class="pos-checkout-context rounded-lg border border-slate-200 bg-slate-50 p-3">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="sale-number" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                        No. Penjualan
                                        <span title="Kosongkan jika ingin dibuat otomatis oleh sistem." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-200 text-[10px] text-slate-600">i</span>
                                    </label>
                                    <input id="sale-number" name="sale_number" type="text" placeholder="Otomatis" class="w-full text-sm uppercase">
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_number"></p>
                                </div>
                                <div>
                                    <label for="sale-date" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                        Waktu
                                        <span title="Tanggal dan jam transaksi kasir." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-200 text-[10px] text-slate-600">i</span>
                                    </label>
                                    <input id="sale-date" name="sale_date" type="datetime-local" class="w-full text-sm">
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_date"></p>
                                </div>
                            </div>

                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="sale-branch-id" class="mb-1 block text-xs font-bold text-slate-600">Cabang</label>
                                    <select id="sale-branch-id" name="branch_id" class="w-full text-sm">
                                        <option value="">Pilih cabang</option>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                                </div>
                                <div>
                                    <label for="sale-cash-session-id" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                        Kas Aktif
                                        <span data-tooltip="Kas aktif berasal dari menu Kas dan harus sesuai dengan cabang transaksi." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-200 text-[10px] text-slate-600">i</span>
                                    </label>
                                    <select id="sale-cash-session-id" name="cash_session_id" class="w-full text-sm">
                                        <option value="">Tanpa kas</option>
                                        @foreach ($cashSessions as $cashSession)
                                            <option value="{{ $cashSession->id }}" data-branch="{{ $cashSession->branch_id }}">{{ $cashSession->branch?->code }} - {{ date_id($cashSession->cash_date) }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-xs text-slate-500">Pilih kas yang sesuai dengan cabang transaksi. Pengingat ini tidak mengubah alur penyimpanan yang sudah ada.</p>
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="cash_session_id"></p>
                                </div>
                            </div>

                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="sale-patient-id" class="mb-1 block text-xs font-bold text-slate-600">Pasien</label>
                                    <select id="sale-patient-id" name="patient_id" class="w-full text-sm">
                                        <option value="">Umum</option>
                                        @foreach ($patients as $patient)
                                            <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                                </div>
                                <div>
                                    <label for="sale-customer-type-id" class="mb-1 block text-xs font-bold text-slate-600">Tipe Pelanggan</label>
                                    <select id="sale-customer-type-id" name="customer_type_id" class="w-full text-sm">
                                        <option value="">Umum</option>
                                        @foreach ($customerTypes as $type)
                                            <option value="{{ $type->id }}">{{ $type->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="customer_type_id"></p>
                                </div>
                            </div>

                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label for="sale-prescription-id" class="mb-1 block text-xs font-bold text-slate-600">Resep</label>
                                    <select id="sale-prescription-id" name="prescription_id" class="w-full text-sm">
                                        <option value="">Non-resep / otomatis</option>
                                        @foreach ($prescriptions as $prescription)
                                            <option value="{{ $prescription->id }}" data-branch="{{ $prescription->branch_id }}" data-patient="{{ $prescription->patient_id }}">{{ $prescription->prescription_number }} - {{ $prescription->patient?->name }}</option>
                                        @endforeach
                                    </select>
                                    <p class="mt-1 text-xs text-slate-500">Kosongkan untuk transaksi non-resep. Produk wajib resep akan divalidasi otomatis sesuai policy.</p>
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="prescription_id"></p>
                                </div>
                            </div>

                            <div data-prescription-policy-status class="mt-3 rounded-2xl border border-sky-100 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-700">
                                Transaksi non-resep. Sistem akan memeriksa produk wajib resep secara otomatis.
                            </div>
                            <div class="mt-2 rounded-2xl border border-amber-100 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                                Aturan stok minus aktif: <strong>{{ strtoupper($stockMinusPolicy) }}</strong>. Jika persetujuan diperlukan, transaksi akan menunggu pemeriksaan petugas yang berwenang.
                            </div>

                            <div class="mt-3">
                                <label for="sale-promotion-id" class="mb-1 block text-xs font-bold text-slate-600">Promo</label>
                                <select id="sale-promotion-id" name="promotion_id" class="w-full text-sm">
                                    <option value="">Tanpa promo</option>
                                    @foreach ($promotions as $promotion)
                                        <option value="{{ $promotion->id }}" data-branch="{{ $promotion->branch_id }}" data-type="{{ $promotion->type->value }}" data-percent="{{ $promotion->discount_percent }}" data-amount="{{ $promotion->discount_amount }}">{{ $promotion->code }} - {{ $promotion->name }}</option>
                                    @endforeach
                                </select>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="promotion_id"></p>
                            </div>
                        </div>

                        <div class="pos-checkout-payment rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                            <input type="hidden" id="sale-payment-method" name="payment_method" value="{{ \App\Enums\SalePaymentMethod::Cash->value }}">
                            <div class="pos-section-title">
                                <span><x-ui.icon name="cash" class="size-4" /></span>
                                <h3>Pembayaran</h3>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">Pilih metode pembayaran yang digunakan pelanggan.</p>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                @foreach ($paymentMethods as $method)
                                    <button type="button" data-payment-method="{{ $method->value }}" class="rounded-xl border border-slate-200 px-3 py-2 text-sm font-extrabold text-slate-600 transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700">
                                        {{ $method->label() }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_method"></p>

                            <div class="mt-3">
                                <label for="sale-paid-amount" class="mb-1 flex items-center gap-1 text-xs font-bold text-slate-600">
                                    Nominal Bayar
                                    <span title="Untuk split payment, nominal ini dihitung dari rincian pembayaran." class="inline-flex size-4 items-center justify-center rounded-full bg-slate-200 text-[10px] text-slate-600">i</span>
                                </label>
                                <input id="sale-paid-amount" name="paid_amount" type="number" min="0" step="0.01" placeholder="Contoh: 150000" class="w-full text-sm">
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="paid_amount"></p>
                            </div>

                            <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-2">
                                    <p class="font-bold text-slate-500">Dibayar</p>
                                    <p class="mt-1 font-black text-slate-900" data-sale-payment-paid>{{ currency(0) }}</p>
                                </div>
                                <div class="rounded-xl border border-emerald-100 bg-emerald-50 p-2">
                                    <p class="font-bold text-emerald-700">Kembalian</p>
                                    <p class="mt-1 font-black text-emerald-900" data-sale-payment-change>{{ currency(0) }}</p>
                                </div>
                                <div class="rounded-xl border border-amber-100 bg-amber-50 p-2">
                                    <p class="font-bold text-amber-700">Kurang</p>
                                    <p class="mt-1 font-black text-amber-900" data-sale-payment-due>{{ currency(0) }}</p>
                                </div>
                            </div>

                            <div data-sale-credit-fields class="mt-3 hidden grid-cols-2 gap-3">
                                <div>
                                    <label for="sale-credit-term-days" class="mb-1 block text-xs font-bold text-slate-600">Termin Kredit</label>
                                    <input id="sale-credit-term-days" name="credit_term_days" type="number" min="0" value="14" class="w-full text-sm">
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="credit_term_days"></p>
                                </div>
                                <div>
                                    <label for="sale-credit-due-date" class="mb-1 block text-xs font-bold text-slate-600">Jatuh Tempo</label>
                                    <input id="sale-credit-due-date" name="credit_due_date" type="date" class="w-full text-sm">
                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="credit_due_date"></p>
                                </div>
                            </div>

                            <div data-sale-split-payments class="mt-3 hidden rounded-2xl border border-emerald-100 bg-emerald-50 p-3">
                                <div class="mb-2 flex items-center justify-between gap-2">
                                    <p class="text-xs font-extrabold uppercase tracking-wide text-emerald-700">Pembayaran Terpisah</p>
                                    <button type="button" data-sale-add-payment class="rounded-lg border border-emerald-200 bg-white px-2 py-1 text-xs font-bold text-emerald-700">Tambah</button>
                                </div>
                                <p class="mb-2 hidden text-sm text-red-600" data-error-for="payments"></p>
                                <div data-sale-payments class="space-y-2"></div>
                            </div>
                        </div>

                        <div class="pos-checkout-receipt rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="text-sm font-extrabold text-slate-950">Pratinjau Struk</h3>
                                <span class="rounded-lg bg-slate-100 px-2 py-1 text-xs font-bold text-slate-500">Siap Cetak</span>
                            </div>
                            <div data-pos-printer-status data-status="connecting" class="mt-3 flex items-start gap-2 rounded-2xl border border-amber-100 bg-amber-50 px-3 py-2 text-xs">
                                <span data-pos-printer-dot class="mt-1 size-2.5 rounded-full bg-amber-500 shadow-[0_0_0_4px_rgba(245,158,11,0.16)]"></span>
                                <div>
                                    <p data-pos-printer-title class="font-extrabold text-amber-700">Sedang Menghubungkan</p>
                                    <p data-pos-printer-message class="mt-0.5 font-semibold text-slate-500">Memeriksa status printer...</p>
                                </div>
                            </div>
                            <div data-receipt-preview class="mt-3 rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-3 font-mono text-xs text-slate-700">
                                <div class="text-center">
                                    <p class="font-black">{{ config('app.name', 'Apotek Klinik') }}</p>
                                    <p>{{ datetime_id(now()) }}</p>
                                </div>
                                <div data-receipt-lines class="mt-3 space-y-1 border-y border-dashed border-slate-300 py-3">
                                    <p class="text-center text-slate-400">Keranjang kosong</p>
                                </div>
                                <div data-receipt-discounts class="mt-3 hidden space-y-1 border-b border-dashed border-slate-300 pb-3"></div>
                                <div class="mt-3 flex justify-between font-black">
                                    <span>TOTAL</span>
                                    <span data-receipt-total>{{ currency(0) }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="pos-checkout-notes">
                            <label for="sale-notes" class="mb-1 block text-xs font-bold text-slate-600">Catatan Transaksi</label>
                            <textarea id="sale-notes" name="notes" rows="2" placeholder="Contoh: pasien minta struk cetak" class="w-full text-sm"></textarea>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                        </div>
                    </div>
                </div>

                <div class="pos-checkout-actions" aria-label="Aksi transaksi">
                    <div class="pos-action-bar-inner">
                        <button type="button" data-sale-hold class="pos-action-button pos-action-button-hold" title="Menahan transaksi secara lokal untuk dilanjutkan kembali">
                            <x-ui.icon name="history" class="size-4" />
                            <span><strong>Tahan</strong><small>Simpan Draf</small></span>
                        </button>
                        <button type="button" data-sale-load-hold class="pos-action-button pos-action-button-secondary">
                            <x-ui.icon name="repeat" class="size-4" />
                            <span>Lanjutkan Tertahan</span>
                        </button>
                        <button type="button" data-sale-cancel class="pos-action-button pos-action-button-cancel">
                            <x-ui.icon name="plus" class="size-4 rotate-45" />
                            <span>Batal</span>
                        </button>
                        <button type="button" data-sale-print class="pos-action-button pos-action-button-print" title="Cetak transaksi terakhir (Ctrl+P)">
                            <x-ui.icon name="receipt" class="size-4" />
                            <span>Cetak</span>
                        </button>
                        <button type="submit" data-loading-text="Menyimpan..." data-sale-save class="pos-action-button pos-action-button-save">
                            <x-ui.icon name="file-text" class="size-4" />
                            <span>Simpan</span>
                        </button>
                        <button type="submit" data-loading-text="Memproses..." data-sale-pay class="pos-action-button pos-action-button-pay">
                            <x-ui.icon name="cash" class="size-5" />
                            <span>BAYAR SEKARANG</span>
                        </button>
                    </div>
                </div>
            </aside>
        </form>

        <details id="pos-transaction-history" class="pos-history-panel pos-history-v2 scroll-mt-4 border border-slate-200 bg-white px-4 py-3">
            <summary class="pos-history-summary flex cursor-pointer list-none items-center justify-between gap-3 rounded-lg px-3 py-3 text-sm font-extrabold text-slate-700">
                <span class="flex items-center gap-3">
                    <span class="flex size-9 items-center justify-center rounded-lg bg-blue-50 text-blue-700"><x-ui.icon name="history" class="size-4" /></span>
                    <span>Riwayat Transaksi Hari Ini <small class="mt-0.5 block text-xs font-semibold text-slate-500">Buka untuk melihat transaksi, detail, cetak, dan retur pelanggan.</small></span>
                </span>
                <span class="pos-history-date">{{ date_id(now()) }} <x-ui.icon name="chevron-down" class="size-3.5" /></span>
            </summary>
            <div class="pos-history-body mt-4 rounded-lg border border-slate-200 p-4">
                <div class="pos-history-tools">
                    <span class="pos-history-context"><x-ui.icon name="search" class="size-4" /> Cari invoice melalui kolom pencarian</span>
                    @can('permission', 'returns.create')
                        <a href="{{ route('returns.index') }}" class="pos-history-return-action">
                            <x-ui.icon name="repeat" class="size-4" />
                            Retur Pelanggan
                        </a>
                    @endcan
                </div>

                <div class="pos-history-filters mb-4 grid gap-3 md:grid-cols-3">
                    <div>
                        <label for="sale-branch-filter" class="mb-1 block text-xs font-bold text-slate-600">Cabang</label>
                        <select id="sale-branch-filter" class="w-full text-sm">
                            <option value="">Semua Cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sale-payment-filter" class="mb-1 block text-xs font-bold text-slate-600">Metode Pembayaran</label>
                        <select id="sale-payment-filter" class="w-full text-sm">
                            <option value="">Semua Pembayaran</option>
                            @foreach ($paymentMethods as $method)
                                <option value="{{ $method->value }}">{{ $method->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="sale-status-filter" class="mb-1 block text-xs font-bold text-slate-600">Status</label>
                        <select id="sale-status-filter" class="w-full text-sm">
                            <option value="">Semua Status</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="pos-history-table-wrap overflow-x-auto">
                    <table id="sales-table" class="w-full text-left text-sm" aria-label="Riwayat transaksi penjualan">
                        <thead>
                            <tr>
                                <th class="px-3 py-3">Invoice</th>
                                <th class="px-3 py-3">Waktu</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Pelanggan</th>
                                <th class="px-3 py-3">Resep</th>
                                <th class="px-3 py-3">Kasir</th>
                                <th class="px-3 py-3">Item</th>
                                <th class="px-3 py-3">Pembayaran</th>
                                <th class="px-3 py-3">Subtotal</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">Pajak</th>
                                <th class="px-3 py-3">Total</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </details>

        <section id="pos-operational-info" data-pos-region="operations" class="pos-operational-panel scroll-mt-4" aria-labelledby="pos-operational-title">
            <header class="pos-operational-heading">
                <span class="pos-operational-heading-icon"><x-ui.icon name="activity" class="size-4" /></span>
                <div>
                    <p>Informasi Operasional</p>
                    <h2 id="pos-operational-title">Status workspace saat ini</h2>
                </div>
            </header>

            <div class="pos-operational-grid">
                <article class="pos-operational-item">
                    <span class="pos-operational-item-icon pos-operational-item-icon-blue"><x-ui.icon name="calendar" class="size-4" /></span>
                    <span><small>Shift Aktif</small><strong>{{ $activeShift?->name ?? 'Belum aktif' }}</strong></span>
                </article>
                <article class="pos-operational-item">
                    <span class="pos-operational-item-icon pos-operational-item-icon-green"><x-ui.icon name="cash" class="size-4" /></span>
                    <span><small>Kas Hari Ini</small><strong>{{ $activeCashSession?->status?->label() ?? 'Belum dibuka' }}</strong></span>
                </article>
                <article class="pos-operational-item">
                    <span class="pos-operational-item-icon pos-operational-item-icon-cyan"><x-ui.icon name="building" class="size-4" /></span>
                    <span><small>Cabang Kas</small><strong>{{ $activeBranch?->name ?? 'Belum terhubung' }}</strong></span>
                </article>
                <article class="pos-operational-item">
                    <span class="pos-operational-item-icon pos-operational-item-icon-amber"><x-ui.icon name="package" class="size-4" /></span>
                    <span><small>Produk Hampir Habis</small><strong>{{ $lowStockCount }} produk</strong></span>
                </article>
                <article class="pos-operational-item">
                    <span class="pos-operational-item-icon pos-operational-item-icon-rose"><x-ui.icon name="pill" class="size-4" /></span>
                    <span><small>Pantauan Kedaluwarsa</small><strong>{{ $expiryTrackedCount }} produk ber-ED</strong></span>
                </article>
                <article class="pos-operational-item pos-operational-reminder">
                    <span class="pos-operational-item-icon pos-operational-item-icon-violet"><x-ui.icon name="bell" class="size-4" /></span>
                    <span><small>Pengingat Kas</small><strong>{{ $operationalReminder }}</strong></span>
                </article>
            </div>
        </section>
    </section>

    <template data-sale-item-template>
        <div data-sale-item-row data-product-id="__PRODUCT_ID__" class="pos-cart-item rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
            <input type="hidden" name="items[__INDEX__][prescription_item_id]">
            <input type="hidden" name="items[__INDEX__][medicine_id]">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="truncate text-base font-extrabold text-slate-950" data-cart-product-name>-</p>
                    <p class="mt-1 text-xs font-semibold text-slate-500" data-cart-product-meta>-</p>
                </div>
                <button type="button" data-sale-remove-item class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-extrabold text-rose-700 hover:bg-rose-50">Hapus</button>
            </div>
            <div class="pos-cart-item-info mt-3 grid gap-2 md:grid-cols-2">
                <div data-cart-stock-info class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600">
                    <p class="font-extrabold text-slate-800">Info Stok</p>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <span>Stok: <strong data-cart-stock-available>-</strong></span>
                        <span>Unit: <strong data-cart-stock-unit>-</strong></span>
                        <span>Batch: <strong data-cart-stock-batch>-</strong></span>
                        <span>Expired: <strong data-cart-stock-expired>-</strong></span>
                    </div>
                    <p class="mt-2 font-semibold" data-cart-stock-policy>Policy stok belum dihitung.</p>
                </div>
                <div data-cart-customer-discount class="hidden rounded-2xl border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900">
                    <p class="font-extrabold">Diskon Customer Type</p>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <span>Harga awal: <strong data-cart-price-before>-</strong></span>
                        <span>Diskon: <strong data-cart-discount-percent>-</strong></span>
                        <span>Nominal: <strong data-cart-discount-amount>-</strong></span>
                        <span>Harga akhir: <strong data-cart-price-after>-</strong></span>
                    </div>
                    <p class="mt-2 font-semibold" data-cart-discount-source>-</p>
                </div>
            </div>
            <div class="pos-cart-item-controls mt-3 grid gap-3 lg:grid-cols-[120px_150px_1fr_1fr_1fr]">
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-600">Qty</label>
                    <div class="flex rounded-xl border border-slate-200 bg-slate-50 p-1">
                        <button type="button" data-qty-minus class="size-9 rounded-lg text-lg font-black text-slate-600 hover:bg-white">-</button>
                        <input name="items[__INDEX__][quantity]" type="number" min="0.01" step="0.01" class="h-9 min-h-9 w-full border-0 bg-transparent px-1 text-center text-sm font-extrabold focus:ring-0">
                        <button type="button" data-qty-plus class="size-9 rounded-lg text-lg font-black text-slate-600 hover:bg-white">+</button>
                    </div>
                    <p class="mt-1 text-xs text-slate-500" data-cart-qty-help>Qty mengikuti policy produk.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-600">Unit</label>
                    <select name="items[__INDEX__][unit_id]" class="w-full text-sm">
                        <option value="">Default</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->code }} - {{ $unit->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.unit_id"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-600">Harga</label>
                    <input name="items[__INDEX__][unit_price]" type="number" min="0" step="0.01" class="w-full text-sm">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.unit_price"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-bold text-slate-600">Diskon Manual %</label>
                    <input name="items[__INDEX__][discount_percent]" type="number" min="0" max="100" step="0.01" value="0" class="w-full text-sm" data-sale-discount-input>
                    <p class="mt-1 text-xs text-slate-500" data-sale-discount-help>Diskon mengikuti policy penjualan.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.discount_percent"></p>
                </div>
            </div>
            <div class="pos-cart-item-footer mt-3 grid gap-3 lg:grid-cols-[1fr_180px]">
                <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item, contoh: diminum setelah makan" class="w-full text-sm"></textarea>
                <div class="rounded-2xl bg-slate-50 p-3 text-right">
                    <p class="text-xs font-bold text-slate-500">Subtotal Item</p>
                    <p class="mt-1 text-lg font-black text-slate-950" data-line-total>{{ currency(0) }}</p>
                </div>
            </div>
            <div class="mt-3 rounded-2xl border border-sky-100 bg-sky-50 px-3 py-2 text-xs text-sky-900">
                <span class="font-extrabold">Info Pajak:</span>
                <span data-line-tax-info>Non Tax</span>
            </div>
        </div>
    </template>

    <template data-sale-payment-template>
        <div data-sale-payment-row class="rounded-xl border border-emerald-100 bg-white p-2">
            <div class="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                <select name="payments[__PAYMENT_INDEX__][payment_method]" class="w-full text-sm">
                    @foreach ($paymentMethods as $method)
                        @continue(in_array($method, [\App\Enums\SalePaymentMethod::Mixed, \App\Enums\SalePaymentMethod::Credit], true))
                        <option value="{{ $method->value }}">{{ $method->label() }}</option>
                    @endforeach
                </select>
                <input name="payments[__PAYMENT_INDEX__][amount]" type="number" min="0" step="0.01" placeholder="Nominal" class="w-full text-sm">
                <button type="button" data-sale-remove-payment class="rounded-lg border border-rose-200 px-3 text-xs font-extrabold text-rose-700">Hapus</button>
            </div>
            <input name="payments[__PAYMENT_INDEX__][reference_number]" type="text" placeholder="Referensi opsional" class="mt-2 w-full text-sm uppercase">
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="payments.__PAYMENT_INDEX__.amount"></p>
        </div>
    </template>

    <div data-sale-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-2xl border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Penjualan</h3>
                <button type="button" data-sale-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. Penjualan</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-branch>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Pasien</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-patient>-</p></div>
                    <div><p class="text-sm text-gray-500">Resep</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-prescription>-</p></div>
                    <div><p class="text-sm text-gray-500">Kasir</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-cashier>-</p></div>
                    <div><p class="text-sm text-gray-500">Pembayaran</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-payment>-</p></div>
                </div>
                <div data-sale-detail-payment-section class="hidden rounded border border-gray-200">
                    <div class="border-b border-gray-200 px-3 py-2">
                        <p class="text-sm font-semibold text-gray-900">Rincian Pembayaran</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead>
                                <tr>
                                    <th class="px-3 py-2">Metode</th>
                                    <th class="px-3 py-2">Nominal</th>
                                    <th class="px-3 py-2">Referensi</th>
                                </tr>
                            </thead>
                            <tbody data-sale-detail-payments></tbody>
                        </table>
                    </div>
                </div>
                <div class="grid gap-4 md:grid-cols-5">
                    <div><p class="text-sm text-gray-500">Subtotal</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-subtotal>-</p></div>
                    <div><p class="text-sm text-gray-500">Diskon</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-discount>-</p></div>
                    <div><p class="text-sm text-gray-500">Pajak</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-tax>-</p></div>
                    <div><p class="text-sm text-gray-500">Total</p><p class="mt-1 text-sm font-semibold text-gray-900" data-sale-detail-total>-</p></div>
                    <div><p class="text-sm text-gray-500">Kembali</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-change>-</p></div>
                </div>
                <div data-sale-detail-discount-section class="hidden rounded border border-blue-100 bg-blue-50 p-3">
                    <p class="text-sm font-semibold text-blue-950">Rincian Diskon</p>
                    <div class="mt-2 space-y-2 text-sm" data-sale-detail-discounts></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-notes>-</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px] text-left text-sm">
                        <thead>
                            <tr>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Harga</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">DPP</th>
                                <th class="px-3 py-3">Pajak</th>
                                <th class="px-3 py-3">Total</th>
                            </tr>
                        </thead>
                        <tbody data-sale-detail-items></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/modules/sale.js') }}"></script>
@endsection
