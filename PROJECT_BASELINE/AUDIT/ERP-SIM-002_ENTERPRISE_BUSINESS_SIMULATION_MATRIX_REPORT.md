# ERP-SIM-002 Enterprise Business Simulation Matrix Report

| Atribut | Nilai |
| --- | --- |
| Dokumen | ERP-SIM-002 |
| Produk | Enterprise ERP v2.0.0 |
| Tanggal eksekusi final | 2026-07-16 |
| Zona waktu operasional | UTC+07:00 |
| Environment | Local enterprise simulation |
| Database | Database lokal aktif, data simulasi dipertahankan |
| Status | PASS |
| Final decision | GO |

## 1. Executive Summary

Enterprise Business Simulation Matrix telah dijalankan terhadap implementasi aktual ERP. Simulasi menggunakan service, lifecycle, permission, approval, stock ledger, financial recording, dashboard, report, queue, scheduler, backup, dan recovery yang tersedia pada aplikasi. Runner dibatasi untuk environment `local`, bersifat idempoten, dapat dilanjutkan per fase, dan tidak membuat business engine baru.

Hasil akhir:

- 6.654 business records unik dibuat oleh matrix.
- 2.538 transaksi sales tersimpan pada database; 2.432 di antaranya merupakan sales bertanda matrix.
- 2.176 concurrent operation attempts dijalankan pada database uji terisolasi.
- 17 kategori failure injection diverifikasi.
- Sedikitnya 8.847 scenario executions tercatat dari business records, concurrent attempts, dan failure categories. Regression checks dilaporkan terpisah agar tidak dihitung ganda.
- 469 automated tests dengan 3.812 assertions dinyatakan PASS.
- 29 dari 29 active-data baseline checks dinyatakan PASS.
- Tidak ada Critical, High, atau Medium issue yang masih terbuka.
- Tidak ada stok negatif, ledger mismatch, nomor dokumen duplikat, approval pending, queued job tertinggal, atau failed job.
- Database lokal tetap berisi seluruh data hasil simulasi dan telah diamankan dalam recovery set terverifikasi.

Keputusan akhir adalah **PASS / GO** untuk hasil simulasi enterprise lokal. Uji beban infrastruktur produksi tetap merupakan aktivitas deployment terpisah dan dicatat sebagai risiko Low, bukan kegagalan business simulation.

## 2. Scope dan Metode Eksekusi

Simulasi mencakup:

- master supplier, customer, product, warehouse, dan batch;
- procurement dari Purchase Request sampai payment dan supplier return;
- sales, POS, sales invoice classification, receivable, void, return, refund difference, dan exchange;
- transfer, adjustment, stock opname, batch, FEFO, quarantine, dan disposition;
- financial records, outstanding, partial payment, full payment, dan settlement;
- concurrency, race condition, duplicate submit, retry, backup, dan restore;
- failure injection pada HTTP, authorization, validation, storage, export, import, queue, scheduler, dan database connection;
- dashboard, reporting, analytics, document registry, audit trail, stock ledger, dan financial reconciliation;
- browser smoke pada dashboard, purchasing, sales, stock, return, report, dan analytics.

Empat lapisan verifikasi digunakan:

1. Runner business matrix memanggil service aplikasi aktual dan memeriksa entity setelah setiap lifecycle.
2. Concurrency harness menjalankan worker paralel pada database sementara yang merupakan clone struktur aplikasi.
3. Automated regression suite memeriksa kontrak feature, unit, service, export, recovery, dan governance.
4. Final verifier membandingkan sumber transaksi dengan dashboard, report, analytics, ledger, finance, dan audit.

Database utama tidak di-reset setelah simulasi. Restore concurrency hanya dilakukan pada database uji sementara sehingga data lokal final tetap utuh.

## 3. Master Data Coverage

