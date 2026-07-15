# ENTERPRISE ERP v2.0.0 - OFFICIAL USER MANUAL BLUEPRINT

| Metadata | Nilai |
|---|---|
| Dokumen | `DOCUMENTATION_BLUEPRINT.md` |
| Prompt | PROMPT-02 Enterprise Documentation Blueprint |
| Versi | 1.0 |
| Tanggal baseline | 15 Juli 2026 |
| Sumber tunggal | `DOCUMENTATION_DISCOVERY.md` |
| Target penggunaan | Pedoman tunggal PROMPT-03 Enterprise Documentation Writing |
| Status | BLUEPRINT COMPLETE setelah seluruh quality gate bagian 15 terpenuhi |
| Batas | Belum berisi User Manual, SOP, screenshot, diagram, jawaban FAQ, solusi troubleshooting, atau studi kasus lengkap |

## 1. Executive Summary

Blueprint ini mengubah hasil discovery implementasi aktual menjadi rancangan Official Enterprise ERP User Manual. Struktur buku mengikuti navigasi, workspace, workflow, lifecycle, permission, output, dan hubungan domain yang benar-benar ditemukan pada aplikasi. Tidak ada modul, menu, status, engine, atau proses hipotetis yang ditambahkan.

### 1.1 Sasaran blueprint

1. Menetapkan urutan penulisan dan urutan belajar yang dapat dipakai tanpa perencanaan ulang pada PROMPT-03.
2. Memastikan seluruh 54 item menu, 67 rendered surface, workflow, business rule, validation, permission, report, print, export, import, attachment, timeline, audit, dan operasi sistem mendapat lokasi dokumentasi.
3. Menentukan aset yang harus diproduksi, tetapi belum memproduksi aset tersebut.
4. Memberi jalur baca berbeda untuk Owner, Administrator, Purchasing, Warehouse, Cashier, Finance, Auditor, Supervisor, Pegawai Baru, Trainer, dan Developer Baru.

### 1.2 Guardrail konten

| Boleh pada blueprint | Tidak boleh pada PROMPT-02 |
|---|---|
| Judul, tujuan, urutan, scope, estimasi, ID aset, mapping, acceptance per bab | Isi tutorial atau User Manual final |
| Nama screenshot, urutan capture, tujuan, state, catatan | Mengambil atau menyimpan screenshot |
| Nama/jenis diagram, node yang wajib ada, source evidence | Menggambar diagram |
| Judul dan cakupan studi kasus | Menulis langkah dan penyelesaian studi kasus lengkap |
| Daftar pertanyaan FAQ | Menjawab FAQ |
| Daftar gejala/topik troubleshooting dan bukti yang dibutuhkan | Menulis solusi, runbook, atau perintah koreksi |
| Cross-reference dan learning path | Membuat SOP operasional |

### 1.3 Estimasi keseluruhan

| Komponen | Estimasi blueprint |
|---|---:|
| Volume | 11 |
| Bab | 66 |
| Bab modul/teknis dengan template 29 bagian | 60 |
| Bab referensi dengan template 8 bagian | 6 |
| Subbab/content slot | 1.788 (60 x 29 + 6 x 8) |
| Halaman final | 598, toleransi perencanaan +/-15% |
| Screenshot capture slot | 309 |
| Diagram unik | 26 |
| Penempatan/referensi diagram dalam bab | 53 |
| Studi kasus unik | 24 |
| Penempatan/referensi studi kasus dalam bab | 84 |
| Pertanyaan FAQ unik yang direncanakan | 120 |
| Penempatan/referensi FAQ dalam bab | 180 |
| Topik troubleshooting unik | 44 |
| Penempatan/referensi troubleshooting dalam bab | 90 |

Angka penempatan lebih besar dari aset unik karena satu diagram atau studi kasus lintas modul harus dirujuk dari setiap bab yang terlibat. Screenshot dihitung sebagai capture slot per bab dan tidak boleh digandakan sebagai file baru bila gambar yang sama dapat direuse secara jelas.

## 2. Audience Matrix

Kode audience dipakai pada seluruh tabel berikut: `OWN` Owner, `ADM` Administrator, `PUR` Purchasing, `WH` Warehouse, `CSH` Cashier, `FIN` Finance, `AUD` Auditor, `SUP` Supervisor, `NEW` Pegawai Baru, `TRN` Trainer, `DEV` Developer Baru.

| Audience | Tujuan membaca | Volume utama | Kedalaman | Catatan role/permission aktual |
|---|---|---|---|---|
| Owner (`OWN`) | Memahami KPI, approval, risiko, net sales, outstanding, report dan governance | II, V, VII, IX, X, XI | Ringkasan eksekutif + exception + audit | Role `owner` memiliki view/report/export dan `returns.approve`; business guard tetap berlaku |
| Administrator (`ADM`) | Mengelola user, role, branch, master, setting, dokumen, backup | I, III, IV, X, XI | Lengkap termasuk validation/permission | Cocok dengan Super Admin/Admin Pusat/Admin Cabang sesuai scope |
| Purchasing (`PUR`) | Menjalankan supplier, PR, PO, receiving, return, invoice linkage | II, IV, V, VI, IX | Prosedural dan lifecycle | Role `purchasing` memiliki subset procurement aktual |
| Warehouse (`WH`) | Mengelola stock, batch/expiry, receipt, opname, transfer, disposition | V, VI, VII | Prosedural dan exception | Persona dokumentasi; akses aktual dapat diberikan melalui Admin Cabang/Purchasing/Supervisor |
| Cashier (`CSH`) | Menjalankan POS, cash session, prescription lookup, return front desk | I, VII, VIII | Task-oriented | Role `kasir` memiliki sales/cash/queue/prescription subset |
| Finance (`FIN`) | Mengelola invoice, payment, debt, credit note, statement, ledger | VII, IX, X | Lifecycle, saldo, audit | Persona dokumentasi; permission aktual ditentukan role yang dikonfigurasi |
| Auditor (`AUD`) | Menelusuri source, audit trail, document/report/print registry dan recovery evidence | II, IX, X, XI | Read-only evidence | Persona dokumentasi; akses aktual melalui `audit-trails.view` dan permission terkait |
| Supervisor (`SUP`) | Approval, report, exception, stock/cash control, export | II, V-IX, X | Control-oriented | Role `supervisor` memiliki view/approve/report/export lintas modul |
| Pegawai Baru (`NEW`) | Belajar login, navigasi, istilah, proses inti sesuai fungsi | I lalu jalur per persona | Bertahap, minim detail teknis | Harus menyelesaikan foundation sebelum transaksi |
| Trainer (`TRN`) | Menyiapkan kelas, demo data, screenshot, studi kasus, evaluasi | Seluruh volume | Blueprint dan cross-reference | Gunakan data demo dan role/branch yang eksplisit |
| Developer Baru (`DEV`) | Memahami arsitektur, route/service/model, lifecycle, validation, API, operations | I, X, XI + bab domain terkait | Teknis dengan source evidence | Referensi teknis tetap `DOCUMENTATION_DISCOVERY.md` dan source aktual |

Audience Warehouse, Finance, dan Auditor adalah persona dokumentasi, bukan tambahan role seed. Manual wajib menyebut permission yang diperlukan dan tidak boleh mengasumsikan nama role baru.

## 3. Book Structure

### 3.1 Prinsip pengurutan

1. Foundation dibaca sebelum proses bisnis agar istilah role, branch, status, action, dan output konsisten.
2. Dashboard ditempatkan sebelum master/transaksi karena berfungsi sebagai command center dan titik drill-down.
3. Master data mendahului transaksi yang bergantung padanya.
4. Procurement mengikuti alur PR -> PO -> Goods Receiving -> supplier return/reconciliation.
5. Inventory diletakkan setelah receiving dan sebelum sales/return agar sumber pergerakan stock dipahami.
6. Sales, customer return, clinic, dan finance saling dihubungkan melalui cross-reference, bukan diduplikasi.
7. Report, document, print, export, audit, setting, recovery, dan API ditempatkan setelah pembaca memahami source transaction.
8. Appendix memakai nilai enum, permission, dan terminology aktual; label UI Indonesia tetap menjadi bahasa utama pengguna.

### 3.2 Hirarki penomoran

| Level | Format | Contoh |
|---|---|---|
| Volume | Angka Romawi | Volume V - Procurement |
| Bab | `volume.chapter` | 5.2 Purchase Order |
| Subbab modul | `volume.chapter.slot` | 5.2.10 Status dan Badge |
| Screenshot | `SS-{bab}-{urutan}` | SS-5.2-04 Detail Purchase Order |
| Diagram | `DG-01` sampai `DG-26` | DG-08 Procurement End-to-End |
| Studi kasus | `CS-01` sampai `CS-24` | CS-05 Partial dan Over-delivery |
| FAQ | `FQ-{modul}-{nn}` | FQ-PR-01 |
| Troubleshooting | `TS-01` sampai `TS-44` | TS-12 Goods Receiving Ditolak |
| Cross-reference | `XR-{nn}` | XR-08 PR ke PO |

### 3.3 Lapisan baca setiap bab

Setiap bab modul memiliki tiga lapisan: Quick Orientation untuk pembaca baru, Operational Guide untuk pelaksana, dan Control/Technical Notes untuk supervisor, auditor, trainer, serta developer. Ketiganya memakai source yang sama dan tidak boleh menghasilkan aturan berbeda.

## 4. Volume Structure

Kolom `D/CS/FQ/TS` adalah jumlah penempatan aset pada bab dalam volume, bukan jumlah aset unik.

| Volume | Judul dan tujuan | Bab | Audience utama | Modul aktual | Hal. | SS | D | CS | FQ | TS |
|---|---|---:|---|---|---:|---:|---:|---:|---:|---:|
| I | Foundation, Access Context, dan Navigation: orientasi, audience, auth, shell | 4 | Semua | Scope, role/branch concept, auth, navigation/notification/error | 24 | 10 | 2 | 2 | 6 | 2 |
| II | Dashboard, Analytics, dan Approval: membaca kondisi dan action queue | 4 | OWN, ADM, PUR, SUP, AUD | Enterprise Dashboard, Procurement Dashboard, Analytics, Approval Center | 40 | 22 | 4 | 6 | 12 | 6 |
| III | Access Control dan Organization: administrasi akses serta cabang | 4 | ADM, SUP, AUD, DEV | Role, Permission, User, Branch | 28 | 14 | 2 | 4 | 8 | 4 |
| IV | Master Data dan Customer Engagement: sumber transaksi | 10 | ADM, PUR, CSH, FIN, NEW | Supplier, procurement letter, return reason, product/support, patient, customer type, membership, loyalty, promotion | 80 | 42 | 6 | 12 | 24 | 12 |
| V | Procurement: permintaan sampai penerimaan/return/reconciliation | 5 | PUR, WH, SUP, FIN, OWN | PR, PO, Goods Receiving, Supplier Return, Reconciliation | 56 | 32 | 5 | 9 | 18 | 9 |
| VI | Inventory dan Warehouse: stock, batch, expiry, movement | 5 | WH, PUR, SUP, ADM | Stock, Opening Stock, Warehouse, Transfer, Monitoring ED | 48 | 26 | 5 | 7 | 14 | 7 |
| VII | Sales, Cash, Receivable, dan Customer Return | 4 | CSH, FIN, SUP, OWN, WH | POS/Sales, Cash, Patient Receivable, Customer Return/Exchange | 44 | 25 | 4 | 7 | 14 | 7 |
| VIII | Clinic dan Workforce: patient care sampai attendance | 8 | NEW, ADM, CSH, SUP, DEV | Doctor, Pharmacist, Queue, Examination, Prescription, Medical Record, Shift, Attendance | 76 | 41 | 8 | 11 | 22 | 11 |
| IX | Supplier Finance dan Financial Ledger | 7 | FIN, PUR, OWN, SUP, AUD | Supplier Invoice/Payment/Debt/Credit Note/Statement/360, Financial Record | 64 | 34 | 7 | 9 | 18 | 9 |
| X | Reporting, Documents, Audit, Printing, dan Data Exchange | 7 | OWN, ADM, FIN, AUD, TRN, DEV | Reports, Registry, Template, Signature, Audit, Print, Import/Export | 70 | 39 | 6 | 11 | 22 | 11 |
| XI | System Operations, API, dan Reference | 8 | ADM, AUD, TRN, DEV | Settings, Backup/Restore, Health/Scheduler, API, status, permission/validation, indexes, glossary | 68 | 24 | 4 | 6 | 22 | 12 |
| **Total** | **Official Enterprise ERP User Manual** | **66** | **Seluruh audience** | **Seluruh implementasi discovery** | **598** | **309** | **53** | **84** | **180** | **90** |

## 5. Chapter Structure

### 5.1 Template wajib bab modul

Seluruh 60 bab modul/teknis memakai urutan content slot berikut. Slot yang tidak didukung implementasi harus tetap dicantumkan sebagai `Tidak tersedia pada modul ini` disertai cross-reference, bukan diisi dengan fitur rekaan.

| No. | Subbab wajib | Isi yang direncanakan pada PROMPT-03 | Bukti utama |
|---:|---|---|---|
| 1 | Pendahuluan | Posisi modul pada ERP dan masalah bisnis yang ditangani | Menu/screen/module inventory |
| 2 | Tujuan | Outcome pengguna, bukan deskripsi teknis | Controller/service behavior |
| 3 | Business Process | Actor, prerequisite, input, action, output, downstream impact | Workflow/business rule |
| 4 | Workflow | Status awal, transisi, terminal state, exception | Enum/service/status history |
| 5 | Flow Diagram | Referensi ID diagram dan scope node/edge | Diagram Blueprint |
| 6 | Halaman yang Dijelaskan | Route, screen, modal, output surface, endpoint non-screen yang relevan | Route/Blade inventory |
| 7 | Screenshot yang Dibutuhkan | Urutan, nama, tujuan, state, role/branch, masking | Screenshot Blueprint |
| 8 | Field yang Dijelaskan | Label UI, arti, tipe, wajib/kondisional, source relation, contoh aman | Blade/FormRequest/model |
| 9 | Button yang Dijelaskan | Label/icon, permission, prerequisite status, efek, confirmation | Blade/JS/controller/policy |
| 10 | Status | Nilai enum internal, label UI, arti dan allowed transition | Enum/service |
| 11 | Badge | Warna/label yang terlihat dan makna operasional | Blade/JS |
| 12 | Filter | Field filter, default, kombinasi, branch/date behavior | Controller/DataTable/report |
| 13 | Search | Searchable column, exact/partial match dan empty result | DataTable/query |
| 14 | Export | Target, format, filter/detail mode, size guard, permission | ImportExport/ReportService |
| 15 | Print | Document type, template/paper/driver, preview/reprint/history | ReceiptService/print route |
| 16 | Validation | FormRequest rule dan service-level guard dipisahkan | FormRequest/service |
| 17 | Permission | Permission, policy method, branch/ownership, role example | Seeder/middleware/policy |
| 18 | Timeline | Status history, timestamp, actor, source relation | History model/service/view |
| 19 | Audit Trail | Event, actor, before/after/context, viewer evidence | AuditTrailService/AuditLog |
| 20 | Business Rule | Rule ID/statement, trigger, reject/warning/posting behavior | Discovery section 5 |
| 21 | Contoh Penggunaan | Contoh pendek berbasis data demo, bukan studi kasus penuh | Actual UI flow |
| 22 | Case Study | Referensi CS dan outcome yang harus dibuktikan | Case Study Blueprint |
| 23 | FAQ | Daftar FQ relevan; jawaban ditulis pada PROMPT-03 | FAQ Blueprint |
| 24 | Troubleshooting | Daftar TS relevan; solusi ditulis pada fase yang diizinkan | Troubleshooting Blueprint |
| 25 | Tips | Efisiensi penggunaan yang benar-benar didukung UI | Blade/JS/helper text |
| 26 | Best Practice | Urutan kerja, segregation, review, dan data hygiene tanpa rule baru | Existing guard/audit |
| 27 | Kesalahan Umum | Input/status/permission/branch mistake yang terobservasi dari guard | Validation/test |
| 28 | Hubungan dengan Modul Lain | Link bab upstream/downstream dan shared workspace | Cross Reference Matrix |
| 29 | Ringkasan | Outcome, status penting, output, dan next chapter | Seluruh bukti bab |

Enam bab referensi (1.1, 1.2, 11.5-11.8) memakai delapan slot: Scope, Audience, Terminology, Reference Matrix, Usage Boundary, Cross-reference, Maintenance Note, Summary.

### 5.2 Profil estimasi bab

Kode profil pada katalog bab menetapkan seluruh estimasi wajib. `D`, `CS`, `FQ`, dan `TS` adalah penempatan/referensi aset pada bab.

| Profil | Karakter | Halaman | Screenshot | Diagram | Studi Kasus | FAQ | Troubleshooting |
|---|---|---:|---:|---:|---:|---:|---:|
| A | Foundation ringkas | 4 | 1 | 0 | 0 | 1 | 0 |
| B | Master sederhana | 6 | 3 | 0 | 1 | 2 | 1 |
| C | Operasional standar | 8 | 4 | 1 | 1 | 2 | 1 |
| D | Transaksi/lifecycle kompleks | 12 | 7 | 1 | 2 | 4 | 2 |
| E | Governance/technical operations | 10 | 3 | 1 | 1 | 3 | 2 |
| R | Reference/appendix | 6 | 1 | 0 | 0 | 2 | 1 |

### 5.3 Katalog bab lengkap

