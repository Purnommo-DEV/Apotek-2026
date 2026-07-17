# ERP-POLICY-001 Enterprise Policy Engine and Batch Lifecycle Forensic Audit

## Kontrol Dokumen

| Atribut | Nilai |
| --- | --- |
| Dokumen | ERP-POLICY-001 |
| Produk | Enterprise ERP v2.0.0 |
| Tanggal audit final | 17 Juli 2026 |
| Zona waktu operasional | Asia/Jakarta, UTC+07:00 |
| Environment | Local |
| Database live | `apotek_2026_db` / LOCAL LIVE BUSINESS DATABASE v2 |
| Mode | Forensic implementation audit dan read-only live validation |
| Status audit | PASS |
| Keputusan implementasi | GO WITH LIMITATIONS |
| Bug terbuka dalam scope | 0 |
| Bug diperbaiki | 1 |
| Feature gap | 7 |

## Metode dan Batas Audit

Audit mengikuti implementasi aktual, bukan rancangan historis atau praktik umum ERP. Bukti diperoleh dari route, controller, form request, model, service, engine, helper, Blade/JavaScript, migration, test, report registry, audit trail, dan data transaksi yang sudah tersedia. Database live hanya dibaca. Tidak dilakukan `migrate:fresh`, truncate, rollback, restore, penghapusan data, atau transaksi pembuktian baru.

Regression memakai database test yang dikonfigurasi oleh test suite. Database live hasil ERP-SIM-004 tetap dipertahankan. Audit tidak menambah engine, workflow, policy bisnis, migration, tabel, kolom, API, maupun fitur baru.

Sumber implementasi utama:

| Area | Sumber aktual |
| --- | --- |
| Registry setting | `app/Services/System/SystemSettingService.php` |
| Kontrak simpan setting | `app/Http/Requests/System/UpdateSystemSettingRequest.php` |
| Policy facade | `app/Services/Foundation/PolicyEngine.php` |
| Pricing dan tax | `app/Services/Foundation/PricingEngine.php`, `TaxEngine.php`, `CostReferenceEngine.php` |
| Inventory mutation | `app/Services/Foundation/InventoryEngine.php` |
| Identitas batch | `app/Models/MedicineStock.php` |
| POS | `app/Http/Controllers/Master/SaleController.php`, `app/Services/Master/SaleService.php` |
| Receiving | `app/Services/Master/PurchaseService.php` |
| Transfer | `app/Services/Master/WarehouseTransferService.php` |
| Return | `app/Services/Master/ReturnOrderService.php` |
| Adjustment dan opname | `app/Services/Master/StockService.php` |
| Finance | `app/Services/Foundation/FinancialRecordingService.php` |
| Reporting | `app/Services/Master/ReportService.php` |
| Dashboard | `app/Services/Master/AnalyticsService.php`, `ProcurementDashboardService.php` |
| Audit trail | `app/Services/Foundation/AuditTrailService.php`, `app/Providers/AppServiceProvider.php` |

## 1. Executive Summary

Enterprise ERP v2.0.0 memiliki policy foundation yang aktif untuk tax, pricing berbasis cost reference, rounding, stock-minus, prescription, customer return, Purchase Request approval, dan credit note. Inventory mutation terpusat pada `InventoryEngine`; identitas stok menggunakan kombinasi cabang, gudang, produk, batch, dan expired date; setiap mutasi menghasilkan `StockMovement`.

FEFO benar-benar berjalan pada alokasi stok otomatis POS. `SaleService` memilih stok jual berdasarkan expired date terdekat, lalu `received_at`, lalu ID, dengan row lock. Batch expired dikeluarkan dari stok jual. Namun perilaku tersebut bersifat implementasi tetap: setting `default_fefo` dan `block_expired_medicine` tidak mengendalikan keputusan runtime.

Automatic Near Expired Discount tidak pernah diimplementasikan. Tidak ada tier 90/60/30/15/7 hari, batch price, expiry discount strategy, supervisor price override, policy-decision record, atau integrasi diskon umur batch ke POS dan Finance. Sistem hanya memiliki warning near-expiry, blokir expired, diskon manual umum, customer-type price, promotion umum, dan Buy X Get Y yang tidak berhubungan dengan umur batch.

Audit 140 System Setting menghasilkan:

| Klasifikasi | Jumlah | Makna |
| --- | ---: | --- |
| USED | 81 | Nilai memiliki consumer runtime dan dampak aktual |
| PARTIAL / LEGACY | 6 | Dibaca terbatas, fallback legacy, atau belum seluruhnya dirender |
| DEAD | 53 | Tampil/tersimpan tetapi tidak mengendalikan runtime |
| Total | 140 | Cocok antara registry, request setelah fix, dan database live |

Satu bug implementasi ditemukan dan ditutup. Tiga setting aktif, yaitu `purchase_request_requires_approval`, `credit_note_validity_days`, dan `credit_note_reminder_days`, tersedia di registry serta dipakai service tetapi sebelumnya tidak terdaftar pada `UpdateSystemSettingRequest`. Akibatnya perubahan dari halaman Setting dibuang oleh validasi. Fix minimal hanya melengkapi rules, normalisasi boolean, dan regression test. Tidak ada business rule yang berubah.

Full regression final PASS: 477 test dan 3.897 assertion. Keputusan audit adalah **PASS / GO WITH LIMITATIONS**. Implementasi yang ada stabil, tetapi tidak boleh diklaim memiliki automatic near-expiry discount atau policy SSOT penuh.

## 2. Scope Audit

| Komponen | Cakupan | Hasil |
| --- | --- | --- |
| Setting dan configuration | 140 definition, nilai live, request contract, consumer | Selesai |
| Policy dan rule | PolicyEngine, Laravel authorization policies, validator, direct rule | Selesai |
| Service, action, strategy, helper | Foundation dan Master services, support helper | Selesai |
| Model dan observer | MedicineStock, SaleItem, movement, global model listener | Selesai |
| Controller, Blade, JavaScript | Setting, POS, stock, expired monitoring, report | Selesai |
| POS dan pricing | Batch preview, authoritative allocation, price, discount, promo | Selesai |
| Inventory lifecycle | Receiving sampai report dan audit | Selesai |
| Finance, dashboard, reporting | Snapshot transaksi dan rekonsiliasi | Selesai |
| Live validation | Sale FEFO ERP-SIM-004 dan relasi turunannya | Selesai, read-only |
| Dead configuration | Seluruh field tanpa consumer efektif | Selesai |

