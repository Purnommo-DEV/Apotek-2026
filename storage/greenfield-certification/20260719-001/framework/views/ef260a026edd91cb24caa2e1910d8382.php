<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">

    <title><?php echo $__env->yieldContent('page-title', 'Dashboard'); ?> - <?php echo e(config('app.name', 'Apotek Klinik')); ?></title>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
</head>
<body class="min-h-screen font-sans antialiased">
    <div data-app-progress class="app-progress" role="progressbar" aria-label="Memproses permintaan" aria-hidden="true"><span></span></div>
    <a href="#app-content" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[80] focus:rounded-xl focus:bg-emerald-600 focus:px-4 focus:py-2 focus:text-sm focus:font-extrabold focus:text-white">
        Lewati ke konten
    </a>
    <?php
        $user = auth()->user();
        $isSalesPage = request()->routeIs('sales.index');
        $isPosMode = $isSalesPage;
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
        $notificationItems = collect([
            session('status') ? ['type' => 'success', 'title' => 'Berhasil', 'message' => session('status')] : null,
            session('success') ? ['type' => 'success', 'title' => 'Berhasil', 'message' => session('success')] : null,
            session('warning') ? ['type' => 'warning', 'title' => 'Perhatian', 'message' => session('warning')] : null,
            session('info') ? ['type' => 'info', 'title' => 'Informasi', 'message' => session('info')] : null,
            session('error') ? ['type' => 'error', 'title' => 'Terjadi Kendala', 'message' => session('error')] : null,
        ])->filter()->merge(
            collect($errors->all())->take(3)->map(fn (string $message): array => ['type' => 'error', 'title' => 'Periksa Data', 'message' => $message])
        )->merge($operationalNotifications ?? collect())->values();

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
                    ['label' => 'Pengguna', 'route' => 'users.index', 'permission' => 'users.view', 'icon' => 'users', 'patterns' => ['users.*']],
                    ['label' => 'Dokter', 'route' => 'doctors.index', 'permission' => 'doctors.view', 'icon' => 'stethoscope', 'patterns' => ['doctors.*']],
                    ['label' => 'Apoteker', 'route' => 'pharmacists.index', 'permission' => 'pharmacists.view', 'icon' => 'badge', 'patterns' => ['pharmacists.*']],
                    ['label' => 'Supplier', 'route' => 'suppliers.index', 'permission' => 'suppliers.view', 'icon' => 'truck', 'patterns' => ['suppliers.*']],
                    ['label' => 'Surat Pengadaan', 'route' => 'procurement-letters.index', 'permission' => 'procurement-letters.view', 'icon' => 'file-text', 'patterns' => ['procurement-letters.*']],
                    ['label' => 'Alasan Retur', 'route' => 'return-reasons.index', 'permission' => 'return-reasons.view', 'icon' => 'repeat', 'patterns' => ['return-reasons.*']],
                    ['label' => 'Pasien', 'route' => 'patients.index', 'permission' => 'patients.view', 'icon' => 'users', 'patterns' => ['patients.*']],
                    ['label' => 'Master Produk', 'route' => 'products.index', 'permission' => 'medicines.view', 'icon' => 'pill', 'patterns' => ['products.*', 'product-supports.*', 'medicines.*', 'medicine-supports.*']],
                    ['label' => 'Keanggotaan Pasien', 'route' => 'memberships.index', 'permission' => 'memberships.view', 'icon' => 'badge', 'patterns' => ['memberships.*']],
                    ['label' => 'Poin Loyalitas', 'route' => 'loyalty-points.index', 'permission' => 'loyalty-points.view', 'icon' => 'activity', 'patterns' => ['loyalty-points.*']],
                    ['label' => 'Promo', 'route' => 'promotions.index', 'permission' => 'promotions.view', 'icon' => 'badge-percent', 'patterns' => ['promotions.*']],
                ],
            ],
            [
                'key' => 'procurement',
                'label' => 'Pembelian',
                'icon' => 'shopping-cart',
                'items' => [
                    ['label' => 'Dashboard Pengadaan', 'route' => 'procurement-dashboard.index', 'permission' => 'dashboard.view', 'icon' => 'analytics', 'patterns' => ['procurement-dashboard.*']],
                    ['label' => 'Permintaan Pembelian', 'route' => 'purchase-requests.index', 'permission' => 'purchase-requests.view', 'icon' => 'file-text', 'patterns' => ['purchase-requests.*']],
                    ['label' => 'Pesanan Pembelian (PO)', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart', 'patterns' => ['purchases.*'], 'exclude_query' => ['workspace' => 'receiving']],
                    ['label' => 'Penerimaan Barang', 'route' => 'purchases.index', 'params' => ['workspace' => 'receiving'], 'permission' => 'purchases.view', 'icon' => 'package', 'patterns' => ['purchases.index']],
                    ['label' => 'Faktur Supplier', 'route' => 'supplier-invoices.index', 'permission' => 'supplier-invoices.view', 'icon' => 'receipt', 'patterns' => ['supplier-invoices.*']],
                    ['label' => 'Pembayaran Supplier', 'route' => 'supplier-payments.index', 'permission' => 'supplier-payments.view', 'icon' => 'cash', 'patterns' => ['supplier-payments.*']],
                    ['label' => 'Retur Supplier', 'route' => 'returns.index', 'params' => ['type' => 'purchase'], 'permission' => 'returns.view', 'icon' => 'repeat', 'patterns' => ['returns.index']],
                    ['label' => 'Nota Kredit Supplier', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'receipt', 'patterns' => ['credit-notes.*']],
                    ['label' => 'Rekonsiliasi Pengadaan', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'activity', 'patterns' => []],
                    ['label' => 'Laporan Pembelian', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'file-text', 'patterns' => []],
                ],
            ],
            [
                'key' => 'pharmacy',
                'label' => 'Farmasi',
                'icon' => 'pill',
                'items' => [
                    ['label' => 'Penjualan', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt', 'patterns' => ['sales.*']],
                    ['label' => 'Persetujuan', 'route' => 'approvals.index', 'permission' => 'stocks.approve|sales.approve|returns.approve|purchase-requests.approve', 'icon' => 'shield', 'patterns' => ['approvals.*']],
                    ['label' => 'Resep', 'route' => 'prescriptions.index', 'permission' => 'prescriptions.view', 'icon' => 'file-text', 'patterns' => ['prescriptions.*']],
                    ['label' => 'Persediaan', 'route' => 'stocks.index', 'permission' => 'stocks.view', 'icon' => 'package', 'patterns' => ['stocks.*']],
                    ['label' => 'Monitoring Kedaluwarsa', 'route' => 'expired-products.index', 'permission' => 'stocks.view', 'icon' => 'activity', 'patterns' => ['expired-products.*']],
                    ['label' => 'Saldo Awal Stok', 'route' => 'opening-stocks.index', 'permission' => 'stocks.view', 'icon' => 'archive', 'patterns' => ['opening-stocks.*']],
                    ['label' => 'Gudang', 'route' => 'warehouses.index', 'permission' => 'warehouses.view', 'icon' => 'boxes', 'patterns' => ['warehouses.*']],
                    ['label' => 'Transfer Gudang', 'route' => 'warehouse-transfers.index', 'permission' => 'warehouse-transfers.view', 'icon' => 'repeat', 'patterns' => ['warehouse-transfers.*']],
                    ['label' => 'Retur', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat', 'patterns' => ['returns.*'], 'exclude_query' => ['type' => 'purchase']],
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
                    ['label' => 'Nota Kredit Supplier', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'receipt', 'patterns' => ['credit-notes.*']],
                    ['label' => 'Piutang Pasien', 'route' => 'patient-receivables.index', 'permission' => 'patient-receivables.view', 'icon' => 'receipt', 'patterns' => ['patient-receivables.*']],
                ],
            ],
            [
                'key' => 'insight',
                'label' => 'Laporan',
                'icon' => 'analytics',
                'items' => [
                    ['label' => 'Analitik', 'route' => 'analytics.index', 'permission' => 'analytics.view', 'icon' => 'analytics', 'patterns' => ['analytics.*']],
                    ['label' => 'Registri Dokumen', 'route' => 'documents.index', 'permission' => 'documents.view', 'icon' => 'file-text', 'patterns' => ['documents.*']],
                    ['label' => 'Template Dokumen', 'route' => 'document-templates.index', 'permission' => 'documents.view', 'icon' => 'file-text', 'patterns' => ['document-templates.*']],
                    ['label' => 'Master Tanda Tangan', 'route' => 'document-signatures.index', 'permission' => 'documents.view', 'icon' => 'badge', 'patterns' => ['document-signatures.*']],
                    ['label' => 'Rekening Koran Supplier', 'route' => 'supplier-account-statements.index', 'permission' => 'reports.view', 'icon' => 'receipt', 'patterns' => ['supplier-account-statements.*']],
                    ['label' => 'Laporan', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'file-text', 'patterns' => ['reports.*']],
                    ['label' => 'Impor & Ekspor', 'route' => 'import-export.index', 'permission' => 'import-export.view', 'icon' => 'archive', 'patterns' => ['import-export.*']],
                ],
            ],
            [
                'key' => 'settings',
                'label' => 'Pengaturan',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Peran', 'route' => 'roles.index', 'permission' => 'roles.view', 'icon' => 'shield', 'patterns' => ['roles.*']],
                    ['label' => 'Hak Akses', 'route' => 'permissions.index', 'permission' => 'permissions.view', 'icon' => 'shield', 'patterns' => ['permissions.*']],
                    ['label' => 'Pengaturan Sistem', 'route' => 'settings.index', 'permission' => 'settings.view', 'icon' => 'settings', 'patterns' => ['settings.*']],
                    ['label' => 'Jenis Pelanggan', 'route' => 'customer-types.index', 'permission' => 'settings.view', 'icon' => 'users', 'patterns' => ['customer-types.*']],
                    ['label' => 'Jejak Audit', 'route' => 'audit-trails.index', 'permission' => 'audit-trails.view', 'icon' => 'activity', 'patterns' => ['audit-trails.*']],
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

        $navItemIsActive = function (array $item): bool {
            $matchesRoute = collect($item['patterns'] ?? [])
                ->contains(fn (string $pattern): bool => request()->routeIs($pattern));

            if (! $matchesRoute) {
                return false;
            }

            $matchesRequiredQuery = collect($item['params'] ?? [])
                ->every(fn (mixed $value, string $key): bool => request()->query($key) === (string) $value);
            $matchesExcludedQuery = collect($item['exclude_query'] ?? [])
                ->contains(fn (mixed $value, string $key): bool => request()->query($key) === (string) $value);

            return $matchesRequiredQuery && ! $matchesExcludedQuery;
        };

        $visibleNavItems = $visibleGroups
            ->flatMap(fn (array $group) => collect($group['items'])->map(fn (array $item) => [
                'group' => $group['label'],
                'label' => $item['label'],
                'url' => route($item['route'], $item['params'] ?? []),
            ]))
            ->values();

        $quickActions = $visibleNavItems
            ->filter(fn (array $item): bool => in_array($item['label'], ['Penjualan', 'Antrian', 'Pasien', 'Pesanan Pembelian (PO)', 'Kas'], true))
            ->take(5)
            ->values();

        $breadcrumb = trim($__env->yieldContent('breadcrumb', 'Dashboard'));
        $breadcrumbParts = collect(explode('/', $breadcrumb))->map(fn (string $part): string => trim($part))->filter()->values();
        $currentRouteName = \Illuminate\Support\Facades\Route::currentRouteName() ?: 'default';
        $pageMetaDefinitions = [
            'dashboard' => [
                'description' => 'Pintu masuk cepat untuk memantau pekerjaan utama apotek dan klinik.',
                'purpose' => 'Gunakan dashboard untuk memilih pekerjaan yang ingin diselesaikan hari ini.',
                'steps' => ['Pilih shortcut sesuai pekerjaan.', 'Periksa konteks cabang dan waktu.', 'Buka analitik atau laporan untuk tinjauan manajemen.'],
                'tip' => 'Mulai dari shortcut yang paling sering digunakan agar pekerjaan lebih cepat selesai.',
                'note' => 'Menu yang terlihat mengikuti hak akses pengguna.',
                'links' => [],
            ],
            'sales.index' => [
                'description' => 'Catat transaksi penjualan, pembayaran, dan cetak struk dalam satu alur.',
                'purpose' => 'Gunakan halaman ini untuk melayani transaksi kasir dengan cepat dan akurat.',
                'steps' => ['Pastikan kas hari ini sudah dibuka.', 'Scan atau cari produk.', 'Review pembayaran lalu simpan transaksi.'],
                'tip' => 'Gunakan barcode untuk mempercepat pencarian produk.',
                'note' => 'Data produk, harga, pajak, dan stok mengikuti Master Produk serta System Setting.',
                'links' => [
                    ['label' => 'Buka Kas', 'route' => 'cash.index', 'permission' => 'cash.view', 'icon' => 'cash'],
                    ['label' => 'Buka Master Produk', 'route' => 'products.index', 'permission' => 'medicines.view', 'icon' => 'pill'],
                ],
            ],
            'procurement-dashboard.index' => [
                'description' => 'Pantau kondisi pengadaan dari Permintaan Pembelian sampai Nota Kredit dalam satu pusat kendali hanya baca.',
                'purpose' => 'Gunakan indikator periode, status, aging, supplier, produk, dan stok untuk menentukan prioritas operasional.',
                'steps' => ['Pilih cabang dan periode.', 'Tinjau KPI, alur proses, serta tren.', 'Buka modul terkait melalui Akses Cepat untuk tindak lanjut.'],
                'tip' => 'Prioritaskan faktur lewat jatuh tempo, Permintaan Pembelian yang disetujui, retur menunggu Nota Kredit, dan produk yang habis.',
                'note' => 'Dashboard hanya membaca data transaksi yang ada dan tidak mengubah alur kerja atau pencatatan keuangan.',
                'information' => 'Informasi Cerdas dan Rekomendasi Sistem memakai aturan deterministik dari data yang ada, tanpa AI.',
                'links' => [
                    ['label' => 'Buka Laporan Pembelian', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'file-text'],
                    ['label' => 'Buka Rekonsiliasi Pengadaan', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'activity'],
                ],
            ],
            'purchase-requests.index' => [
                'description' => 'Catat kebutuhan produk internal sebelum supplier dan ketentuan transaksi ditentukan pada Purchase Order.',
                'purpose' => 'Gunakan halaman ini untuk menyusun, mengajukan, dan memantau Permintaan Pembelian.',
                'steps' => ['Pilih cabang dan gudang tujuan.', 'Tambahkan produk serta jumlah yang dibutuhkan.', 'Periksa ringkasan lalu simpan atau submit untuk approval.'],
                'tip' => 'Periksa informasi stok, penjualan, PO aktif, dan lead time pada setiap produk.',
                'note' => 'Permintaan Pembelian tidak mengubah stok, keuangan, supplier, harga transaksi, pajak, atau diskon.',
                'information' => 'Nilai estimasi hanya memakai referensi harga beli terakhir dan tidak menjadi nilai Purchase Order.',
                'links' => [
                    ['label' => 'Buka Purchase Order', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart'],
                    ['label' => 'Buka Approval', 'route' => 'approvals.index', 'permission' => 'purchase-requests.approve', 'icon' => 'shield'],
                ],
            ],
            'purchases.index' => [
                'description' => 'Kelola pembelian supplier, penerimaan barang, pembayaran, dan dokumen pendukung.',
                'purpose' => 'Buat pembelian dengan data supplier dan item yang mudah ditinjau.',
                'steps' => ['Pilih supplier dan cabang.', 'Isi item, batch, expired, harga, dan pembayaran.', 'Simpan draft atau lanjutkan ke proses berikutnya.'],
                'tip' => 'Gunakan catatan untuk menyimpan instruksi penerimaan atau termin khusus.',
                'note' => 'Supplier dikelola melalui Master > Supplier.',
                'information' => 'Goods Receive mencatat barang yang benar-benar diterima. Outstanding Receive menunjukkan jumlah pesanan yang masih belum diterima dari supplier.',
                'links' => [
                    ['label' => 'Buka Master Supplier', 'route' => 'suppliers.index', 'permission' => 'suppliers.view', 'icon' => 'truck'],
                    ['label' => 'Buka Surat Pengadaan', 'route' => 'procurement-letters.index', 'permission' => 'procurement-letters.view', 'icon' => 'file-text'],
                ],
            ],
            'supplier-invoices.index' => [
                'description' => 'Kelola dokumen tagihan supplier setelah Goods Receiving selesai dicatat.',
                'purpose' => 'Registrasikan Invoice Supplier dan tinjau perbandingan Purchase Order, Goods Receiving, serta invoice.',
                'steps' => ['Pilih Goods Receiving.', 'Isi informasi invoice dan Qty Invoice sesuai dokumen supplier.', 'Tinjau three-way matching lalu simpan, registrasikan, dan verifikasi.'],
                'tip' => 'Peringatan matching hanya informasi dan tidak memblokir registrasi.',
                'note' => 'Modul ini tidak membuat pembayaran, hutang, jurnal, atau pencatatan keuangan.',
                'information' => 'Invoice Supplier adalah tagihan dari supplier dan menjadi dasar proses pembayaran pada BA-PI-002.',
                'links' => [
                    ['label' => 'Buka Purchase Order', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart'],
                    ['label' => 'Buka Credit Note', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'receipt'],
                ],
            ],
            'products.index' => [
                'description' => 'Kelola identitas, klasifikasi, satuan, harga, serta kebijakan stok setiap produk.',
                'purpose' => 'Pastikan data produk mudah dicari dan memiliki satuan serta kebijakan stok yang benar.',
                'steps' => ['Isi identitas dan barcode produk.', 'Pilih klasifikasi serta satuan.', 'Periksa konversi, stok, dan harga sebelum menyimpan.'],
                'tip' => 'Nama produk sebaiknya memuat kekuatan atau ukuran kemasan agar mudah ditemukan di POS.',
                'note' => 'Kategori, golongan, bentuk sediaan, produsen, dan satuan berasal dari master terkait.',
                'information' => 'Satuan dasar adalah satuan terkecil penyimpanan stok. Contoh: satu strip dapat dikonversi menjadi sepuluh tablet sebagai satuan dasar.',
                'links' => [],
            ],
            'credit-notes.index' => [
                'description' => 'Kelola saldo Credit Note supplier yang dapat digunakan untuk mengurangi pembayaran pembelian.',
                'purpose' => 'Pantau saldo awal, saldo tersisa, ledger, penggunaan, dan tanggal expired.',
                'steps' => ['Gunakan filter untuk mempersempit data.', 'Baca Summary hasil filter di bawah tabel.', 'Buka Detail untuk melihat ledger dan riwayat penggunaan.'],
                'tip' => 'Summary selalu mengikuti filter dan kata kunci pencarian tabel yang sedang aktif.',
                'note' => 'Credit Note berasal dari Supplier Return dan saldonya dihitung dari Credit Ledger.',
                'information' => 'Saldo Credit Note dapat digunakan untuk mengurangi hutang supplier pada pembayaran berikutnya. Periksa tanggal kedaluwarsa sebelum menggunakan saldo.',
                'links' => [
                    ['label' => 'Buka Supplier Return', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat'],
                    ['label' => 'Buka Pembelian', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart'],
                ],
            ],
            'returns.index' => [
                'description' => 'Kelola retur supplier dan retur pelanggan sesuai tahapan proses yang berlaku.',
                'purpose' => 'Pantau status retur, persetujuan, pemeriksaan, penyelesaian, dan dokumen.',
                'steps' => ['Pilih jenis retur dan lengkapi data sumber.', 'Ikuti tahapan proses sesuai status.', 'Gunakan Detail untuk melihat riwayat dan dokumen.'],
                'tip' => 'Alasan Retur dikelola melalui Master > Alasan Retur.',
                'note' => 'Retur pelanggan mengikuti Syarat Retur, persetujuan, pemeriksaan kondisi barang, dan keputusan disposisi barang.',
                'information' => 'Retur supplier belum mengurangi hutang sebelum Nota Kredit diterima. Retur pelanggan belum menambah stok sebelum pemeriksaan dan disposisi selesai.',
                'links' => [
                    ['label' => 'Buka Master Alasan Retur', 'route' => 'return-reasons.index', 'permission' => 'return-reasons.view', 'icon' => 'repeat'],
                    ['label' => 'Buka Penjualan', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt'],
                ],
            ],
            'supplier-debts.index' => [
                'description' => 'Pantau tagihan supplier, jatuh tempo, pembayaran, dan penggunaan Credit Note.',
                'purpose' => 'Pastikan hutang supplier diselesaikan dengan sumber pembayaran yang benar.',
                'steps' => ['Pilih supplier atau tagihan.', 'Periksa sisa hutang dan jatuh tempo.', 'Catat pembayaran serta referensinya.'],
                'tip' => 'Tinjau saldo Credit Note supplier sebelum melakukan pembayaran penuh.',
                'note' => 'Tagihan dapat berasal dari Purchase atau pencatatan hutang yang sudah tersedia.',
                'information' => 'Outstanding adalah nilai hutang yang belum diselesaikan. Pembayaran atau penggunaan Credit Note akan mengurangi nilai tersebut.',
                'links' => [
                    ['label' => 'Buka Credit Note', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'receipt'],
                    ['label' => 'Buka Supplier', 'route' => 'suppliers.index', 'permission' => 'suppliers.view', 'icon' => 'truck'],
                ],
            ],
            'reports.index' => [
                'description' => 'Baca laporan operasional, keuangan, persediaan, dan retur pelanggan dalam mode hanya baca.',
                'purpose' => 'Gunakan filter dan tab laporan untuk meninjau kondisi bisnis.',
                'steps' => ['Pilih rentang tanggal dan cabang.', 'Pilih jenis laporan.', 'Pratinjau atau ekspor hasil yang sudah ditinjau.'],
                'tip' => 'Gunakan Pratinjau sebelum mencetak atau mengekspor laporan.',
                'note' => 'Laporan tidak mengubah transaksi sumber.',
                'links' => [
                    ['label' => 'Buka Analitik', 'route' => 'analytics.index', 'permission' => 'analytics.view', 'icon' => 'analytics'],
                ],
            ],
            'analytics.index' => [
                'description' => 'Pantau performa operasional melalui kartu ringkasan, grafik, KPI, dan insight.',
                'purpose' => 'Gunakan analitik untuk menemukan pola dan area yang perlu diperhatikan.',
                'steps' => ['Pilih tanggal dan cabang.', 'Gunakan filter sesuai kebutuhan.', 'Baca insight sebagai bahan pertimbangan, bukan keputusan otomatis.'],
                'tip' => 'Insight bersifat rule-based dan hanya memberi saran.',
                'note' => 'Analitik bersifat read-only dan tidak mengubah transaksi.',
                'links' => [
                    ['label' => 'Buka Laporan', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'file-text'],
                ],
            ],
            'cash.index' => [
                'description' => 'Buka, pantau, tutup, dan ajukan approval kas harian cabang.',
                'purpose' => 'Pastikan kas siap sebelum transaksi penjualan dimulai.',
                'steps' => ['Buka sesi kas.', 'Catat aktivitas penjualan atau pengeluaran.', 'Tutup dan ajukan kas untuk diperiksa.'],
                'tip' => 'Jika kas belum dibuka, transaksi penjualan tidak dapat dimulai.',
                'note' => 'Nominal kas mengikuti sesi dan cabang aktif.',
                'information' => 'Pastikan Open Cash dilakukan sebelum penjualan. Sesi kas hari sebelumnya yang masih aktif harus ditinjau dan ditutup sesuai prosedur.',
                'links' => [],
            ],
            'approvals.index' => [
                'description' => 'Tinjau dan selesaikan permintaan persetujuan yang menjadi tanggung jawab Anda.',
                'purpose' => 'Jaga pemisahan tugas dan pastikan setiap persetujuan memiliki catatan.',
                'steps' => ['Buka Detail permintaan.', 'Periksa ringkasan dan catatan.', 'Setujui atau tolak dengan alasan yang jelas.'],
                'tip' => 'Baca seluruh konteks transaksi sebelum memilih keputusan.',
                'note' => 'Akses approval mengikuti role dan permission pengguna.',
                'links' => [],
            ],
            'stocks.index' => [
                'description' => 'Pantau stok, mutasi, penyesuaian, dan opname produk per cabang.',
                'purpose' => 'Pastikan ketersediaan dan ketepatan stok tetap terjaga.',
                'steps' => ['Pilih cabang dan produk.', 'Periksa batch, expired, dan mutasi.', 'Gunakan penyesuaian atau opname sesuai kebutuhan.'],
                'tip' => 'Periksa batch dan expired sebelum membuat penyesuaian.',
                'note' => 'Produk dikelola melalui Master > Master Produk.',
                'links' => [
                    ['label' => 'Buka Master Produk', 'route' => 'products.index', 'permission' => 'medicines.view', 'icon' => 'pill'],
                ],
            ],
            'settings.index' => [
                'description' => 'Kelola pengaturan aplikasi yang memengaruhi tampilan dan kebijakan operasional.',
                'purpose' => 'Atur nilai sistem dengan memahami dampaknya sebelum menyimpan.',
                'steps' => ['Pilih kelompok pengaturan.', 'Baca helper text dan nilai default.', 'Simpan perubahan setelah ditinjau.'],
                'tip' => 'Catat alasan perubahan untuk memudahkan audit dan onboarding.',
                'note' => 'Approval threshold dan policy Customer Return dikelola melalui System Setting.',
                'links' => [
                    ['label' => 'Buka Master Penandatangan', 'route' => 'document-signatures.index', 'permission' => 'documents.view', 'icon' => 'badge'],
                ],
            ],
        ];
        $pageMeta = $pageMetaDefinitions[$currentRouteName] ?? [
            'description' => 'Gunakan halaman ini untuk mengelola data dan pekerjaan operasional sesuai hak akses Anda.',
            'purpose' => 'Pahami tujuan halaman, lalu gunakan filter dan aksi yang tersedia.',
            'steps' => ['Baca ringkasan halaman.', 'Lengkapi data yang diperlukan.', 'Periksa hasil sebelum menyimpan atau mengirim.'],
            'tip' => 'Gunakan Bantuan Halaman jika membutuhkan ringkasan alur.',
            'note' => 'Akses dan aksi yang terlihat mengikuti permission pengguna.',
            'information' => null,
            'links' => [],
        ];
        if ($currentRouteName === 'purchases.index' && request()->query('workspace') === 'receiving') {
            $pageMeta = array_replace($pageMeta, [
                'description' => 'Proses Goods Receiving untuk Purchase Order yang masih memiliki kuantitas outstanding.',
                'purpose' => 'Temukan PO berstatus Dipesan atau Diterima Sebagian, lalu catat barang yang benar-benar diterima.',
                'steps' => ['Gunakan filter cabang atau supplier.', 'Buka Proses Penerimaan pada PO yang dipilih.', 'Periksa qty, batch, expired, dan dokumen sebelum menyimpan.'],
                'tip' => 'Daftar ini otomatis menyembunyikan PO yang sudah diterima penuh.',
                'note' => 'Penerimaan tetap memakai workflow, permission, dan service Goods Receiving existing.',
            ]);
        }
        if ($currentRouteName === 'returns.index' && request()->query('type') === 'purchase') {
            $pageMeta = array_replace($pageMeta, [
                'description' => 'Kelola retur supplier tanpa mencampurkannya dengan retur pelanggan.',
                'purpose' => 'Pantau retur pembelian, pengiriman ke supplier, penerimaan supplier, dan Nota Kredit.',
                'steps' => ['Pilih Retur Supplier.', 'Lengkapi referensi Pesanan Pembelian atau Penerimaan Barang.', 'Ikuti tahapan proses sampai Nota Kredit diterima.'],
                'tip' => 'Tipe retur dikunci ke Retur Pembelian pada workspace ini.',
                'note' => 'Retur supplier tetap menggunakan layanan, persediaan batch, dan buku Nota Kredit yang ada.',
            ]);
        }
        $pageMeta['key'] = $currentRouteName;
        $pageMeta['title'] = trim($__env->yieldContent('page-title', 'Dashboard'));
        $pageMeta['links'] = collect($pageMeta['links'] ?? [])
            ->filter(fn (array $link): bool => $routeExists($link['route']) && $canOpen($link['permission'] ?? null))
            ->map(fn (array $link): array => $link + ['url' => route($link['route'], $link['params'] ?? [])])
            ->values()
            ->all();
    ?>

    <script>
        window.App = {
            ...(window.App || {}),
            csrfToken: <?php echo json_encode(csrf_token(), 15, 512) ?>,
            navItems: <?php echo json_encode($visibleNavItems, 15, 512) ?>,
            page: <?php echo json_encode($pageMeta, 15, 512) ?>,
            formatting: {
                ...((window.App && window.App.formatting) || {}),
                ...<?php echo json_encode(formatter()->javascriptConfig(), 15, 512) ?>,
            },
            flash: {
                status: <?php echo json_encode(session('status'), 15, 512) ?>,
                errors: <?php echo json_encode($errors->all(), 15, 512) ?>,
            },
        };
    </script>

    <div data-sidebar-backdrop class="app-mobile-backdrop"></div>

    <div class="app-shell <?php echo e($isPosMode ? 'app-pos-shell' : ''); ?> lg:grid <?php echo e($isPosMode ? 'lg:grid-cols-[76px_minmax(0,1fr)]' : 'lg:grid-cols-[292px_minmax(0,1fr)]'); ?>">
        <aside data-sidebar class="app-sidebar app-mobile-sidebar <?php echo e($isPosMode ? 'app-sidebar-pos-mode' : ''); ?> flex h-screen flex-col lg:sticky lg:top-0">
            <div class="flex h-20 items-center justify-between gap-3 border-b border-slate-200 px-5">
                <a href="<?php echo e(route('dashboard')); ?>" class="app-sidebar-brand flex min-w-0 items-center gap-3">
                    <span class="app-brand-mark">AK</span>
                    <span class="app-sidebar-brand-copy min-w-0">
                        <span class="block truncate text-sm font-extrabold tracking-tight text-white"><?php echo e(config('app.name', 'Apotek Klinik')); ?></span>
                        <span class="block text-xs font-semibold text-slate-400">Multi Cabang Enterprise</span>
                    </span>
                </a>

                <button type="button" data-sidebar-close class="app-icon-button app-sidebar-pos-close <?php echo e($isPosMode ? '' : 'lg:hidden'); ?>" aria-label="Tutup menu">
                    <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'chevron-down','class' => 'size-4 rotate-90']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'chevron-down','class' => 'size-4 rotate-90']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                </button>
            </div>

            <div class="app-sidebar-context-wrap border-b border-slate-200 px-4 py-3">
                <div class="app-sidebar-context rounded-2xl border p-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-emerald-300">Cabang Aktif</p>
                    <p class="mt-1 truncate text-sm font-extrabold text-white"><?php echo e($currentBranch?->name ?? 'Semua Cabang'); ?></p>
                    <p class="mt-1 text-xs font-semibold text-slate-400"><?php echo e($currentBranch?->code ?? 'Global access'); ?></p>
                </div>
            </div>

            <nav class="app-nav-scroll flex-1 overflow-y-auto px-3 py-4">
                <?php $__currentLoopData = $visibleGroups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $groupActive = collect($group['items'])->contains(fn (array $item): bool => $navItemIsActive($item));
                    ?>

                    <div class="app-nav-group <?php echo e($groupActive ? '' : 'is-collapsed'); ?>" data-nav-group data-nav-group-key="<?php echo e($group['key']); ?>">
                        <button type="button" class="app-nav-group-button" data-nav-group-toggle aria-expanded="<?php echo e($groupActive ? 'true' : 'false'); ?>">
                            <span class="app-nav-group-label flex items-center gap-2">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $group['icon'],'class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($group['icon']),'class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                <?php echo e($group['label']); ?>

                            </span>
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'chevron-down','class' => 'app-nav-group-chevron size-3.5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'chevron-down','class' => 'app-nav-group-chevron size-3.5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                        </button>

                        <div class="app-nav-group-items">
                            <?php $__currentLoopData = $group['items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $isActive = $navItemIsActive($item);
                                ?>

                                <a
                                    href="<?php echo e(route($item['route'], $item['params'] ?? [])); ?>"
                                    class="app-sidebar-link <?php echo e($isActive ? 'is-active' : ''); ?>"
                                    title="<?php echo e($item['label']); ?>"
                                    data-nav-label="<?php echo e($item['label']); ?>"
                                >
                                    <span class="app-sidebar-icon">
                                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $item['icon'],'class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($item['icon']),'class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                    </span>
                                    <span class="app-sidebar-link-label truncate"><?php echo e($item['label']); ?></span>
                                </a>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </nav>

            <div class="app-sidebar-user-wrap border-t border-slate-200 p-4">
                <div class="app-sidebar-user flex items-center gap-3 rounded-2xl border p-3 shadow-sm">
                    <div class="flex size-10 items-center justify-center rounded-xl bg-emerald-500 text-sm font-extrabold text-white">
                        <?php echo e(str($user?->name ?? 'U')->substr(0, 1)->upper()); ?>

                    </div>
                    <div class="app-sidebar-user-copy min-w-0">
                        <p class="truncate text-sm font-bold text-white"><?php echo e($user?->name); ?></p>
                        <p class="truncate text-xs font-medium text-slate-400"><?php echo e($user?->email); ?></p>
                    </div>
                </div>
            </div>
        </aside>

        <div class="min-w-0">
            <header class="app-topbar sticky top-0 z-40">
                <div class="flex <?php echo e($isPosMode ? 'min-h-14' : 'min-h-20'); ?> items-center justify-between gap-4 px-4 py-3 sm:px-6 xl:px-8">
                    <div class="flex min-w-0 items-center gap-3">
                        <button type="button" data-sidebar-toggle class="app-icon-button <?php echo e($isPosMode ? '' : 'lg:hidden'); ?>" aria-label="Buka menu">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'menu','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'menu','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                        </button>

                        <div class="min-w-0">
                            <?php if (! ($isPosMode)): ?>
                            <nav class="hidden flex-wrap items-center gap-1 text-xs font-bold text-slate-500 sm:flex" aria-label="Breadcrumb">
                                <?php $__empty_1 = true; $__currentLoopData = $breadcrumbParts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $part): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <?php if(! $loop->first): ?>
                                        <span class="text-slate-300">/</span>
                                    <?php endif; ?>
                                    <span class="<?php echo e($loop->last ? 'text-emerald-700' : ''); ?>"><?php echo e($part); ?></span>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <span class="text-emerald-700">Dashboard</span>
                                <?php endif; ?>
                            </nav>
                            <?php endif; ?>
                            <h1 class="break-words text-sm font-extrabold leading-tight tracking-tight text-slate-950 sm:mt-1 sm:text-xl"><?php echo $__env->yieldContent('page-title', 'Dashboard'); ?></h1>
                        </div>
                    </div>

                    <?php if (! ($isPosMode)): ?>
                    <div class="hidden flex-1 justify-center 2xl:flex">
                        <div class="app-global-search">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'search','class' => 'pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'search','class' => 'pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                            <input data-global-search type="search" placeholder="Cari menu, modul, laporan..." autocomplete="off">
                            <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-400 shadow-sm">Ctrl K</span>
                            <div data-global-search-panel class="app-search-panel"></div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="flex items-center gap-2">
                        <div class="<?php echo e($isPosMode ? 'flex' : 'hidden 2xl:flex'); ?> items-center gap-2">
                            <span class="app-header-pill">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'building','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'building','class' => 'size-4 text-emerald-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                <?php echo e($currentBranch?->code ?? 'Global'); ?>

                            </span>
                            <span class="app-header-pill">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'calendar','class' => 'size-4 text-blue-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'calendar','class' => 'size-4 text-blue-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                Shift siap
                            </span>
                            <span class="app-header-pill">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'activity','class' => 'size-4 text-amber-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'activity','class' => 'size-4 text-amber-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                <span data-current-time><?php echo e(datetime_id(now())); ?></span>
                            </span>
                        </div>

                        <details class="relative" data-notification-center>
                            <summary class="app-icon-button relative cursor-pointer list-none" title="Notifikasi" aria-label="Buka pusat notifikasi">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'bell','class' => 'size-4.5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'bell','class' => 'size-4.5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                <?php if($notificationItems->isNotEmpty()): ?>
                                    <span class="absolute right-1.5 top-1.5 size-2 rounded-full bg-rose-500 ring-2 ring-white" aria-hidden="true"></span>
                                <?php endif; ?>
                            </summary>
                            <div class="app-notification-panel">
                                <div class="flex items-center justify-between px-4 py-3">
                                    <div>
                                        <p class="text-sm font-extrabold text-slate-950">Notifikasi</p>
                                        <p class="mt-0.5 text-xs font-medium text-slate-500">Status terbaru dari aktivitas Anda</p>
                                    </div>
                                    <span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-bold text-slate-600"><?php echo e($notificationItems->count()); ?></span>
                                </div>
                                <?php $__empty_1 = true; $__currentLoopData = $notificationItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $notification): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <div class="app-notification-item">
                                        <span class="app-notification-dot <?php echo e($notification['type'] === 'error' ? '!bg-rose-500' : ($notification['type'] === 'warning' ? '!bg-amber-500' : '')); ?>"></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="flex items-start justify-between gap-2">
                                                <strong class="font-extrabold text-slate-800"><?php echo e($notification['title'] ?? 'Informasi'); ?></strong>
                                                <?php if(isset($notification['count'])): ?>
                                                    <span class="shrink-0 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600"><?php echo e(number_format((float) $notification['count'], 0, ',', '.')); ?></span>
                                                <?php endif; ?>
                                            </span>
                                            <span class="mt-1 block text-slate-500"><?php echo e($notification['message']); ?></span>
                                            <?php if(isset($notification['url'])): ?>
                                                <a href="<?php echo e($notification['url']); ?>" class="mt-2 inline-flex text-xs font-extrabold text-emerald-700 hover:text-emerald-800">Tinjau sekarang</a>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <div class="px-4 py-6 text-center">
                                        <p class="text-sm font-bold text-slate-700">Tidak ada notifikasi baru</p>
                                        <p class="mt-1 text-xs text-slate-500">Aktivitas terbaru akan muncul di sini.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </details>

                        <button type="button" data-help-toggle class="app-icon-button hidden sm:inline-flex" title="Bantuan halaman" data-tooltip="Bantuan halaman" aria-label="Buka bantuan halaman" aria-expanded="false">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'circle-help','class' => 'size-4.5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'circle-help','class' => 'size-4.5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                        </button>

                        <?php if (! ($isPosMode)): ?>
                        <details class="relative hidden sm:block">
                            <summary class="app-icon-button cursor-pointer list-none" title="Aksi cepat">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'plus','class' => 'size-4.5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','class' => 'size-4.5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                            </summary>
                            <div class="absolute right-0 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                                <p class="px-3 py-2 text-xs font-extrabold uppercase tracking-wide text-slate-400">Aksi Cepat</p>
                                <?php $__empty_1 = true; $__currentLoopData = $quickActions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $action): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                    <a href="<?php echo e($action['url']); ?>" class="flex items-center justify-between rounded-xl px-3 py-2 text-sm font-bold text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                                        <span><?php echo e($action['label']); ?></span>
                                        <span class="text-xs text-slate-400"><?php echo e($action['group']); ?></span>
                                    </a>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                    <p class="px-3 py-2 text-sm text-slate-500">Belum ada akses aksi cepat.</p>
                                <?php endif; ?>
                            </div>
                        </details>
                        <?php endif; ?>

                        <details class="relative">
                            <summary class="flex cursor-pointer list-none items-center gap-2 rounded-2xl border border-slate-200 bg-white p-1.5 pr-3 shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50">
                                <span class="flex size-9 items-center justify-center rounded-xl bg-slate-100 text-sm font-extrabold text-slate-700">
                                    <?php echo e(str($user?->name ?? 'U')->substr(0, 1)->upper()); ?>

                                </span>
                                <span class="hidden min-w-0 text-left sm:block">
                                    <span class="block max-w-32 truncate text-sm font-bold text-slate-950"><?php echo e($user?->name); ?></span>
                                    <span class="block max-w-32 truncate text-xs font-medium text-slate-500"><?php echo e($user?->email); ?></span>
                                </span>
                            </summary>
                            <div class="absolute right-0 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-2 shadow-xl">
                                <div class="border-b border-slate-100 px-3 py-3">
                                    <p class="text-sm font-extrabold text-slate-950"><?php echo e($user?->name); ?></p>
                                    <p class="mt-1 truncate text-xs font-medium text-slate-500"><?php echo e($user?->email); ?></p>
                                </div>
                                <form method="POST" action="<?php echo e(route('logout')); ?>" data-logout-form class="p-2">
                                    <?php echo csrf_field(); ?>
                                    <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-left text-sm font-bold text-rose-600 transition hover:bg-rose-50">
                                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'log-out','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'log-out','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                                        Logout
                                    </button>
                                </form>
                            </div>
                        </details>
                    </div>
                </div>

                <?php if (! ($isPosMode)): ?>
                <div class="border-t border-slate-100 px-4 py-3 2xl:hidden">
                    <div class="app-global-search">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'search','class' => 'pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'search','class' => 'pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-slate-400']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                        <input data-global-search type="search" placeholder="Cari menu..." autocomplete="off" class="w-full">
                        <div data-global-search-panel class="app-search-panel"></div>
                    </div>
                </div>
                <?php endif; ?>
            </header>

            <main id="app-content" class="<?php echo e($isSalesPage ? 'p-0' : 'px-4 py-6 sm:px-6 xl:px-8'); ?>" tabindex="-1">
                <?php if (! ($isSalesPage)): ?>
                <section class="app-page-intro" data-page-intro aria-labelledby="page-intro-title">
                    <div class="min-w-0">
                        <p class="app-page-kicker">Panduan Halaman</p>
                        <h2 id="page-intro-title" class="app-page-intro-title"><?php echo e($pageMeta['title']); ?></h2>
                        <p class="app-page-intro-description"><?php echo e($pageMeta['description']); ?></p>
                    </div>
                    <div class="app-page-intro-actions">
                        <button type="button" data-help-toggle class="app-action-button app-action-button-secondary" aria-expanded="false">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'circle-help','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'circle-help','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                            Lihat Bantuan
                        </button>
                    </div>
                </section>

                <?php if(filled($pageMeta['information'] ?? null)): ?>
                    <section class="app-smart-info" aria-label="Informasi penting halaman">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'circle-help','class' => 'mt-0.5 size-4 shrink-0 text-sky-700']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'circle-help','class' => 'mt-0.5 size-4 shrink-0 text-sky-700']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                        <p><?php echo e($pageMeta['information']); ?></p>
                    </section>
                <?php endif; ?>

                <section class="app-onboarding hidden" data-onboarding-panel aria-label="Panduan awal">
                    <div class="flex min-w-0 items-start gap-3">
                        <span class="app-onboarding-icon"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'activity','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'activity','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div class="min-w-0">
                            <p class="text-xs font-extrabold uppercase tracking-wide text-emerald-700">Mulai dari sini</p>
                            <h3 class="mt-1 text-sm font-extrabold text-slate-950"><?php echo e($pageMeta['purpose']); ?></h3>
                            <ol class="mt-3 grid gap-2 text-sm text-slate-600 sm:grid-cols-3">
                                <?php $__currentLoopData = $pageMeta['steps']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <li class="flex gap-2"><span class="app-step-number"><?php echo e($loop->iteration); ?></span><span><?php echo e($step); ?></span></li>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </ol>
                        </div>
                    </div>
                    <button type="button" data-onboarding-dismiss class="app-text-button">Jangan tampilkan lagi</button>
                </section>
                <?php endif; ?>
                <?php echo $__env->yieldContent('content'); ?>
            </main>
        </div>
    </div>

    <div data-help-backdrop class="app-help-backdrop"></div>
    <aside data-help-panel class="app-help-panel" aria-hidden="true" aria-labelledby="help-panel-title">
        <div class="app-help-panel-header">
            <div>
                <p class="app-page-kicker">Panduan Singkat</p>
                <h2 id="help-panel-title" class="mt-1 text-lg font-extrabold text-slate-950"><?php echo e($pageMeta['title']); ?></h2>
            </div>
            <button type="button" data-help-close class="app-icon-button" title="Tutup bantuan" aria-label="Tutup bantuan">
                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'plus','class' => 'size-4 rotate-45']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','class' => 'size-4 rotate-45']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
            </button>
        </div>
        <div class="app-help-panel-body">
            <p class="text-sm leading-6 text-slate-600"><?php echo e($pageMeta['purpose']); ?></p>
            <div class="app-help-section">
                <p class="app-help-label">Alur Singkat</p>
                <ol class="grid gap-3">
                    <?php $__currentLoopData = $pageMeta['steps']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $step): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <li class="flex gap-3 text-sm text-slate-600"><span class="app-step-number"><?php echo e($loop->iteration); ?></span><span><?php echo e($step); ?></span></li>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </ol>
            </div>
            <div class="app-help-section app-help-callout app-help-callout-tip">
                <p class="app-help-label">Tips</p>
                <p class="mt-1 text-sm leading-6 text-emerald-950"><?php echo e($pageMeta['tip']); ?></p>
            </div>
            <div class="app-help-section app-help-callout app-help-callout-note">
                <p class="app-help-label">Catatan</p>
                <p class="mt-1 text-sm leading-6 text-slate-700"><?php echo e($pageMeta['note']); ?></p>
            </div>
            <?php if(count($pageMeta['links'])): ?>
                <div class="app-help-section">
                    <p class="app-help-label">Tautan Cepat</p>
                    <div class="grid gap-2">
                        <?php $__currentLoopData = $pageMeta['links']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $link): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <a href="<?php echo e($link['url']); ?>" class="app-help-link">
                                <span class="app-help-link-icon"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $link['icon'],'class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($link['icon']),'class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                                <span><?php echo e($link['label']); ?></span>
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'chevron-down','class' => 'ml-auto size-3.5 -rotate-90 text-slate-400']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'chevron-down','class' => 'ml-auto size-3.5 -rotate-90 text-slate-400']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                            </a>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            <?php endif; ?>
            <button type="button" data-onboarding-show class="app-text-button mt-5">Tampilkan panduan awal lagi</button>
        </div>
    </aside>

    <script src="<?php echo e(asset('js/modules/auth.js')); ?>"></script>
    <?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/layouts/app.blade.php ENDPATH**/ ?>