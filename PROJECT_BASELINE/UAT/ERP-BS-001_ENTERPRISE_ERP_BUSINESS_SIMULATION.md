# ERP-BS-001 - Enterprise ERP Business Simulation

## Document Control

| Item | Value |
| --- | --- |
| Document | ERP-BS-001 |
| Version | 1.1 - Post ERP-PATCH-002 Retest |
| Date | 2026-07-14 |
| Scope | Real Operational Scenario Validation dan Master Business Acceptance Test |
| Execution Mode | Simulation Retest, Validation, dan Executable Regression |
| Application Regression | PASS |
| Business Simulation | **PASS** |
| Production Readiness | **YES** |
| Final Decision | **PROCEED TO ERP-CERT-001** |

## Active Recertification Note

ERP-CERT-001 V2 has verified the remediation and approved Enterprise ERP v2.0.0 as
the Production Baseline with Accepted Deviation for target environment validation.
The historical note below remains as the audit sequence between simulation and the
first certification.

## Post-Simulation Certification Note

Status di atas adalah hasil gate ERP-BS-001 dan tetap valid sebagai rekam historis
Business Simulation. ERP-CERT-001 selanjutnya menemukan systemic branch
authorization defect di luar scope enam business defect ERP-PATCH-002. Keputusan
produksi aktif adalah **GO-LIVE HOLD** sebagaimana dicatat pada
`ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md`.

## Executive Summary

ERP-BS-001 memvalidasi proses operasional apotek dari master data, procurement,
Goods Receiving, Invoice Supplier, pembayaran, retur, Credit Note, POS, inventory,
financial, dashboard, report, export, print, audit, dan data integrity.

Version 1.0 menemukan tiga defect Critical dan tiga defect High. Seluruh temuan
tersebut telah diremediasi dan ditutup melalui ERP-PATCH-002. Version 1.1
mempertahankan evidence awal sebagai audit trail, lalu menjalankan ulang affected
negative scenarios, focused regression, full regression, build, migration status,
dan database integrity gate.

Hasil retest: **395 tests, 3.019 assertions, 0 failure**; 95 focused affected tests
PASS; serta **35 read-only integrity checks, 0 anomaly**. Produk dan supplier
inactive ditolak pada transaction boundary, non-good/expired receiving tidak dapat
masuk stock operasional, dan Credit Note tidak dapat melebihi nilai retur.

`PERF-002` ditutup melalui Accepted Architecture Decision: PDF sinkron didukung
sampai 2.000 data row, sementara dataset lebih besar wajib dipersempit atau memakai
Excel lengkap. Sistem fail-fast dengan pesan eksplisit dan tidak melakukan silent
truncation. Dengan 0 Critical dan 0 High terbuka, Business Simulation berstatus
**PASS** dan siap dilanjutkan ke ERP-CERT-001.

## Scope And Guardrail

- Version 1.0 bersifat simulation-only dan tidak mengubah source.
- Version 1.1 memverifikasi remediation additive ERP-PATCH-002 pada boundary
  existing; tidak ada fitur, workflow, approval, atau lifecycle baru.
- Tidak ada migration, database structure, data migration, atau engine baru.
- API endpoint dan schema tetap; active catalog filtering diperketat dan historical
  detail tetap tersedia.
- Probe regression terisolasi tidak meninggalkan data operasional.
- Audit MySQL lokal tetap bersifat read-only.

## Evidence Catalog

| Code | Evidence |
| --- | --- |
| REG-ALL-V1 | Initial `php artisan test --no-ansi`: 389 passed, 2.935 assertions, 0 failure. |
| REG-ALL-V1.1 | Post-patch full suite: 395 passed, 3.019 assertions, 0 failure, 231,75 detik. |
| REG-PATCH | ERP-PATCH-002 dedicated: 6 passed, 84 assertions; affected focused total: 95 passed. |
| REG-REP | Analytics, Procurement Dashboard, Report, Governance, Export, Print, Registry, dan Supplier Statement: 43 passed, 519 assertions. |
| P-MASTER | V1.0 reproduced bypass; V1.1 request dan direct service menolak produk/supplier inactive tanpa partial transaction. |
| P-GR | V1.0 reproduced unsafe posting; V1.1 menolak non-good dan expired receipt sebelum receipt/stock/movement write. |
| P-POS | V1.0 reproduced inactive sale; V1.1 menolak inactive medicine dan mengecualikan expired operational stock. |
| P-CN | V1.0 reproduced over-value source; V1.1 menolak nominal di atas retur pada request dan service serta memverifikasi partial value. |
| P-CHAIN | Probe SQLite in-memory: receive 20+30+50, F.O.C zero-value line, dan multi-supplier product lulus. |
| P-EXPORT | PDF 5.001 row fail-fast tanpa truncation; Excel lengkap memuat row `DOC-005001`. |
| DB-35 | Post-patch audit MySQL: 35 checks, seluruh hasil nol. |
| BUILD | Vite 88 modules PASS dalam 7,94 detik; Blade dan Composer PASS; warning bundle 817,70 kB nonblocking. |
| CODE | Inspeksi Form Request, service, model, enum, migration, policy, dan route existing. |
| BASE-E2E | ERP-E2E-001: PDF 1.000 PASS; PDF 5.000 OOM; Chromium matrix PASS; production/vendor browser gates pending. |

## Result Summary

| Metric | Result |
| --- | ---: |
| Registered scenarios | 252 |
| PASS family | 249 |
| FAIL rows | 0 |
| N/A accepted existing design | 3 |
| Unique Critical defects | 3 closed, 0 open |
| Unique High defects | 3 closed, 0 open |
| Unique Low observations | 1 |
| Full regression | 395 tests, 3.019 assertions, PASS |
| Focused affected regression | 95 tests, PASS |
| Local integrity audit | 35 checks, PASS |
| Migration | 67 ran, 0 pending |

Tiga Accepted Existing Design tidak membutuhkan implementasi baru. Seluruh FAIL row
version 1.0 telah memiliki executable closure evidence pada version 1.1.

