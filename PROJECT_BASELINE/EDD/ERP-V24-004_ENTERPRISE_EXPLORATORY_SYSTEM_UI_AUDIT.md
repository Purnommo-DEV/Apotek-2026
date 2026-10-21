# ERP-V24-004 Enterprise Exploratory System & UI Audit

**Date:** 21 October 2026  
**Mode:** Read-only investigation; report only  
**Project:** `D:/Pur/Product/Apotek-2026/`  
**Final status:** **PARTIAL AUDIT — backend regression PASS; browser/device/hardware verification incomplete**

## 1. Executive Summary

The audit reviewed the current ERP v2.4 working tree across architecture/baseline documents, routes, middleware, policies, controllers, 97 Form Requests, services, 124 models, Blade views, 50 frontend modules, migrations, seed foundation, and automated tests. The complete PHPUnit suite was executed safely with PHP 8.3.31 against SQLite `:memory:` and passed: **649 tests, 5,601 assertions, 462.79 seconds**.

No Critical or High defect was confirmed. No automated regression failed. The investigation identified **6 reportable items**:

- 2 Likely Bugs (Medium): print history is committed by a GET response before the browser print outcome is known; Document Platform preview UI requires download permission although the backend preview/prepare contract uses resolve permission.
- 2 Potential Risks (Low/Medium): legacy print preview/export GET endpoints persist registry/audit state; Document Platform index pagination links do not retain active filters.
- 1 UX/UI Improvement (Low): widespread blocking `alert()` fallback produces inconsistent feedback and accessibility behavior.
- 1 Needs Verification item (Medium): responsive/mobile/table/modal and physical printer behavior were not replayed in a live browser during this audit.

The previous ERP-V24-FINAL-001 certification was used as a baseline, not as proof of current behavior. Current full regression independently passed, but this report does not claim the application is bug-free.

## 2. Audit Scope

Included:

- Default `DatabaseSeeder` and system/master foundation.
- Authentication, password rotation/reset, session timeout, API token lifecycle.
- Route middleware, permissions, policies, branch scoping, direct-ID access controls.
- Master data, procurement, inventory, sales/POS, returns, finance, clinic, attendance, reporting, import/export, backup/recovery.
- Regulatory engine, operational Purchase Order document routing, Document Platform, document registry/templates/signatures, print engine.
- Validation, status transitions, transaction boundaries, idempotency, concurrency protections, error handling.
- Blade layouts, forms, tables, modals, filters, loading states, and frontend AJAX code by static inspection.
- Existing automated test coverage and a complete safe regression run.

Excluded from active execution:

- Development/production database writes.
- Live `db:seed`, `migrate:fresh`, truncate, mass delete, or real operational transactions.
- Live browser interaction, physical printer output, real network printer, email delivery, webhook/external integrations.
- Destructive MySQL concurrency/recovery simulation.

## 3. Baseline dan Metode

Documents consulted include project status/governance, BA/UAT/audit records, security registers, ERP v2.1-v2.4 EDDs, ERP-V24-002 seeder audit, ERP-V24-003 seeder implementation report, and ERP-V24-FINAL-001 full-system verification.

Methods:

1. Static inventory and source inspection.
2. Route/middleware/permission/policy trace.
3. Controller → request → service → model/migration trace for available workflows.
4. Frontend Blade/JavaScript inspection for feedback, permission flags, request methods, modals, and double-submit controls.
5. Existing-test inspection for positive, negative, branch-scope, validation, transaction, idempotency, and concurrency assertions.
6. Full automated regression on the isolated test database.
7. Task-scoped Git diff/status review to ensure the audit itself changed only this report.

No new reproducer test was added because this task prohibits implementation/source modification. Findings not already demonstrated by an existing test/log are therefore not labeled Confirmed Bug.

## 4. Environment dan Batasan Pengujian

