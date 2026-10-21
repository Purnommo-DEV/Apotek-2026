# ERP v2.4 Final Enterprise Full System Verification

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V24-FINAL-001 |
| Produk | Enterprise ERP v2.0 sampai v2.4 |
| Jenis | Final QA, Stability, Integrity Certification |
| Tanggal verifikasi | 9 September 2026 |
| Zona waktu | Asia/Jakarta |
| Branch | `codex/erp-v2.3-official-document-templates` |
| Commit dasar | `4615f62` |
| Baseline yang diuji | Commit dasar beserta seluruh perubahan working tree ERP v2.3/v2.4 saat ini |
| Database business baseline | MySQL lokal, read-only untuk audit integritas |
| Database destructive test | Database disposable dan clone terisolasi |
| Status | PASS |

## 1. Executive Summary

Final system verification telah dijalankan terhadap baseline aktual Enterprise ERP v2.0 sampai v2.4. Pengujian mencakup static analysis, build, seluruh automated regression, core ERP, procurement, sales, inventory, financial, Document Platform, empat Surat Pesanan, konfigurasi v2.4, snapshot, signature, numbering stress, concurrency, security, browser E2E, UX, backup, dan recovery.

Seluruh pengujian destruktif, stress, concurrency, serta browser yang melakukan mutasi dijalankan pada database disposable. Live business database hanya dibaca untuk menghitung data, memeriksa integritas, dan memverifikasi recovery baseline. Tidak dilakukan `migrate:fresh`, `truncate`, `rollback`, penghapusan histori, atau mutasi transaksi pada live business database.

Hasil utama:

| Area | Hasil |
| --- | --- |
| Full automated regression | PASS, 647 test dan 5.534 assertion |
| Defect terbuka Critical / High / Medium | 0 / 0 / 0 |
| Composer security audit | PASS, 0 advisory |
| NPM security audit | PASS, 0 vulnerability |
| Financial integrity | VERIFIED, 0 mismatch |
| Inventory integrity | VERIFIED, 0 corruption |
| Document integrity | VERIFIED, 0 artifact hilang atau checksum mismatch |
| Empat Surat Pesanan | PASS untuk Preview, PDF, XLSX, dan Browser Print |
| Numbering 100 / 500 / 1.000 / 2.000 | PASS, seluruh nomor unik |
| Browser E2E | PASS pada desktop, tablet, dan mobile |
| Recovery baseline | VERIFIED, archive dan checksum valid |

Lima defect nyata ditemukan selama certification. Tiga temuan berseverity High terkait dependency dan ketersediaan runtime recovery archive, serta dua temuan berseverity Medium terkait UX modal Surat Pesanan. Seluruhnya telah diperbaiki, diregresi, dan direplay sampai PASS.

Laravel Pint repository-wide masih menemukan ketidakkonsistenan format pada 19 file baseline yang tidak diubah dalam perbaikan ini. Temuan tersebut diklasifikasikan Low karena tidak memengaruhi correctness, integrity, security, atau operability. File PHP yang disentuh pada verification ini telah lulus Pint terfokus. Sesuai absolute rule, file baseline tidak diformat massal hanya untuk menghasilkan perubahan.

Keputusan certification adalah **PASS** dengan known limitation Low yang terdokumentasi pada Bagian 25.

## 2. Test Environment

### 2.1 Runtime

| Komponen | Versi / nilai |
| --- | --- |
| Sistem operasi | Microsoft Windows |
| Workspace | `D:\Pur\Product\Apotek-2026` |
| PHP | 8.3.31 |
| Composer | 2.9.5 |
| Laravel Framework | 12.62.0 |
| Node.js | 26.3.0 |
| NPM | 11.16.0 |
| Vite | 6.4.3 |
| Database | MySQL |
| Browser E2E | Chromium melalui browser automation |

### 2.2 Database Isolation

| Aktivitas | Database | Perlakuan akhir |
| --- | --- | --- |
| Audit jumlah dan integritas data | Live business database | Read-only, dipertahankan |
| PHPUnit | Test database milik test harness | Diisolasi oleh test suite |
| Concurrency dan stress | Database acak `apotek_con_patch_*` | Dihapus oleh `finally` setelah PASS |
| Browser E2E | Clone `apotek_v24_browser_20260909_033354_d77d97` | Dihapus setelah replay selesai |
| Recovery inspection | Archive baseline lokal | Read-only, checksum diverifikasi |

### 2.3 Live Business Baseline

| Entitas | Jumlah |
| --- | ---: |
| User | 8 |
| Branch | 3 |
| Supplier | 12 |
| Product | 22 |
| Warehouse | 9 |
| Purchase Order | 510 |
| Sales | 2.548 |
| Stock Movement | 5.384 |
| Financial Record | 4.750 |
| Document Platform Document | 8 |
| Document Artifact | 27 |
| Backup registry | 1 |

Jumlah ini hanya dipakai sebagai bukti baseline yang diaudit dan tidak dimutasi oleh certification.

## 3. Full Regression

### 3.1 Static and Build Verification

