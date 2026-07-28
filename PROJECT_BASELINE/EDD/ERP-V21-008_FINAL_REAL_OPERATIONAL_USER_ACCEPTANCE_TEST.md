# ERP-V21-008 Final Real Operational User Acceptance Test

Version: Enterprise ERP v2.1  
UAT date: 2026-07-22  
Runtime: PHP 8.3.31  
Database: `apotek_v21_greenfield_cert_20260719_001`  
Method: local live business database, history-preserving  
Final decision: PASS WITH RECOMMENDATION

## 1. Executive Summary

REAL-UAT dijalankan sebagai cerita operasional apotek pada database live yang
sudah berisi histori Greenfield Certification. Tidak ada `migrate:fresh`,
`truncate`, reset database, atau migration yang dijalankan. Seluruh transaksi
baru dipertahankan sebagai histori bisnis.

Sembilan persona menyelesaikan 83 skenario operasional dan 28 gate bisnis dalam
159,71 detik. Cerita mencakup shift dan kas, near-expiry, FEFO multi-batch,
penjualan cash/QRIS/transfer, retur pelanggan, retur supplier, PR, PO, receiving,
faktur, pembayaran, stock adjustment, stock opname, transfer gudang, closing,
dashboard, laporan, dan audit.

UAT menemukan delapan defect UX/performance/presentation. Seluruhnya diperbaiki
dan diuji ulang. Tidak tersisa defect Critical, High, atau Medium. Audit akhir
meluluskan 19 dari 19 permukaan UI, 29 dari 29 gate integritas global, 12 dari
12 gate integritas pasca-UAT, serta 562 test dengan 4.774 assertion pada PHP
8.3.31.

Keputusan `PASS WITH RECOMMENDATION` diberikan karena tiga tindak lanjut
non-blocking: konfigurasi kebijakan harga live masih perlu keputusan manajemen,
bundle JavaScript utama melewati warning 500 kB, dan beberapa kontrol
kondisional masih memerlukan asosiasi label formal yang lebih kuat.

## 2. User Persona

| Persona | Akun live | Aktivitas utama | Hasil |
| --- | --- | --- | --- |
| Purchasing | `purchasing@apotek.local` | PR, PO, dashboard pengadaan | PASS |
| Warehouse Staff | `warehouse@apotek.local` | Receiving, retur, adjustment, transfer | PASS |
| Warehouse Supervisor | `supervisor@apotek.local` | Persetujuan stok dan opname | PASS |
| Finance | `finance@apotek.local` | Faktur, pembayaran, Nota Kredit, void | PASS |
| Cashier | `cashier@apotek.local` | POS, metode bayar, retry, closing | PASS |
| Pharmacist | `pharmacist@apotek.local` | Review batch dan retur pelanggan | PASS |
| Store Manager | `supervisor@apotek.local` | Approval, kas, kontrol operasional | PASS |
| Owner | `owner@apotek.local` | Dashboard, analitik, laporan | PASS |
| Auditor | `owner@apotek.local` | Audit trail, timeline, rekonsiliasi | PASS |

Pemetaan memakai tujuh akun existing. Tidak ada role, permission, atau akun
semu yang dibuat hanya untuk meluluskan UAT.

## 3. Business Story

Urutan Senin-Minggu adalah urutan narasi operasional. Tanggal bisnis dokumen
dikunci ke 2026-07-22 agar evidence deterministik.

