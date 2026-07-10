# FEATURE AUDIT MODULE 001A - PROCUREMENT MANAGEMENT

Status: Working Audit Document
Tanggal Audit: 2026-07-07
Scope: Audit / Gap Analysis / Enhancement Readiness

Dokumen ini dibuat untuk mencocokkan kebutuhan Module 001A Procurement Management dengan implementasi aktual aplikasi. Sesuai instruksi task, audit ini tidak melakukan coding, migration, refactor, rename database/API/model, atau perubahan business rule.

Dokumen ini ditempatkan di `AI_DOCUMENTATION/` karena belum merupakan baseline resmi. Berdasarkan governance project, dokumen pada `PROJECT_BASELINE/` hanya dipakai setelah implementasi, regression test, dan UAT selesai.

## Update 2026-07-08

Sebagian gap pada audit ini sudah ditutup melalui `PROJECT_BASELINE/BA/BA-PU-006_SUPPLIER_RETURN_MANAGEMENT.md`.

Implementasi terbaru menetapkan Supplier Return sebagai dokumen turunan dari Purchase dan Goods Receipt, memakai `ReturnOrderService` existing, dan menurunkan stok hanya saat status Completed. Pernyataan audit lama yang menyebut retur pembelian mengurangi stok saat approval harus dibaca sebagai kondisi sebelum BA-PU-006.

## Audit Method

Audit dilakukan dengan menelusuri alur:

Database -> Model -> Enum -> Request -> Service -> Controller -> View -> JavaScript -> Test

Area utama yang diperiksa:

- Purchase / pembelian.
- Goods receiving / penerimaan barang.
- Supplier.
- Retur pembelian.
- Inventory dan expired product monitoring.
- Reporting dan analytics.
- System settings dan policy engine.
- Integrasi engine: PurchaseService, InventoryEngine, PricingEngine, TaxEngine, CostReferenceEngine, PolicyEngine, ApprovalEngine.

## Source Inspected

### Procurement / Purchase

- `app/Enums/PurchaseStatus.php`
- `app/Models/PurchaseOrder.php`
- `app/Models/PurchaseOrderItem.php`
- `app/Http/Controllers/Master/PurchaseController.php`
- `app/Http/Requests/Purchase/StorePurchaseRequest.php`
- `app/Http/Requests/Purchase/UpdatePurchaseRequest.php`
- `app/Http/Requests/Purchase/ReceivePurchaseRequest.php`
- `app/Services/Master/PurchaseService.php`
- `resources/views/master/purchases/index.blade.php`
- `public/js/modules/purchase.js`
- `database/migrations/2026_06_29_000013_create_purchases_tables.php`
- `database/migrations/2026_07_03_000003_enhance_purchase_invoice_flow.php`
- `tests/Feature/PurchaseTest.php`

### Supplier

- `app/Models/Supplier.php`
- `app/Http/Controllers/Master/SupplierController.php`
- `app/Http/Requests/Supplier/StoreSupplierRequest.php`
- `app/Http/Requests/Supplier/UpdateSupplierRequest.php`
- `app/Services/Master/SupplierService.php`
- `resources/views/master/suppliers/index.blade.php`
- `public/js/modules/supplier.js`
- `database/migrations/2026_06_29_000007_create_suppliers_table.php`
- `database/migrations/2026_07_01_000002_add_business_adjustment_foundation.php`

### Return / Supplier Return

- `app/Enums/ReturnOrderStatus.php`
- `app/Enums/ReturnOrderType.php`
- `app/Models/ReturnOrder.php`
- `app/Models/ReturnOrderItem.php`
- `app/Http/Requests/ReturnOrder/StoreReturnOrderRequest.php`
- `app/Services/Master/ReturnOrderService.php`
- `database/migrations/2026_06_29_000022_create_return_tables.php`
- `tests/Feature/ReturnOrderTest.php`

### Inventory / Expired Product