Tidak ditemukan directory Observer khusus. Audit trail model dijalankan oleh listener global `created`, `updated`, dan `deleted` pada `AppServiceProvider`, ditambah event domain eksplisit dari service.

## 3. Policy Configuration Inventory

| Area kebijakan | Konfigurasi/implementasi aktual | Status objektif |
| --- | --- | --- |
| Near-expired days | `expired_warning_days=90` | USED |
| Warning near-expiry | Monitoring, notification operasional, report | Fully Implemented |
| Expired date | Tanggal per `MedicineStock` dan snapshot transaksi | Fully Implemented |
| FEFO | Urutan tetap pada `SaleService` | Fully Implemented untuk alokasi POS |
| FIFO tie-break | `received_at`, lalu ID setelah expiry sama | Fully Implemented |
| FEFO toggle | `default_fefo=1` | DEAD; tidak mengubah alokasi |
| Batch priority | Expiry, received date, ID | Implemented tetap, tanpa config |
| Batch selection | Otomatis di POS; eksplisit pada transfer/return/adjustment/opname | Implemented sesuai workflow |
| Manual discount | `enable_sales_discount` dan item discount 0-100 | Fully Implemented |
| Auto near-expiry discount | Tidak ada config, service, atau call site | Not Implemented |
| Dynamic pricing | Harga produk berbasis cost reference dan margin | Partially relevant; bukan batch pricing |
| Promotion | Percent, nominal, Buy X Get Y | Fully Implemented umum; tidak terkait expiry |
| Price/discount override approval | Tidak ada threshold atau supervisor flow | Not Implemented |
| Stock-minus approval | `stock_minus_policy=approval` | Fully Implemented |
| Prescription approval | `prescription_policy=approval` | Fully Implemented |
| Expired blocking | Filter wajib pada sellable stock | Fully Implemented tetapi config DEAD |
| Batch quarantine | Return disposition `quarantined` dikecualikan | Partially Implemented |
| Auto quarantine | Tidak ada perpindahan/status otomatis | Not Implemented |
| Batch pricing | Tidak ada harga per batch | Not Implemented |
| Inventory mutation policy | `InventoryEngine` dan ledger | Fully Implemented |

`PolicyEngine` adalah facade tipis atas System Setting, TaxEngine, PricingEngine, dan kebijakan return. Engine tersebut aktif dan dipanggil lintas modul. Ia bukan rule engine generik dan tidak memiliki rule untuk umur batch.

## 4. Setting Audit

Status berikut membedakan field yang benar-benar memberi efek runtime dari field yang hanya tersimpan. Nilai adalah snapshot live tanggal audit.

### Company dan Regional

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-001 | `company_name` | PT Apotek Klinik Nusantara | USED | `ReceiptService`; identitas perusahaan pada dokumen |
| SET-002 | `pharmacy_clinic_name` | Apotek Klinik | USED | `ReceiptService`; judul outlet/klinik |
| SET-003 | `logo` | null | DEAD | Receipt memakai `receipt_logo`, bukan key ini |
| SET-004 | `favicon` | null | DEAD | Tidak ada runtime consumer |
| SET-005 | `company_address` | null | USED | `ReceiptService`; alamat header bila diisi |
| SET-006 | `company_city` | null | DEAD | Tidak ada runtime consumer |
| SET-007 | `company_province` | null | DEAD | Tidak ada runtime consumer |
| SET-008 | `company_postal_code` | null | DEAD | Tidak ada runtime consumer |
| SET-009 | `company_phone` | null | USED | `ReceiptService`; kontak header |
| SET-010 | `company_email` | null | USED | `ReceiptService`; kontak header |
| SET-011 | `company_website` | null | PARTIAL | Dibaca ke settings ReceiptService tetapi tidak dirender |
| SET-012 | `company_tax_number` | null | USED | `ReceiptService`; identitas pajak dokumen |
| SET-013 | `locale` | id_ID | USED | `FormatterService` dan config JavaScript |
| SET-014 | `timezone` | Asia/Jakarta | USED | Formatter dan bootstrap timezone aplikasi |
| SET-015 | `date_format` | d/m/Y | USED | Formatter tanggal |
| SET-016 | `time_format` | H:i | USED | Formatter waktu |
| SET-017 | `datetime_format` | d/m/Y H:i | USED | Formatter timestamp |
| SET-018 | `currency` | IDR | USED | Formatter mata uang |
| SET-019 | `currency_symbol` | Rp | USED | Formatter mata uang |
| SET-020 | `currency_position` | before | USED | Posisi simbol mata uang |
| SET-021 | `decimal_digits` | 0 | USED | Presisi tampilan angka |
| SET-022 | `thousands_separator` | . | USED | Formatter angka |
| SET-023 | `decimal_separator` | , | USED | Formatter angka |

### Document, Tax, dan Cash

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-024 | `sales_invoice_prefix` | INVJ | DEAD | Nomor aktual memakai `DocumentNumberService` dan tabel konfigurasi terpisah |
| SET-025 | `purchase_invoice_prefix` | INVB | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-026 | `prescription_prefix` | RSP | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-027 | `patient_prefix` | PSN | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-028 | `doctor_prefix` | DR | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-029 | `pharmacist_prefix` | APT | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-030 | `supplier_prefix` | SUP | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-031 | `auto_number` | 1 | DEAD | Tidak mengaktifkan/menonaktifkan numbering aktual |
| SET-032 | `default_tax_rate` | 11 | USED | `TaxEngine` dan `PolicyEngine`; tarif default |
| SET-033 | `default_ppn` | 11 | PARTIAL | Fallback legacy bila key utama tidak tersedia |
| SET-034 | `enable_purchase_tax` | 1 | USED | Mengendalikan kalkulasi pajak pembelian |
| SET-035 | `enable_sales_tax` | 1 | USED | Mengendalikan kalkulasi pajak penjualan |
| SET-036 | `enable_tax_override` | 1 | USED | Mengizinkan override tax policy yang didukung |
| SET-037 | `tax_calculation` | exclude | PARTIAL | Fallback legacy; policy beli/jual spesifik lebih utama |
| SET-038 | `default_purchase_tax_policy` | exclude | USED | Mode tax pembelian |
| SET-039 | `default_purchase_tax_percent` | 11 | DEAD | Engine memakai `default_tax_rate` |
| SET-040 | `default_sales_tax_policy` | exclude | USED | Mode tax penjualan |
| SET-041 | `default_sales_tax_percent` | 11 | DEAD | Engine memakai `default_tax_rate` |
| SET-042 | `tax_rounding_method` | round | USED | Metode rounding TaxEngine |
| SET-043 | `tax_decimal_precision` | 2 | USED | Presisi hasil pajak |
| SET-044 | `default_supplier_is_pkp` | 0 | USED | Default klasifikasi pajak supplier |
| SET-045 | `default_cash_name` | Kas Utama | DEAD | Tidak menentukan kas runtime |
| SET-046 | `transaction_rounding` | nearest_100 | USED | `PolicyEngine`; pembulatan transaksi |