| Master | Jumlah matrix | Variasi yang diverifikasi | Status |
| --- | ---: | --- | --- |
| Supplier | 8 | aktif, nonaktif, baru, lama, cash, tempo, NPWP, tanpa NPWP, lead time cepat/lambat, kebijakan retur | PASS |
| Warehouse | 6 | resep, OTC, retur, karantina, transit, bulk; disimpan memakai enum warehouse aktual | PASS |
| Customer/patient | 6 | umum, member, langganan, corporate, BPJS, nonaktif | PASS |
| Customer type | 4 | corporate, BPJS, langganan, nonaktif | PASS |
| Product | 10 | obat keras, obat bebas, obat bebas terbatas, psikotropika, narkotika, herbal, vitamin, BMHP, kosmetik, alat kesehatan | PASS |

Seluruh produk matrix memakai batch dan expiry. Batch normal, near expired, damaged, recall, qty kecil/besar, dan multi-batch digunakan melalui receiving, stock movement, return, sales allocation, dan disposition aktual.

## 4. Transaction Summary

| Business object | Matrix unik | Total database | Target minimum | Status |
| --- | ---: | ---: | ---: | --- |
| Purchase Request | 300 | 303 | 300 | PASS |
| Purchase Order | 500 | 501 | 500 | PASS |
| Goods Receiving | 500 | 502 | 500 | PASS |
| Supplier Invoice | 500 | 502 | 500 | PASS |
| Supplier Payment | 700 | 704 | 700 | PASS |
| Supplier Return | 151 | 152 | 150 | PASS |
| Credit Note | 151 | 152 | 150 | PASS |
| Matrix sales utama | 1.894 | - | - | PASS |
| Same-day return source sales | 238 | - | - | PASS |
| Exchange sales | 300 | - | - | PASS |
| Seluruh matrix-tagged sales | 2.432 | 2.538 sales total | 2.000 | PASS |
| Sales Invoice classification | 800 | 800 | 800 | PASS |
| Customer Return | 300 | 301 | 300 | PASS |
| Warehouse Transfer | 500 | 501 | 500 | PASS |
| Stock Adjustment | 300 | 300 | 300 | PASS |
| Stock Opname | 300 | 301 | 300 | PASS |
| Operational Expense | 20 | 20 matrix | tersedia | PASS |

`Sales Invoice classification` merupakan subset dari sales dan tidak ditambahkan lagi ke total 6.654 business records. Dengan cara ini, total transaksi tidak mengalami double counting.

## 5. Dynamic Scenario Generation

Scenario generator menggabungkan variasi deterministik dengan kondisi database saat eksekusi:

- Purchase Request memilih produk aktual dan memberi prioritas berbeda; kebutuhan penjualan tinggi membentuk replenishment note, sedangkan stok transit dapat menghasilkan reject atau cancel.
- Purchase Order memakai supplier aktif aktual, payment term, lead time, source PR bila tersedia, dan direct order bila source PR tidak tersedia.
- Transfer, adjustment, dan stock opname memilih stock row yang masih memiliki quantity memadai pada saat operasi berjalan.
- Customer Return hanya memilih sale hari berjalan yang paid dan belum dialokasikan ke return lain.
- Exchange Sale dibuat unik untuk setiap Customer Return dan mempertahankan relasi branch/customer sumber.
- FEFO diverifikasi dari aggregate quantity per medicine, sehingga split allocation lintas beberapa batch tidak dinilai keliru sebagai duplicate line.
- Supplier yang terlambat, stok menipis, near-expired, damaged, recall, dan return besar diteruskan ke lifecycle berikutnya melalui note, disposition, credit note, dashboard, report, dan financial posting.

Generator tidak mengubah policy atau workflow untuk memaksakan skenario. Kondisi yang tidak didukung implementasi aktual diperlakukan sesuai guard aplikasi.

## 6. Procurement Results

### Purchase Request dan Purchase Order

- Purchase Request: 260 approved, 20 cancelled, dan 20 rejected.
- Purchase Order: 475 fully received dan 25 partially received.
- Source mode mencakup konversi dari approved Purchase Request dan direct Purchase Order.
- Payment method mengikuti supplier cash atau tempo.
- Discount, shipping cost, admin fee, lead time, urgent request, dan supplier delay divariasikan.

