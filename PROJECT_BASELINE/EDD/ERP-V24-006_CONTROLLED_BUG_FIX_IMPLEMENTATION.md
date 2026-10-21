# ERP-V24-006 Controlled Bug Fix Implementation

**Date:** 21 October 2026

**Scope:** F001, F002, and F004 only

**Source reports:** `ERP-V24-004_ENTERPRISE_EXPLORATORY_SYSTEM_UI_AUDIT.md` and `ERP-V24-005_FOCUSED_BUG_VERIFICATION.md`

**Final decision:** **PASS**

## 1. Executive Summary

The three authorized defects were corrected with localized changes to the existing Document Platform controller, service, Purchase Order UI integration, and regression tests.

- F001 now records `print_requested` or `reprint_requested`. A served browser-print view is no longer recorded as `printed` or `reprinted`, and it does not increment the registry `print_count`.
- F002 now loads inline HTML through the dedicated resolve-authorized preview endpoint. Download links and the download endpoint remain independently protected by `regulatory.download`.
- F004 now retains active query parameters in generated paginator links while preserving the existing query, sort, response envelope, authorization, and branch scope.
- F003 and all legacy `PrintController` GET behavior were intentionally left unchanged.

Validation completed successfully: frontend production build PASS, targeted suite PASS (**38 tests / 354 assertions**), final focused workflow replay PASS (**1 test / 56 assertions**), and full PHPUnit regression PASS (**652 tests / 5,637 assertions**, 365.35 seconds) on SQLite `:memory:`.

## 2. Scope

Implemented:

1. F001 — correct Document Platform print-history semantics.
2. F002 — align operational-document inline preview with `regulatory.resolve`.
3. F004 — preserve Document Platform filters in paginator URLs.
4. Regression coverage for the actual server and permission contracts.

Not implemented:

- F003 legacy GET behavior changes.
- General print-engine, Document Platform, role, permission, responsive-layout, or purchase-workflow refactoring.
- Printer telemetry or physical-print confirmation.

## 3. F001 — Root Cause and Implementation

### Root cause

`GET document-platform/{document}/print` downloaded the HTML artifact and immediately called `DocumentPlatformService::recordPrint()`. That method wrote `printed` or `reprinted` before the response reached the browser. At that point the server knew only that the print view had been requested and served; it could not know whether a dialog opened, was cancelled, or produced physical output.

The registry adapter increments `print_count` only for the legacy actions `printed` and `reprinted`. Keeping those action names would therefore preserve both the false success claim and the misleading count.

### Implementation

- Added the explicit `recordPrintRequest()` service entry point.
- New events are `print_requested` and `reprint_requested`.
- Request metadata still records copy count, artifact ID/checksum, actor, correlation, and request time.
- Registry request activities remain auditable, but no longer increment `print_count` or update `last_printed_at`.
- The print controller action now calls `recordPrintRequest()` after the artifact is successfully read and before returning the response. This means the recorded fact is accurately limited to a successfully processed server request.
- The existing `recordPrint()` method remains as a backward-compatible delegate, but now has the same request semantics. This avoids breaking internal callers while preventing new false success records.
- The regulatory sandbox caller and current Document Platform tests use the explicit new method.

### History and first/reprint behavior

- Existing historical `printed` and `reprinted` rows are not deleted, renamed, or rewritten.
- Existing historical `print_count` and `last_printed_at` values are untouched.
- A normal request records `print_requested`; an explicitly marked reprint request records `reprint_requested` and still requires the existing reprint permission.
- Refresh/retry can produce another request activity, but cannot produce another physical-print-success claim.
- No browser acknowledgment was added because browser events cannot prove physical printer output.

## 4. F002 — Root Cause and Implementation

### Root cause

The backend already separated permissions:

- Prepare and preview: `regulatory.resolve`.
- Download: `regulatory.download`.

The Purchase UI nevertheless gated inline preview on `canDownloadOperationalDocument` and fetched `download_url`. A resolve-only user could prepare a document but could not view it inline.

