<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Apotek Klinik') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-50 font-sans text-gray-900 antialiased">
    <script>
        window.App = {
            csrfToken: @json(csrf_token()),
            flash: {
                status: @json(session('status')),
                errors: @json($errors->all()),
            },
        };
    </script>

    <div class="min-h-screen lg:grid lg:grid-cols-[260px_minmax(0,1fr)]">
        <aside class="hidden border-r border-gray-200 bg-white lg:block">
            <div class="flex h-16 items-center gap-3 border-b border-gray-200 px-5">
                <div class="flex size-10 items-center justify-center rounded bg-blue-600 text-sm font-bold text-white">
                    AK
                </div>
                <div>
                    <p class="text-sm font-semibold">{{ config('app.name', 'Apotek Klinik') }}</p>
                    <p class="text-xs text-gray-500">Multi Cabang</p>
                </div>
            </div>

            <nav class="space-y-1 px-3 py-4">
                <a href="{{ route('dashboard') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-blue-700 {{ request()->routeIs('dashboard') ? 'bg-blue-50' : 'hover:bg-gray-50' }}">
                    Dashboard
                </a>
                @can('permission', 'branches.view')
                    <a href="{{ route('branches.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('branches.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Cabang
                    </a>
                @endcan
                @can('permission', 'users.view')
                    <a href="{{ route('users.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('users.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        User
                    </a>
                @endcan
                @can('permission', 'doctors.view')
                    <a href="{{ route('doctors.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('doctors.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Dokter
                    </a>
                @endcan
                @can('permission', 'pharmacists.view')
                    <a href="{{ route('pharmacists.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('pharmacists.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Apoteker
                    </a>
                @endcan
                @can('permission', 'suppliers.view')
                    <a href="{{ route('suppliers.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('suppliers.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Supplier
                    </a>
                @endcan
                @can('permission', 'medicines.view')
                    <a href="{{ route('medicines.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('medicines.*') || request()->routeIs('medicine-supports.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Obat
                    </a>
                @endcan
                @can('permission', 'stocks.view')
                    <a href="{{ route('stocks.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('stocks.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Stok
                    </a>
                @endcan
                @can('permission', 'purchases.view')
                    <a href="{{ route('purchases.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('purchases.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Pembelian
                    </a>
                @endcan
                @can('permission', 'prescriptions.view')
                    <a href="{{ route('prescriptions.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('prescriptions.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Resep
                    </a>
                @endcan
                @can('permission', 'sales.view')
                    <a href="{{ route('sales.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('sales.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Penjualan
                    </a>
                @endcan
                @can('permission', 'returns.view')
                    <a href="{{ route('returns.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('returns.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Retur
                    </a>
                @endcan
                @can('permission', 'shifts.view')
                    <a href="{{ route('shifts.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('shifts.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Shift
                    </a>
                @endcan
                @can('permission', 'cash.view')
                    <a href="{{ route('cash.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('cash.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Kas
                    </a>
                @endcan
                @can('permission', 'attendance.view')
                    <a href="{{ route('attendance.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('attendance.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Absensi
                    </a>
                @endcan
                @can('permission', 'analytics.view')
                    <a href="{{ route('analytics.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('analytics.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Analitik
                    </a>
                @endcan
                @can('permission', 'reports.view')
                    <a href="{{ route('reports.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('reports.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Laporan
                    </a>
                @endcan
                @can('permission', 'audit-trails.view')
                    <a href="{{ route('audit-trails.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('audit-trails.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Audit Trail
                    </a>
                @endcan
                @can('permission', 'import-export.view')
                    <a href="{{ route('import-export.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('import-export.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Import Export
                    </a>
                @endcan
                @can('permission', 'patients.view')
                    <a href="{{ route('patients.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('patients.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Pasien
                    </a>
                @endcan
                @can('permission', 'queues.view')
                    <a href="{{ route('queues.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('queues.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Antrian
                    </a>
                @endcan
                @can('permission', 'examinations.view')
                    <a href="{{ route('examinations.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('examinations.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Pemeriksaan
                    </a>
                @endcan
                @can('permission', 'medical-records.view')
                    <a href="{{ route('medical-records.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('medical-records.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Rekam Medis
                    </a>
                @endcan
                @can('permission', 'roles.view')
                    <a href="{{ route('roles.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('roles.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Role
                    </a>
                @endcan
                @can('permission', 'permissions.view')
                    <a href="{{ route('permissions.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('permissions.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Permission
                    </a>
                @endcan
                @can('permission', 'settings.view')
                    <a href="{{ route('settings.index') }}" class="flex items-center rounded px-3 py-2 text-sm font-medium text-gray-700 {{ request()->routeIs('settings.*') ? 'bg-blue-50 text-blue-700' : 'hover:bg-gray-50' }}">
                        Pengaturan
                    </a>
                @endcan
            </nav>
        </aside>

        <div class="min-w-0">
            <header class="sticky top-0 z-20 border-b border-gray-200 bg-white">
                <div class="flex h-16 items-center justify-between px-4 sm:px-6">
                    <div>
                        <p class="text-xs font-medium text-gray-500">@yield('breadcrumb', 'Dashboard')</p>
                        <h1 class="text-lg font-semibold text-gray-900">@yield('page-title', 'Dashboard')</h1>
                    </div>

                    <div class="flex items-center gap-3">
                        <div class="hidden text-right sm:block">
                            <p class="text-sm font-medium">{{ auth()->user()->name }}</p>
                            <p class="text-xs text-gray-500">{{ auth()->user()->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}" data-logout-form>
                            @csrf
                            <button type="submit" class="rounded border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                                Logout
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main class="px-4 py-6 sm:px-6">
                <nav class="mb-4 flex gap-2 overflow-x-auto lg:hidden">
                    <a href="{{ route('dashboard') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('dashboard') ? 'text-blue-700' : 'text-gray-700' }}">
                        Dashboard
                    </a>
                    @can('permission', 'branches.view')
                        <a href="{{ route('branches.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('branches.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Cabang
                        </a>
                    @endcan
                    @can('permission', 'users.view')
                        <a href="{{ route('users.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('users.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            User
                        </a>
                    @endcan
                    @can('permission', 'doctors.view')
                        <a href="{{ route('doctors.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('doctors.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Dokter
                        </a>
                    @endcan
                    @can('permission', 'pharmacists.view')
                        <a href="{{ route('pharmacists.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('pharmacists.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Apoteker
                        </a>
                    @endcan
                    @can('permission', 'suppliers.view')
                        <a href="{{ route('suppliers.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('suppliers.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Supplier
                        </a>
                    @endcan
                    @can('permission', 'medicines.view')
                        <a href="{{ route('medicines.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('medicines.*') || request()->routeIs('medicine-supports.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Obat
                        </a>
                    @endcan
                    @can('permission', 'stocks.view')
                        <a href="{{ route('stocks.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('stocks.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Stok
                        </a>
                    @endcan
                    @can('permission', 'purchases.view')
                        <a href="{{ route('purchases.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('purchases.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Pembelian
                        </a>
                    @endcan
                    @can('permission', 'prescriptions.view')
                        <a href="{{ route('prescriptions.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('prescriptions.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Resep
                        </a>
                    @endcan
                    @can('permission', 'sales.view')
                        <a href="{{ route('sales.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('sales.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Penjualan
                        </a>
                    @endcan
                    @can('permission', 'returns.view')
                        <a href="{{ route('returns.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('returns.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Retur
                        </a>
                    @endcan
                    @can('permission', 'shifts.view')
                        <a href="{{ route('shifts.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('shifts.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Shift
                        </a>
                    @endcan
                    @can('permission', 'cash.view')
                        <a href="{{ route('cash.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('cash.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Kas
                        </a>
                    @endcan
                    @can('permission', 'attendance.view')
                        <a href="{{ route('attendance.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('attendance.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Absensi
                        </a>
                    @endcan
                    @can('permission', 'analytics.view')
                        <a href="{{ route('analytics.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('analytics.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Analitik
                        </a>
                    @endcan
                    @can('permission', 'reports.view')
                        <a href="{{ route('reports.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('reports.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Laporan
                        </a>
                    @endcan
                    @can('permission', 'audit-trails.view')
                        <a href="{{ route('audit-trails.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('audit-trails.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Audit Trail
                        </a>
                    @endcan
                    @can('permission', 'import-export.view')
                        <a href="{{ route('import-export.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('import-export.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Import Export
                        </a>
                    @endcan
                    @can('permission', 'patients.view')
                        <a href="{{ route('patients.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('patients.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Pasien
                        </a>
                    @endcan
                    @can('permission', 'queues.view')
                        <a href="{{ route('queues.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('queues.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Antrian
                        </a>
                    @endcan
                    @can('permission', 'examinations.view')
                        <a href="{{ route('examinations.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('examinations.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Pemeriksaan
                        </a>
                    @endcan
                    @can('permission', 'medical-records.view')
                        <a href="{{ route('medical-records.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('medical-records.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Rekam Medis
                        </a>
                    @endcan
                    @can('permission', 'roles.view')
                        <a href="{{ route('roles.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('roles.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Role
                        </a>
                    @endcan
                    @can('permission', 'permissions.view')
                        <a href="{{ route('permissions.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('permissions.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Permission
                        </a>
                    @endcan
                    @can('permission', 'settings.view')
                        <a href="{{ route('settings.index') }}" class="rounded border border-gray-200 bg-white px-3 py-2 text-sm font-medium {{ request()->routeIs('settings.*') ? 'text-blue-700' : 'text-gray-700' }}">
                            Pengaturan
                        </a>
                    @endcan
                </nav>

                @yield('content')
            </main>
        </div>
    </div>

    <script src="{{ asset('js/modules/auth.js') }}"></script>
    @stack('scripts')
</body>
</html>