| Item | Result |
|---|---|
| Application runtime used | PHP 8.3.31 at `C:\Users\Kelascom\.config\herd\bin\php83\php.exe` |
| Test database | `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` from `phpunit.xml` |
| `.env.testing` | Not present |
| Full PHPUnit suite | PASS — 649 tests, 5,601 assertions |
| Browser exploration | Not performed; no isolated running browser fixture/account was established |
| Responsive device replay | Not performed in this audit |
| Physical/network printer | Not exercised |
| MySQL-specific locking/concurrency | Not replayed; SQLite regression only |
| Development/production database | Not accessed or modified |
| External transaction/email/webhook | Not triggered |

The `php` command on PATH resolves inconsistently to PHP 7.4.33, which cannot load current Composer dependencies. The explicit installed PHP 8.3.31 executable was used without changing project configuration.

## 5. Modul yang Ditelusuri

| Area | Modules inspected | Evidence level |
|---|---|---|
| Foundation | Seeder foundation, roles, permissions, settings, numbering | Static + automated |
| Access | Login, logout, reset, force-change, session, users, roles, permissions, branch scope, API tokens | Static + automated |
| Master | Branch, supplier, medicine/product support, warehouse, doctor, pharmacist, patient, customer type | Static + automated |
| Procurement | Purchase request, purchase order, approval, receiving, invoices, payments, debts, credit notes, supplier account | Static + automated |
| Inventory | Opening stock, stock adjustment/opname, FEFO, batch lifecycle, transfer, expiry | Static + automated |
| Sales | POS sale, payment, discount, tax, dynamic pricing, void, receivables | Static + automated |
| Returns | Customer/supplier return, approval, inspection, exchange, settlement | Static + automated |
| Finance | Operational expense, ledgers, settlement, reporting integrity | Static + automated |
| Clinical | Queue, examination, prescription, medical record, membership, loyalty | Static + automated |
| Workforce | Shift, cash session, attendance | Static + automated |
| Documents | Registry, templates, signatures, print, PDF/XLSX/HTML, Document Platform, regulatory assignment | Static + automated; no live printer |
| Operations | Analytics, dashboard, reports, import/export, backup/recovery, health endpoints | Static + automated |
| UI | Layout, navigation, forms, DataTables, modals, AJAX/loading/error handling | Static only in this audit |

## 6. Business Flow Findings

No regression failure was observed in the tested business workflows. Automated tests cover linear status transitions, rejection of invalid transitions, duplicate prevention, idempotency keys, partial receiving, stock reconciliation, supplier settlement, return limits, financial reversal, and preservation of immutable document snapshots.

The two workflow-related findings are document interaction defects/risk rather than incorrect accounting or inventory calculations:

- **ERP-V24-004-F001:** a GET print response records success before actual print confirmation.
- **ERP-V24-004-F003:** legacy preview/export GET endpoints create registry/storage/audit side effects.

## 7. UI / UX Findings

- **ERP-V24-004-F002:** granular resolve-only users can open/prepare the operational document modal but the JavaScript hides preview unless they also possess download permission.
- **ERP-V24-004-F005:** many modules fall back to synchronous browser `alert()`, producing inconsistent interaction and accessibility compared with the application's notification components.
- **ERP-V24-004-F006:** current responsive behavior requires browser/device verification; source inspection alone is insufficient to declare success or failure.

## 8. Authorization Findings

No confirmed authorization bypass was found. Major controls observed:

- Web master routes use `auth`, active-user, session-timeout, forced-password-change, and branch-access middleware.
- Route-level permission middleware is present for CRUD/document actions.
- Models use accessible-branch scopes; Document Platform documents and Purchase Orders use `BelongsToAccessibleBranch`.
- API routes require token, ability, permission/policy, and branch scope.
- Existing security regression covers PII, foreign IDs/filters, direct service mutations, privilege escalation, attachments, derived records, and branchless users.

Coverage gap: there is no dedicated browser-level test for the UI permission mismatch in F002. Backend permission denial/branch scope is tested.

