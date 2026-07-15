# PR-PATCH-001 - Purchase Request User Experience Refinement

## Document Control

| Item | Value |
| --- | --- |
| Patch | PR-PATCH-001 |
| Module | Purchase Request |
| Date | 2026-07-13 |
| Status | CLOSED / PASS |
| Foundation | Ready for BA-PO-002 |

## Issue

BA-PR-002 telah menyediakan lifecycle, approval, audit, dokumen, dan export Purchase Request. Pengguna masih membutuhkan ringkasan operasional yang lebih cepat dipahami, rekomendasi deterministik, status berbahasa Indonesia, dan timeline yang menjelaskan posisi dokumen sebelum integrasi BA-PO-002.

## Scope

- Lima KPI Purchase Request readonly.
- Panel `Rekomendasi Sistem` berdasarkan data insight existing.
- Label status Bahasa Indonesia pada list, detail, timeline, badge, export, dan print.
- Timeline step progress modern dengan tanggal, waktu, pengguna, dan tahapan menuju Purchase Order.

## Implementation

### Dashboard KPI

KPI dihitung langsung dari `purchase_requests` tanpa tabel, endpoint, atau engine baru:

- Total Permintaan Pembelian Hari Ini.
- Menunggu Persetujuan.
- Disetujui.
- Ditolak.
- Siap Dibuatkan Purchase Order.

### Rekomendasi Sistem

Rekomendasi dirender di browser dari payload smart information yang sudah tersedia:

- Stok di bawah minimum menyarankan pembuatan PO setelah PR disetujui.
- PO aktif menyarankan pertimbangan menunggu barang datang.
- Pembelian dalam 30 hari terakhir menyarankan validasi urgensi.
- Kondisi tanpa rekomendasi khusus menampilkan arahan review umum.

Rekomendasi bersifat readonly, nonblocking, tanpa AI, tanpa `RecommendationEngine`, dan tanpa perubahan response API.

### Status Presentation

Nilai enum dan lifecycle tidak berubah. Hanya `label()` yang disesuaikan:

| Value | Label |
| --- | --- |
| `draft` | Draf |
| `submitted` | Diajukan |
| `waiting_approval` | Menunggu Persetujuan |
| `approved` | Disetujui |
| `rejected` | Ditolak |
| `cancelled` | Dibatalkan |
| `converted_to_purchase_order` | Sudah Dibuatkan Purchase Order |
| `completed` | Selesai |

### Timeline

Histori status existing dirender menjadi step progress:

1. Draf.
2. Diajukan.
3. Menunggu Persetujuan.
4. Disetujui.
5. Menunggu Dibuatkan Purchase Order.
6. Purchase Order Dibuat.

Status Ditolak, Dibatalkan, dan Selesai tetap ditampilkan sebagai hasil lifecycle tanpa membuat transisi baru.

## Files Changed

- `app/Enums/PurchaseRequestStatus.php`
- `app/Http/Controllers/Master/PurchaseRequestController.php`
- `resources/views/master/purchase-requests/index.blade.php`
- `resources/views/master/purchase-requests/print.blade.php`
- `public/js/modules/purchase-request.js`
- `tests/Feature/PurchaseRequestTest.php`
- Dokumentasi baseline patch, changelog, dan project status.

## Architecture Guardrail

- Workflow: unchanged.
- ApprovalEngine dan ApprovalController: unchanged.
- Business rule: unchanged.
- Database dan migration: none.
- Financial Recording: unchanged.
- Audit Trail: unchanged.
- Export writer dan format: unchanged.
- Document Registry: unchanged.
- Existing routes dan API response: unchanged.
- Engine baru: none.

## Regression Result

    PurchaseRequestTest: 8 passed, 95 assertions
    Cross-module focused regression: 58 passed, 513 assertions
    Scope: Purchase Request, Approval, Import/Export, Purchase Order,
           Financial Recording, Audit Trail, Document Registry

## Quality Gate

| Gate | Status |
| --- | --- |
| PHP / Pint | PASS |
| Blade Cache | PASS |
| JavaScript Syntax | PASS |
| Vite Production Build | PASS |
| Browser Desktop / Mobile | PASS |
| Regression | PASS |
| `git diff --check` | PASS |

## Final Status

PR-PATCH-001 Purchase Request User Experience Refinement dinyatakan **PASS** dan modul siap menjadi dasar presentasional untuk BA-PO-002.

