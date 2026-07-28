# ERP-V22-RC1 Deployment Checklist

Document status: COMPLETE. Execution status remains environment-specific and
must be signed during the deployment window.

## 1. Release Intake

- [ ] Confirm approved source tag is exactly `v2.2.0-rc.1`.
- [ ] Verify deployment archive SHA-256 against its sidecar.
- [ ] Verify `VERSION` contains `2.2.0-rc.1`.
- [ ] Verify lock and build hashes against `RELEASE_MANIFEST.md`.
- [ ] Confirm no `.env`, database, log, backup, session, or sandbox data exists
  inside the archive.
- [ ] Record release approver, deployment lead, database lead, rollback owner,
  start time, and change-ticket ID.

## 2. Server Prerequisite

- [ ] PHP CLI/FPM is 8.3.x and matches the approved server baseline.
- [ ] `composer check-platform-reqs --no-dev` passes.
- [ ] Web server document root points to `public`.
- [ ] Database connection uses an approved least-privilege account.
- [ ] Queue worker and scheduler service definitions are installed.
- [ ] Writable ownership is limited to `storage` and `bootstrap/cache`.
- [ ] TLS certificate, DNS, firewall, NTP, timezone, disk, CPU, memory, and
  monitoring checks pass.

## 3. Package Installation

Execute from the release directory:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan package:discover --ansi
```

- [ ] Composer installs exactly from `composer.lock`.
- [ ] No dependency update command is used.
- [ ] `public/build/manifest.json` and three asset hashes pass
  `BUILD_MANIFEST.sha256`.
- [ ] `npm install`, `npm update`, and asset rebuilding are not run on the
  production host unless an approved CI rebuild is required.

## 4. Environment

- [ ] Complete every control in `ENVIRONMENT_CHECKLIST.md`.
- [ ] Generate a unique production `APP_KEY`; never reuse local/test keys.
- [ ] Set `APP_ENV=production` and `APP_DEBUG=false`.
- [ ] Keep both authoritative feature flags false.
- [ ] Keep regulatory sandbox false.
- [ ] Confirm no secret value is written to release documentation or logs.

## 5. Pre-Migration Recovery Point

```bash
php artisan down --retry=60
php artisan system:backup-create --no-interaction
```

- [ ] Latest backup status is `completed`.
- [ ] Backup archive exists and checksum verification passes.
- [ ] Copy recovery set to approved off-host storage.
- [ ] Record recovery-set ID, checksum, location, RPO timestamp, and restore
  owner before continuing.

## 6. Database

```bash
php artisan migrate:status
php artisan migrate --force --no-interaction
php artisan migrate:status
```

- [ ] Pre-migration status captured.
- [ ] All migrations complete without error.
- [ ] Final status shows 72 migrations Ran and 0 pending.
- [ ] No `migrate:fresh`, truncate, reset, or rollback command is used.

Seeder policy:

- [ ] Full `DatabaseSeeder` is used only for an explicitly approved greenfield
  bootstrap because it creates operational sample data.
- [ ] Existing production data is never reseeded with full `DatabaseSeeder`.
- [ ] Permission, role, policy foundation, regulatory master definition, and
  document template seeders run only under an approved data-change ticket.
- [ ] Real product regulatory assignment, supplier qualification, facility,
  and APJ evidence are onboarded through governed services, never fabricated by
  release scripts.

## 7. Storage and Cache

```bash
php artisan storage:link
php artisan optimize
```

- [ ] Private document storage is not web-accessible.
- [ ] Public storage link resolves to the intended target.
- [ ] Config, event, route, and view cache build succeeds.
- [ ] Cache/session/queue tables and connections are reachable.
- [ ] Release directories do not contain stale compiled files from another
  environment.

## 8. Worker and Scheduler

- [ ] Start or restart queue workers after code and migration completion.
- [ ] Configure scheduler to invoke `php artisan schedule:run` every minute.
- [ ] Confirm scheduled backup at 01:00, prune at 02:15, and recovery
  reconciliation every five minutes.
- [ ] Confirm queued jobs and failed jobs are both zero before traffic.

## 9. Smoke Validation

- [ ] `/up` returns success.
- [ ] `/health/live` returns HTTP 200.
- [ ] `/health/ready` returns HTTP 200 for database, cache, and storage.
- [ ] Login, forced password change, logout, and permission denial pass.
- [ ] Dashboard, Purchase Request, Purchase Order, receiving, supplier invoice,
  supplier payment, stock, POS, report, export, and print smoke pass.
- [ ] Backup creation and checksum verification pass.
- [ ] Regulatory preview remains non-authoritative and fail-closed without real
  master evidence.
- [ ] No HTTP 500, critical log, failed queue job, or unexpected warning is
  present.

## 10. Traffic Decision

```bash
php artisan up
```

- [ ] Application may leave maintenance mode only after technical smoke passes.
- [ ] Production business traffic remains blocked until ERP-V22-006 legal,
  operational evidence, human approvals, target environment acceptance, and
  formal Go/No-Go decision are complete.
- [ ] If any smoke or integrity check fails, keep maintenance mode active and
  execute `ROLLBACK_CHECKLIST.md`.

## 11. Sign-Off

- [ ] Deployment lead signs installed tag and archive hash.
- [ ] Database lead signs migration and backup evidence.
- [ ] Security lead signs environment and dependency evidence.
- [ ] Operations lead signs worker, scheduler, monitoring, and smoke evidence.
- [ ] Business owner records `DEPLOYED, TRAFFIC BLOCKED` or an independently
  approved GO-LIVE decision.