## 9. Data Integrity Findings

No data-integrity regression failed. Evidence includes tests for:

- Idempotent purchases, stock movements, policies, document numbers, and seed foundation.
- Transaction rollback without partial stock/financial effects.
- Duplicate receiving/payment/credit-note/return prevention.
- Inventory ledger reconciliation and financial lifecycle reconciliation.
- Immutable regulatory/document snapshots and tamper rejection.
- Existing-business-data preservation during default seeding.

F001/F003 may produce inaccurate history/audit semantics, but no primary inventory or financial mutation was found in those paths.

## 10. Error Handling Findings

The codebase has structured validation, Indonesian validation/error messages, domain exceptions, transaction rollback, retry handling, and failed-render/print status handling. The full suite includes failed backup/restore, attachment cleanup, policy denial, stale update, invalid status, and printer failure scenarios.

The main UX inconsistency is F005: synchronous alert fallbacks can obscure field-level recovery guidance and differ from toast/modal feedback. No evidence was found that these alerts convert server failures into false success.

## 11. Performance / Interaction Findings

- Full regression completed without timeout or memory failure.
- Document batch tests for 100, 500, and 1,000 documents passed.
- DataTables/server-side query patterns are broadly exercised.
- F004 identifies a pagination-link state risk for the Document Platform JSON listing.
- Live browser latency, bundle timing, modal scroll, touch interaction, and hardware printing were not measured in this audit.

## 12. Regression Coverage Gaps

1. No test asserts that opening the Document Platform print URL without completing browser print must not record `printed`.
2. No frontend/browser test covers a role with `regulatory.resolve` but without `regulatory.download`.
3. No test asserts filter parameters in Document Platform paginator URLs.
4. Most UI behavior is verified through HTML/source assertions rather than current browser execution.
5. No current-audit physical/network printer acceptance.
6. SQLite does not reproduce MySQL locking/deadlock/vendor-SQL behavior.
7. External email and other real integrations were not invoked.

## 13. Finding Register

| ID | Severity | Category | Module | Finding | Verification Status |
|---|---|---|---|---|---|
| ERP-V24-004-F001 | MEDIUM | LIKELY BUG | Document Platform / Print | GET print endpoint records `printed` before browser print outcome | Strong static evidence; route regression passes but does not test cancellation/failure |
| ERP-V24-004-F002 | MEDIUM | LIKELY BUG | Purchase UI / Document Platform | UI preview requires download permission while backend workflow uses resolve permission | Strong static evidence; browser reproduction not performed |
| ERP-V24-004-F003 | MEDIUM | POTENTIAL RISK | Legacy Print Engine / DMS | Preview/HTML/PDF GET requests persist registry, PDF storage, and audit history | Static evidence; business intent needs confirmation |
| ERP-V24-004-F004 | LOW | POTENTIAL RISK | Document Platform listing | Paginator links do not preserve active filters | Static evidence; no current UI consumer/reproduction identified |
| ERP-V24-004-F005 | LOW | UX / UI IMPROVEMENT | Cross-module frontend | Blocking `alert()` fallback is inconsistent with application notifications | Static evidence across many modules |
| ERP-V24-004-F006 | MEDIUM | NEEDS VERIFICATION | Responsive UI / Printing | Current desktop/tablet/mobile and physical print behavior not replayed | Not verified in this audit |

## 14. Severity Summary

| Severity | Count |
|---|---:|
| CRITICAL | 0 |
| HIGH | 0 |
| MEDIUM | 4 |
| LOW | 2 |
| INFO | 0 |

Category summary: Confirmed Bug 0; Likely Bug 2; Potential Risk 2; UX/UI Improvement 1; Needs Verification 1.

## 15. Confirmed Bugs

**None.** The full regression suite passed and no finding was safely reproduced through a dedicated test, browser session, or log during this read-only audit. This does not mean no bug exists; F001 and F002 have strong code evidence and should be reproduced in an implementation task before correction.