| Hari | Cerita operasional | Keputusan sistem | Status |
| --- | --- | --- | --- |
| Senin | Purchasing membuat PR dan PO karena stok jual tidak menghitung batch expired | Approval wajib; PO dapat dipesan setelah approval | PASS |
| Senin | Supplier mengirim 28 dari 30 unit dan satu percobaan batch expired | Receiving parsial diterima; batch expired ditolak | PASS |
| Selasa | Faktur datang dengan tempo 30 hari | Draft tidak dapat dibayar; registrasi, verifikasi, dan awaiting payment wajib berurutan | PASS |
| Selasa | Finance mencoba overpayment, membatalkan draft salah, lalu membayar 40 persen dan melunasi sisanya | Overpayment ditolak; partial dan full settlement benar | PASS |
| Rabu | Customer membeli 15 unit dari dua batch dan menerima diskon manual | FEFO mengambil 10 unit batch 7 hari lalu 5 unit batch 180 hari | PASS |
| Kamis | Customer melakukan retur parsial near-expiry dan retur penuh produk terbuka | Item rusak masuk karantina; produk terbuka dimusnahkan; settlement dan audit terbentuk | PASS |
| Jumat | Supplier menerima retur dan menerbitkan Nota Kredit; klaim lain ditolak | Nota Kredit tunggal diposting; duplikasi ditolak; alasan penolakan tersimpan | PASS |
| Sabtu | Warehouse melakukan adjustment, stock opname, dan transfer | Approval, alasan, sumber, kuantitas, dan identitas batch terjaga | PASS |
| Minggu | Supervisor menutup kas dan shift; Owner dan Auditor melakukan review | Kas, laporan, dashboard, timeline, dan audit dapat direkonsiliasi | PASS |

Dokumen live utama yang terbentuk adalah:

- Sales: `SL-UAT-FEFO-20260722`, `SL-UAT-EXCHANGE-20260722`,
  `SL-UAT-OPENED-20260722`, `SL-UAT-OPENED-EX-20260722`, dan
  `SL-UAT-VOID-20260722`.
- Return: `RT-UAT-CUST-20260722`, `RT-UAT-OPENED-20260722`,
  `RT-UAT-SUP-20260722`, dan `RT-UAT-SUP-REJECT`.
- Procurement: `PR-UAT-20260722`, `PO-UAT-20260722`, `GR-UAT-20260722`,
  dan `INV-UAT-20260722`.
- Inventory: `TRF-UAT-20260722` beserta adjustment dan stock opname UAT.

## 4. Near Expired Review

Enam batch horizon dibuat untuk 90, 60, 30, 15, 7 hari, dan expired. Batch
expired muncul pada monitoring tetapi dikeluarkan dari stok layak jual. Goods
Receiving juga menolak tanggal kedaluwarsa yang sudah lewat.

| Pemeriksaan | Evidence | Hasil |
| --- | --- | --- |
| Horizon 90/60/30/15/7 hari | Enam batch `UAT-EXP-*` tersedia | PASS |
| Boundary expired | `UAT-EXP-OLD` tidak ada pada sellable stock | PASS |
| Pengetahuan kasir | POS menampilkan warning kebijakan dan stok hanya dari batch layak jual | PASS |
| Pengetahuan supervisor | Monitoring kedaluwarsa dan approval tersedia | PASS |
| Diskon manual | Diskon Rp7.500 tersimpan pada transaksi FEFO | PASS |
| Audit dan financial | Sale, item, movement, financial record, dan audit tersedia | PASS |

Konfigurasi live `dynamic_pricing_near_expiry_tiers` masih `[]`. Sistem dengan
benar tidak menciptakan diskon otomatis tanpa kebijakan yang disetujui. POS kini
menampilkan warning ketika ambang approval belum dikonfigurasi. Aktivasi tier
near-expiry harus mengikuti keputusan manajemen, SOP farmasi, dan batas margin.

## 5. Dynamic Pricing Review

| Skenario | Cara verifikasi | Hasil operasional |
| --- | --- | --- |
| Diskon manual | Transaksi live FEFO | Diterapkan, tercetak, diaudit, dan masuk financial |
| Promotion existing | `PromotionService` dan full regression | Promo ditangguhkan ke service existing; tidak ada engine duplikat |
| Member | Policy simulation dan dynamic pricing regression | Menggunakan membership existing; default live belum diaktifkan |
| Hari Raya/campaign | Configured campaign contract | Tidak aktif tanpa konteks campaign yang disetujui |
| Clearance | Configured clearance contract | Tidak aktif tanpa konfigurasi dan sumber konteks resmi |
| Bundle | Configured bundle contract | Tidak aktif tanpa konfigurasi dan sumber konteks resmi |
| Promo bertabrakan | Priority regression | Pemenang deterministik mengikuti `dynamic_pricing_priority`; kandidat kalah tetap dijelaskan |
| Replay | Live dynamic pricing validation | Snapshot tidak dihitung ulang dengan aturan saat ini |