### Inventory dan Product Policy

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-047 | `default_minimum_stock` | 10 | DEAD | Minimum stock berasal dari atribut produk |
| SET-048 | `default_fefo` | 1 | DEAD | POS selalu FEFO; nilai tidak dibaca saat alokasi |
| SET-049 | `allow_minus_stock` | 0 | DEAD | Digantikan keputusan `stock_minus_policy` |
| SET-050 | `block_expired_medicine` | 1 | DEAD | Expired selalu difilter oleh `InventoryEngine` |
| SET-051 | `stock_minus_policy` | approval | USED | Menentukan block/allow/approval untuk stok minus |
| SET-052 | `require_batch` | 1 | DEAD | Kewajiban aktual berasal dari flag produk `uses_batch` |
| SET-053 | `require_expiry` | 1 | DEAD | Kewajiban aktual berasal dari flag produk `uses_expiry` |
| SET-054 | `enable_reserved_stock` | 1 | USED | Perhitungan available stock memperhitungkan reserve |
| SET-055 | `expired_warning_days` | 90 | USED | Monitoring, label status, report, dan notification |
| SET-056 | `critical_stock_percent` | 25 | DEAD | Tidak ada consumer runtime |
| SET-057 | `auto_generate_product_code` | 1 | DEAD | Generator kode berjalan melalui mekanisme aktual tanpa toggle ini |
| SET-058 | `enable_internal_barcode` | 1 | DEAD | Barcode tidak dikendalikan toggle ini |
| SET-059 | `enable_manufacturer_barcode` | 1 | DEAD | Tidak ada consumer runtime |
| SET-060 | `enable_fraction_sale` | 1 | DEAD | Kemampuan berasal dari atribut produk |
| SET-061 | `enable_multi_unit` | 1 | DEAD | Unit conversion tersedia tanpa toggle ini |
| SET-062 | `enable_multi_price` | 1 | DEAD | Customer price tersedia tanpa toggle ini |

### Clinic dan Purchase Policy

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-063 | `medical_record_prefix` | RM | DEAD | Nomor aktual memakai `DocumentNumberService` |
| SET-064 | `default_exam_duration` | 15 | DEAD | Tidak ada consumer runtime |
| SET-065 | `prescription_policy` | approval | USED | `PolicyEngine` dan SaleService; block/approval produk resep |
| SET-066 | `enable_multi_supplier` | 1 | DEAD | Fitur tersedia tanpa toggle |
| SET-067 | `enable_supplier_comparison` | 1 | DEAD | Fitur tersedia tanpa toggle |
| SET-068 | `enable_purchase_return` | 1 | DEAD | Supplier return tersedia tanpa toggle |
| SET-069 | `enable_partial_receiving` | 0 | DEAD | Partial receiving tetap didukung |
| SET-070 | `enable_price_history` | 1 | DEAD | Price history tetap dicatat |
| SET-071 | `purchase_request_requires_approval` | 1 | USED | `PurchaseRequestService`; lifecycle submit/approval |
| SET-072 | `credit_note_validity_days` | 365 | USED | `CreditNoteService`; tanggal kedaluwarsa credit note |
| SET-073 | `credit_note_reminder_days` | 90,60,30,7 | USED | `CreditNoteService`; reminder jatuh tempo |

### Pricing Policy

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-074 | `selling_price_policy` | recommendation | USED | `PricingEngine`; manual/recommendation/automatic |
| SET-075 | `default_markup_type` | percent | USED | Tipe markup default |
| SET-076 | `default_markup_value` | 25 | USED | Nilai markup fallback |
| SET-077 | `default_margin_obat_bebas` | 20 | USED | Margin klasifikasi obat bebas |
| SET-078 | `default_margin_obat_bebas_terbatas` | 20 | USED | Margin klasifikasi obat bebas terbatas |
| SET-079 | `default_margin_antibiotik` | 25 | USED | Margin klasifikasi antibiotik |
| SET-080 | `default_margin_oot` | 25 | USED | Margin klasifikasi OOT |
| SET-081 | `default_margin_prekursor` | 25 | USED | Margin klasifikasi prekursor |
| SET-082 | `default_margin_psikotropika` | 25 | USED | Margin klasifikasi psikotropika |
| SET-083 | `default_margin_narkotika` | 25 | USED | Margin klasifikasi narkotika |
| SET-084 | `default_margin_alkes` | 30 | USED | Margin klasifikasi alat kesehatan |
| SET-085 | `default_margin_bmhp` | 30 | USED | Margin klasifikasi BMHP |
| SET-086 | `default_margin_herbal` | 35 | USED | Margin klasifikasi herbal |
| SET-087 | `default_margin_vitamin` | 35 | USED | Margin klasifikasi vitamin |
| SET-088 | `default_margin_kosmetik` | 40 | USED | Margin klasifikasi kosmetik |
| SET-089 | `default_margin_produk_lainnya` | 25 | USED | Margin klasifikasi lainnya |
| SET-090 | `price_rounding_policy` | nearest_100 | USED | Kebijakan rounding rekomendasi harga |
| SET-091 | `price_rounding_method` | math | USED | Metode rounding PricingEngine |

Pricing di atas adalah pricing tingkat produk berdasarkan cost reference. Tidak satu pun key menghubungkan harga atau diskon dengan batch dan sisa umur simpan.

