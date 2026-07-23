# EDD - Enterprise Design Document

Folder ini berisi Enterprise Design Document resmi.

Gunakan EDD untuk:

- Major architecture decision.
- Major database rename.
- Major model rename.
- Engine redesign.
- Breaking change.
- New enterprise module design.

Dokumen EDD tidak boleh dibuat hanya sebagai catatan kerja. Draft EDD ditempatkan di `AI_DOCUMENTATION/` sampai disetujui untuk baseline.

## Current Official EDD Index

- `EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md` - documented from current project history as latest EDD reference.
- `ERP-V21-001_ENTERPRISE_POLICY_ARCHITECTURE.md` - approved architecture-only foundation for ERP v2.1 Part 2-6.
- `ERP-V21-002_ENTERPRISE_POLICY_ENGINE_IMPLEMENTATION_DESIGN_REVIEW.md` - approved Part 2 implementation design, contract, dependency, SSOT, and staged adoption baseline.
- `ERP-V21-003_ENTERPRISE_POLICY_ENGINE_CORE_IMPLEMENTATION.md` - implemented Part 2B core, adapters, evaluators, resolver, shadow parity, validation, and ADR record.
- `ERP-V21-004_ENTERPRISE_DYNAMIC_PRICING_ENGINE.md` - implemented Part 3 policy-driven pricing, modular strategies, batch pricing, guardrails, approval, snapshots, shadow validation, and authority for new effective Sales.
- `ERP-V21-005_ENTERPRISE_BATCH_LIFECYCLE.md` - implemented Part 4 canonical batch identity, deterministic lifecycle, immutable timeline and replay, policy-backed health, risk, and cross-module traceability.
- `ERP-V21-006_ENTERPRISE_POLICY_SIMULATION.md` - implemented Part 5 read-only Digital Twin, policy what-if projection, Current vs Simulation comparison, multi-scenario ranking, advisory recommendation, and live no-mutation verification.
- `ERP-V21-006B-01_ENTERPRISE_SALES_AUDIT_COMPLETENESS.md` - implemented Enterprise Actor Context, verified live historical Sales audit reconciliation, and completed PHP 8.3 regression certification.
- `ERP-V21-007_FINAL_GREENFIELD_ENTERPRISE_SIMULATION.md` - final greenfield certification from empty database through enterprise operations, concurrency, failure injection, backup/restore, recovery, and full regression.
- `ERP-V21-008_FINAL_REAL_OPERATIONAL_USER_ACCEPTANCE_TEST.md` - final history-preserving REAL-UAT across nine pharmacy personas, weekly business operations, UX/performance remediation, integrity evidence, and PHP 8.3 full regression.