| Bab | Judul | Tujuan bab | Target pembaca | Profil | Hubungan bab utama |
|---|---|---|---|---|---|
| 1.1 | Ruang Lingkup ERP dan Cara Menggunakan Manual | Menetapkan batas aplikasi, struktur buku, simbol, dan cara memilih jalur baca | Semua | A | Seluruh bab; 11.8 |
| 1.2 | Audience, Role, Permission, dan Branch Context | Membedakan persona dokumentasi dari role seed serta menjelaskan access layers | Semua, DEV | A | 3.1-3.4; 11.6 |
| 1.3 | Login, Password, Session, dan API Authentication Context | Merencanakan login, reset, forced change, timeout, logout, serta pengantar token | Semua | C | 3.3; 11.4 |
| 1.4 | Application Shell, Navigation, Search, Notification, dan Error | Menjelaskan sidebar, global search, feedback, notification render-time, 403/404/419/500 | Semua | C | 2.1; 10.5; 11.3 |
| 2.1 | Enterprise Dashboard | Membaca metrik hari ini, pending approval, outstanding, dan link workspace | OWN, ADM, SUP, NEW | C | 2.4; 5-10 |
| 2.2 | Procurement Command Center | Membaca pipeline PR sampai credit note, aging, trend, health, dan insight | OWN, PUR, FIN, SUP | D | 5.1-5.5; 9.1-9.6 |
| 2.3 | Analytics dan Customer Return BI | Membaca KPI/charts, ranking, return aging/net-sales impact dan recommendation rule-based | OWN, SUP, AUD, FIN | D | 7.4; 10.1; 10.7 |
| 2.4 | Approval Center | Memahami approval queue, source context, decision, segregation, dan audit trail | OWN, SUP, PUR, WH | C | 5.1; 6.1; 7.2; 7.4 |
| 3.1 | Role Management | Mengelola role dan permission matrix tanpa privilege escalation | ADM, AUD, DEV | B | 3.2; 3.3; 11.6 |
| 3.2 | Permission Management | Mengelola 41 modul x 8 action serta membedakan seed dan route usage | ADM, AUD, DEV | B | 3.1; 11.6 |
| 3.3 | User Management dan Login History | Mengelola identity, role, branch mapping, primary branch, status dan password | ADM, SUP, AUD | C | 1.3; 3.1-3.4 |
| 3.4 | Branch dan Operating Hours | Mengelola cabang/jam operasi sebagai scope seluruh query dan transaksi | ADM, SUP, DEV | C | 3.3; 6.3; seluruh transaksi |
| 4.1 | Supplier Master | Mengelola supplier, tax/PKP, term, bank metadata, status, dan link Supplier 360 | ADM, PUR, FIN | C | 5; 9.1-9.6 |
| 4.2 | Procurement Letter | Mengelola nomor/jenis/validity surat procurement dan product type | ADM, PUR | B | 5.2; 10.2-10.4 |
| 4.3 | Return Reason | Mengelola alasan sale/purchase return, evidence dan approval flags | ADM, PUR, SUP | B | 5.4; 7.4 |
| 4.4 | Master Produk | Mengelola identity, type, category, unit, barcode, rack, policy, tax, pricing dan supplier | ADM, PUR, WH, CSH | D | 4.5; 5; 6; 7.1 |
| 4.5 | Product Support Master | Menjelaskan category/group/manufacturer/unit/dosage sebagai tab/modal, bukan menu mandiri | ADM, PUR | B | 4.4 |
| 4.6 | Patient Master dan Visit | Mengelola patient, customer context, visit, dan hubungan klinik/penjualan | ADM, CSH, NEW | D | 4.7-4.9; 7.3; 8.3-8.6 |
| 4.7 | Customer Type | Mengelola discount, credit eligibility/limit dan pengaruh pada sale | ADM, CSH, FIN | B | 4.6; 7.1; 7.3 |
| 4.8 | Membership | Mengelola level dan patient membership, period, status, dan history | ADM, CSH | C | 4.6; 4.9; 7.1 |
| 4.9 | Loyalty Point | Menjelaskan earn/redeem/adjustment/expiry dan balance patient | ADM, CSH, FIN | C | 4.8; 7.1; 7.4 |
| 4.10 | Promotion | Mengelola percent/nominal/buy-X-get-Y, period, product/customer scope dan quota | ADM, CSH | C | 4.4; 4.7; 7.1 |
| 5.1 | Purchase Request | Menjelaskan draft, product insight, warning/recommendation, approval, timeline, attachment dan conversion | PUR, WH, SUP, OWN | D | 2.4; 4.4; 5.2 |
| 5.2 | Purchase Order | Menjelaskan PO lifecycle, supplier/items/tax, status transition, print dan source PR | PUR, WH, SUP | D | 5.1; 5.3; 5.5 |
| 5.3 | Goods Receiving | Menjelaskan batch/expiry/condition, partial/full/over-delivery, stock dan financial posting | PUR, WH, FIN, SUP | D | 5.2; 6.1; 9.1 |
| 5.4 | Supplier Return | Menjelaskan source receipt, remaining qty, approval/shipping/CN/completion dan stock decrement | PUR, WH, FIN, SUP | D | 5.3; 6.1; 9.4 |
| 5.5 | Procurement Reconciliation | Membandingkan PO, receipt, return, invoice, payment, CN dan audit secara read-only | PUR, FIN, AUD, OWN | C | 5.2-5.4; 9.1-9.4 |
| 6.1 | Stock dan Stock Movement | Menjelaskan current/reserved/available, batch/expiry, adjustment, opname dan movement source | WH, PUR, SUP, AUD | D | 5.3-5.4; 6.2-6.5; 7.1/7.4 |
| 6.2 | Opening Stock | Menjelaskan initial posting, cost/source/reference, movement dan immutability | WH, ADM, AUD | C | 4.4; 6.1 |
| 6.3 | Warehouse dan Product Mapping | Mengelola central/branch warehouse, status, branch, mapping/default product | ADM, WH, PUR | C | 3.4; 6.1; 6.4 |
| 6.4 | Warehouse Transfer | Menjelaskan requested/approved/rejected/shipped/received/cancelled dan transfer out/in | WH, SUP, AUD | D | 6.1; 6.3 |
| 6.5 | Monitoring ED | Membaca expired/near-expiry per batch, warehouse, supplier, category dan report | WH, PUR, SUP, OWN | C | 4.4; 6.1; 10.1 |
| 7.1 | Sales/POS | Menjelaskan FEFO, pricing/tax/promo, prescription/customer, payment, stock, finance, loyalty, void dan print | CSH, SUP, FIN, WH | D | 4.4-4.10; 6.1; 7.2-7.4; 8.5 |
| 7.2 | Cash Session | Menjelaskan open/close, expected/actual, variance, approval, shift dan cash source | CSH, SUP, FIN, AUD | D | 7.1; 8.7; 9.7 |
| 7.3 | Patient Receivable | Menjelaskan sale credit, due/outstanding, installment/payment, status dan financial relation | CSH, FIN, SUP | C | 4.6-4.7; 7.1; 9.7 |
| 7.4 | Customer Return dan Exchange | Menjelaskan eligibility, approval, inspection/disposition, settlement, stock, document, BI dan net sales | CSH, WH, FIN, SUP, OWN | D | 2.3-2.4; 6.1; 7.1; 10.2 |
| 8.1 | Doctor Master dan Schedule | Mengelola identity/SIP/specialization, user, branch dan schedule | ADM, NEW, SUP | C | 3.3-3.4; 8.3-8.5 |
| 8.2 | Pharmacist Master dan Permit Document | Mengelola identity, permit, branch/user, document/history dan expiry | ADM, WH, SUP | C | 3.3-3.4; 7.4; 8.5 |
| 8.3 | Patient Queue | Menjelaskan numbering dan waiting/called/serving/finished/skipped/cancelled lifecycle | NEW, CSH, SUP | C | 4.6; 8.1; 8.4 |
| 8.4 | Medical Examination | Menjelaskan complaint, assessment, vital signs, completion, queue update dan prescription generation | NEW, SUP, DEV | D | 8.1; 8.3; 8.5-8.6 |
| 8.5 | Prescription | Menjelaskan draft/pending/verified/cancelled, item/dosage, pharmacist verification, POS dan print label | CSH, WH, SUP | D | 7.1; 8.1-8.4; 8.6; 10.6 |
| 8.6 | Medical Record Timeline dan Attachment | Menjelaskan visit/examination/prescription/attachment chronology, archive dan audit | NEW, AUD, DEV | D | 4.6; 8.4-8.5; 10.5 |
| 8.7 | Shift dan Shift Session | Mengelola master shift, open/close session, tolerance, attendance dan cash relation | ADM, CSH, SUP | C | 7.2; 8.8 |
| 8.8 | Attendance | Menjelaskan check-in/break/check-out, leave/permit/overtime request dan approval | NEW, ADM, SUP | C | 2.4; 8.7 |
| 9.1 | Supplier Invoice | Menjelaskan GR identity, draft/register/verify/awaiting/partial/paid, mismatch, attachment dan print | FIN, PUR, AUD | D | 5.3/5.5; 9.2-9.3 |
| 9.2 | Supplier Payment | Menjelaskan eligibility, draft/verify/settle/cancel, amount, outstanding, debt dan attachment | FIN, PUR, SUP, AUD | D | 9.1; 9.3; 9.7 |
| 9.3 | Supplier Debt | Menjelaskan payable, due/aging, partial/full payment dan source invoice | FIN, OWN, AUD | C | 9.1-9.2; 9.7 |
| 9.4 | Credit Note dan Ledger | Menjelaskan registration/usage/adjustment/expiry/cancel, balance, dashboard dan PDF | FIN, PUR, OWN, AUD | C | 5.4; 9.2-9.3; 9.5 |
| 9.5 | Supplier Account Statement | Menjelaskan opening, debit, credit, running/closing balance serta print/export | FIN, PUR, AUD | C | 4.1; 9.1-9.4; 9.6 |
| 9.6 | Supplier 360 | Menggabungkan profile, PO, GR, invoice, payment, return, debt dan CN | OWN, PUR, FIN, AUD | C | 4.1; 5; 9.1-9.5 |
| 9.7 | Financial Record dan Operational Expense | Menjelaskan posted/voided ledger, direction/account/payment, source/reversal dan manual expense | FIN, OWN, AUD | C | 7.1-7.3; 9.1-9.4 |
| 10.1 | Reports dan Report Registry | Menjelaskan 30 definition, filter, preview/summary, branch scope, generation/export dan registry | OWN, FIN, AUD, SUP | D | 2.3; seluruh source; 10.7 |
| 10.2 | Document Registry | Menjelaskan generated/published/archived/superseded/voided, version, download/print/history | ADM, AUD, DEV | D | 7.4; 10.3-10.6 |
| 10.3 | Document Template | Mengelola template, module/type/branch, version, preview/PDF dan signature relation | ADM, AUD | C | 10.2; 10.4; 10.6 |
| 10.4 | Document Signature | Mengelola signer/title/type/module/branch/validity/image dan template relation | ADM, AUD | B | 10.2-10.3 |
| 10.5 | Audit Trail Viewer | Menelusuri event/module/user/date, actor, before/after/context dan source | AUD, ADM, DEV | C | Seluruh transaksi; 10.1-10.2 |
| 10.6 | Printing dan Reprint Governance | Menjelaskan 14 type, thermal/A4, preview/PDF/Excel/network, history dan failure | ADM, CSH, FIN, AUD | D | 7.1; 8.5; 9; 10.2-10.5 |
| 10.7 | Import dan Export | Menjelaskan 3 CSV import target, 15 export target, CSV/Excel/PDF, filter/detail, row result dan size guard | ADM, FIN, AUD, DEV | D | 4.1/4.4/4.6; 10.1-10.2 |
| 11.1 | System Settings | Menjelaskan 140 setting/17 group dan pengaruh aktual pada business behavior/output | ADM, OWN, DEV | D | Seluruh modul; 11.2-11.3 |
| 11.2 | Backup, Restore, dan Recovery Reconciliation | Menjelaskan recovery set, lock, signature/checksum, maintenance, journal, rollback/reconcile | ADM, AUD, DEV | D | 11.1; 11.3 |
| 11.3 | Health, Maintenance, Scheduler, dan Notification Operations | Menjelaskan health endpoint, 6 command, 3 schedule dan alert render-time | ADM, AUD, DEV | E | 1.4; 11.1-11.2 |
| 11.4 | API v1 | Menjelaskan auth/docs dan read resources, token TTL/ability/permission/branch/throttle | DEV, ADM, AUD | E | 1.3; 3.2-3.4 |
| 11.5 | Status dan Lifecycle Reference | Menjadi indeks enum/status internal, label UI dan diagram lifecycle | Semua, DEV | R | Bab transaksi terkait |
| 11.6 | Permission, Policy, Validation, dan Branch Reference | Menjadi matriks 328 permission, route subset, 41 policy, 96 FormRequest dan guards | ADM, AUD, DEV, TRN | R | 1.2; 3; seluruh modul |
| 11.7 | FAQ dan Troubleshooting Index | Mengindeks pertanyaan/gejala tanpa menduplikasi jawaban/solusi | Semua, TRN | R | Seluruh bab |
| 11.8 | Glossary, Route/Screen Index, dan Cross-reference Index | Menyatukan terminology UI/enum, menu, route group, screen, output dan XR | Semua, DEV, TRN | R | 1.1; seluruh bab |

## 6. Learning Path

### 6.1 Foundation wajib

Semua jalur dimulai dengan urutan berikut:

`1.1 Ruang Lingkup -> 1.2 Role/Permission/Branch -> 1.3 Login -> 1.4 Navigation/Error -> 2.1 Enterprise Dashboard`

Pembaca tidak boleh langsung memulai bab transaksi sebelum memahami role/branch context dan arti status/action. Trainer boleh menyingkat foundation hanya setelah pre-assessment membuktikan kompetensi tersebut.

### 6.2 Jalur per audience

| Track | Urutan belajar setelah foundation | Checkpoint kompetensi | Rujukan akhir |
|---|---|---|---|
| Owner | 2.2 -> 2.3 -> 2.4 -> 5.5 -> 7.4 -> 9.5/9.6 -> 10.1/10.5 -> 11.2 | Dapat membaca KPI, approval, outstanding, net sales, audit dan recovery risk | 11.5-11.8 |
| Administrator | 3.1 -> 3.2 -> 3.3 -> 3.4 -> Volume IV -> 10.2-10.7 -> 11.1-11.3 | Dapat menyiapkan akses/master/settings serta governance tanpa melanggar scope | 11.6 |
| Purchasing | 4.1-4.5 -> 2.2/2.4 -> 5.1 -> 5.2 -> 5.3 -> 5.4 -> 5.5 -> 9.1/9.4 | Dapat menjalankan procurement end-to-end dan membaca exception | 10.1 |
| Warehouse | 4.4-4.5 -> 5.3-5.4 -> 6.1 -> 6.2 -> 6.3 -> 6.4 -> 6.5 -> 7.4 | Dapat mengendalikan batch/expiry/movement/disposition tanpa duplicate posting | 11.5 |
| Cashier | 4.6-4.10 -> 8.3/8.5 -> 8.7 -> 7.2 -> 7.1 -> 7.3 -> 7.4 -> 10.6 | Dapat membuka kas, bertransaksi, menangani output dan return front desk | 11.7 |
| Finance | 5.5 -> 7.2/7.3 -> 9.1 -> 9.2 -> 9.3 -> 9.4 -> 9.5/9.6 -> 9.7 -> 10.1 | Dapat merekonsiliasi saldo/source dan menelusuri posting/reversal | 10.5 |
| Auditor | 1.2 -> 2.3/2.4 -> 5.5 -> 9.5/9.7 -> 10.1 -> 10.2 -> 10.5 -> 10.6 -> 11.2 | Dapat menghubungkan source, status, document/report/print history, dan audit event | 11.5-11.8 |
| Supervisor | 2.2-2.4 -> 5 -> 6 -> 7 -> 8.7/8.8 -> 9 -> 10.1/10.5 | Dapat memutus approval, membaca exception dan memverifikasi dampak lintas modul | 11.6 |
| Pegawai Baru | Foundation -> bab master yang diperlukan -> satu jalur fungsi -> FAQ/TS bab terkait | Lulus walkthrough layar, istilah, status, validasi dan permission dasar | 11.7-11.8 |
| Trainer | Foundation -> seluruh volume overview -> 13-17 blueprint asset -> track audience yang diajar | Dapat menyiapkan demo role/branch/data, capture, case, assessment dan cross-reference | 15-17 blueprint ini |
| Developer Baru | 1.2-1.4 -> 3 -> satu domain bisnis -> 10.2/10.5/10.7 -> 11.1-11.6 | Dapat menelusuri route -> controller -> request/policy -> service -> model/output/audit | `DOCUMENTATION_DISCOVERY.md` |

### 6.3 Tingkat pembelajaran

| Tingkat | Cakupan | Bukti selesai pada manual final |
|---|---|---|
| L0 Orientation | Foundation dan glossary | Dapat menemukan menu, role/branch context, status dan bantuan |
| L1 Observe | Dashboard/list/detail/filter/search | Dapat membaca data tanpa action mutating |
| L2 Operate | Create/edit/action/print/export sesuai permission | Dapat menyelesaikan happy path dengan data demo |
| L3 Control | Approval, exception, timeline, audit, reconciliation | Dapat menjelaskan mengapa action diterima/ditolak |
| L4 Administer | Access/master/setting/backup/API | Dapat menjaga konfigurasi dan governance tanpa membuat rule baru |
| L5 Train/Develop | Cross-reference, source evidence, case dan troubleshooting | Dapat mengajar atau menelusuri implementasi aktual |

## 7. Module Blueprint

### 7.1 Aturan pewarisan

Setiap baris `MOD-*` di bagian 7.2-7.4 wajib ditulis dengan 29 slot bagian 5.1. Kolom berikut mengunci scope khusus agar penulis PROMPT-03 tidak mengarang field, button, workflow, output, atau permission. Filter/search hanya ditulis bila ada di screen/query aktual; export/print/timeline/audit yang tidak tersedia harus ditandai dan diarahkan ke bab terkait.

### 7.2 Foundation, dashboard, access, dan master modules

