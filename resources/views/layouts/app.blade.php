<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('page-title', 'Dashboard') - {{ config('app.name', 'Apotek Klinik') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen font-sans antialiased">
    <a href="#app-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[80] focus:rounded-xl focus:bg-emerald-600 focus:px-4 focus:py-2 focus:text-sm focus:font-extrabold focus:text-white">
        Lewati ke konten
    </a>
    @php
        $user = auth()->user();
        $isSalesPage = request()->routeIs('sales.index');
        $isCashierPos = $isSalesPage && $user?->hasRole('kasir') && ! $user?->isSuperAdmin();
        $routeExists = fn (string $route): bool => \Illuminate\Support\Facades\Route::has($route);
        $canOpen = function (?string $permission) use ($user): bool {
            if ($permission === null) {
                return true;
            }

            return collect(explode('|', $permission))
                ->filter()
                ->contains(fn (string $item): bool => $user?->can('permission', $item) ?? false);
        };
        $currentBranch = $user?->branches()->wherePivot('is_primary', true)->first() ?? $user?->branches()->first();

        $navigationGroups = [
            [
                'key' => 'dashboard',
                'label' => 'Dashboard',
                'icon' => 'dashboard',
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'dashboard', 'permission' => null, 'icon' => 'dashboard', 'patterns' => ['dashboard']],
                ],
            ],
            [
                'key' => 'master',
                'label' => 'Master Data',
                'icon' => 'database',
                'items' => [
                    ['label' => 'Cabang', 'route' => 'branches.index', 'permission' => 'branches.view', 'icon' => 'building', 'patterns' => ['branches.*']],
                    ['label' => 'User', 'route' => 'users.index', 'permission' => 'users.view', 'icon' => 'users', 'patterns' => ['users.*']],
                    ['label' => 'Dokter', 'route' => 'doctors.index', 'permission' => 'doctors.view', 'icon' => 'stethoscope', 'patterns' => ['doctors.*']],
                    ['label' => 'Apoteker', 'route' => 'pharmacists.index', 'permission' => 'pharmacists.view', 'icon' => 'badge', 'patterns' => ['pharmacists.*']],
                    ['label' => 'Supplier', 'route' => 'suppliers.index', 'permission' => 'suppliers.view', 'icon' => 'truck', 'patterns' => ['suppliers.*']],
                    ['label' => 'Procurement Letter', 'route' => 'procurement-letters.index', 'permission' => 'procurement-letters.view', 'icon' => 'file-text', 'patterns' => ['procurement-letters.*']],
                    ['label' => 'Alasan Retur', 'route' => 'return-reasons.index', 'permission' => 'return-reasons.view', 'icon' => 'repeat', 'patterns' => ['return-reasons.*']],
                    ['label' => 'Pasien', 'route' => 'patients.index', 'permission' => 'patients.view', 'icon' => 'users', 'patterns' => ['patients.*']],
                    ['label' => 'Master Produk', 'route' => 'products.index', 'permission' => 'medicines.view', 'icon' => 'pill', 'patterns' => ['products.*', 'product-supports.*', 'medicines.*', 'medicine-supports.*']],
                    ['label' => 'Membership', 'route' => 'memberships.index', 'permission' => 'memberships.view', 'icon' => 'badge', 'patterns' => ['memberships.*']],
                    ['label' => 'Loyalty Point', 'route' => 'loyalty-points.index', 'permission' => 'loyalty-points.view', 'icon' => 'activity', 'patterns' => ['loyalty-points.*']],
                    ['label' => 'Promo', 'route' => 'promotions.index', 'permission' => 'promotions.view', 'icon' => 'badge-percent', 'patterns' => ['promotions.*']],
                ],
            ],
            [
                'key' => 'pharmacy',
                'label' => 'Farmasi',
                'icon' => 'pill',
                'items' => [
                    ['label' => 'Pembelian', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart', 'patterns' => ['purchases.*']],
                    ['label' => 'Penjualan', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt', 'patterns' => ['sales.*']],
                    ['label' => 'Approval', 'route' => 'approvals.index', 'permission' => 'stocks.approve|sales.approve', 'icon' => 'shield', 'patterns' => ['approvals.*']],
                    ['label' => 'Resep', 'route' => 'prescriptions.index', 'permission' => 'prescriptions.view', 'icon' => 'file-text', 'patterns' => ['prescriptions.*']],
                    ['label' => 'Persediaan', 'route' => 'stocks.index', 'permission' => 'stocks.view', 'icon' => 'package', 'patterns' => ['stocks.*']],
                    ['label' => 'Monitoring ED', 'route' => 'expired-products.index', 'permission' => 'stocks.view', 'icon' => 'activity', 'patterns' => ['expired-products.*']],
                    ['label' => 'Opening Stock', 'route' => 'opening-stocks.index', 'permission' => 'stocks.view', 'icon' => 'archive', 'patterns' => ['opening-stocks.*']],
                    ['label' => 'Gudang', 'route' => 'warehouses.index', 'permission' => 'warehouses.view', 'icon' => 'boxes', 'patterns' => ['warehouses.*']],
                    ['label' => 'Transfer Gudang', 'route' => 'warehouse-transfers.index', 'permission' => 'warehouse-transfers.view', 'icon' => 'repeat', 'patterns' => ['warehouse-transfers.*']],
                    ['label' => 'Retur', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat', 'patterns' => ['returns.*']],
                ],
            ],
            [
                'key' => 'clinic',
                'label' => 'Klinik',
                'icon' => 'heartbeat',
                'items' => [
                    ['label' => 'Antrian', 'route' => 'queues.index', 'permission' => 'queues.view', 'icon' => 'users', 'patterns' => ['queues.*']],
                    ['label' => 'Pemeriksaan', 'route' => 'examinations.index', 'permission' => 'examinations.view', 'icon' => 'stethoscope', 'patterns' => ['examinations.*']],
                    ['label' => 'Rekam Medis', 'route' => 'medical-records.index', 'permission' => 'medical-records.view', 'icon' => 'file-text', 'patterns' => ['medical-records.*']],
                    ['label' => 'Master Shift', 'route' => 'shifts.index', 'permission' => 'shifts.view', 'icon' => 'calendar', 'patterns' => ['shifts.*']],
                    ['label' => 'Absensi', 'route' => 'attendance.index', 'permission' => 'attendance.view', 'icon' => 'activity', 'patterns' => ['attendance.*']],
                ],
            ],
            [
                'key' => 'finance',
                'label' => 'Keuangan',
                'icon' => 'cash',
                'items' => [
                    ['label' => 'Kas', 'route' => 'cash.index', 'permission' => 'cash.view', 'icon' => 'cash', 'patterns' => ['cash.*']],
                    ['label' => 'Pencatatan Keuangan', 'route' => 'financial-records.index', 'permission' => 'financial-records.view', 'icon' => 'activity', 'patterns' => ['financial-records.*']],
                    ['label' => 'Hutang Supplier', 'route' => 'supplier-debts.index', 'permission' => 'supplier-debts.view', 'icon' => 'receipt', 'patterns' => ['supplier-debts.*']],
                    ['label' => 'Credit Note Supplier', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'receipt', 'patterns' => ['credit-notes.*']],
                    ['label' => 'Piutang Pasien', 'route' => 'patient-receivables.index', 'permission' => 'patient-receivables.view', 'icon' => 'receipt', 'patterns' => ['patient-receivables.*']],
                ],
            ],
            [
                'key' => 'insight',
                'label' => 'Laporan',
                'icon' => 'analytics',
                'items' => [
                    ['label' => 'Analitik', 'route' => 'analytics.index', 'permission' => 'analytics.view', 'icon' => 'analytics', 'patterns' => ['analytics.*']],
                    ['label' => 'Document Registry', 'route' => 'documents.index', 'permission' => 'documents.view', 'icon' => 'file-text', 'patterns' => ['documents.*']],
                    ['label' => 'Document Templates', 'route' => 'document-templates.index', 'permission' => 'documents.view', 'icon' => 'file-text', 'patterns' => ['document-templates.*']],
                    ['label' => 'Master Signature', 'route' => 'document-signatures.index', 'permission' => 'documents.view', 'icon' => 'badge', 'patterns' => ['document-signatures.*']],
                    ['label' => 'Supplier Statement', 'route' => 'supplier-account-statements.index', 'permission' => 'reports.view', 'icon' => 'receipt', 'patterns' => ['supplier-account-statements.*']],
                    ['label' => 'Laporan', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'file-text', 'patterns' => ['reports.*']],
                    ['label' => 'Import Export', 'route' => 'import-export.index', 'permission' => 'import-export.view', 'icon' => 'archive', 'patterns' => ['import-export.*']],
                ],
            ],
            [
                'key' => 'settings',
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Role', 'route' => 'roles.index', 'permission' => 'roles.view', 'icon' => 'shield', 'patterns' => ['roles.*']],
                    ['label' => 'Permission', 'route' => 'permissions.index', 'permission' => 'permissions.view', 'icon' => 'shield', 'patterns' => ['permissions.*']],
                    ['label' => 'System Setting', 'route' => 'settings.index', 'permission' => 'settings.view', 'icon' => 'settings', 'patterns' => ['settings.*']],
                    ['label' => 'Customer Type', 'route' => 'customer-types.index', 'permission' => 'settings.view', 'icon' => 'users', 'patterns' => ['customer-types.*']],
                    ['label' => 'Audit Trail', 'route' => 'audit-trails.index', 'permission' => 'audit-trails.view', 'icon' => 'activity', 'patterns' => ['audit-trails.*']],
                ],
            ],
        ];

        $visibleGroups = collect($navigationGroups)->map(function (array $group) use ($routeExists, $canOpen) {
            $group['items'] = collect($group['items'])
                ->filter(fn (array $item): bool => $routeExists($item['route']) && $canOpen($item['permission']))
                ->values()
                ->all();

            return $group;
        })->filter(fn (array $group): bool => count($group['items']) > 0)->values();

        $visibleNavItems = $visibleGroups
            ->flatMap(fn (array $group) => collect($group['items'])->map(fn (array $item) => [
                'group' => $group['label'],
                'label' => $item['label'],
                'url' => route($item['route']),
            ]))
            ->values();

        $quickActions = $visibleNavItems
            ->filter(fn (array $item): bool => in_array($item['label'], ['Penjualan', 'Antrian', 'Pasien', 'Pembelian', 'Kas'], true))
            ->take(5)
            ->values();

        $breadcrumb = trim($__env->yieldContent('breadcrumb', 'Dashboard'));
        $breadcrumbParts = collect(explode('/', $breadcrumb))->map(fn (string $part): string => trim($part))->filter()->values();
    @endphp

    <script>
        window.App = {
            ...(window.App || {}),
            csrfToken: @json(csrf_token()),
            navItems: @json($visibleNavItems),
            formatting: {
                ...((window.App && window.App.formatting) || {}),
                ...@json(formatter()->javascriptConfig()),
            },
            flash: {
                status: @json(session('status')),
                errors: @json($errors->all()),
            },
        };
    </script>

    <div data-sidebar-backdrop class="app-mobile-backdrop"></div>

    <div class="app-shell {{ $isCashierPos ? 'app-pos-shell' : '' }} lg:grid {{ $isCashierPos ? 'lg:grid-cols-[minmax(0,1fr)]' : 'lg:grid-cols-[292px_minmax(0,1fr)]' }}">
        @unless ($isCashierPos)
        <aside data-sidebar class="app-sidebar app-mobile-sidebar flex h-screen flex-col lg:sticky lg:top-0">
            <div class="flex h-20 items-center justify-between gap-3 border-b border-slate-200 px-5">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                    <span class="app-brand-mark">AK</span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-extrabold tracking-tight text-white">{{ config('app.name', 'Apotek Klinik') }}</span>
                        <span class="block text-xs font-semibold text-slate-400">Multi Cabang Enterprise</span>
                    </span>
                </a>

                <button type="button" data-sidebar-close class="app-icon-button lg:hidden" aria-label="Tutup menu">
                    <x-ui.icon name="chevron-down" class="size-4 rotate-90" />
                </button>
            </div>

            <div class="border-b border-slate-200 px-4 py-3">
                <div class="app-sidebar-context rounded-2xl border p-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-emerald-300">Cabang Aktif</p>
                    <p class="mt-1 truncate text-sm font-extrabold text-white">{{ $currentBranch?->name ?? 'Semua Cabang' }}</p>
                    <p class="mt-1 text-xs font-semibold text-slate-400">{{ $currentBranch?->code ?? 'Global access' }}</p>
                </div>
            </div>

            <nav class="app-nav-scroll flex-1 overflow-y-auto px-3 py-4">
                @foreach ($visibleGroups as $group)
                    @php
                        $groupActive = collect($group['items'])->contains(fn (array $item): bool => collect($item['patterns'])->contains(fn (string $pattern): bool => request()->routeIs($pattern)));
                    @endphp

                    <div class="app-nav-group {{ $groupActive ? '' : 'is-collapsed' }}" data-nav-group data-nav-group-key="{{ $group['key'] }}">
                        <button type="button" class="app-nav-group-button" data-nav-group-toggle aria-expanded="{{ $groupActive ? 'true' : 'false' }}">
                            <span class="flex items-center gap-2">
                                <x-ui.icon :name="$group['icon']" class="size-4" />
                                {{ $group['label'] }}
                            </span>
                            <x-ui.icon name="chevron-down" class="size-3.5" />
                        </button>

                        <div class="app-nav-group-items">
                            @foreach ($group['items'] as $item)
                                @php
                                    $isActive = collect($item['patterns'])->contains(fn (string $pattern): bool => request()->routeIs($pattern));
                                @endphp

                                <a
                                    href="{{ route($item['route']) }}"
                                    class="app-sidebar-link {{ $isActive ? 'is-active' : '' }}"
                                    title="{{ $item['label'] }}"
                                    data-nav-label="{{ $item['label'] }}"
                                >
                                    <span class="app-sidebar-icon">
                                        <x-ui.icon :name="$item['icon']" class="size-4" />
                                    </span>
                                    <span class="truncate">{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="border-t border-slate-200 p-4">
                <div class="app-sidebar-user flex items-center gap-3 rounded-2xl border p-3 shadow-sm">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-500 text-sm font-extrabold text-white">
                        {{ str($user?->name ?? 'U')->substr(0, 1)->upper() }}
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-bold text-white">{{ $user?->name }}</p>
                        <p class="truncate text-xs font-medium text-slate-400">{{ $user?->email }}</p>
                    </div>
                </div>
            </div>
        </aside>
        @endunless

        <div class="min-w-0">
            <header class="app-topbar sticky top-0 z-40">
                <div class="flex {{ $isCashierPos ? 'min-h-14' : 'min-h-20' }} items-center justify-between gap-4 px-4 py-3 sm:px-6 xl:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        @unless ($isCashierPos)
                        <button type="button" data-sidebar-toggle class="app-icon-button lg:hidden" aria-label="Buka menu">
                            <x-ui.icon name="menu" class="size-5" />
                        </button>
                        @endunless

                        <div class="min-w-0">
                            @unless ($isCashierPos)
                            <nav class="flex flex-wrap items-center gap-1 text-xs font-bold text-slate-500" aria-label="Breadcrumb">
                                @forelse ($breadcrumbParts as $part)
                                    @if (! $loop->first)
                                        <span class="text-slate-300">/</span>
                                    @endif
                                    <span class="{{ $loop->last ? 'text-emerald-700' : '' }}">{{ $part }}</span>
                                @empty
                                    <span class="text-emerald-700">Dashboard</span>
                                @endforelse
                            </nav>
                            @endunless
                            <h1 class="mt-1 truncate text-xl font-extrabold tracking-tight text-slate-950">@yield('page-title', 'Dashboard')</h1>
                        </div>
                    </div>

                    @unless ($isCashierPos)
                    <div class="hidden flex-1 justify-center lg:flex">
                        <div class="app-global-search">
                            <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                            <input data-global-search type="search" placeholder="Cari menu, modul, laporan..." autocomplete="off">
                            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-400 shadow-sm">Ctrl K</span>
                            <div data-global-search-panel class="app-search-panel"></div>
                        </div>
                    </div>
                    @endunless

                    <div class="flex items-center gap-2">
                        <div class="{{ $isCashierPos ? 'flex' : 'hidden xl:flex' }} items-center gap-2">
                            <span class="app-header-pill">
                                <x-ui.icon name="building" class="size-4 text-emerald-600" />
                                {{ $currentBranch?->code ?? 'Global' }}
                            </span>
                            <span class="app-header-pill">
                                <x-ui.icon name="calendar" class="size-4 text-blue-600" />
                                Shift siap
                            </span>
                            <span class="app-header-pill">
                                <x-ui.icon name="activity" class="size-4 text-amber-600" />
                                <span data-current-time>{{ datetime_id(now()) }}</span>
                            </span>
                        </div>

                        <button type="button" class="app-icon-button" title="Notifikasi">
                            <x-ui.icon name="bell" class="size-4.5" />
                        </button>

                        @unless ($isCashierPos)
                        <details class="relative">
                            <summary class="app-icon-button cursor-pointer list-none" title="Aksi cepat">
                                <x-ui.icon name="plus" class="size-4.5" />
                            </summary>
                            <div class="absolute right-0 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                                <p class="px-3 py-2 text-xs font-extrabold uppercase tracking-wide text-slate-400">Aksi Cepat</p>
                                @forelse ($quickActions as $action)
                                    <a href="{{ $action['url'] }}" class="flex items-center justify-between rounded-xl px-3 py-2 text-sm font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                                        <span>{{ $action['label'] }}</span>
                                        <span class="text-xs text-slate-400">{{ $action['group'] }}</span>
                                    </a>
                                @empty
                                    <p class="px-3 py-2 text-sm text-slate-500">Belum ada akses aksi cepat.</p>
                                @endforelse
                            </div>
                        </details>
                        @endunless

                        <details class="relative">
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-2xl border border-slate-200 bg-white p-1.5 pr-3 shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50">
                                <span class="flex size-9 items-center justify-center rounded-xl bg-slate-100 text-sm font-extrabold text-slate-700">
                                    {{ str($user?->name ?? 'U')->substr(0, 1)->upper() }}
                                </span>
                                <span class="hidden min-w-0 text-left sm:block">
                                    <span class="block max-w-32 truncate text-sm font-bold text-slate-950">{{ $user?->name }}</span>
                                    <span class="block max-w-32 truncate text-xs font-medium text-slate-500">{{ $user?->email }}</span>
                                </span>
                            </summary>
                            <div class="absolute right-0 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                                <div class="border-b border-slate-100 px-3 py-3">
                                    <p class="text-sm font-extrabold text-slate-950">{{ $user?->name }}</p>
                                    <p class="mt-1 truncate text-xs font-medium text-slate-500">{{ $user?->email }}</p>
                                </div>
                                <form method="POST" action="{{ route('logout') }}" data-logout-form class="p-2">
                                    @csrf
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-bold text-rose-600 transition hover:bg-rose-50">
                                        <x-ui.icon name="log-out" class="size-4" />
                                        Logout
                                    </button>
                                </form>
                            </div>
                        </details>
                    </div>
                </div>

                @unless ($isCashierPos)
                <div class="border-t border-slate-100 px-4 py-3 lg:hidden">
                    <div class="app-global-search">
                        <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                        <input data-global-search type="search" placeholder="Cari menu..." autocomplete="off" class="w-full">
                        <div data-global-search-panel class="app-search-panel"></div>
                    </div>
                </div>
                @endunless
            </header>

            <main id="app-content" class="{{ $isSalesPage ? 'p-0' : 'px-4 py-6 sm:px-6 xl:px-8' }}" tabindex="-1">
                @yield('content')
            </main>
        </div>
    </div>

    <script src="{{ asset('js/modules/auth.js') }}"></script>
    @stack('scripts')
</body>
</html>