### Sales dan Customer Return Policy

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-092 | `enable_multi_payment` | 1 | DEAD | Multi-payment berjalan tanpa toggle |
| SET-093 | `enable_split_payment` | 1 | DEAD | Split payment berjalan tanpa toggle |
| SET-094 | `enable_exchange_transaction` | 1 | DEAD | Exchange berjalan tanpa toggle |
| SET-095 | `enable_customer_type` | 1 | USED | Customer type price/discount pada POS |
| SET-096 | `health_worker_default_discount_percent` | 5 | PARTIAL | Dipakai seeder awal; perubahan runtime tidak memperbarui tipe customer |
| SET-097 | `enable_sales_discount` | 1 | USED | SaleService menolak diskon manual saat false |
| SET-098 | `enable_keyboard_shortcut` | 1 | DEAD | Tidak mengendalikan shortcut runtime |
| SET-099 | `customer_return_same_day_only` | 1 | USED | PolicyEngine; validasi tanggal retur |
| SET-100 | `customer_return_window_days` | 1 | USED | PolicyEngine; jendela retur |
| SET-101 | `customer_return_requires_invoice` | 1 | USED | Checklist dokumen retur |
| SET-102 | `customer_return_requires_receipt` | 1 | USED | Checklist dokumen retur |
| SET-103 | `customer_return_requires_packaging` | 1 | USED | Checklist inspeksi |
| SET-104 | `customer_return_requires_seal` | 1 | USED | Checklist inspeksi |
| SET-105 | `customer_return_requires_box` | 1 | USED | Checklist inspeksi |
| SET-106 | `customer_return_requires_accessories` | 1 | USED | Checklist inspeksi |
| SET-107 | `customer_return_requires_pharmacist` | 1 | USED | Approval/inspection routing |
| SET-108 | `customer_return_requires_owner` | 1 | USED | Owner approval policy |
| SET-109 | `customer_return_owner_threshold` | 1000000 | USED | Ambang approval owner |

### Dashboard dan Notification Policy

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-110 | `dashboard_show_stock_alert` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-111 | `dashboard_show_expired_alert` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-112 | `dashboard_show_sales` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-113 | `dashboard_show_purchase` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-114 | `dashboard_show_cash` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-115 | `dashboard_show_activity` | 1 | DEAD | Dashboard tidak membaca toggle |
| SET-116 | `notify_low_stock` | 1 | DEAD | Notification query berjalan tanpa toggle |
| SET-117 | `notify_out_of_stock` | 1 | DEAD | Notification query berjalan tanpa toggle |
| SET-118 | `notify_expired_product` | 1 | DEAD | Notification query berjalan tanpa toggle |
| SET-119 | `notify_pending_approval` | 1 | DEAD | Notification query berjalan tanpa toggle |

### Print, Upload, dan Backup

| ID | Key | Nilai live | Status | Consumer dan dampak aktual |
| --- | --- | --- | --- | --- |
| SET-120 | `print_default_printer` | Browser Print | USED | Default target print |
| SET-121 | `receipt_logo` | null | USED | Logo receipt bila diisi |
| SET-122 | `receipt_header` | null | USED | Header tambahan receipt |
| SET-123 | `receipt_footer` | Terima kasih atas kunjungan Anda. | USED | Footer receipt |
| SET-124 | `thermal_paper_size` | 80mm | PARTIAL | Fallback legacy yang tertutup key utama |
| SET-125 | `receipt_template` | thermal-80 | USED | Template receipt |
| SET-126 | `receipt_paper_size` | 80mm | USED | Ukuran kertas utama |
| SET-127 | `print_auto_print` | 0 | USED | Perilaku auto print |
| SET-128 | `print_preview_before_print` | 1 | USED | Perilaku preview |
| SET-129 | `receipt_margin_mm` | 4 | USED | Margin receipt |
| SET-130 | `receipt_copy_count` | 1 | USED | Jumlah salinan |
| SET-131 | `receipt_show_qr` | 1 | USED | Visibilitas QR receipt |
| SET-132 | `receipt_show_barcode` | 1 | PARTIAL | Dibaca dan dipetakan tetapi barcode tidak dirender |
| SET-133 | `network_printer_host` | null | USED | Host printer jaringan bila dikonfigurasi |
| SET-134 | `label_width_mm` | 50 | USED | Lebar label |
| SET-135 | `label_height_mm` | 30 | USED | Tinggi label |
| SET-136 | `label_margin_mm` | 2 | USED | Margin label |
| SET-137 | `max_upload_size` | 2048 | DEAD | Form Request memakai batas hardcoded |
| SET-138 | `image_formats` | jpg,jpeg,png,webp | DEAD | Form Request memakai daftar hardcoded |
| SET-139 | `document_formats` | pdf,doc,docx,xls,xlsx | DEAD | Form Request memakai daftar hardcoded |
| SET-140 | `backup_retention_days` | 30 | USED | Scheduler retention backup pada `routes/console.php` |

Sesudah fix, contract check menghasilkan `definitions=140`, `rules=140`, `missing_rules=0`, dan `orphan_rules=0`. Kecocokan kontrak berarti seluruh field dapat diterima oleh request; status USED tetap ditentukan oleh consumer runtime, bukan hanya kemampuan menyimpan.

## 5. Service Audit

| Komponen | Dipanggil | Fungsi aktual | Temuan |
| --- | --- | --- | --- |
| `PolicyEngine` | Ya, 14 consumer | Setting facade, tax, pricing, rounding, stock-minus, prescription, return, credit note | Aktif; tidak memiliki near-expiry discount |
| `InventoryEngine` | Ya, lintas transaksi | Sellable scope, increase/decrease/correct, movement ledger | Mutation SSOT |
| `PricingEngine` | Ya | Cost-based selling price dan recommendation | Tingkat produk, bukan batch |
| `TaxEngine` | Ya | Tax class, include/exclude, override, rounding | Aktif |
| `CostReferenceEngine` | Ya | Prioritas purchase/opening/manual cost | Aktif |
| `ApprovalEngine` | Ya | Approval request dan lifecycle yang sudah ada | Tidak mencakup price override |
| `FinancialRecordingService` | Ya | Posting dan reversal transaksi | Merekam hasil diskon aktual |
| `PromotionService` | Ya | Percent, nominal, Buy X Get Y | Tidak membaca batch/expiry |
| `ProductGenericSupport` | Ya | Default internal non-batch/non-expiry | Aktif |
| `ReportService` | Ya | Query report dan registry | Ada near-expiry dan movement |
| `AnalyticsService` | Ya | Dashboard read-only | Tidak merekam policy decision |

