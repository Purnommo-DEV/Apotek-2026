# Receipt Engine

Dokumen ini menjelaskan implementasi final Receipt Engine.

## Daftar Isi

- [Overview](#overview)
- [Architecture](#architecture)
- [ReceiptService](#receiptservice)
- [PrintController](#printcontroller)
- [Preview](#preview)
- [Browser Print](#browser-print)
- [PDF](#pdf)
- [Thermal 58 mm dan 80 mm](#thermal-58-mm-dan-80-mm)
- [Reprint](#reprint)
- [Network Print](#network-print)
- [Print CSS](#print-css)
- [Dynamic Receipt Layout](#dynamic-receipt-layout)
- [QR Code](#qr-code)
- [Auto Print dan Print Preview](#auto-print-dan-print-preview)
- [Receipt Template](#receipt-template)
- [Stress Test](#stress-test)
- [Print Optimization](#print-optimization)

## Overview

Receipt Engine adalah engine terpusat untuk membuat dokumen cetak transaksi dan operasional. Semua mode print menggunakan dokumen dan template yang sama agar preview, browser print, PDF, thermal print, network print, dan reprint konsisten.

## Architecture

Komponen:

- `ReceiptService`: membangun document array, render HTML, render PDF, network payload, printer status, print audit.
- `PrintController`: endpoint print.
- `receipt.blade.php`: single receipt template.
- `preview.blade.php`: halaman print preview dan print workflow.
- `print-engine.js`: client-side print workflow.
- `audit_logs`: penyimpanan aktivitas print.

Flow:

```text
User action
  -> print-engine.js
  -> PrintController
  -> ReceiptService::document()
  -> receipt.blade.php
  -> Browser Print / PDF / Network Print
  -> audit_logs
  -> Toast feedback
```

## ReceiptService

File:

```text
app/Services/Printing/ReceiptService.php
```

Fungsi utama:

- `templates()`: definisi thermal 58, thermal 80, A4.
- `printerDrivers()`: daftar driver.
- `clientConfig()`: konfigurasi print untuk frontend.
- `settings()`: membaca setting receipt dan printer.
- `document()`: membuat document array sesuai type.
- `recordReprint()`: mencatat reprint.
- `recordPrintActivity()`: mencatat aktivitas print.
- `printerStatus()`: membaca status printer.
- `networkPrint()`: mengirim payload ke network printer.
- `receiptHtml()`: render receipt HTML.
- `pdf()`: render PDF via Dompdf.

Document type:

- Sales receipt/invoice.
- Purchase order/receipt.
- Return receipt.
- Cash session.
- Prescription receipt.
- Prescription label.
- Stock opname.
- Report summary.

## PrintController

Endpoint:

- `GET /prints/config`
- `GET /prints/status`
- `GET /prints/{type}/{id}/preview`
- `GET /prints/{type}/{id}/html`
- `GET /prints/{type}/{id}/pdf`
- `POST /prints/{type}/{id}/activity`
- `POST /prints/{type}/{id}/network`
- `POST /prints/{type}/{id}/reprint`

Semua endpoint print web berada di middleware auth dan session aplikasi.

## Preview

Preview menyediakan:

- Area receipt.
- Printer status.
- Pilihan template.
- Pilihan printer.
- Copy count.
- Tombol print.
- Tombol PDF.
- Reprint modal.
- Loading overlay.
- Toast success/error.

Preview hanya menampilkan receipt dan control print, bukan layout dashboard penuh saat dicetak.

## Browser Print

Browser print menggunakan CSS print:

- `@page` mengikuti ukuran template.
- Area non-print disembunyikan.
- Receipt height auto.
- Overflow visible.
- Page break dikontrol agar item/header/footer tidak terpotong.

## PDF

PDF menggunakan Dompdf.

Implementasi:

- HTML standalone dibuat oleh `standaloneReceiptHtml()`.
- Paper size dibuat oleh `pdfPaper()`.
- Thermal menggunakan dynamic paper height.
- A4 menggunakan paper A4.
- Memory guard disiapkan untuk receipt panjang.
- QR Code memakai PNG data URI agar stabil di PDF.

## Thermal 58 mm dan 80 mm

Template thermal:

- `thermal-58`: lebar 58mm.
- `thermal-80`: lebar 80mm.

Rules:

- Content width = paper width - margin kiri - margin kanan.
- Numeric column rata kanan dan tidak wrap.
- Text panjang wrap.
- Tidak ada horizontal overflow.
- QR berada di footer.
- Barcode invoice tidak ditampilkan pada receipt.

## Reprint

Reprint memakai engine yang sama:

1. User membuka reprint dialog.
2. User memilih copy count, printer, template.
3. Sistem menjalankan print workflow.
4. Aktivitas dicatat sebagai `print.reprint`.

## Network Print

Network print:

- Membaca host printer dari system setting.
- Membuka socket ke host/port.
- Mengirim payload text.
- Mencatat attempt, success, atau failed.
- Mengembalikan error yang mudah dipahami user.

Status error:

- Printer offline.
- Printer tidak ditemukan.
- Timeout.
- Hak akses ditolak.
- Koneksi terputus.

## Print CSS

Rules CSS:

- `.receipt-paper` memakai `box-sizing: content-box`.
- `.receipt-card` memakai content width eksplisit.
- `.receipt-print-root` memakai `overflow-wrap: anywhere`.
- `.receipt-line` memakai table layout fixed untuk kompatibilitas PDF dan browser print.
- `.receipt-number` memakai `white-space: nowrap`.
- `.receipt-footer` dan `.receipt-qr-footer` memakai page-break avoid.

## Dynamic Receipt Layout

Receipt height dihitung berdasarkan:

- Paper width.
- Margin.
- Jumlah meta.
- Jumlah item.
- Panjang nama item.
- Catatan item.
- Total/payment/footer.
- QR Code.
- Copy count.

Tujuan:

- Receipt pendek tetap satu halaman.
- Receipt panjang membuat halaman lanjutan secara otomatis.
- Header, item, footer, dan QR tidak terpotong.
- Sisi kanan tidak clipping.

## QR Code

QR Code:

- Payload mengarah ke preview receipt.
- SVG tersedia sebagai fallback.
- PNG data URI digunakan untuk PDF.
- QR tampil di footer.
- QR adalah satu-satunya code visual pada receipt.

## Auto Print dan Print Preview

Setting:

- Auto print.
- Preview before print.
- Default printer.
- Default template.
- Copy count.

Client workflow:

- Menampilkan loading.
- Disable button saat proses.
- Menampilkan status printer.
- Menampilkan toast berhasil/gagal.
- Menghindari double submit.

## Receipt Template

Struktur receipt:

1. Header perusahaan/cabang.
2. Meta transaksi.
3. Item transaksi.
4. Total.
5. Pembayaran.
6. Footer text.
7. QR Code.

Item layout:

- Nama item multi-line.
- Quantity, unit, harga.
- Subtotal kanan.
- Batch dan expired.
- Diskon dan pajak.
- Notes item.

## Stress Test

Coverage test:

- Preview receipt.
- PDF receipt.
- Reprint.
- Print activity.
- Printer status.
- Network printer offline response.
- Long receipt dengan 105 item.
- Barcode receipt tidak tampil.
- Layout class wrapping tersedia.

## Print Optimization

Optimasi final:

- Single template untuk semua mode.
- Dynamic thermal page size.
- Content width aman terhadap margin.
- QR PNG untuk Dompdf.
- Memory guard PDF.
- Text wrap untuk long content.
- Numeric column stabil.
- Browser print hanya area receipt.