- `app/Models/MedicineStock.php`
- `app/Http/Controllers/Master/StockController.php`
- `app/Services/Master/StockService.php`
- `app/Services/Foundation/InventoryEngine.php`
- `app/Services/Master/ReportService.php`
- `app/Http/Controllers/Master/ReportController.php`
- `app/Services/Master/AnalyticsService.php`
- `app/Http/Controllers/Master/AnalyticsController.php`
- `resources/views/master/stocks/index.blade.php`
- `resources/views/master/reports/index.blade.php`
- `resources/views/master/analytics/index.blade.php`
- `public/js/modules/stock.js`
- `public/js/modules/report.js`
- `public/js/modules/analytics.js`
- `tests/Feature/StockTest.php`
- `tests/Feature/ReportTest.php`

### Foundation / Engine / Settings

- `app/Services/Foundation/DocumentNumberService.php`
- `app/Models/DocumentNumberSetting.php`
- `database/migrations/2026_06_30_000009_create_document_numbering_tables.php`
- `app/Services/Foundation/PolicyEngine.php`
- `app/Services/Foundation/PricingEngine.php`
- `app/Services/Foundation/TaxEngine.php`
- `app/Services/Foundation/CostReferenceEngine.php`
- `app/Services/Foundation/FinancialRecordingService.php`
- `app/Services/System/SystemSettingService.php`
- `app/Http/Requests/System/UpdateSystemSettingRequest.php`
- `routes/master.php`
- `tests/Feature/SystemSettingTest.php`
- `tests/Feature/BusinessAdjustmentTest.php`
- `tests/Feature/CostReferenceEngineTest.php`

## Existing Implementation Baseline

Implementasi saat ini memiliki modul pembelian dengan baseline berikut:

- Purchase dapat dibuat sebagai draft.
- Purchase draft dapat diedit dan dibatalkan.
- Purchase dapat diterima satu kali.
- Saat receive, semua item diterima penuh.
- Receive menambah stok melalui `InventoryEngine`.
- Receive menyimpan `received_by`, `received_at`, `received_date`, `received_quantity`, dan `base_received_quantity`.
- Purchase memiliki metadata faktur supplier dan surat jalan.
- Purchase line memakai `TaxEngine` untuk snapshot pajak.
- Purchase receive mencatat histori harga melalui `PricingEngine`.
- Harga pembelian dapat dipakai oleh `CostReferenceEngine`.
- Retur pembelian tersedia melalui modul return dan mengurangi stok setelah approval.
- Reporting dan analytics sudah menampilkan low stock, near expiry, dan expired stock secara dasar.

Baseline status pembelian saat ini terbatas pada:

- `draft`
- `received`
- `cancelled`

Status workflow procurement yang diminta belum tersedia penuh.

## Status Legend

| Status | Arti |
|---|---|
| PASS | Requirement sudah tersedia dan dipakai dalam alur aplikasi. |
| PARTIAL | Sebagian fondasi/data/UI tersedia, tetapi belum memenuhi requirement end-to-end. |
| NOT IMPLEMENTED | Belum ditemukan implementasi nyata pada source yang diaudit. |

## 1. Master Kategori Surat Pengadaan

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Multi jenis surat pesanan | NOT IMPLEMENTED | `PurchaseStatus.php`, `PurchaseOrder.php`, `PurchaseService.php`, `routes/master.php` | Tidak ada model/table/controller untuk master jenis surat pengadaan. Purchase hanya memakai nomor `purchase_number` umum. | Cabang tidak dapat membedakan jenis surat pesanan berdasarkan kebutuhan regulasi atau kategori pengadaan. | Implementasi baru berpotensi menyentuh create/edit purchase, document numbering, print/export PO, dan filter purchase. | Buat BA/EDD khusus untuk `procurement_letter_types` atau equivalent, lalu integrasikan ke purchase/procurement header. |
| Master jenis surat | NOT IMPLEMENTED | Tidak ditemukan source khusus | Tidak ada CRUD master jenis surat. | Admin tidak dapat mengatur jenis surat tanpa perubahan kode. | Perlu permission, seed, route, UI, dan regression CRUD. | Tambahkan master data terpisah dengan status aktif/nonaktif dan audit trail. |
| Kategori produk untuk surat pengadaan | PARTIAL | `MedicineCategory`, `Medicine`, `resources/views/master/medicines/index.blade.php` | Master kategori produk sudah ada, tetapi belum ada mapping kategori produk -> jenis/template surat pengadaan. | Jenis surat belum bisa otomatis mengikuti kategori produk. | Akan berdampak ke master produk, product support, dan purchase item selection. | Tambahkan mapping konfigurasi kategori produk ke jenis surat jika business rule menghendaki otomasi. |
| Template surat | NOT IMPLEMENTED | Tidak ditemukan template procurement letter; hanya receipt/print templates untuk struk | Tidak ada template surat pesanan supplier. | Output surat pesanan belum standar dan belum bisa disesuaikan per jenis surat. | Perlu integrasi dengan print engine/document renderer tanpa mengganggu receipt. | Rancang template procurement letter terpisah dari receipt engine. |
| Format nomor surat | PARTIAL | `DocumentNumberService.php`, `DocumentNumberSetting.php`, `2026_06_30_000009_create_document_numbering_tables.php` | Nomor dokumen generic sudah tersedia (`purchase`, `purchase-receipt`), tetapi belum spesifik per jenis surat procurement. | Nomor PO bisa auto-generate, tetapi belum cukup untuk multi jenis surat. | Perlu regression document numbering agar purchase existing tidak berubah format tanpa migrasi terkontrol. | Extend document number setting per procurement letter type, bukan hardcode di purchase service. |