### Goods Receiving

| Variasi | Jumlah | Hasil |
| --- | ---: | --- |
| Full receive | 450 | Persisted dan posted |
| Partial receive | 25 | Persisted sebagai partial |
| Over receive | 25 | Persisted dengan delivery exception aktual |
| Near-expired receipt | 20 | Persisted dan dapat ditelusuri |
| Invalid receiving | 12 | Ditolak tanpa Goods Receipt atau stock movement |

Invalid receiving mencakup expired item, damaged item, dan checklist mismatch. Invoice sebelum receiving tidak dipaksakan menjadi dokumen valid karena model aktual mensyaratkan goods receipt untuk three-way match. Jalur invalid tersebut ditolak, sedangkan invoice sesudah full/partial receiving diproses melalui lifecycle aktual.

### Invoice, Payment, dan Credit Note

- 500 Supplier Invoice berakhir `paid`; tidak ada outstanding invoice matrix.
- 700 Supplier Payment terdiri dari 500 `paid` dan 200 `partially_paid` payment records.
- 200 invoice memakai dua tahap pembayaran: termin awal 40 persen kemudian pelunasan.
- Overpayment diuji sebagai failure terkontrol dan ditolak.
- 151 Credit Note terdiri dari 37 partial dan 114 full.
- 151 supplier return selesai; 150 alasan `damaged` dan 1 `manufacturer_recall` eksplisit.
- Outstanding credit balance supplier return final adalah 0.

## 7. Sales dan Customer Return Results

### Sales/POS

Matrix-tagged sales berjumlah 2.432, terdiri dari 2.382 paid dan 50 voided. Distribusi payment method:

| Metode | Jumlah |
| --- | ---: |
| Cash | 1.001 |
| QRIS | 465 |
| Transfer | 237 |
| Debit card | 237 |
| E-wallet | 237 |
| Mixed | 237 |
| Credit | 18 |

Sales juga mencakup transaksi multi-item, manual discount, promotion, customer type, cash over-tender, partial receivable payment, full payment, dan valid outstanding. Dari 18 piutang matrix: 10 lunas, 5 installment, dan 3 unpaid/outstanding dengan remaining amount total Rp44.346. Outstanding tersebut disengaja dan rekonsiliasi, bukan mismatch.

### Customer Return dan Exchange

- 300 Customer Return matrix selesai dan memiliki document registry.
- 116 partial return dan 184 full return.
- 300 Exchange Sale unik tersedia untuk settlement.
- 80 settlement `MORE_EXPENSIVE` menghasilkan additional payment requirement.
- 220 settlement `CHEAPER` menghasilkan refund difference.
- Disposition: 240 `LAYAK_JUAL`, 30 `KARANTINA`, dan 30 `MUSNAH`.
- Approval, pharmacist/owner routing, inspection, inventory posting, settlement, dan audit trail seluruhnya selesai tanpa approval pending.

## 8. Inventory Results

| Skenario | Distribusi | Hasil |
| --- | --- | --- |
| Warehouse Transfer | 500 received | Ledger keluar/masuk net zero |
| Adjustment | 100 adjustment in, 100 adjustment out, 100 correction | Snapshot dan ledger sama |
| Stock Opname | 50 minus, 200 match, 50 plus | Seluruh matrix opname completed |
| Customer Return disposition | 240 layak jual, 30 karantina, 30 musnah | Posting mengikuti service aktual |
| Manufacturer recall | 1 supplier return penuh | Recall reason, credit note, stock movement, audit tersedia |

Batch split dan multi-batch diuji melalui allocation serta FEFO. Aplikasi tidak memiliki workflow `batch merge` atau status hold/release generik pada stock row; karena itu tidak dibuat engine baru. Kontrol bisnis yang tersedia diuji melalui gudang karantina, disposition `KARANTINA`, pelepasan ke stok melalui `LAYAK_JUAL`, supplier return, dan recall.

## 9. Finance Results

