# ERP-V24-005 Focused Bug Verification

**Date:** 21 October 2026

**Mode:** Read-only verification; no fix implementation

**Source audit:** `ERP-V24-004_ENTERPRISE_EXPLORATORY_SYSTEM_UI_AUDIT.md`

**Final decision:** **PARTIAL VERIFICATION**

## 1. Executive Summary

Four findings from ERP-V24-004 were re-checked against current routes, middleware, permission flags, controllers, services, JavaScript, Blade, and existing tests.

Final classification:

| Finding | Previous | Final | Severity | Confidence |
|---|---|---|---|---|
| F002 — Preview permission | Likely Bug | **LIKELY BUG** | Medium | High |
| F001 — Print status semantics | Likely Bug | **CONFIRMED BUG** | Medium | High |
| F003 — Legacy GET side effects | Potential Risk | **NOT A BUG / EXPECTED BEHAVIOR**, with HTTP-design residual risk | Low | High |
| F004 — Pagination filter retention | Potential Risk | **CONFIRMED BUG** | Low | High |

Relevant existing tests were replayed safely on SQLite `:memory:`: **4 tests, 52 assertions, all PASS**. A framework paginator experiment confirmed that the current unappended paginator generates `?page=2` without active filters. No source/test/configuration/database file was changed.

Verification remains partial because no isolated browser session was available to execute the resolve-only UI role matrix or cancel a real browser print dialog.

## 2. Verification Scope

- Finding A: resolve/download permission contract across Purchase UI and Document Platform routes.
- Finding B: exact ordering and semantics of Document Platform print recording.
- Finding C: persistent effects and repeat behavior of legacy GET print endpoints.
- Finding D: filter propagation in Document Platform pagination URLs.
- Authorization/branch scope and relevant existing regression coverage.

Out of scope: fixes, new tests, production/development data, physical printing, external transactions, migration/schema/configuration changes.

## 3. Environment dan Batasan

| Item | Result |
|---|---|
| Runtime | PHP 8.3.31 |
| Test DB | SQLite `:memory:` from `phpunit.xml` |
| Development/production DB | Not accessed |
| Browser role-matrix replay | Not available |
| Physical printer/dialog result | Not verifiable by server; not exercised |
| New/modified tests | None |
| Relevant regression | PASS — 4 tests, 52 assertions |

Commands executed were read-only source inspection, existing test execution, and an in-memory paginator object experiment. No endpoint was invoked against operational data.

## 4. Finding A — Preview Permission

### ERP-V24-004-F002

- **Existing classification:** LIKELY BUG / Medium.
- **Verification performed:** route middleware trace, Blade permission flags, JavaScript request path, existing authorization tests.
- **Expected:** Preview follows `regulatory.resolve`; artifact download independently follows `regulatory.download`.
- **Actual:**
  - Prepare route requires `regulatory.resolve` (`routes/master.php:106-108`).
  - Dedicated preview route requires `regulatory.resolve` (`routes/master.php:118-120`).
  - Download route requires `regulatory.download` (`routes/master.php:121-123`).
  - Blade exposes the flags separately (`resources/views/master/purchases/index.blade.php:28-30`).
  - The document button/modal is enabled by resolve (`public/js/modules/purchase.js:816`, `1472`).
  - Preview rendering is blocked when download is absent (`purchase.js:1424-1427`).
  - When allowed, the UI fetches `printArtifact.download_url`/download route, not the dedicated preview route (`purchase.js:1432-1436`).

### Scenario matrix

| Scenario | Backend contract | UI behavior derived from current code | Result |
|---|---|---|---|
| A. Resolve + download | Prepare allowed; preview allowed; download allowed | Modal and embedded preview available | Consistent |
| B. Resolve, no download | Prepare and dedicated preview allowed; direct download forbidden | Modal opens but embedded preview is deliberately blocked before request | **Mismatch reproduced by deterministic code trace; browser not replayed** |
| C. No resolve | Prepare/preview forbidden | Document action is hidden/blocked | Consistent |
| D. No download, direct download | Download middleware returns 403 | No unauthorized download found | Consistent |

