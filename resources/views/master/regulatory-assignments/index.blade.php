@extends('layouts.app')

@section('title', 'Regulatory Assignment')
@section('page-title', 'Regulatory Assignment')

@section('content')
    @php
        $statusLabels = [
            'missing' => 'Belum Diatur',
            'draft' => 'Draf',
            'under_review' => 'Menunggu Verifikasi',
            'active' => 'Aktif',
            'suspended' => 'Ditangguhkan',
            'retired' => 'Tidak Berlaku',
        ];
        $statusClasses = [
            'missing' => 'border-slate-200 bg-slate-50 text-slate-600',
            'draft' => 'border-amber-200 bg-amber-50 text-amber-800',
            'under_review' => 'border-sky-200 bg-sky-50 text-sky-800',
            'active' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            'suspended' => 'border-rose-200 bg-rose-50 text-rose-800',
            'retired' => 'border-slate-300 bg-slate-100 text-slate-700',
        ];
        $today = $effectiveDate;
        $displayAssignment = function ($product) use ($today) {
            return $product->regulatoryAssignments->first(
                fn ($assignment) => $assignment->status?->value === 'active'
                    && $assignment->effective_from?->toDateString() <= $today
                    && ($assignment->effective_until === null || $assignment->effective_until->toDateString() >= $today)
            ) ?? $product->regulatoryAssignments->first();
        };
        $ruleFor = function ($assignment) use ($rulesByRoute) {
            if (! $assignment) {
                return null;
            }

            return $rulesByRoute
                ->get($assignment->regulatory_category_id.':'.$assignment->expected_document_type_id)?->first();
        };
    @endphp

    <div class="space-y-6">
        <section aria-labelledby="regulatory-readiness-title" class="border-b border-slate-200 pb-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-bold uppercase text-emerald-700">Master Regulatory</p>
                    <h2 id="regulatory-readiness-title" class="mt-1 text-xl font-bold text-slate-950">Kesiapan Assignment Produk</h2>
                    <p class="mt-1 max-w-3xl text-sm text-slate-600">Klasifikasi regulasi disimpan terpisah dari kategori produk dan hanya dapat digunakan setelah evidence diverifikasi.</p>
                </div>
                <a href="{{ route('products.index') }}" class="inline-flex items-center justify-center gap-2 rounded border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                    <x-ui.icon name="pill" class="size-4" />
                    Master Produk
                </a>
            </div>

            <div class="mt-5 grid overflow-hidden rounded-lg border border-slate-200 bg-white sm:grid-cols-2 lg:grid-cols-5 lg:divide-x lg:divide-slate-200">
                <div class="border-b border-slate-200 px-4 py-3 lg:border-b-0">
                    <p class="text-xs font-semibold text-slate-500">Total Produk</p>
                    <p class="mt-1 text-2xl font-bold text-slate-950">{{ number_format($readiness['products'], 0, ',', '.') }}</p>
                </div>
                <div class="border-b border-slate-200 px-4 py-3 lg:border-b-0">
                    <p class="text-xs font-semibold text-slate-500">Produk Siap</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-700">{{ number_format($readiness['products_with_active_assignment'], 0, ',', '.') }}</p>
                </div>
                <div class="border-b border-slate-200 px-4 py-3 sm:border-b-0">
                    <p class="text-xs font-semibold text-slate-500">Assignment Aktif</p>
                    <p class="mt-1 text-2xl font-bold text-slate-950">{{ number_format($readiness['active_assignments'], 0, ',', '.') }}</p>
                </div>
                <div class="border-b border-slate-200 px-4 py-3 sm:border-b-0">
                    <p class="text-xs font-semibold text-slate-500">Rule Aktif</p>
                    <p class="mt-1 text-2xl font-bold {{ $readiness['active_rules'] > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($readiness['active_rules'], 0, ',', '.') }}</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-xs font-semibold text-slate-500">Legal Source Aktif</p>
                    <p class="mt-1 text-2xl font-bold {{ $readiness['active_legal_sources'] > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ number_format($readiness['active_legal_sources'], 0, ',', '.') }}</p>
                </div>
            </div>
        </section>

        @if ($readiness['active_rules'] === 0)
            <section role="alert" class="flex gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-4 text-amber-950">
                <x-ui.icon name="alert-triangle" class="mt-0.5 size-5 shrink-0" />
                <div>
                    <h2 class="text-sm font-bold">Belum terdapat Active Regulatory Rule.</h2>
                    <p class="mt-1 text-sm text-amber-800">Assignment belum dapat dibuat sampai Regulatory Rule, Regulatory Category, Document Type, dan Legal Source yang berlaku tersedia.</p>
                </div>
            </section>
        @endif

        <section aria-labelledby="product-assignment-list-title">
            <div class="flex flex-col gap-3 border-b border-slate-200 pb-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 id="product-assignment-list-title" class="text-lg font-bold text-slate-950">Daftar Produk</h2>
                    <p class="mt-1 text-sm text-slate-600">Pilih produk untuk melihat versi assignment dan tindakan lifecycle yang tersedia.</p>
                </div>

                <form method="GET" action="{{ route('regulatory-assignments.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-6">
                    <div class="relative sm:col-span-2">
                        <label for="regulatory-search" class="sr-only">Cari produk</label>
                        <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-2.5 size-4 text-slate-400" />
                        <input id="regulatory-search" name="q" value="{{ request('q') }}" class="w-full rounded border border-slate-300 py-2 pl-9 pr-3 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100" placeholder="Cari nama atau kode produk">
                    </div>
                    <div>
                        <label for="product-category-filter" class="sr-only">Kategori produk</label>
                        <select id="product-category-filter" name="product_category_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Semua kategori produk</option>
                            @foreach ($productCategories as $category)
                                <option value="{{ $category->id }}" @selected((string) request('product_category_id') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="assignment-status-filter" class="sr-only">Status assignment</label>
                        <select id="assignment-status-filter" name="assignment_status" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Semua status</option>
                            <option value="missing" @selected(request('assignment_status') === 'missing')>Belum Diatur</option>
                            @foreach ($statusOptions as $status)
                                <option value="{{ $status->value }}" @selected(request('assignment_status') === $status->value)>{{ $statusLabels[$status->value] ?? $status->value }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="regulatory-category-filter" class="sr-only">Kategori regulasi</label>
                        <select id="regulatory-category-filter" name="regulatory_category_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Semua kategori regulasi</option>
                            @foreach ($regulatoryCategories as $category)
                                <option value="{{ $category->id }}" @selected((string) request('regulatory_category_id') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="inline-flex items-center justify-center gap-2 rounded bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                        <x-ui.icon name="filter" class="size-4" />
                        Terapkan
                    </button>
                </form>
            </div>

            <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200 bg-white">
                <table class="min-w-[1500px] w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600">
                        <tr>
                            <th class="px-4 py-3">Produk</th>
                            <th class="px-4 py-3">Kategori</th>
                            <th class="px-4 py-3">Regulatory Category</th>
                            <th class="px-4 py-3">Assignment Status</th>
                            <th class="px-4 py-3">Rule</th>
                            <th class="px-4 py-3">Evidence</th>
                            <th class="px-4 py-3">Legal Source</th>
                            <th class="px-4 py-3">Effective Date</th>
                            <th class="px-4 py-3">Verification</th>
                            <th class="px-4 py-3">Active Status</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($products as $product)
                            @php
                                $assignment = $displayAssignment($product);
                                $assignmentStatus = $assignment?->status?->value ?? 'missing';
                                $rule = $ruleFor($assignment);
                                $verified = $assignment?->verified_at !== null;
                                $active = $assignmentStatus === 'active'
                                    && $assignment?->effective_from?->toDateString() <= $today
                                    && ($assignment?->effective_until === null || $assignment->effective_until->toDateString() >= $today);
                            @endphp
                            <tr class="align-top hover:bg-slate-50/70 {{ (int) request('product') === $product->id ? 'bg-emerald-50/50' : '' }}">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-950">{{ $product->name }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $product->code ?: 'Tanpa kode' }}</p>
                                </td>
                                <td class="px-4 py-3 text-slate-700">{{ $product->category?->name ?? '-' }}</td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-800">{{ $assignment?->category?->name ?? '-' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $assignment?->category?->code ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded border px-2 py-1 text-xs font-semibold {{ $statusClasses[$assignmentStatus] ?? $statusClasses['missing'] }}">
                                        {{ $statusLabels[$assignmentStatus] ?? $assignmentStatus }}
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="max-w-56 break-words text-xs font-semibold text-slate-800">{{ $rule?->rule_code ?? 'Tidak ada rule aktif' }}</p>
                                    <p class="mt-1 text-xs text-slate-500">{{ $assignment?->expectedDocumentType?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="max-w-52 break-words text-xs text-slate-700" title="{{ $assignment?->evidence_reference }}">{{ $assignment?->evidence_reference ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="text-xs font-medium text-slate-800">{{ $assignment?->legalSource?->code ?? '-' }}</p>
                                    <p class="mt-1 max-w-48 text-xs text-slate-500">{{ $assignment?->legalSource?->title ?? '-' }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-700">
                                    <p>{{ $assignment?->effective_from?->format('d/m/Y') ?? '-' }}</p>
                                    <p class="mt-1 text-slate-500">s.d. {{ $assignment?->effective_until?->format('d/m/Y') ?? 'seterusnya' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-xs font-semibold {{ $verified ? 'text-emerald-700' : 'text-amber-700' }}">{{ $verified ? 'Terverifikasi' : 'Belum diverifikasi' }}</span>
                                    <p class="mt-1 text-xs text-slate-500">{{ $assignment?->verifier?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 text-xs font-semibold {{ $active ? 'text-emerald-700' : 'text-slate-500' }}">
                                        <span class="size-2 rounded-full {{ $active ? 'bg-emerald-500' : 'bg-slate-300' }}"></span>
                                        {{ $active ? 'Aktif' : 'Tidak aktif' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('regulatory-assignments.index', [...request()->except('page', 'product'), 'product' => $product->id]) }}#assignment-detail" class="inline-flex items-center gap-2 rounded border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">
                                        <x-ui.icon name="shield" class="size-4" />
                                        {{ $assignment ? 'Detail' : 'Atur' }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="px-6 py-12 text-center">
                                    <p class="font-semibold text-slate-800">Produk tidak ditemukan.</p>
                                    <p class="mt-1 text-sm text-slate-500">Ubah kata kunci atau filter untuk melihat data lain.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $products->links() }}</div>
        </section>

        @if ($selectedProduct)
            <section id="assignment-detail" aria-labelledby="assignment-detail-title" class="scroll-mt-24 border-t border-slate-200 pt-6">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase text-emerald-700">Produk Terpilih</p>
                        <h2 id="assignment-detail-title" class="mt-1 text-xl font-bold text-slate-950">{{ $selectedProduct->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $selectedProduct->code ?: 'Tanpa kode' }} · {{ $selectedProduct->category?->name ?? 'Tanpa kategori produk' }}</p>
                    </div>
                    <a href="{{ route('regulatory-assignments.index', request()->except('product')) }}" class="inline-flex items-center justify-center rounded border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Tutup Detail</a>
                </div>

                <div class="mt-6 grid gap-8 xl:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
                    <div>
                        <div class="border-b border-slate-200 pb-3">
                            <h3 class="text-base font-bold text-slate-950">Buat Versi Assignment</h3>
                            <p class="mt-1 text-sm text-slate-600">Assignment selalu dibuat sebagai Draf dan tidak dapat langsung aktif.</p>
                        </div>

                        @if ($activeRules->isEmpty() || $legalSources->isEmpty())
                            <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-4 text-sm text-amber-900">
                                Form belum tersedia karena Active Regulatory Rule atau Legal Source belum lengkap.
                            </div>
                        @else
                            <form method="POST" action="{{ route('regulatory-assignments.store') }}" class="mt-4 space-y-4">
                                @csrf
                                <input type="hidden" name="medicine_id" value="{{ $selectedProduct->id }}">

                                <div>
                                    <label for="regulatory-rule-id" class="mb-1 block text-sm font-semibold text-slate-700">Regulatory Rule</label>
                                    <select id="regulatory-rule-id" name="regulatory_rule_id" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        <option value="">Pilih rule dan rute dokumen</option>
                                        @foreach ($activeRules as $rule)
                                            <option value="{{ $rule->id }}" @selected((string) old('regulatory_rule_id') === (string) $rule->id)>
                                                {{ $rule->category?->name }} → {{ $rule->documentType?->name }} · {{ $rule->rule_code }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <p class="ui-helper-text">Rule menentukan Regulatory Category dan jenis dokumen secara deklaratif.</p>
                                    @error('regulatory_rule_id')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="regulatory-legal-source-id" class="mb-1 block text-sm font-semibold text-slate-700">Legal Source</label>
                                    <select id="regulatory-legal-source-id" name="legal_source_id" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        <option value="">Pilih dasar legal yang diverifikasi</option>
                                        @foreach ($legalSources as $source)
                                            <option value="{{ $source->id }}" @selected((string) old('legal_source_id') === (string) $source->id)>{{ $source->code }} · {{ $source->title }}</option>
                                        @endforeach
                                    </select>
                                    <p class="ui-helper-text">Pilih sumber legal yang mendukung evidence klasifikasi produk.</p>
                                    @error('legal_source_id')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="regulatory-version" class="mb-1 block text-sm font-semibold text-slate-700">Versi</label>
                                        <input id="regulatory-version" name="version" value="{{ old('version', '1.0') }}" required maxlength="50" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        @error('version')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="regulatory-priority" class="mb-1 block text-sm font-semibold text-slate-700">Prioritas</label>
                                        <input id="regulatory-priority" name="priority" type="number" min="0" max="10000" value="{{ old('priority', 100) }}" required data-numeric-disabled class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        @error('priority')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="regulatory-effective-from" class="mb-1 block text-sm font-semibold text-slate-700">Mulai Berlaku</label>
                                        <input id="regulatory-effective-from" name="effective_from" type="date" value="{{ old('effective_from', $effectiveDate) }}" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        @error('effective_from')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="regulatory-effective-until" class="mb-1 block text-sm font-semibold text-slate-700">Akhir Berlaku</label>
                                        <input id="regulatory-effective-until" name="effective_until" type="date" value="{{ old('effective_until') }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                        @error('effective_until')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                    </div>
                                </div>

                                <div>
                                    <label for="regulatory-evidence" class="mb-1 block text-sm font-semibold text-slate-700">Evidence</label>
                                    <input id="regulatory-evidence" name="evidence_reference" value="{{ old('evidence_reference') }}" required maxlength="255" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100" placeholder="Nomor atau referensi evidence yang dapat diaudit">
                                    <p class="ui-helper-text">Gunakan referensi dokumen nyata; nilai contoh atau placeholder tidak diperbolehkan.</p>
                                    @error('evidence_reference')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="regulatory-identity" class="mb-1 block text-sm font-semibold text-slate-700">Identitas Regulasi</label>
                                    <input id="regulatory-identity" name="regulatory_identity" value="{{ old('regulatory_identity') }}" maxlength="180" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100" placeholder="Nomor izin edar atau identitas legal produk">
                                    @error('regulatory_identity')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div>
                                    <label for="regulatory-notes" class="mb-1 block text-sm font-semibold text-slate-700">Catatan</label>
                                    <textarea id="regulatory-notes" name="notes" rows="3" maxlength="2000" class="w-full rounded border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">{{ old('notes') }}</textarea>
                                    @error('notes')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                                </div>

                                <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-4">
                                    <span class="inline-flex rounded border border-amber-200 bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-800">Status awal: Draf</span>
                                    <button type="submit" data-loading-text="Menyimpan Draf..." class="inline-flex items-center gap-2 rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                                        <x-ui.icon name="plus" class="size-4" />
                                        Buat Assignment
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>

                    <div>
                        <div class="border-b border-slate-200 pb-3">
                            <h3 class="text-base font-bold text-slate-950">Riwayat dan Lifecycle</h3>
                            <p class="mt-1 text-sm text-slate-600">Versi aktif terkunci. Perubahan klasifikasi dilakukan melalui versi baru.</p>
                        </div>

                        <div class="mt-4 space-y-3">
                            @forelse ($selectedProduct->regulatoryAssignments as $assignment)
                                @php
                                    $assignmentStatus = $assignment->status?->value ?? 'draft';
                                    $assignmentRule = $ruleFor($assignment);
                                @endphp
                                <article class="rounded-lg border border-slate-200 bg-white p-4">
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="inline-flex rounded border px-2 py-1 text-xs font-semibold {{ $statusClasses[$assignmentStatus] ?? $statusClasses['missing'] }}">{{ $statusLabels[$assignmentStatus] ?? $assignmentStatus }}</span>
                                                <span class="text-xs font-semibold text-slate-500">Versi {{ $assignment->version }}</span>
                                            </div>
                                            <p class="mt-2 font-semibold text-slate-950">{{ $assignment->category?->name ?? 'Kategori tidak tersedia' }}</p>
                                            <p class="mt-1 text-xs text-slate-500">{{ $assignmentRule?->rule_code ?? 'Tidak ada Regulatory Rule aktif yang cocok' }}</p>
                                        </div>
                                        <p class="text-xs text-slate-500">ID {{ $assignment->id }}</p>
                                    </div>

                                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Document Type</dt>
                                            <dd class="mt-1 text-slate-800">{{ $assignment->expectedDocumentType?->name ?? '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Legal Source</dt>
                                            <dd class="mt-1 text-slate-800">{{ $assignment->legalSource?->code ?? '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Evidence</dt>
                                            <dd class="mt-1 break-words text-slate-800">{{ $assignment->evidence_reference ?: '-' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Periode</dt>
                                            <dd class="mt-1 text-slate-800">{{ $assignment->effective_from?->format('d/m/Y') }} – {{ $assignment->effective_until?->format('d/m/Y') ?? 'seterusnya' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Verification</dt>
                                            <dd class="mt-1 {{ $assignment->verified_at ? 'text-emerald-700' : 'text-amber-700' }}">{{ $assignment->verified_at ? 'Terverifikasi oleh '.($assignment->verifier?->name ?? 'user berwenang') : 'Belum diverifikasi' }}</dd>
                                        </div>
                                        <div>
                                            <dt class="text-xs font-semibold text-slate-500">Identitas Regulasi</dt>
                                            <dd class="mt-1 break-words text-slate-800">{{ $assignment->regulatory_identity ?: '-' }}</dd>
                                        </div>
                                    </dl>

                                    @if ($assignmentStatus === 'draft')
                                        <form method="POST" action="{{ route('regulatory-assignments.review', $assignment) }}" class="mt-4 flex justify-end border-t border-slate-100 pt-4">
                                            @csrf
                                            <button type="submit" data-loading-text="Mengajukan..." class="inline-flex items-center gap-2 rounded bg-sky-600 px-3 py-2 text-xs font-semibold text-white hover:bg-sky-700">
                                                <x-ui.icon name="file-text" class="size-4" />
                                                Ajukan untuk Verifikasi
                                            </button>
                                        </form>
                                    @elseif ($assignmentStatus === 'under_review')
                                        <form method="POST" action="{{ route('regulatory-assignments.activate', $assignment) }}" class="mt-4 flex justify-end border-t border-slate-100 pt-4" onsubmit="return window.confirm('Verifikasi evidence dan aktifkan assignment ini?')">
                                            @csrf
                                            <button type="submit" data-loading-text="Mengaktifkan..." class="inline-flex items-center gap-2 rounded bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                                <x-ui.icon name="shield" class="size-4" />
                                                Verifikasi & Aktifkan
                                            </button>
                                        </form>
                                    @elseif ($assignmentStatus === 'active')
                                        <form method="POST" action="{{ route('regulatory-assignments.suspend', $assignment) }}" class="mt-4 border-t border-slate-100 pt-4" onsubmit="return window.confirm('Tangguhkan assignment aktif ini?')">
                                            @csrf
                                            <label for="suspend-reason-{{ $assignment->id }}" class="mb-1 block text-xs font-semibold text-slate-600">Alasan Penangguhan</label>
                                            <div class="flex flex-col gap-2 sm:flex-row">
                                                <input id="suspend-reason-{{ $assignment->id }}" name="reason" required maxlength="1000" class="min-w-0 flex-1 rounded border border-slate-300 px-3 py-2 text-sm focus:border-rose-500 focus:ring-2 focus:ring-rose-100" placeholder="Jelaskan alasan penangguhan">
                                                <button type="submit" data-loading-text="Menangguhkan..." class="inline-flex items-center justify-center gap-2 rounded border border-rose-300 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                                    <x-ui.icon name="activity" class="size-4" />
                                                    Tangguhkan
                                                </button>
                                            </div>
                                        </form>
                                    @endif
                                </article>
                            @empty
                                <div class="rounded-lg border border-dashed border-slate-300 px-6 py-10 text-center">
                                    <p class="font-semibold text-slate-800">Produk belum memiliki Regulatory Assignment.</p>
                                    <p class="mt-1 text-sm text-slate-500">Lengkapi assignment pada form di samping untuk memulai lifecycle.</p>
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </section>
        @endif
    </div>
@endsection