| ID/Bab | Screen/surface aktual | Field, filter, search, dan button yang direncanakan | Workflow, status, output, timeline | Validation, permission, audit, dan relation |
|---|---|---|---|---|
| MOD-AUTH / 1.3 | `auth/login`, `forgot-password`, `reset-password`, `force-password-change` | Identifier/password; email; token/password confirmation; Login, Kirim Tautan, Reset, Ubah Password, Logout | guest -> authenticated -> optional forced change -> dashboard/POS -> timeout/logout; LoginHistory | Auth request classes, throttle, active user, session; auth audit; cross-ref User/API |
| MOD-SHELL / 1.4 | `layouts/app`, global nav/search/notification; errors 403/404/419/500 | Sidebar group/item, `Ctrl/Cmd+K`, profile/logout, notification dropdown, flash/error states | Active menu, responsive shell, render-time alert, safe error recovery; no persistent inbox | Route existence + permission visibility; branch-scoped alerts; security headers; audit only pada action source |
| MOD-DASH / 2.1 | `dashboard` | Branch context; KPI/card drill-down; no mutating form | Today purchase/receipt/sale/returns, pending approvals, outstanding receive, user/system cards | `dashboard.view`, accessible branch query; no direct export form beyond registered target; source audit in modules |
| MOD-PROC-DASH / 2.2 | `master/procurement-dashboard/index` dan `print` | from/to, period, branch; Apply/Reset/Print/Export; KPI/pipeline/table/chart drill-down | Read-only snapshot: executive/today/month metrics, module health, aging, supplier/product/trend, insight | `purchases.view`, branch scope, date validation; Report/ImportExport audit; relation PR-PO-GR-invoice-payment-return-CN |
| MOD-ANALYTICS / 2.3 | `master/analytics/index` | from/to/branch dan customer-return filter cashier/pharmacist/product/reason/status; Refresh/Export | KPI/chart/ranking/aging/heatmap/comparison; recommendation rule-based, bukan AI | `analytics.view`, filter validation, branch scope; report/export registry/audit; source sale/return/stock/clinic |
| MOD-APPROVAL / 2.4 | `master/approvals/index` | Filter status/type/module/requester/date; Approve/Reject + note; source detail | Pending decision -> approved/rejected; source status diperbarui hanya oleh service terkait; approval trail | Alternative approve permission, source policy, creator segregation/threshold; ApprovalRequest + audit |
| MOD-ROLE / 3.1 | `access/roles/index` | name, description, permission matrix; search; Create/Edit/Delete/Detail | CRUD role; assigned-user context; tidak memiliki lifecycle transaksi | Store/UpdateRoleRequest, `roles.*`, RolePolicy, escalation/delete guard, audit model event |
| MOD-PERM / 3.2 | `access/permissions/index` | name/module/action/description; module/action filter/search; CRUD | 41 module x 8 action seed; route memakai subset 156 nama; grouped badges | Permission requests, `permissions.*`, PermissionPolicy, protected canonical name/delete, audit |
| MOD-USER / 3.3 | `master/users/index` | identity/email/username/password, role, branches, primary, status/force flag; role/branch/status search; Reset/Activate/Deactivate | create/update; active/inactive; forced password; login history; no transaction lifecycle | User requests, `users.*`, UserPolicy, primary branch in mapping, anti escalation, audit/login relation |
| MOD-BRANCH / 3.4 | `master/branches/index` | code/name/contact/address/status/operating hours; status/search; CRUD | active/inactive master; operating-hour rows; downstream branch scope | Branch requests, `branches.*`, BranchPolicy, unique code, dependency/ownership guard, audit |
| MOD-SUPPLIER / 4.1 | `master/suppliers/index` | code/name/contact/address/tax/PKP/term/bank/status; status/PKP/city/search; CRUD/360/Export | active/inactive; supplier detail and downstream summaries | Supplier requests, `suppliers.*`, SupplierPolicy, active guard in procurement, audit; relation Volume V/IX |
| MOD-PROC-LETTER / 4.2 | `master/procurement-letters/index` | number/title/type/supplier/branch/date/validity/product types/status; filters/search; CRUD | Letter identity/validity/status; document numbering/output relation | ProcurementLetter requests, permission/policy, unique number and relation validation, audit |
| MOD-RETURN-REASON / 4.3 | `master/return-reasons/index` | code/name/type/category/evidence/approval flags/status; filter type/category/status/search; CRUD | active/inactive reason policy for sale/purchase returns | ReturnReason requests, `return-reasons.*`, policy, active/type guard at return, audit |
| MOD-PRODUCT / 4.4 | `master/medicines/index`; route utama `/products`, alias `/medicines` | identity/type/category/group/manufacturer/unit/barcode/rack, batch/expiry/tax/pricing/supplier/status; dimensions/status/search; CRUD/Simulate/History/Export | active/inactive; price/cost/purchase history; no standalone category/rack/tax screen | Medicine requests, `medicines.*`, MedicinePolicy, engine pricing/tax/cost/unit/policy, audit; relation inventory/POS/procurement |
| MOD-PRODUCT-SUPPORT / 4.5 | Tab/modal support pada Master Produk; alias support routes | support type, code/name/status/order/options; tab search; Add/Edit/Delete | Category/group/manufacturer/unit/dosage maintenance; embedded, bukan menu | MedicineSupport requests, `medicines.*`, relation-in-use guard, audit; parent 4.4 |
| MOD-PATIENT / 4.6 | `master/patients/index` | identity/MRN/gender/birth/contact/address/branch/customer type; visit input; filters/search; CRUD/Visit/Export | active/inactive; registered/completed/cancelled visit; links membership/queue/medical record | Patient requests, `patients.*`, PatientPolicy, uniqueness/branch guard, audit; clinical/customer relations |
| MOD-CUSTOMER-TYPE / 4.7 | `master/customer-types/index` | code/name/discount/credit eligibility/limit/status; status/search; CRUD | active/inactive master; affects sale pricing and credit | CustomerType requests, settings permission family, CustomerTypePolicy behavior via controller; audit and patient/sale relation |
| MOD-MEMBERSHIP / 4.8 | `master/memberships/index` | level benefit/discount/points/status; patient/level/number/start/end/status; filters/search; CRUD/Enroll | level active/inactive; membership active/inactive/suspended/expired; history | Four membership requests, `memberships.*`, two policies, period/unique patient rules, audit; loyalty/sale relation |
| MOD-LOYALTY / 4.9 | `master/loyalty-points/index` | patient/membership/type/points/reference/expiry/note; patient/type/date/search; Earn/Redeem/Adjust | earn/redeem/adjustment/expired; balance/history | Loyalty request, `loyalty-points.*`, LoyaltyPointTransactionPolicy, nonnegative/balance guard, sale/void/return relation, audit |
| MOD-PROMOTION / 4.10 | `master/promotions/index` | code/name/type/value/buy-X-get-Y/period/product/customer/min/quota/status; filter/search; CRUD | percent/nominal/buy_x_get_y; active period/quota eligibility | Promotion requests, `promotions.*`, PromotionPolicy, date/value/scope validation, PricingEngine/POS relation, audit |

### 7.3 Procurement, inventory, sales, dan customer return modules

| ID/Bab | Screen/surface aktual | Field, filter, search, dan button yang direncanakan | Workflow, status, output, timeline | Validation, permission, audit, dan relation |
|---|---|---|---|---|
| MOD-PR / 5.1 | `master/purchase-requests/index` dan `print` | branch/warehouse/priority/needed date/reason/items qty-unit-cost-note/attachments/lock; filters status/priority/date/search; Save/Submit/Approve/Reject/Cancel/Convert/Print/Export | draft -> submitted -> waiting_approval atau approved -> rejected/cancelled/converted/completed; KPI, product insight, warning/recommendation, history | PR requests, `purchase-requests.*`, policy, branch/active product/min item/idempotency/optimistic lock/creator segregation; attachment lifecycle dan audit |
| MOD-PO / 5.2 | PO workspace pada `master/purchases/index`; generic PO print | supplier/branch/order date/items/cost/tax/note/status; filters status/supplier/date/search; Create/Edit/Submit/Approve/Order/Receive/Cancel/Print/Export | draft -> submitted -> approved -> ordered -> partial/full -> closed; `received` compatibility; status history | Purchase requests, `purchases.*`, PurchaseOrderPolicy, active supplier/product, transition map, idempotency; PR source dan audit |
| MOD-GR / 5.3 | Receiving workspace/modal pada `master/purchases/index`; receipt output | PO/items qty/batch/expiry/condition/accept-full/attachments/idempotency; receipt/supplier/date/invoice filters; Receive/Confirm/Print/Export | ordered -> partially_received/fully_received; stock/item history; financial only on full; over/under/partial exception | ReceivePurchaseRequest, receive policy, qty remaining, batch/expiry, good condition, expired reject, explicit overdelivery; row lock/audit/attachment |
| MOD-SUP-RETURN / 5.4 | Supplier Return entry/detail/dashboard pada `master/returns/index` | source receipt/reason/items qty/condition/notes/evidence; type/status/branch/supplier/date filter; Submit/Approve/Pickup/Ship/Receive/CN/Complete/Print/Export | draft -> waiting approval -> waiting pickup -> shipping -> waiting CN -> completed; stock decreases only complete | Return requests, `returns.*`, ReturnOrderPolicy, remaining qty/source branch, approval/evidence; CN/stock/document/audit relation |
| MOD-RECON / 5.5 | Reconciliation section pada purchase workspace | PO/receipt/invoice/return/payment/CN/date/branch/supplier; Verify/Refresh/Export | Read-only calculated comparison; invoice source authoritative setelah tersedia; verification audit | `purchases.view/report`, branch/source integrity; no posting; cross-source mismatch evidence and audit |
| MOD-STOCK / 6.1 | `master/stocks/index` | branch/warehouse/product/batch/expiry; adjustment direction/qty/reason; opname rows/note; filters/search; Adjust/Approve/Opname/History | current/reserved/available; adjustment pending/posted; opname pending approval -> completed/cancelled; movement timeline | Stock requests, `stocks.*`, MedicineStockPolicy, InventoryEngine, no pre-approval mutation, batch/expiry/minus/duplicate guard; source audit |
| MOD-OPENING / 6.2 | `master/opening-stocks/index` | branch/warehouse/product/batch/expiry/qty/cost/source/reference/note; filters date/source/search; Post | opening source enum -> immutable stock movement/cost reference output | StoreOpeningStockRequest, stock create permission, same-branch active product/warehouse, qty/cost rules, no update after post, audit |
| MOD-WAREHOUSE / 6.3 | `master/warehouses/index` | code/name/type/branch/status; product mapping/default; filters branch/type/status/search; CRUD/Map | central/branch, active/inactive; mapping tabs; stock relation | Warehouse/mapping requests, `warehouses.*`, two policies, unique code/same-branch/default guard, dependency audit |
| MOD-TRANSFER / 6.4 | `master/warehouse-transfers/index` | source/destination/items qty/batch/note; reject reason; filters source/target/status/date/search; Submit/Approve/Reject/Ship/Receive/Cancel | requested -> approved/rejected -> shipped -> received/cancelled; transfer_out kemudian transfer_in timeline | Transfer requests, `warehouse-transfers.*`, policy approve, source != target/scope/qty/batch/stock guard; transaction lock/audit |
| MOD-EXPIRED / 6.5 | `master/expired-products/index` | supplier/category/product/ED status/branch/warehouse/expiry range; Filter/Reset/Report | Read-only expired/near-expiry batch/qty/value summary dan drill-down | `stocks.view`, accessible branch/warehouse, expiry query; report output/audit only saat generate/export |
| MOD-SALE / 7.1 | `master/sales/index`, `prints/receipt`, generic sale receipt/invoice | branch/patient/customer type/prescription/items-unit-fraction-qty/discount/tax/promo/payments/idempotency; lookup/search; Hold tidak ditemukan sehingga tidak direncanakan; Pay/Print/Void | paid -> voided; stock decrement/restore, cash expected, finance/reversal, loyalty earn/reverse, optional receivable; receipt/invoice | Sale requests, `sales.*`, SalePolicy, open cash/FEFO/nonexpired/stock policy/prescription/customer/payment/tax/pricing/idempotency guards; full audit |
| MOD-CASH / 7.2 | `master/cash/index`; cash print types | branch/shift/opening, actual closing/note, decision; filters cashier/shift/status/date/search; Open/Close/Approve/Reject/Print | open -> pending_approval -> approved/rejected; expected/actual/variance dan cash entries | Cash requests, `cash.*`, CashSessionPolicy, no duplicate session, same branch/shift/open status guard; sale/expense source + audit |
| MOD-PAT-REC / 7.3 | `master/patient-receivables/index` | patient/sale/branch/amount/due/status/note; payment amount/method/date/reference; filters status/due/date/search; Create/Pay/Edit/Detail/Export | unpaid -> installment -> paid/overdue; outstanding/aging/payment history; financial posting | Receivable requests, `patient-receivables.*`, policy, credit eligibility/amount/outstanding/source guard; sale/financial audit |
| MOD-CUST-RETURN / 7.4 | Customer Return/Exchange tabs, dashboard dan final document pada `master/returns/index` | paid sale/reason/items qty/condition/checklist/exchange sale/settlement/payment/refund/inspection result/warehouse/attachments; rich filters; Submit/Approve/Reject/Inspect/Post/Complete/Print/Export | eligibility -> pharmacist/owner approval as needed -> approved -> inspection waiting/in-progress/completed -> settlement -> inventory posted -> completed; sellable/quarantine/destroy; final notes | Return requests, `returns.*`, granular policy, same branch/patient/window/remaining qty/checklist/segregation/threshold/settlement/duplicate inventory/document guard; timeline/audit/BI/report |

### 7.4 Clinic, workforce, dan finance modules

| ID/Bab | Screen/surface aktual | Field, filter, search, dan button yang direncanakan | Workflow, status, output, timeline | Validation, permission, audit, dan relation |
|---|---|---|---|---|
| MOD-DOCTOR / 8.1 | `master/doctors/index` | identity/SIP/specialization/contact/user/branch/schedule/status; filters/search; CRUD/Detail | active/inactive; schedule rows; queue/examination/prescription relation | Doctor requests, `doctors.*`, DoctorPolicy, unique permit/user/branch/schedule validation, audit |
| MOD-PHARMACIST / 8.2 | `master/pharmacists/index` | identity/SIPA/SIPTTK/contact/user/branch/validity/status/document; filters expiry/status/search; CRUD/Download | active/inactive; permit/document/SIP history; return/prescription relation | Pharmacist requests, `pharmacists.*`, PharmacistPolicy, file/validity/ownership guard, AttachmentLifecycleService, audit |
| MOD-QUEUE / 8.3 | `master/queues/index` | patient/doctor/branch/shift/date/complaint; action reason; filters/status/search; Create/Call/Serve/Finish/Skip/Recall/Cancel | waiting -> called -> serving -> finished; skipped recallable; cancelled; number per branch-doctor-shift-date | Queue requests, `queues.*`, PatientQueuePolicy, duplicate/transition/branch/active relation guard, audit; examination link |
| MOD-EXAM / 8.4 | `master/examinations/index` | queue/patient/doctor/complaint/assessment/diagnosis/vitals/notes; filters; Create/Edit/Complete/Cancel/Generate Prescription | draft -> completed/cancelled; completion finishes queue; completed immutable | Examination requests, `examinations.*`, policy, numeric vitals/status/source guard; medical record/audit/prescription relation |
| MOD-PRESCRIPTION / 8.5 | `master/prescriptions/index`; receipt/label print | examination/patient/doctor/branch/items/dose/frequency/duration/instruction/verification note; filters/search; Draft/Edit/Verify/Cancel/Print | draft -> pending_verification -> verified/cancelled; verified immutable; label/receipt and POS relation | Four prescription requests, `prescriptions.*`, PrescriptionPolicy verify, active item/pharmacist/branch/status guard; audit/timeline |
| MOD-MED-RECORD / 8.6 | `master/medical-records/index` | patient/visit/category/title/date/file/note/archive reason; filters/search; Upload/Edit/Archive/Download | Timeline menggabungkan visit/exam/prescription/attachment/audit; attachment archived, tidak hard-delete | MedicalRecord requests, `medical-records.*`, attachment policy, size/MIME/branch/owner guard; AttachmentLifecycleService + audit |
| MOD-SHIFT / 8.7 | `master/shifts/index` | code/name/start/end/tolerance/status; session branch/open/close data; filters/search; CRUD/Open/Close | master active/inactive; session open -> closed; relation attendance/cash | Shift requests, `shifts.*`, ShiftPolicy, overlap/time/branch/session guard, audit |
| MOD-ATTEND / 8.8 | `master/attendance/index` | branch/shift/check-in/break/check-out; leave/permit/overtime period/reason; decision/note; filters; Action/Approve | record checked_in -> on_break -> checked_out; request pending -> approved/rejected | Four attendance requests, `attendance.*`, two policies, duplicate/time/period/status guard; approval/timeline/audit |
| MOD-SUP-INVOICE / 9.1 | `master/supplier-invoices/index` dan `print` | GR/supplier/branch/number/date/due/subtotal/tax/discount/total/items/attachments/idempotency; filters; Save/Register/Verify/Cancel/Print/Export | draft -> registered -> verified -> awaiting_payment -> partially_paid -> paid; cancellation before settlement; mismatch display/timeline | Invoice requests, `supplier-invoices.*`, policy, one GR/identity/source/amount/draft guard; attachment/audit; PO-GR-payment relation |
| MOD-SUP-PAY / 9.2 | `master/supplier-payments/index` dan `print` | invoice/branch/amount/method/account/date/reference/attachments/idempotency; filters; Save/Verify/Settle/Cancel/Print/Export | draft -> verified -> partially_paid/paid; settled immutable; invoice/debt updates | Payment requests, `supplier-payments.*`, policy, eligible invoice/open payment/outstanding/same branch guard; attachment/financial/audit |
| MOD-SUP-DEBT / 9.3 | `master/supplier-debts/index` | supplier/invoice/branch/amount/due/note; payment fields; filters status/due/search; Create/Pay/Edit/Report/Export | unpaid -> partial -> paid/overdue; aging/payment history | Debt requests, `supplier-debts.*`, policy, no duplicate/source/outstanding guard; invoice/payment/financial audit |
| MOD-CN / 9.4 | `master/credit-notes/index` dan `pdf` | supplier/branch/source/amount/expiry/reference/adjust/use/cancel; filters; Register/Use/Adjust/Cancel/Dashboard/Ledger/PDF/Export | active -> partial -> used/expired/cancelled; ledger registration/usage/adjustment/expired/cancelled/opening_balance; running balance | `credit-notes.*`, CreditNotePolicy, source/amount/balance/expiry/idempotent ledger guard; supplier return/payment/debt/audit relation |
| MOD-STATEMENT / 9.5 | `master/supplier-account-statements/index` dan `print` | supplier/from/to/branch; Filter/Reset/Print/Export/source drill-down | Read-only opening, debit, credit, running/closing balance | `suppliers.view`/report/export, supplier/date/branch validation; aggregates PO/GR/invoice/payment/return/debt/CN; generation audit |
| MOD-SUP-360 / 9.6 | `master/suppliers/360` | supplier/period/branch; module tabs/drill-down | Read-only supplier profile dan snapshot PO/GR/invoice/payment/return/debt/CN | SupplierPolicy/accessible branch; source permission retained; no mutation; report/export only melalui routes terkait |
| MOD-FIN-RECORD / 9.7 | `master/financial-records/index` | operational expense category/amount/account/payment/date/reference/note; filters direction/type/status/branch/date/search; Create Expense/Detail | posted -> voided; direction income/expense/payable/receivable/reversal; source/reversal links | Expense request, `financial-records.*`, source service posting, duplicate/reversal/account guard; AuditLog; no standalone manual income screen |

### 7.5 Reporting, governance, system, dan integration modules

