# UAT - User Acceptance Test

Folder ini berisi dokumen User Acceptance Test resmi.

UAT wajib dilakukan setelah regression PASS.

## Required UAT Content

- Scenario ID.
- Scenario name.
- User role.
- Precondition.
- Steps.
- Expected result.
- Actual result.
- Evidence.
- Decision.
- Status: PASS, WARNING, or FAIL.

## Current Official UAT Index

- `ERP-REC-001_ENTERPRISE_ERP_FAILURE_RECOVERY_RECERTIFICATION_V2.md`
  - active recovery decision: FAIL / GO-LIVE HOLD; one High cross-resource snapshot
    finding reproduced as both orphan file and broken attachment during MySQL restore.
  - remediation `../PATCH/ERP-RI-PATCH-002_ENTERPRISE_ERP_RECOVERY_POINT_CONSISTENCY.md`
    is CLOSED / PASS; historical V2 decision remains unchanged pending the formal
    ERP-REC-001 recertification rerun.
- `ERP-REC-001_ENTERPRISE_ERP_FAILURE_RECOVERY_CERTIFICATION.md`
  - historical version 1.0 recovery decision: FAIL / GO-LIVE HOLD; superseded for
    current evidence by ERP-REC-001 recertification version 2.0.
- `ERP-CON-001_CONCURRENCY_RACE_CONDITION_TRANSACTION_CONSISTENCY_CERTIFICATION.md`
  - active latest safety decision: FAIL / GO-LIVE HOLD; 150 parallel attempts,
  Critical 0, High 11, Medium 1, and concurrency remediation required.
- `ERP-OPS-TEST-001_FULL_OPERATIONAL_FLOW_VALIDATION.md` - active operational
  rehearsal evidence: 268/268 scenarios PASS and 55/55 consistency checks;
  controlled deployment recommendation superseded by ERP-CON-001 traffic hold.
- `ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md` - active final decision: 97/100, GO-LIVE READY WITH ACCEPTED DEVIATION, Enterprise ERP v2.0.0 Production Baseline Approved.
- `ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md` - historical GO-LIVE HOLD certification; superseded by ERP-CERT-001 V2 after both security findings were closed.
- `ERP-BS-001_ENTERPRISE_ERP_BUSINESS_SIMULATION.md` - version 1.1 post ERP-PATCH-002 PASS; 252 scenarios, 0 Critical/High open, ready for ERP-CERT-001.
- `ERP-E2E-001_ENTERPRISE_ERP_MASTER_CERTIFICATION.md` - historical strict FAIL; master-data dan RBAC blockers resolved by ERP-PATCH-001, remaining gates diteruskan ke ERP-CERT-001.
- `PROC-UAT-001_ENTERPRISE_PROCUREMENT_FINAL_UAT.md` - application PASS, strict quality gate FAIL, go-live HOLD pending external/RBAC gates.
- `UAT-001A_PROCUREMENT_MANAGEMENT.md`
- `UAT-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`
- `UAT-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`
- `UAT-CORE-001_CORE_BUSINESS_FLOW.md`
- `UAT-BA-PU-006_SUPPLIER_RETURN_MANAGEMENT.md`