## Section A - Master Data

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| A-001 | Admin | Membuat supplier baru valid | Supplier dan audit tersimpan | SupplierTest, REG-ALL | PASS |
| A-002 | Admin | Menonaktifkan supplier existing | Status berubah, relasi historis tetap ada | Supplier enum, soft delete, CODE | PASS |
| A-003 | Admin | Membuat supplier dengan kode duplikat | Ditolak | SupplierTest unique code | PASS - REJECTED |
| A-004 | Admin | Membuat produk baru lengkap | Produk dan support master tersimpan | MedicineTest | PASS |
| A-005 | Admin | Menonaktifkan produk existing | Status berubah tanpa menghapus histori | MedicineStatus dan CRUD | PASS |
| A-006 | Purchasing | Membeli satu produk dari dua supplier | Dua relasi supplier dan histori harga tersedia | P-CHAIN: 2 supplier, stock 12 | PASS |
| A-007 | Admin | Membuat produk tanpa kategori | Ditolak sebagai master tidak lengkap | StoreMedicineRequest required | PASS - REJECTED |
| A-008 | Admin | Membuat produk tanpa satuan | Ditolak sebagai master tidak lengkap | StoreMedicineRequest required | PASS - REJECTED |
| A-009 | Purchasing | Harga beli berubah saat receive berikutnya | Harga dan price history diperbarui | BusinessAdjustmentTest | PASS |
| A-010 | Admin | Minimum stock diubah | Nilai baru dipakai insight dan dashboard | MedicineTest, PurchaseRequestTest | PASS |
| A-011 | Admin | Barcode produk duplikat | Ditolak | MedicineTest | PASS - REJECTED |
| A-012 | Admin | Membuat produk non-obat | Field khusus obat tidak diwajibkan | MedicineTest | PASS |
| A-013 | Operator | Membuka pilihan transaksi | Master inactive tidak tampil pada option query | Controller active filters, CODE | PASS |

## Section B - Purchase Request

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| B-001 | Purchasing | Membuat PR normal | Draft additive, tanpa transaksi pembelian | PurchaseRequestTest | PASS |
| B-002 | Purchasing | Membuat PR multi produk | Semua item dan total tersimpan | PurchaseRequestTest | PASS |
| B-003 | Requester | Membatalkan PR draft | Status cancelled dan audit tercatat | PurchaseRequestTest | PASS |
| B-004 | Approver | Menolak PR submitted | Status rejected dan alasan tersimpan | PurchaseRequestTest | PASS |
| B-005 | Approver | Menyetujui PR | Approval Engine existing digunakan | PurchaseRequestTest, ApprovalTest | PASS |
| B-006 | Requester | Mengedit PR draft | Perubahan item dan filter tersimpan | PurchaseRequestTest | PASS |
| B-007 | Requester | Mengedit PR setelah approval | Ditolak | `isEditable()` hanya draft, CODE | PASS - REJECTED |
| B-008 | Purchasing | PR saat stok masih tinggi | Smart warning readonly muncul | PurchaseRequestTest | PASS |
| B-009 | Purchasing | PR saat stok minimum | Rekomendasi readonly muncul | PurchaseRequestTest | PASS |
| B-010 | Purchasing | Konversi PR approved ke PO | Satu PO terhubung tanpa duplicate | PurchaseTest | PASS |
| B-011 | Purchasing | Upload attachment PR valid | Attachment terhubung dan dapat ditelusuri | PurchaseRequestTest | PASS |
| B-012 | Purchasing | Export dan print PR | PDF/Excel/print/registry tersedia | PurchaseRequestTest, REG-REP | PASS |
| B-013 | Purchasing | Produk sama dua kali dalam satu PR | Ditolak oleh distinct dan unique key | Request dan migration, CODE | PASS - REJECTED |
| B-014 | Purchasing | Mengirim produk inactive langsung ke PR | Harus ditolak | V1.0 reproduced; V1.1 REG-PATCH menolak request dan direct service | PASS - REJECTED |

## Section C - Purchase Order

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| C-001 | Purchasing | Membuat PO manual | Draft dan item tersimpan | PurchaseTest | PASS |
| C-002 | Purchasing | Membuat PO dari PR approved | Relasi PR-PO terbentuk sekali | PurchaseTest | PASS |
| C-003 | Purchasing | PO multi produk | Seluruh line dan total konsisten | PurchaseTest, REG-ALL | PASS |
| C-004 | Purchasing | PO untuk supplier berbeda | Masing-masing PO menjaga supplier sendiri | P-CHAIN dan branch relation | PASS |
| C-005 | Purchasing | Membatalkan PO sebelum receive | Status cancelled dan tidak menambah stok | PurchaseTest | PASS |
| C-006 | Receiver | PO diterima sebagian | Status partially_received | PurchaseTest | PASS |
| C-007 | Receiver | PO diterima penuh | Status fully_received dan stok bertambah | PurchaseTest | PASS |
| C-008 | Receiver | PO over delivery | Wajib konfirmasi `accept_full` | PurchaseTest | PASS |
| C-009 | Receiver | PO under delivery | Outstanding tersisa dan audit exception tercatat | PurchaseTest | PASS |
| C-010 | Receiver | Receive bertahap 20, 30, 50 | Total 100, tiga receipt, fully received | P-CHAIN | PASS |
| C-011 | Receiver | Satu PO diterima ke dua gudang | Hanya bila existing design mendukung | Receive terikat branch, tanpa pilihan warehouse | N/A - DESIGN |
| C-012 | Purchasing | Harga supplier berubah | Price history dan last purchase diperbarui | BusinessAdjustmentTest | PASS |
| C-013 | Purchasing | Diskon supplier | Discount snapshot dan total konsisten | PurchaseTest | PASS |
| C-014 | Purchasing | Pajak supplier PKP/non-PKP | Tax Engine snapshot konsisten | BusinessAdjustmentTest | PASS |
| C-015 | Purchasing | Termin pembayaran | Due date dan payment metadata tersimpan | PurchaseTest | PASS |
| C-016 | Purchasing | Mengirim supplier inactive langsung ke PO | Harus ditolak | V1.0 reproduced; V1.1 REG-PATCH menolak request dan direct service | PASS - REJECTED |
| C-017 | Approver | Menjalankan lifecycle PO | Draft-submitted-approved-ordered-received linear | PurchaseTest | PASS |
| C-018 | Purchasing | Nomor invoice supplier duplikat pada PO | Ditolak | PurchaseTest unique metadata | PASS - REJECTED |