| Pemeriksaan | Hasil | Bukti |
| --- | --- | --- |
| PHP syntax validation | PASS | 1.219 file PHP, 0 syntax failure |
| JavaScript syntax validation | PASS | 53 file JavaScript, 0 syntax failure |
| Blade compilation | PASS | `php artisan view:cache` selesai tanpa error |
| Laravel Pint terfokus | PASS | Seluruh file PHP yang disentuh pada verification ini bersih |
| Laravel Pint repository-wide | EXECUTED, LOW finding | 19 file baseline memerlukan format; tidak ada correctness failure |
| Composer validation | PASS | `composer validate --strict` valid |
| Composer security audit | PASS | `advisories: []`, `abandoned: []` |
| NPM security audit | PASS | 0 Critical, High, Moderate, Low, dan Info |
| Vite production build | PASS | 88 module berhasil dibangun |
| Git whitespace validation | PASS | `git diff --check` bersih sebelum laporan dibuat |

Peringatan ukuran chunk Vite di atas 500 kB tetap muncul. Build berhasil dan tidak ada asset yang gagal dimuat. Peringatan ini dicatat sebagai peluang optimasi Low, bukan software defect.

### 3.2 Automated Test Suite

Perintah baseline menggunakan PHP 8.3:

```text
php artisan test
```

| Metrik | Hasil |
| --- | ---: |
| Test | 647 passed |
| Assertion | 5.534 |
| Duration | 410,20 detik |
| Failed | 0 |
| Error | 0 |
| Warning | 0 |
| Skipped | 0 yang dilaporkan |
| Exit code | 0 |

Suite penuh dijalankan kembali setelah seluruh fix dan regression tambahan masuk. Expectation tidak dilemahkan, test tidak dihapus, dan security atau validation tidak dibypass.

## 4. Core ERP

Core ERP diverifikasi melalui full suite dan audit read-only terhadap database live.

| Kapabilitas | Hasil | Verifikasi |
| --- | --- | --- |
| Authentication dan session | PASS | Login valid, session lifecycle, dan expired session ditangani fail-closed |
| Authorization | PASS | Permission, direct URL, dan action authorization tetap aktif |
| Role dan Permission | PASS | Seeder serta policy/permission regression lulus |
| Branch scope | PASS | Akses dan data tetap mengikuti branch scope existing |
| User | PASS | User dan actor context tidak mengalami regression |
| Master data | PASS | Product, Supplier, Customer, Warehouse, dan referensi transaksi dapat digunakan |
| Audit trail | PASS | Mutation yang diuji menghasilkan audit dan tidak ada unauthorized mutation |

Tidak ditemukan orphan state, duplicate identifier, atau perubahan business rule pada area core.

## 5. Purchase

Regression procurement mencakup Purchase Request, approval, Purchase Order, receiving, supplier invoice, supplier payment, supplier return, dan credit note. State transition existing tetap linear dan guard terhadap duplicate atau concurrent mutation tetap bekerja.

Verifikasi utama:

- Purchase Request dapat dibuat, diajukan, disetujui, dan dikonversi ke Purchase Order sesuai permission existing.
- Purchase Order mewajibkan `procurement_letter_type` sebelum submit, approval, dan cetak; warning ketidaksesuaian kategori tetap advisory dan tidak menjadi business rule baru.
- Approval dan duplicate request memakai guard existing dan menghasilkan satu terminal state yang konsisten.
- Full, partial, serta concurrent receiving mempertahankan alokasi item dan stock movement.
- Supplier invoice, payment, supplier return, dan credit note tetap terhubung tanpa over-allocation.
- Jalur `Cetak Surat Pesanan` memakai Document Platform operasional dan tidak melewati Regulatory Engine.
- `procurement_letter_type` tetap menjadi Single Source of Truth untuk memilih template.

Hasil akhir Purchase: **PASS**.

## 6. Sales

Full regression mencakup POS, cash, QRIS, mixed payment, credit, down payment, discount, void, refund, customer return, dan receivable payment.

Verifikasi utama:

- Sales dan POS mempertahankan idempotency saat retry atau duplicate submit.
- Payment allocation tidak melebihi nilai transaksi dan settlement terminal tetap konsisten.
- Void, refund, dan customer return tetap menghasilkan financial serta inventory reversal sesuai implementasi existing.
- Multi-item dan batch allocation tetap mengacu pada stock yang tersedia.
- Pada contention POS 10 worker terhadap stock yang sama, 5 transaksi berhasil dan 5 ditolak secara terkontrol karena stock tidak lagi cukup. Tidak ada negative stock atau overselling.
- Nomor Sales pada live baseline tidak memiliki duplikasi.

Hasil akhir Sales: **PASS**.

## 7. Inventory

Regression inventory memvalidasi multi-warehouse, multi-batch, FEFO, receiving, transfer, adjustment, stock opname, quarantine, near-expired, expired, destroy, supplier return, dan customer return.

Audit live database menghasilkan:

| Pemeriksaan integritas | Hasil |
| --- | ---: |
| Negative stock tidak sah | 0 |
| Stock movement arithmetic mismatch | 0 |
| Supplier return over-allocation | 0 |
| Terminal idempotency belum selesai | 0 |

