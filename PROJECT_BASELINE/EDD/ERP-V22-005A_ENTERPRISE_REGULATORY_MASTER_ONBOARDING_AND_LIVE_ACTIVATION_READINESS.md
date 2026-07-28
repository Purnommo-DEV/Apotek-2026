# ERP-V22-005A Enterprise Regulatory Master Onboarding and Live Activation Readiness

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-005A |
| Produk | Enterprise ERP v2.2 |
| Bagian | Regulatory Master Onboarding and Live Activation Readiness |
| Tanggal audit | 28 Juli 2026 |
| Status dokumen | FINAL |
| Keputusan | HOLD |
| Database | Local live business database, MySQL |
| Environment | `local` |
| Runtime | PHP 8.3.31, Laravel 12.62.0 |
| Mode authoritative | Regulatory OFF, Document Platform OFF |
| Baseline wajib | ERP-V22-001, ERP-V22-002, ERP-V22-003, ERP-V22-004, ERP-V22-005 |
| Prinsip | Evidence first, fail closed, no fabricated master |

Dokumen ini adalah hasil audit dan readiness assessment terhadap database bisnis
lokal yang dipertahankan. Tidak dilakukan `migrate:fresh`, truncate, reset,
rollback, penghapusan histori, pembuatan Purchase Order, atau aktivasi
authoritative mode.

Status `HOLD` bukan kegagalan engine. Status ini mencegah data contoh, nomor izin
yang belum terverifikasi, atau approval simulasi diperlakukan sebagai bukti
legal production.

## 1. Executive Summary

Enterprise Regulatory Engine dan Enterprise Document Platform tetap lulus secara
teknis. Full regression terbaru menghasilkan 615 test dan 5.095 assertion PASS.
Concurrency issue sampai 100 worker juga PASS tanpa nomor atau registry
duplikat.

Exit gate live belum dapat ditutup karena evidence legal yang diperlukan untuk
onboarding tidak tersedia. Hasil audit live:

| Exit gate | Kondisi aktual |
| --- | --- |
| Regulatory Product Profile | 0 dari 20 produk |
| Regulatory Assignment | 0 dari 20 produk; 0 dari 14 produk yang dipakai PO |
| Supplier Qualification | 0 dari 11 supplier; 0 dari 10 supplier yang dipakai PO |
| Facility Profile | 0 dari 2 branch; 0 dari 1 branch yang dipakai PO |
| APJ Authority Assignment | 0 dari 1 pharmacist |
| Evidence document APJ | 0 |
| Purchase Order replay | 502 dari 502 diproses |
| Shadow blocked | 502 |
| Shadow mismatch | 0, tetapi tidak ada comparison yang dapat diselesaikan |
| Shadow error | 0 |
| `parity_complete` | `false` |
| Live platform document/artifact | 0 / 0 |
| Human sign-off | Seluruhnya PENDING HUMAN APPROVAL |

Tidak ada regulatory master operasional yang dibuat. Keputusan tersebut wajib
karena service master meminta `evidence_reference`, sedangkan evidence aktual
tidak ditemukan. Mengisi reference dengan nilai "PENDING", dokumen audit ini,
atau data contoh akan membuka kemungkinan record tanpa bukti diaktifkan sebagai
master terverifikasi.

Kesimpulan:

```text
Technical Platform Regression = PASS
Live Master Onboarding = PENDING HUMAN VERIFICATION
Shadow Replay Pipeline = PASS
Shadow Parity = INCOMPLETE
Production Exit Gate = OPEN
Ready for Part 6 = NO
```

## 2. Live Database Audit

### 2.1 Audit Boundary

Audit dilakukan dengan query read-only, pemeriksaan schema dan source, pencarian
evidence file, `migrate:status`, serta shadow command non-authoritative. Shadow
command mencatat audit dan telemetry sesuai desain, tetapi tidak memutasi data
Procurement, Inventory, Finance, Approval, registry resmi, atau numbering.

Snapshot audit diambil pada 28 Juli 2026 pukul 08:54-08:55 ICT.

### 2.2 Data Inventory

| Data | Jumlah | Kondisi |
| --- | ---: | --- |
| Product | 20 | 20 active |
| Supplier | 11 | 10 active, 1 inactive |
| Branch | 2 | 2 active |
| User | 8 | 8 active |
| Active branch-user binding | 9 | Tersedia |
| Pharmacist | 1 | Active dan terikat ke user |
| Pharmacist document | 0 | Evidence tidak tersedia |
| Purchase Order | 502 | 477 fully received, 25 partially received |
| Purchase Order item | 504 | 14 product berbeda |
| Supplier yang dipakai PO | 10 | 1 supplier inactive tidak dipakai |
| Branch yang dipakai PO | 1 | Seluruh PO pada APT-SBY-01 |

Rentang tanggal PO adalah 17 Juni 2026 sampai 18 Juli 2026. Tidak ditemukan PO
tanpa item, orphan supplier, atau orphan branch.

