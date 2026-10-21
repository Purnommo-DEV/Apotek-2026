# ERP v2.4 Enterprise Configuration Refinement

## 1. Executive Summary

ERP v2.4 menyempurnakan konfigurasi profil apotek dan dokumen tanpa membangun Configuration Platform baru. Implementasi memakai `SystemSetting`, `Branch`, `Pharmacist`, `DocumentSignature`, `DocumentNumberSetting`, `DocumentNumberSequence`, `DocumentNumberService`, dan Enterprise Document Platform yang sudah ada.

Hasilnya adalah satu halaman `Pengaturan Dokumen` pada menu `Pengaturan` untuk profil apotek, penomoran Surat Pesanan, tanda tangan, template, dan status stamp. Tidak ada migration, tabel, model, service engine, atau perubahan workflow baru.

## 2. Audit Reference

Implementasi ini mengikuti `ERP-V24-000_ENTERPRISE_CONFIGURATION_AUDIT.md` sebagai Single Source of Truth.

Keputusan audit yang diterapkan:

- `SystemSetting` adalah sumber konfigurasi perusahaan global dan attachment logo.
- `Branch` tetap sumber fasilitas operasional pada Purchase Order.
- `Pharmacist` dan relasi user-cabang tetap sumber APJ, SIPA, dan STRA.
- `DocumentSignature` tetap mengelola signature dan masa berlakunya.
- `DocumentNumberService` tetap menjadi satu-satunya mekanisme penomoran.
- Template Resolver, Registry, dan Document Platform tidak diubah.
- Stamp tidak diimplementasikan karena belum ada kebutuhan legal atau persetujuan bisnis yang eksplisit.

## 3. Architecture Before

Sebelum refinement, profil perusahaan tersebar pada pengaturan sistem umum, data fasilitas berada pada Branch, APJ berada pada Master Apoteker, dan pengaturan nomor Surat Pesanan belum memiliki UI khusus. Document Platform sudah memiliki registry, template pin, snapshot, dan adapter penomoran, tetapi pengguna belum dapat mengelola konfigurasi surat operasional dari satu halaman.

## 4. Architecture After

`Pengaturan > Pengaturan Dokumen` menjadi pusat pengalaman konfigurasi, bukan platform baru.

```mermaid
flowchart LR
    S[SystemSetting] --> C[Pengaturan Dokumen]
    B[Branch pada PO] --> D[Operational PO Adapter]
    P[Pharmacist + cabang] --> D
    DS[DocumentSignature] --> D
    C --> N[DocumentNumberService]
    C --> D
    D --> SNAP[Canonical snapshot]
    SNAP --> DP[Enterprise Document Platform]
    DP --> TR[Template Resolver]
    DP --> R[Registry dan artifact]
```

Profil global disalin ke snapshot saat Surat Pesanan baru disiapkan. Data Branch tetap diprioritaskan untuk alamat, kota, dan telepon fasilitas pada PO; profil apotek global dipakai sebagai fallback bila data fasilitas belum tersedia. Dengan demikian scope cabang tidak berubah dan dokumen lama tidak berubah.

## 5. Reused Components

| Komponen existing | Pemakaian pada v2.4 |
| --- | --- |
| `SystemSetting` dan `SystemSettingService` | Profil apotek, header surat, SIA, gelar/jabatan APJ, serta attachment logo. |
| `AttachmentLifecycleService` | Upload logo tetap mengikuti lifecycle storage existing. |
| `Branch` | Sumber fasilitas operasional pada Purchase Order. |
| `Pharmacist` | Sumber nama APJ, SIPA, STRA, dan scope cabang. |
| `DocumentSignature` | Sumber signature PNG aktif dan masa berlakunya. |
| `DocumentNumberSetting` dan `DocumentNumberSequence` | Penyimpanan konfigurasi dan counter per jenis surat. |
| `DocumentNumberService` | Preview, alokasi, locking, retry, dan validasi sequence. |
| Enterprise Document Platform | Snapshot, template pin, preview, PDF, Excel, print, dan registry. |

## 6. Refined Components

