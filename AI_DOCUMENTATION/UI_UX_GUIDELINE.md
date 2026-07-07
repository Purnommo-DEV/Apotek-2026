# UI/UX Guideline

Dokumen ini menjelaskan standar visual dan interaksi aplikasi.

## Daftar Isi

- [Prinsip UI](#prinsip-ui)
- [Color System](#color-system)
- [Typography](#typography)
- [Layout](#layout)
- [Sidebar](#sidebar)
- [Navbar](#navbar)
- [Card](#card)
- [Button](#button)
- [Badge](#badge)
- [Form](#form)
- [Table](#table)
- [Modal](#modal)
- [Dashboard](#dashboard)
- [Responsive](#responsive)
- [UX Rules](#ux-rules)
- [Helper Text](#helper-text)
- [Tooltip](#tooltip)
- [Placeholder](#placeholder)
- [Validation](#validation)
- [Icon Standard](#icon-standard)

## Prinsip UI

- Aplikasi adalah operational dashboard untuk kerja harian.
- UI harus profesional, tenang, cepat discan, dan nyaman dipakai lama.
- Hindari tampilan landing page.
- Jangan membuat card di dalam card.
- Jangan menggunakan dekorasi yang tidak membantu workflow.
- Prioritaskan density yang rapi untuk modul administrasi.

## Color System

Primary brand:

- Emerald.
- Digunakan untuk active sidebar, primary button, active link, active toggle, progress, dan badge utama.

Secondary:

- Blue.
- Digunakan untuk info, widget dashboard, grafik, quick action.

Neutral:

- Slate.
- Digunakan untuk sidebar, header, border, dan section background.

Background:

- Gray 50.
- White.

Semantic:

- Success: Emerald.
- Warning: Amber.
- Danger: Rose.
- Info: Sky.

Chart palette:

- Emerald.
- Blue.
- Amber.
- Sky.
- Rose.
- Slate.

## Typography

- Gunakan ukuran heading yang proporsional dengan konteks.
- Hero scale tidak digunakan untuk dashboard administratif.
- Text table dan form harus mudah dibaca.
- Letter spacing default 0.
- Jangan scale font berdasarkan viewport width.
- Gunakan warna text slate untuk readability.

## Layout

- App shell terdiri dari sidebar, topbar, content area.
- Content area menggunakan background gray 50.
- Page section tidak perlu framed card besar.
- Card digunakan untuk item/summary/tool panel yang memang perlu frame.
- Jarak antar section konsisten.

## Sidebar

Standar:

- Background: Slate 900.
- Hover: Slate 800.
- Active menu: Emerald 600.
- Text: Gray 200.
- Icon default: Gray 300.
- Active icon: White.
- Active indicator: Emerald.

Rules:

- Sidebar adalah identitas utama aplikasi.
- Gunakan gradient/glass ringan yang tidak berlebihan.
- Menu aktif memiliki indikator kiri.
- Expand/collapse harus smooth.
- Icon menu biasa boleh subtle color, tetapi active icon wajib jelas.

## Navbar

- Navbar sederhana dan fungsional.
- Berisi title, quick search/action bila dibutuhkan, user menu.
- Jangan menumpuk tombol yang jarang dipakai.
- State user/branch aktif harus mudah ditemukan.

## Card

Mayoritas card putih.

Card utama boleh memakai:

- Soft gradient.
- Soft border color.
- Colored header.
- Accent line.

Rules:

- Border radius maksimal 8px kecuali design system existing berbeda.
- Jangan nested card.
- Gunakan shadow halus, bukan shadow berat.

## Button

Mapping:

- Primary: Emerald.
- Secondary: Slate.
- Info: Blue/Sky.
- Warning: Amber.
- Danger: Rose.

Rules:

- Tombol destructive harus confirm.
- Loading state harus disable button.
- Button dengan icon gunakan icon library bila tersedia.
- Text button harus singkat dan jelas.

## Badge

Status badge:

- Active/finished/paid: Emerald.
- Draft/inactive: Slate.
- Pending/requested/partial: Amber.
- Processing/open/serving: Blue.
- Rejected/void/failed/overdue: Rose.
- Expired: Red/Rose.

Rules:

- Badge status harus konsisten lintas modul.
- Jangan hanya mengandalkan warna; text status tetap tampil.

## Form

Rules:

- Semua write form melalui AJAX.
- Error validasi tampil dekat field.
- Required field harus jelas.
- Select panjang memakai Select2.
- Nominal dan angka memakai AutoNumeric.
- Nilai submit harus angka murni tanpa separator.
- Modal form memiliki loading dan disable submit saat proses.
- Edit form harus memformat ulang nilai dari database.

Numeric formatting:

- Ribuan Indonesia menggunakan titik.
- Input tidak berisi simbol `Rp`.
- Currency symbol hanya pada label, prefix visual, output, invoice, receipt.

## Table

Rules:

- Gunakan DataTables server-side.
- Header table memakai aksen slate.
- Hover row memakai gray soft.
- Selected row memakai emerald soft.
- Status menggunakan badge warna.
- Action button menggunakan icon atau text singkat.
- Kolom angka rata kanan.
- Kolom tanggal dan kode mudah discan.

## Modal

Rules:

- Modal tambah/edit/detail konsisten.
- Modal tidak terlalu tinggi; gunakan scroll internal hanya untuk body modal, bukan page.
- Submit area sticky boleh dipakai untuk form panjang.
- Detail modal tampil read-only dengan grouping rapi.
- Confirmation modal untuk aksi risiko tinggi.

## Dashboard

Dashboard tidak boleh hanya putih.

Stat card:

- Pendapatan: Emerald gradient.
- Pasien: Blue gradient.
- Obat/produk: Amber gradient.
- Dokter: Sky gradient.
- Supplier/gudang: Slate gradient.

Rules:

- Grafik harus multi-color.
- KPI utama tampil first screen.
- Quick action relevan sesuai role.
- Role kasir diarahkan ke POS/dashboard kasir, bukan admin dashboard berat.

## Responsive

- Sidebar collapse pada viewport kecil.
- Table dapat horizontal scroll bila kolom banyak.
- Form grid turun menjadi satu kolom di mobile.
- Button group wrap dengan spacing rapi.
- Text tidak boleh overlap.
- Fixed-format UI seperti toolbar, counter, tiles harus punya dimensi stabil.

## UX Rules

- Semua action async harus punya loading state.
- Semua success/error harus punya toast.
- Destructive action harus memakai SweetAlert2 confirm.
- Empty state harus menjelaskan data kosong secara singkat.
- Error state harus actionable.
- Jangan membuat user menekan tombol berkali-kali karena tidak ada feedback.
- Navigasi dan label menu harus konsisten dengan domain bisnis.

## Helper Text

- Gunakan helper text untuk field dengan aturan bisnis khusus.
- Helper text harus pendek dan langsung membantu.
- Jangan menulis paragraf panjang di bawah field.
- Contoh: "Kosongkan untuk auto generate kode."
- Contoh: "Nilai disimpan tanpa separator ribuan."

## Tooltip

- Tooltip digunakan pada icon button atau informasi teknis singkat.
- Tooltip tidak boleh menggantikan label penting.
- Tooltip harus menjelaskan aksi, bukan mengulang nama icon.
- Tooltip wajib untuk icon yang tidak umum.

## Placeholder

- Placeholder memberi contoh format, bukan instruksi utama.
- Jangan mengandalkan placeholder sebagai satu-satunya label.
- Contoh: `INV-20260701-000001`.
- Contoh: `Cari nama produk atau barcode`.
- Placeholder nominal tidak memakai simbol `Rp` di dalam input.

## Validation

- Error field tampil dekat input.
- Error summary boleh dipakai untuk form panjang.
- Field invalid mendapat border semantic danger.
- Pesan error harus spesifik dan actionable.
- Submit button disable saat proses agar tidak double submit.

## Icon Standard

- Gunakan icon untuk aksi umum seperti tambah, edit, hapus, print, download, refresh, dan search.
- Menu aktif memakai icon putih.
- Menu nonaktif memakai icon gray lembut.
- Action danger memakai warna rose.
- Jangan menggambar SVG manual bila icon library tersedia.