Live dynamic pricing validation untuk `SL-V21-DP-LIVE-20260717-001` berstatus
PASS: shadow difference 0, replay tidak reevaluate, movement -2, financial
Rp21.900, dan tier sementara dipulihkan. Policy simulation menjalankan 16
skenario dalam 15,465 detik dengan 0 write query dan seluruh 18 quality gate
read-only PASS.

UAT tidak membuat promo Hari Raya, clearance, atau bundle palsu. Implementasi
aktual mendefinisikan ketiganya sebagai configured internal context yang default
nonaktif. Menyalakannya tanpa sumber kebijakan resmi akan menjadi perubahan
business rule dan berada di luar mandat REAL-UAT.

## 6. Multi Batch Review

Penjualan 15 unit membuktikan urutan FEFO berikut:

| Urutan | Batch | ED relatif | Qty |
| ---: | --- | --- | ---: |
| 1 | `UAT-FEFO-007` | 7 hari | 10 |
| 2 | `UAT-FEFO-180` | 180 hari | 5 |

Dua Sale Item dan dua Stock Movement terbentuk dengan batch yang sama. Receipt,
financial record, pricing snapshot, batch lifecycle snapshot, dan audit merujuk
ke transaksi yang sama. Stok karantina dan expired tidak ikut dipilih FEFO.

## 7. Customer Return Review

| Kasus | Perilaku aktual | Status |
| --- | --- | --- |
| Retur parsial near-expiry/rusak | Approval, inspeksi, karantina, settlement | PASS |
| Retur penuh produk terbuka | Approval, inspeksi, disposition destroyed | PASS |
| Barang beda invoice | Validation 422 sebelum dokumen dibuat | PASS |
| Barang beda batch | Item dikunci ke Sale Item sumber dan batch aktual | PASS |
| Checklist tidak lengkap | Validation 422 | PASS |
| Self approval | Ditolak 403 | PASS |
| Exchange lebih mahal/murah | Settlement menunjukkan tambahan bayar atau refund difference | PASS |
| Barang expired | Tidak dapat berasal dari penjualan baru karena expired tidak sellable | PASS |

Form retur sekarang memuat item sumber setelah invoice atau Goods Receiving
dipilih. Perubahan ini menghilangkan beban data besar tanpa mengubah aturan
eligibility, approval, inspection, settlement, atau stock disposition.

## 8. Supplier Return Review

Jalur supplier accepted menyelesaikan create, submit, approval, send, receive,
Nota Kredit, duplicate guard, dan complete. Jalur supplier rejected menyimpan
alasan dan tidak memposting stock out. Nota Kredit membentuk jejak financial dan
tidak dapat diregistrasi dua kali untuk retur yang sama.

Implementasi aktual memakai Nota Kredit sebagai penyelesaian supplier return.
Tidak terdapat workflow first-class terpisah untuk replacement shipment atau
cash refund supplier pada surface ini; UAT tidak menciptakan workflow baru.
Kebutuhan tersebut harus melalui analisis bisnis terpisah apabila kelak diminta.

## 9. Warehouse Review

- Adjustment minus melebihi stok ditolak.
- Adjustment masuk menyimpan sumber dan alasan.
- Stock opname memerlukan approval supervisor.
- Transfer melalui create, approve, ship, dan receive.
- Transfer mempertahankan batch serta menghasilkan qty tujuan 2 unit.
- Karantina tidak muncul sebagai sellable stock.
- Produk terbuka diarahkan ke pemusnahan, bukan kembali ke stok.
- Snapshot stok final sama dengan akumulasi ledger dan tidak ada stok negatif.

## 10. Finance Review

Metode penjualan live mencakup cash, QRIS, dan transfer. Histori database tetap
mencakup variasi transaksi Greenfield sebelumnya. Supplier invoice membuktikan
tempo, draft, register, verify, awaiting payment, partial payment, full payment,
overpayment rejection, cancellation, dan settlement.