## 16. Potential Risks

### ERP-V24-004-F001 — Print success recorded before browser outcome

- **Category:** LIKELY BUG
- **Severity:** MEDIUM — audit/print history can state a document was printed when the tab was merely opened, failed, blocked, or cancelled.
- **Status verification:** Strong static proof; browser cancellation not replayed.
- **Module/route:** Document Platform; `GET /document-platform/{document}/print` (`document-platform.print`).
- **Affected role:** Any role with `regulatory.print`.
- **Summary:** The GET controller downloads print HTML and immediately calls `recordPrint()` before returning it. Client JavaScript only invokes `window.print()` after the response loads. The server cannot know whether printing succeeded.
- **Expected:** Record “printed” only after explicit client acknowledgement, or record “print preview/opened” separately.
- **Actual/evidence:** `routes/master.php:124-126` defines GET; `DocumentPlatformController.php:291-317` calls `recordPrint`; `public/js/modules/purchase.js:1518+` opens the window and requests the URL before calling browser print.
- **Prerequisite:** Authenticated user with print permission and prepared document.
- **Safe reproduction:** Open print action, then cancel the browser dialog or close the tab; inspect Document Platform activity history. Not executed here.
- **Impact/scope:** False compliance/audit evidence and inaccurate print/reprint reporting; no primary PO/stock/financial mutation identified.
- **Workaround:** Treat current print activity as “print view requested,” not proof of physical print.
- **Conceptual recommendation:** Separate content GET from a CSRF-protected POST acknowledgement; record attempted/cancelled/success states explicitly.
- **Further verification:** Browser cancellation, popup blocking, network interruption, repeated refresh.
- **Confidence:** High.

### ERP-V24-004-F002 — Preview permission mismatch

- **Category:** LIKELY BUG
- **Severity:** MEDIUM — a valid granular role may prepare/resolve a document but cannot see the preview in the intended UI.
- **Status verification:** Strong static proof; not browser-reproduced.
- **Module/page:** Purchase Order “Surat Pesanan” modal; document prepare/preview/download routes.
- **Affected role:** Custom role with `regulatory.resolve` but without `regulatory.download`.
- **Summary:** The modal is available when `canPrepareOperationalDocument` (`regulatory.resolve`) is true. `selectPreparedDocument()` refuses to load the preview unless `canDownloadOperationalDocument` is also true, even though the backend preview route is guarded by `regulatory.resolve`.
- **Expected:** Preview availability follows the backend preview permission contract; download buttons independently require download permission.
- **Actual/evidence:** `resources/views/master/purchases/index.blade.php:28-30`; `public/js/modules/purchase.js:1424-1427`; routes use resolve for preview and download for download (`routes/master.php:118-123`).
- **Prerequisite:** Granular role described above and a resolvable PO.
- **Safe reproduction:** Log in as resolve-only role, open PO document modal, observe “Preview tidak tersedia...” while direct preview permission is valid. Not executed.
- **Impact/scope:** Blocks review-oriented users and creates an unnecessary privilege escalation request.
- **Workaround:** Grant download permission, but that expands capability and is not recommended as a permanent fix.
- **Conceptual recommendation:** Use a dedicated preview URL/flag and align frontend checks with `regulatory.resolve`.
- **Further verification:** Add role-matrix browser/feature test for resolve-only, download-only, and print-only roles.
- **Confidence:** High.

### ERP-V24-004-F003 — Safe-method print routes persist state