Concurrency terhadap stock row yang sama menyelesaikan 300 operasi secara terkontrol. Skenario sales bersamaan dengan stock opname, transfer, adjustment, dan receiving tidak menghasilkan corruption atau inconsistent terminal state.

Hasil akhir Inventory: **PASS** dan **ZERO STOCK CORRUPTION**.

## 8. Financial

Financial regression mencakup sales total, payment allocation, receivable, supplier payable, partial payment, full settlement, refund, credit note, return settlement, cash session, serta financial record.

Audit live database menghasilkan:

| Pemeriksaan integritas | Hasil |
| --- | ---: |
| Duplicate financial number | 0 |
| Negative credit note tidak sah | 0 |
| Unfinished financial idempotency | 0 |
| Financial mismatch terhadap transaksi | 0 |

Concurrency expense idempotency sebanyak 500 request menghasilkan satu mutation logis per command key. Payment-versus-payment, payment-versus-cash-closing, return-versus-credit-note, dan receiving-versus-invoice selesai tanpa double allocation.

Hasil akhir Financial: **PASS** dan **ZERO FINANCIAL MISMATCH**.

## 9. Document Platform

Enterprise Document Platform diverifikasi dari canonical input sampai artifact:

```text
Purchase Order
  -> Operational Adapter
  -> Template Resolver
  -> Canonical Snapshot
  -> Document Registry
  -> PDF / XLSX / Print HTML
  -> Download / Browser Print
```

| Area | Hasil |
| --- | --- |
| Template Resolver | PASS, memakai jenis surat pada Purchase Order |
| Template Registry | PASS, template pin dapat direproduksi |
| Canonical Snapshot | PASS, hash tersedia dan immutable |
| Document Registry | PASS, document UID unik |
| Artifact | PASS, file dan checksum konsisten |
| PDF | PASS, terisi dan tidak memiliki halaman kosong tambahan |
| XLSX | PASS, print area, merge, image, dan data valid |
| Print Friendly | PASS, endpoint dipanggil dan layout tersedia |
| Batch 100 / 500 / 1.000 | PASS pada automated regression |

Audit live registry:

| Pemeriksaan | Hasil |
| --- | ---: |
| Duplicate document UID | 0 |
| Missing canonical hash | 0 |
| Artifact file missing | 0 |
| Artifact checksum mismatch | 0 |

Tidak dibuat Document Engine baru dan tidak ada perubahan Regulatory Platform untuk memenuhi pengujian ini.

## 10. Surat Pesanan

Empat jenis Surat Pesanan diuji pada clone database representatif melalui UI, kemudian artifact PDF dan XLSX diperiksa secara struktural serta visual.

| Jenis | PO | Nomor dokumen | PDF | XLSX | Browser Print |
| --- | ---: | --- | --- | --- | --- |
| Obat Reguler | 507 | `SP-OBT-202609-000001` | PASS, 1 halaman | PASS | PASS |
| Obat Tertentu / Prekursor | 508 | `SP-PRE-202609-000001` | PASS, 1 halaman | PASS | PASS |
| Alkes | 509 | `SP-ALK-202609-000001` | PASS, 1 halaman | PASS | PASS |
| BMHP | 510 | `SP-BMHP-202609-000001` | PASS, 1 halaman | PASS | PASS |

Verifikasi isi pada seluruh tipe:

- template dipilih dari `procurement_letter_type`, bukan Product Type, Regulatory Assignment, Regulatory Rule, atau nama produk;
- supplier, alamat supplier, item, quantity, nomor, tanggal, APJ, SIPA, logo, dan signature terisi;
- tidak ada blank PDF atau halaman kosong tambahan;
- Reguler, Alkes, dan BMHP memakai layout portrait 612 x 936 point;
- Prekursor memakai layout landscape 792 x 612 point;
- workbook Reguler, Alkes, dan BMHP memakai sheet `SP REG 001`, area `A1:E44`, 21 merge, 2 image, print area `A1:E44`, dan fit 1 x 1;
- workbook Prekursor memakai sheet `SP PRE 001`, area `A1:G32`, 23 merge, 2 image, print area `A1:G32`, dan fit 1 x 1;
- tidak ditemukan formula error pada workbook;
- server menerima request endpoint Browser Print tanpa respons 5xx.

Hasil akhir empat Surat Pesanan: **PASS**.

## 11. Configuration

ERP v2.4 configuration diuji pada Company Profile, Document Configuration, Numbering, dan Signature.

| Konfigurasi | Hasil |
| --- | --- |
| Nama perusahaan / apotek | Dokumen baru membaca nilai terbaru |
| Header dan logo | Tersalin ke snapshot dokumen baru |
| Alamat dan contact | Branch tetap prioritas, profile menjadi fallback existing |
| SIA | Tersedia pada snapshot dan presentasi dokumen |
| APJ, SIPA, STRA | Tetap berasal dari Pharmacist aktif sesuai branch |
| Signature | Tetap berasal dari DocumentSignature existing |
| Template | Tetap diselesaikan Template Resolver existing |
| Stamp | Tetap tidak diaktifkan sesuai keputusan v2.4 |

