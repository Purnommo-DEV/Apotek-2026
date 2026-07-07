# Production Readiness

Dokumen ini menjelaskan kesiapan aplikasi untuk deployment production setelah Phase 3.9.

## Status

Status aplikasi: Enterprise Pharmacy & Clinic Management System Version 1.0 production-ready baseline.

Fokus Phase 3.9:

- Hardening keamanan tanpa mengubah business flow.
- Health check untuk monitoring server.
- Backup operasional yang bisa dijalankan manual maupun scheduler.
- Index database tambahan untuk query operasional volume tinggi.
- Logging channel terstruktur.
- Environment template production-first.
- Regression test untuk readiness endpoint, security header, throttle login, dan backup command.

## Endpoint Operasional

Liveness:

```text
GET /health
```

Tujuan:

- Memastikan aplikasi Laravel dapat menerima request.
- Tidak menyentuh database agar tetap ringan.
- Aman untuk load balancer atau uptime monitor.

Readiness:

```text
GET /health/ready
```

Tujuan:

- Memastikan dependency runtime siap.
- Mengecek database.
- Mengecek cache.
- Mengecek storage disk.

Response `200` berarti siap menerima traffic. Response `503` berarti salah satu dependency gagal dan aplikasi sebaiknya tidak menerima traffic baru.

## Security Header

Middleware global `SecurityHeaders` menambahkan baseline header:

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`
- `Referrer-Policy: strict-origin-when-cross-origin`
- `Permissions-Policy`
- `Cross-Origin-Opener-Policy`
- `X-Permitted-Cross-Domain-Policies`
- `Strict-Transport-Security` saat request HTTPS

Konfigurasi berada di:

```text
config/security.php
```

## Brute Force Protection

Route login memakai throttle:

```text
POST /login
throttle:20,1
```

Tujuannya membatasi percobaan login berulang tanpa mengubah validasi, session handling, atau alur login yang sudah ada.

## Backup Operasional

Manual backup dari UI tetap tersedia melalui System Setting.

Command production:

```bash
php artisan system:backup-create
php artisan system:backup-prune
php artisan system:backup-prune --days=30
```

Backup dibuat dalam format JSON yang sama dengan restore existing. Setiap backup baru menyimpan checksum SHA-256 di catatan backup dan dapat diverifikasi oleh service.

Scheduler:

```text
system:backup-create daily at BACKUP_SCHEDULE_TIME
system:backup-prune daily at BACKUP_PRUNE_TIME
```

Pastikan production server menjalankan Laravel scheduler:

```bash
php artisan schedule:run
```

atau worker scheduler sesuai platform deployment.

## Logging Channel

Channel tambahan:

- `audit`
- `api`
- `printing`
- `security`
- `transactions`

Konfigurasi berada di:

```text
config/logging.php
```

Gunakan audit trail untuk aktivitas bisnis penting dan log channel untuk kebutuhan teknis operasional.

## Database Optimization

Migration Phase 3.9 menambahkan index non-destruktif untuk:

- Sales report by status, branch, dan tanggal.
- Purchase report by status, branch, dan tanggal.
- Stock low/expiry query by branch, expired date, dan quantity.
- Stock movement by branch, movement type, medicine, dan tanggal.
- Audit trail by event, module, action, dan tanggal.
- Login history by status/email dan tanggal login.
- Backup pruning by created date dan completed status.

Migration:

```text
database/migrations/2026_07_01_000001_add_production_readiness_indexes.php
```

## Environment Production

`.env.example` sudah dibuat production-first:

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_MAINTENANCE_DRIVER=cache`
- `LOG_STACK=daily`
- `DB_CONNECTION=mysql`
- `SESSION_ENCRYPT=true`
- `SESSION_SECURE_COOKIE=true`
- HSTS dan security header configurable.
- Backup schedule configurable.

Operator wajib mengisi:

- `APP_KEY`
- `APP_URL`
- kredensial database
- konfigurasi mail
- konfigurasi storage jika memakai cloud
- konfigurasi network printer bila digunakan

## Deployment Checklist

Sebelum go-live:

- Jalankan `composer install --no-dev --optimize-autoloader`.
- Jalankan `npm ci` dan `npm run build`.
- Set `.env` production.
- Jalankan `php artisan key:generate` jika belum ada key.
- Jalankan `php artisan migrate --force`.
- Jalankan `php artisan config:cache`.
- Jalankan `php artisan route:cache`.
- Jalankan `php artisan view:cache`.
- Pastikan `storage/` dan `bootstrap/cache/` writable.
- Pastikan HTTPS aktif.
- Pastikan scheduler aktif.
- Pastikan queue worker aktif bila queue digunakan.
- Pastikan backup folder aman dan termonitor.
- Jalankan `php artisan test` di staging sebelum deploy.

## Quality Gate Phase 3.9

Test tambahan:

```bash
php artisan test tests/Feature/ProductionReadinessTest.php
```

Coverage:

- Liveness endpoint public.
- Readiness endpoint mengecek dependency runtime.
- Security header global aktif.
- Login endpoint rate limited.
- Backup command membuat file backup verified.
- Migration index production readiness valid di automated test suite.