Existing `DocumentPlatformTest::test_branch_scope_protects_document_routes_and_bulk_archive` passed (1 test, 7 assertions), confirming backend scope enforcement. It does not cover the resolve-only UI scenario.

- **Final status:** **LIKELY BUG**.
- **Why not Confirmed Bug:** The mismatch is conclusive in source, but the required browser role scenario was not executed. The UI currently uses the download URL, so changing only the flag would still result in 403; the wiring must use the preview contract.
- **Impact:** Granular resolve-only users can prepare but cannot view the intended inline preview, despite a resolve-authorized preview endpoint.
- **Conceptual recommendation:** Wire inline preview to the dedicated preview endpoint/response and keep download buttons guarded separately.
- **Further verification:** Browser replay with four role combinations above.
- **Confidence:** High.

## 5. Finding B — Print Status Semantics

### ERP-V24-004-F001

- **Existing classification:** LIKELY BUG / Medium.
- **Verification performed:** route/controller/service/client ordering trace plus existing print-history tests.
- **Expected:** Audit terminology must distinguish request/render/dialog/physical outcome; `printed` should not claim more than the system can observe.
- **Actual order:**
  1. Client opens a blank print window (`purchase.js`, `printPreparedDocument()`).
  2. Client sends GET to `document-platform.print`.
  3. Server reads the `print_html` artifact.
  4. Server immediately calls `DocumentPlatformService::recordPrint()` (`DocumentPlatformController.php:291-312`).
  5. Service writes activity action `printed` or `reprinted`.
  6. Server returns HTML.
  7. Client writes HTML and only then invokes browser printing.

No `afterprint` handler or client acknowledgement is used as the source of the Document Platform `printed` activity. Even `afterprint` would only indicate dialog closure, not physical output.

### Semantic boundary

| Stage | Observable by current server? | Current recorded meaning |
|---|:---:|---|
| Print requested | Yes | Recorded as `printed` |
| HTML rendered/served | Yes | Recorded as download plus `printed` |
| Browser dialog invoked | No direct acknowledgement | Not distinguished |
| Dialog closed/cancelled | No | Not distinguished |
| Physical print confirmed | No | Cannot be proven |

Refresh/retry of the GET invokes `recordPrint()` again and therefore adds another print activity; the idempotency-key string in the operation context does not prevent the explicit activity call from representing each request.

- **Final status:** **CONFIRMED BUG**.
- **Evidence basis:** The incorrect ordering is fully determined before the HTTP response and does not require a physical printer to prove. The server labels an observed request/serve event as `printed` before browser outcome exists.
- **Impact:** False-positive print/reprint history and compliance evidence when the popup is closed, the dialog is cancelled, rendering fails client-side, or the URL is refreshed.
- **Conceptual recommendation:** Record `print_requested`/`print_view_served` on GET. If needed, accept a separate CSRF-protected client acknowledgement for `dialog_completed`; never claim physical print confirmation without printer telemetry.
- **Confidence:** High.

## 6. Finding C — Legacy GET Side Effects

### ERP-V24-004-F003

- **Existing classification:** POTENTIAL RISK / Medium.
- **Verification performed:** route/controller/service trace and replay of existing registry/print-history tests.

### Side-effect inventory

| GET endpoint | Persistent effect |
|---|---|
| `prints.preview` | Ensures document registry; stores PDF if absent; for customer return, records generated + previewed audit events |
| `prints.html` | Ensures registry; stores PDF if absent; for customer return, records generated audit event |
| `prints.pdf` | Ensures registry; stores supplied/generated PDF; for customer return, records generated + PDF-export audit events |
| `prints.excel` | Ensures registry/PDF; writes print-history export record; customer-return generated + Excel-export audit events |