## Section D - Goods Receiving

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| D-001 | Receiver | Receive normal | Receipt, stock, movement, dan audit tercatat | PurchaseTest | PASS |
| D-002 | Receiver | Receive lebih banyak | Konfirmasi wajib, selisih diaudit | PurchaseTest | PASS |
| D-003 | Receiver | Receive lebih sedikit | Partial receive dan outstanding tercatat | PurchaseTest | PASS |
| D-004 | Receiver | Receive item `damaged` atau `hold` | Ditolak atau masuk quarantine | V1.1 REG-PATCH menolak sebelum receipt/stock/movement write | PASS - REJECTED |
| D-005 | Receiver | Mengirim item dari PO lain | Ditolak sebagai wrong product/source | PurchaseService source guard | PASS - REJECTED |
| D-006 | Receiver | Barang bonus F.O.C | Stok bertambah, nilai finansial nol | P-CHAIN: qty 12, grand total 0 | PASS - DESIGN |
| D-007 | Receiver | Receive barang sudah expired | Ditolak atau disposition aman | V1.1 REG-PATCH menolak sebelum inventory mutation | PASS - REJECTED |
| D-008 | Receiver | Receive barang near-expired | Diterima dan masuk monitoring ED | ExpiredProductMonitoringTest | PASS - WARNING |
| D-009 | Receiver | Batch berbeda per pengiriman | Stock batch dan receipt history terpisah | PurchaseTest | PASS |
| D-010 | Receiver | Receive parsial | Status dan outstanding benar | PurchaseTest | PASS |
| D-011 | Receiver | Receive terakhir menutup kuantitas PO | Status fully_received | P-CHAIN | PASS |
| D-012 | Receiver | Upload lampiran receive | Attachment disimpan dan ditampilkan | PurchaseTest | PASS |
| D-013 | Auditor | Meninjau audit receive | Actor, qty, receipt, exception tercatat | PurchaseTest | PASS |
| D-014 | Manager | Meninjau KPI receive | Over/under/partial tampil | ProcurementDashboardTest | PASS |
| D-015 | Stock Admin | Meninjau stock movement | Before, change, after konsisten | PurchaseTest, DB-35 | PASS |
| D-016 | Receiver | Item sama diduplikasi dalam satu receive | Ditolak | PurchaseService seen-item guard | PASS - REJECTED |
| D-017 | Receiver | Receive ulang setelah fully received | Ditolak | PurchaseTest | PASS - REJECTED |
| D-018 | Receiver | Memilih dua warehouse saat receive | Hanya bila existing design mendukung | Tidak ada warehouse selector per receipt | N/A - DESIGN |

## Section E - Supplier Invoice

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| E-001 | AP Staff | Invoice normal dari Goods Receipt | Draft dan snapshot item tersimpan | SupplierInvoiceTest | PASS |
| E-002 | AP Staff | Invoice sebagian dari receive | Mismatch terlihat dan dapat direkonsiliasi | SupplierInvoiceTest | PASS - DESIGN |
| E-003 | AP Staff | Invoice melebihi receive | Mismatch terlihat sesuai rule nonblocking | SupplierInvoiceTest | PASS - DESIGN |
| E-004 | AP Staff | Invoice kurang dari receive | Mismatch terlihat sesuai rule nonblocking | SupplierInvoiceTest | PASS - DESIGN |
| E-005 | AP Staff | Invoice duplikat | Ditolak berdasarkan receipt dan nomor | SupplierInvoiceTest | PASS - REJECTED |
| E-006 | AP Staff | Membatalkan invoice aktif sebelum payment | Status cancelled dan audit tercatat | SupplierInvoiceTest | PASS |
| E-007 | Manager | Invoice overdue | Aging dan overdue dihitung | SupplierPaymentTest, DashboardTest | PASS |
| E-008 | AP Staff | Invoice sebelum receive | Tidak ada source Goods Receipt, ditolak | Request/service source requirement | PASS - REJECTED |
| E-009 | AP Staff | Three-way matching | PO, GR, invoice dibandingkan | SupplierInvoiceTest | PASS |
| E-010 | AP Staff | Lampiran invoice | Upload/preview tersedia | SupplierInvoiceTest | PASS |
| E-011 | AP Staff | Pajak invoice | Tax snapshot dan grand total konsisten | SupplierInvoiceTest | PASS |
| E-012 | AP Staff | Diskon invoice | Discount snapshot dan total konsisten | SupplierInvoiceTest | PASS |
| E-013 | Finance | Outstanding invoice | Nilai grand-paid-credit terjaga | SupplierInvoiceTest, DB-35 | PASS |
| E-014 | Finance | Aging invoice | Due soon/overdue tampil | SupplierPaymentTest | PASS |
| E-015 | Manager | KPI invoice | Status dan outstanding tampil | ProcurementDashboardTest | PASS |
| E-016 | AP Staff | Item invoice dari GR lain | Ditolak | SupplierInvoiceTest source guard | PASS - REJECTED |

## Section F - Supplier Payment

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| F-001 | Finance | Bayar invoice penuh | Outstanding nol dan status paid | SupplierPaymentTest | PASS |
| F-002 | Finance | Bayar sebagian | Outstanding berkurang | SupplierPaymentTest | PASS |
| F-003 | Finance | Bayar bertahap | Partial lalu full tanpa duplicate debt | SupplierPaymentTest | PASS |
| F-004 | Finance | Bayar melebihi outstanding | Ditolak | SupplierPaymentTest | PASS - REJECTED |
| F-005 | Finance | Bayar invoice salah/cross-branch | Ditolak oleh source dan branch guard | ProcurementBranchSecurityTest | PASS - REJECTED |
| F-006 | Finance | Bayar invoice overdue | Settlement tetap memperbarui aging/outstanding | SupplierPaymentTest | PASS |
| F-007 | Finance | Satu payment untuk beberapa invoice | Hanya bila existing design mendukung | Model satu `supplier_invoice_id` per payment | N/A - DESIGN |
| F-008 | Finance | Batalkan draft sebelum settlement | Diperbolehkan dan diaudit | SupplierPaymentTest | PASS |
| F-009 | Finance | Upload bukti transfer | Attachment dan hash tersimpan | SupplierPaymentTest | PASS |
| F-010 | Auditor | Meninjau audit pembayaran | Draft, verify, settle, cancel tercatat | SupplierPaymentTest | PASS |
| F-011 | Finance | Meninjau outstanding | Before dan after konsisten | SupplierPaymentTest, DB-35 | PASS |
| F-012 | Manager | KPI payment | Partial/paid/latest tampil | ProcurementDashboardTest | PASS |
| F-013 | Finance | Financial recording settlement | Existing debt dan financial service dipakai | SupplierPaymentTest | PASS |
| F-014 | Finance | Riwayat pembayaran | Actor, tanggal, metode, nominal tersedia | SupplierPaymentTest | PASS |
| F-015 | Finance | Supplier balance | Debt remaining diperbarui tanpa duplikasi | SupplierPaymentTest | PASS |
| F-016 | Finance | Membuat payment kedua saat draft aktif | Ditolak sampai draft diselesaikan/dibatalkan | SupplierPaymentService guard | PASS - REJECTED |
| F-017 | Finance | Membatalkan payment settled | Ditolak | SupplierPaymentTest | PASS - REJECTED |