### Implementation

- Exposed the existing `document-platform.preview` route template to the Purchase JavaScript configuration.
- Added an additive preview response contract: `GET .../preview?format=print_html` returns the rendered preview as `text/html` with `Content-Disposition: inline`.
- The normal preview endpoint behavior remains JSON when the new singular `format=print_html` response mode is not requested.
- Inline preview now uses the dedicated preview URL and is gated by the existing resolve/prepare capability.
- PDF/XLSX download actions still appear only with `regulatory.download` and still call the download endpoint.
- No permission definitions, role assignments, route middleware, branch scope, or document scope were weakened.

### Verified permission matrix

| Scenario | Result |
|---|---|
| Resolve + download | Inline preview PASS; direct download PASS |
| Resolve without download | Inline preview PASS; direct download 403 |
| Download without resolve | Inline preview 403 |
| No download | Download middleware remains enforced |
| Preview response | Inline HTML; not attachment/download contract |

## 5. F004 — Root Cause and Implementation

### Root cause

The index query applied `status`, `document_type_code`, and `branch_id`, and respected `per_page`, but plain `paginate()` generated navigation links without the request query string.

### Implementation

The existing paginator now calls `withQueryString()`. This preserves `status`, `document_type_code`, `branch_id`, `per_page`, and `page` in navigation URLs without changing:

- filter predicates;
- descending ID sort;
- page-size limits;
- authorization or accessible-branch global scope;
- JSON response schema;
- empty-state behavior.

The regression test follows the generated `next_page_url` and verifies both its parameters and the filtered records returned on page two.

## 6. F003 — Intentionally Unchanged

No changes were made to `PrintController`, legacy preview/export route methods, document-registry-on-preview behavior, storage behavior, customer-return audit history, export history, or the legacy print-engine contract.

F003 remains **NOT A BUG / EXPECTED BEHAVIOR**, with the previously documented Low residual HTTP-design risk. It is backlog material only and is not part of this implementation.

## 7. Files Changed by This Task

- `app/Http/Controllers/Master/DocumentPlatformController.php`
- `app/Services/DocumentPlatform/Application/DocumentPlatformService.php`
- `app/Services/Regulatory/Application/RegulatorySandboxSimulationService.php`
- `resources/views/master/purchases/index.blade.php`
- `public/js/modules/purchase.js`
- `tests/Feature/DocumentPlatformTest.php`
- `tests/Feature/RegulatoryEngineTest.php`
- `PROJECT_BASELINE/EDD/ERP-V24-006_CONTROLLED_BUG_FIX_IMPLEMENTATION.md`

The worktree contained substantial pre-existing ERP v2.3/v2.4 changes before this task. They were preserved. This list identifies files touched for ERP-V24-006, not a claim that every current diff hunk in those files originated in this task.

## 8. Tests Executed

### Syntax and frontend validation

| Command/check | Result |
|---|---|
| PHP lint — changed PHP controller/service/test files | PASS |
| `node --check public/js/modules/purchase.js` | PASS |
| `npm run build` | PASS — 88 modules transformed, built in 15.46s |

Vite emitted its existing advisory that a generated JavaScript chunk exceeds 500 kB. The build completed successfully; bundle splitting is unrelated to this scoped fix.

### Focused contract tests

The new/adjusted tests verify:

- request and reprint-request activity names;
- absence of new `printed`/`reprinted` claims;
- no registry print-count increase for requests;
- repeated print endpoint requests remain request events;
- resolve-only preview and download denial;
- download-only preview denial;
- resolve+download behavior;
- inline preview headers/content;
- combined paginator URL retention;
- actual filtering after following the next-page URL.

Initial focused regression:

```text
DocumentPlatformTest
DocumentRegistryTest
PrintHistoryTest
RegulatoryEngineTest

38 tests passed
354 assertions passed
Duration: 99.70s
```