Source locations: GET routes at `routes/master.php:57-60`; handlers at `PrintController.php:37-116`; registry/storage at `PrintController.php:225-248`.

Existing tests provide direct evidence:

- `DocumentRegistryTest::test_print_preview_registers_document_metadata_and_pdf_storage` passed.
- `DocumentRegistryTest::test_print_activity_updates_registry_print_count_and_history` passed.
- `PrintHistoryTest::test_customer_return_note_print_and_reprint_are_recorded_in_document_print_history` passed.
- Combined relevant result: 3 tests and 45 assertions for registry/history behavior.

### Idempotency and repetition

- Registry creation is intentionally stabilized by `ensureFromPrintDocument()`.
- PDF storage is guarded by `if (! $registry->storageExists())`, so an existing artifact is not rewritten on every request.
- Customer-return generation/preview/export audit calls represent each request and may add history on repetition.
- Print count itself is updated through explicit POST activity/reprint flows, not merely every legacy preview GET.

- **Final status:** **NOT A BUG / EXPECTED BEHAVIOR**.
- **Severity reassessment:** Medium → **Low residual design risk**.
- **Reason:** Existing test names and assertions explicitly establish registration-on-preview and audit-on-export as the intended DMS workflow. The prior finding correctly identified non-read-only GET behavior, but no contradiction with the existing business contract was found.
- **Residual risk:** HTTP safe-method semantics remain surprising; prefetch/retry can create access/generation audit noise, particularly for customer-return documents.
- **Conceptual recommendation:** Document the intentional command-on-GET contract. In a future architecture change, consider POST generation followed by immutable GET retrieval.
- **Confidence:** High.

## 7. Finding D — Pagination Filter Retention

### ERP-V24-004-F004

- **Existing classification:** POTENTIAL RISK / Low.
- **Verification performed:** controller trace plus isolated Laravel paginator URL experiment with no database.
- **Expected:** Following `next_page_url` after filtering retains `status`, `document_type_code`, `branch_id`, and `per_page`.
- **Actual backend:** Filters are applied at `DocumentPlatformController.php:28-36`; pagination at line 39 calls plain `paginate(...)` without `withQueryString()` or `appends()`.

Observed paginator output:

```text
Current behavior:
http://erp.test/document-platform?page=2

With explicit appended filters:
http://erp.test/document-platform?status=issued&document_type_code=REGULAR_DRUG_ORDER&branch_id=7&per_page=25&page=2
```

This experiment used only an in-memory `LengthAwarePaginator`; no application/database data was read or written.

- **Final status:** **CONFIRMED BUG**.
- **Severity:** **Low** retained.
- **Impact:** A client that follows server-generated pagination URLs loses all active filters on page 2. The page query itself filters correctly when the client reconstructs parameters, so data integrity and authorization are unaffected.
- **Scope:** Current Document Platform index JSON and any future consumer relying on its links. No active first-party UI consumer was located during verification.
- **Conceptual recommendation:** Preserve the request query in paginator links and assert combined-filter navigation.
- **Confidence:** High.

## 8. Reproduction Evidence

### Automated replay

```text
PASS Tests\Feature\DocumentRegistryTest
  2 tests, 38 assertions

PASS Tests\Feature\PrintHistoryTest
  1 test, 7 assertions

PASS Tests\Feature\DocumentPlatformTest
  1 test, 7 assertions

Total: 4 tests, 52 assertions, all PASS
```

These tests were existing tests and were not changed. They ran on SQLite `:memory:`.

### Static/deterministic evidence

- A: separate middleware contract exists, but the UI preview is gated by and routed through download.
- B: `recordPrint()` executes before response delivery and browser dialog invocation.
- C: legacy GET writes are explicit and tested as intended behavior.
- D: observed paginator URL excludes filters unless explicitly appended.

No browser screenshot or physical-printer observation was produced.

## 9. Final Classification