## Section G - Supplier Return

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| G-001 | Purchasing | Supplier return normal | Lifecycle draft sampai completed tersedia | ReturnOrderTest | PASS |
| G-002 | Purchasing | Return sebagian | Qty source tersisa dapat diretur berikutnya | ReturnOrderTest | PASS |
| G-003 | Purchasing | Return seluruh produk | Qty penuh dapat diproses sesuai source | ReturnOrderService, REG-ALL | PASS |
| G-004 | Purchasing | Return karena rusak | Reason damaged dan item source tersimpan | ReturnOrderTest | PASS |
| G-005 | Purchasing | Return salah kirim | Reason wrong product/quantity tersedia | SupplierReturnReason, PurchaseTest | PASS |
| G-006 | Purchasing | Return setelah payment | Return mengikuti GR; financial reversal terpisah | FinancialRecordingTest | PASS - DESIGN |
| G-007 | Purchasing | Return sebelum payment | Return mengikuti GR tanpa memerlukan payment | ReturnOrderService | PASS - DESIGN |
| G-008 | Purchasing | Return over-delivery | Shortcut source excess tersedia | PurchaseTest | PASS |
| G-009 | Purchasing | Return multi produk | Item source per receipt dijaga | ReturnOrderService, REG-ALL | PASS |
| G-010 | Purchasing | Return batch tertentu | Batch dan stock source tercatat | ReturnOrderTest | PASS |
| G-011 | Purchasing | Attachment supplier return | Dokumen tersimpan | ReturnOrderTest | PASS |
| G-012 | Approver | Approval supplier return | Existing approval flow digunakan | ReturnOrderTest | PASS |
| G-013 | Manager | Dashboard supplier return | Waiting pickup/shipping/CN/completed tampil | ReturnOrderTest, DashboardTest | PASS |
| G-014 | Stock Admin | Dampak stok return | Stok turun hanya saat completed | ReturnOrderTest | PASS |
| G-015 | Finance | Dampak financial return | Reversal tercatat dan dapat diaudit | FinancialRecordingTest | PASS |
| G-016 | Purchasing | Return melebihi remaining returnable | Ditolak | ReturnOrderTest | PASS - REJECTED |
| G-017 | Purchasing | Return memakai GR/PO supplier lain | Ditolak | ReturnOrderService source guard | PASS - REJECTED |

## Section H - Supplier Credit Note

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| H-001 | Finance | Registrasi Credit Note normal | Credit dan ledger registration dibuat | CreditNoteTest | PASS |
| H-002 | Finance | Credit Note sebagian dipakai | Balance berkurang sesuai debit | CreditNoteTest | PASS |
| H-003 | Finance | Credit Note dipakai penuh | Balance nol dan status used | CreditNoteTest | PASS |
| H-004 | Finance | Credit Note dipakai pada purchase | Alokasi dan ledger konsisten | CreditNoteTest | PASS |
| H-005 | Scheduler | Credit Note kedaluwarsa | Status expired dan ledger expiry tercatat | CreditNoteTest | PASS |
| H-006 | Finance | Credit Note lebih besar dari retur | Harus ditolak | V1.1 REG-PATCH menolak pada request dan service boundary | PASS - REJECTED |
| H-007 | Finance | Outstanding Credit Note | Balance current tampil | CreditNoteTest | PASS |
| H-008 | Manager | Dashboard Credit Note | Count, balance, near-expired tampil | CreditNoteTest, DashboardTest | PASS |
| H-009 | Finance | Financial posting Credit Note | Financial record terhubung ke ledger | CreditNoteTest | PASS |
| H-010 | Auditor | Audit Credit Note | Registration, usage, expiry tercatat | CreditNoteTest | PASS |
| H-011 | Finance | Registrasi ulang dari return sama | Mengembalikan existing Credit Note | CreditNoteService idempotency | PASS |
| H-012 | Finance | Credit Note dari customer return | Ditolak | CreditNoteService type guard | PASS - REJECTED |

