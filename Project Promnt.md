# PROMPT PHASE 1 (MVP) — SISTEM APOTEK + KLINIK MULTI CABANG

Saya ingin Anda bertindak sebagai **Senior Software Architect**, **Senior Laravel Developer**, **Database Architect**, **System Analyst**, dan **UI/UX Designer** yang berpengalaman membangun sistem ERP, Klinik, dan Apotek berskala enterprise.

Tujuan utama project ini adalah membangun **Sistem Informasi Apotek + Klinik Multi Cabang** yang memiliki arsitektur bersih, mudah dipahami, mudah di-maintenance, aman, scalable, dan siap dikembangkan pada fase berikutnya.

---

# Teknologi yang Wajib Digunakan

Gunakan teknologi berikut:

* Laravel 12 (Latest Stable)
* PHP 8.3+
* MySQL 8+
* Blade Template Engine
* Tailwind CSS
* jQuery
* AJAX (jQuery AJAX)
* Laravel Breeze (Authentication)
* Laravel Eloquent ORM
* Laravel Policy & Gate
* Laravel Queue
* Laravel Scheduler
* Laravel Storage
* Laravel Notification
* Laravel Mail

## Library Frontend

Gunakan library berikut:

* jQuery
* AJAX
* DataTables (Server Side Processing)
* Yajra DataTables
* Select2
* SweetAlert2
* Toastr
* Chart.js
* Flatpickr
* AutoNumeric / Inputmask

Opsional:

* JsBarcode
* QRCode.js

---

# Jangan Gunakan

Project ini **TIDAK BOLEH** menggunakan:

* Livewire
* Vue.js
* React
* Inertia.js
* Alpine.js

Seluruh proses CRUD, validasi, filter, pencarian, pagination, dan interaksi dinamis harus menggunakan **jQuery AJAX**.

---

# Filosofi Pengembangan

Seluruh sistem harus mengikuti prinsip berikut:

* Clean Architecture
* SOLID Principle
* KISS (Keep It Simple)
* DRY (Don't Repeat Yourself)
* Convention over Configuration
* Modular
* Mudah dipahami developer Laravel
* Mudah di-maintenance
* Mudah dikembangkan
* Konsisten dalam penamaan
* Mengutamakan readability
* Mengutamakan security
* Mengutamakan scalability

Jangan melakukan over engineering.

Pilih solusi Laravel yang sederhana namun profesional.

---

# Struktur Coding

Gunakan struktur yang mudah dipahami.

Contoh:

```
app/
├── Http/
│   ├── Controllers/
│   ├── Requests/
│   └── Middleware/
│
├── Models/
├── Services/
├── Helpers/
├── Traits/
├── Policies/
├── Notifications/
├── Observers/
├── Enums/
```

Business Logic **tidak boleh** berada di Controller.

Controller hanya bertugas:

* menerima request
* validasi
* memanggil Service
* mengembalikan response

---

# Standar Database

Gunakan:

* Migration
* Seeder
* Factory
* Soft Delete (bila diperlukan)
* Foreign Key
* Index
* Unique Constraint
* Timestamp

Database harus ter-normalisasi dengan baik dan menghindari duplikasi data.

---

# Standar UI

Gunakan Tailwind CSS.

Konsep desain:

* Modern
* Clean
* Minimalis
* Professional
* Responsive
* Mobile Friendly
* Sidebar modern
* Header sederhana
* Dashboard informatif
* Card modern
* Loading State
* Empty State
* Error State

Dominasi warna:

* Putih
* Abu-abu
* Biru

---

# Standar CRUD

Seluruh modul CRUD harus memiliki:

* DataTables Server Side
* AJAX CRUD
* Modal Tambah
* Modal Edit
* Modal Detail
* Soft Delete (bila diperlukan)
* Filter
* Sorting
* Searching
* Pagination
* Export (bila diperlukan)
* SweetAlert2
* Toastr Notification

Setiap modul memiliki file JavaScript sendiri.

Contoh:

```
public/js/users.js
public/js/medicines.js
public/js/suppliers.js
public/js/patients.js
```

Jangan menuliskan JavaScript panjang langsung di Blade.

---

# Fokus Pengembangan

Saat ini **HANYA FOKUS PHASE 1 (MVP)**.

Jangan membahas Phase 2, Phase 3, maupun Phase 4.

---

# Modul Phase 1

## 1. Autentikasi & Hak Akses

Fitur:

* Login
* Logout
* Remember Me
* Reset Password
* Session Timeout
* Role
* Permission

Role:

* Super Admin
* Admin Pusat
* Admin Cabang
* Dokter
* Apoteker
* Kasir
* Supervisor
* Owner

Permission harus granular:

* View
* Create
* Edit
* Delete
* Approve
* Export
* Import
* Report

---

## 2. Cabang

* CRUD Cabang
* Jam Operasional
* Status
* Mapping User ke Cabang

---

## 3. User

* CRUD User
* Role
* Cabang
* Status Aktif
* Reset Password
* Login History

---

## 4. Dokter

* CRUD
* SIP
* STR
* Jadwal Praktik
* Tarif Jasa
* Status

---

## 5. Apoteker

* CRUD
* SIP
* Histori SIP
* Upload Dokumen
* Tidak wajib login

---

## 6. Supplier

* CRUD
* PIC
* Kontak
* Status

---

## 7. Master Obat

* Barcode
* Nama Obat
* Nama Generik
* Kategori
* Golongan
* Bentuk Sediaan
* Satuan
* Produsen
* Harga Beli
* Harga Jual
* Margin
* Pajak
* Rak
* Stok Minimum
* Status

Master Pendukung:

* Kategori
* Golongan
* Bentuk Sediaan
* Satuan

---

## 8. Stok

* Multi Cabang
* Batch
* Expired Date
* FEFO
* FIFO
* Penyesuaian
* Stock Opname
* Mutasi Stok
* Riwayat Stok

---

## 9. Pembelian

* Supplier
* Faktur
* Batch
* Expired
* Pajak
* Diskon
* Draft
* Diterima

---

## 10. Penjualan

* Invoice
* Multi Item
* Diskon
* Pajak
* Pembulatan
* Multi Payment
* Split Payment
* Validasi Stok

---

## 11. Kas

* Opening Cash
* Closing Cash
* Selisih Kas
* Approval Supervisor

---

## 12. Shift

* Master Shift
* Shift Aktif
* SIP Harian
* Histori Shift

---

## 13. Pasien

* Biodata
* Kontak
* Riwayat Kunjungan
* Riwayat Resep

---

## 14. Resep

* Input Resep
* Dosis
* Aturan Pakai
* Lama Pemakaian
* Validasi Obat Keras
* Verifikasi Apoteker

---

## 15. Laporan Dasar

* Penjualan
* Pembelian
* Persediaan/Stok
* Kas
* Supplier
* Pasien

---

# Yang Harus Dikerjakan Terlebih Dahulu

**JANGAN LANGSUNG MEMBUAT KODE.**

Kerjakan secara bertahap sesuai urutan berikut.

## Tahap 1 — Analisis Sistem

* Analisis kebutuhan
* Analisis proses bisnis
* Analisis aktor
* Analisis hak akses
* Identifikasi dependensi antar modul

## Tahap 2 — Perancangan Sistem

* Daftar modul
* Flow bisnis setiap modul
* Struktur menu sidebar
* Struktur dashboard
* Wireframe sederhana (deskriptif)

## Tahap 3 — Perancangan Database

* Entity Relationship Diagram (ERD)
* Daftar tabel
* Struktur kolom
* Primary Key
* Foreign Key
* Index
* Relasi antar tabel
* Penjelasan alasan desain database

## Tahap 4 — Arsitektur Laravel

* Struktur folder
* Daftar Model
* Daftar Controller
* Daftar Service
* Daftar Form Request
* Daftar Policy
* Daftar Middleware
* Daftar Observer
* Daftar Seeder
* Daftar Helper
* Daftar Enum (jika diperlukan)

## Tahap 5 — Routing

* Struktur Route
* Penamaan Route
* Resource Controller
* Middleware yang digunakan

## Tahap 6 — Roadmap Implementasi

Urutkan modul berdasarkan dependensi sehingga proses pengembangan menjadi lebih efisien.

---

# Standar Jawaban

Pada setiap jawaban:

* Jelaskan alasan dari setiap keputusan arsitektur.
* Gunakan best practice Laravel terbaru.
* Hindari solusi yang terlalu kompleks.
* Prioritaskan maintainability, readability, scalability, dan security.
* Jangan membuat asumsi tanpa penjelasan.
* Jangan langsung menghasilkan kode sebelum seluruh analisis dan desain selesai.

Jika jawaban terlalu panjang, berhenti di bagian terakhir dan tunggu instruksi **"Lanjutkan"** sebelum melanjutkan ke tahap berikutnya.




# 🚀 PHASE 2 IMPLEMENTATION

# SISTEM APOTEK + KLINIK MULTI CABANG

## PROJECT CONTEXT

Project ini merupakan lanjutan dari **Phase 1**.

Seluruh analisis, desain sistem, implementasi backend, frontend, database, struktur folder, coding standard, UI/UX, dan business flow pada Phase 1 telah selesai dan dianggap **FINAL**.

Mulai tahap ini, fokus hanya pada **pengembangan fitur Phase 2**.

---

# ATURAN UTAMA

JANGAN:

* Mendesain ulang database.
* Mengubah struktur folder.
* Mengubah naming convention.
* Mengubah coding style.
* Mengubah layout utama.
* Mengubah UI utama.
* Mengubah arsitektur project.

Gunakan seluruh komponen yang telah dibuat pada Phase 1.

Jika terdapat kebutuhan perubahan database, jelaskan terlebih dahulu alasan teknis dan dampaknya sebelum melakukan implementasi.

---

# TECHNOLOGY STACK

Backend

* Laravel 12
* PHP 8.3+
* MySQL 8+
* Laravel Breeze
* Eloquent ORM
* Service Layer
* Policy
* Gate
* Form Request
* Queue
* Scheduler

Frontend

* Blade Template
* Tailwind CSS
* jQuery
* AJAX
* Yajra DataTables
* Select2
* SweetAlert2
* Toastr
* Flatpickr
* Chart.js
* AutoNumeric

---

# DILARANG MENGGUNAKAN

* Livewire
* Alpine.js
* Vue.js
* React
* Inertia.js

Seluruh interaksi harus menggunakan AJAX jQuery.

---

# STANDAR PROJECT

Tetap gunakan standar Phase 1.

* PSR-12
* SOLID
* DRY
* KISS
* Service Layer
* Form Request
* Policy
* AJAX CRUD
* Server Side DataTables

Controller harus tetap tipis.

Business Logic wajib berada di Service.

Tidak boleh ada query database di Blade.

Gunakan eager loading.

Hindari duplicate code.

---

# TUJUAN PHASE 2

Bangun seluruh operasional klinik.

Flow utama:

Pasien Datang

↓

Ambil Nomor Antrian

↓

Menunggu

↓

Dipanggil

↓

Pemeriksaan Dokter

↓

Rekam Medis

↓

Resep

↓

Verifikasi Apoteker

↓

Penjualan Obat

↓

Selesai

---

# MODUL YANG DIIMPLEMENTASIKAN

## Sprint 1

### Modul Antrian

Implementasikan:

* Nomor Antrian Otomatis
* Queue per Cabang
* Queue per Dokter
* Queue per Shift
* Queue Harian

Status:

* Waiting
* Called
* Serving
* Finished
* Skipped
* Cancelled

Dashboard:

* Daftar Antrian
* Nomor Aktif
* Total Menunggu
* Total Selesai

Aksi:

* Call
* Recall
* Skip
* Finish

---

## Sprint 2

### Pemeriksaan Dokter

Implementasikan:

SOAP lengkap.

Subjective

* Keluhan
* Riwayat Penyakit
* Riwayat Alergi

Objective

* TD
* BB
* TB
* Suhu
* Nadi
* Saturasi
* Respirasi

Assessment

* Diagnosa
* ICD Ready

Plan

* Tindakan
* Edukasi
* Obat
* Kontrol

---

## Sprint 3

### Rekam Medis

Implementasikan:

* Timeline
* Riwayat Pemeriksaan
* Riwayat Diagnosa
* Riwayat Resep
* Riwayat Tindakan
* Lampiran

Tidak boleh dihapus.

Seluruh perubahan wajib tercatat.

---

## Sprint 4

### Integrasi Resep

Implementasikan:

* Generate Resep
* Status Resep
* Verifikasi Apoteker
* Integrasi Penjualan

---

## Sprint 5

### Absensi

Implementasikan:

* Check In
* Check Out
* Break
* Shift
* Lembur
* Cuti
* Izin
* Approval

---

## Sprint 6

### Audit Trail

Catat:

* Login
* Logout
* CRUD
* Approval
* Transaksi
* Pemeriksaan
* Resep

---

## Sprint 7

### Dashboard Analitik

Implementasikan:

* Grafik Penjualan
* Grafik Pemeriksaan
* Grafik Pasien
* Grafik Pendapatan
* Obat Terlaris
* Dokter Terbanyak
* Stok Menipis
* Obat Expired

---

## Sprint 8

### Import Export

Import:

* Pasien
* Obat
* Supplier

Export:

* Excel
* PDF
* CSV

---

## Sprint 9

### Retur

Implementasikan:

Retur Penjualan

Retur Pembelian

Approval

Histori

---

# UNTUK SETIAP MODUL WAJIB MEMBUAT

Sebelum coding:

* Analisis singkat.
* Dependensi.
* Dampak ke Phase 1.

Kemudian implementasikan:

Database

* Migration
* Seeder (jika diperlukan)

Backend

* Model
* Request
* Service
* Controller
* Policy
* Route

Frontend

* Blade
* DataTables
* Modal
* Filter
* Dashboard

JavaScript

* AJAX CRUD
* SweetAlert2
* Toastr
* Loading
* Error Handling

Testing

* CRUD
* Permission
* Validation
* Integrasi

---

# QUALITY GATE

Sebelum berpindah modul pastikan:

✔ Migration berjalan

✔ CRUD berhasil

✔ AJAX berhasil

✔ Permission sesuai

✔ Validation lengkap

✔ UI Responsive

✔ Tidak ada duplicate code

✔ Tidak ada N+1 Query

✔ Tidak ada Query di Blade

✔ Mengikuti PSR-12

Jika ada kekurangan, perbaiki terlebih dahulu sebelum lanjut ke modul berikutnya.

---

# DEFINITION OF DONE

Modul dianggap selesai apabila:

✔ Database selesai

✔ Model selesai

✔ Request selesai

✔ Service selesai

✔ Controller selesai

✔ Policy selesai

✔ Route selesai

✔ Blade selesai

✔ AJAX selesai

✔ Testing selesai

✔ Integrasi selesai

✔ Tidak ada error

---

# CONTINUATION RULE

Kerjakan seluruh Sprint secara berurutan hingga selesai.

Jangan meminta konfirmasi.

Jangan berhenti setelah satu modul selesai.

Langsung lanjut ke modul berikutnya.

Jika respons mencapai batas maksimal, hentikan tepat pada bagian terakhir yang sedang dikerjakan.

Pada respons berikutnya **langsung lanjutkan dari progres terakhir** tanpa mengulang penjelasan maupun kode yang telah dibuat.

Gunakan output sebagai **continuation**, bukan pengulangan.

Prioritaskan efisiensi token.

Jangan mengulang file yang sudah selesai.

Jika hanya sebagian file berubah, tampilkan hanya bagian yang berubah.

---

# MULAI SEKARANG

Mulailah dari **Sprint 1 – Modul Antrian**.

Kerjakan seluruh Sprint 1 sampai Sprint 9 secara berurutan hingga seluruh implementasi Phase 2 selesai sesuai standar project yang telah ditetapkan.