Seluruh 502 nomor PO mengandung marker `MATRIX`, `SIM`, atau `V21`. Dengan
demikian corpus live lokal merupakan histori simulasi/validasi dan tidak boleh
dianggap sebagai bukti transaksi legal customer production.

### 2.3 Product Distribution

| Product type | Jumlah |
| --- | ---: |
| medicine | 11 |
| bmhp | 2 |
| herbal | 2 |
| medical_device | 2 |
| vitamin | 2 |
| cosmetic | 1 |

| Existing classification | Jumlah |
| --- | ---: |
| obat_bebas | 6 |
| bmhp | 2 |
| herbal | 2 |
| vitamin | 2 |
| alat_kesehatan | 1 |
| alkes | 1 |
| antibiotik | 1 |
| kosmetik | 1 |
| narkotika | 1 |
| obat_bebas_terbatas | 1 |
| obat_keras | 1 |
| psikotropika | 1 |

`product_type` dan `classification` adalah business data existing. Keduanya
tidak dijadikan Regulatory Assignment karena SSOT melarang inferensi regulatory
dari Product Type, substring, atau label business.

### 2.4 User and Persona Inventory

| Role | Active user |
| --- | ---: |
| admin-cabang | 1 |
| admin-pusat | 1 |
| apoteker | 1 |
| kasir | 1 |
| owner | 1 |
| purchasing | 1 |
| super-admin | 1 |
| supervisor | 1 |
| dokter | 0 |

Tidak ada role/user bernama warehouse, finance, atau auditor pada database live.
Mapping persona tersebut ke role lain tidak dilakukan karena memerlukan
keputusan owner keamanan dan pemilik proses.

Source `PermissionSeeder` mendefinisikan 15 permission `regulatory.*`, tetapi
database live memiliki:

| RBAC check | Hasil |
| --- | ---: |
| Seluruh permission existing | 328 |
| Permission module regulatory | 0 |
| Link regulatory permission ke role | 0 |

PermissionSeeder dan RoleSeeder tidak dijalankan otomatis pada database live.
RoleSeeder melakukan sinkronisasi seluruh permission role, sehingga eksekusinya
merupakan controlled authorization change dan memerlukan backup, diff RBAC,
approval owner/security, serta maintenance record.

### 2.5 Regulatory and Document Master Inventory

| Master/data | Jumlah | Status |
| --- | ---: | --- |
| Regulatory Legal Source | 5 | 5 active |
| Regulatory Category | 12 | 12 active |
| Regulatory Rule | 13 | 13 active |
| Regulatory Product Profile | 0 | Missing |
| Regulatory Assignment | 0 | Missing |
| Supplier Qualification | 0 | Missing |
| Facility Profile | 0 | Missing |
| Authority Assignment | 0 | Missing |
| Historical Shadow Comparison | 3 | 3 blocked, created 25 Juli 2026 |
| Document Platform Template | 32 | 32 active |
| Document Platform Document | 0 | Belum dapat dibuat live |
| Document Platform Artifact | 0 | Belum dapat dibuat live |

Semua migration berstatus `Ran`, termasuk:

- `2026_07_24_000001_create_enterprise_regulatory_foundation`
- `2026_07_25_000001_create_enterprise_document_platform`

### 2.6 Evidence Search

Lokasi database, storage application, public assets, repository, dan attachment
task diperiksa. Ditemukan ordinary transaction PDF dan screenshot pengujian,
tetapi tidak ditemukan artifact yang dapat membuktikan:

- NIE atau identitas registrasi resmi per produk;
- izin dan scope PBF per supplier;
- izin sarana per branch;
- dokumen SIPA/SIP/STRA dan penetapan APJ yang dapat diaudit;
- masa berlaku dan scope kewenangan yang ditandatangani;
- approval APA/APJ, Procurement, Owner/Management, atau PBF.

Ordinary invoice, receipt, return note, screenshot, nilai pada seed data, dan
teks "verified" pada notes tidak diperlakukan sebagai legal evidence.

## 3. Gap Analysis

