# DOMAIN-002 Architecture Summary

## Metadata

| Item | Value |
| --- | --- |
| Domain | DOMAIN-002 Customer Return & Exchange Management |
| Version | v1.3.13 |
| Status | FINAL / READY |
| Architecture decision | Reuse existing service, engine, governance, reporting, dan audit |

## Architecture Principle

1. `ReturnOrder` dan transaksi Sale tetap menjadi source of truth.
2. Business transaction diproses oleh existing service, bukan oleh layer dashboard atau report.
3. Read-only reporting dan dashboard tidak boleh memutasi transaksi.
4. Approval, inspection, inventory, financial, document, dan audit checkpoint tetap terpisah.
5. Existing permission, policy, registry, audit, dan export governance harus dipakai ulang.
6. Setiap extension harus additive dan backward compatible.

## Reuse Existing Service

| Existing service | Responsibility yang digunakan |
| --- | --- |
| `ReturnOrderService` | Eligibility, settlement orchestration, approval, inspection, disposition, completion, governance |
| `SaleService` | Validasi source Sale dan Exchange Sale |
| `PolicyEngine` | Same-day/window, checklist, approval requirement, owner threshold |
| `FinancialRecordingService` | Exchange settlement dan pencatatan financial yang dibutuhkan |
| `AuditTrailService` | Audit lifecycle, approval, document, report preview, dan export |
| `DocumentNumberService` | Nomor dokumen Customer Return dan Exchange Settlement |
| `DocumentRegistryService` | DMS metadata, version, storage, dan document status |
| `ReceiptService` | Data dan output dokumen/receipt Customer Return |
| `ReportService` | Return report, net sales impact, aging, registry, dan reporting filter |
| `AnalyticsService` | Executive dashboard, trend, KPI, insight, recommendation, heatmap, comparison |
| `ImportExportService` | CSV/Excel/PDF export existing untuk report, dashboard, dan business intelligence |

## Reuse Existing Engine

| Existing engine | Responsibility yang digunakan |
| --- | --- |
| `ApprovalEngine` | Approval request, route, resolve, dan approval history |
| `InventoryEngine` | Stock posting berdasarkan hasil inspection dan disposition |
| `TaxEngine` | Perhitungan subtotal, tax, dan return line snapshot |
| `PolicyEngine` | Policy decision dan threshold yang dapat dikonfigurasi |

## Lifecycle Customer Return

```text
Draft
  -> Submitted
  -> Waiting Pharmacist Approval
  -> Waiting Owner Approval (conditional)
  -> Approved
  -> Inspection
  -> Completed

Alternative terminal paths: Rejected atau Cancelled
```

Lifecycle transition diproses oleh `ReturnOrderService` dan dilindungi oleh governance validation. Record terminal tidak diproses ulang melalui workflow normal.

## Approval Flow

1. Return dibuat sebagai `Draft`.
2. Return di-submit dan masuk `Waiting Pharmacist Approval` jika policy mengharuskan pharmacist.
3. Pharmacist approval menyelesaikan approval atau meneruskan ke `Waiting Owner Approval` berdasarkan threshold.
4. Owner approval bersifat conditional sesuai setting dan amount.
5. Creator separation mencegah creator menyetujui transaksi sendiri ketika policy aktif.
6. Approval, rejection, routing, dan history dicatat melalui `ApprovalEngine` dan audit trail.

## Inspection Flow

1. Hanya Customer Return yang sudah approved yang dapat memulai inspection.
2. Inspector mengisi status, catatan, attachment, dan hasil per item.
3. Setiap item diberi disposition `LAYAK_JUAL`, `KARANTINA`, atau `MUSNAH`.
4. Inspection completion memvalidasi data item dan metadata inventory.
5. Hasil inspection menjadi dasar inventory posting dan completion.

## Settlement Flow

1. Source Sale dan Exchange Sale divalidasi melalui `SaleService`.
2. Return total berasal dari item return dan perhitungan tax existing.
3. Exchange total berasal dari Exchange Sale yang valid dan paid.
4. Difference dihitung sebagai `Exchange Total - Return Total`.
5. Settlement diklasifikasikan sebagai equal, additional payment, atau refund difference.
6. Additional payment dan refund difference dicatat untuk traceability; auto-refund bukan bagian dari scope.

## Inventory Flow

1. Approval tidak langsung mem-posting Customer Return ke stock.
2. Inventory posting dilakukan setelah inspection completion.
3. `LAYAK_JUAL` kembali ke stock melalui `InventoryEngine`.
4. `KARANTINA` diarahkan ke warehouse/location existing.
5. `MUSNAH` dicatat sebagai disposition tanpa penghapusan stock langsung.
6. Inventory metadata dan actor dicatat untuk audit.

## Document Flow