Mutation test membuktikan perubahan konfigurasi memengaruhi dokumen berikutnya tanpa memutasi dokumen yang sudah terbentuk. Tidak ada tabel, API, workflow, atau Configuration Engine baru.

Hasil akhir Configuration: **PASS**.

## 12. Numbering

Empat sequence tetap independen:

| Jenis | Number type |
| --- | --- |
| Reguler | `regulatory.regular-drug-order` |
| Prekursor | `regulatory.precursor-order` |
| Alkes | `regulatory.medical-device-order` |
| BMHP | `regulatory.bmhp-order` |

Mutation test membuktikan:

- perubahan format langsung mengubah preview dan nomor dokumen berikutnya;
- kenaikan `last_number` menjadi 10 menghasilkan nomor berikutnya 11;
- penurunan counter di bawah sequence aktif ditolak;
- perubahan counter Reguler tidak mengubah counter Prekursor, Alkes, atau BMHP;
- preview yang bertabrakan dengan nomor registry ditolak;
- allocation menggunakan locking dan retry existing.

Hasil stress allocation:

| Attempt | Unique | Duplicate | Corruption | Hasil |
| ---: | ---: | ---: | ---: | --- |
| 100 | 100 | 0 | 0 | PASS |
| 500 | 500 | 0 | 0 | PASS, final sequence 500 |
| 1.000 | 1.000 | 0 | 0 | PASS |
| 2.000 | 2.000 | 0 | 0 | PASS |

Hasil akhir Numbering: **PASS**, tanpa cross-counter contamination.

## 13. Snapshot

Snapshot immutability diuji secara eksplisit pada satu siklus dokumen lama dan dokumen baru:

1. Dokumen pertama dibentuk dengan profil perusahaan, alamat, APJ, SIPA, dan signature aktif.
2. Company address, APJ, SIPA, dan file signature kemudian diubah pada data master test.
3. Snapshot dokumen pertama dibaca ulang.
4. Dokumen kedua dibentuk setelah mutation.

Hasil:

- dokumen pertama mempertahankan alamat perusahaan lama;
- dokumen pertama mempertahankan nama APJ dan SIPA lama;
- dokumen pertama mempertahankan SHA signature lama;
- dokumen kedua memakai nilai konfigurasi dan signature baru;
- canonical hash dokumen lama tidak berubah.

Regression khusus ini lulus dengan 1 test dan 13 assertion, kemudian ikut lulus kembali pada full suite 647 test.

Hasil akhir Snapshot Integrity: **VERIFIED**.

## 14. Signature

Signature PNG aktif diverifikasi pada konfigurasi, canonical snapshot, workbook, dan PDF. File sumber operasional yang digunakan aplikasi tersedia pada storage existing:

```text
D:\Pur\Product\Apotek-2026\storage\app\public\document-signatures\b29ad7fd-5e00-4e53-878f-580bb1407300.png
```

Verifikasi mencakup:

- master signature aktif dapat dibaca dari tab konfigurasi;
- branch/APJ menentukan signature sesuai relasi existing;
- hash signature disimpan pada snapshot;
- image signature muncul pada keempat PDF dan workbook;
- pergantian PNG hanya memengaruhi dokumen baru;
- dokumen lama mempertahankan hash serta asset snapshot lama;
- upload dan authorization tetap mengikuti validation existing.

Hasil akhir Signature: **PASS**.

## 15. Concurrency

Concurrency regression dijalankan melalui harness existing pada database acak `apotek_con_patch_20260909_030337_9ed2de`. Harness membuat database, menjalankan migration dan seed yang diperlukan, mengeksekusi skenario paralel, lalu menghapus database di blok `finally`. Bukti akhir mencatat `database_dropped = true`.

| Skenario | Beban | Hasil |
| --- | ---: | --- |
| Purchase Request creation | 150 | Seluruh request sukses, nomor unik |
| Mutation pada stock row yang sama | 300 | Selesai tanpa negative stock atau arithmetic mismatch |
| Expense idempotency | 500 | Tidak ada duplicate financial mutation |
| Number allocation | 1.000 | 1.000 unik; 12,083 detik; 82,76 allocation/detik; p95 83,879 ms |
| Number allocation | 2.000 | 2.000 unik; 19,329 detik; 103,47 allocation/detik; p95 161,417 ms |
| Concurrent burst | 100 | 100 unik; 12,28 detik; p95 3.520,589 ms |
| POS stock contention | 10 | 5 sukses, 5 controlled rejection; tidak ada overselling |
| Idempotency replay | 20 | Satu hasil logis, tanpa duplicate mutation |
| Receiving + Invoice | Paired | PASS |
| Sales + Stock Opname | Paired | PASS |
| Transfer + Sales | Paired | PASS |
| Supplier Return + Credit Note | Paired | PASS |
| Receiving + Backup | Paired | PASS, 255,447 detik |
| Restore + Active Transaction | Paired | PASS, 209,334 detik |