## Section I - POS And Sales

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| I-001 | Kasir | Penjualan normal | Sale paid, item, stock, financial tercatat | SaleTest | PASS |
| I-002 | Kasir | Penjualan multi produk | Semua line dan total konsisten | SaleTest, REG-ALL | PASS |
| I-003 | Kasir | Diskon | Policy dan discount total konsisten | SaleTest | PASS |
| I-004 | Kasir | Pajak | Tax Engine snapshot konsisten | BusinessAdjustmentTest | PASS |
| I-005 | Kasir | Pembayaran tunai | Paid/change amount benar | SaleTest | PASS |
| I-006 | Kasir | Pembayaran non-tunai | Metode dan financial account tercatat | SaleTest | PASS |
| I-007 | Kasir | Split payment | Beberapa metode menjumlah ke paid amount | SaleTest | PASS |
| I-008 | Supervisor | Void transaksi | Stok kembali dan financial reversal dibuat | SaleTest, FinancialRecordingTest | PASS |
| I-009 | Kasir | Customer return sebagian | Remaining returnable dijaga | ReturnOrderTest | PASS |
| I-010 | Kasir | Customer return seluruh item | Lifecycle approval dan inspection tersedia | ReturnOrderTest | PASS |
| I-011 | Stock Admin | Stock otomatis berkurang | FEFO dan movement tercatat | SaleTest | PASS |
| I-012 | Finance | Financial recording sale | Income tercatat sekali | FinancialRecordingTest | PASS |
| I-013 | Manager | Dashboard sales | KPI dan analytics membaca transaksi | AnalyticsTest | PASS |
| I-014 | Kasir | Print receipt | Preview, PDF, reprint tersedia | ReceiptPrintTest | PASS |
| I-015 | Kasir | Nomor invoice otomatis | Nomor unik dibuat | SaleTest | PASS |
| I-016 | Kasir | Stok habis | Ditolak atau menunggu approval sesuai policy | SaleTest | PASS |
| I-017 | Manager | Stok minimum setelah sale | Low-stock notification tersedia | AnalyticsTest, provider notification | PASS |
| I-018 | Kasir | Menjual produk inactive lewat request langsung | Harus ditolak | V1.1 REG-PATCH menolak request dan direct service | PASS - REJECTED |
| I-019 | Kasir | Menjual hanya dari batch expired | Batch expired tidak dipilih | P-POS: available stock nol | PASS - REJECTED |
| I-020 | Kasir | Produk wajib resep tanpa resep | Ditolak/approval sesuai policy | SaleTest, BusinessAdjustmentTest | PASS |
| I-021 | Kasir | Produk non-obat tanpa policy resep | Tidak terblokir | SaleTest | PASS |
| I-022 | Kasir | Qty pecahan pada produk non-fraction | Ditolak | SaleTest | PASS - REJECTED |

## Section J - Inventory

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| J-001 | Stock Admin | Stock dari receive | Qty dan purchase movement bertambah | PurchaseTest | PASS |
| J-002 | Stock Admin | Stock dari sale | Qty dan sale movement berkurang | SaleTest | PASS |
| J-003 | Stock Admin | Customer return sellable | Qty kembali setelah inspection | ReturnOrderTest | PASS |
| J-004 | Stock Admin | Supplier return | Qty turun pada completed | ReturnOrderTest | PASS |
| J-005 | Stock Admin | Stock adjustment | In/out dan approval tersedia | StockTest | PASS |
| J-006 | Stock Admin | Stock opname plus/minus | Difference menunggu approval | StockTest | PASS |
| J-007 | Stock Admin | Receive stock expired | Tidak boleh menjadi stok operasional biasa | V1.1 receipt ditolak; operational queries mengecualikan expired stock | PASS - REJECTED |
| J-008 | Stock Admin | Receive stock damaged/hold | Tidak boleh menjadi stok sellable | V1.1 receipt ditolak tanpa stock atau movement | PASS - REJECTED |
| J-009 | Stock Admin | Bonus stock | Zero-value receive menambah qty | P-CHAIN | PASS - DESIGN |
| J-010 | Stock Admin | Multi batch | Batch stock terpisah | PurchaseTest | PASS |
| J-011 | Kasir | FEFO | Batch expiry terdekat valid dipilih | InventoryEngine, SaleTest | PASS |
| J-012 | Stock Admin | Transfer gudang | Approved, shipped, received tersedia | WarehouseTransferTest | PASS |
| J-013 | Stock Admin | Reserved stock | Reserved dikurangi dari available | InventoryEngine | PASS |
| J-014 | Kasir | Available stock | Expired dan reservation tidak dihitung | InventoryEngine | PASS |
| J-015 | Auditor | Stock card | Movement dan reference tersedia | StockTest, report | PASS |
| J-016 | Manager | Dashboard inventory | Low/expired/near-expired tersedia | AnalyticsTest | PASS |
| J-017 | Auditor | Movement arithmetic | Before + change = after | DB-35 | PASS |
| J-018 | Auditor | Orphan integrity | Tidak ada orphan stock/movement | DB-35 | PASS |
| J-019 | Stock Admin | Adjustment menjadi negatif | Ditolak | StockTest | PASS - REJECTED |
| J-020 | Stock Admin | Opening stock | Tidak mengubah purchase history | OpeningStockTest | PASS |
| J-021 | Purchasing | Receive dengan unit conversion | Base quantity konsisten | PurchaseTest | PASS |
| J-022 | Stock Admin | Produk tanpa batch/expiry | Internal default digunakan | PurchaseTest, StockTest | PASS |
| J-023 | Manager | Monitoring near-expired/expired | Threshold setting digunakan | ExpiredProductMonitoringTest | PASS |

## Section K - Financial Consistency

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| K-001 | Finance | PO-receive-invoice-payment chain | Nominal source konsisten | Purchase, Invoice, Payment tests | PASS |
| K-002 | Finance | Partial payment | Paid + outstanding = invoice | SupplierPaymentTest | PASS |
| K-003 | Finance | Full settlement | Outstanding nol | SupplierPaymentTest | PASS |
| K-004 | Finance | Payment melebihi invoice | Ditolak | SupplierPaymentTest | PASS - REJECTED |
| K-005 | Auditor | Outstanding negatif | Tidak ditemukan | DB-35 | PASS |
| K-006 | Auditor | Debt amount-paid-remaining | Selisih nol | DB-35 | PASS |
| K-007 | Finance | Credit Note lebih besar dari retur | Harus ditolak untuk menjaga source value | V1.1 source ceiling menjaga ledger dan financial consistency | PASS - REJECTED |
| K-008 | Auditor | Credit ledger credit-debit | Balance tidak negatif pada data existing | CreditNoteTest, DB-35 | PASS |
| K-009 | Finance | Purchase financial record sebelum receive | Tidak dibuat | FinancialRecordingTest | PASS |
| K-010 | Finance | Purchase financial record setelah receive | Dibuat sekali | FinancialRecordingTest | PASS |
| K-011 | Finance | Sale income dan void reversal | Keduanya tercatat | FinancialRecordingTest | PASS |
| K-012 | Finance | Return reversal | Financial reversal tercatat | FinancialRecordingTest | PASS |
| K-013 | Finance | Pajak purchase paid | Tidak double tax | FinancialRecordingTest | PASS |
| K-014 | Finance | Credit sale | Receivable tanpa duplicate manual record | FinancialRecordingTest | PASS |
| K-015 | Finance | Manual debt/receivable update | Existing record diperbarui, bukan diduplikasi | FinancialRecordingTest | PASS |
| K-016 | Auditor | Financial amount negatif | Tidak ditemukan pada data existing | DB-35 | PASS |
| K-017 | Manager | Dashboard nominal | Membaca transaction source readonly | ProcurementDashboardTest, AnalyticsTest | PASS |