| ID/Bab | Screen/surface aktual | Field, filter, search, dan button yang direncanakan | Workflow, status, output, timeline | Validation, permission, audit, dan relation |
|---|---|---|---|---|
| MOD-REPORT / 10.1 | `master/reports/index`; report preview/data/summary/export endpoints | 30 report definitions; key/category/module/filter/date/branch/relation/format; Search/Preview/Generate/Export | Read-only query -> preview/summary -> ReportRegistry -> optional CSV/Excel/PDF; generated/exported metadata | Definition whitelist/fallback note, report/source permission, branch/filter validation, generation/export audit; no source mutation |
| MOD-DOCUMENT / 10.2 | `master/documents/index`; download/print/archive/dashboard/history | document type/module/status/branch/date/search; View/Download/Publish/Archive/Print/Export | generated -> published/archived/superseded/voided; immutable version, source link, print history | DocumentRegistryPolicy, source/branch/status/storage guard, final return document governance, audit; template/signature relation |
| MOD-DOC-TEMPLATE / 10.3 | `master/document-templates/index` dan `pdf` | name/code/type/module/branch/template file/content/version/status; filters/search; CRUD/Preview/PDF | Versioned template -> preview/output -> registry; no transaction mutation | Template requests/controller validation, `documents.*`, DocumentTemplatePolicy, file/type/branch/signature guard, audit |
| MOD-DOC-SIGN / 10.4 | `master/document-signatures/index` | signer/title/type/module/branch/validity/image/status; filters/search; CRUD/Preview | active validity-scoped signature master; template/document relation | Signature requests, `documents.*`, DocumentSignaturePolicy, image <=2MB/validity/branch guard, audit |
| MOD-AUDIT / 10.5 | `master/audit-trails/index` | event/module/user/from/to/search; View Detail | Read-only actor/time/IP/context/before-after/source; global Eloquent + explicit event families | `audit-trails.view`, AuditLogPolicy, accessible context; no edit/delete/export format promised unless route actual |
| MOD-PRINT / 10.6 | `prints/preview`, `prints/receipt`, dedicated print/PDF surfaces | type/source/template/driver/paper/config/copy/network; Preview/HTML/PDF/Excel/Print/Reprint/Activity | 14 generic types, thermal58/80/A4, browser/pdf/network; attempt -> success/failed/reprint; optional registry | Source Gate/policy/branch, ReceiptService dispatcher, setting validation, DocumentPrintHistory + audit; `medical-records.summary` gap warning |
| MOD-IMEX / 10.7 | `master/import-export/index` | import target/file CSV; export target/format/list-detail-ID/report filter; Import/Download Template/Export | 3 master import targets dengan row result; 15 export targets CSV/Excel/PDF; Excel full rows, PDF size guard | ImportMasterDataRequest, `import-export.*` + source permission, target/format/branch/file validation; registry/audit; no transaction import |
| MOD-SETTINGS / 11.1 | `system/settings/index` | 140 typed setting dalam 17 group, branding/receipt upload, backup controls; tab search/save/reset/backup/restore | Configuration affects regional/document/tax/cash/inventory/product/purchase/pricing/sales/return/dashboard/notification/print/upload/backup behavior | UpdateSetting/Restore requests, `settings.*`, SystemSettingPolicy, typed/range/enum/file guard, audit; no rule outside existing definitions |
| MOD-RECOVERY / 11.2 | Backup/restore area pada Settings; console command output | recovery-set path/confirmation, retention, create/prune/restore/reconcile; status/journal | create -> signed manifest/checksum/storage set; restore lock -> validate -> maintenance/stage/commit/rollback/reconcile; scheduled prune | SystemSettingPolicy, checksum/signature/schema/capacity/identity/lock guard, restore journal/audit; no screenshot with sensitive path/data |
| MOD-OPS / 11.3 | `/health`, `/health/ready`, settings/runtime indicators; console only for scheduler | No permanent scheduler UI; document 6 command dan 3 schedule; notification thresholds dari settings/source | Health live/ready; backup daily, prune daily, reconcile 5-min; render-time alerts up to 12; no notification inbox/read state | Public health boundary, command authorization at server, overlap/on-one-server locks, branch/permission alert scope; operational logs/audit where available |
| MOD-API / 11.4 | API docs endpoint dan `/api/v1` JSON; tidak ada Blade CRUD API | auth credential/token; docs; patients/medicines/doctors/sales/stocks query; token/logout | Login -> finite token -> read resource -> logout/revoke; expired/revoked/nonactive/wildcard-invalid behavior | API auth/ability/permission/branch/throttle/JSON middleware, request/controller validation, auth audit; API bukan full ERP CRUD |

### 7.6 Module blueprint completion rule

Sebuah bab modul dianggap siap ditulis hanya bila penulis dapat menunjuk: satu baris MOD, 29 content slot, bab upstream/downstream, screenshot set, diagram bila relevan, minimal satu case-reference, dua FAQ unik, minimal satu troubleshooting-reference, source evidence, serta explicit `tidak tersedia` untuk capability yang memang tidak ada. Bab tidak boleh dinyatakan selesai hanya karena narasi umum sudah ada.

## 8. Business Flow Blueprint

Seluruh 36 workflow discovery menjadi business flow yang wajib didokumentasikan. Kolom fokus menentukan apa yang harus dijelaskan, bukan isi prosedur final.

| ID | Business flow aktual | Bab | Actor utama | Diagram | Fokus penulisan PROMPT-03 |
|---|---|---|---|---|---|
| BF-01 | Web authentication dan session | 1.3 | Semua | DG-07 | Credential, active/forced change, redirect, timeout/logout, LoginHistory |
| BF-02 | API token lifecycle | 11.4 | DEV, ADM | DG-07 | TTL, ability, permission, branch, revoke/expiry/error contract |
| BF-03 | User onboarding | 3.3 | ADM | DG-05/06 | Role, branch mapping, primary, force password, activation, escalation denial |
| BF-04 | Purchase Request | 5.1 | PUR, SUP | DG-09 | Draft/edit lock, submit, auto/manual approval, reject/cancel, conversion |
| BF-05 | Purchase Order | 5.2 | PUR, SUP | DG-10 | Linear transition, compatibility status, cancellation boundary |
| BF-06 | Goods Receiving | 5.3 | WH, PUR | DG-10 | Item/batch/expiry/condition, overdelivery confirmation, partial/full, posting |
| BF-07 | Procurement reconciliation | 5.5 | PUR, FIN, AUD | DG-08 | Source aggregation, official invoice, mismatch, read-only verification |
| BF-08 | Supplier Invoice | 9.1 | FIN, PUR | DG-11 | GR identity, register/verify/awaiting/payment states, mismatch nonblocking |
| BF-09 | Supplier Payment | 9.2 | FIN | DG-11 | Eligibility, one open payment, verify/settle/cancel, outstanding |
| BF-10 | Supplier payable/debt posting | 9.3/9.7 | FIN, AUD | DG-11/19 | Debt reuse/create, payment, financial record, duplicate prevention |
| BF-11 | Supplier Return | 5.4 | PUR, WH | DG-12 | Source receipt, approval/pickup/shipping/CN/completion, stock timing |
| BF-12 | Supplier Credit Note | 9.4 | FIN, PUR | DG-12 | Registration, ledger/balance, usage/expiry/cancel, offset relation |
| BF-13 | POS normal | 7.1 | CSH | DG-13 | FEFO, pricing/tax/promo, payment, stock/cash/finance/loyalty/receipt |
| BF-14 | POS prescription | 8.5/7.1 | CSH, pharmacist persona | DG-13/17 | Verified prescription, same branch/patient, restricted policy, sale linkage |
| BF-15 | POS approval exception | 7.1/2.4 | CSH, SUP | DG-05/13 | Restricted/shortage request, approver context, transaction continuation |
| BF-16 | POS credit/mixed | 7.1/7.3 | CSH, FIN | DG-13/19 | Patient requirement, split rows, child-method limit, receivable output |
| BF-17 | Sale void | 7.1 | CSH, SUP | DG-13/19 | Permission/reason, stock/cash/loyalty/financial reversal |
| BF-18 | Customer Return approval | 7.4 | CSH, pharmacist/owner persona | DG-14 | Invoice eligibility, checklist/window, creator segregation, thresholds |
| BF-19 | Customer Return inspection/disposition | 7.4/6.1 | WH, SUP | DG-14/15 | Waiting/in-progress/results, sellable/quarantine/destroy, posting/document |
| BF-20 | Exchange settlement | 7.4/9.7 | CSH, FIN | DG-14/19 | More/less/equal, additional payment/refund difference/balanced, snapshot |
| BF-21 | Stock adjustment | 6.1/2.4 | WH, SUP | DG-15 | Request/approval, stock lock, minus policy, movement/audit |
| BF-22 | Stock opname | 6.1/2.4 | WH, SUP | DG-15 | Count, pending approval, correction movement, no early mutation |
| BF-23 | Warehouse transfer | 6.4 | WH, SUP | DG-16 | Request/decision/ship/receive, source-target, out/in posting |
| BF-24 | Opening stock | 6.2 | WH, ADM | DG-15 | Initial increase, movement/cost source, no purchase history side effect |
| BF-25 | Clinic queue | 8.3 | NEW, CSH | DG-17 | Number scope dan valid waiting/called/serving/finish/skip/recall/cancel |
| BF-26 | Examination | 8.4 | doctor persona | DG-17 | Draft/completion/cancel, queue completion, immutability, prescription generation |
| BF-27 | Prescription | 8.5 | doctor/pharmacist persona | DG-17 | Draft/pending/verify/cancel, item policy, immutability, POS/print |
| BF-28 | Medical record/attachment | 8.6 | clinic persona, AUD | DG-17/22 | Timeline aggregation, private upload/update/archive, no hard-delete |
| BF-29 | Attendance | 8.8 | Staff, SUP | DG-18 | Check-in/break/out, request approval, duplicate/time guards |
| BF-30 | Shift dan Cash | 8.7/7.2 | CSH, SUP | DG-18 | Open shift/cash, transact, close/approve/reject, close shift constraint |
| BF-31 | Patient Receivable | 7.3/9.7 | CSH, FIN | DG-19 | Create/from credit sale, installment/paid/overdue, financial sync |
| BF-32 | Report lifecycle | 10.1/10.7 | OWN, AUD | DG-21 | Definition/filter/query/registry/preview/export/audit, no mutation |
| BF-33 | Document lifecycle | 10.2-10.6 | ADM, AUD | DG-20 | Generate/publish/version/print/reprint/archive/supersede, checksum/history |
| BF-34 | Master CSV import | 10.7 | ADM | DG-21 | Target/header/parse/per-row validation/result, no transaction import |
| BF-35 | Backup creation | 11.2 | ADM, DEV | DG-24 | Permission/schedule, lock, reconcile, snapshot, signed manifest, journal |
| BF-36 | Restore/recovery | 11.2/11.3 | ADM, DEV, AUD | DG-24 | Preflight, maintenance, stage/commit/rollback/identity/reconcile/concurrency |

Setiap flow final harus memiliki actor, precondition, branch/permission, source, input, valid transition, output, downstream posting, timeline/audit evidence, expected rejection, dan link ke case/FAQ/TS. Flow tidak boleh berhenti pada tampilan tombol.

## 9. Screenshot Blueprint

Tidak ada screenshot yang dibuat pada PROMPT-02. Bagian ini menentukan file yang harus diambil pada PROMPT-03 atau fase capture yang disetujui.

### 9.1 Kode tujuan dan capture standard

| Kode | Tujuan screenshot | Catatan wajib |
|---|---|---|
| O | Orientasi/overview: mengenali screen, title, navigation, KPI/list | Tampilkan role dan branch context |
| F | Filter/search: menemukan data dan memahami default/rentang | Filter aktif dan result count harus terlihat |
| I | Input/action: menjelaskan field, relation, helper, button | Gunakan data demo; required/conditional field terlihat |
| V | Validation/warning/exception: memperlihatkan guard ramah | Jangan menampilkan secret/PII/log internal |
| D | Detail/status/badge: memverifikasi hasil dan current state | Tampilkan source/reference dan totals bila ada |
| T | Timeline/audit/relation: membuktikan chronology/downstream | Actor/tanggal/status terlihat, data sensitif dimasking |
| X | Output: print/PDF/export/attachment/result | Output tidak boleh blank; filter/source metadata terlihat |
| R | Reference: contoh representatif untuk appendix/index | Harus menunjuk bab asal screenshot |

Capture memakai viewport desktop konsisten dan subset mobile untuk shell/POS/transaksi kritis, data demo nonpribadi, timezone/locale yang tercatat, serta nama file `SS-{bab}-{nn}-{slug}.png`. Tidak boleh mengambil screenshot data produksi.

### 9.2 Assignment Volume I-IV

| Bab | Jml | Urutan dan nama screenshot | Tujuan | Catatan khusus |
|---|---:|---|---|---|
| 1.1 | 1 | 01-O Application Shell Overview | O | Reuse sebagai orientasi seluruh volume |
| 1.2 | 1 | 01-R Menu Visibility by Role and Branch | R | Dua state role boleh disandingkan hanya bila label jelas |
| 1.3 | 4 | 01-O Login; 02-I Forgot Password; 03-I Reset Password; 04-I Force Password Change | O/I | Mask email/token/password; seluruh 4 auth surface |
| 1.4 | 4 | 01-V Error 403; 02-V Error 404; 03-V Error 419; 04-V Error 500 | V | Navigation/search/notification dirujuk dari 1.1 dan 2.1 |
| 2.1 | 4 | 01-O Enterprise Dashboard; 02-D KPI Today; 03-D Pending and Outstanding Cards; 04-O Global Search and Notifications | O/D | Branch context dan timestamp snapshot |
| 2.2 | 7 | 01-O Procurement Command Center; 02-F Date Period Branch Filter; 03-D Executive KPI and Pipeline; 04-D Aging and Module Health; 05-D Trend and Ranking; 06-D Insights and Recommendations; 07-X Procurement Dashboard Print | O/F/D/X | Read-only; filter harus sama pada print |
| 2.3 | 7 | 01-O Analytics Overview; 02-F Analytics Filters; 03-D Operational KPI; 04-D Operational Charts; 05-D Top Tables; 06-D Customer Return BI and Heatmap; 07-X Analytics Export | O/F/D/X | Insight diberi label rule-based, bukan AI |
| 2.4 | 4 | 01-O Approval Queue; 02-F Approval Filters; 03-D Approval Source Detail; 04-T Decision Dialog and Trail | O/F/D/T | Gunakan approver berbeda dari creator |
| 3.1 | 3 | 01-O Role List; 02-I Role Form; 03-D Permission Matrix and Role Detail | O/I/D | Protected role/delete state bila relevan |
| 3.2 | 3 | 01-O Permission List; 02-F Module Action Grouping; 03-I Permission Form | O/F/I | Bedakan seeded dan route-used permission dalam caption |
| 3.3 | 4 | 01-O User List; 02-I User Form; 03-I Branch Mapping and Primary Branch; 04-T Status Actions and Login History | O/I/T | Mask credential/contact |
| 3.4 | 4 | 01-O Branch List; 02-F Branch Search and Status; 03-I Branch and Operating Hours Form; 04-D Branch Detail and Relations | O/F/I/D | Jangan memakai cabang produksi |
| 4.1 | 4 | 01-O Supplier List; 02-F Supplier Filters; 03-I Supplier Form; 04-D Supplier Detail and 360 Link | O/F/I/D | Bank/tax identifier dimasking |
| 4.2 | 3 | 01-O Procurement Letter List; 02-I Letter Form; 03-D Letter Detail and Validity | O/I/D | Nomor contoh harus data demo |
| 4.3 | 3 | 01-O Return Reason List; 02-I Return Reason Form; 03-D Evidence and Approval Flags | O/I/D | Tampilkan sale/purchase distinction |
| 4.4 | 7 | 01-O Master Product List; 02-F Product Dimension Filters; 03-I Product Identity Form; 04-I Pricing Tax and Policy Sections; 05-V Product Validation State; 06-T Product Detail Price and Purchase History; 07-X Pricing Simulation and Export | O/F/I/V/T/X | Barcode/batch/rack sebagai field aktual, bukan master menu |
| 4.5 | 3 | 01-O Product Support Tabs; 02-I Support Master Form; 03-D Support Options and Usage | O/I/D | Category/unit/manufacturer/dosage embedded |
| 4.6 | 7 | 01-O Patient List; 02-F Patient Filters and Search; 03-I Patient Form; 04-V Patient Validation; 05-D Patient Detail; 06-T Visit and Related Records; 07-X Patient Export | O/F/I/V/D/T/X | Mask MRN/contact/address |
| 4.7 | 3 | 01-O Customer Type List; 02-I Customer Type Form; 03-D Discount Credit and Status Detail | O/I/D | Jelaskan pengaruh, bukan mengubah PricingEngine |
| 4.8 | 4 | 01-O Membership Levels; 02-I Membership Level Form; 03-I Patient Enrollment Form; 04-T Membership History and Status | O/I/T | Period/status variants |
| 4.9 | 4 | 01-O Loyalty Balance and Transactions; 02-F Loyalty Filters; 03-I Earn Redeem Adjust Form; 04-T Point History and Expiry | O/F/I/T | Gunakan point demo |
| 4.10 | 4 | 01-O Promotion List; 02-F Promotion Filters; 03-I Promotion Type Form; 04-D Eligibility Scope and Status | O/F/I/D | Capture percent/nominal/buy-X-get-Y representation |

### 9.3 Assignment Volume V-VII