Exact-once checks terhadap approval, receive, return, dan payment menghasilkan controlled conflict ketika operasi kedua tidak lagi valid. Pemeriksaan akhir database disposable menghasilkan nol untuk negative stock, movement arithmetic mismatch, unfinished idempotency, pending approval yang tidak sah, duplicate PR number, duplicate financial number, negative credit note, dan supplier return over-allocation.

Hasil akhir Concurrency: **PASS**, **ZERO DATA CORRUPTION**, dan **ZERO DUPLICATE MUTATION**.

## 16. Human Behavior

Representative human behavior dan chaos regression dijalankan melalui kombinasi automated test, concurrency harness, serta browser clone.

| Perilaku | Proteksi yang diverifikasi | Hasil |
| --- | --- | --- |
| Double click / spam click | Idempotency key dan button loading state | PASS, satu mutation logis |
| Duplicate request / retry | Replay command key | PASS, hasil stabil |
| Refresh / back / forward | GET tidak memutasi dan POST tetap idempotent | PASS |
| Multiple tabs | Concurrent request pada resource sama | PASS, conflict terkontrol |
| Session expired | Session middleware | PASS, fail-closed |
| Browser reopen | Session dan route authorization dievaluasi ulang | PASS |
| Invalid input | Form Request dan domain validation | PASS, pesan validasi tersedia |
| Extreme input | Boundary dan allocation guard | PASS, tidak ada corruption |
| Cancel mid-process | Transaction rollback dan terminal status | PASS |
| Concurrent mutation | Row lock, unique constraint, dan idempotency | PASS |

Replay browser juga membuktikan bahwa membuka Surat Pesanan pada beberapa row tidak lagi mengubah label row lain, modal dapat ditutup dan dibuka ulang, serta action PDF, Excel, dan Print tetap mengarah ke dokumen aktif yang benar.

Hasil akhir Human Behavior: **PASS**.

## 17. Security

### 17.1 Dependency Security

Audit awal menemukan dependency yang harus diperbarui sebelum certification:

| Ekosistem | Temuan awal | Perbaikan | Audit akhir |
| --- | --- | --- | --- |
| Composer | 10 advisory pada baseline `league/commonmark` 2.8.2 | `league/commonmark` 2.10.1, `nette/schema` 1.3.6, `nette/utils` 4.1.5 | 0 advisory, 0 abandoned package |
| NPM | 1 High pada `nanoid` 3.3.16 | `nanoid` 3.3.18 melalui lock dependency Vite/PostCSS | 0 vulnerability seluruh severity |

Update dibatasi pada lock dependency yang kompatibel. Build dan full regression dijalankan ulang setelah update.

### 17.2 Application Security

| Kontrol | Hasil |
| --- | --- |
| Authentication dan session lifecycle | PASS |
| Authorization dan permission | PASS |
| Branch scope | PASS |
| Unauthorized direct URL | PASS, fail-closed |
| ID tampering | PASS, resource dan permission divalidasi |
| Upload validation | PASS |
| Sensitive configuration access | PASS, dibatasi permission existing |
| CSRF pada mutation web | PASS |
| Unauthorized mutation pada audit akhir | 0 |

Hasil akhir Security: **VERIFIED**.

## 18. Browser E2E

Browser E2E dijalankan pada clone database live agar workflow representatif dapat diuji tanpa memutasi business baseline. Clone berisi 131 tabel, hanya credential admin pada clone yang disiapkan untuk login test, dan database dihapus setelah selesai.

### 18.1 Viewport Matrix

| Device | Viewport | Hasil | Catatan |
| --- | --- | --- | --- |
| Desktop | 1440 x 900 | PASS | Dashboard, Purchase, modal, dokumen, dan configuration terbaca tanpa page overflow |
| Tablet | 768 x 1024 | PASS | Layout responsif, tabel memakai controlled horizontal scroll |
| Mobile | 390 x 844 | PASS | Tidak ada global horizontal overflow; modal dapat discroll sampai action bawah |

### 18.2 Flow yang Diverifikasi

1. Login sebagai administrator pada clone.
2. Membuka Dashboard dan memastikan shell aplikasi serta navigation termuat.
3. Membuka Purchase dan Purchase Order representatif.
4. Menjalankan `Cetak Surat Pesanan` untuk Reguler, Prekursor, Alkes, dan BMHP.
5. Membuka Preview dan memeriksa nomor, supplier, item, APJ, SIPA, logo, serta signature.
6. Mengunduh PDF dan XLSX.
7. Menjalankan action Browser Print.
8. Membuka Pengaturan Dokumen, Numbering, dan Signature.
9. Mengulang modal pada desktop dan mobile setelah UX fix.

### 18.3 Browser Evidence

- Browser console final: 0 error dan 0 warning yang berasal dari aplikasi atau perubahan task.
- Server log test: tidak ada respons 5xx.
- Request `/document-platform/9/print` tercatat saat action Browser Print dijalankan.
- Desktop modal memiliki `overflow-y: hidden` dengan content setinggi panel.
- Mobile modal memiliki `overflow-y: auto`; `scrollHeight` 911, `clientHeight` 792, dan dapat mencapai `scrollTop` 118,857 untuk menampilkan seluruh action.
- Global page overflow horizontal: 0 pada ketiga viewport.

