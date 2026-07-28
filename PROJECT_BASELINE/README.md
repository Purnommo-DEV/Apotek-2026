# PROJECT_BASELINE

Folder ini adalah official documentation dan single source of truth untuk Enterprise Pharmacy Management System.

`AI_DOCUMENTATION/` tetap dipakai sebagai working documentation untuk draft, audit, analysis, working note, dan dokumen eksperimental. Dokumen di `AI_DOCUMENTATION/` tidak otomatis menjadi baseline resmi.

## Current Baseline Snapshot

| Item | Status |
| --- | --- |
| Project Version | Enterprise ERP v2.2 RC1 (`2.2.0-rc.1`) |
| Documentation Baseline | ERP-V22-RC1 Enterprise Release Candidate |
| Latest Enhancement Module | Enterprise Regulatory Engine and Document Platform |
| Latest Patch | RC1 release verification and repository hygiene |
| Latest Value-Added Enhancement | ERP-V22 Part 3-4 Regulatory and Document Platform |
| Regression | 619 tests / 5,108 assertions / PASS |
| UAT | ERP-V21-008 PASS; ERP-V22-005B sandbox PASS; production legal UAT pending |
| Documentation Sync | ERP-V22-RC1 COMPLETE |
| Baseline Status | RC1 APPROVED / DEPLOYMENT READY / GO-LIVE NOT APPROVED |
| Last Baseline Update | 2026-07-28 |

Historical sections below retain their original decisions and do not override
the current snapshot above.

## Struktur Folder

- UAT/ERP-CON-001_CONCURRENCY_RACE_CONDITION_TRANSACTION_CONSISTENCY_CERTIFICATION.md:
  150 parallel request attempts, concurrency/race matrix, 12-bug register, RCA,
  transaction consistency, regression impact, dan final FAIL / GO-LIVE HOLD.
- UAT/ERP-OPS-TEST-001_FULL_OPERATIONAL_FLOW_VALIDATION.md: 268 operational
  scenarios, 55 consistency checks, Bug Register, Risk Register, RCA, performance,
  production readiness, dan final PASS recommendation.
- UAT/ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md: final recertification,
  score 97/100, baseline approval, accepted deviations, dan deployment gate.
- PATCH/ERP-SEC-001_ENTERPRISE_ERP_SECURITY_HARDENING.md: master closure CERT-SEC-001,
  CERT-SEC-002, exploratory findings, regression, dan final remediation decision.
- SECURITY/ERP-SEC-001_SECURITY_REGISTER.md: finding register, root cause, controls,
  exploratory review, dan audit evidence.
- SECURITY/ERP-SEC-001_RISK_REGISTER.md: residual risk, deployment controls, owner,
  dan production gate.
- SECURITY/ERP-SEC-001_ARCHITECTURE_DECISION.md: ADR layered zero trust
  authorization dan ownership patterns.
- SECURITY/ERP-SEC-001_SECURITY_MATRIX.md: authentication, authorization, branch
  isolation, API, PII, dan IDOR matrix.