## 2. Surat Pesanan / Procurement Workflow

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Draft | PASS | `PurchaseStatus.php`, `PurchaseService::create`, `PurchaseService::update`, `PurchaseTest::test_purchase_draft_can_be_created_updated_and_cancelled` | Draft sudah menjadi status awal purchase. | User dapat menyiapkan draft pembelian sebelum penerimaan. | Existing tests mengunci draft create/update/cancel. | Pertahankan sebagai status awal workflow baru. |
| Approval | NOT IMPLEMENTED | `ApprovalEngine.php` tersedia; purchase belum memakainya | Approval engine ada untuk inventory/sales, tetapi purchase/procurement belum membuat approval request. | Surat pesanan dapat langsung diproses tanpa validasi otorisasi. | Integrasi approval akan berdampak ke permission, status, datatable actions, dan update restriction. | Tambahkan approval step menggunakan `ApprovalEngine` dengan action procurement/purchase-order. |
| Attachment | NOT IMPLEMENTED | `ReceivePurchaseRequest.php`, purchase migrations, purchase view/JS | Tidak ada upload attachment untuk PO, faktur, surat jalan, atau goods receive. | Dokumen legal supplier tidak terdigitalisasi pada transaksi. | Perlu storage validation dan UI; risiko terhadap backup, access control, dan file cleanup. | Buat attachment model generic atau purchase-specific dengan kategori dokumen. |
| Status workflow lengkap | PARTIAL | `PurchaseStatus.php`, `PurchaseService::receive`, `PurchaseController::datatable` | Status yang ada hanya Draft, Received, Cancelled. Requirement meminta Draft, Approval, Dikirim, Diproses, Partial Receive, Completed, Cancelled. | Pengguna tidak bisa melihat lifecycle pengadaan secara akurat. | Mengubah enum/status akan berdampak luas ke filters, policies, tests, seeder, report, dan return source. | Tambah status baru dengan migration/backfill, transition service, dan policy transition. |
| Riwayat status | NOT IMPLEMENTED | Tidak ditemukan model/table purchase status history | Perubahan status tidak dicatat sebagai timeline. | Sulit audit siapa mengubah status dan kapan. | Perlu audit trail baru atau integrasi audit existing. | Tambahkan `purchase_order_status_histories` atau gunakan audit trail dengan payload transisi status. |
| Partial delivery | PARTIAL | `PurchaseOrderItem.received_quantity`, `base_received_quantity`, `SystemSettingService::enable_partial_receiving`, `PurchaseService::receive` | Field dan setting ada, tetapi receive selalu set received quantity sama dengan ordered quantity. Tidak ada multi receive atau line-level receive input. | Barang datang sebagian tetap tercatat diterima penuh, berisiko stok dan hutang supplier tidak akurat. | Perlu perubahan besar pada receive, stock movement, financial recording, purchase status, return, dan tests. | Implementasi sebagai receiving document terpisah dengan item-level received qty dan status partial/completed. |