After changing the existing official workflow regression to consume the dedicated preview endpoint, it was replayed:

```text
1 test passed
56 assertions passed
Duration: 7.58s
```

### Full regression

```text
652 tests passed
5,637 assertions passed
Duration: 365.35s
```

The suite used the project's isolated test configuration with SQLite `:memory:`. No development or production database was used.

## 9. Actual Test and Assertion Results

| Validation layer | Tests | Assertions | Result |
|---|---:|---:|---|
| Targeted relevant suite | 38 | 354 | PASS |
| Final focused official workflow replay | 1 | 56 | PASS |
| Full PHPUnit suite | 652 | 5,637 | PASS |
| Frontend production build | n/a | n/a | PASS |

The focused replay overlaps with the named test in the broader runs and must not be added to produce an artificial unique-test total.

## 10. Compatibility Assessment

- Existing JSON preview clients remain supported.
- The inline HTML mode is additive and explicitly selected with `format=print_html`.
- Existing download URLs and attachment semantics remain unchanged.
- Existing `recordPrint()` callers remain source-compatible through delegation.
- Old `printed`/`reprinted` history and counters remain readable and unchanged.
- New request activities intentionally do not count as successful physical prints.
- Existing first/reprint permission checks remain active.
- Branch scoping, route model binding, lifecycle rules, signatures, snapshots, registry publishing, and business data are unchanged.
- Full regression found no Document Platform, legacy registry, PrintHistory, procurement, inventory, finance, or authorization regression.

## 11. Database and Schema Migration Status

- Migration added: **No**.
- Schema changed: **No**.
- Data migration/backfill: **No**.
- Historical rows rewritten: **No**.
- Seeder, role, permission, configuration, or dependency changed by this task: **No**.
- Operational database accessed or modified: **No**.

The existing free-form activity action column supports the new event names without schema changes.

## 12. Git Diff Review

Task-scoped review confirmed:

- Changes are limited to F001, F002, F004, their regression tests, and this report.
- No `PrintController` or legacy GET endpoint change was made.
- No route middleware or permission definition was removed.
- No migration, seeder, dependency, template layout, or production configuration change was made.
- `git diff --check` completed without whitespace errors.
- Pre-existing unrelated working-tree changes were not reverted, overwritten, or included as opportunistic fixes.

## 13. Known Limitations

- No physical printer or printer telemetry was used. The implementation deliberately does not claim physical output.
- Browser popup blocking, browser print-dialog cancellation, and real `window.print()` interaction were not replayed.
- No browser automation session was available for a visual role-matrix replay.
- The permission matrix, response contract, JavaScript wiring, and route behavior were verified through backend feature tests, source checks, and the production frontend build.
- Vite's large-chunk warning remains an unrelated existing optimization opportunity.

## 14. Browser Verification Status

**NOT PERFORMED.**

No claim of browser-level verification is made. Automated backend tests prove authorization and response behavior; JavaScript syntax/build proves compilation, but does not replace live browser interaction.

## 15. Final Acceptance Decision

### PASS

| Acceptance criterion | Result |
|---|:---:|
| F001 no longer claims unproven print success | PASS |
| Print/reprint request history uses consistent factual semantics | PASS |
| Refresh/retry cannot create a new physical-success claim | PASS |
| Existing history remains readable and untouched | PASS |
| F002 inline preview follows resolve permission | PASS |
| Download remains protected by download permission | PASS |
| No unauthorized preview/download access introduced | PASS |
| F004 retains all active pagination filters | PASS |
| Page-two query behavior remains filtered | PASS |
| Relevant automated regression | PASS |
| Full PHPUnit regression | PASS — 652 / 5,637 |
| F003 unchanged | PASS |
| No schema/database/destructive change | PASS |
| Git diff reviewed | PASS |
| Browser verification | NOT PERFORMED — documented limitation |

ERP-V24-006 satisfies the authorized implementation scope. F001, F002, and F004 are fixed; F003 is preserved; no unrelated refactoring was performed.