- `SystemSettingService` mendapat definisi setting tambahan tanpa tabel baru: kelurahan, kecamatan, SIA, header surat, gelar APJ, dan jabatan APJ.
- `UpdateSystemSettingRequest` mendukung validasi payload parsial untuk profil apotek dan penomoran dokumen, tanpa mengubah validasi pengaturan sistem lama.
- `DocumentNumberService` mendukung format deklaratif pada `prefix` setting yang sudah ada untuk token `{seq}`, `{year}`, `{month}`, `{month_roman}`, dan `{date}`.
- `SystemSettingController` mendapat endpoint web additive untuk halaman konfigurasi, update profil, dan update penomoran. Tidak ada API existing yang berubah.
- `OperationalPurchaseOrderDocumentAdapter` memasukkan profil konfigurasi dan hash logo ke snapshot dokumen baru.
- `AtlasFarmaOfficialTemplatePresenter` membaca header, gelar/jabatan APJ, dan logo dari snapshot konfigurasi; resource logo legacy hanya dipertahankan sebagai fallback untuk dokumen lama atau konfigurasi yang belum memiliki logo.
- `DocumentPlatformBatchService` melepas referensi hasil render setiap iterasi batch. Perbaikan lifecycle ini menjaga bulk PDF, Excel, dan print tetap stabil tanpa mengubah output, resolver, registry, atau workflow.

## 7. Company Profile

Tab `Profil Apotek` mengelola nama perusahaan dan apotek, logo, header surat, alamat, kelurahan, kecamatan, kota, provinsi, kode pos, telepon, email, website, SIA, gelar APJ, dan jabatan APJ melalui `SystemSetting` yang sudah ada.

Nama APJ, SIPA, dan STRA tetap hanya-baca dari Master Apoteker aktif yang terhubung ke cabang Purchase Order. Keputusan ini mencegah penambahan pilihan APJ global yang akan bertentangan dengan scope cabang existing.

Signature PNG tidak diduplikasi ke profil. Tab `Tanda Tangan` menampilkan sumber `DocumentSignature` existing dan menyediakan navigasi ke master existing. Signature yang dipakai pada Surat Pesanan disalin ke snapshot saat dokumen dibentuk.

## 8. Document Configuration

Halaman `Pengaturan Dokumen` memiliki tab:

1. Profil Apotek
2. Penomoran Dokumen
3. Tanda Tangan
4. Template Dokumen
5. Stamp

Tab Template hanya membaca template Surat Pesanan yang sudah di-resolve oleh Document Platform dan menyediakan tautan ke manajemen template existing. Template Resolver dan Registry tidak diubah.

Tab Stamp menampilkan status tidak diaktifkan. Tidak ada storage, model, migration, atau alur stamp baru sampai terdapat keputusan legal dan bisnis yang terdokumentasi.

## 9. Document Numbering

Empat counter menggunakan tipe `DocumentNumberService` yang sudah terpisah:

| Jenis surat | Number type existing | Format default |
| --- | --- | --- |
| Obat Reguler | `regulatory.regular-drug-order` | `{seq}/SP/REGULER/{month_roman}/{year}` |
| Obat Tertentu / Prekursor | `regulatory.precursor-order` | `{seq}/SP/PREKURSOR/{month_roman}/{year}` |
| Alkes | `regulatory.medical-device-order` | `{seq}/SP/ALKES/{month_roman}/{year}` |
| BMHP | `regulatory.bmhp-order` | `{seq}/SP/BMHP/{month_roman}/{year}` |

UI menampilkan format, nomor terakhir, dan preview nomor berikutnya secara realtime. Pengguna dapat menetapkan Nomor Terakhir ketika migrasi dari sistem lama. Server menolak nilai yang lebih kecil dari sequence aktif atau nomor yang telah diterbitkan, serta menolak preview yang sudah ada pada registry dokumen. Counter tidak memakai global sequence.

Contoh pada 8 Agustus 2026 dengan Nomor Terakhir `10` adalah `11/SP/REGULER/VIII/2026`.

## 10. UX Improvement

