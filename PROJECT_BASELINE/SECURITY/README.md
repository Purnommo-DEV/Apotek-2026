# SECURITY

Folder ini berisi register, keputusan arsitektur, risk assessment, dan matriks
security resmi untuk Enterprise Pharmacy Management System.

## Current Security Baseline

| Item | Status |
| --- | --- |
| Latest Remediation | ERP-SEC-001 |
| Date | 2026-07-14 |
| Critical Open | 0 |
| High Open | 0 |
| Full Regression | 408 tests / 3116 assertions / PASS |
| Patch Decision | PASS |
| Production Decision | ERP-CERT-001 V2 PASS / Production Baseline Approved |

## Documents

- ERP-SEC-001_SECURITY_REGISTER.md: seluruh finding, root cause, control, evidence,
  exploratory review, dan closure.
- ERP-SEC-001_RISK_REGISTER.md: inherent/residual risk, deployment control, owner,
  dan production gate.
- ERP-SEC-001_ARCHITECTURE_DECISION.md: ADR layered zero trust authorization,
  ownership pattern, API lifecycle, private file, dan alternative rejected.
- ERP-SEC-001_SECURITY_MATRIX.md: authorization, authentication, branch isolation,
  resource ownership, API, PII, IDOR, dan regression matrix.
- ../PATCH/ERP-SEC-001_ENTERPRISE_ERP_SECURITY_HARDENING.md: master patch closure
  dan final recommendation.
- ../UAT/ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md: formal verification,
  security closure, dan production approval.

## Governance

Security remediation PASS berarti source dalam scope audit tidak memiliki open
Critical/High finding dan siap direcertifikasi. Status ini tidak menggantikan formal
production certification, infrastructure validation, secret governance, atau
independent penetration assurance.

ERP-CERT-001 V2 telah menyelesaikan formal recertification dengan score 97/100 dan
keputusan GO-LIVE READY WITH ACCEPTED DEVIATION. Target environment tetap wajib
menyelesaikan post-deployment validation.