- SECURITY/: register, risk, architecture decision, dan security matrix resmi.
- BA/BA-SUP-001_SUPPLIER_360_PERFORMANCE_RELATIONSHIP_MANAGEMENT.md: BA resmi Supplier 360.
- PATCH/CN-PATCH-001_CREDIT_NOTE_REGISTRATION_UX_AUTOFILL.md: closure dan verification note untuk CN-PATCH-001.
- `UX-PATCH-002_ENTERPRISE_UI_MODERNIZATION_OPERATIONAL_BUG_FIX.md`: closure dan verification note untuk UX-PATCH-002.
- `UX-PATCH-003_ENTERPRISE_GUIDED_USER_EXPERIENCE_SMART_NOTIFICATION_FINAL_BUG_HUNTING.md`: closure guided UX, smart notification, dan final bug hunting.
- `PATCH/POS-PATCH-001_ENTERPRISE_POINT_OF_SALE_WORKSPACE_REDESIGN.md`: closure redesign workspace POS dan bukti presentation-only.
- `PATCH/POS-PATCH-001A_LAYOUT_OVERRIDE_ENTERPRISE_PHARMACY_POS_WORKSPACE_REDESIGN.md`: override layout Opsi F dengan Product/Cart, Checkout full-width, dan bottom history panel.
- `PATCH/POS-PATCH-001B_BALANCED_ENTERPRISE_WORKSPACE_LAYOUT_OVERRIDE.md`: grid seimbang 4:8 untuk Product/Cart dan Payment/History.
- `PATCH/POS-PATCH-001C_ENTERPRISE_WORKSPACE_FINAL_LAYOUT_OVERRIDE.md`: final layout Product 30/Cart 70 dan Payment 25/Summary 25/History 50.
- `PATCH/POS-PATCH-001D_NEXT_GENERATION_PHARMACY_POS_WORKSPACE_V2.md`: closure workspace POS generasi 2.0 dengan tujuh area operasional dan bukti responsive browser.
- `PATCH/POS-PATCH-001E_ENTERPRISE_POS_MODE_FINAL_EDITION.md`: closure Enterprise POS Mode dengan sidebar ringkas, grid 60:40, sticky action bar, dan drawer riwayat.
- `PATCH/EXPORT-PATCH-001_ENTERPRISE_EXPORT_STABILIZATION.md`: stabilisasi XLSX/PDF berbasis PhpSpreadsheet, large dataset guard, dan bukti PDF nonblank.
- `PATCH/PI-PATCH-001_SUPPLIER_INVOICE_UX_OPERATIONAL_INFORMATION_REFINEMENT.md`: summary, health, progress, smart validation, dan navigasi dokumen terkait Invoice Supplier.
- `SNAPSHOTS/POS-PATCH-001_PRE_IMPLEMENTATION_2026-07-12.zip`: rollback snapshot Blade, JavaScript, dan CSS sebelum redesign POS.
- `SNAPSHOTS/POS-PATCH-001A_PRE_OVERRIDE_2026-07-12.zip`: rollback snapshot khusus sebelum layout override POS-PATCH-001A.
- `SNAPSHOTS/POS-PATCH-001B_PRE_BALANCED_OVERRIDE_2026-07-12.zip`: rollback snapshot sebelum Balanced Enterprise Workspace.
- `SNAPSHOTS/POS-PATCH-001C_PRE_FINAL_OVERRIDE_2026-07-12.zip`: rollback snapshot sebelum final Enterprise Workspace.
- `SNAPSHOTS/POS-PATCH-001D_PRE_V2_REDESIGN_2026-07-12.zip`: rollback snapshot v1.3.24 sebelum redesign workspace POS generasi 2.0.
- `SNAPSHOTS/POS-PATCH-001E_PRE_FINAL_EDITION_2026-07-12.zip`: rollback snapshot v1.3.25 sebelum Enterprise POS Mode Final Edition.
- `PATCH/PR-PATCH-001_ENTERPRISE_HARDENING_GO_LIVE_PREPARATION.md`: hardening, regression, dan checklist resmi sebelum aktivasi traffic produksi.
- `PATCH/ERP-PATCH-001_FINAL_CERTIFICATION_BLOCKER_RESOLUTION.md`: closure role Purchasing, exact permission matrix, keputusan master data, regression, dan pre-certification status.
- `PATCH/ERP-PATCH-002_ENTERPRISE_ERP_BUSINESS_QUALITY_CLOSURE.md`: closure 3 Critical dan 3 High, root cause, regression, integrity, AAD large PDF, dan production-readiness decision.
- `UAT/ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md`: historical pre-remediation score, security findings, risk register, dan superseded GO-LIVE HOLD decision.