1. Nomor CRN/ESN dibuat oleh `DocumentNumberService`.
2. Official document hanya dapat dibuat setelah lifecycle dan governance mengizinkan.
3. `DocumentRegistryService` menyimpan metadata, version, storage, dan status.
4. `ReceiptService` menyediakan data return, exchange, settlement, approval, inspection, dan signature.
5. Preview, PDF, Excel, print, dan reprint memakai existing print/export route.
6. Print history dan document activity dicatat untuk audit.

## Reporting Flow

```text
ReturnOrder, Sale, SaleItem, FinancialRecord, AuditLog
        -> ReportService
        -> Report Registry / ReportController
        -> Report View / ImportExportService
        -> CSV, Excel, PDF, audit export
```

Reporting bersifat read-only dan mencakup detail return, exchange, reason, product, cashier, status, net sales impact, dan aging KPI.

## Dashboard Flow

```text
Existing transaction and report data
        -> AnalyticsService::customerReturnDashboard()
        -> AnalyticsController::summary()
        -> master.analytics.index
        -> public/js/modules/analytics.js
        -> cards, charts, tables, KPI, heatmap, insight, recommendation
```

Dashboard memakai filter yang sama dengan report path sejauh relevan. Export dashboard dan business intelligence didelegasikan ke `ImportExportService` dan diregistrasikan melalui `ReportService`.

## Service Dependency

```mermaid
flowchart LR
    Sale[Sale and SaleItem] --> ROS[ReturnOrderService]
    Return[ReturnOrder] --> ROS
    Policy[PolicyEngine] --> ROS
    Approval[ApprovalEngine] --> ROS
    Tax[TaxEngine] --> ROS
    ROS --> Inventory[InventoryEngine]
    ROS --> Finance[FinancialRecordingService]
    ROS --> Documents[DocumentNumberService and DocumentRegistryService]
    ROS --> Audit[AuditTrailService]
    Return --> Reports[ReportService]
    Reports --> Analytics[AnalyticsService]
    Reports --> Export[ImportExportService]
    Analytics --> Export
    Reports --> ReportUI[ReportController and Report View]
    Analytics --> AnalyticsUI[AnalyticsController and Analytics View]
```

## Data Flow

- Source Sale dan Exchange Sale menyediakan validasi transaksi dan nilai settlement.
- `ReturnOrder` menyimpan lifecycle snapshot, approval, inspection, settlement, dan document reference.
- `ReturnOrderItem` menyimpan item return, reason, tax/line snapshot, inspection, dan disposition.
- Financial record menyimpan event finansial yang relevan.
- Audit log dan report registry menyediakan traceability governance.
- Report dan Analytics membaca data tersebut untuk output read-only.
- Export hanya membentuk representasi output dan tidak menulis perubahan bisnis.

## Guardrail

- Tidak ada transaksi baru dari dashboard, insight, atau recommendation.
- Tidak ada automatic approval, automatic decision, automatic refund, atau automatic stock disposition dari reporting layer.
- Insight dan recommendation bersifat rule-based, explainable, confidence-labeled, dan suggestion-only.
- Hanya status/lifecycle valid yang dapat masuk ke laporan sebagai completed impact.
- Report preview dan export harus melewati permission serta registry/audit existing.
- Supplier Return dan Credit Note flow tidak boleh dipengaruhi oleh Customer Return dashboard.

## Engine yang Tidak Dibuat

| Engine yang tidak dibuat | Alasan |
| --- | --- |
| `CustomerReturnEngine` | Orchestration tetap berada di existing `ReturnOrderService`. |
| `ExchangeEngine` | Settlement memakai `ReturnOrderService`, `SaleService`, `TaxEngine`, dan `FinancialRecordingService`. |
| `RefundEngine` | Refund difference hanya dicatat; auto-refund berada di luar scope. |
| `CustomerReturnApprovalEngine` | Approval memakai existing `ApprovalEngine`, `ApprovalRequest`, dan policy. |
| `WorkflowEngine` | Lifecycle validation berada di existing `ReturnOrderService` dan governance. |
| `InspectionEngine` | Inspection orchestration memakai existing `ReturnOrderService`. |
| `StockDispositionEngine` | Stock posting memakai existing `InventoryEngine` dengan disposition metadata. |
| `DashboardEngine` | Dashboard read-only dibentuk oleh existing `AnalyticsService`. |
| `BusinessIntelligenceEngine` | BI output rule-based memakai existing Analytics/Report path. |
| `AnalyticsEngine` | Query, aggregation, dan comparison tetap di `AnalyticsService`. |
| `RecommendationEngine` | Recommendation dibuat sebagai rule-based output di existing analytics flow. |
| `ReportEngine` | Reporting memakai existing `ReportService` dan report registry. |
| `DocumentEngine` | Dokumen memakai existing document number, registry, receipt, dan print flow. |
| `FinancialEngine` | Financial posting memakai existing `FinancialRecordingService`. |
| `NotificationEngine` | Notification delivery tidak termasuk scope DOMAIN-002. |
