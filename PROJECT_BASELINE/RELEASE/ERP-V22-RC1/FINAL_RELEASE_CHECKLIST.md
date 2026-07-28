# ERP-V22-RC1 Final Release Checklist

## RC1 Preparation Gate

- [x] Dedicated RC1 branch created.
- [x] Version frozen as `2.2.0-rc.1`.
- [x] Composer lock frozen and checksum recorded.
- [x] package-lock frozen and checksum recorded.
- [x] Environment template frozen and checksum recorded.
- [x] Build manifest and asset checksums recorded.
- [x] Composer validate and install passed.
- [x] Production PHP platform requirements passed.
- [x] npm clean install passed.
- [x] Vite production build passed.
- [x] Laravel optimize/cache build passed and local cache cleared afterward.
- [x] Composer audit returned zero advisory.
- [x] npm audit returned zero vulnerability.
- [x] Fresh migrate/seed passed on SQLite in-memory.
- [x] Live migration status showed 72 Ran and zero pending.
- [x] Latest live backup checksum verification passed.
- [x] Business reconciliation passed 28/28.
- [x] Full regression passed 619 tests and 5,108 assertions.
- [x] Focused security passed 73 tests and 484 assertions.
- [x] Focused recovery/readiness passed 41 tests and 324 assertions.
- [x] Release, deployment, rollback, environment, and version manifests are
  complete.
- [x] Runtime database, package store, logs, cache, backup, PID, and temporary
  images are excluded from source release.
- [x] Open software Critical, High, and Medium defects are zero.

## Immutable Source Gate

- [x] Release source is prepared on `codex/erp-v2.2-rc1`.
- [x] All RC1 source and documentation changes are committed together.
- [x] Annotated immutable tag is `v2.2.0-rc.1`.
- [x] Working tree is clean after commit and tag.
- [x] Deployment archive is generated from the tag.
- [x] Verified build assets are included.
- [x] Archive SHA-256 sidecar is generated.

The immutable-source checks describe and are validated against the final tagged
state. Any post-tag source change creates a different candidate and may not
reuse this tag.

## Production Deployment Execution Gate

The checklist definition is complete. These controls remain intentionally
unexecuted until a target deployment window exists:

- [ ] Target server and `.env` acceptance.
- [ ] Off-host backup and restore drill.
- [ ] Deployment smoke on production topology.
- [ ] Monitoring, alert, mail, printer, and barcode acceptance.
- [ ] Real regulatory master onboarding and live parity.
- [ ] APA/APJ, Procurement, Owner/Management, and applicable PBF sign-off.
- [ ] Formal Go/No-Go meeting.

## Decision Boundary

```text
Release Candidate Preparation = COMPLETE
Release Candidate Deployment Package = READY
Ready for Controlled Production Deployment = YES
Ready for Production Business Traffic = NO
GO-LIVE APPROVED = NO
```
