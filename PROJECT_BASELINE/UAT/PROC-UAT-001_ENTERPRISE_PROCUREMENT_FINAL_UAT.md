# PROC-UAT-001 - Enterprise Procurement Final UAT

## Document Control

| Item | Value |
| --- | --- |
| Document | PROC-UAT-001 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Scope | Enterprise Procurement Final UAT, Go-Live Readiness, dan Production Stabilization |
| Application UAT | PASS |
| Strict Quality Gate | FAIL |
| Go-Live Recommendation | HOLD / NO-GO sementara |

## Post-UAT Resolution Note

Purchasing role blocker ditutup oleh ERP-PATCH-001 dan business findings ditutup oleh
ERP-PATCH-002. Procurement branch controls tetap PASS. ERP-CERT-001 menemukan branch
authorization gap pada API dan non-procurement modules, sehingga current production
decision tetap GO-LIVE HOLD. Lihat
`ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md` untuk status terkini.

## Executive Decision

Implementasi aplikasi lulus regression, performance profile, security dependency audit,
database rehearsal, export/document verification, dan responsive QA pada browser
Chromium-compatible. Lima defect yang ditemukan selama UAT telah diperbaiki dan
diverifikasi ulang.

PROC-UAT-001 tetap berstatus **FAIL pada strict quality gate** karena seluruh gate wajib
PASS sebelum go-live, sedangkan bukti berikut belum lengkap:

1. Role literal `purchasing` belum tersedia pada baseline role production.
2. Browser QA aktual pada Microsoft Edge dan Mozilla Firefox belum dijalankan.
3. Kredensial serta konektivitas SMTP production belum dapat diverifikasi dari local UAT.
4. Daemon queue, scheduler, monitoring/alerting, dan retensi backup off-host harus
   diverifikasi pada infrastructure production.

Keputusan ini bukan kegagalan business flow. Status aplikasi adalah **PASS**, sedangkan
aktivasi traffic production ditahan sampai semua deployment gate di atas ditutup.

## Scope And Guardrail

- Tidak ada fitur baru.
- Tidak ada perubahan business rule procurement.
- Tidak ada perubahan workflow atau approval lifecycle.
- Tidak ada perubahan kontrak API.
- Tidak ada migration baru untuk PROC-UAT-001.
- Perubahan dibatasi pada bug fix, branch authorization, stabilitas backup/seeder/test,
  konfigurasi contoh production, responsive shell, dan test coverage.

## Test Environment

| Area | Environment |
| --- | --- |
| Application | Laravel application, PHP 8.3 runtime |
| Local URL | `http://127.0.0.1:8001` |
| Database rehearsal | Isolated temporary SQLite database |
| Runtime health | Local configured MySQL, cache, storage |
| Browser | Codex in-app browser, Chromium-compatible |
| Viewports | 1440x900, 1280x800, 768x1024, 390x844 |

## UAT Phase Result

| Phase | Scope | Result | Evidence |
| --- | --- | --- | --- |
| 1 | Normal Procurement Flow | PASS | Purchase Request, Purchase Order, receive, Supplier Invoice, partial/full Supplier Payment, status, outstanding, audit, export, print, dan registry tercakup feature tests. |
| 2 | Over Delivery Flow | PASS | Over-receive wajib confirmation, audit exception, Supplier Return shortcut, return stock, Credit Note ledger, dan reconciliation net quantity tervalidasi. |
| 3 | Partial Payment | PASS | Fixture invoice Rp100.000 membuktikan pembayaran Rp40.000 menghasilkan outstanding Rp60.000, lalu pembayaran Rp60.000 menghasilkan status Lunas dan outstanding nol. Formula setara dengan skenario Rp15.000.000/Rp10.000.000/Rp5.000.000. |
| 4 | Overdue Invoice | PASS | Invoice overdue dan due-soon muncul pada KPI outstanding/aging; settlement memperbarui status dan outstanding. |
| 5 | Executive Dashboard | PASS | KPI lintas PR, PO, GR, invoice, payment, return, Credit Note, aging, supplier, trend, top product, low stock, filter, dan Quick Access tervalidasi. |
| 6 | Document | PASS | Preview, PDF, Excel, print, immutable version, registry, dan authorized download tervalidasi. |
| 7 | Audit | PASS | Create, update, approval, receiving exception, invoice, payment, return, Credit Note, export, dan print memiliki audit evidence. |
| 8 | RBAC | FAIL | Branch isolation dan anti-IDOR PASS; role `purchasing` tidak ada pada role baseline sehingga matriks yang diminta belum dapat dibuktikan lengkap. |
| 9 | Performance | PASS | Dashboard dan aggregation berada di bawah target 2 detik; jumlah query tetap 102 dari small ke large dataset. |
| 10 | Security Review | PASS | High branch IDOR/data-leak defect telah ditutup; dependency audit dan security controls lulus. |
| 11 | Production Hardening | FAIL | Application-level checks PASS; SMTP, daemon, monitoring, dan backup off-host memerlukan bukti environment production. |
| 12 | Database | PASS | Fresh migrate/seed, idempotent reseed, rollback/remigrate, FK, unique, soft delete, backup, dan restore lulus. |
| 13 | Browser QA | FAIL | Chromium-compatible responsive matrix PASS; Edge dan Firefox aktual belum tersedia pada environment UAT. |
| 14 | Final Regression | PASS | 384 tests passed, 2,897 assertions, 0 failure. |