Tidak ditemukan unused engine pada foundation yang diaudit. Tidak ditemukan Action, Strategy, Rule, Helper, atau service khusus Automatic Near Expired Discount. Laravel `Policies` yang ditemukan adalah authorization policy dan tidak boleh disalahartikan sebagai pricing/inventory business policy.

## 6. Batch Lifecycle Audit

| Tahap | Implementasi aktual | Identitas batch | Ledger/audit | Status |
| --- | --- | --- | --- | --- |
| Receiving | Validasi batch/expiry sesuai atribut produk, tolak expired, `InventoryEngine::increase` | Dipertahankan | GoodsReceiptItem dan StockMovement | PASS |
| Inventory | `stock_identity` = branch, warehouse, medicine, uppercase batch, expiry | Utama | Snapshot dan movement | PASS |
| Transfer | Source stock dipilih eksplisit, transfer out/in mempertahankan batch/expiry | Dipertahankan | Dua movement | PASS |
| POS | Alokasi otomatis sellable stock dengan FEFO dan lock | SaleItem menyimpan stock ID, batch, expiry | Sale movement | PASS |
| Sales Return | Mengacu SaleItem/source stock; disposition sellable/quarantine/destroy | Dipertahankan | Return movement dan audit | PASS |
| Supplier Return | Source stock eksplisit; stok turun setelah completion | Dipertahankan | Purchase-return movement | PASS |
| Stock Adjustment | Source/new batch eksplisit melalui InventoryEngine | Dipertahankan | Adjustment/correction movement | PASS |
| Stock Opname | Snapshot batch eksplisit; stale approval ditolak | Dipertahankan | Correction setelah approval | PASS |
| Expired | Tetap tersimpan untuk histori tetapi tidak sellable | Dipertahankan | Tidak ada auto movement | PASS dengan limitation |
| Reporting | Stock snapshot, expiry, batch movement | Ditampilkan | Report registry/audit | PASS |
| Dashboard | Agregasi stok operasional mengecualikan expired | Tidak mengubah batch | Read-only | PASS |
| Finance | Merekam nilai transaksi dari source document | Sale/return linkage | Financial record/reversal | PASS |
| Audit Trail | Listener model dan event domain | Referensi objek | AuditLog | PASS |

`MedicineStock::identityFor()` dan unique `stock_identity` mencegah pecahnya satu identitas batch yang sama. `InventoryEngine` memakai row lock dan setiap perubahan kuantitas menyimpan saldo sebelum, perubahan, saldo sesudah, actor, reference, batch, serta expiry.

Karantina belum menjadi status first-class pada batch atau tipe gudang. Sellable scope menyimpulkan stok karantina dari return item ber-disposition `quarantined`. Stok damaged, recall, hold, atau karantina yang berasal dari alur lain belum memiliki disposition state universal. Ini adalah control gap, bukan bug pada lifecycle yang sudah tersedia.

## 7. FEFO Audit

### Implementasi

Alokasi authoritative berada di `SaleService`:

1. Memulai dari `InventoryEngine::sellableStockQuery`.
2. Mengurutkan `expired_at` terdekat.
3. Untuk expiry sama, memilih `received_at` yang tersedia dan paling awal.
4. Untuk tie berikutnya, memilih ID paling awal.
5. Mengunci row dengan `lockForUpdate`.
6. Membuat satu SaleItem dan satu movement untuk tiap batch yang terpakai.

Expired product dikeluarkan secara wajib pada sellable query. Stok dengan disposition karantina juga dikeluarkan.

### Bukti Live Read-only

Sale `SL-SIM004-FEFO-001` untuk produk `PRD-SIM004-FEFO` menghasilkan urutan:

| Urutan | Batch | Expiry | Qty | Diskon | Line total |
| ---: | --- | --- | ---: | ---: | ---: |
| 1 | SIM004-FEFO-D007 | 23 Juli 2026 | 3 | 0% | 33.300 |
| 2 | SIM004-FEFO-D015 | 31 Juli 2026 | 3 | 0% | 33.300 |
| 3 | SIM004-FEFO-D030 | 15 Agustus 2026 | 3 | 0% | 33.300 |
| 4 | SIM004-FEFO-D060 | 14 September 2026 | 3 | 0% | 33.300 |
| 5 | SIM004-FEFO-D090 | 14 Oktober 2026 | 3 | 0% | 33.300 |

Grand total adalah 166.500 dan discount total 0. Batch expired `SIM004-FEFO-EXP` tetap 2 unit, sedangkan batch D180 tetap 3 unit. Terdapat lima movement penjualan, financial record `sale_paid` berstatus posted, dan dua audit log pada sale. Bukti ini mengonfirmasi FEFO dan expired blocking sekaligus membuktikan tidak ada automatic near-expiry discount.

### Batas Klaim FEFO

FEFO menjadi dasar alokasi stok otomatis POS, bukan semua operasi batch. Transfer, return, adjustment, dan opname memang harus memakai batch sumber yang dipilih eksplisit agar identitas dan otorisasi transaksi tidak berubah. Karena itu jawaban "FEFO di seluruh modul" adalah **NO secara literal**, tetapi bukan defect pada workflow eksplisit tersebut.

## 8. Near Expired Audit

| Kapabilitas | Implementasi umum | Terhubung umur batch | Status |
| --- | --- | --- | --- |
| Warning | Monitoring, notification, report dengan threshold 90 hari | Ya | Fully Implemented |
| Blocking | Batch expired tidak sellable | Ya, hanya expired | Fully Implemented |
| Manual Discount | Item discount 0-100 bila setting aktif | Tidak | Partially Implemented untuk kebutuhan near-expiry |
| Automatic Discount | Tidak ada | Tidak | Not Implemented |
| Dynamic Pricing | Cost/margin product pricing | Tidak | Partially Implemented, bukan batch pricing |
| Supervisor Override | Ada untuk prescription dan stock-minus | Tidak untuk price/discount | Not Implemented pada pricing |
| Promo | Percent/nominal umum | Tidak | Fully Implemented umum |
| Bundle | Buy X Get Y umum | Tidak | Fully Implemented umum |
| Auto Quarantine | Tidak ada | Tidak | Not Implemented |

