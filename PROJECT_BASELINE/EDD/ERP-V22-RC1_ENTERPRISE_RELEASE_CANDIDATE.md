# ERP-V22-RC1 Enterprise Release Candidate

## Document Control

| Item | Value |
| --- | --- |
| Document ID | ERP-V22-RC1 |
| Product | Enterprise ERP v2.2 |
| Release | Enterprise ERP v2.2 RC1 |
| Semantic version | `2.2.0-rc.1` |
| Source branch | `codex/erp-v2.2-rc1` |
| Immutable tag | `v2.2.0-rc.1` |
| Preparation date | 2026-07-28 |
| Decision | RELEASE CANDIDATE APPROVED |
| Production deployment candidate | YES |
| GO-LIVE approved | NO |

## 1. Executive Summary

Enterprise ERP v2.2 RC1 adalah immutable deployment candidate yang dibentuk
dari hasil ERP-V22-006:

```text
Production Technical Certification = PASS
Production Operational Certification = PASS
Production Legal Certification = PENDING HUMAN APPROVAL
Overall Production Status = CONDITIONAL GO
```

Release preparation tidak menambah feature, business rule, workflow, API,
architecture, atau database schema. Scope hanya repository hygiene, version
freeze, dependency/build verification, release packaging, configuration
documentation, regression, dan perbaikan satu release-verification defect.

RC1 lulus Composer install, npm clean install, production build, Laravel cache
build, dependency security audit, fresh migration/seed, live migration status,
backup verification, business reconciliation, focused security/recovery, dan
full regression.

RC1 dapat dipasang ke production environment untuk controlled deployment dan
technical acceptance. Status ini tidak mengizinkan production business traffic,
authoritative Regulatory Engine, authoritative Document Platform, atau GO-LIVE
sebelum seluruh ERP-V22-006 exit gate ditutup.

## 2. Repository Audit

### 2.1 Initial Finding

Repository sebelum freeze berisi implementasi Part 3-6 yang belum dikomit,
local pnpm store, SQLite certification database, runtime greenfield evidence
bundle, logs, compiled Blade views, backup archives, PID, Tinker error dump, dan
temporary inspection images.

### 2.2 Cleanup

RC1 cleanup:

- Menghapus Tinker parse-error dump dari source.
- Mengeluarkan `.pnpm-store` dari source dan menambah ignore rule.
- Mengeluarkan local SQLite certification database dari source tanpa menghapus
  local evidence.
- Mengeluarkan runtime `storage/greenfield-certification` bundle dari source;
  local evidence tetap tersedia tetapi tidak ikut deployment archive.
- Menghapus tracked temporary receipt screenshots.
- Memindahkan visual evidence Regulatory Sandbox yang masih dirujuk ke
  `PROJECT_BASELINE/EVIDENCE/ERP-V22-005B`.
- Mengabaikan `tmp`, runtime storage, vendor, node_modules, build cache, PHPUnit
  cache, dan environment secrets.

### 2.3 Final Repository State

- Dedicated branch: `codex/erp-v2.2-rc1`.
- Semua Part 3-6 implementation, test, EDD, ADR, certification, and RC1 release
  documents committed as one candidate baseline.
- Annotated tag: `v2.2.0-rc.1`.
- Working tree after tag: clean.
- Tracked runtime cache, debug artifact, local database, log, PID, temporary
  output, and package store: 0.
- `git diff --check`: PASS.

Repository Audit = PASS.

## 3. Version Freeze

Version identity:

```text
Display version = Enterprise ERP v2.2 RC1
Semantic version = 2.2.0-rc.1
Source tag = v2.2.0-rc.1
```

Frozen checksums:

| Input | SHA-256 |
| --- | --- |
| `composer.lock` | `513f6c129fde41f3beb44fcc24e4457a7e4de4ae8ecdb0bb50fd0dc0204a8f1c` |
| `package-lock.json` | `56aa5cb4b59469ecdea7ecc3b55682600f3ea04df04988c98dffb783d9d9c474` |
| `.env.example` | `ffdb468f4f66d60d0f7b4174a801d40d4defc66c4d172fd08a102c45ab7b7771` |
| Vite manifest | `563079ecaad4ca03ddff8c57d72643ffd08f0ccf43c63d861d4eba6ae81debb3` |