| ID | Gap | Evidence aktual | Dampak | Status |
| --- | --- | --- | --- | --- |
| 005A-GAP-01 | Product Profile belum ada | 0/20 | Assignment tidak dapat diverifikasi | EXIT BLOCKER |
| 005A-GAP-02 | Regulatory Assignment belum ada | 0/20; 0/14 produk PO | 504 line replay diblokir | EXIT BLOCKER |
| 005A-GAP-03 | Supplier Qualification belum ada | 0/11; 0/10 supplier PO | Eligibility supplier tidak dapat dibuktikan | EXIT BLOCKER |
| 005A-GAP-04 | Facility Profile belum ada | 0/2; 0/1 branch PO | Identitas dan izin sarana tidak dapat di-snapshot | EXIT BLOCKER |
| 005A-GAP-05 | APJ Authority belum ada | 0/1; document evidence 0 | Signer authority tidak dapat dibuktikan | EXIT BLOCKER |
| 005A-GAP-06 | Human sign-off belum ada | 0 sign-off | Legal acceptance belum ada | EXIT BLOCKER |
| 005A-GAP-07 | Live regulatory RBAC belum tersinkron | 0 dari 15 permission | Least-privilege UAT belum dapat disertifikasi | READINESS BLOCKER |
| 005A-GAP-08 | Corpus PO seluruhnya simulasi | 502/502 | Tidak membuktikan acceptance production customer | EVIDENCE LIMITATION |
| 005A-GAP-09 | Approved official/distributor visual baseline tidak tersedia | Tidak ditemukan | Pixel/legal acceptance belum dapat disertifikasi | EXIT BLOCKER |
| 005A-GAP-10 | Tanggal master legal perlu review semantik | Semua `effective_from` 24 Juli 2026 | Dapat tertukar dengan tanggal berlaku regulasi | HUMAN LEGAL REVIEW |
| 005A-GAP-11 | Persona warehouse/finance/auditor belum dipetakan | Role dedicated tidak ada | Live UAT tidak lengkap | UAT BLOCKER |

Tidak ada Critical, High, atau Medium technical defect baru pada automated test.
Gap di atas adalah production exit blockers, bukan defect yang boleh ditutup
dengan data simulasi.

## 4. Regulatory Product Profile

### 4.1 Product Evidence Register

| ID | Code | Product | Existing classification | PO count | Evidence status | DB action |
| ---: | --- | --- | --- | ---: | --- | --- |
| 1 | PRD-PCT500 | Paracetamol 500 mg Tablet | obat_bebas | 1 | PENDING HUMAN VERIFICATION | NONE |
| 2 | PRD-AMX500 | Amoxicillin 500 mg Kapsul | antibiotik | 1 | PENDING HUMAN VERIFICATION | NONE |
| 3 | PRD-VITC | Vitamin C 500 mg Tablet | vitamin | 1 | PENDING HUMAN VERIFICATION | NONE |
| 4 | PRD-ORS | Oralit 200 ml Sachet | obat_bebas | 0 | PENDING HUMAN VERIFICATION | NONE |
| 5 | PRD-PVI60 | Povidone Iodine 10% 60 ml | obat_bebas | 0 | PENDING HUMAN VERIFICATION | NONE |
| 6 | PRD-MASK | Masker Medis 3 Ply | bmhp | 0 | PENDING HUMAN VERIFICATION | NONE |
| 7 | PRD-THERMO | Termometer Digital Flex Tip | alkes | 0 | PENDING HUMAN VERIFICATION | NONE |
| 8 | PRD-HERBAL | Tolak Angin Cair 15 ml | herbal | 0 | PENDING HUMAN VERIFICATION | NONE |
| 9 | MATRIX-OBAT-KERAS | Obat Keras Matrix | obat_keras | 44 | PENDING HUMAN VERIFICATION | NONE |
| 10 | MATRIX-OBAT-BEBAS | Obat Bebas Matrix | obat_bebas | 54 | PENDING HUMAN VERIFICATION | NONE |
| 11 | MATRIX-OBAT-BT | Obat Bebas Terbatas Matrix | obat_bebas_terbatas | 54 | PENDING HUMAN VERIFICATION | NONE |
| 12 | MATRIX-PSIKOTROPIKA | Psikotropika Matrix | psikotropika | 54 | PENDING HUMAN VERIFICATION | NONE |
| 13 | MATRIX-NARKOTIKA | Narkotika Matrix | narkotika | 44 | PENDING HUMAN VERIFICATION | NONE |
| 14 | MATRIX-HERBAL | Herbal Matrix | herbal | 44 | PENDING HUMAN VERIFICATION | NONE |
| 15 | MATRIX-VITAMIN | Vitamin Matrix | vitamin | 54 | PENDING HUMAN VERIFICATION | NONE |
| 16 | MATRIX-BMHP | BMHP Matrix | bmhp | 54 | PENDING HUMAN VERIFICATION | NONE |
| 17 | MATRIX-COSMETIC | Kosmetik Matrix | kosmetik | 54 | PENDING HUMAN VERIFICATION | NONE |
| 18 | MATRIX-ALKES | Alat Kesehatan Matrix | alat_kesehatan | 44 | PENDING HUMAN VERIFICATION | NONE |
| 19 | PRD-SIM004-FEFO | Produk Validasi FEFO SIM004 | obat_bebas | 0 | PENDING HUMAN VERIFICATION | NONE |
| 20 | V21-BATCH-LIVE-20260718-001 | ERP v2.1 Batch Lifecycle Validation Product | obat_bebas | 1 | PENDING HUMAN VERIFICATION | NONE |

### 4.2 Required Evidence

Product Profile baru boleh dibuat melalui governed master service setelah
tersedia evidence yang sesuai untuk jenis produk, minimal:

- identitas registrasi/izin/notifikasi resmi yang berlaku, jika diwajibkan;
- nama legal produk dan pemegang registrasi;
- bahan aktif, bentuk, kekuatan, dan kemasan yang cocok dengan evidence;
- tanggal berlaku dan berakhir yang dapat dibuktikan;
- legal source yang telah direview;
- file/reference evidence yang dapat diakses auditor;
- verifier manusia yang berwenang.

Tidak dilakukan autofill dari nama produk, Product Type, classification,
barcode, atau pola code.

## 5. Regulatory Assignment

### 5.1 Coverage

| Coverage | Aktual | Target |
| --- | ---: | ---: |
| Seluruh product | 0/20 | 20/20 |
| Product yang dipakai PO | 0/14 | 14/14 |
| Purchase Order line | 0/504 | 504/504 |
| Duplicate assignment | 0 | 0 |
| Invalid persisted assignment | 0 | 0 |

Nilai duplicate dan invalid adalah nol karena belum ada assignment. Nilai
tersebut tidak berarti coverage PASS.

### 5.2 Assignment Decision

Tidak ada mapping regulatory yang dipersist. Assignment wajib exact, versioned,
effective-dated, auditable, explainable, dan traceable ke evidence. Existing
classification tidak cukup untuk menetapkan:

- regulatory category;
- expected document type;
- regulatory identity;
- exclusivity group;
- supplier qualification scope;
- legal source.

### 5.3 Safe Onboarding Sequence

Urutan onboarding yang diperbolehkan:

1. Terima dan hash evidence produk.
2. Cocokkan identitas existing product dengan evidence.
3. Buat Product Profile `draft` melalui `RegulatoryMasterService`.
4. Buat Assignment `draft` melalui service yang sama.
5. Lakukan review oleh actor berbeda.
6. Aktifkan hanya setelah separation of duties dan validity check lulus.
7. Jalankan shadow replay non-authoritative.
8. Tolak activation apabila ada overlap, conflict, atau evidence tidak dapat
   diverifikasi.

## 6. Supplier Qualification

### 6.1 Supplier Evidence Register

| ID | Code | Supplier | Status | PO count | Tax field | Evidence status | DB action |
| ---: | --- | --- | --- | ---: | --- | --- | --- |
| 1 | SUP-ENSEVAL | PT Enseval Putera Megatrading Tbk | active | 52 | Present | PENDING HUMAN VERIFICATION | NONE |
| 2 | SUP-APL | PT Anugerah Pharmindo Lestari | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 3 | SUP-KIMIA | PT Kimia Farma Trading & Distribution | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 4 | MATRIX-SUP-ACTIVE | Supplier Aktif Tempo NPWP | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 5 | MATRIX-SUP-CASH | Supplier Tunai Tanpa NPWP | active | 50 | Missing | PENDING HUMAN VERIFICATION | NONE |
| 6 | MATRIX-SUP-NEW | Supplier Baru Farmasi | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 7 | MATRIX-SUP-OLD | Supplier Lama Langganan | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 8 | MATRIX-SUP-INACTIVE | Supplier Nonaktif Historis | inactive | 0 | Missing | PENDING HUMAN VERIFICATION | NONE |
| 9 | MATRIX-SUP-FAST | Supplier Lead Time Cepat | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |
| 10 | MATRIX-SUP-SLOW | Supplier Lead Time Lambat | active | 50 | Missing | PENDING HUMAN VERIFICATION | NONE |
| 11 | MATRIX-SUP-RETURN | Supplier Kebijakan Retur Luas | active | 50 | Present | PENDING HUMAN VERIFICATION | NONE |

Nama perusahaan atau tax number pada seed/live data bukan bukti izin PBF.
Delapan supplier memiliki marker `MATRIX`. Tiga supplier bernama perusahaan
memiliki nilai tax number yang sama, sehingga nilai tersebut juga tidak boleh
dipakai sebagai bukti identitas legal tanpa dokumen pendukung.

Supplier Qualification memerlukan izin, scope komoditas/regulatory category,
effective period, expiry, legal source, evidence artifact, dan verifier. Tidak
ada field tersebut pada base `suppliers`; tabel
`regulatory_supplier_qualifications` memang menjadi extension yang benar, tetapi
masih kosong.

## 7. Facility Profile

| ID | Branch | Address data | PO count | Facility license evidence | Status | DB action |
| ---: | --- | --- | ---: | --- | --- | --- |
| 1 | APT-SBY-01 - Apotek Sentosa Surabaya | Present | 502 | Tidak tersedia | PENDING HUMAN VERIFICATION | NONE |
| 2 | APT-SDA-01 - Apotek Sentosa Sidoarjo | Present | 0 | Tidak tersedia | PENDING HUMAN VERIFICATION | NONE |

Alamat business master tidak membuktikan nama legal sarana, nomor izin, scope,
effective date, atau expiry. Tidak ada Facility Profile yang dibuat.

Evidence minimum sebelum onboarding:

- dokumen izin sarana yang dapat diverifikasi;
- legal name dan alamat yang identik dengan dokumen;
- nomor izin, scope, effective date, dan expiry;
- branch binding;
- legal source dan verifier.