## 3. Goods Receiving

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Qty pesan | PASS | `PurchaseOrderItem.quantity`, `PurchaseController::payload`, `purchase.js` detail/receive modal | Qty pesan tersedia dan ditampilkan. | User dapat melihat pesanan awal. | Low risk jika dipertahankan sebagai read-only baseline. | Gunakan sebagai ordered quantity pada receiving document. |
| Qty diterima | PARTIAL | `PurchaseOrderItem.received_quantity`, `PurchaseService::receive`, `purchase.js` | Qty diterima disimpan, tetapi bukan input user; nilainya otomatis sama dengan qty pesan. | Tidak bisa mencatat kurang/lebih/rusak pada penerimaan. | High impact ke inventory dan financial recording. | Jadikan qty diterima input per item pada goods receiving. |
| Selisih | PARTIAL | `purchase.js` receive summary menghitung difference dari data yang ada | UI menampilkan selisih, tetapi karena planned received sama dengan ordered, selisih tidak menjadi data transaksi. | Selisih tidak dapat ditindaklanjuti atau diaudit. | Perlu persistence dan status discrepancy. | Tambahkan `received_quantity`, `rejected_quantity`, `difference_quantity`, dan reason per receiving item. |
| Batch | PASS | `PurchaseOrderItem.batch_number`, `MedicineStock.batch_number`, `InventoryEngine::findOrCreateStock` | Batch tersimpan dan dipakai saat stok masuk. | Traceability batch tersedia. | Perlu dijaga saat partial receiving agar tidak double count. | Pertahankan batch sebagai dimensi stok. |
| Expired | PASS | `PurchaseOrderItem.expired_at`, `MedicineStock.expired_at`, `StockService`, `ReportService` | Expired tersimpan dan dipakai untuk FEFO/filter/report. | Traceability ED tersedia. | Perlu validasi tambahan jika receiving dapat mengubah ED aktual dari supplier. | Pada receiving item, izinkan koreksi ED aktual dengan audit. |
| Faktur supplier | PASS | `supplier_invoice_number` di purchase order, request, controller, tests | Nomor faktur supplier tersedia dan unik. | Transaksi dapat ditelusuri ke invoice supplier. | Low risk. | Pertahankan sebagai metadata invoice, gunakan di reconciliation. |
| Surat jalan | PASS | `delivery_note_number` di purchase order, request, controller, tests | Nomor surat jalan tersedia. | Penerimaan dapat ditelusuri ke dokumen pengiriman. | Low risk. | Pertahankan dan hubungkan ke receiving document. |
| Lampiran | NOT IMPLEMENTED | Tidak ada purchase attachment table/request | Tidak ada upload lampiran pada goods receiving. | Bukti faktur/surat jalan/foto barang tidak tersimpan. | Perlu storage, file validation, authorization, and cleanup. | Tambah purchase/goods-receiving attachment engine. |
| Foto | NOT IMPLEMENTED | Tidak ada foto receiving; `photo_path` hanya untuk medicine | Tidak ada foto bukti barang diterima. | Klaim selisih/rusak tidak punya bukti visual. | Perlu upload image validation dan UI preview. | Tambah attachment category `photo`. |
| Status receive | PARTIAL | `PurchaseStatus::Received`, `PurchaseService::receive` | Status receive hanya final received; tidak ada partial receive/verified/discrepancy. | Staf tidak bisa membedakan penerimaan lengkap, parsial, atau bermasalah. | High impact ke filters, reporting, and return. | Tambahkan receiving status dan purchase aggregate status. |
| Catatan | PASS | `ReceivePurchaseRequest::rules`, `PurchaseService::receive`, purchase UI | Notes tersedia saat receive. | User bisa menulis catatan manual. | Low risk. | Pertahankan, lalu tambah reason per item untuk discrepancy. |
| Summary | PARTIAL | `resources/views/master/purchases/index.blade.php`, `purchase.js` receive modal | Summary visual ada, tetapi tidak mencerminkan transaksi receiving terpisah. | Membantu operator, namun belum menjadi audit data. | Medium UI impact. | Jadikan summary hasil dari backend receiving calculation. |
| Verifikasi produk | PARTIAL | `StorePurchaseRequest`, `UpdatePurchaseRequest`, `ProductGenericSupport`, purchase item validation | Produk divalidasi saat purchase dibuat, tetapi tidak ada checklist verifikasi barang diterima. | Barang salah kirim dapat lolos sebagai stok masuk jika tidak dicek manual. | Perlu UI dan persistence untuk verification checklist. | Tambahkan checkbox/status verifikasi per item dan optional rejection reason. |