## Section L - Negative Tests

| ID | Role | Negative Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| L-001 | Receiver | Receive tanpa PO | Ditolak | Route binding dan service state guard | PASS - REJECTED |
| L-002 | AP Staff | Invoice tanpa receive | Ditolak | Goods Receipt wajib | PASS - REJECTED |
| L-003 | Finance | Payment tanpa invoice | Ditolak | Supplier Invoice wajib | PASS - REJECTED |
| L-004 | Purchasing | Return tanpa receive/source | Ditolak | Return source guard | PASS - REJECTED |
| L-005 | Finance | Credit Note tanpa supplier return | Ditolak | CreditNoteService type/status guard | PASS - REJECTED |
| L-006 | Finance | Hapus/batalkan invoice sudah dibayar | Ditolak; tidak ada destructive delete flow | SupplierInvoice `canCancel` | PASS - REJECTED |
| L-007 | Receiver | Hapus receive yang sudah dipakai | Tidak ada destructive delete endpoint | Route/service review | PASS - REJECTED |
| L-008 | Finance | Duplicate payment aktif | Ditolak | SupplierPaymentService guard | PASS - REJECTED |
| L-009 | AP Staff | Duplicate invoice | Ditolak | SupplierInvoiceTest | PASS - REJECTED |
| L-010 | Stock Admin | Membuat stock negatif | Ditolak | StockTest | PASS - REJECTED |
| L-011 | Operator | Qty negatif | Ditolak | Form Request min rules | PASS - REJECTED |
| L-012 | Operator | Harga negatif | Ditolak | Form Request min rules | PASS - REJECTED |
| L-013 | Operator | Diskon lebih dari 100 persen | Ditolak | Form Request max rules | PASS - REJECTED |
| L-014 | Operator | Tax mode/persen tidak valid | Ditolak | Tax enum/rules | PASS - REJECTED |
| L-015 | Purchasing | PO dengan supplier inactive | Harus ditolak | V1.1 request/service guard menolak tanpa partial write | PASS - REJECTED |
| L-016 | Purchasing/Kasir | PR atau sale dengan produk inactive | Harus ditolak | V1.1 seluruh transaction boundary menolak | PASS - REJECTED |
| L-017 | Operator | Produk/supplier tidak ditemukan | Ditolak | Exists/findOrFail | PASS - REJECTED |
| L-018 | User Cabang | Source transaksi cabang lain | Ditolak | ProcurementBranchSecurityTest | PASS - REJECTED |
| L-019 | User | Akses tanpa permission | Ditolak | RolePermissionTest dan module tests | PASS - REJECTED |
| L-020 | Operator | Attachment MIME/size tidak valid | Ditolak | Form Request upload rules | PASS - REJECTED |
| L-021 | Receiver | Item PO lain pada receive | Ditolak | PurchaseService source guard | PASS - REJECTED |
| L-022 | Receiver | Item duplikat dalam receive | Ditolak | PurchaseService seen guard | PASS - REJECTED |
| L-023 | Receiver | Over delivery tanpa konfirmasi | Ditolak | PurchaseTest | PASS - REJECTED |
| L-024 | Receiver | Receive setelah fully received | Ditolak | PurchaseTest | PASS - REJECTED |
| L-025 | AP Staff | Item invoice dari GR lain | Ditolak | SupplierInvoiceTest | PASS - REJECTED |
| L-026 | Finance | Credit Note di atas nilai retur | Harus ditolak | V1.1 UI/request/service guard menolak | PASS - REJECTED |
| L-027 | Finance | Credit Note dari return type sale | Ditolak | CreditNoteService | PASS - REJECTED |
| L-028 | Purchasing | Return melebihi source remaining | Ditolak | ReturnOrderTest | PASS - REJECTED |
| L-029 | Kasir | Customer return dari invoice void | Ditolak dan diaudit | ReturnOrderTest | PASS - REJECTED |
| L-030 | Kasir | Customer return di luar window | Ditolak | ReturnOrderTest | PASS - REJECTED |
| L-031 | Kasir | Checklist customer return tidak lengkap | Ditolak | ReturnOrderTest | PASS - REJECTED |
| L-032 | Approver | Creator menyetujui return sendiri | Ditolak | ReturnOrderTest | PASS - REJECTED |
| L-033 | Operator | Lifecycle transition ilegal | Ditolak dan governance audit tercatat | GovernanceValidationTest | PASS - REJECTED |
| L-034 | Finance | Bayar invoice cancelled | Ditolak | SupplierPaymentTest | PASS - REJECTED |
| L-035 | Finance | Bayar invoice already paid | Ditolak | SupplierPaymentTest | PASS - REJECTED |
| L-036 | Finance | Payment nol/negatif | Ditolak | SupplierPaymentService | PASS - REJECTED |
| L-037 | Purchasing | PR duplicate product | Ditolak | Request/migration unique | PASS - REJECTED |
| L-038 | Purchasing | PO tanpa item | Ditolak | PurchaseTest | PASS - REJECTED |
| L-039 | Purchasing | Procurement letter inactive | Ditolak | PurchaseTest | PASS - REJECTED |
| L-040 | Kasir | Produk wajib resep tanpa approval/resep | Ditolak | SaleTest | PASS - REJECTED |

## Section M - Dashboard And Report