## 8. APJ Authority

### 8.1 Existing APJ-related Data

| Check | Hasil |
| --- | --- |
| Pharmacist record | 1 active |
| Code | `APT-SIM-001` |
| Nama | `apt. Sari Puspitasari, S.Farm.` |
| User binding | User ID 8, active |
| User email | `pharmacist@apotek.local` |
| Branch binding | APT-SBY-01, active, primary |
| Stored SIP value | `SIPA-SBY-2025-001` |
| Stored STR value | `STRA-3578-2025-001` |
| SIP history | 1 active, 1 Januari 2025 sampai 1 Januari 2030 |
| Pharmacist document | 0 |
| Regulatory Authority Assignment | 0 |

Code `SIM`, domain `.local`, tidak adanya document artifact, dan tidak adanya
authority assignment menunjukkan data ini adalah fixture operasional, bukan
evidence legal yang dapat disertifikasi. Teks notes "telah diverifikasi" tidak
menggantikan dokumen dan verifier yang dapat diaudit.

### 8.2 Authority Decision

Status APJ adalah `PENDING HUMAN VERIFICATION`. User dan branch binding tersedia
secara teknis, tetapi SIPA/SIP, STR, effective period, authority role, branch
scope, legal source, appointment evidence, serta signing authority belum
terverifikasi. Tidak ada Authority Assignment yang dibuat atau diaktifkan.

## 9. Master Validation

### 9.1 Integrity Result

| Validation | Hasil | Interpretasi |
| --- | ---: | --- |
| Duplicate Product Profile | 0 | Tidak ada row |
| Duplicate Assignment | 0 | Tidak ada row |
| Duplicate Supplier Qualification | 0 | Tidak ada row |
| Duplicate Facility Profile | 0 | Tidak ada row |
| Duplicate Authority Assignment | 0 | Tidak ada row |
| Missing Product Profile | 20 | FAIL coverage |
| Missing Assignment | 20 product / 504 PO line | FAIL coverage |
| Missing Supplier Qualification | 11 supplier | FAIL coverage |
| Missing Facility Profile | 2 branch | FAIL coverage |
| Missing APJ Authority | 1 pharmacist | FAIL coverage |
| Orphan Purchase Order | 0 | PASS |
| PO without item | 0 | PASS |

### 9.2 Legal Source Review

Empat link JDIH resmi direview ulang pada 28 Juli 2026:

| Master code | Official source | Official status/date | DB `effective_from` | Readiness |
| --- | --- | --- | --- | --- |
| PERMENKES_5_2023 | [JDIH Kemenkes](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2023) | Berlaku; ditetapkan 6 Jan 2023, diundangkan 17 Jan 2023 | 24 Jul 2026 | PENDING legal semantic review |
| PERMENKES_5_2026 | [JDIH Kemenkes](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2026) | Berlaku; ditetapkan 17 Apr 2026, diundangkan 4 Mei 2026 | 24 Jul 2026 | PENDING legal semantic review |
| PERBPOM_12_2025 | [JDIH BPOM](https://jdih.pom.go.id/view/slide/1656/12/2025/e04f28465975be111cfca2c01ae98ae8) | Berlaku; disahkan 23 Apr 2025, diundangkan 2 Mei 2025 | 24 Jul 2026 | PENDING legal semantic review |
| PERBPOM_5_2026 | [JDIH BPOM](https://jdih.pom.go.id/view/slide/1742/5/2026/34ce92086fac27b522596f814b3ea278) | Berlaku; disahkan 13 Mar 2026, diundangkan 6 Apr 2026 | 24 Jul 2026 | PENDING legal semantic review |
| ERP_V22_APPROVED_BASELINE | Internal ERP-V22-001/002 | Internal architecture baseline | 24 Jul 2026 | Bukan legal evidence eksternal |

Review ini memverifikasi metadata pada halaman JDIH, bukan legal opinion dan
bukan verifikasi applicability per produk/supplier/facility. Tanggal 24 Juli
2026 pada database tampak sebagai tanggal aktivasi baseline implementasi. Legal
reviewer harus memastikan field tersebut memang dimaksudkan sebagai technical
activation date atau memperbaiki semantics melalui governed master lifecycle.

### 9.3 Lifecycle Guardrail

Lifecycle yang tersedia adalah:

```text
draft -> under_review -> active -> suspended/retired
```

Tidak ada enum `unverified`. Selain itu, `RegulatoryMasterService::createDraft`
meminta `evidence_reference` untuk Product Profile, Assignment, Supplier
Qualification, Facility Profile, dan Authority Assignment.

Karena itu:

- tidak dilakukan direct insert;
- tidak dilakukan bypass service;
- tidak digunakan placeholder evidence;
- tidak ditambah status/lifecycle baru;
- `PENDING HUMAN VERIFICATION` dicatat pada evidence register dokumen ini,
  bukan sebagai master active.

## 10. Shadow Replay

Perintah:

```bash
php83 artisan regulatory:shadow-validate --no-interaction
```

Run selesai pada 28 Juli 2026 pukul 08:55 ICT:

| Metric | Nilai |
| --- | ---: |
| command status | PASS |
| authoritative | false |
| persisted comparison | false |
| processed | 502 |
| match | 0 |
| mismatch | 0 |
| blocked | 502 |
| error | 0 |
| `parity_complete` | false |
| `business_data_unchanged` | true |

Audit evidence run:

| Evidence | Nilai |
| --- | ---: |
| `regulatory.resolution.blocked` event | 502 |
| Unique PO source | 502 |
| Blocker occurrence | 504 |
| Reason code | `REG.PRODUCT.ASSIGNMENT_MISSING` |
| Comparison persisted by current run | 0 |

Jumlah blocker occurrence 504 sama dengan jumlah PO line. Pipeline memproses
seluruh PO secara deterministik dan fail-closed.

Terdapat tiga historical shadow comparison berstatus `blocked` dari run
25 Juli 2026. Ketiganya juga berhenti pada missing assignment, tidak membuat
artifact atau nomor resmi, dan tidak ditambah oleh run 005A.

## 11. Shadow Parity Result

| Chain stage | Live result | Reason |
| --- | --- | --- |
| Purchase Order snapshot | PASS | 502 source dapat dibaca |
| Regulatory resolution | BLOCKED | Assignment missing pada 504 line |
| Document package | NOT CREATED | Resolution fail-closed |
| Canonical snapshot | NOT CREATED | Package tidak tersedia |
| Document Platform draft | NOT CREATED | Tidak ada canonical document |
| Registry | NOT CREATED | Tidak ada issue candidate |
| Preview | NOT CREATED | Tidak ada platform document |
| Issue candidate | NOT CREATED | Authority/master belum verified |

`mismatch=0` tidak boleh dibaca sebagai parity PASS. Tidak ada source yang
mencapai comparison target, sehingga:

```text
Shadow Replay Pipeline = PASS
Shadow Resolution Result = BLOCKED
Shadow Parity = INCOMPLETE
parity_complete = false
```

## 12. Document Validation

### 12.1 Live Document Result

Tidak ada live regulatory document yang dihasilkan. Membuat snapshot atau
document dengan melewati missing assignment akan melanggar fail-closed,
evidence-first, dan SSOT.

| Format | Technical fixture | Live PO | Keputusan |
| --- | --- | --- | --- |
| PDF | PASS | NOT GENERATED | LIVE BLOCKED |
| Excel/XLSX | PASS | NOT GENERATED | LIVE BLOCKED |
| Print HTML | PASS | NOT GENERATED | LIVE BLOCKED |

### 12.2 Automated Evidence

Regulatory dan Document Platform focused suite:

- 53 test PASS;
- 321 assertion PASS;
- satu semantic projection dipakai PDF, XLSX, dan Print;
- tampered snapshot/document ditolak;
- multi-page content tetap konsisten;
- quantity numeric tetap utuh;
- bulk 100 document menggunakan streaming;
- coordinator 500 dan 1.000 document stabil;
- branch scope dan APJ-bound issue lulus.

PDF, XLSX, dan HTML tidak seharusnya memiliki binary checksum yang sama karena
format file berbeda. Parity yang benar adalah canonical semantic content hash,
snapshot hash, item, quantity, summary, regulatory identity, dan template pin
yang sama. Live content hash belum tersedia karena live snapshot belum dapat
dibentuk.

Approved official/distributor visual baseline juga belum tersedia, sehingga
pixel/legal acceptance tetap `PENDING HUMAN VERIFICATION`.

## 13. Live UAT

| Persona | Live account/role | Regulatory master/access | Human UAT | Status |
| --- | --- | --- | --- | --- |
| Purchasing | Role dan user tersedia | Permission live belum tersinkron; PO blocked | Belum dilaksanakan | BLOCKED |
| Warehouse | Tidak ada dedicated role/user | Mapping tidak disetujui | Belum dilaksanakan | BLOCKED |
| APJ | User apoteker tersedia | Authority/evidence dan permission belum verified | Belum dilaksanakan | BLOCKED |
| Finance | Tidak ada dedicated role/user | Mapping tidak disetujui | Belum dilaksanakan | BLOCKED |
| Supervisor | Role dan user tersedia | Permission live belum tersinkron | Belum dilaksanakan | BLOCKED |
| Owner | Role dan user tersedia | Permission live belum tersinkron | Belum dilaksanakan | BLOCKED |
| Auditor | Tidak ada dedicated role/user | Mapping tidak disetujui | Belum dilaksanakan | BLOCKED |

Automated access boundary, role, branch, lifecycle, and audit regression PASS.
Namun automated fixture bukan human acceptance. UAT live tidak dipalsukan dan
tidak dinyatakan PASS.

## 14. Human Approval Status

| Sign-off | Evidence yang harus diperiksa | Status |
| --- | --- | --- |
| APA/APJ | Product identity, category, authority, signature block, document content | PENDING HUMAN APPROVAL |
| Procurement | PO-to-package flow, supplier scope, document grouping, operational usability | PENDING HUMAN APPROVAL |
| Owner | Risk acceptance, facility identity, authorization, activation decision | PENDING HUMAN APPROVAL |
| Management | Legal/operational readiness dan controlled activation | PENDING HUMAN APPROVAL |
| PBF/Distributor | Format, content, delivery channel, acceptance without revision | PENDING HUMAN APPROVAL |

Tidak ada nama approver, timestamp, tanda tangan, acceptance note, atau artifact
yang dibuat oleh automation. GO-LIVE approval tidak diterbitkan.

Sign-off package baru lengkap setelah berisi:

- verified product evidence register;
- verified supplier/facility/APJ evidence;
- active master version dan reviewer trail;
- shadow result dengan `blocked=0`;
- PDF/XLSX/Print sample dari canonical live snapshot;
- semantic parity report;
- visual comparison terhadap baseline yang disetujui;
- UAT record per persona;
- approver identity dan signed decision.

## 15. Regression Result

| Gate | Command/scope | Hasil |
| --- | --- | --- |
| PHP runtime | `php83` | PASS, PHP 8.3.31 |
| Laravel runtime | `artisan --version` | PASS, Laravel 12.62.0 |
| Migration status | `php83 artisan migrate:status` | PASS, seluruh migration Ran |
| Regulatory/Document focused | Unit + Feature | PASS, 53 test / 321 assertion |
| Security/Audit focused | Role, branch, API, actor, audit | PASS, 40 test / 313 assertion |
| Document load | 100 streaming; coordinator 500/1.000 | PASS |
| Concurrency same document | 10/25/50/100 attempts | PASS, 1 number dan 1 registry per document |
| Concurrency distinct document | 100 attempts | PASS, 100 unique number dan registry |
| Concurrency integrity | Hash, registry, artifact, evidence, orphan | PASS, seluruh mismatch/orphan 0 |
| Concurrency cleanup | Isolated MySQL database | PASS, database dropped |
| Live shadow replay | 502 existing PO | Pipeline PASS, parity BLOCKED |
| Full PHPUnit | `php83 artisan test` | PASS, 615 test / 5.095 assertion |

Full PHPUnit duration adalah 548,94 detik. Dedicated concurrency duration adalah
172,2 detik. Tidak ada test failure.

### 15.1 Non-mutation Verification

- Business fingerprint sebelum dan sesudah shadow identik.
- `persisted=false`.
- Regulatory authoritative mode OFF.
- Document Platform authoritative mode OFF.
- Tidak ada live platform document atau artifact baru.
- Tidak ada Purchase Order baru.
- Tidak ada perubahan Inventory, Finance, Approval, API, route, atau controller.
- Shadow menambah audit/telemetry sebagai evidence yang memang diwajibkan oleh
  implementasi; histori tersebut tidak dihapus.

## 16. Known Limitation

1. Evidence produk belum tersedia untuk seluruh 20 produk.
2. Regulatory Assignment belum tersedia untuk 504 line pada 502 PO.
3. Supplier Qualification belum tersedia.
4. Facility Profile belum tersedia.
5. APJ Authority belum dapat dibuktikan.
6. Live permission regulatory belum tersinkron.
7. Live UAT dan human sign-off belum dilaksanakan.
8. Seluruh PO live lokal adalah data simulasi/validasi.
9. Approved official/distributor visual baseline belum tersedia.
10. Semantic tanggal `effective_from` legal source memerlukan review manusia.
11. Live PDF/XLSX/Print belum dapat dihasilkan tanpa melanggar fail-closed.
12. Authoritative mode tetap OFF.
13. Signature evidence teknis masih metadata-only sampai evidence manusia
    tersedia.
14. Performance production infrastructure belum diukur; hasil saat ini berasal
    dari workstation lokal dan database test terisolasi.

## 17. ADR

### ADR-ERP-V22-005A-01 - Unverified Evidence Boundary

**Context**

Requirement meminta status `UNVERIFIED` saat evidence belum tersedia. Current
master lifecycle tidak memiliki status tersebut, dan create-draft service
meminta evidence reference.

**Decision**

`PENDING HUMAN VERIFICATION` disimpan sebagai status evidence register pada
dokumen ini. Tidak dibuat row master, placeholder evidence, direct insert,
enum baru, migration baru, atau bypass lifecycle.

**Rationale**

Placeholder yang lolos validasi nonblank dapat diaktifkan kemudian sebagai
record seolah-olah verified. Itu lebih berbahaya daripada mempertahankan
coverage nol dan fail-closed.

**Consequence**

Exit gate tetap terbuka sampai evidence nyata diterima. Apabila bisnis ingin
memiliki persisted pre-evidence intake state, perubahan tersebut harus melalui
ADR terpisah, lifecycle design, migration, authorization, audit, dan regression.
Perubahan itu berada di luar scope 005A.

### ADR-ERP-V22-005A-02 - No Automatic Live RBAC Synchronization

**Context**

Source mendefinisikan 15 permission regulatory, sedangkan live database belum
memiliki permission tersebut. Menjalankan RoleSeeder akan menyinkronkan seluruh
permission untuk setiap system role.

**Decision**

PermissionSeeder/RoleSeeder tidak dijalankan otomatis selama audit 005A.

**Rationale**

Authorization scope adalah controlled production configuration. Sinkronisasi
tanpa backup, before/after diff, role owner approval, dan maintenance record
dapat mengubah akses di luar regulatory onboarding.

**Consequence**

Least-privilege live UAT tetap blocked. Sinkronisasi harus menjadi aktivitas
change-controlled setelah evidence master tersedia dan sebelum human UAT.

### ADR-ERP-V22-005A-03 - No Authoritative Activation

Authoritative mode tetap OFF. Aktivasi hanya boleh dilakukan setelah master,
parity, document validation, RBAC, UAT, dan seluruh human sign-off lengkap.

## 18. Final Recommendation

Urutan penutupan exit gate:

1. Product owner menandai fixture/simulation product dan menentukan apakah data
   tersebut dipertahankan, diarsipkan, atau dilarang untuk production use tanpa
   menghapus histori.
2. Regulatory administrator mengumpulkan evidence produk untuk seluruh product
   active, dimulai dari 14 product yang dipakai PO.
3. Procurement dan legal mengumpulkan izin/scope supplier untuk 10 supplier yang
   dipakai PO, lalu supplier lain.
4. Management mengumpulkan izin sarana untuk kedua branch.
5. APA/APJ menyerahkan evidence SIPA/SIP/STRA, appointment, branch scope,
   effective period, dan signing authority.
6. Legal reviewer mengonfirmasi applicability dan semantics effective date
   seluruh legal source.
7. Master dibuat melalui `RegulatoryMasterService`, direview actor berbeda, dan
   hanya record dengan evidence sah yang diaktifkan.
8. Backup RBAC dibuat; PermissionSeeder dan RoleSeeder dijalankan pada approved
   maintenance window; before/after permission diff disetujui owner/security.
9. Shadow replay non-authoritative dijalankan sampai `processed=502`,
   `blocked=0`, `mismatch=0`, `error=0`, dan `parity_complete=true`.
10. PDF/XLSX/Print candidate dihasilkan dari canonical live snapshot dan
    semantic parity diverifikasi.
11. Approved official/distributor baseline digunakan untuk visual review.
12. Human UAT dilaksanakan untuk Purchasing, Warehouse, APJ, Finance,
    Supervisor, Owner, dan Auditor.
13. APA/APJ, Procurement, Owner, Management, dan PBF menandatangani sign-off
    yang dapat diaudit.
14. Full regression, concurrency, backup/restore clone, dan production-like
    performance validation diulang.
15. Hanya setelah semua bukti lengkap, change authority boleh menutup Production
    Exit Gate dan mempertimbangkan authoritative activation.

## 19. Final Decision

### 19.1 Quality Gate

| Quality Gate | Hasil |
| --- | --- |
| Regulatory Product Profile selesai | NO, 0/20 |
| Regulatory Assignment selesai | NO, 0/20 |
| Supplier Qualification selesai | NO, 0/11 |
| Facility Profile selesai | NO, 0/2 |
| APJ Authority selesai | NO, 0/1 |
| `blocked=0` | NO, actual 502 |
| `mismatch=0` | YES, tetapi comparison complete 0 |
| `error=0` | YES |
| `parity_complete=true` | NO |
| PDF live | BLOCKED |
| Excel live | BLOCKED |
| Print live | BLOCKED |
| Full Regression | PASS, 615/5.095 |
| Open Critical/High/Medium technical defect | 0 |
| Human Approval | PENDING HUMAN APPROVAL |

### 19.2 Enterprise Declaration

```text
ERP-V22-005A Overall Status = HOLD

Enterprise Regulatory Master = PENDING HUMAN VERIFICATION
Live Regulatory Assignment = NOT VERIFIED
Supplier Qualification = NOT VERIFIED
Facility Profile = NOT VERIFIED
APJ Authority = NOT VERIFIED

Shadow Replay Pipeline = PASS
Shadow Replay Result = BLOCKED
Shadow Parity = INCOMPLETE

Production Exit Gate = OPEN
Production Technical Readiness = HOLD
Production Legal Readiness = PENDING HUMAN APPROVAL
GO-LIVE APPROVED = NO

Ready for ERP v2.2 Part 6
Enterprise Production Certification = NO
```

Keputusan ini tidak boleh dinaikkan menjadi PASS berdasarkan automated fixture,
nama perusahaan, seeded license number, notes "verified", atau dokumen simulasi.
Status hanya dapat berubah setelah seluruh evidence aktual, live parity,
document validation, UAT, dan human approval tersedia serta dapat diaudit.