| Finding ID | Final status | Key reason |
|---|---|---|
| ERP-V24-004-F002 | LIKELY BUG | Strong contract/wiring mismatch; browser role scenario unavailable |
| ERP-V24-004-F001 | CONFIRMED BUG | Server records `printed` before browser outcome can exist |
| ERP-V24-004-F003 | NOT A BUG / EXPECTED BEHAVIOR | Existing DMS tests explicitly require registration/storage on preview/export |
| ERP-V24-004-F004 | CONFIRMED BUG | Actual paginator URL drops filters |

## 10. Severity Reassessment

| Finding | Previous severity | Final severity | Rationale |
|---|---|---|---|
| F002 | Medium | Medium | Blocks valid granular workflow; no unauthorized access |
| F001 | Medium | Medium | Audit correctness affected; no financial/inventory mutation |
| F003 | Medium | Low residual risk | Behavior is intentional/tested; risk is HTTP semantics/history noise |
| F004 | Low | Low | Navigation/filter state only; no active consumer identified |

No Critical or High issue was found.

## 11. Recommended Fix Priority

1. **P1 — F001:** Correct audit semantics so request/render is not labeled physical print success.
2. **P1 — F002:** Align embedded preview with `regulatory.resolve` and retain independent download control.
3. **P2 — F004:** Preserve filter parameters in paginator links.
4. **P3 — F003:** Document the intentional legacy GET mutation contract; consider command/query separation only in a planned compatibility change.

These are conceptual recommendations, not implementation authorization.

## 12. Verification Gaps

- Resolve-only/download-only role matrix was not executed in a browser.
- Browser popup blocking, print cancellation, `beforeprint`/`afterprint`, and refresh were not observed live.
- Physical print success cannot be proven by browser events and was not tested.
- Legacy repeated customer-return preview audit counts were not separately replayed beyond existing tests.
- Document Platform pagination had no live first-party UI consumer to navigate; URL behavior was verified at framework level.

Because Finding A remains without browser reproduction, final status is **PARTIAL VERIFICATION**.

## 13. Files Inspected

- `PROJECT_BASELINE/EDD/ERP-V24-004_ENTERPRISE_EXPLORATORY_SYSTEM_UI_AUDIT.md`
- `routes/master.php`
- `app/Http/Controllers/Master/DocumentPlatformController.php`
- `app/Http/Controllers/Printing/PrintController.php`
- `app/Services/DocumentPlatform/Application/DocumentPlatformService.php`
- `app/Services/Master/DocumentRegistryService.php`
- `app/Models/DocumentPlatformDocument.php`
- `resources/views/master/purchases/index.blade.php`
- `public/js/modules/purchase.js`
- `public/js/modules/print-engine.js`
- `tests/Feature/DocumentPlatformTest.php`
- `tests/Feature/DocumentRegistryTest.php`
- `tests/Feature/PrintHistoryTest.php`
- `tests/Feature/RegulatoryEngineTest.php`

## 14. Confirmation of No Source Changes

- No application source was edited.
- No automated test was added or modified.
- No migration, schema, configuration, dependency, role, permission, or seeder was changed.
- No development/production database was accessed or modified.
- No real transaction, email, payment, webhook, printer job, or external operation was triggered.
- The only file added by this verification is this report.

## 15. Final Decision

### PARTIAL VERIFICATION

All four findings were inspected with traceable evidence. Two are confirmed bugs, one remains a likely bug pending browser role reproduction, and one is expected behavior with a documented residual HTTP-design risk.

Acceptance checklist:

| Requirement | Result |
|---|:---:|
| Four findings checked | PASS |
| Confirmed findings separated from assumptions | PASS |
| Technical evidence documented | PASS |
| Limitations documented | PASS |
| Follow-up priority established | PASS |
| Report created | PASS |
| No source/test implementation change | PASS |
| No operational database modification | PASS |
| No external transaction | PASS |
| Complete verification | PARTIAL — browser role scenario unavailable |