| Bab | Jml | Urutan dan nama screenshot | Tujuan | Catatan khusus |
|---|---:|---|---|---|
| 5.1 | 7 | 01-O Purchase Request List and KPI; 02-F PR Filters; 03-I PR Form and Items; 04-V Product Insight Warning Recommendation; 05-D PR Detail and Status; 06-T Approval and Status Timeline; 07-X PR Print and Export | O/F/I/V/D/T/X | Capture lock/attachment without sensitive file |
| 5.2 | 7 | 01-O Purchase Order List; 02-F PO Filters; 03-I PO Form and Items; 04-V Transition or Validation Warning; 05-D PO Detail and Badge; 06-T PO Status History and PR Relation; 07-X Purchase Order Print Export | O/F/I/V/D/T/X | Gunakan canonical label, catat legacy received hanya teknis |
| 5.3 | 7 | 01-O Goods Receiving Workspace; 02-F Receipt Filters; 03-I Receipt Items Batch Expiry; 04-V Partial and Overdelivery Confirmation; 05-D Receipt Detail and PO Status; 06-T Stock Movement and Receipt History; 07-X Goods Receipt Print Export | O/F/I/V/D/T/X | Sediakan dataset partial/full/overdelivery terpisah |
| 5.4 | 7 | 01-O Supplier Return List; 02-F Supplier Return Filters; 03-I Return Form and Evidence; 04-V Remaining Quantity Validation; 05-D Return Detail and Status; 06-T Shipping Credit Note Timeline; 07-X Supplier Return Print Export | O/F/I/V/D/T/X | Source receipt dan stock timing terlihat |
| 5.5 | 4 | 01-O Procurement Reconciliation; 02-F Source and Period Filters; 03-D PO Receipt Invoice Payment Comparison; 04-T Mismatch and Verification Audit | O/F/D/T | Tegaskan read-only dan invoice authoritative |
| 6.1 | 7 | 01-O Stock Overview; 02-F Stock Product Batch Filters; 03-I Stock Adjustment Form; 04-V Minus Stock or Approval Warning; 05-D Current Reserved Available Detail; 06-T Movement and Opname Timeline; 07-X Stock Report Output | O/F/I/V/D/T/X | Branch/warehouse/batch harus terbaca |
| 6.2 | 4 | 01-O Opening Stock List; 02-F Opening Source Filters; 03-I Opening Stock Form; 04-T Posted Movement and Cost Reference | O/F/I/T | Capture state setelah posting, bukan tombol edit fiktif |
| 6.3 | 4 | 01-O Warehouse List and Tabs; 02-F Warehouse Filters; 03-I Warehouse Form; 04-D Product Mapping and Default | O/F/I/D | Source/target branch jelas |
| 6.4 | 7 | 01-O Warehouse Transfer List; 02-F Transfer Filters; 03-I Transfer Form and Items; 04-V Approval or Quantity Warning; 05-D Transfer Detail and Status; 06-T Ship Receive Timeline and Movements; 07-X Transfer Output | O/F/I/V/D/T/X | Source != destination dan movement pair terlihat |
| 6.5 | 4 | 01-O Expired Product Summary; 02-F ED Filters; 03-D Batch Expiry and Quantity Table; 04-X Expired Product Report | O/F/D/X | Bedakan near-expiry dan expired |
| 7.1 | 7 | 01-O Sales POS Workspace; 02-F Product Patient Prescription Lookup; 03-I Cart Unit Discount Tax Payment; 04-V Stock Cash or Prescription Warning; 05-D Paid Sale Detail; 06-T Stock Cash Finance Loyalty Relations; 07-X Receipt Invoice and Void Result | O/F/I/V/D/T/X | Desktop + satu mobile capture tambahan harus masuk salah satu slot variant |
| 7.2 | 7 | 01-O Cash Session List; 02-F Cash Filters; 03-I Open Cash Form; 04-I Close Cash Actual Form; 05-D Expected Actual Variance; 06-T Approval and Cash Source Timeline; 07-X Cash Session Print | O/F/I/D/T/X | Actor cashier/approver berbeda |
| 7.3 | 4 | 01-O Patient Receivable List and Aging; 02-F Receivable Filters; 03-I Receivable Payment Form; 04-T Outstanding Payment and Financial History | O/F/I/T | Mask patient identity; amount demo |
| 7.4 | 7 | 01-O Customer Return Dashboard and List; 02-F Return BI Operational Filters; 03-I Return Eligibility Checklist and Items; 04-V Approval Inspection Settlement Warnings; 05-D Return Exchange Detail and Status; 06-T Approval Inspection Inventory Document Timeline; 07-X Return Note Exchange Note and Export | O/F/I/V/D/T/X | Sediakan sellable/quarantine/destroy dan more/less/equal variants pada asset state |

### 9.4 Assignment Volume VIII-IX

| Bab | Jml | Urutan dan nama screenshot | Tujuan | Catatan khusus |
|---|---:|---|---|---|
| 8.1 | 4 | 01-O Doctor List; 02-F Doctor Filters; 03-I Doctor and Schedule Form; 04-D Doctor Detail Status and Branch | O/F/I/D | Mask SIP/contact bila diperlukan |
| 8.2 | 4 | 01-O Pharmacist List; 02-F Permit Validity Filters; 03-I Pharmacist and Document Form; 04-T Permit Document and History Detail | O/F/I/T | File private tidak dibuka bila sensitif |
| 8.3 | 4 | 01-O Patient Queue Board; 02-F Queue Filters; 03-I Queue Registration; 04-T Call Serve Finish Skip Recall States | O/F/I/T | Gunakan nomor demo per branch-doctor-shift-date |
| 8.4 | 7 | 01-O Examination List; 02-F Examination Filters; 03-I Complaint Assessment Vital Form; 04-V Examination Validation; 05-D Draft and Completed Detail; 06-T Queue Medical Record Relations; 07-X Generate Prescription Result | O/F/I/V/D/T/X | Mask data klinis dan gunakan diagnosis demo |
| 8.5 | 7 | 01-O Prescription List; 02-F Prescription Filters; 03-I Prescription Items and Dosage; 04-V Verification or Stock Policy Warning; 05-D Verified Prescription Detail; 06-T Examination Pharmacist POS Relations; 07-X Prescription Receipt and Label | O/F/I/V/D/T/X | Capture thermal label dan receipt sebagai state output |
| 8.6 | 7 | 01-O Medical Record Timeline; 02-F Patient Visit Attachment Filters; 03-I Attachment Upload Form; 04-V Attachment Validation; 05-D Attachment Detail; 06-T Visit Examination Prescription Audit Chronology; 07-X Attachment Download Archive State | O/F/I/V/D/T/X | Seluruh PII/medical data wajib sintetis |
| 8.7 | 4 | 01-O Shift List and Sessions; 02-F Shift Filters; 03-I Shift and Open Session Form; 04-T Close Session and Cash Relation | O/F/I/T | Waktu/tolerance terlihat |
| 8.8 | 4 | 01-O Attendance Records and Requests; 02-F Attendance Filters; 03-I Check In Break Out and Request Form; 04-T Approval and Attendance Timeline | O/F/I/T | Gunakan actor staff/approver berbeda |
| 9.1 | 7 | 01-O Supplier Invoice List and Summary; 02-F Invoice Filters; 03-I Invoice Goods Receipt Form; 04-V Three Way Mismatch Information; 05-D Invoice Detail and Status; 06-T Invoice Status Attachment Payment Timeline; 07-X Supplier Invoice Print Export | O/F/I/V/D/T/X | Invoice number/file demo; mismatch diberi label nonblocking |
| 9.2 | 7 | 01-O Supplier Payment List and KPI; 02-F Payment Filters; 03-I Payment Form and Attachments; 04-V Outstanding or Open Payment Validation; 05-D Payment Detail and Status; 06-T Verification Settlement Debt Timeline; 07-X Supplier Payment Print Export | O/F/I/V/D/T/X | Jangan tampilkan rekening sensitif |
| 9.3 | 4 | 01-O Supplier Debt List and Aging; 02-F Debt Filters; 03-I Debt Payment Form; 04-T Outstanding Payment and Financial History | O/F/I/T | Source invoice terlihat |
| 9.4 | 4 | 01-O Credit Note Dashboard and List; 02-F Credit Note Expiry Filters; 03-D Credit Note Detail Balance Status; 04-X Credit Note Ledger and PDF | O/F/D/X | PDF tidak blank; running balance terlihat |
| 9.5 | 4 | 01-O Supplier Statement Filters; 02-D Statement Ledger Rows; 03-T Source Drilldown and Running Balance; 04-X Supplier Statement Print Export | O/D/T/X | Opening/closing period dan supplier terlihat |
| 9.6 | 4 | 01-O Supplier 360 Profile; 02-F Supplier 360 Period Branch; 03-D Procurement and Finance Module Cards; 04-T Source Drilldowns | O/F/D/T | Satu supplier demo dengan data lintas modul |
| 9.7 | 4 | 01-O Financial Record Ledger; 02-F Financial Filters; 03-I Operational Expense Form; 04-T Source Reversal and Status Detail | O/F/I/T | Tegaskan income derived dan expense manual |

### 9.5 Assignment Volume X-XI

| Bab | Jml | Urutan dan nama screenshot | Tujuan | Catatan khusus |
|---|---:|---|---|---|
| 10.1 | 7 | 01-O Report Catalog; 02-F Report Definition Filters; 03-D Report Preview Data; 04-D Report Summary; 05-T Report Registry Metadata; 06-V No Direct Format or Fallback State; 07-X Report Excel PDF Export | O/F/D/T/V/X | Gunakan definition aktual; catat format unavailable |
| 10.2 | 7 | 01-O Document Registry List and Dashboard; 02-F Document Filters; 03-D Document Detail Version Status; 04-V Publication Archive Guard; 05-T Source and Version History; 06-T Print History; 07-X Document Download Print Export | O/F/D/V/T/X | File/source demo, checksum/path sensitif tidak ditampilkan |
| 10.3 | 4 | 01-O Document Template List; 02-I Template Form; 03-D Template Detail Version Signature; 04-X Template Preview PDF | O/I/D/X | PDF menggunakan data demo |
| 10.4 | 3 | 01-O Document Signature List; 02-I Signature Form and Image; 03-D Scope Validity Preview | O/I/D | Signature harus sintetis |
| 10.5 | 4 | 01-O Audit Trail List; 02-F Audit Filters; 03-D Audit Event Detail; 04-T Before After Context and Source | O/F/D/T | Mask IP/PII bila diperlukan; read-only |
| 10.6 | 7 | 01-O Print Preview; 02-I Print Type Template Driver Config; 03-D Thermal 58 Receipt; 04-D Thermal 80 Receipt; 05-D A4 Document Output; 06-T Print Activity Failure Reprint; 07-X PDF Excel Network Output | O/I/D/T/X | Mencakup `prints/preview` dan `prints/receipt`; medical summary gap tidak dipromosikan |
| 10.7 | 7 | 01-O Import Export Workspace; 02-I Import Target and CSV Upload; 03-V Import Header Row Errors; 04-D Import Success Failed Summary; 05-I Export Target Format Detail; 06-V Large PDF Guard; 07-X CSV Excel PDF Results | O/I/V/D/X | Target hanya 3 import dan 15 export aktual |
| 11.1 | 7 | 01-O System Settings Tabs; 02-I Company Regional Document Settings; 03-I Tax Inventory Product Purchase Settings; 04-I Pricing Sales Return Dashboard Settings; 05-I Notification Print Upload Backup Settings; 06-V Typed Validation and Branding Upload; 07-T Saved Setting and Affected Module Reference | O/I/V/T | 17 group/140 key harus terwakili; jangan menampilkan secret |
| 11.2 | 7 | 01-O Backup Restore Workspace; 02-I Create Backup and Retention; 03-D Recovery Set Metadata; 04-V Restore Confirmation and Preflight Failure; 05-T Restore Journal Maintenance State; 06-T Reconciliation or Rollback State; 07-X Verified Recovery Result | O/I/D/V/T/X | Path/checksum/signature dipotong; tidak memakai data produksi |
| 11.3 | 3 | 01-O Health Live and Ready; 02-D Scheduler Command and Status Evidence; 03-V Notification and Recovery Operational Alert | O/D/V | Tidak membuat scheduler UI fiktif; terminal capture hanya untuk technical appendix |
| 11.4 | 3 | 01-O API Documentation; 02-I Token Login Response Masked; 03-V Resource Response and 401 403 429 Contract | O/I/V | Token wajib dimasking; API read-only subset |
| 11.5 | 1 | 01-R Representative Status and Badge Matrix | R | Reuse source screenshot, beri link asal |
| 11.6 | 1 | 01-R Permission Validation and Branch Denial Matrix | R | Reuse 3.1/3.2/form/403 source |
| 11.7 | 1 | 01-R FAQ Troubleshooting Navigation Index | R | Bukan screen baru; gunakan annotated manual index dari aset aktual |
| 11.8 | 1 | 01-R Menu Route Screen Glossary Index | R | Reuse application shell dengan callout nondekoratif |
| **Total** | **309** | **Seluruh chapter assignment** | **O/F/I/V/D/T/X/R** | **Mencakup 67 rendered surface; 8 partial terlihat melalui parent surface** |

### 9.6 Screenshot acceptance

Setiap capture harus memiliki ID, chapter, route/surface, role, branch, viewport, test-data scenario, timestamp, purpose code, caption draft, masking review, dan source state. Screenshot final ditolak bila blank, terpotong, overlap, memakai data produksi, memperlihatkan secret, tidak cocok dengan label UI aktual, atau menampilkan action yang tidak dimiliki role capture.

## 10. Diagram Blueprint

Diagram berikut adalah 26 aset unik. Belum ada diagram yang dibuat pada PROMPT-02.

| ID | Nama diagram | Jenis | Bab penempatan | Node/edge wajib | Source evidence |
|---|---|---|---|---|---|
| DG-01 | ERP System Context | Context | 1.1, 11.3 | 11 audience/actual roles, browser, web/API, DB, private/public storage, mail, printer, scheduler | Architecture inventory |
| DG-02 | Application Layer Architecture | Component | 1.1, 11.4 | Blade/JS -> route/controller/FormRequest -> middleware/policy -> service/engine -> model/storage/output | 65 controller, 96 request, 60 service, 100 model files |
| DG-03 | Service and Engine Dependency | Component | 4.4, 5, 7, 9, 11.1 | Domain services memakai Approval/Attachment/Code/Cost/Document/Financial/Idempotency/Inventory/Policy/Pricing/Unit/Tax | Service registry |
| DG-04 | Navigation and Screen Map | Sitemap | 1.4, 11.8 | 8 nav group, 54 item, shared workspace, alias, embedded tab, output surface | Menu + screen inventory |
| DG-05 | Authorization Decision Flow | Flowchart | 1.2, 2.4, 11.6 | session/token -> active/password/timeout -> permission/ability -> policy -> branch -> lifecycle/business guard | Middleware/policy/service |
| DG-06 | Role-Permission Model | Matrix/relationship | 3.1-3.3, 11.6 | 9 role, 41 module, 8 action, 156 route-used names, branch scope | Seeders/policies |
| DG-07 | Web and API Authentication | Sequence | 1.3, 11.4 | login/reset/force/session/logout; API token TTL/ability/revoke/error | Auth routes/services/middleware |
| DG-08 | Procurement End-to-End | Cross-functional | 2.2, 5.1-5.5, 9.1-9.4 | PR -> approval -> PO -> receive -> invoice -> payment/debt; return/CN/reconciliation branches | Purchase/finance services |
| DG-09 | Purchase Request Lifecycle | State | 5.1 | draft/submitted/waiting/approved/rejected/cancelled/converted/completed, editable/approval boundaries | PR enum/service/history |
| DG-10 | PO and Goods Receiving | State + sequence | 5.2-5.3 | PO states, receive compatibility, item/batch/expiry, partial/full/over, stock/financial timing | PurchaseService/tests |
| DG-11 | Supplier Invoice, Payment, and Debt | State + data flow | 9.1-9.3 | GR identity, invoice states, payment states, outstanding/debt/payment/financial links | Invoice/Payment/Debt services |
| DG-12 | Supplier Return and Credit Note | State + sequence | 5.4, 9.4 | receipt source, return states, stock decrement, CN registration/ledger/use/expiry | Return/CreditNote services |
| DG-13 | POS Sale and Void | Sequence | 7.1-7.3 | FEFO, price/tax/promo, prescription/customer, cash/payment/receivable, stock/finance/loyalty, void reversal | SaleService/foundation engines |
| DG-14 | Customer Return and Exchange | State + sequence | 7.4, 2.3 | eligibility/checklist -> approvals -> inspection/disposition -> settlement -> stock/document/BI | ReturnOrderService/enums |
| DG-15 | Inventory Movement Map | Data flow | 6.1-6.5 | opening, adjustment, opname, purchase, sale, return, void, transfer; batch/expiry/reserved/available | InventoryEngine/StockMovement |
| DG-16 | Warehouse Transfer Lifecycle | State | 6.4 | requested/approved/rejected/shipped/received/cancelled; transfer_out/in | Transfer service/enum |
| DG-17 | Clinic End-to-End | Cross-functional | 8.1-8.6, 7.1 | patient -> queue -> examination -> prescription verification -> POS -> medical timeline | Clinic services/models |
| DG-18 | Shift, Attendance, and Cash | Swimlane | 7.2, 8.7-8.8 | shift/session, attendance/check/break/out/request, cash open/close/approval | Shift/Attendance/Cash services |
| DG-19 | Financial Posting and Reversal | Data flow | 7, 9 | domain source -> FinancialRecordingService -> direction/account/payment/status -> source/reversal | FinancialRecord enum/service |
| DG-20 | Document Governance Lifecycle | State + sequence | 10.2-10.6 | template/signature -> generate -> registry -> publish/version/supersede/archive/void -> print history | Document services/registry |
| DG-21 | Report, Import, and Export Flow | Data flow | 10.1, 10.7 | definition/target/filter/branch query -> preview/summary/row result -> registry/audit -> CSV/Excel/PDF | Report/ImportExport services |
| DG-22 | Attachment Lifecycle | State | 5.1/5.3/5.4/7.4/8.2/8.6/9.1/9.2/10.3/10.4 | stage -> bind -> publish/discard -> private access -> archive/delete -> reconcile | AttachmentLifecycleService |
| DG-23 | Audit Coverage Map | Event map | 10.5 | global create/update/delete + explicit auth/purchase/return/report/document/print/recovery families | AppServiceProvider/AuditTrailService |
| DG-24 | Backup and Restore Recovery | Sequence/state | 11.2-11.3 | lock, reconcile, snapshot, signed manifest/checksum/schema/identity; maintenance/stage/commit/rollback/reconcile | DatabaseBackupService/console/tests |
| DG-25 | Scheduler and Runtime Notification | Timeline/data flow | 1.4, 11.3 | daily backup, daily prune, five-minute reconcile; 12 branch/permission alerts at render | console routes/AppServiceProvider |
| DG-26 | System Setting Influence | Dependency | 11.1 | 17 setting group -> tax/pricing/stock/purchase/return/dashboard/notification/print/upload/backup modules | SystemSetting definitions |

### 10.1 Diagram acceptance

Setiap diagram harus menyertakan ID/version, legend, actor/lane, start/end, valid status text, read-only versus mutating marker, branch/permission gate, output/posting, exception path, chapter links, dan source class/enum. Diagram ditolak bila menambah engine/status, menggabungkan customer return dengan supplier return tanpa distinction, atau menggambarkan format/menu/API yang tidak tersedia.

## 11. Case Study Blueprint

Tidak ada studi kasus lengkap yang ditulis pada PROMPT-02. Tiap entri berikut hanya mengunci brief penulisan.

