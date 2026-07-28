# ERP-V22-RC1 Release Manifest

## Identity

| Item | Value |
| --- | --- |
| Product | Enterprise ERP |
| Display version | Enterprise ERP v2.2 RC1 |
| Semantic version | `2.2.0-rc.1` |
| Source branch | `codex/erp-v2.2-rc1` |
| Immutable source tag | `v2.2.0-rc.1` |
| Release date | 2026-07-28 |
| PHP baseline | 8.3.31 |
| Laravel | 12.62.0 |
| Decision | RC1 APPROVED, GO-LIVE NOT APPROVED |

The source commit is the commit resolved by annotated tag `v2.2.0-rc.1`.
The tag, archive SHA-256 sidecar, and this manifest are the immutable release
identity. A branch name alone is not an accepted deployment source.

## Frozen Inputs

| Input | SHA-256 |
| --- | --- |
| `composer.lock` | `513f6c129fde41f3beb44fcc24e4457a7e4de4ae8ecdb0bb50fd0dc0204a8f1c` |
| `package-lock.json` | `56aa5cb4b59469ecdea7ecc3b55682600f3ea04df04988c98dffb783d9d9c474` |
| `.env.example` | `ffdb468f4f66d60d0f7b4174a801d40d4defc66c4d172fd08a102c45ab7b7771` |
| `public/build/manifest.json` | `563079ecaad4ca03ddff8c57d72643ffd08f0ccf43c63d861d4eba6ae81debb3` |

Changing a frozen input invalidates RC1 and requires a new candidate version.

## Locked Backend Dependencies

| Package | Version |
| --- | --- |
| `laravel/framework` | 12.62.0 |
| `dompdf/dompdf` | 3.1.6 |
| `guzzlehttp/guzzle` | 7.15.2 |
| `phpoffice/phpspreadsheet` | 5.9.0 |
| `tecnickcom/tcpdf` | 6.10.0 |
| `endroid/qr-code` | 6.0.9 |
| `picqer/php-barcode-generator` | 3.2.4 |
| `yajra/laravel-datatables-oracle` | 12.7.2 |
| `phpunit/phpunit` | 11.5.55 |

## Locked Frontend Dependencies

| Package | Version |
| --- | --- |
| Vite | 6.4.3 |
| Tailwind CSS | 4.3.1 |
| Laravel Vite Plugin | 1.3.0 |
| Axios | 1.18.1 |
| jQuery | 3.7.1 |
| DataTables | 2.3.8 |
| Chart.js | 4.5.1 |
| SweetAlert2 | 11.26.25 |
| Select2 | 4.1.0 |
| Toastr | 2.1.4 |
| AutoNumeric | 4.10.10 |

## Build Artifact

The RC1 deployment archive contains the verified `public/build` output:

| Artifact | SHA-256 |
| --- | --- |
| `manifest.json` | `563079ecaad4ca03ddff8c57d72643ffd08f0ccf43c63d861d4eba6ae81debb3` |
| `assets/app-DH2v7iKQ.css` | `a98c733513a41308762cb708da4d5ad79388581068acc016b5b233fe9ea77407` |
| `assets/app-B5Rf3SDO.css` | `26a6f9ac862dcc25d832f9d69f0cd0822a0f4256bfcef36f5347bac41e9948e8` |
| `assets/app-DdhyqV8L.js` | `ebcb3517d7fd2d8e17490173b6a93e94d8d1daa4bb9c645d9f427b325cbf3ae5` |

`BUILD_MANIFEST.sha256` is the machine-verifiable copy of this table.

## Package Contents

Included:

- Application source resolved from tag `v2.2.0-rc.1`.
- All 72 migrations.
- Approved seeders.
- `composer.json` and frozen `composer.lock`.
- `package.json` and frozen `package-lock.json`.
- Production `.env.example`.
- Verified `public/build` assets.
- Release, deployment, rollback, environment, certification, EDD, and ADR
  documentation.

Excluded:

- `.env` and all secrets.
- `vendor` and `node_modules`.
- Local MySQL or SQLite data.
- `.pnpm-store`.
- PHPUnit caches and compiled Laravel caches.
- Runtime storage, logs, sessions, queues, backups, restore work directories,
  temporary PDFs, PID files, and local simulation bundles.
- Sandbox regulatory records.

The deployment host must install PHP production dependencies using the lock
file. Rebuilding frontend assets on the host is unnecessary when packaged
hashes pass.

## Verification Baseline

| Gate | Result |
| --- | --- |
| Composer validate/install | PASS |
| Platform requirements | PASS |
| npm clean install | PASS |
| Vite production build | PASS, 88 modules |
| Laravel optimize/cache build | PASS |
| Composer audit | 0 advisory |
| npm audit | 0 vulnerability |
| Fresh migration and seed | PASS, SQLite in-memory |
| Live migration status | 72 Ran, 0 pending |
| Full PHPUnit | 619 tests, 5,108 assertions, PASS |
| Business reconciliation | 28/28 PASS |
| Business simulation records | 6,654 |
| Backup checksum | PASS |
| Recovery focused regression | 41 tests, 324 assertions, PASS |

## Activation Boundary

RC1 is deployable with:

```text
REGULATORY_AUTHORITATIVE_ENABLED=false
DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED=false
REGULATORY_SANDBOX_ENABLED=false
```

These values may not be changed during deployment. Authoritative activation
requires a separate approved change after all ERP-V22-006 legal, master-data,
human UAT, environment, and Go/No-Go gates are closed.

## Archive Policy

The deployment archive is generated from immutable tag `v2.2.0-rc.1`, then the
verified `public/build` directory is added. The archive is distributed together
with a SHA-256 sidecar. Operators must reject an archive whose digest, tag, lock
hashes, or build hashes do not match this release manifest.