## Business Flow Evidence

### Normal Flow

- Purchase Request tetap additive dan tidak membuat transaksi pembelian sebelum konversi.
- Purchase Request approved dapat dikonversi menjadi Purchase Order melalui service existing.
- Goods Receiving memperbarui stock, stock movement, receipt history, dan reconciliation.
- Supplier Invoice memakai Goods Receipt resmi serta menjaga identity dan item source.
- Supplier Payment memakai Supplier Debt dan Financial Recording existing.
- Settlement parsial dan penuh memperbarui invoice, payment history, outstanding, audit,
  dan dashboard tanpa duplicate debt.

### Over Delivery And Return

- Over delivery tanpa keputusan eksplisit ditolak oleh validation.
- Konfirmasi `accept_full` menyimpan quantity aktual dan audit delivery exception.
- Excess quantity menjadi sumber terkontrol untuk Supplier Return.
- Supplier Return mengurangi stock hanya pada lifecycle yang ditentukan.
- Credit Note registration, ledger, usage, balance, dan dashboard mengikuti return source.
- Reconciliation menghitung quantity netto setelah supplier return.

### Overdue And Dashboard

- Due-soon dan overdue invoice dihitung dari due date serta outstanding existing.
- KPI dan aging membaca source transaction, bukan summary table baru.
- Filter branch/date dan invalid branch access telah diuji.
- Dashboard tetap readonly dan tidak membuat financial atau inventory side effect.

## Bug Register

| ID | Severity | Finding | Resolution | Status |
| --- | --- | --- | --- | --- |
| SEC-001 | High | Procurement row, lookup, dan ledger belum konsisten membatasi cabang actor sehingga berisiko IDOR/data leakage lintas cabang. | Menambahkan reusable branch scope, policy guard, scoped controller option, source-payload validation, serta parent access pada Credit Note ledger/dashboard. | FIXED / VERIFIED |
| OPS-001 | High | Full database restore SQLite gagal menjaga foreign-key mode karena PRAGMA diubah di dalam transaction. | Memindahkan disable/enable foreign key ke luar transaction dan menambah round-trip restore test. | FIXED / VERIFIED |
| DB-001 | Medium | `AttendanceSeeder` dapat melanggar unique constraint saat full seed dijalankan ulang karena perbandingan date/datetime. | Menggunakan `whereDate`, `firstOrNew`, `fill`, dan `save`; idempotence test ditambahkan. | FIXED / VERIFIED |
| RBAC-001 | Medium | Role literal `purchasing` tidak tersedia; role aktif hanya admin-cabang, admin-pusat, apoteker, dokter, kasir, owner, super-admin, dan supervisor. | Tidak diubah selama UAT karena penambahan role/matriks permission memerlukan persetujuan governance terpisah. | OPEN / GO-LIVE GATE |
| TEST-001 | Low | Patient receivable test memakai tanggal absolut yang menjadi overdue seiring waktu. | Fixture diubah menjadi tanggal relatif terhadap waktu test. | FIXED / VERIFIED |
| UI-001 | Low | Topbar dapat terlalu padat dan judul terpotong pada viewport laptop/mobile. | Search/status/action visibility dan ukuran heading dibuat responsif. | FIXED / VERIFIED |

Tidak ditemukan defect Critical. Tidak ada defect High yang masih open.

## Regression Summary

| Verification | Result |
| --- | --- |
| Full feature/unit/integration suite | PASS: 384 tests, 2,897 assertions, 0 failure |
| Duration | 415 seconds |
| Procurement branch security | PASS: 4 tests, 55 assertions |
| Production readiness | PASS: 10 tests, 67 assertions |
| Attendance/seeder | PASS: 6 tests, 36 assertions |
| Targeted post-fix procurement regression | PASS: 21 tests, 185 assertions |
| Vite production build | PASS: 88 modules transformed |
| Changed PHP files, targeted Pint | PASS |
| Composer validate strict | PASS |
| `git diff --check` | PASS; two line-ending normalization warnings, no whitespace error |