| ID | Judul studi kasus | Bab/modul | Persona | Variasi yang harus dicakup | Bukti hasil yang direncanakan |
|---|---|---|---|---|---|
| CS-01 | Onboarding Cabang dan User Baru | 1.3, 3.1-3.4 | ADM, NEW | Role terbatas, multi-branch, primary branch, force password, inactive user | Login outcome, menu visibility, mapping, LoginHistory/audit |
| CS-02 | Penyusunan Master Produk Siap Transaksi | 4.1, 4.4-4.5, 11.1 | ADM, PUR | Product type/unit/supplier/tax/markup/rounding/barcode/batch policy | Price simulation, active status, relation options, audit |
| CS-03 | PR dari Stok di Bawah Minimum | 2.2, 4.2, 5.1 | PUR, SUP | Low stock, active PO warning, urgent priority, attachment, manual/auto approval | PR status/history, recommendation, approval, conversion readiness |
| CS-04 | PO sampai Penerimaan Penuh | 5.1-5.3, 6.1 | PUR, WH | PR source dan direct PO context, valid batch/expiry | PO/GR status, stock movement, financial posting timing, receipt |
| CS-05 | Partial Receiving dan Over-delivery | 5.2-5.5 | PUR, WH, AUD | Partial, exact, under, over dengan explicit accept-full | Outstanding qty, status, exception audit, reconciliation |
| CS-06 | Supplier Invoice sampai Lunas | 5.5, 9.1-9.3, 9.7 | FIN, PUR | Match/mismatch, partial/full payment, debt reuse | Invoice/payment/debt statuses, outstanding, ledger/audit |
| CS-07 | Supplier Return dan Credit Note | 5.4, 6.1, 9.4-9.6 | PUR, WH, FIN | Damaged/expired reason, partial return, CN use/expiry | Stock timing, return timeline, CN ledger/balance, Supplier 360/statement |
| CS-08 | Penjualan Tunai dengan Promo dan Loyalty | 4.6-4.10, 7.1-7.2 | CSH | Customer type, promotion type, tax, cash open, loyalty earn | Paid sale, receipt, stock/cash/finance/point effects |
| CS-09 | Penjualan dari Resep Terverifikasi | 8.1-8.6, 7.1 | doctor/pharmacist persona, CSH | Restricted warning/approval dan normal verified prescription | Clinic timeline, verified state, sale link, label/receipt |
| CS-10 | Penjualan Kredit dan Split Payment | 4.7, 7.1, 7.3 | CSH, FIN | Eligible/ineligible patient, installment, valid mixed children | Receivable/outstanding, payment rows, financial record |
| CS-11 | Void Penjualan | 7.1-7.2, 9.7, 10.5 | CSH, SUP, AUD | Authorized dan denied void, reason | Voided status, stock/cash/loyalty/financial reversal, audit |
| CS-12 | Customer Return tanpa Exchange | 4.3, 7.4, 10.2/10.6 | CSH, pharmacist/owner persona | Eligible/ineligible window/checklist, approval thresholds, dispositions | Approval/inspection/stock/settlement/final note/history |
| CS-13 | Exchange Lebih Mahal, Lebih Murah, dan Sama | 7.1, 7.4, 9.7 | CSH, FIN, SUP | Additional payment, refund difference, balanced | Settlement snapshot, financial/net-sales output, exchange note |
| CS-14 | Stock Adjustment dan Opname Selisih | 2.4, 6.1 | WH, SUP | Positive/negative adjustment, pending/rejected/approved opname | No early mutation, correction movement, approval/audit |
| CS-15 | Transfer Antar Gudang | 6.1, 6.3-6.4 | WH, SUP | Approved/rejected/cancelled, shipped/received, insufficient qty | Transfer timeline, paired movement, warehouse balances |
| CS-16 | Kunjungan Klinik End-to-End | 4.6, 8.1-8.6, 7.1 | NEW, doctor/pharmacist persona, CSH | Queue skip/recall, complete examination, prescription verify | Queue/exam/prescription/sale/medical timeline links |
| CS-17 | Shift, Attendance, dan Cash Closing | 7.2, 8.7-8.8 | Staff, CSH, SUP | Break/overtime request, cash variance approved/rejected | Attendance/shift/cash states, variance, approval trail |
| CS-18 | Monitoring Stok Rendah dan ED | 2.3, 6.1, 6.5, 10.1 | WH, PUR, OWN | Low/critical, near-expiry/expired, multi-branch | KPI, filtered batch table, report/drill-down, recommendation |
| CS-19 | Pelaporan dan Export Enterprise | 2.3, 10.1, 10.7 | OWN, AUD, FIN | HTML/CSV/Excel/PDF, no-direct-format, large PDF guard | Filter parity, row/summary, registry/audit, explicit error |
| CS-20 | Import Master Data Parsial | 4.1/4.4/4.6, 10.7 | ADM | Valid/invalid header/rows, duplicate, inactive relation | Per-row success/failed/error and resulting master records |
| CS-21 | Document Generation dan Reprint | 10.2-10.6 | ADM, AUD | Template/signature/version/publication, failed print/reprint | Registry/version/checksum, print history, audit, output |
| CS-22 | Backup dan Restore Terkontrol | 11.1-11.3 | ADM, AUD, DEV | Valid/tampered set, pre/post-commit interruption, reconcile | Preflight outcome, maintenance/journal, rollback/identity/result |
| CS-23 | API Read Integration | 1.3, 3.2-3.4, 11.4 | DEV, ADM | Valid/expired/revoked token, missing ability/permission, foreign branch, throttle | JSON status/contract, masked token, auth audit |
| CS-24 | Akses Lintas Cabang dan Privilege Denial | 1.2, 3.1-3.4, seluruh domain | ADM, AUD, SUP | Hidden menu, direct URL, foreign ID/input, attempted escalation | 403/404/validation behavior, no mutation, audit where applicable |

### 11.1 Case study writing contract

PROMPT-03 wajib menulis setiap CS dengan tujuan, role/permission, branch, prerequisite, data demo, status awal, happy path, exception variants, expected UI, expected stock/financial/document impact, timeline/audit evidence, cleanup, screenshot/diagram links, dan assessment question. Blueprint ini tidak memberi langkah atau jawaban kasus.

## 12. FAQ Blueprint

Bagian ini berisi pertanyaan saja. Jawaban dilarang pada PROMPT-02.

### 12.1 FAQ modules 1-30

| Modul/Bab | ID | Pertanyaan yang harus dijawab pada PROMPT-03 |
|---|---|---|
| Auth / 1.3 | FQ-AUTH-01/02 | Bagaimana login pertama kali dan mengganti password wajib?; Mengapa sesi berakhir atau login ditolak walau credential dianggap benar? |
| Shell / 1.4 | FQ-SHELL-01/02 | Mengapa menu atau tombol tertentu tidak terlihat?; Apakah notifikasi memiliki inbox dan status read/unread? |
| Dashboard / 2.1 | FQ-DASH-01/02 | Mengapa angka dashboard berbeda antar user atau cabang?; Ke workspace mana setiap KPI melakukan drill-down? |
| Procurement Dashboard / 2.2 | FQ-PDASH-01/02 | Bagaimana period daily/weekly/monthly/yearly memengaruhi KPI?; Apakah insight dan recommendation memakai AI? |
| Analytics / 2.3 | FQ-ANL-01/02 | Bagaimana filter customer-return BI memengaruhi net sales impact?; Mengapa chart atau export tidak memuat data yang diperkirakan? |
| Approval / 2.4 | FQ-APR-01/02 | Mengapa request tidak muncul di Approval Center?; Mengapa creator tidak dapat menyetujui request sendiri? |
| Role / 3.1 | FQ-ROLE-01/02 | Apa perbedaan role dan permission?; Mengapa role tertentu tidak dapat dihapus atau diberi hak lebih tinggi? |
| Permission / 3.2 | FQ-PERM-01/02 | Mengapa ada permission seed yang tidak terlihat pada route/action?; Bagaimana module dan action membentuk nama permission? |
| User / 3.3 | FQ-USER-01/02 | Bagaimana menentukan branches dan primary branch user?; Apa perbedaan deactivate, reset password, dan force password change? |
| Branch / 3.4 | FQ-BRANCH-01/02 | Mengapa record cabang lain tidak terlihat atau menjadi 404?; Bagaimana operating hours dan status branch digunakan? |
| Supplier / 4.1 | FQ-SUP-01/02 | Mengapa supplier inactive tidak dapat dipilih pada transaksi?; Di mana melihat seluruh hubungan procurement dan finance supplier? |
| Procurement Letter / 4.2 | FQ-PLETTER-01/02 | Bagaimana nomor dan validity procurement letter digunakan?; Apa fungsi product type pada procurement letter? |
| Return Reason / 4.3 | FQ-RREASON-01/02 | Apa perbedaan alasan customer dan supplier return?; Bagaimana evidence dan approval flags memengaruhi return? |
| Product / 4.4 | FQ-PROD-01/02 | Dari mana cost, tax, markup, rounding, dan harga jual diperoleh?; Mengapa product tidak muncul di PO, stock, atau POS? |
| Product Support / 4.5 | FQ-PSUP-01/02 | Di mana mengelola category, unit, manufacturer, group, dan dosage form?; Mengapa support master tertentu tidak dapat dihapus? |
| Patient / 4.6 | FQ-PAT-01/02 | Apa hubungan patient, visit, customer type, membership, dan medical record?; Mengapa data patient dianggap duplikat atau tidak dapat diakses? |
| Customer Type / 4.7 | FQ-CTYPE-01/02 | Bagaimana discount dan credit limit customer type digunakan pada sale?; Mengapa patient tertentu tidak eligible untuk credit? |
| Membership / 4.8 | FQ-MEMBER-01/02 | Apa perbedaan level dan patient membership?; Bagaimana active, suspended, inactive, dan expired memengaruhi benefit? |
| Loyalty / 4.9 | FQ-LOYAL-01/02 | Kapan point earn, redeem, adjustment, dan expired dicatat?; Apa dampak sale void atau return pada point? |
| Promotion / 4.10 | FQ-PROMO-01/02 | Bagaimana percent, nominal, dan buy-X-get-Y dibedakan?; Mengapa promo aktif tidak diterapkan pada transaksi tertentu? |
| Purchase Request / 5.1 | FQ-PR-01/02 | Kapan PR membutuhkan approval dan kapan approved otomatis?; Mengapa PR tidak dapat diedit, dihapus, atau dikonversi ke PO? |
| Purchase Order / 5.2 | FQ-PO-01/02 | Bagaimana PO berpindah dari draft sampai closed?; Apa arti status `received` dibanding `fully_received`? |
| Goods Receiving / 5.3 | FQ-GR-01/02 | Mengapa batch, expiry, atau condition membuat receipt ditolak?; Kapan over-delivery meminta konfirmasi dan bagaimana partial dihitung? |
| Supplier Return / 5.4 | FQ-SRET-01/02 | Mengapa quantity supplier return dibatasi?; Kapan stock berkurang dan Credit Note dapat diregistrasi? |
| Reconciliation / 5.5 | FQ-RECON-01/02 | Data apa yang dibandingkan pada procurement reconciliation?; Apakah mismatch memblokir invoice atau hanya menjadi informasi? |
| Stock / 6.1 | FQ-STOCK-01/02 | Apa perbedaan current, reserved, dan available stock?; Kapan adjustment/opname mengubah stock dan memerlukan approval? |
| Opening Stock / 6.2 | FQ-OPEN-01/02 | Kapan opening stock digunakan?; Mengapa opening stock tidak membuat purchase history atau last purchase price? |
| Warehouse / 6.3 | FQ-WH-01/02 | Apa perbedaan central dan branch warehouse?; Bagaimana product mapping/default warehouse digunakan? |
| Warehouse Transfer / 6.4 | FQ-WTR-01/02 | Kapan stock keluar dari source dan masuk ke destination?; Mengapa transfer tidak dapat dikirim atau diterima? |
| Expired Products / 6.5 | FQ-ED-01/02 | Apa perbedaan near-expiry dan expired?; Mengapa quantity/report ED berbeda antar branch atau warehouse? |

### 12.2 FAQ modules 31-60

| Modul/Bab | ID | Pertanyaan yang harus dijawab pada PROMPT-03 |
|---|---|---|
| Sales/POS / 7.1 | FQ-SALE-01/02 | Mengapa cash session, prescription, patient, atau stock policy dapat memblokir sale?; Bagaimana pricing, tax, promo, discount, unit, dan rounding membentuk total? |
| Cash / 7.2 | FQ-CASH-01/02 | Mengapa cash session tidak dapat dibuka atau ditutup?; Bagaimana expected, actual, variance, approve, dan reject digunakan? |
| Patient Receivable / 7.3 | FQ-PREC-01/02 | Kapan sale membuat receivable?; Mengapa payment tidak dapat melebihi outstanding? |
| Customer Return / 7.4 | FQ-CRET-01/02 | Bagaimana window/checklist dan approval pharmacist/owner ditentukan?; Apa perbedaan sellable, quarantine, destroy, dan settlement exchange? |
| Doctor / 8.1 | FQ-DOC-01/02 | Bagaimana doctor schedule dan branch digunakan pada queue?; Mengapa SIP, user mapping, atau status doctor ditolak? |
| Pharmacist / 8.2 | FQ-PHAR-01/02 | Bagaimana SIPA/SIPTTK validity dan history dikelola?; Mengapa document pharmacist tidak dapat diunduh atau diperbarui? |
| Queue / 8.3 | FQ-QUEUE-01/02 | Bagaimana nomor queue dibentuk?; Kapan queue dapat call, serve, finish, skip, recall, atau cancel? |
| Examination / 8.4 | FQ-EXAM-01/02 | Mengapa completed examination tidak dapat diedit atau dibatalkan?; Bagaimana completion memengaruhi queue dan prescription? |
| Prescription / 8.5 | FQ-RX-01/02 | Siapa yang dapat verify prescription dan kapan status menjadi immutable?; Bagaimana prescription terhubung ke POS, receipt, dan label? |
| Medical Record / 8.6 | FQ-MR-01/02 | Data apa yang membentuk medical timeline?; Mengapa attachment di-archive dan tidak hard-delete? |
| Shift / 8.7 | FQ-SHIFT-01/02 | Apa perbedaan master shift dan shift session?; Mengapa session tidak dapat dibuka/ditutup pada branch atau waktu tertentu? |
| Attendance / 8.8 | FQ-ATT-01/02 | Bagaimana check-in, break, dan check-out berurutan?; Bagaimana leave/permit/overtime request disetujui atau ditolak? |
| Supplier Invoice / 9.1 | FQ-SINV-01/02 | Mengapa invoice hanya dapat dibuat dari Goods Receipt tertentu?; Apa arti three-way mismatch dan apakah ia memblokir proses? |
| Supplier Payment / 9.2 | FQ-SPAY-01/02 | Kapan invoice eligible untuk payment?; Mengapa settled payment tidak dapat dibatalkan? |
| Supplier Debt / 9.3 | FQ-SDEBT-01/02 | Kapan debt dibuat atau dipakai ulang?; Bagaimana unpaid, partial, paid, dan overdue dihitung? |
| Credit Note / 9.4 | FQ-CN-01/02 | Bagaimana balance Credit Note dihitung dari ledger?; Kapan Credit Note menjadi partial, used, expired, atau cancelled? |
| Supplier Statement / 9.5 | FQ-STMT-01/02 | Bagaimana opening, debit, credit, running, dan closing balance dihitung?; Mengapa statement berbeda untuk period atau branch lain? |
| Supplier 360 / 9.6 | FQ-S360-01/02 | Modul apa yang diringkas pada Supplier 360?; Mengapa suatu transaksi supplier tidak muncul pada snapshot? |
| Financial Record / 9.7 | FQ-FIN-01/02 | Dari mana income/payable/receivable/reversal record berasal?; Mengapa hanya operational expense yang memiliki input manual? |
| Reports / 10.1 | FQ-REPORT-01/02 | Mengapa format export berbeda antar report definition?; Bagaimana filter, branch scope, registry, dan audit dibawa ke output? |
| Document Registry / 10.2 | FQ-DMS-01/02 | Apa arti generated, published, archived, superseded, dan voided?; Kapan document membuat version baru dan bagaimana print history dilihat? |
| Document Template / 10.3 | FQ-DTPL-01/02 | Bagaimana template, module/type/branch, version, dan signature dihubungkan?; Mengapa preview/PDF template tidak dapat dibuat? |
| Document Signature / 10.4 | FQ-DSIG-01/02 | Bagaimana scope dan validity signature digunakan?; Mengapa image signature ditolak atau tidak muncul? |
| Audit Trail / 10.5 | FQ-AUDIT-01/02 | Aktivitas apa yang dicatat global dan eksplisit?; Bagaimana actor, before/after, context, dan source ditelusuri? |
| Printing / 10.6 | FQ-PRINT-01/02 | Apa perbedaan preview, browser, PDF, thermal, A4, Excel, dan network print?; Bagaimana failed print dan reprint dicatat? |
| Import/Export / 10.7 | FQ-IMEX-01/02 | Target apa yang dapat diimport/export dan format apa yang didukung?; Bagaimana row error dan large-PDF guard dilaporkan? |
| Settings / 11.1 | FQ-SET-01/02 | Setting group mana memengaruhi tax, stock, pricing, return, print, dan backup?; Mengapa nilai atau branding file ditolak? |
| Recovery / 11.2 | FQ-REC-01/02 | Siapa yang dapat create/restore backup dan validasi apa yang dilakukan?; Mengapa aplikasi dapat tetap maintenance setelah restore? |
| Operations / 11.3 | FQ-OPS-01/02 | Schedule dan health check apa yang benar-benar tersedia?; Mengapa notification berbeda antar user dan tidak memiliki inbox? |
| API / 11.4 | FQ-API-01/02 | Mengapa token valid masih dapat menerima 403 atau 429?; Resource dan operation apa yang tersedia pada API v1? |

**Total FAQ unik yang direncanakan: 120 pertanyaan (2 x 60 modul/teknis).**

## 13. Troubleshooting Blueprint

### 13.1 Topics TS-01 sampai TS-22

| ID | Modul/bab tujuan | Topik/gejala yang akan didokumentasikan | Bukti yang harus diminta, tanpa solusi |
|---|---|---|---|
| TS-01 | Auth 1.3 | Login ditolak walau credential dianggap benar | Time, identifier masked, active/force flag, throttle/session, LoginHistory/audit |
| TS-02 | Auth/User 1.3/3.3 | User selalu diarahkan ke force password change | Role, force flag, route asal/tujuan, session state |
| TS-03 | Shell/Auth 1.4/1.3 | Session berakhir atau error 419 | Idle duration, timeout setting, CSRF/method, browser time |
| TS-04 | Shell/Role/Permission/User 1.4/3.1-3.3 | Menu/button hilang atau 403 | User, role, effective permission, policy, branch, route middleware |
| TS-05 | Branch dan seluruh domain 3.4 | Record ada tetapi tampil 404 | Masked ID, source branch, accessible branches, binding/policy context |
| TS-06 | Seluruh workspace list | DataTable kosong/loading/error | XHR route, filter payload, HTTP status, response shape, console, role/branch |
| TS-07 | Seluruh form master/transaksi | HTTP 422 atau field validation error | FormRequest, sanitized payload, field message, conditional context |
| TS-08 | PR/PO/GR/Sale/Invoice/Payment/Return | Submit dianggap duplikat | Idempotency key/source identity, prior response/record, timestamp, audit |
| TS-09 | Purchase Request 5.1 | Update PR ditolak sebagai stale data | PR ID, submitted/current lock version, editor/time |
| TS-10 | PR/Approval 5.1/2.4 | Submit/approve/convert PR tidak tersedia | Status, item count, setting/request, creator/approver, permission |
| TS-11 | Purchase Order 5.2 | PO tidak dapat berpindah status | Current/target status, transition map, receipt/outstanding, actor |
| TS-12 | Goods Receiving 5.3 | Receiving ditolak | PO/item remaining, qty, batch, expiry, condition, accept-full, idempotency |
| TS-13 | GR/Stock 5.3/6.1 | Stock tidak bertambah setelah receipt | PO/GR state, receipt items, stock movement, transaction/audit result |
| TS-14 | Supplier Invoice 9.1 | Invoice dianggap duplikat/tidak eligible | GR, supplier/branch, invoice identity, existing invoice/status |
| TS-15 | Reconciliation/Invoice 5.5/9.1 | Three-way mismatch muncul | PO, accepted receipt, invoice items/value, return adjustment |
| TS-16 | Supplier Payment/Debt 9.2-9.3 | Payment ditolak atau melebihi outstanding | Invoice state, open payment, amount, outstanding, debt, prior settlement |
| TS-17 | Payment/Financial 9.2/9.7 | Settled payment tidak dapat dibatalkan | Payment/invoice/debt status, financial references, audit |
| TS-18 | Credit Note/Statement/360 9.4-9.6 | Credit Note balance/status berbeda | Registration/usage/adjustment/expiry/cancel entries dan running balance |
| TS-19 | Product/Stock/Sales 4.4/6.1/7.1 | Product tidak muncul di POS | Active status, warehouse/batch expiry, available/reserved, branch/policy/type |
| TS-20 | Sales/Cash/Prescription 7.1-7.2/8.5 | Sale ditolak karena stock, cash, atau prescription | Minus policy, cash/shift/branch, prescription status/branch/patient/restricted rule |
| TS-21 | Product/Promotion/Customer Type/Sales/Settings | Total POS berbeda dari perkiraan | Unit conversion, price policy, customer type, promo, discount, tax, rounding |
| TS-22 | Sale/Cash/Financial/Loyalty/Audit | Void ditolak atau reversal dipertanyakan | Sale/actor/reason dan stock/cash/finance/loyalty source/reversal entries |

