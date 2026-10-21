# ERP-V23-001A UI Integration Evidence

## Scope

Evidence ini dihasilkan pada 1 Agustus 2026 melalui UI Purchase Order dan
endpoint Enterprise Document Platform aktual. Database evidence memakai
SQLite terisolasi; local live business database tidak diubah.

Fixture menggunakan Apotek Atlas Farma, satu PO issued, satu supplier, satu
item Obat Reguler, serta APJ dan SIPA. Data tersebut hanya evidence test dan
bukan data production.

## Reproducibility Record

| Atribut | Nilai |
| --- | --- |
| Purchase Order | `PO/ATLAS/2026/08/0001` |
| Document UID | `RDI-01A59664F55D1920F62BFB71` |
| Nomor resmi | `SP-OBT-202608-000001` |
| Status | `issued` |
| Template | `2.3.0` |
| Format | PDF, XLSX, Print Friendly HTML |
| Browser URL | Local Laravel server, isolated evidence database |

## Evidence Files

| File | Tujuan | Byte | SHA-256 |
| --- | --- | ---: | --- |
| `purchase-order-print-action.png` | Entry point pada detail PO | 71.038 | `4002DE4B18322D0349C46A45A51D1C82CDD6C429F4B9F9C7F75D46F9C72DFAAF` |
| `document-preview-modal.png` | Package, status, nomor, action, iframe preview | 81.682 | `C4B51863F80C83EEBFD3E5548690806BC44ACD48F7DE8ECB9DC2497191D51EF3` |
| `browser-print-preview.png` | Existing browser print endpoint | 108.235 | `AF517C28900101B1F3896BA124B26E756A04C2E97A86A5596CE8DB1E9F08C925` |
| `official-regulatory-order.pdf` | Artifact PDF issued | 37.089 | `5256BC33A0F7E84CF5A2E0E56D228BB5DBB9AB367B7544EA682A132DD4A38397` |
| `official-regulatory-order.xlsx` | Artifact XLSX issued | 18.787 | `033B29A142EBD688F286CAB74019500C1CB4D790F702AFEA0CBAFE9CCDF860DD` |
| `official-regulatory-order.html` | Artifact Print Friendly issued | 43.784 | `8085B0CFDA60E37428874F12A9EAAED80EBC42CF6400A145DFA277D09E487E7B` |
| `official-pdf-render.png` | Render visual PDF | 113.726 | `296C9B5BFE61DB8F05C777007B03ABCB470B2DA92D630D0BC6C9AAB2397E617E` |
| `official-template-vs-browser-print-labeled.png` | Comparison master vs output | 437.646 | `E3CE82EBC550318FA48DD9CDDB774E172A741C520CBF5FC0E504D531D6544A8B` |
| `official-template-vs-browser-print.png` | Raw comparison canvas | 435.865 | `0F4E678F701F6C2852BE6F3F37317ABF8F554AE07C26798F7BEA10660A0EB60E` |

## Validation Result

- Purchase Order action visible and permission-gated: PASS.
- Resolver result rendered in modal: PASS.
- Official number and issued status displayed: PASS.
- PDF download and visual render: PASS.
- XLSX download and OpenXML signature: PASS.
- Browser Print endpoint and layout: PASS.
- No blank trailing page: PASS.
- No Purchase Order, inventory, or financial mutation: PASS.

## Related Documents

- [ERP-V23-001 official templates](../../EDD/ERP-V23-001_ENTERPRISE_REGULATORY_DOCUMENT_TEMPLATES.md)
- [ERP-V23-001A UI integration](../../EDD/ERP-V23-001A_ENTERPRISE_DOCUMENT_PLATFORM_UI_INTEGRATION.md)