Void penjualan memulihkan stok dan membentuk Sale Void movement. Customer
return dan supplier credit note memiliki financial trace. Verifikasi global
menemukan 4.736 financial record tanpa mismatch terhadap transaksi terkait.

## 11. Dashboard Review

Owner membuka Dashboard, Analitik, Monitoring Kedaluwarsa, Dashboard Pengadaan,
Dashboard Retur, dan Laporan. Seluruh endpoint memberi status 200 dan data
berasal dari transaksi existing. Dashboard tidak melakukan mutasi.

Istilah yang masih campuran telah diterjemahkan, antara lain Ringkasan
Eksekutif, Alur Pengadaan, Kesehatan Operasional, Kinerja Supplier, Umur Faktur,
dan Informasi Produk. Print dashboard memakai wording yang sama.

Owner dapat melihat revenue, margin/profit, stok, near-expiry, supplier, dan
outstanding melalui dashboard/analitik/report yang tersedia. Keputusan harga
otomatis tetap memerlukan konfigurasi policy yang disetujui.

## 12. Auditor Review

Auditor memverifikasi Sale, Return, Stock Movement, Financial Record, approval,
batch timeline, dan document number. Hasil akhir:

- 5 dari 5 Sales UAT memiliki audit.
- 4 dari 4 Return UAT memiliki audit.
- Rekonsiliasi Sales Audit dry-run memilih 0 transaksi yang hilang.
- Duplicate historical reconciliation berjumlah 0.
- Seluruh dokumen UAT tersimpan tepat satu kali.
- Tidak ada orphan Sale Item, Return Item, PO Item, atau GR Item.
- Business fingerprint sebelum dan sesudah audit read-only identik.

## 13. UX Review

Audit server-rendered dilakukan pada 19 permukaan untuk desktop, tablet, dan
mobile contract: viewport, responsive grid/breakpoint, overflow table, control,
tooltip, loading copy, empty button, dialog semantics, dan bahasa.

| Area | Hasil |
| --- | --- |
| Button dan command | Tidak ada tombol kosong; command utama jelas | PASS |
| Modal/dialog | Dialog retur memiliki semantics; error/loading state tersedia | PASS |
| Warning | Warning policy pricing tampil saat konfigurasi belum lengkap | PASS |
| Tooltip | Seluruh 19 surface memiliki tooltip contract | PASS |
| Table | Tidak ada tabel yang keluar dari responsive wrapper | PASS |
| Search/filter/pagination | Contract tersedia pada daftar operasional | PASS |
| Loading/toast/validation | State tersedia dan negative case memberi status yang tepat | PASS |
| Bahasa | `lang=id`; istilah operasional Inggris terdeteksi 0 | PASS |
| Desktop/tablet/mobile | Viewport dan responsive contract PASS | PASS WITH NOTE |

Browser interaktif aplikasi menolak URL HTTP lokal karena kebijakan keamanan
credential. UAT tidak melewati proteksi tersebut. Oleh karena itu visual
interaction screenshot lintas viewport perlu diulang pada staging HTTPS.
Receipt PDF telah dirender dan diperiksa visual: satu halaman, tidak terpotong,
tidak overlap, dan QR Faktur terbaca secara layout.

## 14. Usability Review

Temuan usability terbesar adalah halaman Retur yang mengirim seluruh item
historis ke HTML awal. User harus menunggu sangat lama sebelum dapat memilih
invoice. Form sekarang membuka cepat dan mengambil item hanya setelah sumber
dipilih, sesuai cara kerja pegawai apotek.

Wording status, audit action, dashboard, report, return, purchase, dan receipt
telah diseragamkan dalam Bahasa Indonesia. Approval tetap meminta alasan. Retry,
double click, wrong invoice, missing checklist, self approval, overpayment, dan
qty ekstrem memberi respons eksplisit tanpa membuat data ganda.

Pegawai baru masih memerlukan SOP untuk menentukan tier near-expiry, diskon
member, campaign, clearance, dan bundle. Sistem sengaja tidak menebak kebijakan
tersebut.

