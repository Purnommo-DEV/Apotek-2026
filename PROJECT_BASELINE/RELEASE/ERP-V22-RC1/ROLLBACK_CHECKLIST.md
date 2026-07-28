# ERP-V22-RC1 Rollback Checklist

Document status: COMPLETE. Rollback execution requires an incident/change
record and two-person approval.

## 1. Rollback Trigger

Rollback is required when one or more conditions occur:

- Application cannot boot or readiness remains unhealthy after controlled
  remediation.
- Migration fails or produces a verified schema inconsistency.
- Authentication, authorization, financial posting, inventory mutation,
  numbering, queue, storage, or audit has a Critical integrity failure.
- HTTP 500 or failed-job volume exceeds the approved traffic threshold.
- Recovery, backup, or rollback prerequisites cannot be verified.

Do not rollback merely for a cosmetic issue when rollback would destroy valid
post-deployment transactions. After business traffic starts, database rollback
or restore requires incident commander, database owner, finance owner, and
operations approval.

## 2. Immediate Containment

```bash
php artisan down --retry=60
```

- [ ] Stop new web traffic.
- [ ] Stop queue workers without discarding in-flight job evidence.
- [ ] Record incident time, deployed tag, archive checksum, latest transaction
  time, queue state, failed jobs, logs, and database connection state.
- [ ] Preserve the failed release directory and logs as read-only evidence.
- [ ] Do not run `migrate:fresh`, truncate, or manual SQL repair.

## 3. Select Rollback Type

### Application-Only Rollback

Use when schema and data are valid and the previous application version is
compatible.

- [ ] Deploy the previously approved immutable tag/archive.
- [ ] Restore the previous `.env` reference without copying secrets into source.
- [ ] Run `composer install --no-dev --prefer-dist --optimize-autoloader
  --no-interaction`.
- [ ] Restore the previous verified `public/build`.
- [ ] Run `php artisan optimize`.
- [ ] Restart queue workers.

### Full Recovery-Point Restore

Use when database or managed storage must return to the pre-deployment recovery
point.

```bash
php artisan system:backup-restore /absolute/server/path/recovery-set.zip --no-interaction
php artisan system:recovery-reconcile --no-interaction
```

- [ ] Confirm the selected recovery-set ID and checksum match pre-deployment
  evidence.
- [ ] Confirm the archive is on a server-side private path.
- [ ] Confirm active business traffic and queue workers are stopped.
- [ ] Restore database and managed storage as one recovery point.
- [ ] Confirm reconciliation reports no unfinished operation.
- [ ] Verify identity sequences before allowing new inserts.

### Migration Rollback

Migration rollback is not the default production strategy.

- [ ] It may be considered only before traffic, when the exact migration batch
  is known, no dependent data exists, and migration `down()` behavior has been
  reviewed.
- [ ] Otherwise use application-only rollback with compatible schema or restore
  the full verified recovery point.
- [ ] Never drop Regulatory or Document Platform tables after records have been
  issued or archived.

## 4. Post-Rollback Verification

- [ ] Application version and source tag equal the approved previous release.
- [ ] `/health/live` and `/health/ready` return HTTP 200.
- [ ] Migration status matches the selected rollback strategy.
- [ ] Login and RBAC pass.
- [ ] Stock snapshots reconcile with movement ledger.
- [ ] Financial records reconcile with source transactions.
- [ ] Document number uniqueness remains intact.
- [ ] Queue, failed jobs, scheduler, storage, and cache are healthy.
- [ ] Backup checksum and recovery operation status remain auditable.
- [ ] Regulatory authoritative and sandbox flags remain false.

## 5. Traffic and Closure

```bash
php artisan up
```

- [ ] Resume traffic only after technical, database, security, finance,
  inventory, and operations owners sign verification.
- [ ] Record rollback start/end, RTO, recovered data timestamp, actual RPO,
  transaction disposition, and approvers.
- [ ] Publish incident communication and retain evidence.
- [ ] Open a new release candidate for any source, dependency, schema, or build
  change. Do not retag RC1.