Teks rekomendasi "Diskon" pada monitoring expired adalah informasi read-only. Teks tersebut tidak memanggil PromotionService, tidak mengubah harga, tidak membuat approval, dan tidak memengaruhi POS.

## 9. Automatic Discount Audit

Hasil pencarian berlapis:

| Layer | Bukti tier 90/60/30/15/7 | Hasil |
| --- | --- | --- |
| System Setting | Tidak ada key tier atau persen diskon expiry | Tidak ditemukan |
| Config | Tidak ada mapping hari ke diskon | Tidak ditemukan |
| Service/Policy/Strategy/Rule | Tidak ada expiry discount decision | Tidak ditemukan |
| Model/database | Tidak ada batch price atau policy decision snapshot | Tidak ditemukan |
| POS | Diskon berasal dari input, customer price, dan promotion umum | Tidak ditemukan |
| Pricing | Cost reference dan margin produk | Tidak ditemukan |
| Inventory | FEFO dan expired blocking saja | Tidak ditemukan |
| Finance | Merekam discount yang sudah dihasilkan Sale | Tidak ditemukan |
| Reporting | Tidak ada batch discount/policy effect report | Tidak ditemukan |

Keputusan: **Automatic Near Expired Discount NOT IMPLEMENTED / FEATURE GAP**. Audit tidak mengimplementasikannya karena tier, eligible product, margin floor, tax treatment, approval, reversal, reporting, dan audit requirements belum memiliki BA yang disahkan.

## 10. POS Integration Audit

POS memuat produk, customer type, active price, stock aktif, batch terdekat, dan expired date untuk informasi layar. Backend tidak mempercayai preview tersebut sebagai sumber mutasi; `SaleService` menghitung ulang dan mengunci batch branch-specific saat posting.

| Kontrol POS | Hasil |
| --- | --- |
| Membaca batch | Ya |
| Menampilkan active batch/expiry | Ya |
| Alokasi FEFO authoritative | Ya, backend |
| Menolak expired | Ya |
| Merekam batch pada SaleItem | Ya |
| Merekam movement per batch | Ya |
| Manual discount setting | Ya |
| Customer-type price/discount | Ya |
| Promotion umum | Ya |
| Automatic expiry discount | Tidak |
| Supervisor price override | Tidak |

`unit_price` dapat dikirim sebagai angka non-negatif oleh user yang berhak membuat sale. Item discount dapat dikirim 0-100 saat `enable_sales_discount=true`. Tidak ada threshold, alasan override, margin floor, atau supervisor approval khusus perubahan harga/diskon. Ini adalah governance feature gap; menambah pembatasan sekarang akan mengubah business rule.

Preview produk dapat mengagregasi stok cabang yang dapat diakses user, sedangkan alokasi backend selalu branch-specific. Backend tetap authoritative dan aman terhadap oversell, tetapi UX preview lintas cabang perlu dipertimbangkan pada roadmap agar user tidak salah membaca ketersediaan.

## 11. Financial Integration Audit

`FinancialRecordingService` memposting nilai dari dokumen aktual: subtotal, item discount, promotion discount, tax, rounding, grand total, payment, receivable, return, dan reversal. Void serta return memiliki jalur reversal/settlement yang diuji.

Live FEFO sale menunjukkan:

| Bukti | Nilai |
| --- | --- |
| Sale grand total | 166.500 |
| Sale discount total | 0 |
| Financial source | Sale yang sama |
| Financial total | 166.500 |
| Status | posted |
| Stock movement | 5, satu per batch terpakai |

Karena tidak ada expiry discount policy, Finance tidak memiliki batch-policy delta, margin impact khusus expiry, atau jurnal policy effect. Ketiadaan tersebut konsisten dengan implementasi, bukan broken integration.

## 12. Reporting Audit

| Laporan yang diminta | Implementasi | Status |
| --- | --- | --- |
| Near Expired | `reports.near-expiry` dan monitoring expired products | Tersedia |
| Expired | `expired-products.report` | Tersedia |
| Batch Movement | Stock movement/report dengan batch dan expiry | Tersedia |
| Batch Discount | Tidak ada dimensi diskon per policy batch | Tidak tersedia |
| Policy Effect | Tidak ada decision snapshot/effect report | Tidak tersedia |
| FEFO Usage | Dapat ditelusuri dari SaleItem dan movement, tetapi tidak ada report khusus | Tidak tersedia sebagai report |

Report dan dashboard membaca source transaction/stock yang sama dan regression rekonsiliasi lulus. Namun `expired_warning_days` diterapkan melalui query serupa di beberapa consumer, termasuk ExpiredProductController, StockController, StockService, ReportService, dan AppServiceProvider. Nilainya sama, tetapi formula status belum menjadi satu helper/domain decision.

## 13. Single Source of Truth Audit

| Domain keputusan | Source aktual | Penilaian |
| --- | --- | --- |
| Identitas batch | `MedicineStock::stock_identity` | SSOT |
| Mutasi kuantitas | `InventoryEngine` dan StockMovement | SSOT |
| Alokasi FEFO POS | `SaleService` + sellable query | SSOT untuk POS |
| Expired blocking | `InventoryEngine::sellableStockQuery` | SSOT untuk sellable scope |
| Snapshot sale batch | SaleItem | SSOT transaksi |
| Financial amount | Source document ke FinancialRecordingService | SSOT |
| Dashboard/report aggregate | Source stock dan source document | Konsisten |
| Setting policy | SystemSettingService, tetapi 53 dead dan 6 partial | Belum SSOT penuh |
| Near-expiry status | Satu nilai setting, formula tersebar | Partial |
| Policy decision audit | Tidak ada decision object/event | Feature gap |

Kesimpulan rantai Batch -> POS -> Inventory -> Sales -> Finance -> Dashboard -> Reporting -> Audit adalah konsisten untuk transaksi yang diimplementasikan. Rantai Policy -> seluruh consumer belum SSOT penuh karena dead setting, hardcoded FEFO/expired behavior, formula threshold tersebar, dan tidak adanya policy-decision record.