| ID | Role | Precondition / Action | Expected | Actual / Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| M-001 | Manager | KPI PR berubah sesuai fixture | Count/status konsisten | ProcurementDashboardTest | PASS |
| M-002 | Manager | KPI PO/GR berubah | Ordered/partial/over/under konsisten | ProcurementDashboardTest | PASS |
| M-003 | Manager | KPI invoice/payment berubah | Outstanding dan settlement konsisten | ProcurementDashboardTest | PASS |
| M-004 | Manager | KPI supplier return/CN berubah | Lifecycle count konsisten | ProcurementDashboardTest | PASS |
| M-005 | Manager | Dashboard sales/inventory | Cards, charts, tables tersedia | AnalyticsTest | PASS |
| M-006 | Manager | Customer return BI | KPI aging dan net impact tersedia | AnalyticsTest, ReportTest | PASS |
| M-007 | User | Filter branch/date | Data terisolasi dan invalid branch ditolak | ProcurementDashboardTest | PASS |
| M-008 | User | PDF dataset kecil | File PDF nonblank | ImportExportTest, REG-REP | PASS |
| M-009 | User | Excel dataset besar | Semua baris dan last row dipertahankan | ImportExportTest | PASS |
| M-010 | User | Preview dan print | Output serta reprint tersedia | ReceiptPrintTest | PASS |
| M-011 | Auditor | Document Registry | Versi immutable, download, count tersedia | DocumentRegistryTest | PASS |
| M-012 | Auditor | Audit export/report | Filter dan format tercatat | ReportGovernanceTest | PASS |
| M-013 | Manager | Supplier 360/statement | Existing sources teragregasi readonly | SupplierAccountStatementTest | PASS |
| M-014 | User | PDF sinkron 5.000 baris | Tidak OOM/timeout/blank | V1.1 AAD: fail-fast eksplisit; Excel 5.001 row lengkap tanpa truncation | PASS - ACCEPTED OPERATING MODEL |

## Section N - Final Business Review

| ID | Review | Expected | Evidence | Status |
| --- | --- | --- | --- | --- |
| N-001 | Workflow | Lifecycle normal dan invalid transition benar | REG-ALL dan governance tests | PASS |
| N-002 | Business Rule | Entity inactive tidak dapat dipakai transaksi | V1.1 request/service bypass regression | PASS |
| N-003 | Inventory | Damaged/expired tidak menjadi stock operasional biasa | V1.1 atomic rejection dan query consistency | PASS |
| N-004 | Financial | Nilai turunan tidak melebihi source | V1.1 source ceiling dan partial-value consistency | PASS |
| N-005 | Dashboard | KPI membaca source transaction readonly | REG-REP | PASS |
| N-006 | Audit | Lifecycle, export, print, security tercatat | REG-ALL, REG-REP | PASS |
| N-007 | Reporting | PDF/Excel/print stabil pada required tiers | PDF bounded fail-fast; Excel large dataset lengkap | PASS |
| N-008 | Data orphan | Tidak ada orphan pada local snapshot | DB-35 | PASS |
| N-009 | Negative stock | Tidak ada negative stock pada local snapshot | DB-35 | PASS |
| N-010 | Negative outstanding | Tidak ada negative outstanding/debt | DB-35 | PASS |
| N-011 | Existing financial mismatch | Tidak ada mismatch pada data existing | DB-35 | PASS |

## Bug Register

| ID | Type | Severity | Finding | Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| BS-001 | Business / Security | **Critical** | Produk inactive diterima oleh PR dan POS bila request langsung melewati option UI. | REG-PATCH, PR/Purchase/Sale/API regression | **CLOSED / PASS** |
| BS-002 | Inventory | **Critical** | Item Goods Receiving `damaged`/`hold` selalu diposting ke stock normal. | REG-PATCH, Purchase regression | **CLOSED / PASS** |
| BS-003 | Financial | **Critical** | Credit Note dapat melebihi nilai supplier return dan memperbesar ledger/financial source. | REG-PATCH, CreditNote/ReturnOrder regression | **CLOSED / PASS** |
| BS-004 | Business | **High** | Supplier inactive dapat dipakai untuk membuat PO melalui request langsung. | REG-PATCH, Purchase regression | **CLOSED / PASS** |
| BS-005 | Inventory | **High** | Goods Receiving menerima tanggal expired lampau dan menambah stock expired tanpa disposition. | REG-PATCH, dashboard/report regression | **CLOSED / PASS** |
| PERF-002 | Reporting | **High** | PDF sinkron 5.000 baris OOM pada 768 MB. | P-EXPORT, AAD-ERP-PATCH-002-001 | **CLOSED / AAD / PASS** |
| BUILD-001 | Performance | Low | Bundle JavaScript 817,70 kB memunculkan Vite chunk warning. | BUILD | OPEN / NONBLOCKING |

### Open Defect Count

| Critical | High | Medium | Low |
| ---: | ---: | ---: | ---: |
| 0 | 0 | 0 | 1 |

## Root Cause Analysis

RCA berikut adalah historical root cause version 1.0. Corrective action dan
prevention evidence lengkap tercatat pada ERP-PATCH-002; seluruh RCA berstatus
**CLOSED**.

### RCA-001 - Active Status Guard Only Exists In UI Queries

- Controller option queries memfilter `MedicineStatus::Active` dan
  `SupplierStatus::Active`.
- Form Request hanya memeriksa bahwa ID ada dan belum soft-deleted.
- `PurchaseRequestService`, `PurchaseService`, dan `SaleService` mengambil model
  dengan `findOrFail()` tanpa invariant active.
- Akibatnya request langsung dapat melewati filter tampilan.

### RCA-002 - Receiving Condition Is Metadata Only

- `item_condition` menerima `good`, `hold`, dan `damaged`.
- Condition disimpan pada `goods_receipt_items`.
- Semua condition memanggil `receiveItem()` yang selalu menjalankan
  `InventoryEngine::increase()` ke stock yang sama.
- Checklist `check_not_damaged` tidak divalidasi terhadap condition item.

### RCA-003 - No Expiry Disposition At Receiving Boundary

- Receive memvalidasi format tanggal, tetapi tidak menolak tanggal sebelum hari ini.
- Expired date diteruskan langsung ke `InventoryEngine::increase()`.
- POS/FEFO mengecualikan batch expired, tetapi dashboard, stock table, dan inventory
  valuation tetap menerima row tersebut tanpa quarantine/disposition.

### RCA-004 - Credit Note Validates Positivity, Not Source Ceiling

- Registration hanya memastikan nominal lebih besar dari nol.
- Tidak ada perbandingan `initial_amount` terhadap return value atau outstanding
  credit source yang dikunci.
- Ledger dan financial recording menerima nominal input tersebut sebagai source
  valid.

### RCA-005 - Synchronous PDF Memory Amplification

- PhpSpreadsheet membangun workbook dan PDF writer membutuhkan representasi dokumen
  besar di memory.