## 15. Finding Register

| ID | Severity awal | Finding | Perbaikan | Status |
| --- | --- | --- | --- | --- |
| UAT-UX-001 | High | Halaman Retur 58-76 detik dan sekitar 1,7 MB | Lazy source-item endpoint, cache dan state async | CLOSED |
| UAT-PERF-002 | High | Sale batch history 13 detik dan 3.604 query | Bounded checkpoint, bulk reference index | CLOSED |
| UAT-PERF-003 | High | Formatter/System Setting memicu query berulang | Scoped formatter dan bulk default seeding | CLOSED |
| UAT-PERF-004 | High | Harga customer type pada POS N+1 | Reuse eager-loaded prices dan rules | CLOSED |
| UAT-PRINT-005 | Medium | Footer receipt pindah ke halaman kedua | Tinggi kertas thermal dihitung dengan safety spacing | CLOSED |
| UAT-UX-006 | Medium | Istilah UI/print campuran Indonesia-Inggris | Lokalisasi konsisten tanpa mengubah raw code | CLOSED |
| UAT-UX-007 | Medium | Policy aktif terlihat aman walau threshold/tier kosong | Warning operasional pada POS | CLOSED |
| UAT-TEST-008 | Low | Tiga assertion masih memakai copy lama | Kontrak test diselaraskan dengan output Indonesia | CLOSED |
| UAT-A11Y-009 | Low | Sebagian kontrol kondisional belum punya asosiasi label formal | Dicatat untuk hardening aksesibilitas | OPEN RECOMMENDATION |
| UAT-PERF-010 | Low | Bundle Vite utama 817,87 kB | Code splitting direkomendasikan | OPEN RECOMMENDATION |

Open Critical: 0. Open High: 0. Open Medium: 0.

## 16. Root Cause Analysis

### Return initial load

Controller menanam hingga 500 Sale Item dan 500 Goods Receiving Item ke halaman
awal. Relasi historis memperbesar HTML dan waktu query. Data sumber sekarang
diambil on-demand melalui route additive `returns/source-items`, tetap dibatasi
permission, branch, dan dokumen sumber.

### Batch lifecycle N+1

Setiap mutasi menyusun ulang graph traceability penuh dan mengulang hingga enam
query referensi untuk movement historis. Snapshot sekarang memakai checkpoint
terbatas dan reference index bulk; graph penuh hanya dibuat saat eksplisit
diminta untuk profile/traceability.

### Settings and formatter N+1

Formatter dibuat berulang dan `seedDefaults()` mengecek key satu per satu.
Formatter sekarang scoped per request dan key existing dibaca secara bulk.

### POS product pricing N+1

Perhitungan kartu produk mengulang query harga/customer type per produk. Pricing
engine sekarang memakai relasi harga yang sudah eager-loaded dan rules dihitung
sekali per request.

### Thermal PDF split

Estimasi tinggi kertas tidak memasukkan seluruh divider, section, dan footer.
Dompdf memindahkan footer sebagai blok utuh ke halaman kedua. Safety spacing
ditambah tanpa mengubah isi atau engine print.

## 17. Regression Summary

| Gate | Runtime/result | Status |
| --- | --- | --- |
| Real operational story | 83 scenario, 28 assertion, 159,71 detik | PASS |
| Dynamic pricing live | Shadow difference 0; replay stable; config restored | PASS |
| Policy simulation live | 16 scenario; 0 write query; 18 gate read-only | PASS |
| Surface audit | 19/19 route dan UX contract | PASS |
| Global integrity | 29/29 | PASS |
| Post-UAT integrity | 12/12 | PASS |
| Targeted regression | 11 test, 170 assertion | PASS |
| Full PHPUnit | 562 test, 4.774 assertion, 14:35 | PASS |
| PHP lint | 806 file pada PHP 8.3.31 | PASS |
| JavaScript syntax | 10 file | PASS |
| Vite production build | 88 module, 29,63 detik | PASS WITH WARNING |
| Receipt PDF | 25.060 byte, valid PDF, 1 halaman | PASS |
| `git diff --check` | Tidak ada whitespace error | PASS |

