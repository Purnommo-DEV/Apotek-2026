# PROJECT_BASELINE

Folder ini adalah official documentation dan single source of truth untuk Enterprise Pharmacy Management System.

`AI_DOCUMENTATION/` tetap dipakai sebagai working documentation untuk draft, audit, analysis, working note, dan dokumen eksperimental. Dokumen di `AI_DOCUMENTATION/` tidak otomatis menjadi baseline resmi.

## Current Baseline Snapshot

| Item | Status |
| --- | --- |
| Project Version | v1.3.3 |
| Documentation Baseline | Post Baseline Enhancement Phase 1 |
| Latest Enhancement Module | Credit Note Management & Supplier Settlement Enhancement Module 001C |
| Latest Patch | BA-PATCH-000 Interview Alignment Correction |
| Latest Value-Added Enhancement | Post Baseline Enhancement Phase 1 |
| Regression | Post Baseline Enhancement Phase 1 full regression PASS |
| UAT | Additive bug fix, UX, DMS, and export governance verified by regression |
| Documentation Sync | Post Baseline Enhancement Phase 1 SYNCHRONIZED |
| Baseline Status | v1.3.3 CLOSED |
| Last Baseline Update | 2026-07-09 |

## Struktur Folder

- `00_PROJECT_STATUS.md`: status resmi project saat ini.
- `01_PROJECT_IMPLEMENTATION_SUMMARY.md`: ringkasan implementasi yang sudah selesai dan sudah diverifikasi.
- `02_CHANGELOG.md`: histori perubahan resmi. Jangan menghapus histori.
- `03_RELEASE_NOTE.md`: catatan rilis per versi.
- `04_PROJECT_GOVERNANCE.md`: aturan lifecycle, naming, versioning, DoD, dan freeze.
- `BASELINE-001A_PROCUREMENT_MANAGEMENT.md`: closure resmi Enhancement Module 001A.
- `BASELINE-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`: closure resmi Enhancement Module 001B.
- `BASELINE-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`: closure resmi Enhancement Module 001C.
- `PROJECT_CLOSURE.md`: closure snapshot terbaru termasuk Post Baseline Enhancement Phase 1.
- `EDD/`: Enterprise Design Document resmi.
- `BA/`: Business Adjustment resmi.
- `PATCH/`: patch dan hotfix resmi.
- `UAT/`: dokumen User Acceptance Test resmi.
- `AUDIT/`: audit, RCA, dan review resmi.

## Latest Baseline Chain

| Step | Document | Status |
| --- | --- | --- |
| Foundation | `BASELINE-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md` | CLOSED |
| Business Adjustment | `BA/BA-CN-001_TO_007_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md` | IMPLEMENTED |
| Regression | `AUDIT/REG-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md` | PASS |
| UAT | `UAT/UAT-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md` | PASS |
| Baseline | `BASELINE-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md` | CLOSED |
| Patch | `PATCH/BA-PATCH-000_INTERVIEW_ALIGNMENT_CORRECTION.md` | CLOSED |
| Value Added | Supplier Account Statement | CLOSED |
| Post Baseline | BUG-001, UX-001, DMS-001, EXP-001 | CLOSED |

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