- `00_PROJECT_STATUS.md`: status resmi project saat ini.
- `01_PROJECT_IMPLEMENTATION_SUMMARY.md`: ringkasan implementasi yang sudah selesai dan sudah diverifikasi.
- `02_CHANGELOG.md`: histori perubahan resmi. Jangan menghapus histori.
- `03_RELEASE_NOTE.md`: catatan rilis per versi.
- `UX-PATCH-001_ENTERPRISE_USER_EXPERIENCE_MODERN_UI_GUIDED_INTERFACE.md`: closure dan verification note untuk UX-PATCH-001.
- `04_PROJECT_GOVERNANCE.md`: aturan lifecycle, naming, versioning, DoD, dan freeze.
- `BASELINE-001A_PROCUREMENT_MANAGEMENT.md`: closure resmi Enhancement Module 001A.
- `BASELINE-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`: closure resmi Enhancement Module 001B.
- `BASELINE-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`: closure resmi Enhancement Module 001C.
- `BA/BA-PR-001_GOODS_RECEIVING_EXCEPTION_OVER_UNDER_DELIVERY.md`: BA resmi Goods Receiving Exception & Delivery Reconciliation.
- `BA/BA-PI-001_ENTERPRISE_SUPPLIER_INVOICE_MANAGEMENT.md`: BA resmi registrasi, matching, dokumen, dan monitoring Supplier Invoice.
- `BA/BA-PI-002_ENTERPRISE_SUPPLIER_PAYMENT_SETTLEMENT_MANAGEMENT.md`: BA resmi registrasi, verifikasi, settlement, dokumen, dan monitoring Pembayaran Supplier.
- `BA/BA-PROC-001_ENTERPRISE_PROCUREMENT_COMMAND_CENTER.md`: BA resmi executive dashboard dan business intelligence procurement readonly.
- `PROJECT_CLOSURE.md`: closure snapshot terbaru termasuk Post Baseline Enhancement Phase 1.
- `EDD/`: Enterprise Design Document resmi.
- `RELEASE/ERP-V22-RC1/`: manifest, build checksum, deployment, environment,
  rollback, and final release checklist untuk tag `v2.2.0-rc.1`.