- Konfigurasi dokumen dikumpulkan ke satu menu yang tepat di bawah `Pengaturan`, bukan menu Master baru.
- Helper text menjelaskan sumber data per cabang, snapshot, token format, migrasi nomor lama, dan status stamp.
- Preview nomor berjalan di browser untuk umpan balik cepat serta divalidasi ulang di server.
- Tanda tangan dan template tidak diduplikasi; UI mengarahkan pengguna ke master yang sudah ada.
- Pesan validasi mencegah nomor mundur dan preview nomor duplikat sebelum konfigurasi tersimpan.

## 11. Regression

Regresi terfokus yang telah dijalankan:

| Perintah | Hasil |
| --- | --- |
| `php artisan test tests/Feature/SystemSettingTest.php` | PASS, 10 test, 67 assertion. |
| `php artisan test tests/Feature/OperationalPurchaseOrderDocumentRoutingTest.php` | PASS, 6 test, 172 assertion. |
| `php artisan test tests/Feature/DocumentPlatformTest.php` | PASS, 16 test, 114 assertion; mencakup batch 100, 500, dan 1.000 dokumen. |
| `php artisan test tests/Feature/FinancialRecordingTest.php tests/Feature/ImportExportTest.php` | PASS, 19 test, 155 assertion. |
| `php artisan test` | PASS, 646 test, 5.516 assertion, 333,62 detik. |
| PHP lint pada service, controller, request, adapter, presenter, dan route | PASS. |
| `php artisan route:list --name=settings` | PASS; route baru terdaftar. |
| `git diff --check` pada perubahan v2.4 | PASS. |

## 12. Evidence

- Halaman konfigurasi dapat diakses super-admin melalui `settings.documents.index`.
- Update profil menerima payload parsial dan menyimpan field baru di `system_settings` tanpa mengubah konfigurasi lain.
- Konfigurasi nomor Reguler dengan Nomor Terakhir `10` menghasilkan preview `11/SP/REGULER/VIII/2026`.
- Sequence Reguler dan Prekursor dibuktikan terpisah melalui regression test.
- Penurunan Nomor Terakhir setelah alokasi nomor ditolak dengan validasi `last_number`.
- Header, logo, serta konfigurasi APJ disalin ke `document_payload.company_profile`; perubahan berikutnya membuat snapshot baru tanpa mengubah snapshot lama.
- Full suite awal menemukan akumulasi referensi renderer pada batch besar. Lifecycle batch diperbaiki secara additive, lalu full suite dan seluruh batch 100, 500, serta 1.000 dokumen lulus.

## 13. ADR

| ADR | Keputusan | Alasan |
| --- | --- | --- |
| ADR-V24-001 | Reuse `SystemSetting` untuk profil global. | Model, UI dasar, audit, dan attachment lifecycle sudah tersedia. |
| ADR-V24-002 | Reuse `DocumentNumberService` dengan token format pada `prefix` existing. | Tidak diperlukan tabel atau Numbering Engine baru; locking dan sequence existing tetap dipakai. |
| ADR-V24-003 | Pertahankan Branch sebagai sumber fasilitas PO dan Pharmacist sebagai sumber APJ. | Menjaga scope cabang, SIPA, STRA, dan workflow existing. |
| ADR-V24-004 | Snapshot profil pada adapter PO operasional. | Dokumen baru deterministik; dokumen lama tetap immutable. |
| ADR-V24-005 | Stamp tidak diimplementasikan. | Audit tidak menemukan kebutuhan/approval legal maupun fondasi data stamp yang dapat dipakai tanpa desain baru. |
| ADR-V24-006 | Lepaskan referensi render setelah setiap dokumen batch. | Menjaga stabilitas memory batch existing tanpa mengubah hasil artifact atau kontrak Document Platform. |

## 14. Final Decision

Enterprise Configuration = REFINED

Company Profile = REUSED

Document Configuration = REFINED

Document Numbering = REUSED

Enterprise Document Platform = REUSED

Enterprise Configuration Architecture = SIMPLIFIED

Backward Compatibility = VERIFIED

ERP v2.4 Configuration Refinement = COMPLETE