Database clone `apotek_v24_browser_20260909_033354_d77d97` telah dihapus setelah E2E. Hasil akhir Browser E2E: **VERIFIED**.

## 19. UX Review

Review difokuskan pada defect usability yang dapat menyebabkan user salah memilih dokumen atau kehilangan akses action, bukan pada preferensi visual.

### 19.1 Row Document Number Collision

Setelah preview BMHP dibuka, seluruh tombol `Surat Pesanan` pada tabel berubah menampilkan nomor BMHP yang sama. Penyebabnya adalah row button dan label nomor di modal menggunakan selector `data-purchase-document-number` yang sama. Update label modal kemudian mengenai semua row.

Perbaikan memisahkan source PO row menjadi `data-purchase-source-number`, sementara `data-purchase-document-number` tetap khusus label nomor pada modal. Replay membuktikan sepuluh row tetap berlabel `Surat Pesanan` dan hanya modal yang menampilkan nomor dokumen aktif.

### 19.2 Mobile Modal Clipping

Pada viewport 390 x 844, content modal lebih tinggi daripada panel, tetapi panel menggunakan `overflow-hidden`. Action PDF, Excel, dan Browser Print di bagian bawah tidak dapat dijangkau.

Perbaikan menerapkan `overflow-x-hidden overflow-y-auto` pada viewport kecil dan mempertahankan `lg:overflow-hidden` pada desktop. Replay mobile membuktikan panel dapat discroll sampai action terakhir, sedangkan desktop tetap stabil tanpa nested scroll yang tidak diperlukan.

### 19.3 Final UX State

| Area | Hasil |
| --- | --- |
| Navigation | PASS |
| Label dan helper text | PASS |
| Validation dan error message | PASS |
| Loading dan button state | PASS |
| Modal document selection | PASS setelah fix |
| Mobile accessibility | PASS setelah fix |
| Desktop experience | PASS |
| Configuration clarity | PASS |

Tidak dilakukan redesign atau perubahan workflow. Hasil akhir UX Review: **PASS**, tanpa Critical, High, atau Medium UX defect terbuka.

## 20. Recovery

Recovery baseline direkonsiliasi dengan registry live tanpa menjalankan restore destruktif pada database live.

| Properti | Nilai |
| --- | --- |
| Recovery set ID | `ad0dd60d-dfe8-4366-9335-cc316b0ddc6a` |
| Archive | `recovery-set-ad0dd60d-dfe8-4366-9335-cc316b0ddc6a.zip` |
| Ukuran | 407.875.907 byte |
| SHA-256 | `D2636C1D2FCDA9E1C062F97D3FB3934A9944B4A5BE7DAD6C08D9B518C6708752` |
| Manifest version | 2 |
| Verified at | 19 Juli 2026 03:40:19 |
| Database tables dalam manifest | 100 |
| Storage files dalam manifest | 4 |
| Checksum | MATCH |

Registry menunjuk ke runtime path `storage/app/private/backups`, sedangkan archive fisik hanya tersisa pada evidence greenfield setelah file backup besar dikeluarkan dari Git history. Archive identik disalin, bukan dipindahkan, ke runtime path yang diharapkan. Size dan SHA-256 cocok dengan registry. Folder backup sudah dilindungi rule `.gitignore` `/storage/**/backups/`, sehingga archive tidak akan kembali ter-commit.

Restore contract diverifikasi melalui inspection service dan automated recovery test. Skenario restore bersamaan dengan active transaction juga PASS pada database disposable. Live business database tidak di-restore atau dimutasi.

Hasil akhir Recovery: **VERIFIED** dan baseline dapat direproduksi dari archive yang tervalidasi.

## 21. Bug Register

| Bug ID | Severity saat ditemukan | Komponen | Actual Result | Root Cause | Status |
| --- | --- | --- | --- | --- | --- |
| ERP-V24-SEC-001 | High | NPM dependency | `npm audit` melaporkan satu vulnerability High | `nanoid` 3.3.16 pada dependency tree Vite/PostCSS | CLOSED |
| ERP-V24-SEC-002 | High | Composer dependency | `composer audit` melaporkan 10 advisory | Baseline `league/commonmark` 2.8.2 dan dependency terkait belum pada patch aman | CLOSED |
| ERP-V24-REC-001 | High | Recovery runtime | Registry valid tetapi archive tidak ada pada runtime path yang diharapkan | Backup besar telah dikeluarkan dari Git; copy evidence lokal belum direkonsiliasi ke runtime storage | CLOSED |
| ERP-V24-UX-001 | Medium | Purchase document modal | Nomor dokumen aktif menimpa label seluruh row Purchase Order | Selector data attribute dipakai oleh row dan modal | CLOSED |
| ERP-V24-UX-002 | Medium | Responsive document modal | Action bawah terpotong pada mobile | Panel lebih tinggi daripada viewport tetapi memakai `overflow-hidden` | CLOSED |

