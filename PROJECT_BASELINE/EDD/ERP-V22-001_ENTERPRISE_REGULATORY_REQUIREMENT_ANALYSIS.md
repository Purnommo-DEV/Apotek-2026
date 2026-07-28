# ERP-V22-001 Enterprise Regulatory Requirement Analysis

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-001 |
| Produk | Enterprise ERP v2.2 |
| Bagian | Part 1 - Enterprise Regulatory Requirement Analysis |
| Jenis dokumen | Enterprise Design Document / Regulatory Architecture Baseline |
| Tanggal baseline | 24 Juli 2026 |
| Status | APPROVED |
| Fase | Analisis dan desain |
| Status implementasi | BELUM DIIMPLEMENTASIKAN |
| Dampak source code | NONE |
| Dampak migration/database | NONE |
| Dampak route/API/workflow | NONE |
| Baseline sistem | Enterprise ERP v2.1 |
| Pemilik dokumen | Enterprise Architecture dan Regulatory Governance |

## Declaration and Reading Guide

Dokumen ini adalah baseline analisis dan desain. Dokumen ini tidak menyatakan
bahwa arsitektur target telah tersedia pada runtime ERP v2.1 dan tidak mengubah
business rule, workflow, source code, database, route, API, generator PDF, atau
generator Excel.

Istilah normatif yang digunakan:

- **CURRENT**: perilaku atau struktur yang telah diverifikasi pada implementasi
  ERP v2.1.
- **REGULATORY**: kewajiban yang diturunkan dari sumber hukum resmi yang berstatus
  berlaku pada tanggal baseline.
- **TARGET**: desain yang disetujui untuk fase implementasi ERP v2.2 berikutnya.
- **OPERATIONAL PROFILE**: variasi distributor, cabang, media pemesanan, atau
  format dokumen yang bukan aturan universal.
- **FAIL CLOSED**: dokumen tidak boleh diterbitkan ketika klasifikasi, otoritas,
  aturan, atau template wajib tidak dapat ditentukan secara sah.

Kewajiban regulasi dan keputusan desain dipisahkan secara eksplisit. Ketentuan
yang dapat berbeda menurut distributor tidak dipromosikan menjadi aturan hukum
universal; ketentuan tersebut ditempatkan sebagai konfigurasi
`Operational Profile`.

## 1. Executive Summary

Enterprise ERP v2.1 telah memiliki fondasi pengadaan dan dokumen yang dapat
digunakan kembali: Purchase Request, approval, Purchase Order, Goods Receiving,
Supplier Invoice, Supplier Payment, `ProcurementLetterService`,
`DocumentTemplateService`, `DocumentRegistryService`, signature history, export,
dan print registry. Fondasi tersebut cukup kuat untuk menjadi titik awal, tetapi
belum memenuhi kebutuhan regulatory routing secara lengkap.

Audit implementasi menemukan enam fakta utama:

1. `ProductType` saat ini mewakili kategori produk operasional seperti medicine,
   medical device, BMHP, herbal, supplement, dan cosmetic; kategori ini bukan
   klasifikasi regulasi.
2. Field `Medicine::classification` adalah klasifikasi konfiguratif berbentuk
   string yang juga dipakai untuk prescription policy. Field ini belum menjadi
   regulatory master yang ternormalisasi, memiliki sumber hukum, versi, dan masa
   berlaku.
3. `ProcurementLetterService::resolveForPurchase()` menentukan surat dari
   `product_type`, menerima pilihan surat dari user, dan mengembalikan satu
   `ProcurementLetter` untuk satu Purchase Order.
4. Purchase Order hanya menyimpan satu `procurement_letter_id`, sedangkan satu PO
   campuran dapat secara sah membutuhkan beberapa dokumen terpisah. Narkotika
   bahkan membutuhkan satu Surat Pesanan untuk satu jenis Narkotika.
5. Document Template dan Document Registry telah menyediakan fondasi versioning,
   storage, print history, signature, dan source traceability, tetapi pemetaan
   procurement saat ini masih berbasis pencocokan string serta belum mencakup
   Psikotropika dan Narkotika.
6. Nomor Purchase Order dan tipe nomor Surat Pesanan masih beririsan melalui
   `document_number_type`; keduanya perlu dipisahkan sebagai identitas dokumen
   yang berbeda tanpa mengubah identitas transaksi sumber.

Regulasi aktif mewajibkan pemisahan Surat Pesanan Narkotika, Psikotropika, dan
Prekursor Farmasi dari pesanan barang lain. Satu Surat Pesanan Narkotika hanya
boleh memuat satu jenis Narkotika, sedangkan Surat Pesanan Psikotropika atau
Prekursor dapat memuat satu atau beberapa jenis dalam kategorinya. Dokumen
pengadaan juga harus tertelusur, dapat ditunjukkan, memiliki hubungan dengan
faktur/surat pengiriman, dan untuk sistem elektronik memerlukan otoritas,
backup, retrieval, serta bukti penerimaan pemasok.

Arsitektur target menetapkan:

```text
Approved Purchase Order Snapshot
    -> Regulatory Resolver
    -> Document Resolver
    -> Template Resolver
    -> Canonical Document Snapshot
    -> PDF / Excel / Print Friendly
    -> Document Registry and Delivery Evidence
```

Resolver bekerja otomatis. User tidak memilih jenis dokumen. Satu Purchase Order
dapat menghasilkan satu `Document Package` dengan banyak `Document Instance`.
Setiap baris PO harus tercakup tepat satu kali dalam dokumen pengadaan yang
ditentukan resolver, tanpa duplikasi dan tanpa kehilangan item.

Keputusan utama:

| Keputusan | Status |
| --- | --- |
| Pisahkan Product Category dan Regulatory Category | APPROVED |
| Surat Pesanan berasal dari approved Purchase Order | APPROVED |
| Regulatory dan Document Type ditentukan otomatis | APPROVED |
| Satu PO dapat menghasilkan banyak dokumen | APPROVED |
| Narkotika satu jenis per Surat Pesanan | REQUIRED |
| Psikotropika, Prekursor, dan Narkotika terpisah dari barang lain | REQUIRED |
| Alkes/BMHP mengikuti regulatory identity dan supplier profile | APPROVED |
| Satu canonical snapshot untuk PDF, Excel, dan print | APPROVED |
| Reuse Document Template, Registry, export, dan print existing | APPROVED |
| Tidak membuat regulatory engine inti baru | APPROVED |

## 2. Current ERP Capability

### 2.1 Implementation Evidence

| Area | Implementasi aktual | Penilaian |
| --- | --- | --- |
| Kategori produk | `app/Enums/ProductType.php` dan `medicines.product_type` | CURRENT, kategori operasional |
| Klasifikasi produk | `medicines.classification` dan `config/pharmacy.php` | CURRENT, belum regulatory master |
| Surat pengadaan | `ProcurementLetter`, `ProcurementLetterProductType`, dan `ProcurementLetterService` | CURRENT, dapat dikonfigurasi per Product Type |
| Relasi PO | `purchase_orders.procurement_letter_id` | CURRENT, satu surat untuk satu PO |
| Pemilihan surat | `resources/views/master/purchases/index.blade.php` | CURRENT, user dapat memilih atau memakai default |
| Resolution | `ProcurementLetterService::resolveForPurchase()` | CURRENT, berbasis Product Type |
| Penomoran | `ProcurementLetter.document_number_type` dipakai oleh `PurchaseService` | CURRENT, identitas PO dan SP belum dipisahkan |
| Template | `DocumentTemplateService` dan `DocumentTemplate` | CURRENT, template/version/default tersedia |
| Tipe dokumen | `DocumentType` | CURRENT, metadata source module, print type, retention, dan meta tersedia |
| Registry | `DocumentRegistryService` dan `DocumentRegistry` | CURRENT, source, version, status, storage, checksum, dan metadata tersedia |
| Signature | Document signature dan signature history existing | CURRENT, dapat digunakan kembali |
| Export | `ImportExportService` dan export infrastructure existing | CURRENT, reusable renderer integration point |
| Print | `ReceiptService` dan print registry existing | CURRENT, reusable print infrastructure |
| Apoteker | `Pharmacist` memiliki SIP, STR, dan SIP history | CURRENT, perlu authority snapshot per dokumen |
| Cabang | `Branch` memiliki nama dan alamat operasional | CURRENT, identitas legal sarana belum lengkap |
| Supplier | `Supplier` memiliki data komersial dan pembayaran | CURRENT, profil legal/regulatory distributor belum lengkap |

### 2.2 Existing Procurement Letter Types

`DocumentTemplateService` saat ini mengenali:

- `procurement-letter.regular`
- `procurement-letter.oot`
- `procurement-letter.prekursor`
- `procurement-letter.alkes-bmhp`

Pemetaan kategori menggunakan pencarian teks pada nama/kategori surat. Belum
terdapat tipe first-class untuk:

- Surat Pesanan Psikotropika.
- Surat Pesanan Narkotika.
- Surat Pesanan Alat Kesehatan yang terpisah dari BMHP.
- Surat Pesanan BMHP yang terpisah dari Alkes.
- Paket dokumen 1:N dari satu PO.

### 2.3 Existing Flow

```mermaid
flowchart LR
    PR["Purchase Request"] --> Approval["Approval"]
    Approval --> PO["Purchase Order"]
    PO --> Resolver["ProcurementLetterService"]
    Resolver --> OneLetter["One Procurement Letter"]
    OneLetter --> Number["Purchase Number"]
    PO --> GR["Goods Receiving"]
    GR --> Invoice["Supplier Invoice"]
    Invoice --> Payment["Supplier Payment"]
```

Flow transaksi pengadaan sudah benar sebagai fondasi. Gap berada pada klasifikasi
regulasi dan pembentukan dokumen setelah PO, bukan pada kebutuhan untuk mengganti
workflow pengadaan.

### 2.4 Reusable Components

Komponen berikut harus dipertahankan pada Part implementasi:

- Purchase Request dan Approval existing sebagai sumber kebutuhan dan otorisasi.
- Purchase Order existing sebagai sumber resmi Surat Pesanan.
- Purchase Service sebagai transaction boundary.
- Supplier dan Branch existing sebagai aggregate master yang diperluas secara
  additive.