Repo-wide Pint masih melaporkan style debt pada 31 file lain di worktree yang sudah
berubah sebelum scope UAT ini. UAT tidak melakukan mass-format karena berisiko
memperluas perubahan; semua PHP yang disentuh PROC-UAT-001 lulus targeted Pint.

Production build menghasilkan satu warning nonblocking: JavaScript chunk sekitar
817.7 kB (250.64 kB gzip). Tidak ada build failure atau runtime console error.

## Performance Summary

| Scenario | Result | Decision |
| --- | --- | --- |
| Local dashboard cold | 438.73 ms, 102 queries, 46 MB | PASS |
| Local dashboard warm 1 | 216.71 ms | PASS |
| Local dashboard warm 2 | 136.56 ms | PASS |
| Isolated dataset 2,000 PR + 1,000 PO | 171 ms, 102 queries, 52 MB | PASS |
| Controlled small dataset, 2 rows | 77.96 ms, 102 queries | PASS |
| Controlled large dataset, 3,000 rows | 135.22 ms, 102 queries | PASS |
| Query growth small to large | 0 | PASS, no N+1 indication |
| Health liveness | HTTP 200, 924 ms | PASS |
| Health readiness | HTTP 200, 208 ms | PASS |

Readiness dependency detail: database 2.89 ms, cache 49.31 ms, dan storage 22.63 ms.
Seluruh angka berasal dari local/rehearsal environment dan harus dibandingkan kembali
dengan telemetry production setelah deployment.

## Security Summary

| Control | Result | Evidence |
| --- | --- | --- |
| Authorization and IDOR | PASS | Global branch scope, policy branch guard, request source validation, dan 55 branch-security assertions. |
| Privilege escalation | PASS untuk role existing | Unauthorized permission access ditolak; cross-branch object dan lookup ditolak. Role Purchasing tetap open gate. |
| Validation/mass assignment | PASS | Form Request dan model fillable/guarded review; foreign-branch source payload ditolak. |
| Upload attachment | PASS | MIME, size, source ownership, dan authorized association tervalidasi. |
| File download | PASS | Download melalui Document Registry dan authorization existing. |
| XSS | PASS | Blade escaped output dan server-side validation digunakan; tidak ditemukan unsafe procurement rendering baru. |
| CSRF | PASS | Web routes menggunakan CSRF middleware. |
| SQL injection | PASS | Query Builder/Eloquent dan validated filter digunakan; tidak ditemukan raw user interpolation. |
| Session/login | PASS | Session guard existing dan login rate limit tervalidasi. |
| Audit | PASS | Security-relevant lifecycle, export, dan print tetap tercatat. |
| Composer audit locked/no-dev | PASS | 0 advisory, 0 abandoned package. |
| npm audit production/full | PASS | 0 vulnerability. |
| Secret scan source | PASS | Tidak ditemukan credential production pada source. |

## Production Readiness Checklist

| Check | Result | Note |
| --- | --- | --- |
| `APP_ENV=production` | PASS TEMPLATE / EXTERNAL PENDING | `.env.example` benar; actual production secret store harus diverifikasi. |
| `APP_DEBUG=false` | PASS TEMPLATE / EXTERNAL PENDING | Template benar; actual environment harus diverifikasi. |
| Storage link | PASS LOCAL | `public/storage` terhubung ke `storage/app/public`. |
| Queue worker | PASS REHEARSAL / EXTERNAL PENDING | Database queue smoke lulus; process supervisor production belum dibuktikan. |
| Scheduler | PASS CONFIG / EXTERNAL PENDING | Backup 01:00 dan prune 02:15 terdaftar; cron/daemon production belum dibuktikan. |
| Mail production | FAIL / EXTERNAL PENDING | SMTP template tersedia; credential, TLS, sender domain, dan delivery belum diuji. |
| Optimize/config/route/view cache | PASS | `artisan optimize` dan `optimize:clear` lulus; 440 routes cached. |
| Folder ownership/permission | PASS LOCAL / EXTERNAL PENDING | Storage, logs, framework, dan cache writable lokal; production ownership perlu konfirmasi. |
| Backup | PASS REHEARSAL / EXTERNAL PENDING | Backup terverifikasi; off-host retention production perlu konfirmasi. |
| Restore | PASS REHEARSAL | Round trip restore lulus, backup 583,596 bytes. |
| Log rotation | PASS CONFIG / EXTERNAL PENDING | Daily retention tersedia; production shipping/retention perlu konfirmasi. |
| Monitoring | PASS APP / EXTERNAL PENDING | Health endpoint tersedia; external probe dan alert routing belum dibuktikan. |
| Health check | PASS | `/health` dan `/health/ready` HTTP 200. |

