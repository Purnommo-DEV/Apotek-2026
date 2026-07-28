# ADR-ERP-V22-004-01 - Part 4 Document Platform Scope

## Status

Accepted

## Context

ERP-V22-002 menjelaskan roadmap arsitektur dengan nama Part 5 untuk
Document Platform, sedangkan mandat implementasi terbaru menetapkan
Enterprise Document Platform sebagai ERP v2.2 Part 4. Part 3 telah
menyediakan Regulatory Resolution, Document Package, dan Canonical
Regulatory Snapshot, tetapi renderer dan artifact publication memang
ditunda.

## Decision

Mandat ERP v2.2 Part 4 menjadi scope implementasi Document Platform untuk
repository ini. Implementasi mencakup:

- Template Registry dan deterministic Template Resolver.
- PDF, Microsoft Excel, dan Print Friendly renderer adapter.
- Preview, generation, review, approval, issue, archive, dan event history.
- Integrasi independent numbering dari Part 3.
- Existing Document Registry sebagai registry authoritative untuk dokumen
  yang telah diterbitkan.
- Artifact hash, snapshot hash, QR metadata, signature evidence, observability,
  security permission, dan bulk generation.

Roadmap Part 5 pada ERP-V22-002 diperlakukan sebagai fase lanjutan untuk
cross-module integration, delivery/acknowledgement, dan validation breadth.
Tidak ada perubahan diam-diam terhadap Regulatory Rule, Procurement,
Inventory, Finance, Approval, API, route, atau controller existing.

## Constraints

1. Canonical Regulatory Snapshot adalah satu-satunya sumber content renderer.
2. Renderer tidak boleh query database, menghitung business rule, atau
   menentukan regulatory classification.
3. Preview dan generation tidak mengalokasikan nomor resmi.
4. Official issuance tetap tunduk pada `DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED`
   dan permission `regulatory.issue`.
5. Existing Document Registry, DocumentNumberService, storage, audit, dan
   telemetry digunakan melalui adapter.
6. Migration hanya menambah tabel platform dan dapat di-rollback tanpa
   menghapus data transaksi atau registry existing.

## Consequences

Part 4 dapat disertifikasi dan diuji secara terisolasi dari source transaction.
Authoritative issuance dapat tetap dimatikan selama regulatory master live
belum lengkap. Template baru, branch scope, distributor scope, dan format
output dapat ditambahkan melalui registry tanpa mengubah core resolver.