Status defect akhir:

| Severity | Open |
| --- | ---: |
| Critical | 0 |
| High | 0 |
| Medium | 0 |

## 22. Fix History

Perubahan yang dilakukan khusus selama final verification:

| File / asset | Perubahan | Dampak terhadap business rule |
| --- | --- | --- |
| `composer.lock` | Upgrade patch dependency CommonMark dan Nette untuk menutup advisory | Tidak ada |
| `package-lock.json` | Upgrade transitive `nanoid` ke 3.3.18 | Tidak ada |
| `public/js/modules/purchase.js` | Pisahkan attribute nomor source PO dari label nomor modal | Tidak ada |
| `resources/views/master/purchases/index.blade.php` | Aktifkan vertical scroll modal pada mobile, pertahankan desktop behavior | Tidak ada |
| `tests/Feature/PurchaseTest.php` | Tambah regression untuk selector row dan responsive modal class | Tidak ada |
| `tests/Feature/OperationalPurchaseOrderDocumentRoutingTest.php` | Tambah regression snapshot company, APJ, SIPA, dan signature | Tidak ada |
| `storage/app/private/backups/recovery-set-ad0dd60d-dfe8-4366-9335-cc316b0ddc6a.zip` | Rekonsiliasi copy archive yang checksum-nya identik; file di-ignore Git | Tidak ada |
| `PROJECT_BASELINE/EDD/ERP-V24-FINAL-001_ENTERPRISE_FULL_SYSTEM_VERIFICATION.md` | Dokumentasi certification | Tidak ada |

Final verification tidak menambah migration, tabel, API, route, engine, workflow, atau business rule. Perubahan source runtime terbatas pada dua UX defect yang terbukti melalui browser replay.

## 23. Regression Replay

| Bug ID | Regression | Replay Evidence | Hasil |
| --- | --- | --- | --- |
| ERP-V24-SEC-001 | `npm audit`, Vite build, full suite | Dependency tree memakai `nanoid` 3.3.18 | PASS |
| ERP-V24-SEC-002 | `composer audit`, Composer validation, full suite | CommonMark 2.10.1; advisory akhir kosong | PASS |
| ERP-V24-REC-001 | Size, SHA-256, manifest inspection, recovery suite | Runtime archive tersedia dan identik dengan registry | PASS |
| ERP-V24-UX-001 | Assertion selector JS dan Purchase feature suite | Sepuluh row tidak berubah setelah preview BMHP | PASS |
| ERP-V24-UX-002 | Assertion responsive class dan browser mobile replay | Modal mencapai action PDF/XLSX/Print pada 390 x 844 | PASS |
| Snapshot mutation | 1 test, 13 assertion, lalu full suite | Dokumen lama tetap immutable setelah company/APJ/signature berubah | PASS |

Regression terfokus Purchase setelah UX fix menghasilkan 28 test dan 299 assertion, seluruhnya PASS. Full suite final setelah seluruh replay menghasilkan 647 test dan 5.534 assertion, seluruhnya PASS.

## 24. Performance

### 24.1 Automated and Build

| Metrik | Hasil |
| --- | --- |
| Full regression | 410,20 detik |
| Vite build | 88 module, PASS |
| JavaScript bundle | 817,87 kB; gzip 250,71 kB |
| CSS bundle | 52,68 kB dan 162,59 kB |
| Batch document tests | 100, 500, dan 1.000 document PASS |

### 24.2 Concurrency

| Beban | Throughput / latency | Hasil |
| --- | --- | --- |
| 100 concurrent numbering | p95 3.520,589 ms | PASS, 100 unik |
| 1.000 numbering | 82,76 per detik; p95 83,879 ms | PASS |
| 2.000 numbering | 103,47 per detik; p95 161,417 ms | PASS |
| Backup + receiving | 255,447 detik | PASS tanpa mutation loss |
| Restore + active transaction | 209,334 detik | PASS tanpa corruption |

Tidak ditemukan timeout, out-of-memory, blank artifact, atau failed job pada skenario yang dijalankan. Durasi backup/recovery mencerminkan archive sekitar 389 MiB dan dicatat untuk capacity planning. Warning chunk Vite dicatat sebagai optimasi Low; tidak ada render atau navigation failure pada ketiga viewport.

## 25. Known Limitation

Seluruh limitation berikut berseverity Low dan tidak memengaruhi correctness, integrity, security, atau operability certification.

### 25.1 Repository-wide Pint Baseline

`vendor/bin/pint --test` menemukan style drift pada 19 file yang tidak diubah oleh fix final verification. File tersebut tidak diformat massal karena task melarang refactor atau perubahan kosmetik yang tidak diperlukan.