### 13.2 Topics TS-23 sampai TS-44

| ID | Modul/bab tujuan | Topik/gejala yang akan didokumentasikan | Bukti yang harus diminta, tanpa solusi |
|---|---|---|---|
| TS-23 | Patient/Return Reason/Customer Return 4.3/4.6/7.4 | Customer return tidak eligible | Sale paid/void, branch/patient, dates/window, prior qty, checklist/reason |
| TS-24 | Approval/Customer Return 2.4/7.4 | Return menunggu approver tertentu | Return/exchange values, pharmacist/owner settings, threshold, creator |
| TS-25 | Customer Return/Stock/Document 7.4/6.1/10.2 | Inspection atau completion ditolak | Approval lock, inspection results, settlement, inventory flag, document guard |
| TS-26 | Supplier Return/Credit Note 5.4/9.4 | Supplier return/CN tidak selesai | Receipt, remaining qty, lifecycle, shipment/receipt/CN amount/status |
| TS-27 | Stock/Opening/Warehouse/Transfer/ED 6.1-6.5 | Stock, opname, opening, atau transfer berbeda | Movement source/type, batch/warehouse, approval, shipped/received, duplicate guard |
| TS-28 | Doctor/Pharmacist/Queue/Exam/Rx/Medical Record 8.1-8.6 | Clinic action ditolak | Status, linked patient/doctor/pharmacist/branch/shift, role, immutable state |
| TS-29 | Shift/Attendance/Cash 7.2/8.7-8.8 | Attendance atau cash session tidak dapat dibuka/ditutup | Branch/shift overlap, prior check/open cash, lifecycle, expected/actual |
| TS-30 | PR/GR/Return/Pharmacist/Medical/Invoice/Payment/Document | Attachment gagal upload/download | Domain, size/MIME, staged/bound/published, owner branch, storage/reconciliation |
| TS-31 | Print/Document/Template/Signature/Report 10.1-10.6 | Preview/print/PDF kosong atau gagal | Type/source/template/driver/paper, payload, attempt/history/audit, renderer |
| TS-32 | Printing/Settings 10.6/11.1 | Network printer tidak merespons | Driver, masked host/config, print status, attempt/error metadata |
| TS-33 | Report/Export/Dashboard/Analytics 2.1-2.3/10.1/10.7 | PDF export ditolak/tidak lengkap | Target/key/filter, row/column count, size guard, orientation, writer/result |
| TS-34 | Reports/ImportExport 10.1/10.7 | Excel/CSV berbeda dari layar | Target/detail, filter/branch/definition, generated-at, row count/summary |
| TS-35 | Supplier/Product/Patient/ImportExport 4.1/4.4/4.6/10.7 | Import selesai parsial | Target/file/header, row number, per-row result, resulting model IDs |
| TS-36 | Enterprise/Procurement/Analytics/Report | Dashboard/report/chart tidak menampilkan angka | Role/branch/date/period/timezone/filter, source state, endpoint response |
| TS-37 | Shell/Dashboard/Operations/Settings | Notification berbeda antar user | Role/permission/branch/render time/threshold/settings/source state |
| TS-38 | Document/Template/Signature/Print 10.2-10.6 | Document tidak dapat publish/archive/download | Registry status/version, source auth, template/signature, storage/checksum/warning |
| TS-39 | Settings/Recovery/Operations 11.1-11.3 | Backup gagal dibuat/prune tidak berjalan | Schedule/time, lock, capacity, configured storage, manifest/journal, command result |
| TS-40 | Recovery 11.2 | Restore ditolak sebelum mutasi | Set identity, signature/checksum/schema/capacity, lock/maintenance |
| TS-41 | Recovery/Operations 11.2-11.3 | Aplikasi tetap maintenance setelah restore | Journal phase, DB/storage identity, reconcile result, lock/status |
| TS-42 | API/Permission/Branch 11.4/3.2/3.4 | API mengembalikan 401/403/429 | Masked token age/revocation/ability, user permission, branch, throttle headers |
| TS-43 | Operations/Attachment/Recovery 11.3 | Scheduled reconciliation tertunda | Scheduler heartbeat, overlap lock, active server, pending recovery/attachment |
| TS-44 | Seluruh modul | Error 500 | Correlation time/request, route/controller, sanitized exception, user/role/branch/source |

### 13.3 Troubleshooting writing contract

Dokumen final harus membedakan validation, authorization, branch-scoped not-found, lifecycle conflict, duplicate/idempotency, data integrity, renderer/export, dan infrastructure failure. Tiap topik harus berisi symptom, scope, safe evidence, decision boundary, escalation owner, dan cross-reference; solusi/runbook hanya boleh ditulis pada fase yang mengizinkannya dan tidak boleh menyarankan edit database langsung tanpa governance resmi.

## 14. Cross Reference Matrix

### 14.1 Hubungan bab dan business object

| ID | Dari bab/modul | Ke bab/modul | Relasi yang wajib ditulis | Arah link |
|---|---|---|---|---|
| XR-01 | 1.3 Auth | 3.3 User; 11.4 API | User status/force flag/login history; token auth context | Dua arah |
| XR-02 | 3.1 Role | 3.2 Permission; 3.3 User | Role berisi permission dan ditetapkan ke user | Dua arah |
| XR-03 | 3.3 User | 3.4 Branch | Branch mapping dan primary branch menentukan visibility | Dua arah |
| XR-04 | 2.1 Dashboard | 5-10 source modules | KPI/card adalah ringkasan dan drill-down, bukan source baru | Dashboard -> source; source -> KPI note |
| XR-05 | 2.2 Procurement Dashboard | 5.1-5.5; 9.1-9.4 | Pipeline/aging/health merangkum procurement-finance | Dua arah |
| XR-06 | 2.3 Analytics | 6.1/6.5; 7.1/7.4; 8.4; 10.1 | KPI/BI berasal dari transaksi/report query | Dua arah |
| XR-07 | 2.4 Approval | 5.1; 6.1; 7.1/7.2/7.4; 8.8 | Approval Center mengeksekusi source request sesuai policy | Dua arah |
| XR-08 | 4.1/4.2/4.4 | 5.1/5.2 | Supplier, letter, product adalah prerequisite procurement | Master -> transaksi; transaksi -> master detail |
| XR-09 | 4.3 Return Reason | 5.4; 7.4 | Reason type/evidence/approval metadata dipakai return | Dua arah |
| XR-10 | 4.5 Product Support | 4.4 Product | Support master hanya dikelola melalui parent product workspace | Dua arah |
| XR-11 | 4.6 Patient | 4.7-4.9; 7.1/7.3; 8.3-8.6 | Patient mengikat customer engagement, sale credit, dan clinic | Dua arah |
| XR-12 | 4.7-4.10 Engagement | 7.1 Sales | Customer type/membership/loyalty/promotion memengaruhi transaksi | Dua arah |
| XR-13 | 5.1 PR | 5.2 PO | Approved PR dapat dikonversi dan cross-audit source/target | Dua arah |
| XR-14 | 5.2 PO | 5.3 GR | Ordered PO menentukan item/remaining receiving | Dua arah |
| XR-15 | 5.3 GR | 6.1 Stock | Receipt memposting purchase movement per item/batch | Dua arah |
| XR-16 | 5.3 GR | 9.1 Supplier Invoice | Satu GR menjadi identity invoice resmi | Dua arah |
| XR-17 | 5.3 GR | 5.4 Supplier Return | Receipt dan remaining qty menjadi source return | Dua arah |
| XR-18 | 5.4 Supplier Return | 9.4 Credit Note | Completed return menjadi source registrasi CN | Dua arah |
| XR-19 | 5.5 Reconciliation | 5.2-5.4; 9.1-9.4 | Membandingkan seluruh source tanpa posting | Reconciliation -> source detail |
| XR-20 | 9.1 Invoice | 9.2 Payment; 9.3 Debt | Awaiting/partial invoice menentukan payment/debt/outstanding | Dua arah |
| XR-21 | 9.2 Payment | 9.3 Debt; 9.7 Financial | Settlement memperbarui debt/invoice dan financial record | Dua arah |
| XR-22 | 9.4 Credit Note | 9.2/9.3/9.5 | CN dapat offset payment/debt dan masuk statement | Dua arah |
| XR-23 | 4.1 Supplier | 9.5 Statement; 9.6 Supplier 360 | Supplier adalah root account view | Dua arah |
| XR-24 | 6.1 Stock | 5.3/5.4; 6.2/6.4; 7.1/7.4 | Movement source menjelaskan perubahan qty | Dua arah |
| XR-25 | 6.3 Warehouse | 6.1/6.2/6.4/7.4 | Warehouse/batch menjadi location dan disposition target | Dua arah |
| XR-26 | 6.5 ED | 6.1 Stock; 10.1 Report | Monitoring adalah query stock batch dan source report | Dua arah |
| XR-27 | 8.7 Shift | 8.8 Attendance; 7.2 Cash | Shift/session menjadi konteks attendance/cash | Dua arah |
| XR-28 | 4.6 Patient | 8.3 Queue -> 8.4 Exam -> 8.5 Rx -> 8.6 Record | Clinic end-to-end dan timeline | Berantai + reverse source |
| XR-29 | 8.5 Prescription | 7.1 Sales; 10.6 Print | Verified Rx dapat dipakai POS dan dicetak label/receipt | Dua arah |
| XR-30 | 7.1 Sales | 6.1/7.2/7.3/9.7/4.9 | Stock, cash, receivable, finance, loyalty downstream | Dua arah |
| XR-31 | 7.1 Sales | 7.4 Customer Return | Paid nonvoid sale menjadi source eligibility return | Dua arah |
| XR-32 | 7.4 Customer Return | 2.3/6.1/9.7/10.2/10.6 | BI, disposition, settlement, financial, document/print outputs | Dua arah |
| XR-33 | 9.7 Financial | 7/9 source modules; 10.1 Report | Ledger selalu menunjuk source/reversal dan report | Dua arah |
| XR-34 | 10.1 Reports | 10.7 Export; 10.5 Audit | Definition/filter menghasilkan registry/output/audit | Dua arah |
| XR-35 | 10.2 Documents | 10.3 Template; 10.4 Signature; 10.6 Print; 10.5 Audit | Governance output end-to-end | Dua arah |
| XR-36 | 10.6 Print | 11.1 Settings; 10.2 History | Driver/paper/config dan attempt/reprint governance | Dua arah |
| XR-37 | 10.7 Import | 4.1/4.4/4.6 | CSV hanya untuk supplier/product/patient master | Dua arah |
| XR-38 | 11.1 Settings | Seluruh affected modules | Setting influence harus dilink per key/group, bukan disalin | Dua arah |
| XR-39 | 11.2 Recovery | 11.3 Operations; 10.5 Audit | Scheduler/lock/maintenance/journal/reconcile evidence | Dua arah |
| XR-40 | 11.4 API | 1.3/3.2/3.4 | Token tidak menggantikan user permission/branch | Dua arah |
| XR-41 | 10.5 Audit | Seluruh mutating module | Setiap audit link kembali ke source dan event family | Dua arah |
| XR-42 | Attachment domains | 11.2/11.3 | Private lifecycle/reconcile memengaruhi recovery readiness | Dua arah |
| XR-43 | 11.5/11.6 Reference | Seluruh bab modul | Status/permission/validation tidak diduplikasi inkonsisten | Reference -> source dan reverse link |
| XR-44 | 11.7/11.8 Index | Seluruh buku | FAQ/TS/glossary/menu/route/screen index | Dua arah |

### 14.2 Shared workspace dan alias cross-reference

| Implementasi aktual | Blueprint treatment |
|---|---|
| Goods Receiving, Supplier Return, Procurement Reconciliation, dan Laporan Pembelian berbagi parent workspace/route | Masing-masing mendapat bab fokus, tetapi screenshot/navigation menunjukkan shared entry point |
| Credit Note muncul pada Pembelian dan Keuangan ke route yang sama | Satu Bab 9.4 dengan dua cross-link navigasi |
| `/products` dan `/medicines`; support aliases | UI memakai `Master Produk`; alias hanya di technical note/appendix |
| Category/unit/manufacturer/dosage berada pada tab/modal | Bab 4.5 sebagai embedded submodule, bukan menu baru |
| Supplier 360, PDF, print, preview, error surface bukan sidebar item | Diakses dari action/source chapter dan diindeks pada 11.8 |
| Notification tidak persistent | Dibahas pada 1.4/11.3; tidak dibuat chapter inbox |
| Scheduler/health/maintenance tidak memiliki UI menu penuh | Bab 11.3 adalah technical operations chapter, bukan petunjuk menu fiktif |

## 15. Documentation Coverage Plan

### 15.1 Traceability target

| Dimensi baseline discovery | Jumlah | Blueprint destination | Target coverage |
|---|---:|---|---:|
| Route | 442 (440 named, 2 unnamed) | Chapter catalog, MOD contract, route/screen index 11.8 | 100% by group/action/output |
| URL group | 68 | 11.8 technical index | 100% |
| Controller | 65 | Source note tiap MOD/appendix technical | 100% |
| Service | 60 | Business flow/rule/source note | 100% |
| Model/concern file | 100 | Data relation/status/reference appendix | 100% |
| Enum | 52 | Bab workflow + 11.5 | 100% |
| FormRequest | 96 | Slot Validation + 11.6 | 100% |
| Policy | 41 | Slot Permission + 11.6 | 100% |
| Custom middleware | 9 | 1.2/1.3/11.4/11.6 | 100% |
| System role | 9 | 1.2/3.1/learning paths | 100% |
| Permission seed | 328 | 3.2/11.6 | 100% |
| Route-used permission name | 156 | 3.2/11.6 + relevant module | 100% |
| Navigation group/item | 8/54 | 1.4, volume map, 11.8 | 100% |
| Rendered surface | 67 | MOD contract + Screenshot Blueprint | 100% |
| Blade partial | 8 | Captured melalui parent surface; technical note 11.8 | 100% indirect |
| JavaScript module | 50 | Screen behavior/source note | 100% |
| Workflow | 36 | BF-01 sampai BF-36 | 100% |
| Dashboard/KPI surface | 15 | Volume II + related MOD | 100% |
| Report definition | 30 | 10.1 report catalog appendix | 100% |
| Generic print type | 14 | 10.6 print catalog | 100% |
| Universal export target | 15 | 10.7 export catalog | 100% |
| Import target | 3 | 10.7 import catalog | 100% |
| System setting/group | 140/17 | 11.1 setting dictionary | 100% |
| Console command/schedule | 6/3 | 11.2-11.3 operations appendix | 100% |
| Diagram requirement | 26 | DG-01 sampai DG-26 | 100% planned |
| Screenshot requirement | 67 surfaces + state variants | 309 capture slots | 100% planned |
| Case requirement | 24 | CS-01 sampai CS-24 | 100% planned |
| FAQ requirement | 60 modules | 120 questions | 100% planned |
| Troubleshooting requirement | 44 | TS-01 sampai TS-44 | 100% planned |

### 15.2 Menu coverage by volume

| Navigation group | Item | Bab/volume destination | Status |
|---|---:|---|---|
| Dashboard | 1 | 2.1 | MAPPED |
| Master Data | 12 | User/Branch III; Supplier/Letter/Reason/Product/Patient/Membership/Loyalty/Promo IV; Doctor/Pharmacist VIII | MAPPED |
| Pembelian | 10 | Procurement Dashboard II; PR/PO/GR/Return/Reconciliation V; Invoice/Payment/CN IX; report X | MAPPED |
| Farmasi | 9 | Sales/Return VII; Approval II; Prescription VIII; Stock/ED/Opening/Warehouse/Transfer VI | MAPPED |
| Klinik | 5 | Queue/Examination/Medical Record/Shift/Attendance VIII | MAPPED |
| Keuangan | 5 | Cash/Receivable VII; Financial/Debt/CN IX | MAPPED |
| Laporan | 7 | Analytics II; Supplier Statement IX; Documents/Templates/Signatures/Reports/ImportExport X | MAPPED |
| Pengaturan | 5 | Role/Permission III; Customer Type IV; Audit X; Settings XI | MAPPED |
| **Total** | **54** | **Seluruh menu visual** | **100% MAPPED** |

#### 15.2.1 Exact menu label register