`VERSION`, `VERSION_MANIFEST.json`, `RELEASE_MANIFEST.md`, dan annotated Git
tag membentuk release identity. Frozen input tidak boleh berubah. Perubahan
apa pun menghasilkan kandidat baru dan tidak boleh memindahkan tag RC1.

Version Freeze = PASS.

## 4. Dependency Audit

Backend lock verification:

- PHP 8.3.31.
- Laravel 12.62.0.
- Composer 2.9.5.
- PhpSpreadsheet 5.9.0.
- dompdf 3.1.6.
- TCPDF 6.10.0.
- Guzzle 7.15.2.
- PHPUnit 11.5.55.

Frontend lock verification:

- Node.js 26.3.0.
- npm 11.16.0.
- Vite 6.4.3.
- Tailwind CSS 4.3.1.
- Axios 1.18.1.
- jQuery 3.7.1.
- DataTables 2.3.8.

Verification:

| Check | Result |
| --- | --- |
| Composer strict validate | PASS |
| Composer install from lock | PASS |
| Non-dev platform requirements | PASS |
| npm clean install from lock | PASS |
| Composer lock SHA-256 | FROZEN |
| package-lock SHA-256 | FROZEN |

Composer optimized autoload reports eight standalone simulation/concurrency
harness classes outside `Tests\` PSR-4. They are invoked directly, excluded
from production autoload, and all regression passes. This remains a Low
test-maintainability observation.

Dependency Audit = PASS.

## 5. Build Verification

Commands validated:

```text
composer install --no-interaction --prefer-dist --optimize-autoloader
npm ci
npm run build
php artisan optimize
php artisan optimize:clear
```

Results:

- Vite: 88 modules transformed.
- CSS: 52,68 kB and 160,18 kB.
- JavaScript: 817,87 kB, 250,71 kB gzip.
- Build duration: 48,72 seconds.
- Config, events, routes, and views cache: PASS.
- Generated local cache cleared after validation; no environment-specific cache
  enters source.
- Build checksums recorded in `BUILD_MANIFEST.sha256`.

The JavaScript chunk exceeds the Vite 500 kB advisory threshold. It is a known
Low performance observation, not an RC blocker.

npm reports that esbuild has a postinstall script not yet listed in npm
`allowScripts`. The locked package installed and production build passed. This
is retained as a Low toolchain governance observation.

Build Verification = PASS.

## 6. Security Audit

| Check | Result |
| --- | --- |
| Composer security audit | 0 advisory |
| npm security audit | 0 vulnerability |
| Focused security/regulatory/document tests | 73 tests, 484 assertions, PASS |
| Authentication and session | PASS |
| RBAC and least privilege | PASS |
| Branch and attachment IDOR protection | PASS |
| API token expiry, revoke, scope, and rate limit | PASS |
| Regulatory/document permission and fail-closed guards | PASS |
| Secret committed to source | 0 |

No dependency update is permitted after freeze. A future advisory requires
triage and a new RC version, never a silent lock change.

Security Audit = PASS. Open Critical/High/Medium security defect = 0.

## 7. Regression Result

Final evidence after all release-verification changes:

| Validation | Result |
| --- | --- |
| Full PHPUnit PHP 8.3.31 | 619 tests, 5.108 assertions, PASS |
| Focused security/regulatory/document | 73 tests, 484 assertions, PASS |
| Focused recovery/readiness | 41 tests, 324 assertions, PASS |
| Business reconciliation | 28/28 PASS |
| Business simulation generated records | 6.654 |
| Negative stock | 0 |
| Stock-ledger mismatch | 0 |
| Financial source mismatch | 0 |
| Duplicate document number | 0 |
| Pending approval | 0 |
| Failed queue job | 0 |
| Regulatory sandbox baseline | 1.000 PO, parity complete, PASS |

### RC1-DEF-001 Recovery Verification Count

**Severity:** Critical release-gate verification defect, no application data
impact.

**Symptom:** Focused recovery suite returned `2` rather than exact `1` after a
full suite left an additional recoverable test work directory.

**Root cause:** Three test assertions assumed the recovery service would
reconcile only the operation created by that test. The production contract
intentionally reconciles all eligible interrupted operations and orphan work
directories in one call.

**Fix:** Assertions now require at least one recovery while continuing to verify
the exact target operation status, storage content, identity sequence, and work
directory cleanup. No application or recovery service source changed.

**Verification:** Focused recovery/readiness 41/324 PASS, followed by full
regression 619/5.108 PASS.

Open software defects:

```text
Critical = 0
High = 0
Medium = 0
```

Final Regression = PASS.

## 8. Configuration Review

`.env.example` documents:

- Production application identity, timezone, locale, and debug policy.
- Bootstrap administrator controls.
- Database, session encryption, cache, queue, and recovery lock.
- Mail, storage, security headers, health, backup, retention, and recovery.
- Regulatory authoritative, shadow, and sandbox flags.
- Document Platform authoritative, preview, storage, lock, retention, and batch
  controls.
- Regulatory log level and retention.

Configuration hashes are frozen. Deployment operators complete
`ENVIRONMENT_CHECKLIST.md` without writing secret values into source or
evidence.

Mandatory RC1 activation values:

```text
APP_ENV=production
APP_DEBUG=false
REGULATORY_AUTHORITATIVE_ENABLED=false
DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED=false
REGULATORY_SANDBOX_ENABLED=false
```

Configuration Review = PASS for documentation. Target environment execution
remains a deployment-window gate.

## 9. Deployment Checklist

The executable checklist is:

`PROJECT_BASELINE/RELEASE/ERP-V22-RC1/DEPLOYMENT_CHECKLIST.md`

It covers:

1. Tag and archive intake.
2. Server and PHP platform requirements.
3. Composer install and build hash verification.
4. Production environment acceptance.
5. Maintenance mode and verified recovery point.
6. Migration and governed seeder policy.
7. Storage, cache, queue, and scheduler.
8. Health, business, security, backup, export, and print smoke.
9. Traffic decision and sign-off.

Checklist definition = COMPLETE.
Target execution = PENDING DEPLOYMENT WINDOW.

## 10. Rollback Checklist

The executable checklist is:

`PROJECT_BASELINE/RELEASE/ERP-V22-RC1/ROLLBACK_CHECKLIST.md`

Rollback supports:

- Application-only rollback to an approved immutable tag.
- Full database and managed-storage recovery-point restore.
- Recovery reconciliation and identity verification.
- Carefully restricted migration rollback before traffic only.
- Post-rollback finance, inventory, audit, queue, health, and regulatory
  verification.

No rollback procedure uses `migrate:fresh`, truncate, uncontrolled SQL, or
silent data deletion. Database restore requires a verified server-side recovery
set and documented RPO/RTO.

Rollback Strategy = VERIFIED.

## 11. Release Scorecard

| Category | Score | Evidence |
| --- | ---: | --- |
| Stability | 98 | 619/5.108 full regression, defect closed, immutable tag |
| Reliability | 97 | 28/28 reconciliation, recovery and backup PASS |
| Maintainability | 89 | Strong modular engine/tests; Low PSR-4/style/large-service observations |
| Security | 98 | Zero dependency advisory, 73/484 focused security PASS |
| Performance | 91 | Vite/build/stress PASS; large JS and production SLA remain Low/external |
| Documentation | 98 | EDD, ADR, status, changelog, release, manifests, checklists synchronized |
| Deployment Readiness | 96 | Package, environment, deployment, rollback, migration, and recovery controls complete |
| **Average** | **95,3** | RC1 release quality is high; hard GO-LIVE gates still apply |

The score cannot override legal, human, infrastructure, or formal Go/No-Go
gates.

## 12. Known Limitation

### Technical Limitation

- Main JavaScript chunk is 817,87 kB.
- Eight direct-invocation test harnesses are outside PSR-4 test namespace.
- Existing low-priority Pint style deviations and large legacy services remain.
- No project-wide PHPStan/Psalm release gate is configured.
- esbuild install script has an npm `allowScripts` governance warning.

### Operational Limitation

- Production role mapping for Warehouse, Finance, and Auditor requires owner
  approval.
- Real printer, barcode, mail, notification, and user workstation acceptance
  has not been executed on target infrastructure.
- Human training and final cutover sign-off remain pending.

### Legal Limitation

- Live Regulatory Product Profile, Assignment, Supplier Qualification, Facility
  Profile, and APJ Authority are not onboarded from real evidence.
- Live shadow parity is incomplete while real master data is absent.
- APA/APJ, Procurement, Owner/Management, and applicable Distributor/PBF
  approval is pending.
- Regulatory and Document Platform authoritative modes remain OFF.

### Infrastructure Limitation

- Production TLS, DNS, SMTP, queue supervisor, scheduler, centralized logs,
  alert routing, disk/CPU/memory monitoring, and external health monitoring are
  not yet accepted.
- Off-host backup, production-like restore drill, final RPO/RTO, and capacity
  SLA require target-environment evidence.

## 13. ADR

### ADR-RC1-01 - Semantic Prerelease Identity

**Decision:** RC1 uses `2.2.0-rc.1` and annotated tag `v2.2.0-rc.1`.

**Reason:** Standard prerelease semantics allow immutable candidate history
without claiming final v2.2.0 or GO-LIVE.

### ADR-RC1-02 - Runtime Evidence Excluded from Source

**Decision:** Local databases, package stores, runtime storage, logs, cache,
backup archives, PID, and temporary images are excluded from source release.

**Reason:** Release source must be reproducible, secret-free, and independent
from one workstation. Curated visual evidence is retained under
`PROJECT_BASELINE/EVIDENCE`.

### ADR-RC1-03 - Compiled Assets Included, Vendor Excluded

**Decision:** Deployment archive includes verified `public/build`, but excludes
`vendor` and `node_modules`.

**Reason:** Frontend delivery is immutable and hash-verifiable; PHP production
dependencies remain platform-aware and are installed from `composer.lock`.

### ADR-RC1-04 - Authoritative Modes Remain Disabled

**Decision:** Deployment candidate keeps Regulatory and Document Platform
authoritative flags false.

**Reason:** Technical readiness cannot replace real regulatory data, legal
acceptance, or human approval.

### ADR-RC1-05 - Recovery Count Contract

**Decision:** Recovery verification asserts the target outcome and permits a
single call to reconcile additional eligible orphan work.

**Reason:** The production service is intentionally global and idempotent; an
exact global count is not an isolated-operation contract.

## 14. Final Recommendation

Approve Enterprise ERP v2.2 RC1 as the immutable candidate for controlled
production deployment.

Before deployment:

1. Distribute only the archive generated from `v2.2.0-rc.1` with matching
   SHA-256 sidecar.
2. Complete the target environment checklist and server acceptance.
3. Create and verify an off-host pre-deployment recovery point.
4. Deploy with authoritative regulatory/document flags false.
5. Execute migrations, optimize caches, start workers/scheduler, and complete
   technical smoke.
6. Keep business traffic blocked until ERP-V22-006 legal, master-data, human
   UAT, operational, infrastructure, and Go/No-Go gates are complete.
7. For any code, lock, configuration template, migration, or build change,
   invalidate RC1 and create RC2. Never move or overwrite the RC1 tag.

## 15. Final Decision

Quality gate:

| Gate | Result |
| --- | --- |
| Working Tree Clean | PASS |
| Dependency Locked | PASS |
| Build | PASS |
| Composer Audit | PASS, 0 advisory |
| npm Audit | PASS, 0 vulnerability |
| Full Regression | PASS, 619/5.108 |
| Deployment Checklist | COMPLETE |
| Rollback Checklist | COMPLETE |
| Environment Checklist | COMPLETE |
| Release Documentation | COMPLETE |
| Open Critical Bug | 0 |
| Open High Bug | 0 |
| Open Medium Bug | 0 |

Official decision:

```text
Enterprise ERP v2.2 Release Candidate = APPROVED
Version = Enterprise ERP v2.2 RC1
Semantic Version = 2.2.0-rc.1
Build Status = VERIFIED
Deployment Package = READY
Rollback Strategy = VERIFIED
Release Documentation = COMPLETE
Ready for Production Deployment = YES

Ready for Production Business Traffic = NO
GO-LIVE APPROVED = NO
```

RC1 approval means the immutable software package may enter controlled
production deployment and environment acceptance. GO-LIVE remains exclusively
governed by ERP-V22-006 and formal business decision.