Full regression attempt pertama menemukan tiga assertion copy lama. Setelah
kontrak test diperbaiki, full regression kedua selesai dengan exit code 0.
Attempt pertama disimpan sebagai evidence, bukan dihapus.

## 18. Recommendation

1. Tetapkan dan approve `dynamic_pricing_near_expiry_tiers`,
   `dynamic_pricing_approval_thresholds`, member, campaign, clearance, dan
   bundle sebelum user mengharapkan diskon otomatis. Jangan aktifkan tanpa SOP,
   margin floor, periode efektif, dan PIC approval.
2. Pecah bundle JavaScript dengan dynamic import/manual chunks pada sprint
   performa berikutnya. Build saat ini tetap valid dan gzip 250,71 kB.
3. Tambahkan `for`/`id` atau `aria-label` pada kontrol kondisional yang masih
   mengandalkan label visual.
4. Ulangi visual interaction matrix desktop/tablet/mobile pada staging HTTPS
   agar screenshot, keyboard traversal, focus order, dan touch target dapat
   menjadi evidence formal.
5. Pertahankan lazy source-item, bounded batch checkpoint, dan query-count
   regression sebagai guardrail permanen.

## 19. Final Decision

| Quality gate | Hasil |
| --- | --- |
| Seluruh business story selesai | YES |
| Seluruh user persona selesai | YES |
| Critical UX issue terbuka | NO |
| High UX issue terbuka | NO |
| Workflow membingungkan terbuka | NO |
| Business logic membingungkan terbuka | NO |
| Financial mismatch | NO |
| Inventory mismatch | NO |
| Batch mismatch | NO |
| Reporting mismatch | NO |
| Dashboard mismatch | NO |
| Audit mismatch | NO |
| Full regression PASS | YES |

**Certification Decision: PASS WITH RECOMMENDATION**

ERP v2.1 terbukti benar secara teknis dan bisnis untuk alur yang tersedia,
menjaga histori live, serta dapat digunakan oleh persona operasional tanpa
defect Critical, High, atau Medium yang terbuka. Rekomendasi tersisa tidak
mengubah business rule dan harus ditangani sebagai configuration readiness,
accessibility hardening, bundle optimization, dan visual validation pada HTTPS.

## Evidence Register

Evidence dipertahankan di
Local non-release evidence bundle
`storage/greenfield-certification/20260719-001/evidence`:

- `ERP-V21-008_real_uat_story.json`
- `ERP-V21-008_real_uat_story_attempt_1.json`
- `ERP-V21-008_global_integrity_verification.json`
- `ERP-V21-008_post_uat_integrity.json`
- `ERP-V21-008_surface_audit.json`
- `ERP-V21-008_surface_performance.json`
- `ERP-V21-008_sale_performance_after.json`
- `ERP-V21-008_print_performance.json`
- `ERP-V21-008_sales_receipt_sample.pdf`
- `ERP-V21-008_full_regression.txt`
- `ERP-V21-008_full_regression_attempt_1.txt`
- `ERP-V21-008_php_lint.json`

Dynamic pricing dan policy evidence berada di root storage sertifikasi:

- `app/erp-v21-004-dynamic-pricing-live-validation.json`
- `app/erp-v21-006-policy-simulation-live-validation.json`

## Change And Compatibility Statement

Perubahan source hanya memperbaiki defect yang ditemukan: lazy loading Return,
query batching/caching, bounded batch evidence, policy disclosure, lokalisasi,
dan tinggi receipt PDF. Regression coverage ditambahkan pada Return, Sale,
Receipt, Batch Lifecycle, Formatter, System Setting, Audit, dan Dashboard.

Tidak ada migration, reset, truncate, schema change, perubahan enum value,
perubahan financial rule, perubahan inventory rule, atau perubahan approval
workflow. Route existing tidak diubah; satu endpoint GET read-only ditambahkan
untuk memuat item sumber Retur secara on-demand. Database live dan seluruh
histori hasil UAT dipertahankan.