| Navigation group | Label menu aktual -> bab |
|---|---|
| Dashboard | Dashboard -> 2.1 |
| Master Data | Cabang -> 3.4; User -> 3.3; Dokter -> 8.1; Apoteker -> 8.2; Supplier -> 4.1; Procurement Letter -> 4.2; Alasan Retur -> 4.3; Pasien -> 4.6; Master Produk -> 4.4/4.5; Membership -> 4.8; Loyalty Point -> 4.9; Promo -> 4.10 |
| Pembelian | Dashboard Procurement -> 2.2; Permintaan Pembelian -> 5.1; Purchase Order -> 5.2; Goods Receiving -> 5.3; Invoice Supplier -> 9.1; Pembayaran Supplier -> 9.2; Supplier Return -> 5.4; Credit Note Supplier -> 9.4; Procurement Reconciliation -> 5.5; Laporan Pembelian -> 10.1 |
| Farmasi | Penjualan -> 7.1; Approval -> 2.4; Resep -> 8.5; Persediaan -> 6.1; Monitoring ED -> 6.5; Opening Stock -> 6.2; Gudang -> 6.3; Transfer Gudang -> 6.4; Retur -> 7.4 |
| Klinik | Antrian -> 8.3; Pemeriksaan -> 8.4; Rekam Medis -> 8.6; Master Shift -> 8.7; Absensi -> 8.8 |
| Keuangan | Kas -> 7.2; Pencatatan Keuangan -> 9.7; Hutang Supplier -> 9.3; Credit Note Supplier -> 9.4; Piutang Pasien -> 7.3 |
| Laporan | Analitik -> 2.3; Document Registry -> 10.2; Document Templates -> 10.3; Master Signature -> 10.4; Supplier Statement -> 9.5; Laporan -> 10.1; Import Export -> 10.7 |
| Pengaturan | Role -> 3.1; Permission -> 3.2; System Setting -> 11.1; Customer Type -> 4.7; Audit Trail -> 10.5 |

#### 15.2.2 Rendered surface register

| Surface group | Blade path -> bab |
|---|---|
| Access | `access/permissions/index` -> 3.2; `access/roles/index` -> 3.1 |
| Auth | `auth/force-password-change` -> 1.3; `auth/forgot-password` -> 1.3; `auth/login` -> 1.3; `auth/reset-password` -> 1.3 |
| Dashboard | `dashboard` -> 2.1 |
| Error | `errors/403` -> 1.4; `errors/404` -> 1.4; `errors/419` -> 1.4; `errors/500` -> 1.4 |
| Master A-D | `master/analytics/index` -> 2.3; `master/approvals/index` -> 2.4; `master/attendance/index` -> 8.8; `master/audit-trails/index` -> 10.5; `master/branches/index` -> 3.4; `master/cash/index` -> 7.2; `master/credit-notes/index` -> 9.4; `master/customer-types/index` -> 4.7; `master/doctors/index` -> 8.1; `master/documents/index` -> 10.2; `master/document-signatures/index` -> 10.4; `master/document-templates/index` -> 10.3 |
| Master E-M | `master/examinations/index` -> 8.4; `master/expired-products/index` -> 6.5; `master/financial-records/index` -> 9.7; `master/import-export/index` -> 10.7; `master/loyalty-points/index` -> 4.9; `master/medical-records/index` -> 8.6; `master/medicines/index` -> 4.4; `master/memberships/index` -> 4.8 |
| Master O-P | `master/opening-stocks/index` -> 6.2; `master/patient-receivables/index` -> 7.3; `master/patients/index` -> 4.6; `master/pharmacists/index` -> 8.2; `master/prescriptions/index` -> 8.5; `master/procurement-dashboard/index` -> 2.2; `master/procurement-letters/index` -> 4.2; `master/promotions/index` -> 4.10; `master/purchase-requests/index` -> 5.1; `master/purchases/index` -> 5.2/5.3/5.5 |
| Master Q-S | `master/queues/index` -> 8.3; `master/reports/index` -> 10.1; `master/return-reasons/index` -> 4.3; `master/returns/index` -> 5.4/7.4; `master/sales/index` -> 7.1; `master/shifts/index` -> 8.7; `master/stocks/index` -> 6.1; `master/supplier-account-statements/index` -> 9.5; `master/supplier-debts/index` -> 9.3; `master/supplier-invoices/index` -> 9.1; `master/supplier-payments/index` -> 9.2; `master/suppliers/index` -> 4.1 |
| Master U-W | `master/users/index` -> 3.3; `master/warehouses/index` -> 6.3; `master/warehouse-transfers/index` -> 6.4 |
| Dedicated output | `master/credit-notes/pdf` -> 9.4; `master/document-templates/pdf` -> 10.3; `master/procurement-dashboard/print` -> 2.2; `master/purchase-requests/print` -> 5.1; `master/supplier-account-statements/print` -> 9.5; `master/supplier-invoices/print` -> 9.1; `master/supplier-payments/print` -> 9.2; `master/suppliers/360` -> 9.6 |
| Generic print | `prints/preview` -> 10.6; `prints/receipt` -> 10.6 |
| System | `system/settings/index` -> 11.1 |
| Partial indirect | `layouts/app`, `layouts/guest`, `errors/layout`, `components/ui/badge`, `components/ui/button`, `components/ui/card`, `components/ui/icon`, `components/ui/stat-card` -> captured through parent surface |

### 15.3 Trace record per chapter

PROMPT-03 harus memelihara satu trace record untuk setiap bab dengan kolom berikut:

| Field trace | Isi wajib |
|---|---|
| Chapter/Module | Nomor bab, MOD ID, title, version |
| Audience | Persona utama/sekunder dan required permission |
| Source | Discovery section, route, controller, request, policy, service, model/enum, Blade/JS, test |
| Surface | Route/screen/modal/output/file |
| Process | BF IDs dan prerequisite/downstream |
| Rule | Business rule/status/validation/branch/idempotency/concurrency |
| Assets | SS, DG, CS, FQ, TS IDs |
| Cross-reference | XR IDs dan anchor bab |
| Review | Domain owner, access reviewer, auditor/editor, date |
| Status | Planned -> Draft -> Technical Review -> Visual Review -> Editorial Review -> Approved |

### 15.4 Definition of done per module chapter

| Gate | Acceptance |
|---|---|
| Structure | Seluruh 29 slot ada dan berurutan; unavailable capability diberi alasan/source link |
| Accuracy | Route/field/button/status/rule sama dengan implementation baseline |
| Access | Permission/policy/branch/role example benar dan tidak menjadi bypass guide |
| Workflow | Start/transitions/end/exception/downstream/timeline/audit terjelaskan |
| Visual | Semua assigned SS dan DG tersedia, terbaca, aman, tidak blank/overlap |
| Examples | Usage example dan CS reference memakai data demo |
| Support | Dua FQ module terjawab pada fase writing; TS references terhubung ke topik yang benar |
| Navigation | XR links dua arah dan index 11.8 diperbarui |
| Editorial | Bahasa Indonesia konsisten; UI label exact; istilah teknis ditulis monospace |
| Governance | Source version/reviewer/change note tercatat |

### 15.5 Blueprint quality gate

| Quality gate PROMPT-02 | Blueprint evidence | Status |
|---|---|---|
| Seluruh modul masuk | 60 MOD + 6 reference chapters | MAPPED |
| Seluruh menu dipetakan | 8 group/54 item pada 15.2 | MAPPED |
| Seluruh workflow memiliki rencana | BF-01..BF-36 | MAPPED |
| Seluruh screenshot direncanakan | 309 slot pada section 9 | MAPPED |
| Seluruh diagram direncanakan | DG-01..DG-26 | MAPPED |
| Seluruh studi kasus direncanakan | CS-01..CS-24 | MAPPED |
| Seluruh FAQ direncanakan | 120 FQ pada section 12 | MAPPED |
| Seluruh troubleshooting direncanakan | TS-01..TS-44 | MAPPED |
| Seluruh hubungan modul dipetakan | XR-01..XR-44 | MAPPED |
| Tidak ada modul tanpa rencana | MOD contract + 29-slot inheritance | MAPPED |

## 16. Documentation Roadmap

### 16.1 Writing waves untuk PROMPT-03

| Wave | Scope | Hal. | SS | Dependency | Deliverable | Exit gate |
|---|---|---:|---:|---|---|---|
| W0 | Baseline freeze dan authoring setup | 0 | 0 | Blueprint approved | Source snapshot, terminology, style sheet, trace register, demo-data plan | Discovery/blueprint checksum dan reviewer ditetapkan |
| W1 | Volume I-III | 92 | 46 | W0 | Foundation, dashboard/analytics/approval, access/organization draft | Audience/access terminology dan navigation reviewed |
| W2 | Volume IV | 80 | 42 | W1 access/master conventions | Master Data dan Customer Engagement draft | Field dictionary/master relation reviewed |
| W3 | Volume V-VI | 104 | 58 | W2 master data | Procurement dan Inventory draft | Lifecycle, qty, stock movement, attachment, reconciliation reviewed |
| W4 | Volume VII-VIII | 120 | 66 | W2/W3 product/patient/stock | Sales/Return dan Clinic/Workforce draft | Stock/cash/finance/medical privacy cross-review |
| W5 | Volume IX | 64 | 34 | W3/W4 source transactions | Supplier Finance dan Financial Ledger draft | Amount/outstanding/ledger/reversal reconciliation reviewed |
| W6 | Volume X | 70 | 39 | W1-W5 source chapters | Reports/Documents/Audit/Print/ImportExport draft | Format/filter/source/registry/audit reviewed |
| W7 | Volume XI | 68 | 24 | W1-W6 terminology/assets | Settings/Recovery/Ops/API/References draft | Technical operations, security, index consistency reviewed |
| W8 | Asset production and integration | Included | 309 total | Draft chapters | 309 SS, 26 DG, 24 CS, 120 FQ answers, 44 TS entries sesuai scope fase | Asset IDs resolve, masking/visual/technical QA pass |
| W9 | Whole-book QA and release candidate | 598 | 309 | W1-W8 | Cross-reference build, TOC/index, appendix, accessibility, release candidate | All DoD and acceptance tests pass; no orphan ID/link |

### 16.2 Parallelization boundary

| Dapat paralel | Harus berurutan |
|---|---|
| Master modules yang tidak saling bergantung setelah terminology freeze | PR -> PO -> GR -> Invoice/Payment/Debt |
| Doctor dan Pharmacist master | Queue -> Examination -> Prescription -> Sale/Medical Record |
| Role/Permission drafting dengan Branch drafting setelah access model disetujui | Product/Stock foundation sebelum Sale/Return examples |
| Report definition catalog dan Print type catalog | Source transaction chapter sebelum report/document example |
| FAQ question authoring dan TS evidence review | Screenshot setelah final UI label/state disetujui |
| Diagram drafting per domain | Whole-book cross-reference/index setelah chapter anchors stabil |

### 16.3 Review roles

| Review | Fokus |
|---|---|
| Domain review | Business process, status, rule, posting, exception |
| Access review | Permission, policy, role example, branch ownership |
| Data/finance review | Qty/amount/tax/price/outstanding/ledger/reversal |
| Clinical/privacy review | Patient/medical/permit data, masking dan audience boundary |
| Visual review | Screenshot state, crop, readability, responsive output, diagram consistency |
| Technical review | Route/controller/request/policy/service/model/API/ops references |
| Editorial review | Bahasa Indonesia, UI labels, terminology, cross-link, accessibility |
| Release review | Coverage totals, orphan IDs, change log, version/sign-off |

### 16.4 Change-control roadmap

1. Source implementation change setelah W0 harus menghasilkan discovery delta sebelum manual diubah.
2. Perubahan menu/route/screen/status/permission/output menandai bab dan semua SS/DG/CS/FQ/TS/XR terkait sebagai `Needs Review`.
3. Perubahan label UI tidak boleh diedit hanya pada caption; field/button/status index juga diperbarui.
4. Penambahan report/export/print target harus diverifikasi pada registry actual sebelum masuk katalog.
5. Gap `procurement.purchase-requests` fallback dan `medical-records.summary` dispatcher tetap diberi warning sampai QA fungsional terpisah menyatakan status final.

## 17. Writing Strategy

### 17.1 Source hierarchy

1. `DOCUMENTATION_DISCOVERY.md` adalah sumber utama dan baseline scope.
2. Bila blueprint/writer membutuhkan detail yang belum tercatat, urutan verifikasi adalah route/middleware -> controller -> FormRequest/policy -> service/engine -> model/enum -> Blade/JavaScript -> config/seeder/scheduler -> test.
3. Dokumen lama, template ERP umum, pengalaman sistem lain, dan asumsi bisnis tidak boleh mengalahkan implementasi aktual.
4. Screenshot bukan bukti tunggal business rule; service/enum/test menentukan behavior, sedangkan screenshot membuktikan presentasi.

### 17.2 Bahasa dan terminology

| Elemen | Aturan penulisan |
|---|---|
| Bahasa utama | Bahasa Indonesia yang jelas, aktif, dan konsisten |
| Label UI | Salin persis label yang terlihat; contoh `Draf`, `Diajukan`, `Menunggu Persetujuan` |
| Nilai teknis | Tulis dalam monospace setelah label bila dibutuhkan, misalnya `waiting_approval` |
| Istilah master | Pakai `Master Produk`, `Pasien`, `Apoteker`, `Cabang`; jangan membuat Customer/Rack/Tax master fiktif |
| Action | Gunakan nama tombol/icon aktual dan jelaskan prerequisite/permission sebelum efek |
| Amount/date | Rupiah dan tanggal Indonesia pada contoh output; raw API tetap sesuai contract |
| Warning | Bedakan blocking error, warning, recommendation, information, dan approval requirement |
| Persona | Bedakan audience documentation dari seeded role |

### 17.3 Pola penulisan setiap bab

1. Tulis Quick Orientation dan prerequisite.
2. Tulis process/workflow/status berdasarkan BF/DG.
3. Inventaris screen, field, button, filter, search, badge, output berdasarkan MOD/SS.
4. Pisahkan FormRequest validation dari service-level business guard.
5. Tulis permission/policy/branch dan contoh role tanpa menjanjikan role baru.
6. Tulis downstream impact pada stock, finance, document, timeline, audit, report.
7. Tambahkan usage example singkat, lalu referensikan CS tanpa menduplikasinya.
8. Jawab FQ module pada fase yang diizinkan dan link TS terkait.
9. Tambahkan tips/best practice/common mistakes yang dibuktikan oleh UI/guard.
10. Tutup dengan summary dan next/previous cross-reference.

### 17.4 Table/callout strategy

| Blok konten final | Kolom minimal |
|---|---|
| Field dictionary | Label, technical key bila perlu, type, required/conditional, source/options, example, validation |
| Button/action table | Label/icon, permission, allowed status, confirmation, effect, downstream, audit |
| Status matrix | UI label, enum, meaning, entered by, next allowed, terminal/immutable, badge |
| Filter/search table | Field, default, accepted values, combination behavior, scope, export parity |
| Output table | Type/format, route/action, source, layout, permission, registry/audit, limitation |
| Rule callout | Rule statement, trigger, reject/warn/approve/post behavior, evidence |
| Exception callout | Symptom, cause category, safe evidence, TS link; bukan database-fix shortcut |
| Relationship table | Upstream source, foreign relation, downstream output, chapter/XR link |

### 17.5 Screenshot and diagram strategy

1. Capture mengikuti exact SS ID/order; filename dan metadata tidak boleh diubah tanpa blueprint delta.
2. Satu screenshot boleh direuse lintas bab melalui link; jangan menggandakan file/caption yang kemudian divergen.
3. Caption menyatakan actor, branch, state, purpose, dan hal yang harus diperhatikan.
4. Highlight hanya berupa annotation sederhana yang tidak menutupi field/status/data.
5. Diagram dibuat satu kali per DG ID dan dirujuk lintas bab; state/edge harus sama dengan enum/service.
6. Visual QA mencakup desktop, mobile yang diwajibkan, output PDF/print, blank check, crop, overlap, contrast, dan masking.

### 17.6 Case, FAQ, dan troubleshooting strategy

| Artefak | Strategi |
|---|---|
| Case Study | Gunakan satu dataset demo konsisten; tampilkan expected states/postings/evidence dan exception variants, bukan cerita generik |
| FAQ | Satu canonical answer per FQ ID; bab lain hanya cross-link agar jawaban tidak berbeda |
| Troubleshooting | Satu canonical topic per TS ID; mulai dari classification dan evidence, baru solusi pada fase yang mengizinkan |
| Tips/Best Practice | Hanya behavior/guard existing; jangan menyisipkan workflow atau engine baru |
| Common Mistakes | Berdasarkan validation, rejected transition, permission/branch, idempotency, attachment/output guard |

### 17.7 Privacy, security, dan operational safety

1. Seluruh contoh memakai data sintetis; patient/medical/contact/tax/bank/signature/token/path harus dimasking.
2. Manual tidak boleh memuat password, token utuh, secret, private storage path lengkap, production backup, atau query koreksi langsung.
3. Direct URL, API, restore, print network, dan attachment selalu menjelaskan authorization boundary.
4. Troubleshooting tidak boleh menganjurkan bypass permission, menonaktifkan guard, mengedit ledger/stock/status langsung, atau restore tanpa preflight.
5. Error 500 ditulis dengan correlation/evidence aman, bukan stack trace sensitif untuk user biasa.

### 17.8 Cross-reference and index strategy

Setiap chapter heading memakai anchor stabil. `XR-01..XR-44`, menu index, route group index, screen index, status index, permission/validation index, FQ index, TS index, DG list, SS manifest, dan CS list dibangun otomatis/semiotomatis dari trace register. Broken link, orphan ID, duplicate ID, dan circular next-step tanpa exit adalah release blocker.

### 17.9 Estimation control

Page/screenshot profile adalah baseline, bukan target untuk mengisi ruang. Perubahan di atas 15% per volume memerlukan reason dan approval. Unique asset count hanya berubah melalui blueprint version update; placement count dapat berubah bila cross-reference baru tidak menambah aset.

### 17.10 Final acceptance untuk PROMPT-03

Official User Manual dianggap siap rilis bila:

1. Semua 66 bab dan 1.788 content slot terselesaikan atau diberi `Tidak tersedia` yang tervalidasi.
2. Seluruh 60 MOD, 36 BF, 309 SS, 26 DG, 24 CS, 120 FQ, 44 TS, dan 44 XR resolve tanpa orphan.
3. Seluruh 54 menu, 67 surface, lifecycle, report, print, export/import, setting, API, scheduler, dan recovery dapat ditemukan melalui TOC/index.
4. Domain, access, data/finance, privacy, visual, technical, editorial, dan release review lulus.
5. Tidak ada asumsi, template ERP generik, fitur fiktif, data produksi, secret, atau contradiction terhadap discovery/source.
6. User Manual final tetap memisahkan panduan pengguna, admin, auditor, trainer, dan developer melalui audience marker/learning path.

### 17.11 Blueprint status

| Acceptance PROMPT-02 | Status |
|---|---|
| Executive Summary sampai Writing Strategy tersedia | PASS |
| 11 audience dan learning path tersedia | PASS |
| 11 volume, 66 bab, tujuan/audience/estimasi/relasi tersedia | PASS |
| Template 29 bagian dan Module Blueprint seluruh modul tersedia | PASS |
| Business Flow/Screenshot/Diagram/Case/FAQ/TS/XR mapping tersedia | PASS |
| Coverage Plan dan Roadmap tersedia | PASS |
| Tidak menulis User Manual atau membuat screenshot/diagram/SOP | PASS |

**STATUS: COMPLETE - READY FOR PROMPT-03 ENTERPRISE DOCUMENTATION WRITING.**