- `BA/`: Business Adjustment resmi.
- `PATCH/`: patch dan hotfix resmi.
- `UAT/`: dokumen User Acceptance Test resmi.
- `UAT/ERP-BS-001_ENTERPRISE_ERP_BUSINESS_SIMULATION.md`: register 252 skenario operasional, executable evidence, Bug Register, RCA, dan version 1.1 PASS decision.
- `UAT/ERP-E2E-001_ENTERPRISE_ERP_MASTER_CERTIFICATION.md`: master checklist A-Y, regression, integrity, performance, security, browser, production, risk, dan go-live decision ERP.
- `UAT/PROC-UAT-001_ENTERPRISE_PROCUREMENT_FINAL_UAT.md`: final UAT, defect register, performance/security review, dan go-live gate Enterprise Procurement.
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
| Domain 002 | `BA/BA-CR-001_CUSTOMER_RETURN_ELIGIBILITY_SAME_DAY_POLICY.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-002_EXCHANGE_SETTLEMENT_DIFFERENCE_HANDLING.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-003_CUSTOMER_RETURN_APPROVAL_WORKFLOW.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-004_CUSTOMER_RETURN_INSPECTION_STOCK_DISPOSITION.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-005_CUSTOMER_RETURN_DOCUMENT_SIGNATURE.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-006_CUSTOMER_RETURN_GOVERNANCE_LIFECYCLE_VALIDATION.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-007_CUSTOMER_RETURN_REPORTING_NET_SALES_IMPACT.md` | IMPLEMENTED |
| Domain 002 Patch | `BA/BA-CR-PATCH-001_CUSTOMER_RETURN_OPERATIONAL_KPI_AGING.md` | IMPLEMENTED |
| Domain 002 | `BA/BA-CR-008_CUSTOMER_RETURN_DASHBOARD_BUSINESS_INTELLIGENCE.md` | IMPLEMENTED |
| UX Patch | `UX-PATCH-001_ENTERPRISE_USER_EXPERIENCE_MODERN_UI_GUIDED_INTERFACE.md` | IMPLEMENTED / PASS |
| UX Patch | `UX-PATCH-002_ENTERPRISE_UI_MODERNIZATION_OPERATIONAL_BUG_FIX.md` | IMPLEMENTED / PASS |
| Production Readiness | `PATCH/PR-PATCH-001_ENTERPRISE_HARDENING_GO_LIVE_PREPARATION.md` | PASS / FINAL UAT READY |
| Procurement BA | `BA/BA-PR-001_GOODS_RECEIVING_EXCEPTION_OVER_UNDER_DELIVERY.md` | IMPLEMENTED / PASS |
| Procurement BA | `BA/BA-PI-001_ENTERPRISE_SUPPLIER_INVOICE_MANAGEMENT.md` | IMPLEMENTED / PASS |
| Procurement BA | `BA/BA-PI-002_ENTERPRISE_SUPPLIER_PAYMENT_SETTLEMENT_MANAGEMENT.md` | IMPLEMENTED / PASS |
| Procurement BI | `BA/BA-PROC-001_ENTERPRISE_PROCUREMENT_COMMAND_CENTER.md` | IMPLEMENTED / PASS |
| Master Certification | `UAT/ERP-E2E-001_ENTERPRISE_ERP_MASTER_CERTIFICATION.md` | STRICT FAIL / NO-GO |
| Pre-Certification Patch | `PATCH/ERP-PATCH-001_FINAL_CERTIFICATION_BLOCKER_RESOLUTION.md` | PASS / READY FOR ERP-CERT-001 |
| Business Quality Patch | `PATCH/ERP-PATCH-002_ENTERPRISE_ERP_BUSINESS_QUALITY_CLOSURE.md` | PASS / CLOSED |
| Business Simulation | `UAT/ERP-BS-001_ENTERPRISE_ERP_BUSINESS_SIMULATION.md` | V1.1 PASS / READY FOR ERP-CERT-001 |
| Final Production Certification | `UAT/ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md` | GO-LIVE HOLD |
| Final Executive Recertification | `UAT/ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md` | GO-LIVE READY WITH ACCEPTED DEVIATION / BASELINE APPROVED |
| Operational Rehearsal | `UAT/ERP-OPS-TEST-001_FULL_OPERATIONAL_FLOW_VALIDATION.md` | PASS / CONTROLLED DEPLOYMENT READY |
| Concurrency Certification | `UAT/ERP-CON-001_CONCURRENCY_RACE_CONDITION_TRANSACTION_CONSISTENCY_CERTIFICATION.md` | **FAIL / GO-LIVE HOLD** |
| ERP v2.1 Enterprise Platform | `EDD/ERP-V21-008_FINAL_REAL_OPERATIONAL_USER_ACCEPTANCE_TEST.md` | PASS |
| ERP v2.2 Regulatory Validation | `EDD/ERP-V22-005B_ENTERPRISE_REGULATORY_SANDBOX_DATASET_AND_FULL_LIVE_SIMULATION.md` | TECHNICAL PASS / LEGAL PENDING |
| Production Certification | `EDD/ERP-V22-006_ENTERPRISE_PRODUCTION_CERTIFICATION.md` | CONDITIONAL GO |
| Release Candidate | `EDD/ERP-V22-RC1_ENTERPRISE_RELEASE_CANDIDATE.md` | RC1 APPROVED / GO-LIVE NO |

## Current Security Chain

| Step | Document | Status |
| --- | --- | --- |
| Source Certification | UAT/ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md | GO-LIVE HOLD |
| Security Remediation | PATCH/ERP-SEC-001_ENTERPRISE_ERP_SECURITY_HARDENING.md | PASS / READY FOR RECERTIFICATION |
| Security Register | SECURITY/ERP-SEC-001_SECURITY_REGISTER.md | CRITICAL 0 / HIGH 0 OPEN |
| Architecture Decision | SECURITY/ERP-SEC-001_ARCHITECTURE_DECISION.md | ACCEPTED |
| Formal Recertification | UAT/ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md | PASS / 97 OF 100 |
| Production Baseline | Enterprise ERP v2.0.0 | APPROVED ARTIFACT / TRAFFIC HOLD PER ERP-CON-001 |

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