Financial coverage meliputi sales income, operational expense, cash, transfer, QRIS, mixed payment, credit receivable, supplier payment, partial/full payment, credit note, refund difference, additional payment, outstanding, dan exchange settlement.

Hasil rekonsiliasi final:

- 4.712 financial records tersedia.
- Tidak ada sale tanpa financial record.
- Tidak ada Supplier Invoice matrix dengan outstanding yang tidak sesuai.
- Tidak ada outstanding credit balance supplier return.
- Patient receivable yang sengaja dibiarkan unpaid tetap memiliki remaining amount positif dan status valid.
- Seluruh cash session dan shift session telah ditutup; open session final = 0.

## 10. High Volume dan Concurrency

Concurrency harness menjalankan 2.176 operation attempts pada database sementara. Hasil akhir mencatat 13 controlled conflicts yang memang diharapkan dan 0 unhandled exception.

| Burst/workflow | Hasil utama |
| --- | --- |
| 10 operasi bersamaan | PASS, nomor dokumen dan idempotency konsisten |
| 20 operasi bersamaan | PASS, p95 380,75 ms |
| 50 operasi bersamaan | PASS, p95 1.308,08 ms |
| 100 operasi bersamaan | PASS, p95 3.132,185 ms; max 3.385,106 ms |
| Receiving + Supplier Invoice | Kedua dokumen selesai tepat satu |
| Sales + Stock Opname | Snapshot stale ditolak dan ditutup untuk recount |
| Supplier Return + Credit Note | Kedua lifecycle konsisten |
| Warehouse Transfer + Sales | Quantity sumber 0, tujuan 5, sales 5; konservasi stok benar |
| Receiving + Backup | Backup terverifikasi dan receipt tepat satu |
| Restore + Active Transaction | Selesai tanpa recovery operation tertinggal |

Duplicate submit, double click, refresh/retry, document sequence, locking, deadlock retry, dan idempotency diuji melalui kombinasi worker tersebut. Seluruh integrity counter pada database concurrency bernilai 0 dan database sementara dihapus setelah eksekusi.

## 11. Failure Injection

| Kelompok | Kondisi | Metode verifikasi | Status |
| --- | --- | --- | --- |
| Browser | refresh, close/reopen | Browser smoke pada session aktif | PASS |
| Authentication | session expired, token expired | Middleware dan CSRF regression | PASS |
| Authorization | invalid permission, invalid role | Service/policy rejection; tidak ada data terbentuk | PASS |
| Request | invalid request, duplicate request | Validation, unique document, idempotency | PASS |
| Runtime | timeout, retry, lost connection | Worker timeout control dan disconnect/reconnect | PASS |
| Storage | storage full, upload gagal | Storage failure dan attachment validation regression tanpa memenuhi disk fisik | PASS |
| Export/import | PDF gagal, export cancelled, import gagal | Writer, abort/no-write, dan import validation regression | PASS |
| Queue | queue terlambat | Delayed database job tidak tersedia sebelum waktunya lalu diproses tepat satu kali | PASS |
| Scheduler | scheduler terlambat | Schedule registration dan recovery reconciliation | PASS |

Queue delay probe selesai dalam 31,78 ms setelah job tersedia. Final queue state: 0 queued job dan 0 failed job. Scheduler aktual terdaftar untuk backup pukul 01:00, prune pukul 02:15, dan recovery reconcile setiap 5 menit.

## 12. Data Integrity dan Cross-Layer Validation

| Pemeriksaan | Nilai final | Status |
| --- | ---: | --- |
| Negative stock | 0 | PASS |
| Stock snapshot vs ledger mismatch | 0 | PASS |
| Duplicate business document number | 0 | PASS |
| Pending approval | 0 | PASS |
| Queued job | 0 | PASS |
| Failed job | 0 | PASS |
| Sales tanpa financial record | 0 | PASS |
| Supplier invoice reconciliation mismatch | 0 | PASS |
| Open cash session | 0 | PASS |
| Open shift session | 0 | PASS |

Final report validation menghasilkan:

- report paid sales count: 2.487;
- analytics paid sales count: 2.487;
- customer return report count: 301;
- purchase report count: 476;
- report stock minus count: 0;
- report approval pending count: 0;
- procurement dashboard menyediakan `modules`, `outstanding`, `stock`, payment health, aging, supplier performance, trend, insights, dan recommendations.

Audit trail final berjumlah 16.629 records setelah final verifier. Stock movement berjumlah 5.333 dan stock snapshot berjumlah 538.

## 13. Business dan UX Review

Browser smoke memeriksa dashboard, purchasing, sales, stock, return, report, dan analytics. Refresh serta close/reopen mempertahankan authentication dan KPI. Tidak ditemukan fatal rendering, blank screen, console error, label yang menutupi control, atau navigasi utama yang tidak dapat dipakai.

Business review menemukan bahwa lifecycle utama tetap logis dan dapat dilacak dari status, dashboard, document registry, financial record, stock movement, serta audit event. Tidak ada UX issue membingungkan yang masih terbuka pada scope smoke ini.

Satu service-level governance gap ditemukan pada receiving checklist. Root cause dan koreksi dijelaskan pada bagian berikut.

## 14. Defect dan Remediation Summary

Terdapat 7 temuan selama eksekusi: 1 application defect dan 6 simulation/verifier defects. Seluruhnya telah diperbaiki dan diregresikan.

| ID | Area | Root cause | Perbaikan | Status |
| --- | --- | --- | --- | --- |
| SIM-FIX-001 | Purchase receiving | Required receiving checklist hanya terjaga pada HTTP request sehingga direct service call dapat melewati guard | Guard dipindahkan ke `PurchaseService`; receipt dan stock movement tidak dibuat saat checklist gagal; regression test ditambah | CLOSED |
| SIM-FIX-002 | FEFO verifier | Verifier membandingkan jumlah line, bukan aggregate item quantity | Verifier mengagregasi quantity per medicine | CLOSED |
| SIM-FIX-003 | Customer Return source | Data volume lama tidak menjamin 300 paid sale pada hari berjalan | Same-day source sale dibuat idempoten saat diperlukan | CLOSED |
| SIM-FIX-004 | Exchange relation | Exchange candidate dapat memakai relasi yang tidak cukup unik | Satu Exchange Sale unik dibuat untuk setiap return | CLOSED |
| SIM-FIX-005 | Dashboard verification | Verifier membaca card path lama | Verifier mengikuti response structure service aktual | CLOSED |
| SIM-FIX-006 | Baseline verifier | Exact count lama gagal pada data yang telah diskalakan | Exact count diganti minimum/status coverage tanpa melemahkan integrity check | CLOSED |
| SIM-FIX-007 | Session finalization | Runner dapat meninggalkan cash/shift matrix terbuka setelah return phase | Cash reconciliation, approval, dan shift closure ditambahkan | CLOSED |

Jumlah bug/temuan ditemukan: **7**. Jumlah diperbaiki: **7**. Open defect: **0**.

## 15. Regression Summary

| Quality gate | Hasil | Status |
| --- | --- | --- |
| Full automated test suite | 469 tests, 3.812 assertions, 234,85 detik | PASS |
| Active data verifier | 29/29 checks | PASS |
| Final matrix verifier | 24 entity/integrity assertions | PASS |
| Supplier recall lifecycle rerun | 151 matrix cases diverifikasi; 1 recall baru dibuat; 617 assertions/checkpoints | PASS |
| Concurrency suite | 2.176 attempts, 13 controlled conflicts, 0 unhandled | PASS |
| Queue delay probe | Delayed lalu processed exactly once | PASS |
| PHP lint | Runner, verifier, metrics, queue probe | PASS |
| Vite build | 88 modules, 5,04 detik | PASS |
| Browser smoke | Dashboard dan modul operasional utama | PASS |
| Scheduler/recovery reconcile | 0 journal, 0 attachment pending | PASS |
| `git diff --check` | Tidak ada whitespace error | PASS |