| Kelompok | File |
| --- | --- |
| Production PHP, 7 | `ReturnOrderController.php`, `SaleController.php`, `RegulatoryDocumentInstance.php`, `CanonicalRegulatorySnapshot.php`, `EnterpriseRegulatoryResolver.php`, `DatabaseBackupService.php`, `SalesAuditReconciliationService.php` |
| Factory, seeder, test, simulation, 8 | `MedicalRecordAttachmentFactory.php`, `MembershipHistoryFactory.php`, `RegulatoryMasterSeeder.php`, `SystemSettingTest.php`, `EnterpriseBusinessSimulationMatrix.php`, `ErpV22FinalGreenfieldSupplement.php`, `LiveBusinessSimulation.php`, `RealOperationalUserAcceptanceTest.php` |
| Ignored evidence scripts, 4 | `tmp/erp-v23-part1a-evidence/setup.php`, `tmp/erp-v23-template-analysis/build_sanitized_templates.php`, `tmp/erp-v23-template-analysis/generate_visual_evidence.php`, `tmp/erp-v23-ui-evidence/setup.php` |

PHP syntax tetap PASS pada seluruh 1.219 file. Pint terfokus pada file PHP yang ditambah atau disentuh pada final verification juga PASS.

### 25.2 Frontend Bundle

Vite memberi warning chunk JavaScript lebih dari 500 kB. Bundle tetap berhasil, gzip 250,71 kB, dan browser E2E tidak menemukan asset failure. Code splitting dapat dievaluasi pada maintenance terpisah agar tidak menjadi refactor di certification phase.

### 25.3 Physical Printer and Evidence Renderer

Browser Print endpoint, print HTML, page count, dan visual artifact telah diverifikasi. Pengujian mekanis pada printer fisik tertentu tidak dilakukan karena bergantung pada driver, margin, dan paper setting workstation produksi. Poppler yang dipakai hanya untuk evidence rendering menampilkan pesan `No display font for Symbol`; PDF tetap nonblank dan seluruh elemen penting terlihat. Browser console serta log aplikasi tetap bersih.

### 25.4 Evidence Isolation

Browser E2E yang menghasilkan dokumen dijalankan pada clone live database sesuai database policy. Live baseline diverifikasi secara read-only. Ini merupakan kontrol keselamatan, bukan pengurangan coverage.

Tidak ada unresolved software defect.

## 26. Final Recommendation

Enterprise ERP v2.4 direkomendasikan untuk menerima final software certification dan melanjutkan proses release sesuai deployment governance existing.

Rekomendasi operasional:

1. Gunakan `composer.lock` dan `package-lock.json` hasil audit ini pada build release agar patch security yang sudah diverifikasi tidak mundur.
2. Pertahankan backup archive di runtime storage yang di-ignore Git dan monitor checksum secara berkala.
3. Jalankan satu print acceptance pada printer serta ukuran kertas workstation produksi sebelum operasional pertama; ini tidak membutuhkan perubahan aplikasi.
4. Jadwalkan Pint baseline dan evaluasi Vite code splitting sebagai maintenance Low terpisah, dengan regression penuh setelahnya.
5. Pertahankan database isolation pattern untuk concurrency, destructive recovery, dan browser certification berikutnya.

Tidak direkomendasikan penambahan fitur, perubahan business rule, atau refactor sebelum release hanya berdasarkan hasil verification ini.

## 27. Final Decision

### 27.1 Quality Gate

| Quality Gate | Keputusan |
| --- | --- |
| Full automated regression | PASS |
| Core ERP | PASS |
| Purchase | PASS |
| Sales | PASS |
| Inventory | PASS |
| Financial | PASS |
| Document Platform | PASS |
| Surat Pesanan 4 tipe | PASS |
| Configuration | PASS |
| Numbering | PASS |
| Snapshot immutability | PASS |
| Signature | PASS |
| Browser E2E | PASS |
| Concurrency | PASS |
| Human behavior | PASS |
| Security | PASS |
| Recovery | PASS |
| Critical / High / Medium open defect | 0 / 0 / 0 |
| Financial mismatch | 0 |
| Inventory corruption | 0 |
| Duplicate document number | 0 |
| Duplicate transaction | 0 |
| Unauthorized mutation | 0 |
| Browser console application error/warning | 0 / 0 |

Temuan Low pada Bagian 25 diterima sesuai severity rule karena tidak memengaruhi correctness, integrity, security, atau operability.

### 27.2 Version Certification

ERP v2.0 = REGRESSION VERIFIED

ERP v2.1 = REGRESSION VERIFIED

ERP v2.2 = REGRESSION VERIFIED

ERP v2.3 = REGRESSION VERIFIED

ERP v2.4 = REGRESSION VERIFIED

Enterprise ERP = FINAL SOFTWARE VERIFICATION PASS

### 27.3 Software Bug Status

Critical = 0

High = 0

Medium = 0

### 27.4 Integrity Decision

Financial Integrity = VERIFIED

Inventory Integrity = VERIFIED

Document Integrity = VERIFIED

Configuration Integrity = VERIFIED

Snapshot Integrity = VERIFIED

Numbering Integrity = VERIFIED

Security = VERIFIED

Concurrency = VERIFIED

Browser E2E = VERIFIED

### 27.5 Final Software Status

**ENTERPRISE ERP = SOFTWARE COMPLETE**

**FINAL CERTIFICATION DECISION = PASS**
