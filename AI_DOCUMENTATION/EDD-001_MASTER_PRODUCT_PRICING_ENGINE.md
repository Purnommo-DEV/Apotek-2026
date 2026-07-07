# EDD-001 - Master Produk & Pricing Engine

Dokumen ini adalah sinkronisasi EDD-001 terhadap implementasi aktual aplikasi.
Tujuan dokumen ini adalah menjelaskan keputusan implementasi final, bukan mengubah business rule atau source code.

## Status

Status implementasi: PASS.

EDD-001 telah disesuaikan dengan implementasi aktual pada Master Produk, Cost Reference Engine, Pricing Engine, dan UI simulasi harga.

## Ruang Lingkup

EDD-001 mencakup:

- Master Produk.
- Cost Reference.
- Pricing Simulation.
- Margin policy per produk.
- Integrasi System Setting ke Pricing Engine.
- Tampilan quick action untuk detail sumber HPP acuan.

## Keputusan Implementasi Final

### 1. Pricing Simulation Menggunakan Endpoint Backend

Pricing Simulation tidak lagi dihitung oleh JavaScript sebagai business logic.

Implementasi aktual menggunakan endpoint backend:

```http
POST /products/pricing-simulation
```

Frontend mengirim input form seperti:

- `medicine_id`
- `classification`
- `tax_class`
- `cost_reference_value`
- `manual_cost_reference`
- `selling_price`
- `margin_percent`
- `margin_mode`

Backend memproses simulasi melalui `PricingEngine`.

Dengan demikian, `PricingEngine` menjadi Single Source of Truth untuk:

- Cost reference.
- Tax calculation.
- Margin calculation.
- Raw selling price.
- Rounding policy.
- Recommended selling price.

JavaScript hanya bertanggung jawab untuk:

- Mengirim input ke endpoint backend.
- Menerima response simulasi.
- Menampilkan hasil simulasi ke UI.
- Mengatur state UI seperti label Auto atau Override.

### 2. Margin Menggunakan State Auto dan Override

Margin tidak hanya dianggap sebagai nilai numerik.

Implementasi aktual menyimpan state margin melalui field:

```text
margin_mode
```

Nilai yang didukung:

- `auto`
- `override`

Mode `auto` berarti margin mengikuti default dari System Setting berdasarkan klasifikasi produk.

Mode `override` berarti margin adalah nilai manual yang disimpan pada produk dan tidak boleh ditimpa oleh perubahan klasifikasi.

Aturan final:

- Produk baru dapat dimulai dari mode Auto.
- Jika user mengubah field margin secara manual, mode berubah menjadi Override.
- Jika mode Override aktif, perubahan klasifikasi tidak boleh menimpa margin.
- Jika user memilih `Ikuti Setting`, mode kembali menjadi Auto dan margin dihitung dari System Setting terbaru.

### 3. Cost Reference Quick Action Mengikuti Sumber Data

Quick action pada kartu Cost Reference tidak lagi memakai label generik untuk semua sumber.

Label tombol mengikuti sumber aktif:

| Sumber Cost Reference | Quick Action |
| --- | --- |
| Purchase History | Lihat Faktur |
| Opening Stock | Buka Opening Stock |
| Manual | Lihat Riwayat Manual |
| Tidak Ada | Lihat Detail |

Tujuannya agar user langsung memahami konteks tindakan yang akan dibuka.

### 4. Frontend Preview Tetap Diperbolehkan

Frontend diperbolehkan menampilkan preview UI secara realtime.

Namun seluruh perhitungan final tetap berasal dari backend melalui `PricingEngine`.

Frontend tidak boleh menjadi sumber formula pricing final.

Yang diperbolehkan di frontend:

- Mengirim payload input.
- Menampilkan response backend.
- Menampilkan preview state UI.
- Menampilkan label, badge, dan status mode.
- Mengatur interaction flow form.

Yang tidak menjadi tanggung jawab frontend:

- Formula tax.
- Formula margin.
- Formula rounding.
- Formula rekomendasi harga jual.
- Pengambilan default margin dari System Setting sebagai sumber final.

## Alur Pricing Simulation Aktual

```text
User mengubah input harga / margin / klasifikasi / pajak
-> JavaScript mengirim payload ke POST /products/pricing-simulation
-> Controller memvalidasi request
-> PricingEngine menghitung simulasi
-> Backend membaca System Setting terbaru
-> Backend mengembalikan hasil simulasi
-> JavaScript merender hasil ke UI
```

## Response Simulasi

Response simulasi dapat berisi:

- `cost_reference`
- `tax_base`
- `tax_percent`
- `tax_amount`
- `cost_with_tax`
- `margin_type`
- `margin_percent`
- `margin_value`
- `margin_amount`
- `raw_price`
- `rounded_price`
- `rounding_policy`
- `rounding_method`
- `pricing_policy`
- label terformat untuk nominal dan persentase
- `margin_mode`
- `margin_mode_label`
- `pricing_config`

Nilai label digunakan untuk tampilan UI.
Nilai numerik digunakan untuk state internal form.

## Alignment dengan System Setting

Pricing simulation membaca konfigurasi pricing dan tax dari System Setting melalui backend.

Konfigurasi yang relevan:

- `selling_price_policy`
- `default_markup_type`
- `default_markup_value`
- `default_margin_*`
- `default_tax_rate`
- `default_sales_tax_policy`
- `price_rounding_policy`
- `price_rounding_method`
- `tax_rounding_method`
- `tax_decimal_precision`

Jika System Setting berubah, simulasi baru menggunakan konfigurasi terbaru dari backend.

## Compliance Statement

Implementasi aktual telah selaras dengan keputusan EDD-001:

- Pricing simulation menggunakan endpoint backend.
- JavaScript tidak menjadi sumber formula pricing final.
- `PricingEngine` menjadi Single Source of Truth.
- Margin memakai state `auto` dan `override`.
- Field `margin_mode` menjadi bagian dari data produk.
- Quick action Cost Reference mengikuti sumber data.
- Preview UI frontend tetap diperbolehkan selama hasil final berasal dari backend.

## Regression Coverage

Regression yang relevan:

- Pricing simulation endpoint menggunakan setting terbaru.
- Margin Override tidak berubah saat klasifikasi produk berubah.
- Margin Auto mengikuti System Setting.
- Frontend tidak memuat formula business pricing lama.
- Cost Reference priority tetap purchase history -> opening stock -> manual -> none.
- Quick action Cost Reference sesuai sumber aktif.

## Final Result

Dokumentasi EDD-001 ini mencerminkan implementasi aktual aplikasi.

Tidak ada perubahan business rule yang dibutuhkan dari dokumen ini.
Tidak ada perubahan source code yang dibutuhkan dari dokumen ini.
