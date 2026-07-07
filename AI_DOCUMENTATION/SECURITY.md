# Security

Dokumen ini menjelaskan standar keamanan aplikasi.

## Daftar Isi

- [Authentication](#authentication)
- [Authorization](#authorization)
- [CSRF](#csrf)
- [Validation](#validation)
- [XSS](#xss)
- [SQL Injection](#sql-injection)
- [Session](#session)
- [Password](#password)
- [API Token](#api-token)
- [Audit Trail](#audit-trail)
- [Logging](#logging)
- [File Upload](#file-upload)
- [Print Security](#print-security)
- [Operational Checklist](#operational-checklist)

## Authentication

Web authentication menggunakan Laravel auth/Breeze pattern.

Fitur:

- Login.
- Logout.
- Remember me.
- Reset password.
- Forced password change.
- Login history.
- Login throttle untuk brute-force protection.

Rules:

- User inactive tidak boleh login.
- Login gagal dicatat.
- Logout menutup login history aktif.
- User dengan forced password change tidak boleh masuk modul lain.

## Authorization

Authorization memakai:

- Role.
- Permission.
- Policy.
- Middleware `permission:*`.

Rules:

- Route write harus memiliki permission spesifik.
- Approve/reject harus memakai permission approve.
- Export/import harus permission khusus.
- Kasir hanya mendapat akses operasional kasir.
- System setting hanya untuk role berwenang.

## CSRF

Semua web form AJAX write wajib menyertakan CSRF token Laravel.

Rules:

- Jangan mematikan CSRF untuk route web internal.
- API menggunakan bearer token dan berada di middleware API, bukan CSRF web.

## Validation

Validation dilakukan di Form Request:

- Required.
- Type.
- Date range.
- Unique.
- Exists.
- Numeric.
- Array item.
- Business action notes.

Rules:

- Jangan mempercayai input dari Blade atau JavaScript.
- Jangan hanya validasi di frontend.
- Numeric input terformat harus dikonversi ke angka murni sebelum disimpan.

## XSS

Blade default escaping harus dipertahankan.

Rules:

- Gunakan `{{ }}` untuk output text.
- Gunakan `{!! !!}` hanya untuk HTML yang dibangun sistem dan trusted, contoh QR SVG fallback.
- Jangan render user notes sebagai raw HTML.
- File upload tidak boleh dieksekusi sebagai script.

## SQL Injection

Rules:

- Gunakan Eloquent/Query Builder parameter binding.
- Jangan concat raw SQL dari input user.
- DataTables filter harus masuk query builder aman.
- Sort column harus whitelist.
- API sort/filter harus whitelist melalui `ApiQueryBuilder`.

## Session

Fitur:

- Session timeout.
- User active check.
- Forced password check.

Rules:

- Regenerate session setelah login.
- Invalidate session saat logout.
- Production harus memakai secure cookie bila HTTPS.

Recommended `.env` production:

```env
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
APP_ENV=production
APP_DEBUG=false
```

## Security Header

Security header dipasang melalui middleware global `SecurityHeaders`.

Header baseline:

- `X-Content-Type-Options`.
- `X-Frame-Options`.
- `Referrer-Policy`.
- `Permissions-Policy`.
- `Cross-Origin-Opener-Policy`.
- `X-Permitted-Cross-Domain-Policies`.
- `Strict-Transport-Security` saat HTTPS.

Konfigurasi berada di `config/security.php`.

## Password

Rules:

- Password di-hash Laravel.
- Reset password memakai token.
- Admin reset password dapat memaksa user ganti password.
- Password tidak boleh pernah dicatat di log/audit.

## API Token

API token:

- Plain token hanya diberikan saat login/create.
- Database menyimpan SHA-256 hash di `api_tokens.token_hash`.
- Token dapat expires/revoked.
- Middleware `api.token` mengautentikasi bearer token.

Rules:

- Jangan expose token hash.
- Logout harus revoke token aktif.
- Token abilities tersedia untuk pengembangan scope masa depan.

## Audit Trail

Audit trail dicatat pada `audit_logs`.

Dicatat untuk:

- Login/logout.
- CRUD penting.
- Print/reprint.
- Stock movement domain via movement table.
- Medical record audit via medical record audit table.

Metadata:

- User.
- Event.
- Module.
- Auditable model.
- Action.
- Description.
- Before/after JSON.
- IP address.
- User agent.
- Created at.

## Logging

Rules:

- Logging teknis menggunakan Laravel logging channel.
- Jangan mencatat password, token, data kartu, atau secret.
- Exception production harus dicatat tanpa menampilkan stack trace ke user.
- Aktivitas bisnis penting dicatat ke audit trail, bukan hanya log file.
- Error print/network boleh dicatat sebagai pesan operasional yang aman.

## File Upload

Upload dipakai pada:

- Apoteker document.
- Medical record attachment.
- Receipt logo/system setting image.

Rules:

- Validasi mime type dan size.
- Simpan di storage disk, bukan public arbitrary executable path.
- Download melalui controller dengan authorization.
- Jangan expose path internal jika tidak perlu.

## Print Security

Rules:

- Print route protected by auth/session/user status.
- Print activity dicatat.
- Network printer host berasal dari system setting.
- Error printer tidak boleh membocorkan informasi sensitif server.
- Receipt hanya menampilkan data operasional yang relevan.

## Operational Checklist

Production:

- `APP_DEBUG=false`.
- HTTPS aktif.
- Secure cookie aktif.
- Database user minimal privilege.
- Backup database terjadwal.
- Health check `/health` dan readiness `/health/ready` dimonitor.
- Storage permission aman.
- Log rotation aktif.
- Queue worker diawasi.
- Access role/permission direview.
- Default password diganti.