## 4. Rekonsiliasi Barang

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Compare Purchase Order -> Faktur Supplier -> Barang Diterima | PARTIAL | `PurchaseOrder`, `PurchaseOrderItem`, `supplier_invoice_number`, `delivery_note_number`, `PurchaseService::receive` | Data dasar PO, faktur, surat jalan, dan received qty ada. Namun tidak ada reconciliation module, status rekonsiliasi, discrepancy rules, or approval. | Selisih harga/qty/pajak antara PO, invoice, dan barang diterima tidak dapat dikontrol formal. | High impact ke purchase, financial recording, supplier debt, stock, and tax report. | Buat reconciliation service yang membandingkan ordered qty, invoiced qty/value/tax, received qty, and accepted qty. |
| Rekonsiliasi nilai invoice dan pajak | PARTIAL | `TaxEngine`, `PurchaseService::calculateLine`, `purchase_orders.tax_total`, `purchase_order_items.tax_base/tax_amount` | Snapshot pajak tersedia pada item, tetapi belum ada invoice reconciliation terpisah. | Pajak masukan dapat tidak sinkron dengan invoice supplier. | Impact ke reports and financial records. | Rekonsiliasi invoice harus menyimpan snapshot invoice supplier dan hasil match/mismatch. |
| Rekonsiliasi dokumen | NOT IMPLEMENTED | Tidak ditemukan attachment/document reconciliation | Tidak ada status kelengkapan dokumen faktur, surat jalan, atau lampiran. | Dokumen pembelian tidak bisa dipastikan lengkap sebelum posting final. | Perlu document attachment workflow. | Tambahkan checklist dokumen dan required attachment policy. |

## 5. Expired Product Management

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Dashboard ED | PARTIAL | `AnalyticsService::expiredStocks`, `analytics.js`, `analytics/index.blade.php` | Dashboard menghitung expired stock, tetapi belum menjadi dashboard ED khusus dengan action handling. | Manajemen dapat melihat stok expired, tetapi tidak bisa langsung memproses. | Medium UI/report impact. | Tambahkan ED dashboard khusus dengan grouping umur ED, supplier, batch, dan action. |
| Reminder ED | PARTIAL | `SystemSettingService::expired_warning_days`, `notify_expired_product`, `ReportService::nearExpiryQuery` | Setting dan near expiry report ada, tetapi belum ditemukan scheduler/notification reminder. | Risiko ED terlewat jika user tidak membuka report. | Perlu queue/scheduler/notification regression. | Buat notification job berdasarkan `expired_warning_days`. |
| Monitoring ED | PARTIAL | `StockService::query`, `ReportService::nearExpiryQuery`, `MedicineStock::expired_at` | Monitoring via stock/report tersedia. Belum ada status penanganan ED. | ED bisa dipantau, tetapi tindak lanjut tidak terlacak. | Perlu data model handling status. | Tambahkan ED handling record per stock batch. |
| Supplier return recommendation | NOT IMPLEMENTED | `ReturnOrderService` tersedia, tetapi tidak ada recommendation engine ED | Retur pembelian manual ada, tetapi tidak ada rekomendasi berdasarkan supplier policy dan minimal hari ED. | Potensi stok ED tidak diklaim ke supplier tepat waktu. | Perlu supplier policy, return workflow, and inventory lock. | Tambahkan ED return recommendation engine memakai supplier policy. |
| Discount recommendation | NOT IMPLEMENTED | Pricing/promotion engine tersedia, tidak ada ED discount recommendation | Tidak ada saran diskon untuk stok mendekati ED. | Potensi kerugian karena stok ED tidak dijual cepat secara terkendali. | Impact ke pricing/promotion/sales. | Tambahkan recommendation yang menghasilkan proposal promo/diskon, bukan langsung mengubah harga. |
| Karantina | NOT IMPLEMENTED | Tidak ditemukan stock status quarantine | `MedicineStock` tidak memiliki status handling/quarantine. | Produk bermasalah masih berada di stok umum. | Perlu perubahan stock availability dan sales blocking. | Tambahkan quarantine status/quantity agar tidak available for sale. |
| Pemusnahan | NOT IMPLEMENTED | Stock adjustment out ada, tetapi tidak ada destruction workflow | Pemusnahan bisa dicatat manual sebagai adjustment out, tetapi tidak ada dokumen/status pemusnahan. | Audit pemusnahan tidak lengkap. | Impact ke stock movement and approval. | Buat destruction workflow dengan approval, attachment, and reason. |
| Status penanganan | NOT IMPLEMENTED | Tidak ditemukan ED handling status | Tidak ada lifecycle Open, Return Proposed, Discount Proposed, Quarantine, Destroyed, Closed. | Manajemen tidak bisa melihat follow-up ED. | Perlu new model/report filters. | Tambah `expired_stock_handlings` atau equivalent. |
| Policy setting ED | PARTIAL | `block_expired_medicine`, `expired_warning_days`, `enable_purchase_return`, `dashboard_show_expired_alert` | Setting dasar ada, tetapi belum ada policy handling ED dan supplier return windows. | Policy operasional belum otomatis mengarahkan tindakan. | Medium impact to settings UI and PolicyEngine. | Extend PolicyEngine dengan ED handling policy. |

