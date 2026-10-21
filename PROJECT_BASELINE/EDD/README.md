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
- `ERP-V22-001_ENTERPRISE_REGULATORY_REQUIREMENT_ANALYSIS.md` - approved documentation-only regulatory requirement, classification, resolver, traceability, scalability, ADR, risk, and Part 2-6 architecture baseline for Indonesian pharmacy procurement documents.
- `ERP-V22-002_ENTERPRISE_REGULATORY_ARCHITECTURE.md` - approved documentation-only shared Regulatory Engine architecture covering canonical source contracts, resolver, document packages, immutable regulatory snapshots, renderer/template/registry ports, cross-module reuse, compatibility, security, observability, performance, ADR, and Part 3-6 roadmap.
- `ADR-ERP-V22-003-01_PART3_SCOPE_CONSOLIDATION.md` - accepted ADR recording the consolidated Part 3 delivery scope and the intentional non-authoritative boundary before the Document Platform.
- `ERP-V22-003_ENTERPRISE_REGULATORY_ENGINE_IMPLEMENTATION.md` - implemented Part 3 Regulatory Master, declarative resolver, package/snapshot planning, compatibility adapters, shadow validation, evidence, regression, and activation prerequisites.
- `ADR-ERP-V22-004-01_PART4_DOCUMENT_PLATFORM_SCOPE.md` - accepted ADR recording the Part 4 Document Platform scope and authoritative activation boundary.
- `ERP-V22-004_ENTERPRISE_DOCUMENT_PLATFORM.md` - implemented Part 4 versioned templates, deterministic resolver, PDF/XLSX/print renderers, preview-to-archive lifecycle, registry/evidence, bulk generation, security, observability, and live fail-closed validation.
- `ERP-V22-005_ENTERPRISE_REGULATORY_VALIDATION.md` - final Part 5 technical validation, defect remediation, live shadow evidence, recovery/concurrency/performance results, and HOLD decision pending verified live master, parity, legal acceptance, and human UAT.
- `ERP-V22-005A_ENTERPRISE_REGULATORY_MASTER_ONBOARDING_AND_LIVE_ACTIVATION_READINESS.md` - evidence-first live master audit, onboarding register, shadow replay, RBAC/UAT readiness, regression evidence, and HOLD decision without fabricated regulatory data or human approval.
- `ERP-V22-005B_ENTERPRISE_REGULATORY_SANDBOX_DATASET_AND_FULL_LIVE_SIMULATION.md` - isolated dummy master onboarding, 1,000-PO shadow parity, full PDF/XLSX/print lifecycle, stress, concurrency, negative, integrity, and regression validation with production legal readiness explicitly pending real evidence.
- `ERP-V22-006_ENTERPRISE_PRODUCTION_CERTIFICATION.md` - independent whole-ERP audit covering architecture, source, security, finance, inventory, regulatory, document, performance, recovery, observability, operations, documentation, release readiness, scorecard, defects, regression, and the evidence-bound Conditional Go decision.
- `ERP-V22-RC1_ENTERPRISE_RELEASE_CANDIDATE.md` - immutable v2.2.0-rc.1 release preparation, repository hygiene, dependency/build freeze, security and regression evidence, deployment/rollback package, scorecard, limitations, ADR, RC approval, and explicit GO-LIVE prohibition.
- `ERP-V22-008_FINAL_ENTERPRISE_GREENFIELD_FULL_OPERATIONAL_SIMULATION.md` - persistent empty-database operational simulation, human-behavior and UX audit, concurrency, integrity, backup evidence, full regression, technical PASS, and evidence-bound regulatory production HOLD.
- `ERP-V22-009_ENTERPRISE_EXPLORATORY_CHAOS_SIMULATION.md` - final history-preserving adversarial workflow, edge-case, extreme-data, concurrency, UX, performance, integrity, recovery, defect-remediation, and regression certification with an explicit external GO-LIVE hold.
- `ERP-V23-001_ENTERPRISE_REGULATORY_DOCUMENT_TEMPLATES.md` - implemented and refined the official Apotek Atlas Farma Regular, Alkes, BMHP, and Precursor presentation templates across PDF, XLSX, Print Friendly, and Browser Print output; one official order per page and effective APJ PNG signature evidence are documented without changing the existing Document Platform or regulatory workflow.
- `ERP-V23-001A_ENTERPRISE_DOCUMENT_PLATFORM_UI_INTEGRATION.md` - historical Purchase Order UI integration baseline; its Regulatory Resolver routing statement is superseded by ERP-V23-003 while the UI, artifact, permission, and no-mutation evidence remains applicable.
- `ERP-V23-002_ENTERPRISE_REGULATORY_MASTER_ONBOARDING.md` - implemented permission-gated Regulatory Assignment management using existing master entities and lifecycle, friendly Purchase Order blockers, responsive operational UX, isolated end-to-end document verification, and unchanged fail-closed behavior.
- `ERP-V23-003_ENTERPRISE_DOCUMENT_ROUTING_REFACTOR.md` - separates internal Purchase Order operational documents from compliance documents, routes four Atlas Farma templates directly through the existing Document Platform, preserves the Regulatory Platform, and verifies PDF/XLSX/browser print without active rules or product assignments.
- `ERP-V23-004_PROCUREMENT_LETTER_TYPE_ARCHITECTURE.md` - establishes `PurchaseOrder.procurement_letter_type` as the explicit Single Source of Truth for operational template resolution, separates it from existing document numbering, adds advisory product-composition warnings and list/detail UX, and preserves regulatory, approval, financial, and inventory behavior.
