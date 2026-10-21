# ERP-V23-001A Official Template Refinement Evidence

## Evidence Boundary

Evidence ini dibuat pada 1 Agustus 2026 menggunakan server Laravel lokal dan
database SQLite terisolasi di luar database live. Fixture dibuat melalui
service/lifecycle existing, memiliki satu Purchase Order issued, satu supplier,
satu item, APJ aktif, dan satu PNG signature transparan yang diunggah melalui
`DocumentSignatureService`. Tidak ada database live, migration, atau data
produksi yang dimutasi.

## Acceptance Invariant

Untuk setiap page set normal:

`1 PDF = 1 page = 1 official order`

Matrix berikut dibuat dari artifact aktual dan bukan dari mockup:

| Variant | Document Type | Template | Layout | PDF pages | XLSX sheets | Hash parity | Signature |
| --- | --- | --- | --- | ---: | ---: | --- | --- |
| Regular | `REGULAR_DRUG_ORDER` | `2.3.1` | `atlas-farma-official-v1.1` | 1 | 1 | PASS | PASS |
| Precursor | `PRECURSOR_ORDER` | `2.3.1` | `atlas-farma-official-v1.1` | 1 | 1 | PASS | PASS |
| Medical Device | `MEDICAL_DEVICE_ORDER` | `2.3.1` | `atlas-farma-official-v1.1` | 1 | 1 | PASS | PASS |
| BMHP | `BMHP_ORDER` | `2.3.1` | `atlas-farma-official-v1.1` | 1 | 1 | PASS | PASS |

Detail machine-readable tersedia pada [artifact-matrix.json](artifact-matrix.json).

## Artifact Register

| File | Fungsi | SHA-256 |
| --- | --- | --- |
| `regular.pdf` | PDF Reguler satu halaman | `AB4543FB067DDCAC10594A78E63556924D672CBF5D297A9A461BE78C4D56768B` |
| `regular.xlsx` | XLSX Reguler satu sheet | `F87D540F76F092AD228DC680B657D7AC0D2758ED6169A1E6210F1B66D8A23CF5` |
| `medical-device.pdf` | PDF Alkes satu halaman | `18BFF40868BDBC565662FBD2CEAA0BBC1BDBC6D0482C116A6337EA7F2E3BA422` |
| `medical-device.xlsx` | XLSX Alkes satu sheet | `D4BF840F77C520BE6EACCEBEEBA01B7A8651F1732FEC8CF88B13BFE9F19D2BBB` |
| `bmhp.pdf` | PDF BMHP satu halaman | `CECAA79BE6024B330B3D1C2E42EB45C7A017CFF80B06E496DD7F43B21A733E29` |
| `bmhp.xlsx` | XLSX BMHP satu sheet | `DFA1DEA87AC87B32A7599933BD34C16A969B98D7D780916558D69A36B34989C2` |
| `precursor.pdf` | PDF Prekursor satu halaman | `42366F4142FB744D9608EF06D704F818C5B03A75DBD1F8CDD4E7E8A470655784` |
| `precursor.xlsx` | XLSX Prekursor satu sheet | `131A72F6D4E170D1FCE6B64EAAF61467C14C4C9BAA6176BC7DA40831D1A1C3C3` |
| `official-regulatory-order-pdf.png` | Render visual PDF utama | `8E66536B1C147AEA3F5FA544A8352B9F62FC0020FCB128F6196C5A7D6108C79B` |
| `official-regulatory-order-xlsx-inspection.json` | OpenXML sheet/drawing inspection | `AA97C845651EF5C4DAD0D6480DA85558A0785918942561C4E950EB26497D16A5` |
| `browser-document-platform-preview.png` | Browser modal, preview, dan Cetak Browser | `16D7F2E1AD244BB2307EAA78761000647CD8F101C594A6DFC81B69EE2E216937` |

## Visual Findings

- Regular, Alkes, dan BMHP hanya menampilkan formulir pertama master resmi.
- Prekursor mempertahankan tujuh kolom dan satu formulir master.
- Signature PNG transparan terlihat pada PDF dan memiliki ukuran proporsional;
  XLSX inspection menemukan drawing logo dan drawing signature.
- Preview UI menampilkan tepat `1 dokumen`, nomor resmi, APJ, download PDF,
  download Excel, dan Cetak Browser.
- Browser developer log pada sesi QA: 0 error dan 0 warning.
- Bukti before/after: [master output lama dua-up](../ERP-V23-001/official-regular-pdf.png)
  dibandingkan dengan [output refinement satu surat](official-regulatory-order-pdf.png).

## Regression Evidence

| Gate | Hasil |
| --- | --- |
| Focused PHP 8.3 | 83 test, 667 assertion PASS |
| Full PHP 8.3 dengan clock legacy selektif | 633 test, 5.256 assertion PASS |
| PHP lint | PASS |
| Blade cache | PASS |
| Vite build | PASS |
| Browser Print | PASS |
| PDF/XLSX/Print content parity | PASS |
| Business mutation guard | PASS |
| `git diff --check` | Diperiksa pada final release gate |

Full run menggunakan pin clock sementara pada tiga method test lama yang
menyimpan asumsi Juli 2026. Ketiga pin telah dihapus sebelum evidence package
ditutup; source test final tidak memiliki perubahan tersebut.

## Related Documents

- [ERP-V23-001 official template baseline](../../EDD/ERP-V23-001_ENTERPRISE_REGULATORY_DOCUMENT_TEMPLATES.md)
- [ERP-V23-001A UI integration](../../EDD/ERP-V23-001A_ENTERPRISE_DOCUMENT_PLATFORM_UI_INTEGRATION.md)
- [Historical two-up evidence](../ERP-V23-001/README.md)