## 6. Master Supplier ED Return Policy

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Supplier menerima retur ED | NOT IMPLEMENTED | `Supplier.php`, `SupplierService.php`, supplier requests/views/JS | Tidak ada field kebijakan retur ED. | User tidak tahu supplier mana yang menerima retur ED. | Perlu migration, fillable/casts/request/UI/datatable tests. | Tambahkan boolean `accepts_expired_return` atau nama bisnis yang disepakati. |
| Supplier tidak menerima retur ED | NOT IMPLEMENTED | Sama seperti di atas | Tidak ada flag explicit untuk supplier yang tidak menerima retur ED. | Rekomendasi return tidak bisa memfilter supplier. | Sama seperti di atas. | Gunakan boolean policy dan label UI jelas. |
| Minimal hari ED | NOT IMPLEMENTED | Supplier hanya memiliki `lead_time_days` dan `payment_term_days` | Tidak ada minimal hari sebelum ED untuk retur. | Retur bisa terlambat atau ditolak supplier. | Perlu validation dan recommendation logic. | Tambahkan `expired_return_min_days` atau equivalent. |
| Dokumen retur | NOT IMPLEMENTED | Tidak ada supplier return document requirement | Tidak ada daftar dokumen yang dibutuhkan supplier untuk retur ED. | Staf tidak tahu dokumen apa yang harus dilampirkan. | Perlu attachment requirement metadata. | Tambahkan document requirement configuration per supplier. |

## 7. Integration Readiness

| Requirement | Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
|---|---|---|---|---|---|---|
| Purchase Engine / PurchaseService reuse | PASS | `PurchaseService.php`, `PurchaseController.php` | PurchaseService menjadi pusat create/update/receive/cancel pembelian. | Enhancement dapat dibangun tanpa mengganti alur pembelian dasar. | High jika receive workflow diubah. | Extend service dengan transition/receiving service, jangan hardcode di controller. |
| Inventory Engine reuse | PASS | `InventoryEngine.php`, `PurchaseService::receiveItem`, `ReturnOrderService::approve` | Stok masuk/keluar sudah melalui InventoryEngine. | Stock integrity dapat dipertahankan. | High jika partial receive/quarantine mempengaruhi availability. | Semua movement baru harus tetap lewat InventoryEngine atau service wrapper resmi. |
| Pricing Engine reuse | PASS | `PurchaseService::receive`, `PricingEngine`, `ProductPriceHistory` | Receive mencatat purchase price history. | Cost reference dan rekomendasi harga dapat tetap konsisten. | Medium jika partial receive mencatat harga berkali-kali. | Catat price history berdasarkan accepted received item. |
| Tax Engine reuse | PASS | `TaxEngine`, `PurchaseService::calculateLine`, `PurchaseController::taxPreview` | Pajak purchase line dihitung backend. | Tax snapshot sudah memiliki single source of truth. | Medium jika invoice reconciliation menambah snapshot faktur. | Reconciliation invoice harus tetap memakai TaxEngine untuk validasi, bukan kalkulasi manual di JS. |
| Cost Reference Engine reuse | PASS | `PurchaseController::index`, `CostReferenceEngine::costFor`, `CostReferenceEngineTest` | Purchase UI memakai cost reference untuk last purchase price. | Procurement dapat memakai referensi harga supplier. | Low/Medium. | Pakai cost reference untuk purchase suggestion dan price variance warning. |
| Approval Engine reuse | PARTIAL | `ApprovalEngine.php`, `StockService`, `ApprovalController`; purchase belum terhubung | Engine tersedia, tetapi procurement approval belum menggunakan engine ini. | Approval procurement belum terkendali. | Medium/High saat diintegrasikan. | Tambahkan module/action approval procurement sesuai pola inventory. |
| Policy Engine reuse | PARTIAL | `PolicyEngine.php`, `SystemSettingService.php` | Policy tersedia untuk tax, inventory, pricing; beberapa purchase settings ada, tetapi partial receiving belum dipakai. | Setting operasional belum semuanya efektif. | Medium. | Expose method policy purchase/ED lalu konsumsi di services. |
| Financial Recording reuse | PASS | `PurchaseService::receive`, `FinancialRecordingService::recordPurchaseReceived`, `ReturnOrderService::approve` | Purchase received dan return approved sudah dicatat ke financial service. | Accounting flow dasar tersedia. | High jika partial receive/reconciliation mengubah timing posting. | Definisikan kapan financial posting terjadi: receive, invoice reconciliation, atau completed. |