## Database Checklist

| Check | Result |
| --- | --- |
| Fresh migration and seed | PASS |
| Second full seed/idempotence | PASS |
| Rollback one step | PASS |
| Remigrate | PASS |
| Migration status | PASS: 67 ran, 0 pending |
| Foreign key integrity | PASS |
| Unique constraint | PASS |
| Soft delete | PASS |
| Backup verification | PASS |
| Restore round trip | PASS |

PROC-UAT-001 tidak menambahkan atau mengubah migration. Migration procurement yang
terlihat di worktree berasal dari BA sebelumnya dan diuji sebagai bagian rehearsal.

## Browser QA

| Viewport | Pages | Result |
| --- | --- | --- |
| Desktop 1440x900 | Dashboard, PR, PO, Supplier Invoice, Payment, Return, Credit Note, Documents | PASS |
| Laptop 1280x800 | Dashboard, PR, PO | PASS |
| Tablet 768x1024 | Dashboard, PR, PO | PASS |
| Mobile 390x844 | Seluruh 8 halaman utama | PASS |

Total 22 page/viewport combinations lulus tanpa horizontal page overflow, clipped
heading, broken image, console warning/error, atau JavaScript error. Browser runtime
yang tersedia hanya Chromium-compatible. Edge dan Firefox aktual wajib diuji di
staging sebelum gate ditutup.

## Files Changed By PROC-UAT-001

### Security And Branch Isolation

- `app/Models/Concerns/BelongsToAccessibleBranch.php`
- `app/Models/User.php`
- Model procurement: PurchaseRequest, PurchaseOrder, GoodsReceipt, SupplierInvoice,
  SupplierPayment, ReturnOrder, CreditNote, dan SupplierDebt.
- Policy procurement: PurchaseRequest, PurchaseOrder, SupplierInvoice,
  SupplierPayment, ReturnOrder, dan CreditNote.
- Controller procurement: PurchaseRequest, Purchase, SupplierInvoice,
  SupplierPayment, ReturnOrder, dan CreditNote.
- Form Request terkait Purchase Request, Purchase, Supplier Invoice,
  Supplier Payment, dan Return Order.
- `app/Services/Master/CreditNoteService.php`
- `app/Services/Master/ReturnOrderService.php`

### Stability And Production Template

- `.env.example`
- `app/Services/System/DatabaseBackupService.php`
- `database/seeders/AttendanceSeeder.php`
- `resources/views/layouts/app.blade.php`

### Tests

- `tests/Feature/ProcurementBranchSecurityTest.php`
- `tests/Feature/ProductionReadinessTest.php`
- `tests/Feature/AttendanceTest.php`
- `tests/Feature/PatientReceivableTest.php`
- `tests/Feature/ApprovalTest.php`
- `tests/Feature/ReturnOrderTest.php`

### Documentation

- `PROJECT_BASELINE/UAT/PROC-UAT-001_ENTERPRISE_PROCUREMENT_FINAL_UAT.md`
- `PROJECT_BASELINE/UAT/README.md`
- `PROJECT_BASELINE/00_PROJECT_STATUS.md`
- `PROJECT_BASELINE/README.md`

Worktree berisi perubahan dari beberapa BA/patch sebelumnya. Daftar di atas hanya
perubahan yang diatribusikan ke PROC-UAT-001; perubahan lain tidak di-revert atau
diklaim sebagai bagian UAT ini.

## Exit Criteria

Go-live dapat direkomendasikan setelah seluruh item berikut memiliki bukti:

1. Governance menyetujui dan mem-provision role `purchasing` beserta permission
   procurement-only, lalu RBAC regression dijalankan ulang.
2. Staging browser matrix lulus pada Chrome, Edge, dan Firefox.
3. Production environment membuktikan APP_ENV/debug, SMTP delivery, queue supervisor,
   scheduler trigger, folder ownership, monitoring alert, dan backup off-host.
4. Smoke test pascadeploy membuktikan health, login, satu readonly dashboard request,
   export, dan authorized document download.

Setelah empat exit criteria tersebut PASS, status strict quality gate dapat diubah
menjadi PASS dan rekomendasi menjadi GO-LIVE READY tanpa perubahan business rule.

## Final Status

| Decision | Status |
| --- | --- |
| Business flow | PASS |
| Regression | PASS |
| Performance | PASS |
| Application security | PASS |
| Database rehearsal | PASS |
| Export and document | PASS |
| Chromium responsive QA | PASS |
| Complete RBAC matrix | FAIL |
| Complete cross-browser QA | FAIL |
| Production environment evidence | FAIL |
| Strict PROC-UAT-001 | **FAIL** |
| Go-Live | **HOLD / NO-GO sementara** |