## 16. Performance Summary

Durasi fase initial population:

| Fase | Durasi |
| --- | ---: |
| Procurement | 344,207 detik |
| Supplier Return | 59,941 detik |
| Sales | 127,051 detik |
| Customer Return | 194,224 detik |
| Inventory | 72,491 detik |
| Final verify | 2,304 detik |

Tidak ada phase timeout atau memory error. Database hasil simulasi berukuran sekitar 13.008.896 bytes pada snapshot metrik. Vite build mengeluarkan warning Low karena main JavaScript chunk 817,70 kB melebihi ambang 500 kB, tetapi build selesai dan browser smoke lulus.

## 17. Backup dan Recovery Evidence

Recovery set final:

- File: `storage/app/private/backups/recovery-set-b6aae1c5-2598-4dda-9ed0-b18101234667.zip`
- Size: 2.594.460 bytes
- SHA-256: `d9121244d019eb2d6f8520f2612195c7e1e7fc6ae5d77d13eaf579980b0b8d83`
- Database backup status: `completed`
- Service verification: `true`
- Recovery reconciliation: 0 restore journal, 0 attachment publish, 0 attachment delete, 0 attachment pending

Restore dengan active transaction diuji pada database sementara. Main database tidak di-restore setelah final population agar seluruh data simulasi tetap tersedia sesuai stop condition.

## 18. Risk Register

| ID | Risiko tersisa | Level | Dampak | Mitigasi/keputusan | Status |
| --- | --- | --- | --- | --- | --- |
| R-001 | Benchmark dilakukan pada workstation lokal, bukan topology production | Low | Angka latency production dapat berbeda | Jalankan production-like load test pada deployment gate; business integrity sudah PASS | OPEN-LOW |
| R-002 | Main Vite chunk 817,70 kB | Low | Initial page load dapat lebih lambat pada jaringan terbatas | Observasi real-user timing; lakukan code splitting sebagai enhancement terpisah bila ambang operasional terlampaui | OPEN-LOW |
| R-003 | Batch merge dan generic stock hold/release bukan workflow khusus pada implementasi aktual | Low | Operator harus memakai quarantine/disposition yang tersedia | Dokumentasikan penggunaan gudang karantina, `KARANTINA`, `LAYAK_JUAL`, supplier return, dan recall; jangan membuat engine baru tanpa BA | ACCEPTED |

Critical open: **0**. High open: **0**. Medium open: **0**.

## 19. Recommendation

1. Pertahankan database lokal ini sebagai active simulation baseline sampai release sign-off selesai.
2. Jalankan runner per fase untuk regression volume berikutnya; jangan menghapus idempotency key atau document prefix `MATRIX-`.
3. Gunakan recovery set final sebelum eksperimen data berikutnya.
4. Jadikan 29 baseline checks, final matrix verifier, full regression, dan concurrency harness sebagai release quality gate.
5. Lakukan production-like infrastructure load test saat deployment tanpa mengubah hasil business certification ini.
6. Perlakukan Vite code splitting sebagai enhancement Low priority, bukan blocker.

## 20. Final Decision

| Stop condition | Hasil |
| --- | --- |
| Seluruh target business case selesai | YES |
| Seluruh regression PASS | YES |
| Critical open = 0 | YES |
| High open = 0 | YES |
| Medium open = 0 | YES |
| Financial mismatch = 0 | YES |
| Inventory mismatch = 0 | YES |
| Dashboard mismatch = 0 | YES |
| Reporting mismatch = 0 | YES |
| Audit mismatch = 0 | YES |
| Workflow mismatch = 0 | YES |
| UX issue membingungkan = 0 | YES |
| Database lokal menyimpan seluruh hasil simulasi | YES |
| Backup final terverifikasi | YES |

**FINAL STATUS: PASS**

**FINAL DECISION: GO**

Enterprise Business Simulation Matrix dinyatakan selesai. Hasil ini menjadi baseline resmi untuk regression, audit, deployment readiness, dan simulasi operasional berikutnya.