## Final Summary

### A. Sudah Sesuai

- Draft purchase sudah tersedia.
- Purchase create/update/cancel baseline sudah tersedia.
- Receive purchase menambah stok melalui `InventoryEngine`.
- Batch dan expired tersimpan di purchase item dan medicine stock.
- Nomor faktur supplier dan surat jalan sudah tersedia.
- Notes receive tersedia.
- Document numbering generic tersedia untuk purchase dan purchase-receipt.
- Tax calculation purchase line sudah melalui `TaxEngine`.
- Purchase price history dan cost reference sudah tersedia melalui `PricingEngine` dan `CostReferenceEngine`.
- Retur pembelian tersedia melalui modul return dan mengurangi stok setelah approval.
- Report/dashboard dasar untuk low stock, expired stock, dan near expiry sudah tersedia.

### B. Perlu Penyempurnaan

- Status purchase masih sederhana dan belum mencerminkan workflow procurement enterprise.
- `received_quantity` dan `base_received_quantity` tersedia, tetapi belum menjadi line-level input receiving.
- Receive modal menampilkan summary, tetapi belum menyimpan discrepancy/verification.
- Setting `enable_partial_receiving` tersedia, tetapi belum dipakai dalam PurchaseService.
- ED monitoring tersedia dasar, tetapi belum memiliki lifecycle handling.
- Supplier memiliki lead time dan purchase metadata, tetapi belum punya kebijakan retur ED.
- ApprovalEngine tersedia, tetapi procurement approval belum terintegrasi.
- Document numbering bisa dipakai, tetapi belum spesifik per jenis surat pengadaan.
- Reconciliation memiliki data sumber, tetapi belum punya process/status khusus.

### C. Belum Ada

- Master jenis surat pengadaan.
- Template surat pesanan pengadaan.
- Multi jenis surat pesanan.
- Workflow Approval, Dikirim, Diproses, Partial Receive, Completed.
- Riwayat status procurement.
- Attachment/foto untuk purchase/goods receive.
- Goods receiving document terpisah.
- Reconciliation PO -> invoice supplier -> barang diterima.
- Supplier ED return policy.
- ED supplier return recommendation.
- ED discount recommendation.
- Karantina stok ED.
- Pemusnahan stok ED.
- Status penanganan expired product.
- Reminder ED berbasis scheduler/notification.

## Priority Implementation Plan

### Critical

1. Buat BA/EDD untuk Procurement Management sebelum coding karena perubahan menyentuh workflow, status, stok, financial, dan dokumen.
2. Rancang state machine procurement resmi:
   - Draft
   - Approval
   - Dikirim
   - Diproses
   - Partial Receive
   - Completed
   - Cancelled
