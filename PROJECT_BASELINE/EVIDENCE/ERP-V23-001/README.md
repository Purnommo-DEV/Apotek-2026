# ERP-V23-001 Visual Evidence

## Scope

Evidence ini dihasilkan dari fixture canonical yang tidak memuat data transaksi
live. Dua workbook asli tetap berada di lokasi yang diberikan pemilik template
dan tidak disalin ke repository.

## Source Integrity

| Master resmi | SHA-256 |
| --- | --- |
| Surat pesanan obat reguler / Alkes / BMHP | `87830EA87BAD424016BF4C9833A4C00C663748324829268334094F19F3831D1F` |
| Surat pesanan obat tertentu / Prekursor | `C16379B8DD05B3834C6986814172398CAAC42AF95CCE71AF7ABCE95009CEE50F` |

## Evidence Files

| File | Media | Resolusi | SHA-256 |
| --- | --- | --- | --- |
| `official-regular-xlsx.png` | XLSX range `A1:M44` | 3220 x 1808 | `60E64530AFE164BE76D4B6E2BA06C7CB0D0457B1209AFEF57F479A9F20420D55` |
| `official-regular-pdf.png` | PDF Folio landscape, 150 DPI | 1950 x 1275 | `29E6634AB215A96B3B1462D294C5FAEC235DD7326BFA05BC66B7A1A75B2CE698` |
| `official-precursor-xlsx.png` | XLSX range `A1:G32` | 2128 x 1068 | `AF0ABF7FE6C7ED0C61C686FA151849D1F3D20661857AC789CDC2518B0F005A50` |
| `official-precursor-pdf.png` | PDF Letter landscape, 150 DPI | 1650 x 1275 | `1FF232D7D3728B139CF7BA14B185AE47F0A7042E6B72DAC168D9A5917B9D265A` |

## Result

- Regular: satu workbook page menghasilkan satu PDF page, dua salinan, 13 item.
- Prekursor: satu workbook page menghasilkan satu PDF page, satu salinan, dua item.
- Tidak ada blank trailing page.
- Seluruh evidence menggunakan nomor, supplier, produk, APJ, dan alamat fixture.

