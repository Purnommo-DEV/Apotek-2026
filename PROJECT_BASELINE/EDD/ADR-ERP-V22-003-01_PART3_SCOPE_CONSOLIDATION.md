# ADR-ERP-V22-003-01 Part 3 Scope Consolidation

## Status

ACCEPTED

## Date

24 July 2026

## Context

`ERP-V22-001_ENTERPRISE_REGULATORY_REQUIREMENT_ANALYSIS.md` and
`ERP-V22-002_ENTERPRISE_REGULATORY_ARCHITECTURE.md` separate the delivery roadmap
into:

- Part 3: Enterprise Regulatory Master Data.
- Part 4: Regulatory Engine Core.
- Part 5: Document Platform and cross-module integration.
- Part 6: Enterprise Regulatory Certification.

The ERP v2.2 Part 3 implementation mandate consolidates Regulatory Master,
Regulatory Resolver, declarative Rule Evaluator, Package Builder, Canonical
Regulatory Snapshot, numbering and Registry ports, compatibility, shadow mode,
audit, observability, security, and validation into one Part 3 delivery.

Starting implementation without recording this sequencing deviation would
contradict the approved roadmap even though the requested component boundaries
remain compatible with both architecture baselines.

## Decision

Part 3 delivery is consolidated as follows:

1. Implement the additive Regulatory Master persistence foundation.
2. Implement the contract-first Regulatory Domain Core defined by ERP-V22-002.
3. Implement Purchase Order snapshot, existing numbering, existing Document
   Registry, audit, actor, and telemetry adapters behind ports.
4. Implement non-authoritative shadow mode against
   `ProcurementLetterService`.
5. Persist shadow comparison and operational metric evidence without mutating
   Purchase, Inventory, Finance, Approval, or other source domains.
6. Keep authoritative regulatory document activation disabled by default until
   the Enterprise Document Platform validates approved templates, exact output
   parity, authority, artifact checksums, and issuance controls.

The following remain Part 4 concerns:

- Approved template profile resolution.
- PDF, Microsoft Excel, and Print Friendly rendering from the canonical
  snapshot.
- Official artifact publication and download/print integration.
- Authoritative issuance cutover by Document Type and branch.
- Delivery and supplier acknowledgement.

Part 4 is therefore renamed operationally as **Enterprise Document Platform**
without changing its architecture responsibility.

## Preserved Architecture Decisions

This ADR does not change the following approved decisions:

- Regulatory Compliance remains an independent logical bounded context/shared
  service inside the Laravel modular monolith.
- There is no monolithic `RegulatoryEngine` god class.
- The Regulatory Domain Core accepts immutable contracts, not Eloquent models,
  HTTP requests, controllers, routes, query builders, or renderer objects.
- Rules remain declarative, versioned, effective-dated, and evaluated only with
  allowlisted operators.
- Product Type, free text, substring matching, template names, and category
  switches are not regulatory authority.
- Source transactions remain read-only.
- One source snapshot may produce one package containing many document plans.
- Every source line is covered exactly once with unchanged quantity.
- Regulatory document numbering remains independent from Purchase Order
  numbering.
- The existing Document Registry is extended; a duplicate registry is not
  created.
- Shadow output is non-authoritative and creates no official artifact.
- Renderer and template business rules remain outside the Regulatory Domain
  Core.

## Consequences

### Positive

- Part 3 can prove the complete decision pipeline before renderer activation.
- Shadow validation can expose master-data gaps and legacy parity differences
  early.
- Part 4 starts from versioned, tested contracts and an immutable snapshot.
- The existing ERP remains backward compatible because no current caller is
  replaced.

### Trade-offs

- Part 3 has a larger implementation and regression surface.
- A generated shadow snapshot is not an issued regulatory document.
- Live shadow results may be blocked by missing verified master data; such
  blockers are evidence, not permission to infer classification from Product
  Type.
- Performance results in Part 3 cover resolver/package/snapshot planning.
  Renderer and 100/1,000 artifact benchmarks remain Part 4/6 certification
  evidence.

## Rejected Alternatives

### Ignore the roadmap conflict

Rejected because implementation would begin in conflict with both SSOT
documents without an explicit decision record.

### Change the architecture boundary

Rejected because the implementation mandate does not require a new boundary,
microservice, engine god class, renderer coupling, or source-domain mutation.

### Make shadow mode authoritative

Rejected because parity, approved templates, artifact fidelity, permissions,
and production certification are not yet complete.

### Infer live assignments from Product Type

Rejected because it would create unverified regulatory facts and violate the
fail-closed decision.

## Compatibility and Rollback

- All persistence changes are additive.
- Existing columns, routes, APIs, controllers, workflows, and service method
  signatures remain unchanged.
- Target authority is controlled by configuration and remains disabled.
- Rollback disables shadow execution and removes only additive Regulatory
  records/tables if explicitly required; it does not rewrite source
  transactions.
- Historical shadow evidence is retained unless a governed rollback explicitly
  removes the new module before production authority.

## Approval Basis

This ADR records the explicit ERP v2.2 Part 3 implementation mandate while
preserving all structural decisions from ERP-V22-001 and ERP-V22-002.