## 14. Dead Configuration Detection

| Group | USED | PARTIAL | DEAD | Penjelasan dead utama |
| --- | ---: | ---: | ---: | --- |
| company | 6 | 1 | 5 | Metadata tidak dirender |
| regional | 11 | 0 | 0 | Seluruhnya aktif |
| document | 0 | 0 | 8 | Numbering memakai subsystem terpisah |
| tax | 9 | 2 | 2 | Percent legacy dikalahkan default rate |
| cash | 1 | 0 | 1 | Nama kas tidak dipakai |
| inventory | 3 | 0 | 7 | Perilaku hardcoded/per-product |
| product_policy | 0 | 0 | 6 | Fitur tidak dikendalikan toggle |
| clinic | 1 | 0 | 2 | Numbering/duration tidak memakai setting |
| purchase_policy | 3 | 0 | 5 | Fitur berjalan tanpa toggle |
| pricing_policy | 18 | 0 | 0 | Seluruhnya aktif |
| sales_policy | 2 | 1 | 4 | Fitur berjalan tanpa toggle |
| customer_return_policy | 11 | 0 | 0 | Seluruhnya aktif |
| dashboard_policy | 0 | 0 | 6 | Dashboard tidak membaca toggle |
| notification_policy | 0 | 0 | 4 | Notification tidak membaca toggle |
| print | 15 | 2 | 0 | Dua key hanya fallback/render parsial |
| upload | 0 | 0 | 3 | Validator hardcoded |
| backup | 1 | 0 | 0 | Retention aktif |
| **Total** | **81** | **6** | **53** | **140 field** |

Tidak ditemukan unused engine yang aman dihapus dalam scope ini. Menghapus field, menghubungkan toggle mati, atau mengganti hardcoded behavior dapat mengubah workflow dan backward compatibility. Karena itu audit hanya mengklasifikasikan dan merekomendasikan rationalization melalui BA/migration plan terpisah.

## 15. Feature Gap Analysis

| ID | Kategori | Gap/batas aktual | Dampak dan risiko | Prioritas roadmap |
| --- | --- | --- | --- | --- |
| FG-01 | Feature Gap | Automatic Near Expired Discount tidak ada | Tidak ada otomatisasi sell-through; risiko margin bila dibuat tanpa floor/approval | High, wajib BA |
| FG-02 | Feature Gap | Batch pricing/dynamic expiry pricing tidak ada | Harga tidak dapat dibedakan per batch | Medium |
| FG-03 | Feature Gap | Price/discount override tanpa threshold, reason, supervisor | Risiko governance margin dan penyalahgunaan hak sale | High |
| FG-04 | Partial Implementation | Quarantine/hold/damaged/recall bukan status batch universal | Stok non-return dapat memerlukan kontrol manual | High |
| FG-05 | Feature Gap | Tidak ada policy-decision audit dan effect report | Sulit membuktikan alasan diskon/pemilihan policy | Medium |
| FG-06 | Future Enhancement | 53 dead dan 6 partial setting perlu rationalization | UI dapat memberi ekspektasi palsu | Medium |
| FG-07 | Future Enhancement | Formula near-expiry tersebar | Risiko drift ketika policy berubah | Medium |

Klasifikasi tambahan:

| Kategori | Implementasi |
| --- | --- |
| Fully Implemented | Inventory ledger, batch identity, POS FEFO, expired block, monitoring, generic promotion, tax/pricing/return policy |
| Partially Implemented | Universal batch disposition, near-expiry formula SSOT, receipt barcode, legacy fallback |
| Feature Gap | FG-01, FG-02, FG-03, FG-05 |
| Future Enhancement | FG-06 dan FG-07 |
| Deprecated candidate | Document prefix setting dan tax fallback legacy setelah governance approval |
| Not Required saat ini | Menjalankan FEFO pada operasi yang wajib memilih source batch eksplisit |

## 16. Finding Register

| Finding | Jenis | Severity/Priority | Status | Bukti dan keputusan |
| --- | --- | --- | --- | --- |
| F-01 Tiga setting aktif tidak lolos request contract | BUG | Medium | CLOSED | Rules dan boolean normalization ditambahkan; regression PASS |
| F-02 53 dead dan 6 partial setting | Governance | Medium | OPEN as documented limitation | Tidak diubah agar tidak menciptakan rule baru |
| F-03 Automatic Near Expired Discount tidak ada | Feature Gap | High roadmap | DOCUMENTED | Tidak ada implementasi di semua layer |
| F-04 Price/manual discount override tanpa approval | Feature Gap | High roadmap | DOCUMENTED | POS menerima price/diskon valid tanpa supervisor |
| F-05 `default_fefo` tidak mengendalikan FEFO | Dead Configuration | Medium | DOCUMENTED | FEFO tetap dan lulus validasi |
| F-06 `block_expired_medicine` tidak mengendalikan block | Dead Configuration | Medium | DOCUMENTED | Blocking tetap di sellable query |
| F-07 Disposition batch belum universal | Partial Implementation | High roadmap | DOCUMENTED | Karantina disimpulkan dari return disposition |
| F-08 Formula near-expiry tersebar | Architecture debt | Medium | DOCUMENTED | Nilai sama, consumer langsung beberapa lokasi |
| F-09 Tidak ada policy/FEFO effect report | Feature Gap | Medium | DOCUMENTED | Traceability teknis ada, report khusus tidak |
| F-10 Batch lifecycle dan ledger reconcile | Control Pass | N/A | PASS | Engine, snapshot, movement, regression |
| F-11 Live POS FEFO | Control Pass | N/A | PASS | D007 -> D015 -> D030 -> D060 -> D090 |
| F-12 POS batch awareness tanpa expiry pricing | Partial Implementation | Medium | DOCUMENTED | Batch terbaca, diskon expiry tidak ada |

Tidak ada Critical, High, atau Medium **bug implementasi** terbuka. Priority High pada tabel adalah prioritas feature/control gap untuk roadmap, bukan defect terhadap business rule v2.0 yang ada.

## 17. Root Cause Analysis

### RCA-01 - Setting Aktif Tidak Tersimpan