3. Tambahkan riwayat status procurement dengan actor, timestamp, from_status, to_status, notes.
4. Bangun goods receiving document terpisah yang mendukung multi receive dan line-level received quantity.
5. Implementasikan partial receiving dengan `InventoryEngine` tanpa double posting stok.
6. Tetapkan aturan financial posting: saat receive, saat invoice reconciliation, atau saat completed.

### High

1. Tambahkan procurement approval dengan `ApprovalEngine`.
2. Tambahkan attachment/foto untuk PO, invoice supplier, surat jalan, dan goods receiving.
3. Bangun reconciliation service PO -> faktur supplier -> barang diterima.
4. Tambahkan supplier ED return policy:
   - menerima retur ED
   - minimal hari ED
   - dokumen retur wajib
   - notes policy
5. Bangun expired product handling lifecycle:
   - Open
   - Return Recommended
   - Discount Recommended
   - Quarantined
   - Destroyed
   - Closed

### Medium

1. Tambahkan ED dashboard khusus dengan action recommendation.
2. Tambahkan reminder ED via scheduler/notification berdasarkan `expired_warning_days`.
3. Tambahkan status receive/discrepancy di UI purchase.
4. Tambahkan verification checklist per receiving item.
5. Tambahkan report procurement:
   - open PO
   - partial receive
   - supplier invoice mismatch
   - ED handling outstanding

### Low

1. Tambahkan template surat pesanan per jenis surat.
2. Tambahkan print/export surat pesanan.
3. Tambahkan quick action dari ED dashboard ke retur supplier/promo/karantina/pemusnahan.
4. Tambahkan advanced supplier scorecard berdasarkan lead time, price, return support, dan fulfillment rate.

## Regression Risk Matrix

| Area | Risk | Reason | Required Regression |
|---|---|---|---|
| Purchase create/update | High | Status dan header procurement akan berubah | `PurchaseTest`, purchase UI, datatable filters |
| Purchase receive | Critical | Partial receiving mengubah stok dan status | Receive tests, stock movement tests, financial recording tests |
| Inventory | Critical | Multi receiving dan quarantine mempengaruhi availability | `StockTest`, sale stock deduction, FEFO |
| Financial recording | High | Posting pembelian mungkin berubah dari receive ke reconciliation/completed | `FinancialRecordingTest`, supplier debt tests |
| Supplier return | High | Supplier ED policy terhubung ke return order | `ReturnOrderTest`, supplier tests |
| Pricing/cost reference | Medium | Purchase price history saat partial receive perlu aturan | `CostReferenceEngineTest`, purchase history tests |
| Tax | Medium | Invoice reconciliation perlu menjaga tax snapshot | tax preview and report tests |
| Report/analytics | Medium | Status baru perlu masuk filter/report | `ReportTest`, analytics smoke test |
| UI/UX purchase | High | Receive workflow akan berubah besar | Browser smoke test purchase page |

## Recommended Next Document

Sebelum implementasi, disarankan membuat salah satu dokumen resmi berikut di `AI_DOCUMENTATION/`:

- `EDD-PU-001_PROCUREMENT_MANAGEMENT_ENGINE.md` untuk desain teknis dan state machine.
- `BA-PU-001_PROCUREMENT_MANAGEMENT_BUSINESS_RULES.md` untuk aturan bisnis, status, dan acceptance criteria.
- `PATCH-PU-001_GOODS_RECEIVING_PARTIAL_RECEIVE.md` jika scope pertama ingin difokuskan hanya pada receiving.

## Audit Conclusion

Procurement Management Module 001A belum siap disebut complete sebagai enterprise procurement module.

Implementasi existing sudah kuat sebagai baseline purchase sederhana:

- draft purchase,
- invoice metadata,
- receive full quantity,
- stock movement,
- tax snapshot,
- price history,
- purchase return,
- basic expiry monitoring.

Namun requirement Module 001A meminta procurement lifecycle yang jauh lebih luas. Gap terbesar ada pada:

- master jenis/template surat pengadaan,
- workflow status procurement,
- approval,
- partial receiving,
- goods receiving document,
- reconciliation,
- ED handling,
- supplier ED return policy,
- attachment/document evidence.

Rekomendasi audit: lanjutkan sebagai enhancement terstruktur berbasis BA/EDD, bukan patch langsung, karena perubahan menyentuh workflow lintas modul dan memiliki regression risk tinggi.