- Pada 5.000 row, proses mencapai batas 768 MB sebelum output selesai.
- Truncation tidak dipakai, sehingga data tidak diam-diam hilang, tetapi export gagal.

## Business Impact

| Defect | Business Impact |
| --- | --- |
| BS-001 | Produk yang dinonaktifkan karena discontinued, recall, atau governance dapat tetap diminta dan dijual melalui crafted request. |
| BS-002 | Barang rusak/hold dapat tercampur dengan sellable stock dan berpotensi terjual kepada pasien. |
| BS-003 | Saldo supplier credit, financial record, dan settlement dapat lebih besar dari transaksi sumber. |
| BS-004 | Procurement dapat dilakukan ke supplier yang dinonaktifkan karena compliance atau operasional. |
| BS-005 | Stock expired masuk inventory normal, mengganggu valuation/KPI dan memerlukan koreksi manual. |
| PERF-002 | Report besar dapat timeout/OOM dan tidak tersedia saat dibutuhkan operasional/audit. |

## Architecture Decisions And Requirement Gaps

| ID | Decision | Result |
| --- | --- | --- |
| AD-001 | Multi-supplier product direpresentasikan melalui `ProductSupplier` dan `ProductPriceHistory`. | ACCEPTED EXISTING DESIGN |
| AD-002 | Three-way quantity mismatch bersifat visible dan nonblocking. | ACCEPTED EXISTING BUSINESS RULE |
| AD-003 | F.O.C dapat dicatat sebagai PO line dengan unit price nol; stock bertambah, financial amount nol. | ACCEPTED EXISTING DESIGN |
| AD-004 | Satu Supplier Payment terhubung ke satu Supplier Invoice; bulk multi-invoice payment tidak tersedia. | ACCEPTED EXISTING DESIGN, BA baru bila diperlukan |
| AD-005 | Goods Receiving menambah stock pada branch PO dan tidak memilih warehouse per receipt. | ACCEPTED EXISTING DESIGN, BA baru bila diperlukan |
| AD-006 | Receipt hanya memposting condition `good`; non-good dan expired-at-receipt ditolak sebelum inventory mutation. | ACCEPTED REMEDIATION |
| AD-007 | PDF sinkron dibatasi 2.000 data row; large dataset memakai filter atau XLSX lengkap tanpa truncation. | ACCEPTED OPERATING MODEL |

## Regression Summary

| Verification | Result |
| --- | --- |
| Full unit/feature/integration suite | PASS: 395 tests, 3.019 assertions, 0 failure |
| Full suite duration | 231,75 detik |
| ERP-PATCH-002 dedicated | PASS: 6 tests, 84 assertions |
| Affected focused regression | PASS: 95 tests, 0 failure |
| SQLite isolated positive probes | PASS: 20+30+50, F.O.C, multi-supplier |
| Post-patch negative probes | PASS: inactive entities, non-good/expired receive, over-value Credit Note rejected |
| Large export probes | PASS: PDF 5.001 explicit rejection; Excel 5.001 complete |
| MySQL read-only integrity | PASS: 35 checks, 0 anomaly |
| Migration status | PASS: 67 ran, 0 pending |
| Vite production build | PASS: 88 modules, 7,94 detik; nonblocking 817,70 kB warning |
| Blade compile | PASS |
| Composer validate strict | PASS |
| Post-fix regression | **PASS** |

## Data Integrity Snapshot

MySQL lokal berisi 1 supplier, 1 medicine, 0 PR, 1 PO, 0 Goods Receipt, 0 Supplier
Invoice, 0 Supplier Payment, 0 Return, 0 Credit Note, 2 Sales, 1 stock row, 3 stock
movements, dan 2 financial records. Seluruh 35 check menghasilkan nol untuk orphan,
negative balance/stock, arithmetic mismatch, serta duplicate document key.

Snapshot lokal tidak membuktikan skala produksi. Variasi transaksi berasal dari
fixture regression dan probe isolated yang tidak menyentuh database lokal.

## Remediation Closure

1. Active invariant diterapkan pada Form Request, controller preview, API catalog,
   dan service boundary PR, PO, serta POS: **DONE**.
2. Hanya receipt condition `good` dapat diposting; non-good ditolak secara atomic:
   **DONE**.
3. Expired-at-receipt ditolak dan operational queries mengecualikan expired stock:
   **DONE**.
4. Return Order subtotal dikunci sebagai Credit Note source ceiling: **DONE**.
5. Affected scenarios, full regression, DB-35, build, Blade, dan Composer dijalankan
   ulang: **DONE**.
6. `PERF-002` ditutup melalui operating model export besar AAD: **DONE**.

## Production Readiness

| Gate | Decision |
| --- | --- |
| Core normal workflow | PASS |
| Full regression | PASS |
| Current local data integrity | PASS |
| Negative business invariants | PASS |
| Inventory safety | PASS |
| Financial source ceiling | PASS |
| Large PDF operating model | PASS / ACCEPTED |
| Critical defects closed | YES |
| High defects closed | YES |
| Production Ready | **YES** |
| Ready for ERP-CERT-001 | **YES** |

## Change Verification

| Guardrail | Result |
| --- | --- |
| Source code change by ERP-BS-001 | NONE |
| Migration/database structure change | NONE |
| Business rule/workflow change | NONE |
| API/route/controller/service change | NONE |
| New engine | NONE |
| Operational MySQL mutation | NONE; audit read-only |
| Isolated probe persistence | NONE; SQLite in-memory |
| Documentation change | ERP-BS-001 register and documentation indexes/status only |
| ERP-PATCH-002 source change | Additive boundary guards, query consistency, UI validation, dan regression test |
| ERP-PATCH-002 migration | NONE |
| ERP-PATCH-002 new engine | NONE |

## Final Recommendation

**ERP-BS-001 Version 1.1: PASS**

**Final Decision: PROCEED TO ERP-CERT-001**

Version 1.0 tetap tercatat sebagai initial FAIL evidence. Version 1.1 menambahkan
executable closure evidence ERP-PATCH-002: seluruh 3 Critical dan 3 High defect
ditutup, full regression serta integrity gate lulus, dan tidak ada blocker bisnis
terbuka. Aktivasi production traffic tetap mengikuti environment, deployment, dan
approval gate pada ERP-CERT-001.