| Elemen | Analisis |
| --- | --- |
| Gejala | Tiga field tampil dan memiliki consumer, tetapi perubahan UI tidak masuk payload tervalidasi |
| Root cause | Registry definition dan Form Request dipelihara sebagai dua daftar manual tanpa contract assertion |
| Dampak | PR approval dan credit-note policy tetap memakai nilai lama/default |
| Fix | Tambah tiga validation rule, satu boolean normalization, dan assertion persistence |
| Prevention | Pertahankan test `definitions == rules` dan assertion key policy kritis |

### RCA-02 - Dead Configuration

Registry setting mencakup toggle dan metadata yang lebih luas daripada runtime. Seiring implementasi, beberapa domain memakai source yang lebih spesifik, misalnya DocumentNumberService, atribut produk, dan workflow yang selalu aktif. Tidak ada consumer enforcement yang menyertai field lama. Root cause ini bersifat configuration governance debt; auto-wiring field sekarang berisiko mengubah perilaku.

### RCA-03 - Automatic Discount Tidak Ada

Tidak ada BA yang menetapkan tier, eligibility, cost floor, tax base, interaction dengan promo/customer discount, supervisor override, return reversal, atau audit. Karena domain contract tidak ada, service dan persistence juga tidak pernah dibuat. Ini adalah feature gap yang benar, bukan dead code atau broken call.

### RCA-04 - Policy SSOT Parsial

Batch mutation berkembang terpusat pada InventoryEngine, tetapi konfigurasi dan status near-expiry masih dibaca langsung oleh beberapa presentation/report consumer. Tidak ada immutable policy decision snapshot. Consolidation memerlukan desain versioned policy agar histori transaksi tidak dihitung ulang dengan setting terbaru.

## 18. Fix Summary (BUG saja)

Fix hanya mencakup F-01:

| File | Perubahan |
| --- | --- |
| `app/Http/Requests/System/UpdateSystemSettingRequest.php` | Rule untuk PR approval, credit-note validity/reminder, serta boolean normalization |
| `tests/Feature/SystemSettingTest.php` | Payload, persistence assertion, dan default contract untuk tiga setting |

Tidak ada perubahan pada nilai default, formula, workflow approval, credit-note lifecycle, database, migration, controller, service, API, atau business rule. Automatic near-expiry discount, batch pricing, override approval, dan dead setting tidak diimplementasikan.

## 19. Regression Summary

| Gerbang | Hasil |
| --- | --- |
| Static setting contract | PASS, 140 definition / 140 rule / 0 missing / 0 orphan |
| `SystemSettingTest` | PASS, 6 test / 45 assertion |
| Purchase Request + Credit Note focused | PASS, 15 test / 183 assertion |
| Policy/Inventory/POS/Finance/Report focused | PASS, 124 test / 1.119 assertion |
| Full regression | PASS, 477 test / 3.897 assertion |
| ERP-SIM-004 policy workflow | PASS, 17 skenario HTTP |
| ERP-SIM-004 final reconciliation | PASS, 28/28 |
| Live FEFO validation | PASS, urutan 5 batch tepat |
| Live expired exclusion | PASS, expired batch tidak berkurang |
| Live financial linkage | PASS |
| Live audit linkage | PASS |

Suite fokus saling overlap dengan full regression dan tidak dijumlahkan. Assertion full regression meningkat tiga dibanding baseline 3.894 karena tiga persistence assertion baru.

## 20. Recommendation

1. Pertahankan ERP v2.0 sesuai implementasi saat ini dan dokumentasikan bahwa FEFO serta expired blocking bersifat wajib, bukan toggle.
2. Jangan mengaktifkan 53 dead setting secara massal. Putuskan per group: hapus/deprecate atau implementasikan melalui BA, compatibility analysis, dan migration plan.
3. Prioritaskan governance price/manual discount override sebelum automatic near-expiry discount.
4. Bila FG-01 disetujui untuk v2.1, desain policy versioning, tier, product eligibility, cost/margin floor, stacking order, approval, return/void reversal, finance snapshot, report, dan audit decision sebagai satu BA utuh.
5. Jadikan batch disposition first-class untuk sellable, quarantine, hold, damaged, recall, dan destroyed tanpa menghilangkan histori.
6. Konsolidasikan kalkulasi status expiry ke satu domain helper/service, tetap memakai `expired_warning_days`.
7. Tambahkan report policy effect dan FEFO usage hanya setelah decision snapshot tersedia; jangan menghitung ulang histori dari setting saat ini.
8. Pertahankan contract test 140 definition/rule agar bug F-01 tidak berulang.

## 21. Final Decision

| Pertanyaan final | Jawaban objektif | Dasar |
| --- | --- | --- |
| 1. Automatic Near Expired Discount sudah diimplementasikan? | **NO** | Tidak ada config, rule, service, model, POS call, finance effect, atau report |
| 2. Semua konfigurasi Policy benar-benar digunakan? | **NO** | 81 USED, 6 PARTIAL, 53 DEAD |
| 3. FEFO menjadi dasar pemilihan batch di seluruh modul? | **NO secara literal; YES untuk alokasi otomatis POS** | Modul eksplisit mempertahankan source batch, bukan melakukan alokasi |
| 4. Batch, Policy, POS, Inventory, Finance, Dashboard, Reporting, Audit memakai SSOT yang sama? | **PARTIAL** | Batch/mutation/transaction reconcile; setting dan policy decision belum penuh |
| 5. Ada Feature Gap untuk roadmap ERP v2.1? | **YES** | Tujuh gap/control enhancement terdokumentasi |

Final status:

| Gate | Keputusan |
| --- | --- |
| Audit execution | PASS |
| Policy inventory complete | YES |
| 140 setting classified | YES |
| Service usage identified | YES |
| Batch lifecycle integrity | PASS |
| POS FEFO | PASS |
| Automatic near-expiry discount claim | REJECTED / NOT IMPLEMENTED |
| Open implementation bug | 0 |
| Business rule changed | NO |
| Workflow changed | NO |
| Database/migration changed | NO |
| API changed | NO |
| ERP v2.0 decision | **GO WITH LIMITATIONS** |

ERP-POLICY-001 dinyatakan **COMPLETE**. Baseline resmi adalah implementasi aktual yang terdokumentasi di laporan ini. Fitur yang tidak ditemukan tetap berstatus Feature Gap dan tidak boleh dianggap tersedia sampai melewati BA, implementasi, regression, live validation, dan release governance tersendiri.