- **Category:** POTENTIAL RISK
- **Severity:** MEDIUM — browser refresh, prefetch, link scanner, or repeated preview can create registry/storage/audit history without an explicit mutation command.
- **Status verification:** Static proof of writes; whether this is intended governance behavior is not documented conclusively.
- **Module/routes:** Legacy `prints.preview`, `prints.html`, `prints.pdf`, `prints.excel` GET routes.
- **Affected role:** Any authenticated role authorized to view the target model.
- **Summary:** GET handlers call `registerDocument()`, which ensures a registry row, stores a PDF when absent, and may record Customer Return generation/export audit events.
- **Expected:** GET is read-only, or the contract explicitly documents generation-on-read and makes retries/audit semantics idempotent.
- **Actual/evidence:** `PrintController.php:36-116` and `registerDocument()` at `PrintController.php:225+`; existing `DocumentRegistryTest` explicitly confirms preview registers metadata/storage.
- **Prerequisite:** Accessible printable business object.
- **Safe reproduction:** Compare registry/audit counts before and after repeated preview/refresh in an isolated DB. Not executed separately.
- **Impact/scope:** Potential history noise and surprising storage writes; registry creation itself appears idempotent.
- **Workaround:** Avoid automated prefetch/scanning of printable URLs.
- **Conceptual recommendation:** Clarify the contract; if generation is a command, use POST and redirect to immutable GET artifact.
- **Further verification:** Repeated GET, crawler/prefetch, customer-return audit duplication, failed storage write.
- **Confidence:** Medium.

### ERP-V24-004-F004 — Filter state missing from paginator links

- **Category:** POTENTIAL RISK
- **Severity:** LOW — affects navigation/state rather than data correctness.
- **Status verification:** Static proof; no active UI consumer of this listing was located.
- **Module/route:** `DocumentPlatformController::index`, `document-platform.index` JSON.
- **Affected role:** `regulatory.view` users or future API/UI consumers.
- **Summary:** Status, type, branch, and page-size filters are applied, but the paginator is returned without `withQueryString()`/`appends()`.
- **Expected:** `next_page_url`, `prev_page_url`, and page links retain the active query.
- **Actual/evidence:** `DocumentPlatformController.php:25-39` ends at `paginate(...)` without query preservation. Regulatory Assignment pagination correctly uses `withQueryString()` for comparison.
- **Prerequisite:** More than one page and one or more filters.
- **Safe reproduction:** Request filtered page 1 and inspect/follow `next_page_url`. Not executed.
- **Impact/scope:** Filters can disappear when clients trust generated pagination URLs.
- **Workaround:** Client reconstructs each request with its own filters.
- **Conceptual recommendation:** Preserve query parameters in paginator links and add a response-link assertion.
- **Further verification:** Confirm intended consumers and test page 2 with combined filters.
- **Confidence:** Medium.

## 17. UI / UX Improvements

### ERP-V24-004-F005 — Blocking alert fallback across modules

- **Category:** UX / UI IMPROVEMENT
- **Severity:** LOW — limited correctness impact but inconsistent, blocking interaction.
- **Status verification:** Static evidence.
- **Module/page:** Cross-module frontend; auth, attendance, approval, cash, credit note, documents, finance, medical, product, purchase, return, sale, stock, supplier, user, warehouse, and others.
- **Affected role:** All users when enhanced toast/modal support is unavailable or a path calls fallback directly.
- **Summary:** Dozens of modules use `alert()`/`window.alert()` as fallback while the application otherwise provides modern notifications.
- **Expected:** Consistent non-blocking, accessible notification with focus and `aria-live` behavior.
- **Actual/evidence:** Examples include `public/js/modules/auth.js:33`, `purchase.js:69`, `sale.js:62`, `return.js:59`, `supplier-invoice.js:147`, and `supplier-payment.js:75`.
- **Prerequisite:** Trigger an error/success path using fallback behavior.
- **Reproduction:** Belum diketahui in a live browser.
- **Impact/scope:** Interrupted keyboard flow, inconsistent styling, limited context, and harder automated UI interaction.
- **Workaround:** Dismiss alert and continue.
- **Conceptual recommendation:** Route all feedback through one accessible notification adapter while preserving a final native-alert fallback.
- **Further verification:** Screen reader, keyboard-only flow, stacked errors, mobile browser.
- **Confidence:** High that inconsistency exists; low that it is a functional defect.