- Pharmacist dan SIP history existing.
- Document Type, Document Template, Document Registry, signature, storage,
  checksum, print history, export, dan audit existing.
- Goods Receiving, Invoice, dan Payment existing.

Komponen tersebut tidak perlu diganti oleh sebuah monolithic Regulatory Engine.
Kebutuhan target dapat dipenuhi oleh resolver dan rule catalog yang
terkonfigurasi.

## 3. Regulatory Scope

### 3.1 Scope of Documents

| Kode analisis | Dokumen | Tujuan bisnis |
| --- | --- | --- |
| REG-DOC-01 | Surat Pesanan Obat Reguler | Otorisasi pengadaan obat non-NPP kepada pemasok yang sah |
| REG-DOC-02 | Surat Pesanan OOT | Pengendalian pengadaan Obat-Obat Tertentu yang sering disalahgunakan |
| REG-DOC-03 | Surat Pesanan Prekursor | Pengadaan Prekursor Farmasi secara terpisah dan tertelusur |
| REG-DOC-04 | Surat Pesanan Psikotropika | Pengadaan Psikotropika secara terpisah dan tertelusur |
| REG-DOC-05 | Surat Pesanan Narkotika | Pengadaan satu jenis Narkotika per Surat Pesanan |
| REG-DOC-06 | Surat Pesanan Alat Kesehatan | Dokumen operasional pengadaan Alkes jika diwajibkan supplier profile |
| REG-DOC-07 | Surat Pesanan BMHP | Dokumen operasional pengadaan BMHP jika diwajibkan supplier profile |
| REG-DOC-08 | Purchase Order Standar | Dokumen komersial untuk barang yang tidak membutuhkan SP khusus |

OOT dimasukkan sebagai scope wajib walaupun tidak tercantum pada daftar minimum
awal. Alasannya adalah PerBPOM Nomor 12 Tahun 2025 berstatus berlaku dan ERP saat
ini telah mengenali `procurement-letter.oot`. OOT tetap dipisahkan dari Product
Category.

### 3.2 Related Operational Documents

Dokumen berikut bukan seluruhnya output dari resolver Surat Pesanan, tetapi wajib
memiliki traceability ke `Document Package`:

| Dokumen terkait | Hubungan |
| --- | --- |
| Purchase Request dan approval record | Asal kebutuhan dan otorisasi internal |
| Approved Purchase Order snapshot | Sumber tunggal pembentukan Surat Pesanan |
| Bukti kirim/email/API/portal distributor | Bukti pengiriman dokumen |
| Acknowledgement pemasok | Bukti pesanan elektronik diterima |
| Faktur pembelian | Bukti komersial dan dasar invoice |
| Surat jalan/surat pengiriman barang | Dasar penerimaan fisik |
| Goods Receiving Note | Hasil penerimaan dan pemeriksaan |
| Berita Acara Ketidaksesuaian | Selisih jenis, jumlah, mutu, batch, ED, atau cold chain |
| Supplier Return | Pengembalian barang kepada pemasok |
| Credit Note | Penyelesaian nilai retur/koreksi pemasok |
| Log suhu/cold chain evidence | Bukti kondisi penerimaan produk yang mensyaratkan suhu |
| Recall notice dan recall execution | Penelusuran produk yang ditarik |
| Berita Acara Pemusnahan | Bukti disposition akhir bila relevan |
| Laporan Narkotika/Psikotropika | Pelaporan periodik yang memakai data dokumen dan stok |
| Audit trail | Siapa, kapan, aturan, template, versi, dan tindakan dokumen |

### 3.3 Official Regulatory Baseline

Baseline berikut diverifikasi terhadap portal resmi pada 24 Juli 2026:

