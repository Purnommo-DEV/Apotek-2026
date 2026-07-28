# ERP-V22-RC1 Production Environment Checklist

Document status: COMPLETE. Secret values are intentionally never recorded in
this document; operators record only PASS/FAIL and secret-manager references.

## Application

- [ ] `APP_NAME` is the approved company/product name.
- [ ] `APP_ENV=production`.
- [ ] `APP_DEBUG=false`.
- [ ] `APP_KEY` is unique, backed up securely, and inaccessible to application
  users.
- [ ] `APP_URL` uses the final HTTPS URL.
- [ ] `APP_TIMEZONE=Asia/Jakarta`.
- [ ] `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`,
  `APP_FAKER_LOCALE=id_ID`.
- [ ] Maintenance driver/store are reachable during deployment.
- [ ] Bcrypt rounds and API token TTL meet security policy.

## Bootstrap Administrator

- [ ] Initial admin name and approved corporate email are configured only when
  greenfield seeding is authorized.
- [ ] Initial admin password is generated in a secret manager, at least
  12 characters, single-use, and rotated at first login.
- [ ] Bootstrap values are removed or rotated after onboarding.

## Database

- [ ] MySQL version, collation, timezone, isolation, capacity, and backup policy
  are approved.
- [ ] `DB_HOST`, `DB_PORT`, `DB_DATABASE`, and least-privilege username are
  correct.
- [ ] Database password comes from a secret manager.
- [ ] TLS database connection is enabled where required.
- [ ] Connection, migration, transaction, lock, and restore smoke pass.

## Session, Cache, and Queue

- [ ] `SESSION_DRIVER=database`.
- [ ] `SESSION_ENCRYPT=true`.
- [ ] Secure, HTTP-only, SameSite cookie controls are active.
- [ ] Session domain and lifetime are approved.
- [ ] `CACHE_STORE=database` or an approved shared production store.
- [ ] Cache prefix is unique for this environment.
- [ ] `QUEUE_CONNECTION=database` or an approved durable queue.
- [ ] Recovery lock store/connection are isolated and reachable.
- [ ] Queue workers have supervised restart, retry, timeout, and alert policy.

## Filesystem and Storage

- [ ] `FILESYSTEM_DISK=local` maps to protected persistent storage.
- [ ] Sensitive documents remain private.
- [ ] Public storage link contains only approved public assets.
- [ ] Storage quota, disk alert, antivirus policy, ownership, and backup are
  approved.
- [ ] `storage` and `bootstrap/cache` are writable by the service account only.

## Mail and Notification

- [ ] SMTP host, port, encryption, username, password, sender address, and
  sender name are verified.
- [ ] Test email reaches the approved mailbox.
- [ ] WhatsApp or other notification credentials, callback URL, rate limit,
  and failure alert are verified when enabled.
- [ ] Production does not use the `log` mailer for required business delivery.

## Logging and Monitoring

- [ ] Application log stack, level, retention, and rotation are approved.
- [ ] Audit, API, printing, security, transaction, and regulatory log retention
  match policy.
- [ ] Central log shipping and correlation ID search pass.
- [ ] CPU, memory, disk, database, queue, failed job, HTTP error, backup
  freshness, and scheduler alerts reach on-call staff.
- [ ] `/health/live` and `/health/ready` are monitored from outside the host.

## Security Headers and TLS

- [ ] Frame, referrer, permissions, opener, HSTS, cookie, and CSRF controls
  match `.env.example`.
- [ ] TLS certificate chain, renewal, strong protocol/cipher, redirect, and
  domain validation pass.
- [ ] Firewall exposes only approved ports.
- [ ] Web server blocks `.env`, source metadata, private storage, logs, and
  backup paths.

## Backup and Recovery

- [ ] Daily backup and prune schedule are enabled.
- [ ] Retention days meet policy.
- [ ] Independent `BACKUP_SIGNING_KEY` is configured and escrowed.
- [ ] Backup storage includes approved off-host media.
- [ ] Recovery lock wait, transaction wait, poll, and quiet periods are
  reviewed.
- [ ] Restore drill, checksum, RPO, RTO, and operator escalation pass.

## Regulatory Engine

- [ ] `REGULATORY_AUTHORITATIVE_ENABLED=false`.
- [ ] `REGULATORY_SHADOW_ENABLED=true` only when approved for evidence capture.
- [ ] `REGULATORY_SANDBOX_ENABLED=false`.
- [ ] Sandbox Purchase Order count has no production effect.
- [ ] Real master, assignment, supplier, facility, APJ, legal source, and
  permissions remain subject to ERP-V22-006 exit gates.

## Document Platform

- [ ] `DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED=false`.
- [ ] Preview mode is enabled only for authorized users.
- [ ] Storage disk is private and persistent.
- [ ] Lock store is durable and shared across application nodes.
- [ ] Issue lock duration/wait, preview retention, and synchronous batch limit
  match approved values.
- [ ] PDF, XLSX, print, archive, and checksum storage capacity is approved.

## Web and Runtime

- [ ] PHP-FPM worker, timeout, upload, post size, memory, OPcache, and process
  restart settings are documented.
- [ ] Required PHP extensions pass `composer check-platform-reqs --no-dev`.
- [ ] Web server timeout supports approved PDF/export workloads.
- [ ] Scheduler runs every minute under one approved service account.
- [ ] Time synchronization and Asia/Jakarta business timestamps are verified.

## External Acceptance

- [ ] Printer and barcode devices pass on actual workstations.
- [ ] Browser desktop/tablet/mobile smoke passes.
- [ ] Network interruption and retry procedure is understood.
- [ ] Finance, warehouse, purchasing, cashier, pharmacist/APJ, owner, and
  auditor operational owners sign readiness.
- [ ] Security, infrastructure, database, backup, and incident owners sign
  readiness.