## 18. Items Requiring Verification

### ERP-V24-004-F006 — Current responsive and physical-print behavior

- **Category:** NEEDS VERIFICATION
- **Severity:** MEDIUM — purchase/document modals and print workflows are operationally important, but no failure is asserted.
- **Status verification:** Not tested in a live browser/device during this audit.
- **Module/page:** Global responsive layout; DataTables; purchase, receiving, return, invoice/payment, setting, and document modals; browser/network/physical printing.
- **Affected role:** Operational users on tablet/mobile and printer workstations.
- **Summary:** Source includes responsive classes, scroll containers, loading/disabled states, and prior evidence, but current rendered behavior was not directly observed.
- **Expected/actual:** Expected responsive accessibility is documented; actual current behavior is **Belum diketahui**.
- **Prerequisite:** Isolated running app, representative seeded fixtures, test roles, desktop/tablet/mobile viewports, printer or controlled mock.
- **Reproduction:** Belum diketahui.
- **Evidence:** Static Blade/JS inspection and prior ERP-V24-FINAL-001 evidence only.
- **Impact/scope:** Possible hidden overflow, clipped actions, modal focus/scroll issues, or print layout variance remain unassessed.
- **Workaround:** Belum diketahui.
- **Conceptual recommendation:** Browser replay at 1440×900, 768×1024, and 390×844 plus one physical printer acceptance.
- **Further verification:** Required.
- **Confidence:** High that coverage is incomplete; no confidence that a defect exists.

## 19. Area yang Belum Dapat Diuji

- Live browser interaction and current screenshots.
- Tablet/mobile touch, focus trapping, keyboard navigation, screen reader behavior.
- Physical printer margins, driver behavior, paper cutting, barcode/QR scanability.
- Real network-printer timeout/reconnect behavior.
- MySQL deadlock/locking behavior under concurrent workers.
- Real mail delivery, webhook, and external-service outage handling.
- Development/production data quality; intentionally not accessed.
- Long-running real operational session behavior beyond automated simulation.

## 20. Recommended Fix Priority

1. **P1 — F001:** Correct print evidence semantics before relying on print history for compliance.
2. **P1 — F002:** Align preview UI and backend permissions; add granular role regression.
3. **P2 — F003:** Decide/document whether GET-based generation is intentional; separate command/query if not.
4. **P2 — F006:** Run targeted browser/device/printer verification before final operational sign-off.
5. **P3 — F004:** Preserve filter query in paginator links.
6. **P3 — F005:** Consolidate accessible notifications during a dedicated UX maintenance task.

Prioritization is a recommendation only. No fix was implemented.

## 21. Final Audit Summary

### Acceptance checklist

| Criterion | Result |
|---|:---:|
| Scope documented | PASS |
| Modules traced | PASS |
| Environment limitations recorded | PASS |
| Findings categorized and prioritized | PASS |
| Severity and verification status included | PASS |
| Confirmed bugs separated from risks | PASS |
| Technical evidence and code locations included | PASS |
| Finding register included | PASS |
| Untested modules/behaviors marked | PASS |
| Report created at required location | PASS |
| Application source unchanged by audit | PASS |
| Development/production DB unchanged | PASS |
| Migration/configuration unchanged by audit | PASS |
| External transaction not triggered | PASS |
| Full safe regression | PASS — 649 tests / 5,601 assertions |

### Decision

**PARTIAL AUDIT** because direct browser, responsive-device, physical-printer, and MySQL concurrency verification were outside the safely available environment. Backend automated coverage is broad and fully passing. No Critical/High or Confirmed Bug was found; two Medium Likely Bugs and two risks require targeted follow-up before asserting the interactive document/print experience is defect-free.

This audit added only this report. It did not modify source code, routes, requests, services, models, seeders, migrations, configuration, dependencies, or database data.