| Sumber resmi | Status dan relevansi |
| --- | --- |
| [UU Nomor 17 Tahun 2023 tentang Kesehatan](https://jdih.kemkes.go.id/common/dokumen/2023uu017.pdf) | Payung hukum kesehatan |
| [PP Nomor 28 Tahun 2024](https://jdih.kemkes.go.id/documents/peraturan-pemerintah-nomor-28-tahun-2024) | Peraturan pelaksanaan UU Kesehatan |
| [Permenkes Nomor 73 Tahun 2016](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-73-tahun-2016) | Berlaku; Standar Pelayanan Kefarmasian di Apotek |
| [Permenkes Nomor 5 Tahun 2023](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2023) | Berlaku; Narkotika, Psikotropika, dan Prekursor Farmasi |
| [Permenkes Nomor 11 Tahun 2025](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-11-tahun-2025) | Berlaku; standar kegiatan usaha dan produk/jasa subsektor kesehatan |
| [Permenkes Nomor 5 Tahun 2026](https://jdih.kemkes.go.id/documents/peraturan-menteri-kesehatan-nomor-5-tahun-2026) | Berlaku; Perbekalan Kesehatan dan identitas regulatory product |
| [PerBPOM Nomor 20 Tahun 2025](https://peraturan.go.id/id/peraturan-bpom-no-20-tahun-2025) | Berlaku; standar CDOB dan kontrol dokumen dari sisi distribusi |
| [PerBPOM Nomor 12 Tahun 2025](https://jdih.pom.go.id/view/slide/1656/12/2025/e04f28465975be111cfca2c01ae98ae8) | Berlaku; OOT, mencabut pedoman Nomor 10 Tahun 2019 |
| [PerBPOM Nomor 5 Tahun 2026](https://jdih.pom.go.id/view/slide/1742/5/2026/34ce92086fac27b522596f814b3ea278) | Berlaku; pengelolaan obat di fasilitas pelayanan kefarmasian, mencabut PerBPOM Nomor 24 Tahun 2021 |

PerBPOM Nomor 24 Tahun 2021 dan Permenkes Nomor 17 Tahun 2024 tidak digunakan
sebagai baseline aktif karena masing-masing telah dicabut oleh PerBPOM Nomor 5
Tahun 2026 dan Permenkes Nomor 11 Tahun 2025. Template lama boleh dipakai sebagai
bukti historis, tetapi tidak boleh menjadi sumber rule aktif tanpa review
regulatory owner.

### 3.4 Distributor and Media Variations

Variasi yang harus disimpan sebagai konfigurasi, bukan hardcode:

- Format letterhead, logo, stempel, dan posisi tanda tangan.
- Jumlah rangkap cetak.
- Nama dokumen yang diterima distributor.
- Nomor pelanggan, kode outlet, dan kode cabang distributor.
- Kanal pengiriman: dokumen fisik, email, portal, API, atau PSE/PPMSE.
- Kebutuhan acknowledgement dan bentuk buktinya.
- Kebutuhan pemisahan PO komersial selain pemisahan Surat Pesanan regulasi.
- Format jumlah angka dan terbilang.
- Paper size, orientation, margin, dan footer.
- Kolom tambahan distributor yang tidak mengubah mandatory legal content.
- Template per distributor dan effective date.

### 3.5 Evidence Boundary for Visual Templates

Audit repository tidak menemukan file contoh visual Surat Pesanan dari user atau
distributor; yang tersedia adalah konfigurasi `ProcurementLetter`, template
metadata, dan implementasi form. Karena itu Part 1 menyetujui requirement serta
arsitektur, tetapi tidak mengklaim pixel-level template fidelity telah
tersertifikasi.

Baseline visual yang sah:

- Surat Pesanan Narkotika mengikuti contoh pada Gambar 6 lampiran PerBPOM Nomor 5
  Tahun 2026.
- Surat Pesanan Psikotropika mengikuti contoh pada Gambar 7 lampiran PerBPOM
  Nomor 5 Tahun 2026.
- Surat Pesanan Prekursor mengikuti contoh pada Gambar 8 lampiran PerBPOM Nomor 5
  Tahun 2026.
- Surat Pesanan Reguler memakai mandatory content regulasi dan contoh distributor
  yang telah diverifikasi.
- Surat Pesanan Alkes/BMHP memakai contoh distributor yang telah diverifikasi
  karena tidak ditemukan satu format khusus universal pada baseline regulasi
  aktif.
- Purchase Order Standar mengikuti format komersial existing yang disetujui
  Procurement Owner.

Setiap contoh yang diterima pada Part 2 harus diregistrasikan dengan sumber,
distributor, tanggal diterima, effective period, file hash, status approval, dan
owner. Template tidak boleh diaktifkan hanya dari screenshot tanpa provenance.

## 4. Regulatory Requirement

### 4.1 Requirement Catalog

| ID | Requirement | Jenis | Sumber/rasional |
| --- | --- | --- | --- |
| RR-001 | Surat Pesanan hanya dibentuk dari PO yang telah disetujui dan dibekukan | TARGET | Menjaga otorisasi, supplier, item, dan nilai final |
| RR-002 | PR tidak boleh menjadi sumber langsung Surat Pesanan | TARGET | PR adalah kebutuhan internal dan belum menjadi komitmen pemasok |
| RR-003 | Penerbitan harus menggunakan identitas serta kewenangan APJ yang valid | REGULATORY | PerBPOM 5/2026 dan standar Apotek |
| RR-004 | Pemasok harus teridentifikasi dan terkualifikasi untuk kategori yang dipesan | REGULATORY | PerBPOM 5/2026 dan CDOB |
| RR-005 | Surat memuat identitas sarana sesuai izin, alamat, dan kontak | REGULATORY | Ketentuan Surat Pesanan manual/elektronik |
| RR-006 | Surat memuat identitas APJ dan nomor izin praktik | REGULATORY | Ketentuan otoritas Surat Pesanan |
| RR-007 | Surat memuat nama produk, bentuk, kekuatan, jumlah, dan isi kemasan | REGULATORY | Ketentuan content Surat Pesanan |
| RR-008 | Surat memuat nomor urut, kota, dan tanggal penerbitan | REGULATORY | Ketertelusuran Surat Pesanan |
| RR-009 | Narkotika, Psikotropika, dan Prekursor memakai surat masing-masing | REGULATORY | Permenkes 5/2023 Pasal 34 |
| RR-010 | Surat Pesanan Narkotika hanya memuat satu jenis Narkotika | REGULATORY | Permenkes 5/2023 Pasal 34 ayat (3) |
| RR-011 | Surat Pesanan Psikotropika dapat memuat satu atau beberapa jenis Psikotropika | REGULATORY | Permenkes 5/2023 Pasal 34 ayat (4) |
| RR-012 | Surat Pesanan Prekursor dapat memuat satu atau beberapa jenis Prekursor | REGULATORY | Permenkes 5/2023 Pasal 34 ayat (4) |
| RR-013 | Surat NPP terpisah dari pesanan barang lain | REGULATORY | Permenkes 5/2023 Pasal 34 ayat (5) |
| RR-014 | OOT mempunyai klasifikasi dan kontrol dokumen tersendiri | REGULATORY/TARGET | PerBPOM 12/2025 dan risk control |
| RR-015 | Alkes tidak boleh ditentukan hanya dari label BMHP | TARGET | Regulatory identity berbeda dari kategori operasional |
| RR-016 | Satu PO dapat menghasilkan banyak Document Instance | TARGET | Memenuhi split dan cardinality tanpa menduplikasi PO |
| RR-017 | Setiap baris PO tercakup tepat satu kali dalam rencana dokumen | TARGET | Mencegah data hilang dan duplikat |
| RR-018 | Jenis dokumen ditentukan otomatis, bukan dipilih user | TARGET | Mencegah salah klasifikasi |
| RR-019 | Konflik atau klasifikasi tidak lengkap harus menghentikan penerbitan | TARGET | Fail closed untuk controlled product |
| RR-020 | Rule dan template harus versioned serta effective-dated | TARGET | Perubahan regulasi tanpa rewrite history |
| RR-021 | PDF, Excel, dan print memakai canonical snapshot yang sama | TARGET | Konsistensi isi lintas format |
| RR-022 | Renderer tidak boleh menentukan klasifikasi atau business rule | TARGET | Memisahkan keputusan dari presentasi |
| RR-023 | Dokumen elektronik harus dapat ditelusur dan ditampilkan kembali | REGULATORY | PerBPOM 5/2026 |
| RR-024 | Dokumen elektronik memiliki backup dan retrieval | REGULATORY | PerBPOM 5/2026 |
| RR-025 | Pengiriman elektronik memiliki bukti penerimaan pemasok | REGULATORY | PerBPOM 5/2026 |
| RR-026 | Arsip SP dikaitkan dengan faktur dan/atau surat pengiriman | REGULATORY | PerBPOM 5/2026 |
| RR-027 | Arsip dokumen pengadaan dipertahankan sekurang-kurangnya lima tahun | REGULATORY | PerBPOM 5/2026 dan Permenkes 5/2023 untuk NPP |
| RR-028 | Receiving memverifikasi dokumen, item, batch, ED, dan kondisi relevan | REGULATORY | PerBPOM 5/2026 |
| RR-029 | Perubahan PO setelah penerbitan tidak boleh diam-diam mengubah dokumen lama | TARGET | Immutability dan audit |
| RR-030 | Seluruh keputusan menyimpan rule version, template version, dan reason code | TARGET | Auditability |

### 4.2 Mandatory Content

Konten minimum lintas Surat Pesanan:

- Nomor Surat Pesanan yang unik dalam scope penomorannya.
- Kota dan tanggal penerbitan.
- Nama legal sarana sesuai izin.
- Nomor izin/PB sarana yang berlaku.
- Alamat lengkap dan kontak sarana.
- Nama dan alamat pemasok yang terkualifikasi.
- Nama APJ, kontak jika diwajibkan, dan nomor SIP.
- Tanda tangan/e-signature atau mekanisme otorisasi yang sah.
- Nama produk.
- Bentuk sediaan.
- Kekuatan.
- Jumlah.
- Satuan dan isi kemasan.
- Jumlah terbilang bila diwajibkan rule/template profile.
- Referensi PO.
- Regulatory category dan legal source disimpan sebagai metadata, walaupun tidak
  seluruhnya harus ditampilkan pada kertas.

Konten komersial seperti harga, diskon, pajak, termin, dan alamat kirim berada pada
Purchase Order Standar. Konten tersebut hanya dimunculkan pada Surat Pesanan
khusus apabila template resmi atau supplier profile mengharuskannya.

### 4.3 Electronic Document Controls

Desain dokumen elektronik harus:

- Membatasi penerbitan kepada actor dengan authority APJ yang valid.
- Menyimpan signer identity dan credential snapshot pada waktu penerbitan.
- Memvalidasi supplier qualification serta reasonableness data yang tersedia.
- Menjamin nomor urut deterministik dan tidak duplikat.
- Menyimpan source snapshot dan content hash.
- Menyimpan rule version dan template version.
- Menyediakan backup, restore, retrieval, dan export evidence.
- Menyimpan delivery channel, waktu kirim, recipient, dan acknowledgement.
- Mempertahankan versi superseded; tidak menimpa dokumen yang pernah diterbitkan.
- Dapat ditunjukkan kepada pemeriksa dalam bentuk yang sama dengan versi terbit.

## 5. Regulatory Matrix

### 5.1 Document Routing Matrix

| Regulatory route | Trigger | Document Type | Grouping | Terpisah dari barang lain | Authority | Basis |
| --- | --- | --- | --- | --- | --- | --- |
| Regular Drug | Obat yang tidak masuk controlled route aktif | Surat Pesanan Obat Reguler | Banyak line diperbolehkan | Tidak diwajibkan oleh aturan NPP | APJ/authority sesuai aturan aktif | PerBPOM 5/2026 |
| OOT | Regulatory classification OOT aktif | Surat Pesanan OOT | Berdasarkan rule version aktif | Target baseline: dokumen terpisah | APJ | PerBPOM 12/2025 dan operational risk control |
| Precursor | Regulatory classification Prekursor aktif | Surat Pesanan Prekursor | Satu atau beberapa jenis Prekursor | Ya | APJ | Permenkes 5/2023 Pasal 34 |
| Psychotropic | Regulatory classification Psikotropika aktif | Surat Pesanan Psikotropika | Satu atau beberapa jenis Psikotropika | Ya | APJ | Permenkes 5/2023 Pasal 34 |
| Narcotic | Regulatory classification Narkotika aktif | Surat Pesanan Narkotika | Tepat satu jenis per surat | Ya | APJ | Permenkes 5/2023 Pasal 34 |
| Medical Device | Regulatory identity Alat Kesehatan | Surat Pesanan Alkes atau PO Standar | Sesuai supplier profile | Tidak ada format SP khusus universal yang ditemukan | Authorized purchaser/APJ sesuai profile | Permenkes 5/2026 dan supplier contract |
| BMHP | Product Category BMHP yang regulatory identity telah ditentukan | Surat Pesanan BMHP, Alkes, Regular, atau PO Standar | Sesuai regulatory identity | Mengikuti route hasil klasifikasi | Mengikuti route | Operational category; tidak boleh diinferensikan |
| Natural Medicine/Herbal | Regulatory identity Obat Bahan Alam, non-controlled | PO Standar atau profile-specific order | Banyak line | Tidak | Authorized purchaser | Permenkes 5/2026 dan supplier profile |
| Cosmetic | Regulatory identity Kosmetik | PO Standar atau profile-specific order | Banyak line | Tidak | Authorized purchaser | Permenkes 5/2026 dan supplier profile |
| Supplement | Regulatory identity Suplemen Kesehatan | PO Standar atau profile-specific order | Banyak line | Tidak | Authorized purchaser | Permenkes 5/2026 dan supplier profile |
| Other non-regulated item | Tidak memiliki controlled route dan legal identity tervalidasi | Purchase Order Standar | Banyak line | Tidak | Authorized purchaser | Commercial procurement |

Catatan pengendali:

- Kolom "Target baseline: dokumen terpisah" untuk OOT adalah keputusan kontrol
  internal dan harus disimpan sebagai rule version, bukan sebagai hardcode.
- Alkes dan BMHP tetap mempunyai `Document Type` sendiri agar format distributor
  dapat didukung. Resolver hanya memilihnya ketika regulatory identity atau
  supplier profile yang aktif mengharuskan dokumen tersebut.
- Tidak ditemukannya format Surat Pesanan Alkes/BMHP yang universal bukan izin
  untuk mengabaikan supplier qualification, product permit, traceability, atau
  dokumen komersial.

### 5.2 Mixed PO Matrix

| Kombinasi line dalam PO | PO internal | Output document package |
| --- | --- | --- |
| Reguler + Prekursor | Dapat tetap satu PO jika supplier dan terms sama | SP Reguler + SP Prekursor |
| Reguler + Psikotropika | Dapat tetap satu PO jika supplier dan terms sama | SP Reguler + SP Psikotropika |
| Reguler + Narkotika A + Narkotika B | Dapat tetap satu PO jika supplier profile mengizinkan | SP Reguler + 1 SP Narkotika A + 1 SP Narkotika B |
| Prekursor + Psikotropika | Dapat tetap satu PO | 1 SP Prekursor + 1 SP Psikotropika |
| Psikotropika beberapa item | Dapat tetap satu PO | 1 atau beberapa SP berdasarkan rule/profile, tanpa mencampur kategori |
| Alkes + BMHP | Dapat tetap satu PO | PO Standar atau SP terpisah sesuai legal identity dan supplier profile |
| Produk dengan klasifikasi konflik | Tidak boleh diterbitkan | Resolver error; master data harus dikoreksi |
| Supplier tidak berizin untuk category | Tidak boleh diterbitkan | Qualification error; supplier/category harus diperbaiki |

Pemisahan dokumen tidak otomatis berarti pemecahan transaksi PO. Jika distributor
secara kontraktual mensyaratkan nomor PO komersial terpisah, `Supplier Profile`
memberi hasil `split_po_required`. Implementasi Part berikutnya harus menangani
hasil ini pada validasi PO sebelum approval; resolver dokumen tidak boleh
diam-diam membuat transaksi PO baru.

### 5.3 Example of Deterministic Coverage

Satu PO berisi:

- 4 line obat reguler.
- 2 line Prekursor.
- 3 line Psikotropika.
- 2 line Narkotika yang berbeda.
- 2 line Alkes.

Dengan supplier profile yang menerima PO campuran dan meminta SP Alkes, resolver
menghasilkan:

1. Satu Surat Pesanan Obat Reguler berisi 4 line.
2. Satu Surat Pesanan Prekursor berisi 2 line.
3. Satu Surat Pesanan Psikotropika berisi 3 line.
4. Dua Surat Pesanan Narkotika, masing-masing tepat 1 jenis.
5. Satu Surat Pesanan Alkes berisi 2 line.

Hasil coverage adalah 13 source line masuk tepat satu kali ke 6 dokumen. Package
tidak valid jika coverage kurang atau lebih dari 13.

## 6. Purchase Flow Analysis

### 6.1 Authoritative Flow

```mermaid
flowchart TD
    PR["Purchase Request: kebutuhan internal"] --> Approval["Approval"]
    Approval --> PO["Purchase Order: supplier, terms, approved lines"]
    PO --> Freeze["Approved PO Snapshot"]
    Freeze --> Reg["Regulatory Resolver"]
    Reg --> Doc["Document Resolver"]
    Doc --> Template["Template Resolver"]
    Template --> Package["Regulatory Document Package"]
    Package --> Send["Kirim ke Distributor"]
    Send --> Ack["Supplier Acknowledgement"]
    Ack --> GR["Goods Receiving"]
    GR --> Match["PO + SP + Surat Jalan/Faktur + Fisik"]
    Match --> Invoice["Supplier Invoice"]
    Invoice --> Payment["Supplier Payment"]
```

### 6.2 Why the Source Must Be Purchase Order

Surat Pesanan wajib berasal dari Purchase Order karena PO memiliki:

- Supplier tujuan.
- Cabang/sarana pemesan.
- Item dan quantity final setelah approval.
- Satuan dan isi kemasan pembelian.
- Harga, pajak, termin, dan informasi komersial bila dibutuhkan.
- Procurement authority dan audit.
- Status yang dapat dibekukan.

Purchase Request tidak cukup karena mewakili kebutuhan internal dan dapat belum
memiliki supplier, terms, kuantitas final, klasifikasi supplier, atau keputusan
pengadaan yang disetujui. Membentuk Surat Pesanan dari PR akan menciptakan
komitmen eksternal sebelum keputusan procurement final.

### 6.3 Lifecycle of a Regulatory Document

| Status | Makna | Guardrail |
| --- | --- | --- |
| Planned | Resolver berhasil membuat rencana dari approved PO snapshot | Belum memiliki nomor resmi |
| Generated | Canonical snapshot dan file awal dibentuk | Idempotency key aktif |
| Issued | Nomor, signer authority, dan timestamp penerbitan dikunci | Konten immutable |
| Dispatched | Dokumen dikirim melalui channel tercatat | Recipient dan waktu kirim wajib |
| Acknowledged | Pemasok mengonfirmasi penerimaan | Evidence disimpan |
| Partially Fulfilled | Sebagian line diterima | Tidak mengubah dokumen terbit |
| Fulfilled | Seluruh line selesai atau ditutup sah | Link ke receiving tersedia |
| Superseded | Diganti dokumen versi baru dengan alasan | Versi lama tetap tersimpan |
| Cancelled | Dibatalkan sebelum/menurut prosedur yang sah | Actor, reason, dan approval tercatat |

### 6.4 Change Handling

- Perubahan draft PO tidak menghasilkan dokumen resmi.
- Setelah PO disetujui, hash source snapshot menjadi dasar package.
- Perubahan material setelah dokumen `Issued` harus memakai amendment/supersede
  dengan reason dan approval; file lama tidak diubah.
- Receiving selalu mereferensikan document instance yang benar.
- Quantity received tidak mengubah quantity ordered pada snapshot.
- Backorder dan partial receiving disimpan sebagai fulfillment, bukan rewrite SP.
- Pembatalan PO tidak menghapus dokumen; status dan alasan pembatalan ditautkan.

### 6.5 Receiving Controls

Goods Receiving harus dapat membandingkan:

- Supplier dan tujuan fasilitas.
- PO dan Surat Pesanan.
- Faktur dan/atau surat pengiriman.
- Produk, bentuk, kekuatan, dan isi kemasan.
- Quantity ordered, shipped, accepted, rejected, dan outstanding.
- Nomor batch.
- Tanggal kedaluwarsa.
- Kondisi fisik dan segel.
- Cold chain evidence jika relevan.
- Regulatory category dan dokumen yang melandasi line.

Selisih tidak boleh dikoreksi dengan mengubah Surat Pesanan lama. Selisih
ditangani oleh exception/berita acara, receiving decision, supplier return,
credit note, atau dokumen koreksi existing.

## 7. Product Classification

### 7.1 Separation of Concerns

Product Category menjawab "produk ini dikelola secara operasional sebagai apa?"
Regulatory Category menjawab "aturan pengadaan apa yang berlaku pada tanggal
transaksi?" Keduanya tidak boleh disatukan.

| Product Category | Contoh tujuan operasional | Tidak otomatis berarti |
| --- | --- | --- |
| Obat | Search, merchandising, stock, sale | Obat Reguler |
| Alat Kesehatan | Catalog dan izin edar Alkes | SP Alkes selalu wajib |
| BMHP | Consumable medical supplies | Non-regulasi |
| Obat Bahan Alam/Herbal | Catalog produk bahan alam | Obat Reguler |
| Kosmetik | Catalog kosmetik | Non-regulasi tanpa izin |
| Suplemen Kesehatan | Catalog suplemen | Obat Reguler |
| Obat Kuasi | Catalog regulatory product | Obat Reguler |
| PKRT | Catalog perbekalan rumah tangga | Alkes |
| Produk Lain | Item non-farmasi | Boleh melewati validasi master |

### 7.2 Target Product Category Catalog

Product Category target minimum:

- `medicine`
- `medical_device`
- `bmhp`
- `natural_medicine`
- `cosmetic`
- `health_supplement`
- `quasi_drug`
- `pkrt`
- `other`

Kode existing harus dipertahankan melalui compatibility mapping. Pergantian label
tidak boleh mengubah transaksi historis.

### 7.3 Product Regulatory Identity

Satu produk membutuhkan identitas berikut hanya ketika relevan secara bisnis:

- Legal product family.
- Nomor izin edar/notifikasi/izin relevan.
- Pemegang izin edar.
- Bentuk sediaan.
- Kekuatan.
- Satuan dosis.
- Isi kemasan pembelian.
- Bahan aktif yang ternormalisasi.
- Regulatory classification dengan effective date.
- Legal source/version.
- Status verifikasi.

BMHP adalah kategori operasional. Sebuah BMHP dapat secara legal merupakan Alat
Kesehatan, Sediaan Farmasi, atau perbekalan lain. Karena itu resolver tidak boleh
menggunakan `product_type=bmhp` sebagai satu-satunya bukti document route.

### 7.4 Active Ingredient and Strength

Nama zat aktif tidak boleh hanya disimpan sebagai free text pada nama produk.
Desain target mendukung:

- Satu produk memiliki satu atau beberapa bahan aktif.
- Setiap bahan aktif memiliki nama canonical dan alias.
- Strength memiliki nilai, unit, denominator bila relevan, dan display text.
- Regulatory rule dapat mereferensikan bahan aktif, product registration, atau
  classification assignment.
- Perubahan daftar zat yang dikendalikan mengaktifkan rule version baru tanpa
  mengubah source code.

### 7.5 Historical Integrity

Transaksi dan dokumen menyimpan snapshot product identity. Perubahan nama,
classification, SIP, supplier, atau template setelah penerbitan tidak mengubah
dokumen historis. Master data current dan historical snapshot adalah dua
tanggung jawab yang berbeda.

## 8. Regulatory Classification

### 8.1 Target Regulatory Catalog

| Code | Nama | Karakter |
| --- | --- | --- |
| `regular_drug` | Obat Reguler | Route obat non-controlled |
| `oot` | Obat-Obat Tertentu | Controlled operational route |
| `precursor` | Prekursor Farmasi | NPP, surat terpisah |
| `psychotropic` | Psikotropika | NPP, surat terpisah |
| `narcotic` | Narkotika | NPP, satu jenis per surat |
| `medical_device` | Alat Kesehatan | Legal product identity |
| `natural_medicine` | Obat Bahan Alam | Non-NPP kecuali rule lain berlaku |
| `cosmetic` | Kosmetik | Product-specific regulatory identity |
| `health_supplement` | Suplemen Kesehatan | Product-specific regulatory identity |
| `quasi_drug` | Obat Kuasi | Product-specific regulatory identity |
| `pkrt` | Perbekalan Kesehatan Rumah Tangga | Product-specific regulatory identity |
| `non_regulated_procurement` | Procurement non-regulasi khusus | PO Standar |

BMHP tidak ditempatkan sebagai regulatory class universal. `bmhp` tetap Product
Category; document route ditentukan oleh legal identity produknya. `BMHP_ORDER`
tetap tersedia sebagai Document Type untuk variasi operasional distributor.

### 8.2 Classification Assignment

Satu assignment minimum memuat:

- Product.
- Regulatory category.
- Legal basis identifier.
- Effective from.
- Effective until.
- Verification status.
- Verified by.
- Verified at.
- Evidence reference.
- Exclusivity group.
- Routing priority.
- Notes/reason.

Status assignment:

| Status | Efek |
| --- | --- |
| Draft | Tidak boleh dipakai resolver |
| Under Review | Tidak boleh dipakai resolver |
| Active | Boleh dipakai untuk effective date |
| Suspended | Penerbitan baru diblokir |
| Retired | Tetap dapat dibaca untuk history |

### 8.3 Conflict Resolution

Priority tidak ditanam di source code. Rule version menentukan exclusivity,
priority, grouping, dan document type. Baseline controlled routes wajib menjaga
Narkotika, Psikotropika, dan Prekursor secara terpisah.

Jika satu line memperoleh lebih dari satu assignment yang saling eksklusif:

1. Resolver tidak memilih secara spekulatif.
2. Rencana dokumen diberi `classification_conflict`.
3. Penerbitan dihentikan.
4. Regulatory master owner memperbaiki assignment dan evidence.
5. Resolver dijalankan ulang terhadap source snapshot yang sama.

### 8.4 Effective Date

Classification yang dipakai adalah assignment yang berlaku pada `issued_at`, bukan
sekadar nilai current. Jika PO disetujui sebelum perubahan regulasi tetapi dokumen
diterbitkan setelah perubahan berlaku, rule aktivasi harus secara eksplisit
menentukan treatment. Keputusan tersebut dicatat sebagai regulation transition
policy dan bukan hardcode tanggal.

## 9. Document Classification

### 9.1 Target Document Types

| Code | Nama | Regulatory/Operational | Multiplicity |
| --- | --- | --- | --- |
| `REGULAR_DRUG_ORDER` | Surat Pesanan Obat Reguler | Regulatory | Banyak line per dokumen |
| `OOT_ORDER` | Surat Pesanan OOT | Regulatory/control | Sesuai rule aktif |
| `PRECURSOR_ORDER` | Surat Pesanan Prekursor | Regulatory | Banyak line satu category |
| `PSYCHOTROPIC_ORDER` | Surat Pesanan Psikotropika | Regulatory | Banyak line satu category |
| `NARCOTIC_ORDER` | Surat Pesanan Narkotika | Regulatory | Satu jenis per dokumen |
| `MEDICAL_DEVICE_ORDER` | Surat Pesanan Alat Kesehatan | Operational profile | Banyak line sesuai profile |
| `BMHP_ORDER` | Surat Pesanan BMHP | Operational profile | Banyak line sesuai profile |
| `STANDARD_PURCHASE_ORDER` | Purchase Order Standar | Commercial | Banyak line |

### 9.2 Document Type Attributes

Document Type harus dapat dikonfigurasi dengan:

- Code dan nama.
- Source module.
- Regulatory category compatibility.
- Grouping key.
- Maximum distinct product per instance.
- Separation group.
- Required authority role.
- Required content schema.
- Retention period.
- Numbering profile.
- Supported output format.
- Delivery channel policy.
- Acknowledgement requirement.
- Effective date.
- Legal source reference.
- Active status.

### 9.3 Document Package

`Document Package` adalah manifest semua dokumen yang berasal dari satu approved
PO snapshot. Package memuat:

- Source PO identity dan snapshot hash.
- Resolver rule version.
- Daftar source line.
- Daftar Document Instance.
- Coverage count dan coverage hash.
- Error/warning reason code.
- Created/resolved/issued actor context.
- Package status.

`Document Instance` memuat satu dokumen spesifik:

- Document Type.
- Line references.
- Document number.
- Template version.
- Signer snapshot.
- Canonical content snapshot.
- PDF, Excel, dan print representations.
- Content/file checksum.
- Delivery and acknowledgement evidence.
- Registry identity.
- Supersession lineage.

### 9.4 Numbering

Nomor PO dan nomor Surat Pesanan adalah nomor dokumen berbeda:

- PO number mengidentifikasi transaksi komersial.
- SP number mengidentifikasi dokumen regulasi.
- Setiap Document Type dapat memiliki sequence dan reset policy sendiri.
- Scope sequence dapat meliputi branch, facility, document type, dan period.
- Alokasi nomor harus atomic dan idempotent.
- Regenerasi file dari instance yang sama tidak mengalokasikan nomor baru.
- Superseding document mengikuti numbering policy dan menyimpan referensi versi
  sebelumnya.

### 9.5 Output Parity

PDF, Excel, dan Print Friendly harus berasal dari canonical content yang sama:

| Elemen | PDF | Excel | Print |
| --- | --- | --- | --- |
| Identitas sarana | Wajib | Wajib | Wajib |
| Identitas APJ | Wajib | Wajib | Wajib |
| Supplier | Wajib | Wajib | Wajib |
| Nomor/tanggal/kota | Wajib | Wajib | Wajib |
| Item/form/strength/qty/package | Wajib | Wajib | Wajib |
| Signature representation | Sesuai policy | Metadata/protected area | Sesuai policy |
| Footer/version/reference | Wajib | Wajib | Wajib |
| Page number | Untuk multi-page | Sheet/page setup | Untuk multi-page |

Kesamaan yang diwajibkan adalah kesamaan data, urutan logis, identitas, dan
traceability. Perbedaan teknis media seperti pagination Excel tidak boleh
menyebabkan perbedaan isi.

### 9.6 Layout Fidelity Acceptance

Template dinyatakan menyerupai format resmi/distributor hanya jika:

- Mandatory fields dan grouping sama dengan evidence source.
- Header, judul, identitas, tabel, signature block, footer, copy label, dan page
  number mempunyai posisi logis yang setara.
- Paper size, orientation, margin, dan pagination telah dibandingkan.
- PDF, Excel print preview, dan browser print diperiksa pada data kosong minimum,
  satu halaman, dan multi-page.
- Long product name, multi-ingredient, strength, package, dan quantity terbilang
  tidak terpotong.
- Regulatory Owner menyetujui legal content.
- Procurement Owner/distributor profile owner menyetujui variasi operasional.
- QA menyimpan visual comparison evidence beserta template version dan hash.

Visual fidelity tidak boleh dicapai dengan menanam regulatory decision di dalam
template. Template hanya menampilkan canonical snapshot.

## 10. Master Data Requirement

Bagian ini mendeskripsikan kebutuhan data target, bukan perubahan database pada
Part 1.

### 10.1 Product Master

| Field/relationship konseptual | Kebutuhan bisnis | Sumber |
| --- | --- | --- |
| Product Category | Operasional catalog dan workflow | Existing + target separation |
| Legal Product Family | Menentukan identitas produk menurut regulasi | Permenkes 5/2026 |
| Regulatory Assignment | Menentukan route dokumen pada effective date | Resolver requirement |
| Active Ingredient | Identifikasi OOT/NPP dan content | Regulatory document content |
| Strength | Content wajib Surat Pesanan | PerBPOM 5/2026 |
| Dosage Form | Content wajib Surat Pesanan obat | PerBPOM 5/2026 |
| Purchase Unit | Quantity order | Existing procurement |
| Package Content | Isi kemasan penyaluran | PerBPOM 5/2026 |
| Registration/Permit Number | Verifikasi legal product identity | Product governance |
| Registration Holder | Traceability legal product | Product governance |
| Classification Evidence | Audit dan review | Regulatory governance |

Field yang tidak mempunyai hubungan dengan routing, content wajib, legalitas,
traceability, atau operasional existing tidak masuk scope.

### 10.2 Facility and Branch Master

| Field konseptual | Kebutuhan |
| --- | --- |
| Legal facility name | Nama sesuai izin |
| Facility/PB/license number | Identitas sarana |
| Full legal address | Content Surat Pesanan |
| City/regency | Kota penerbitan dan jurisdiction |
| Phone/email | Content dan delivery |
| Stamp/logo asset | Template resmi/profile |
| APJ assignment | Otoritas penerbitan |
| APJ assignment effective period | Validasi pada issued_at |
| Regulatory reporting identity | Traceability dan pelaporan |

`Branch` existing tetap menjadi anchor. Tidak perlu membuat aggregate cabang baru.

### 10.3 Pharmacist and Authority

| Field/relationship konseptual | Kebutuhan |
| --- | --- |
| Pharmacist identity | Signer identity |
| SIP number | Authority |
| SIP validity | Valid pada issued_at |
| STR reference | Professional identity bila dibutuhkan |
| Contact | Content elektronik bila diwajibkan |
| Facility assignment | Membatasi authority pada sarana |
| Delegation/authority type | Menentukan jenis dokumen yang boleh diterbitkan |
| Signature profile | Wet/electronic signature representation |

ERP telah memiliki pharmacist, SIP, STR, dan SIP history. Target memperluas
authority relationship dan mengambil immutable snapshot; data existing tidak
diganti.

### 10.4 Supplier Master

| Field/relationship konseptual | Kebutuhan |
| --- | --- |
| Legal supplier name | Content Surat Pesanan |
| Facility type | PBF/PBF cabang/distributor Alkes/pemasok lain |
| License number and validity | Supplier qualification |
| Full legal address and contact | Content dan delivery |
| Eligible regulatory categories | Mencegah order ke supplier yang tidak berhak |
| Customer/outlet code | Variasi distributor |
| Order channel | Fisik/email/portal/API/PSE |
| Acknowledgement method | Bukti penerimaan pesanan |
| Document profile | Variasi template/copy/paper/content |
| Commercial split policy | Menentukan kebutuhan split PO sebelum approval |

### 10.5 Regulatory Rule Master

| Attribute | Fungsi |
| --- | --- |
| Rule code/version | Identitas keputusan |
| Legal source | Evidence |
| Effective period | Perubahan regulasi |
| Regulatory category | Trigger |
| Document Type | Output |
| Separation group | Larangan campur |
| Grouping key | Cara membentuk instance |
| Maximum distinct products | Satu jenis untuk Narkotika |
| Authority role | Signer requirement |
| Required fields | Content validation |
| Retention period | Archive policy |
| Delivery/ack policy | Electronic control |
| Priority/exclusivity | Conflict handling |
| Status and approval | Governance |

### 10.6 Template Master

Template resolution membutuhkan:

- Document Type.
- Output format.
- Template code dan version.
- Effective period.
- Supplier profile scope.
- Facility/branch scope bila sah.
- Paper size dan orientation.
- Header/footer.
- Required field bindings.
- Repeating item layout.
- Signature block.
- Page numbering.
- Copy label.
- Locale/date/number format.
- Approval status.
- Content hash.

### 10.7 Document Instance and Evidence

Data minimum immutable:

- Source PO ID/number/version/hash.
- Source line IDs dan snapshot.
- Document package ID.
- Document Type dan regulatory route.
- Rule version.
- Template version.
- Facility/supplier/signer snapshot.
- Document number dan issued timestamp.
- Canonical content.
- File locations dan checksums.
- Delivery event dan acknowledgement.
- Registry, audit, retention, supersession, dan cancellation references.

## 11. Document Resolver Concept

### 11.1 Principles

Resolver target harus:

- Deterministik.
- Configurable.
- Effective-dated.
- Idempotent.
- Side-effect free pada tahap planning.
- Fail closed.
- Explainable dengan reason code.
- Tidak mengubah PO.
- Tidak mengandung rendering logic.
- Tidak bergantung pada label/free text.

### 11.2 Resolver Pipeline

```mermaid
flowchart LR
    Snapshot["Approved PO Snapshot"] --> Validate["Source Validation"]
    Validate --> Regulatory["Regulatory Resolver"]
    Regulatory --> Coverage["Classification Coverage"]
    Coverage --> Document["Document Resolver"]
    Document --> Template["Template Resolver"]
    Template --> Canonical["Canonical Snapshot"]
    Canonical --> PDF["Existing PDF Integration"]
    Canonical --> XLSX["Existing Excel Integration"]
    Canonical --> Print["Existing Print Integration"]
    PDF --> Registry["Document Registry"]
    XLSX --> Registry
    Print --> Registry
    Registry --> Delivery["Delivery + Acknowledgement"]
```

### 11.3 Stage 1 - Source Validation

Input hanya diterima jika:

- PO ada dan berstatus approved/eligible sesuai workflow existing.
- PO belum dibatalkan.
- Branch/facility legal identity lengkap.
- Supplier identity tersedia.
- Item, quantity, unit, dan package dapat diselesaikan.
- Snapshot hash dapat dibentuk.

Kegagalan menghasilkan reason code terstruktur; resolver tidak memperbaiki master
data secara otomatis.

### 11.4 Stage 2 - Regulatory Resolver

Untuk setiap PO line:

1. Ambil product regulatory assignments yang aktif pada effective date.
2. Validasi legal source dan verification status.
3. Terapkan exclusivity dan priority dari rule version.
4. Validasi supplier eligibility.
5. Hasilkan tepat satu `Regulatory Route` atau error.
6. Simpan explanation: fakta, rule, version, dan hasil.

Output tahap ini bukan file dan bukan Document Instance. Outputnya adalah
classification plan per source line.

### 11.5 Stage 3 - Classification Coverage

Guardrail:

- Set source line input harus sama dengan set line terklasifikasi.
- Tidak ada line tanpa route.
- Tidak ada line masuk dua route final.
- Quantity snapshot tidak berubah.
- Conflict dan missing assignment menghentikan proses.

### 11.6 Stage 4 - Document Resolver

Document Resolver:

1. Memetakan Regulatory Route ke Document Type dari rule aktif.
2. Menerapkan separation group.
3. Menerapkan grouping key.
4. Menerapkan maximum distinct product.
5. Menerapkan supplier document profile.
6. Membentuk daftar planned Document Instance.
7. Memvalidasi coverage ulang.

Contoh grouping key:

| Route | Grouping key baseline |
| --- | --- |
| Regular | PO + supplier + facility + regular route |
| OOT | PO + supplier + facility + OOT rule |
| Precursor | PO + supplier + facility + precursor |
| Psychotropic | PO + supplier + facility + psychotropic |
| Narcotic | PO + supplier + facility + product regulatory identity |
| Alkes/BMHP profile | PO + supplier + facility + selected profile |

### 11.7 Stage 5 - Template Resolver

Urutan resolution yang deterministik:

1. Document Type + supplier profile + facility + output format + effective date.
2. Document Type + supplier profile + output format + effective date.
3. Document Type + facility + output format + effective date.
4. Document Type default + output format + effective date.

Untuk controlled document, tidak adanya template yang approved menghasilkan
`required_template_missing`; resolver tidak memakai template regular sebagai
fallback. Untuk dokumen profile-specific non-controlled, fallback hanya diizinkan
jika rule profile menyatakannya secara eksplisit.

### 11.8 Stage 6 - Canonical Snapshot and Rendering

Canonical snapshot memuat seluruh data yang diperlukan semua format. PDF, Excel,
dan print adalah representasi dari snapshot yang sama. Renderer:

- Tidak menentukan Regulatory Category.
- Tidak mengelompokkan ulang item.
- Tidak mengubah quantity.
- Tidak memilih signer.
- Tidak membuat nomor dokumen.
- Tidak mengambil current master untuk mengganti historical snapshot.

### 11.9 Stage 7 - Registry and Delivery

Setelah issuance:

- Document Instance diregistrasikan pada Document Registry existing.
- Content hash dan file checksum disimpan.
- Print/export events tercatat.
- Delivery event menyimpan channel, recipient, actor, dan waktu.
- Acknowledgement ditautkan ke instance.
- Invoice/surat jalan/receiving ditautkan ke instance/package.
- Retention dan legal hold mengikuti rule version.

### 11.10 Idempotency

Idempotency identity minimum:

```text
source_po_id
+ source_snapshot_hash
+ rule_set_version
+ document_type
+ grouping_key
+ issue_attempt_scope
```

Permintaan berulang terhadap identity yang sama mengembalikan plan/instance yang
sama. Nomor baru hanya boleh muncul untuk issuance baru yang sah, misalnya
superseding document dengan reason dan approval.

### 11.11 Resolver Output Contract

Output konseptual:

| Bagian | Isi |
| --- | --- |
| Source | PO identity, status, version, snapshot hash |
| Rules | Regulation set dan rule versions |
| Classifications | Route dan explanation per line |
| Documents | Planned instances, grouping, template candidates |
| Coverage | Input count, output count, duplicates, omissions |
| Authorities | Facility, supplier, signer validation |
| Errors | Blocking reason codes |
| Warnings | Non-blocking operational notices |
| Evidence | Legal sources dan master evidence references |

## 12. Gap Analysis

| ID | Gap aktual | Dampak | Prioritas | Target penanganan |
| --- | --- | --- | --- | --- |
| GAP-001 | Product Type dan Regulatory Category belum dipisahkan secara first-class | Salah route dokumen | Critical | Part 2-3 |
| GAP-002 | Regulatory assignment belum versioned/effective-dated | History dan perubahan regulasi tidak aman | High | Part 2-3 |
| GAP-003 | Resolver current hanya memakai Product Type | Obat NPP dapat diperlakukan sebagai medicine biasa | Critical | Part 3-4 |
| GAP-004 | User dapat memilih Procurement Letter | Human error klasifikasi | Critical | Part 4 |
| GAP-005 | Satu PO hanya memiliki satu `procurement_letter_id` | Tidak mendukung split wajib | Critical | Part 3-4 |
| GAP-006 | Belum ada Document Package dan coverage guard | Item dapat hilang/duplikat | Critical | Part 3-4 |
| GAP-007 | Belum ada Document Type Psikotropika dan Narkotika | Dokumen wajib tidak lengkap | Critical | Part 3 |
| GAP-008 | Alkes dan BMHP digabung pada template current | Variasi legal identity/supplier tidak terwakili | High | Part 2-4 |
| GAP-009 | Mapping template berbasis substring | Tidak deterministik dan rawan salah label | High | Part 4 |
| GAP-010 | PO number dan SP number belum dipisahkan jelas | Audit dan sequence ambiguity | High | Part 3-4 |
| GAP-011 | Branch belum menyimpan seluruh legal facility identity | Mandatory content dapat kosong | High | Part 3 |
| GAP-012 | Supplier belum memiliki qualification per regulatory category | Order dapat diarahkan ke pemasok tidak sesuai | Critical | Part 3 |
| GAP-013 | Authority APJ belum di-snapshot per issuance | Signer history tidak lengkap | Critical | Part 3-4 |
| GAP-014 | Active ingredient/strength belum ternormalisasi lengkap | Klasifikasi dan content tidak andal | High | Part 3 |
| GAP-015 | Delivery acknowledgement belum first-class | Pesanan elektronik tidak memiliki bukti lengkap | High | Part 4-5 |
| GAP-016 | SP, faktur, surat jalan, dan receiving belum satu package trace | Audit retrieval lambat | High | Part 4-5 |
| GAP-017 | Renderer parity belum memakai canonical regulatory snapshot | PDF/Excel/print dapat berbeda | High | Part 4 |
| GAP-018 | Legal source dan transition policy belum dikelola sebagai master | Rule berisiko kedaluwarsa | High | Part 2-3 |
| GAP-019 | Retention current belum terbukti dipaksa per rule version | Risiko penghapusan arsip dini | High | Part 4-5 |
| GAP-020 | Belum ada regulatory certification suite | Kepatuhan belum dapat dibuktikan end-to-end | Critical | Part 5-6 |

Gap di atas adalah gap terhadap target ERP v2.2, bukan izin untuk mengubah
workflow ERP v2.1 pada Part 1.

### 12.1 Strengths That Reduce Delivery Risk

- Procurement lifecycle existing sudah lengkap.
- Approval dan audit foundation existing.
- Product, supplier, branch, pharmacist, dan purchase aggregate existing.
- Document Type, Template, Registry, signature, version, storage, checksum, dan
  print history existing.
- Export PDF/Excel serta print integration point existing.
- Full regression baseline ERP v2.1 tersedia.

## 13. Scalability Strategy

### 13.1 Metadata-Driven Extension

Kategori atau dokumen baru ditambahkan melalui:

1. Legal source/version.
2. Regulatory Category.
3. Classification assignment/evidence.
4. Rule version.
5. Document Type.
6. Template version per output/profile.
7. Required field schema.
8. Certification scenarios.

Core resolver tetap membaca contract yang sama. Penambahan jenis dokumen tidak
menambah cabang `if/else` pada renderer atau Purchase Service.

### 13.2 Effective-Dated Regulation

- Rule baru dibuat sebagai versi baru.
- Activation memerlukan review Regulatory Owner dan Architecture Owner.
- Overlap effective period untuk exclusivity group ditolak.
- Dokumen lama tetap menunjuk versi lama.
- Open PO diperlakukan oleh transition policy yang eksplisit.
- Rollback rule tidak menghapus versi; activation state dan reason diaudit.

### 13.3 Template Variability

Template resolver mendukung:

- Template nasional/default.
- Template distributor.
- Template distributor cabang.
- Template facility/cabang bila ada kebutuhan sah.
- PDF, Excel, dan print.
- Perubahan effective date.
- Bahasa/locale bila dibutuhkan.

Distributor-specific field tidak boleh menghapus mandatory regulatory content.

### 13.4 Multi-Branch and Multi-Supplier

Rule legal berlaku umum sesuai scope, sedangkan:

- Facility identity berasal dari branch/legal facility profile.
- APJ authority memiliki effective assignment per facility.
- Supplier qualification memiliki effective scope per category.
- Number sequence mempunyai scope yang terdokumentasi.
- Template supplier dipilih setelah Document Type, bukan mengganti regulatory
  decision.

### 13.5 Backward Compatibility Strategy

Part implementasi harus additive:

- Pertahankan `ProductType` existing untuk operasional.
- Pertahankan `Medicine::classification` selama compatibility period.
- Mapping data existing dilakukan ke draft regulatory assignment dan tidak
  otomatis diaktifkan tanpa verification.
- Pertahankan `ProcurementLetter` sebagai compatible configuration facade sampai
  semua konsumen beralih.
- Document Registry existing tetap menjadi registry utama.
- PO historis dan nomor historis tidak diubah.
- Existing export/print integration digunakan kembali.
- Shadow resolution membandingkan current vs target sebelum authoritative mode.

### 13.6 New Category Scenario

Jika regulasi baru memperkenalkan kategori X:

1. Regulatory Owner meregistrasikan legal source dan effective date.
2. Category X dan rule version ditambahkan.
3. Document Type dan required schema ditambahkan jika diperlukan.
4. Template PDF/Excel/print disetujui.
5. Product assignments diverifikasi.
6. Certification suite dijalankan.
7. Rule diaktifkan.

Tidak ada perubahan pada core resolver, Purchase workflow, atau renderer contract.

## 14. Risk Register

| ID | Risiko | Likelihood | Impact | Mitigasi | PIC | Residual |
| --- | --- | --- | --- | --- | --- | --- |
| R-001 | Regulasi berubah setelah template aktif | Medium | Critical | Effective-dated source/rule/template dan regulatory watch | Regulatory Owner | Low |
| R-002 | Product salah regulatory assignment | Medium | Critical | Dual review, evidence, fail closed, reconciliation | Product Master Owner + APJ | Low |
| R-003 | Narkotika tercampur atau lebih dari satu jenis per SP | Low | Critical | Separation group, cardinality guard, certification test | Procurement Tech Owner | Low |
| R-004 | Supplier tidak qualified | Medium | Critical | Supplier category qualification dan validity check | Procurement + APJ | Low |
| R-005 | SIP/APJ tidak valid saat issuance | Medium | Critical | Effective authority assignment dan issued snapshot | APJ Governance | Low |
| R-006 | Item PO hilang/duplikat saat split | Medium | Critical | Set equality, quantity coverage, package hash | Architecture + QA | Low |
| R-007 | PDF, Excel, dan print berbeda | Medium | High | Canonical snapshot dan parity tests | Document Platform Owner | Low |
| R-008 | Template distributor menghapus field wajib | Medium | Critical | Schema validation sebelum approval/activation | Regulatory Owner | Low |
| R-009 | Duplicate document number | Low | Critical | Atomic sequence dan idempotency | Platform Owner | Low |
| R-010 | Dokumen historis berubah karena master update | Medium | Critical | Immutable snapshot dan checksums | Document Governance | Low |
| R-011 | Bukti pengiriman/acknowledgement hilang | Medium | High | Delivery event, retry policy, evidence retention | Procurement Operations | Medium |
| R-012 | Arsip terhapus sebelum retention selesai | Low | Critical | Rule-based retention, legal hold, restore test | Infrastructure + Audit | Low |
| R-013 | Copy-count distributor di-hardcode sebagai aturan nasional | Medium | Medium | Supplier profile dan legal source distinction | Business Analyst | Low |
| R-014 | BMHP dianggap otomatis non-regulasi | Medium | High | Explicit legal identity dan missing-classification block | Product Master Owner | Low |
| R-015 | Legacy free-text mapping tetap authoritative | Medium | High | Shadow migration, compatibility deadline, telemetry | Architecture Owner | Low |
| R-016 | Open PO melewati pergantian regulasi | Medium | High | Explicit transition policy per rule release | Regulatory Owner | Medium |
| R-017 | User mencari pilihan manual saat resolver menolak | Medium | Medium | Explainable error, correction workflow, no override | UX + Procurement | Low |
| R-018 | Distributor menolak layout walau content legal lengkap | Medium | High | Profile validation dan distributor acceptance test | Procurement Operations | Medium |
| R-019 | Restore tidak mengembalikan file/evidence | Low | Critical | Backup scope, restore drill, checksum verification | Infrastructure | Low |
| R-020 | Legal interpretation berbeda antar auditor | Medium | High | Source citation, decision record, external legal review | Compliance Officer | Medium |

Tidak ada risiko Critical yang diterima tanpa preventive control dan certification
evidence.

## 15. ADR

### ADR-ERP-V22-001 - Source of Regulatory Documents

**Context:** PR adalah kebutuhan internal; PO memiliki supplier, terms, item final,
approval, dan identitas transaksi.

**Decision:** Surat Pesanan hanya dibuat dari approved Purchase Order snapshot.

**Consequence:** Perubahan PR tidak langsung mengubah dokumen eksternal. PO yang
belum approved tidak dapat menerbitkan Surat Pesanan.

**Rejected:** Membentuk Surat Pesanan dari Purchase Request karena belum merupakan
komitmen procurement final.

### ADR-ERP-V22-002 - Classification Separation

**Context:** Product Type existing mencampur kebutuhan catalog dengan routing
regulasi.

**Decision:** Product Category dan Regulatory Category menjadi concern terpisah.
BMHP tetap kategori operasional dan membutuhkan explicit legal identity.

**Consequence:** Satu produk dapat dikelola secara operasional sebagai BMHP namun
dirutekan sebagai Alkes jika evidence legal menyatakan demikian.

**Rejected:** Menambah Narkotika/Psikotropika/Prekursor ke Product Type karena akan
mencampur taxonomy dan regulation.

### ADR-ERP-V22-003 - Automatic Resolution

**Context:** Pilihan manual memungkinkan user memilih surat yang tidak sesuai.

**Decision:** Regulatory Route, Document Type, dan template ditentukan resolver.
User menerima penjelasan hasil dan memperbaiki master jika resolver gagal.

**Consequence:** Tidak ada manual override untuk controlled classification.

**Rejected:** Dropdown jenis surat sebagai authority utama.

### ADR-ERP-V22-004 - One PO to Many Documents

**Context:** Ketentuan NPP dan cardinality Narkotika tidak dapat diwakili satu
`procurement_letter_id`.

**Decision:** Satu PO menghasilkan satu Document Package dengan 1:N Document
Instance.

**Consequence:** PO tidak perlu diduplikasi hanya untuk menghasilkan surat yang
terpisah. Supplier profile tetap dapat meminta split PO sebelum approval.

**Rejected:** Satu PO satu surat dan duplikasi PO otomatis oleh document service.

### ADR-ERP-V22-005 - Configurable, Versioned Rules

**Context:** Regulasi, daftar zat, dan format distributor dapat berubah.

**Decision:** Classification, grouping, separation, authority, retention, dan
template memakai rule/template version dengan effective period.

**Consequence:** Category atau format baru tidak memerlukan perubahan core
resolver.

**Rejected:** Hardcoded switch berdasarkan label produk atau nama template.

### ADR-ERP-V22-006 - Canonical Content, Multiple Representations

**Context:** PDF, Excel, dan print dapat berbeda jika masing-masing membangun data.

**Decision:** Seluruh format dirender dari satu immutable canonical snapshot.

**Consequence:** Renderer existing direuse sebagai presentation adapter dan tidak
memiliki business rule.

**Rejected:** Query dan grouping terpisah pada setiap export.

### ADR-ERP-V22-007 - Fail Closed

**Context:** Fallback ke regular document berisiko menerbitkan dokumen salah untuk
produk controlled.

**Decision:** Missing classification, conflict, invalid authority, unqualified
supplier, missing required field, atau missing approved template memblokir
issuance.

**Consequence:** User mendapat reason code dan correction path yang jelas.

**Rejected:** Silent fallback ke Surat Pesanan Reguler.

### ADR-ERP-V22-008 - Reuse Existing Document Infrastructure

**Context:** ERP telah memiliki Document Type, Template, Registry, signature,
export, print, storage, checksum, dan audit.

**Decision:** Part implementasi memperluas komponen tersebut secara additive.
Tidak membuat `RegulatoryEngine`, `DocumentEngine`, `PdfEngine`, `ExcelEngine`,
atau `ReportEngine` baru.

**Consequence:** Resolver tetap kecil, teruji, dan berada di boundary procurement
serta document infrastructure existing.

**Rejected:** Monolithic regulatory/document generation engine.

## 16. Roadmap Part 2-6

### Part 2 - Regulatory Business Analysis and Contract

Scope:

- Validasi legal interpretation per document type.
- Kumpulkan contoh resmi dan format distributor yang benar-benar digunakan.
- Tetapkan canonical field dictionary.
- Tetapkan rule schema, authority, retention, transition, dan acceptance criteria.
- Tetapkan mapping legacy data tanpa aktivasi otomatis.

Exit criteria:

- Regulatory Owner dan APJ menandatangani matrix.
- Seluruh mandatory field memiliki source dan owner.
- Variasi distributor diklasifikasi sebagai profile.
- Tidak ada classification ambiguity.

### Part 3 - Regulatory Master Data Foundation

Scope:

- Additive regulatory catalog dan legal source registry.
- Product regulatory assignments dan normalized ingredients/strength.
- Facility legal identity dan APJ authority.
- Supplier qualification dan document profile.
- Document Type lengkap, numbering profile, rule version, dan template metadata.
- Compatibility mapping untuk data existing.

Exit criteria:

- Migration review dan rollback plan disetujui.
- Legacy data reconciliation lengkap.
- Controlled product tidak dapat berstatus Active tanpa evidence.
- Existing ERP v2.1 regression tetap pass.

### Part 4 - Resolver and Document Generation Integration

Scope:

- Regulatory Resolver.
- Document Resolver.
- Template Resolver.
- Document Package dan coverage guard.
- Canonical snapshot.
- Integrasi PDF, Excel, print, Registry, signature, delivery, dan acknowledgement.
- Shadow mode terhadap Procurement Letter existing.

Exit criteria:

- Semua matrix case deterministik.
- Narkotika cardinality dan NPP separation pass.
- PDF/Excel/print parity pass.
- Duplicate issuance dan numbering concurrency pass.
- Tidak ada renderer dengan business rule.

### Part 5 - Procurement and Operational Validation

Scope:

- Integrasi PO approval sampai supplier acknowledgement.
- Receiving match ke SP, PO, invoice/surat jalan, batch, ED, dan exception.
- Supplier return, credit note, audit, reporting, retention, backup, dan restore.
- UAT dengan Purchasing, APJ, Warehouse, Finance, Auditor, dan distributor profile.

Exit criteria:

- End-to-end traceability pass.
- Negative, permission, expired SIP, unqualified supplier, duplicate submit, dan
  concurrent issuance pass.
- Recovery mengembalikan snapshot, file, checksum, dan acknowledgement.
- Tidak ada financial/inventory mutation dari resolver.

### Part 6 - Regulatory Certification and Production Readiness

Scope:

- Full regression.
- Regulatory scenario certification.
- Legal/document sampling.
- Performance dan high-volume generation.
- Cutover, monitoring, incident, rollback, retention, dan audit runbook.
- Production decision.

Exit criteria:

- Tidak ada Critical/High regulatory finding.
- Seluruh controlled product memiliki active verified assignment.
- Seluruh template active mendapat approval.
- Full regression pass.
- Regulatory Owner, APJ, Architecture, QA, Operations, dan Audit sign-off.

## 17. Final Recommendation

### 17.1 Recommended Architecture

Adopsi arsitektur resolver berlapis yang:

- Menggunakan approved PO snapshot sebagai source tunggal.
- Memisahkan taxonomy produk dan regulation.
- Menghasilkan package 1:N.
- Menjalankan split/cardinality dari versioned rule.
- Menggunakan Document Type dan Template existing sebagai fondasi.
- Menggunakan satu canonical snapshot untuk semua output.
- Menyimpan immutable lineage dari PO sampai acknowledgement dan receiving.
- Gagal secara aman ketika evidence belum lengkap.

### 17.2 Implementation Priorities

Urutan prioritas:

1. Legal source, classification, product identity, facility, APJ authority, dan
   supplier qualification.
2. Document Package, numbering separation, dan coverage guard.
3. Controlled document types serta approved templates.
4. Resolver dan canonical snapshot.
5. Delivery acknowledgement serta receiving traceability.
6. Certification, backup/restore, monitoring, dan operational sign-off.

### 17.3 Governance Recommendation

- Regulatory Owner bertanggung jawab atas legal source, interpretation, effective
  date, dan transition policy.
- APJ bertanggung jawab atas validasi operational applicability dan authority.
- Product Master Owner bertanggung jawab atas assignment dan evidence.
- Procurement Owner bertanggung jawab atas supplier profile dan acceptance.
- Architecture Owner menjaga resolver generic dan backward compatibility.
- Document Governance menjaga template, numbering, retention, dan registry.
- QA membuktikan matrix, negative cases, parity, concurrency, dan recovery.
- Auditor memverifikasi history tidak berubah serta evidence dapat ditelusuri.

### 17.4 Guardrails for Part 2

- Tidak mengaktifkan regulatory assignment dari free text tanpa verification.
- Tidak menyalin format distributor menjadi rule nasional.
- Tidak mencampur NPP dengan barang lain.
- Tidak memakai regular fallback untuk controlled product.
- Tidak mengubah PO historis atau dokumen historis.
- Tidak menaruh business rule dalam Blade, PDF, Excel, atau print template.
- Tidak membuat engine baru jika resolver dan infrastructure existing cukup.

## 18. Final Decision

### 18.1 Quality Gate

| Quality Gate | Status | Evidence |
| --- | --- | --- |
| Seluruh dokumen regulasi minimum teridentifikasi | PASS | Section 3.1 |
| Dokumen operasional terkait teridentifikasi | PASS | Section 3.2 |
| Baseline regulasi aktif diverifikasi | PASS | Section 3.3 |
| Purchase Flow tervalidasi | PASS | Section 6 |
| SP berasal dari Purchase Order | PASS | Section 6.2 dan ADR-ERP-V22-001 |
| Product Classification selesai | PASS | Section 7 |
| Regulatory Classification selesai | PASS | Section 8 |
| Document Classification selesai | PASS | Section 9 |
| Regulatory Matrix lengkap | PASS | Section 5 |
| Mixed PO dan NPP split ditentukan | PASS | Section 5.2 |
| Master Data Requirement selesai | PASS | Section 10 |
| Document Resolver selesai didesain | PASS | Section 11 |
| Gap Analysis selesai | PASS | Section 12 |
| Scalability Strategy selesai | PASS | Section 13 |
| Risk Register selesai | PASS | Section 14 |
| ADR selesai | PASS | Section 15 |
| Roadmap Part 2-6 selesai | PASS | Section 16 |
| Tidak ada perubahan source code | PASS | Documentation-only change |
| Tidak ada migration/database | PASS | Documentation-only change |
| Tidak ada workflow/API/business rule berubah | PASS | Analysis and design only |

### 18.2 Decision

**Enterprise Regulatory Requirement Analysis = APPROVED**

**ERP v2.2 Regulatory Foundation = READY**

**Ready for ERP v2.2 Part 2 = YES**

**Enterprise Regulatory Architecture = YES**

Part 1 dinyatakan selesai sebagai documentation baseline. Tidak ada target
capability dalam dokumen ini yang boleh dianggap implemented sebelum Part terkait
lulus Business Analysis, implementation review, regression, regulatory
certification, dan production sign-off.

## Appendix A - Requirement Traceability

| Requirement group | Regulatory source/current evidence | Target component | Roadmap |
| --- | --- | --- | --- |
| NPP separation/cardinality | Permenkes 5/2023 Pasal 34 | Rule + Regulatory/Document Resolver | Part 2-4 |
| Pharmacy procurement control | Permenkes 73/2016; PerBPOM 5/2026 | Facility, APJ, supplier, document package | Part 2-5 |
| Electronic SP control | PerBPOM 5/2026 | Authority, backup, retrieval, acknowledgement | Part 3-5 |
| OOT control | PerBPOM 12/2025 | OOT category/rule/document profile | Part 2-5 |
| Distribution-side document acceptance | PerBPOM 20/2025 | Supplier qualification/profile | Part 2-5 |
| Facility/business identity | Permenkes 11/2025 | Facility and APJ master | Part 2-3 |
| Product legal identity | Permenkes 5/2026 | Product regulatory identity | Part 2-3 |
| Current product taxonomy | `ProductType`, `Medicine` | Compatibility mapping | Part 3 |
| Current procurement letter | `ProcurementLetterService` | Compatibility facade/shadow mode | Part 3-4 |
| Current document platform | Document Type/Template/Registry | Reused document infrastructure | Part 3-5 |

## Appendix B - Required Field Matrix

Legend: `R` required by regulatory/design baseline, `P` profile-dependent,
`N` not normally presented.

| Field | Regular | OOT | Precursor | Psychotropic | Narcotic | Alkes | BMHP | Standard PO |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Facility legal identity | R | R | R | R | R | R | R | R |
| Facility license/PB | R | R | R | R | R | P | P | P |
| Facility address/contact | R | R | R | R | R | R | R | R |
| Supplier legal identity | R | R | R | R | R | R | R | R |
| APJ identity/SIP | R | R | R | R | R | P | P | P |
| Document number/date/city | R | R | R | R | R | R | R | R |
| Product name | R | R | R | R | R | R | R | R |
| Dosage form | R | R | R | R | R | N | P | P |
| Strength | R | R | R | R | R | N | P | P |
| Quantity/unit | R | R | R | R | R | R | R | R |
| Package content | R | R | R | R | R | R | R | R |
| Quantity in words | P | P | P | P | P | P | P | P |
| Price/tax/terms | P | P | P | P | P | P | P | R |
| Signature/authority | R | R | R | R | R | P | P | R |
| PO reference | R | R | R | R | R | R | R | Self |
| Rule/template version metadata | R | R | R | R | R | R | R | R |

## Appendix C - Resolver Blocking Reason Codes

| Reason code | Kondisi |
| --- | --- |
| `source_po_not_approved` | PO belum eligible |
| `source_snapshot_invalid` | Snapshot/hash tidak dapat dibentuk |
| `facility_legal_identity_missing` | Identitas sarana tidak lengkap |
| `apj_authority_missing` | Tidak ada APJ assignment |
| `apj_license_invalid` | SIP tidak valid pada effective date |
| `supplier_identity_missing` | Identitas supplier tidak lengkap |
| `supplier_not_qualified` | Supplier tidak eligible untuk category |
| `product_regulatory_assignment_missing` | Classification aktif tidak tersedia |
| `classification_conflict` | Beberapa route eksklusif aktif |
| `required_product_attribute_missing` | Form/strength/package/evidence kosong |
| `rule_not_active` | Tidak ada rule version aktif |
| `required_template_missing` | Template approved tidak tersedia |
| `document_coverage_mismatch` | Line hilang atau duplikat |
| `narcotic_cardinality_violation` | Lebih dari satu jenis Narkotika dalam instance |
| `separation_violation` | Controlled category tercampur |
| `numbering_conflict` | Nomor tidak dapat dialokasikan secara unik |
| `delivery_profile_missing` | Kanal/evidence requirement tidak terdefinisi |

## Appendix D - Definition of Done for the Architecture

Arsitektur implementasi baru dapat dinyatakan sesuai ERP-V22-001 jika:

- Seluruh active product memiliki Product Category dan legal identity yang
  tervalidasi.
- Controlled product memiliki active Regulatory Assignment dan evidence.
- Seluruh supplier memiliki qualification scope.
- APJ authority valid dan effective-dated.
- Satu approved PO dapat menghasilkan package 1:N secara deterministik.
- NPP separation dan Narkotika cardinality selalu dipenuhi.
- Coverage input/output tepat sama.
- User tidak memilih Document Type.
- PDF, Excel, dan print mempunyai canonical data parity.
- Nomor SP terpisah dari nomor PO.
- Dokumen, file, signature, delivery, acknowledgement, faktur, surat jalan,
  receiving, dan audit dapat ditelusuri.
- Backup/restore mempertahankan snapshot dan checksum.
- Existing ERP v2.1 business rule, finance, inventory, route, dan API tetap
  backward compatible.
