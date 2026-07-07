# PROJECT_BASELINE

Folder ini adalah official documentation dan single source of truth untuk Enterprise Pharmacy Management System.

`AI_DOCUMENTATION/` tetap dipakai sebagai working documentation untuk draft, audit, analysis, working note, dan dokumen eksperimental. Dokumen di `AI_DOCUMENTATION/` tidak otomatis menjadi baseline resmi.

## Struktur Folder

- `00_PROJECT_STATUS.md`: status resmi project saat ini.
- `01_PROJECT_IMPLEMENTATION_SUMMARY.md`: ringkasan implementasi yang sudah selesai dan sudah diverifikasi.
- `02_CHANGELOG.md`: histori perubahan resmi. Jangan menghapus histori.
- `03_RELEASE_NOTE.md`: catatan rilis per versi.
- `04_PROJECT_GOVERNANCE.md`: aturan lifecycle, naming, versioning, DoD, dan freeze.
- `EDD/`: Enterprise Design Document resmi.
- `BA/`: Business Adjustment resmi.
- `PATCH/`: patch dan hotfix resmi.
- `UAT/`: dokumen User Acceptance Test resmi.
- `AUDIT/`: audit, RCA, dan review resmi.

## Development Lifecycle

Setiap perubahan baru wajib mengikuti alur berikut:

1. Interview User.
2. Business Analysis.
3. Business Adjustment.
4. Business Review.
5. Implementation.
6. Regression Test.
7. User Acceptance Test.
8. Documentation Synchronization.
9. Project Baseline Update.
10. Freeze.

Tidak diperbolehkan langsung melakukan coding untuk feature atau perubahan business rule baru tanpa Business Adjustment yang disetujui.

## Cara Memperbarui PROJECT_BASELINE

`PROJECT_BASELINE/` hanya boleh diperbarui apabila:

- Business Analysis selesai.
- Business Adjustment selesai dan disetujui.
- Implementasi selesai.
- Regression Test PASS.
- UAT PASS.
- Dokumentasi sudah disinkronkan dengan source code.

Jika salah satu syarat belum terpenuhi, dokumen tetap berada di `AI_DOCUMENTATION/`.

## Freeze Policy

Setelah versi dinyatakan freeze, dokumen baseline pada versi tersebut tidak boleh diubah untuk kebutuhan baru. Kebutuhan baru wajib dibuat sebagai BA, PATCH, atau EDD baru sesuai jenis perubahan.

