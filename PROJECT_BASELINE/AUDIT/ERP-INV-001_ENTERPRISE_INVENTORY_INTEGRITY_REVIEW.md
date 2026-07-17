# ERP-INV-001 Enterprise Inventory Integrity Review

## Document Control

| Field | Value |
| --- | --- |
| Project | Enterprise ERP v2.0.0 |
| Framework | Master Enterprise Validation Framework Part 2B |
| Review ID | ERP-INV-001 |
| Edition | Final Enterprise Edition |
| Review Date | 2026-07-16 |
| Scope | Inventory lifecycle, ledger, movement, transfer, adjustment, opname, sales, return, expiry, hold, audit, reporting, dashboard, navigation, dan UX |
| Review Basis | Implementasi aktual, rekonsiliasi database aktif, automated regression, dan browser validation disposable |
| Implementation Mode | Minimal change, additive, reuse existing service/policy/architecture |
| Final Status | PASS |

## 1. Executive Summary

Review dilakukan terhadap lifecycle aktual berikut:

`Goods Receiving -> Inventory Ledger -> Stock Movement -> Transfer -> Adjustment -> Stock Opname -> Sales -> Sales Return -> Supplier Return -> Damaged -> Expired -> Near Expired -> Hold -> Audit Trail -> Reporting -> Dashboard`

Kesimpulan review:

- `MedicineStock` tetap menjadi saldo materialized per cabang, gudang, produk, batch, dan tanggal expired.
- `StockMovement` tetap menjadi ledger perubahan kuantitas dengan saldo sebelum, perubahan, saldo sesudah, referensi, waktu, dan pelaku.
- Seluruh mutation path aplikasi yang ditemukan tetap melewati `InventoryEngine`; tidak ditemukan controller atau service lain yang mengubah saldo secara langsung.
- Stok operasional sekarang memiliki definisi konsisten: qty positif, belum expired untuk produk yang memakai expiry, dan bukan berada pada gudang karantina/hold.
- `Qty Available` dihitung terpusat oleh `InventoryEngine` sebagai stok operasional dikurangi reservation aktif.
- Stok karantina tetap terlihat untuk audit dan risiko near-expired, tetapi tidak dapat dialokasikan ke penjualan, resep, low-stock reporting, atau dashboard operasional.
- Transfer menjaga konservasi kuantitas melalui source stock, in-transit quantity, dan destination stock. Approval tidak mengubah saldo; shipment mengurangi source; receipt menambah destination.
- Adjustment sekarang wajib memiliki nomor referensi dan alasan pada request serta service guard.
- Stock opname dengan selisih tidak dapat menimpa movement yang terjadi setelah physical count; snapshot stale ditolak dan harus dihitung ulang.
- Penjualan yang telah memiliki Customer Return aktif atau selesai tidak dapat di-void, sehingga tidak terjadi pemulihan stok ganda.
- Enam finding ditemukan: 3 High dan 3 Medium. Seluruhnya berstatus **CLOSED**.
- Tidak terdapat finding Critical, High, atau Medium yang terbuka.
- Rekonsiliasi database aktif menunjukkan 0 negative stock, 0 duplicate identity, 0 orphan movement, 0 arithmetic mismatch, 0 continuity mismatch, dan 0 latest balance mismatch.
- Full regression lulus **455 test / 3.633 assertion / 0 failure**.
- Browser validation lulus pada desktop 1280x720 dan mobile 390x844 tanpa page overflow atau console error.
- Tidak dibuat migration, database structure, API contract, route, workflow, business rule, atau engine baru.

Keputusan akhir: **PASS**. Inventory dinilai memiliki integritas, traceability, reconciliation, consistency, auditability, dan single source of truth yang memadai untuk baseline enterprise saat ini.

## 2. Scope

### 2.1 In Scope

- Goods Receiving parsial, penuh, lebih, batch, expiry, dan barang rusak.
- Materialized stock balance dan movement ledger.
- Opening stock, purchase receive, sales allocation, sale void, sales return, dan supplier return.
- Warehouse transfer dari request sampai receipt.
- Manual adjustment, approval, idempotency, dan stock-minus policy.
- Stock opname, physical count, difference, approval, correction, dan stale snapshot.
- Damaged, expired, near-expired, hold/quarantine, release, dan traceability.
- Ownership qty on hand, operational on hand, available, reserved, incoming, outgoing, in-transit, damaged, hold, expired, dan near-expired.
- Audit trail, reporting, analytics, dashboard, notification, navigation, permission, validation, dan UX.
- Rekonsiliasi data aktif, focused regression, full regression, static quality gate, dan browser validation.

### 2.2 Out of Scope

- Business rule atau workflow baru.
- Perubahan struktur database atau migration baru.
- Route atau API contract baru.
- Engine inventory, transfer, adjustment, opname, reporting, atau policy baru.
- Perubahan metode inventory valuation atau accounting recognition point.
- Partial shipment/receipt untuk satu dokumen transfer.
- General-purpose hold workflow di luar disposition Customer Return existing.
- Warehouse-level reservation allocation yang memerlukan perubahan model data.

### 2.3 Review Method

Review menggunakan empat lapis evidence:

1. Static architecture audit terhadap model, enum, request, policy, service, controller, view, JavaScript, route, dan migration.
2. Executable simulation terhadap receiving, sale FEFO, stock-minus policy, void, return, transfer, adjustment, opname, expiry, hold, reporting, dan dashboard.
3. Read-only reconciliation terhadap saldo dan movement pada database aktif.
4. Browser validation menggunakan database disposable pada desktop dan mobile.

### 2.4 Primary Evidence

- `app/Services/Foundation/InventoryEngine.php`
- `app/Services/Master/StockService.php`
- `app/Services/Master/WarehouseTransferService.php`
- `app/Services/Master/PurchaseService.php`
- `app/Services/Master/SaleService.php`
- `app/Services/Master/ReturnOrderService.php`
- `app/Services/Master/ReportService.php`
- `app/Services/Master/AnalyticsService.php`
- `app/Services/Master/ProcurementDashboardService.php`
- `app/Http/Controllers/Master/StockController.php`
- `app/Http/Controllers/Master/ExpiredProductController.php`
- `tests/Feature/StockTest.php`
- `tests/Feature/WarehouseTransferTest.php`
- `tests/Feature/ReturnOrderTest.php`
- `tests/Feature/EnterpriseInventoryIntegrityTest.php`

## 3. Inventory Ledger Review

### 3.1 Ledger Principle

Inventory memakai pola berikut:

`Valid business document -> Existing transaction service -> InventoryEngine -> MedicineStock + StockMovement`

`MedicineStock` adalah current materialized balance. `StockMovement` adalah chronological evidence yang menjelaskan perubahan balance. Keduanya tidak bersaing sebagai dua sumber kebenaran: movement menjelaskan asal perubahan, sedangkan stock menyajikan saldo terakhir untuk operasi cepat.

Stock identity dibentuk dari:

`branch_id + warehouse_id + medicine_id + normalized batch_number + expired_at`

Identity tersebut disimpan sebagai hash `stock_identity`. `findOrCreateStock()` menggunakan upsert idempotent lalu lock sebelum mutation. Setiap mutation kemudian menyimpan saldo dan movement dalam transaction yang sama.

### 3.2 Quantity Ownership Matrix

| Quantity | Owner | Formula / Source | Mutation Behavior |
| --- | --- | --- | --- |
| Physical Qty On Hand | `MedicineStock.quantity` | Jumlah seluruh stock identity, termasuk expired dan quarantine | Hanya berubah melalui `InventoryEngine` |
| Operational Qty On Hand | `InventoryEngine::sellableStockQuery()` | Qty positif, non-quarantine, dan non-expired untuk produk ber-expiry | Read model terpusat |
| Qty Available | `InventoryEngine::availability()` | Operational on hand - reservation aktif, minimum 0 | Read model terpusat |
| Qty Reserved | `StockReservation` | Status `reserved` dan belum melewati `expires_at` | Reservation lifecycle existing |
| Qty Incoming | PO/GR item | Ordered base qty - received base qty; belum menjadi stock sampai receipt | Tidak diposting dini ke stock |
| Qty Outgoing | Sale/Return/Transfer document | Qty dokumen yang siap atau sudah dikeluarkan sesuai status | Movement dibuat pada recognition point |
| Qty In Transit | `WarehouseTransferItem` | `base_shipped_quantity - base_received_quantity` | Source telah berkurang, destination belum bertambah |
| Qty Damaged | Receipt condition, return disposition, atau adjustment reason | Tidak diterima sebagai stok normal; dapat dikarantina atau dikeluarkan dengan referensi | Tidak memiliki kolom saldo duplikat |
| Qty Hold | Stock pada warehouse yang digunakan oleh disposition `quarantined` | Tetap physical on hand, dikeluarkan dari operational on hand | Release melalui transfer existing |
| Qty Expired | `MedicineStock.quantity` dengan `expired_at < today` | Derived state, bukan saldo kedua | Tidak sellable; disposal melalui transaksi sah |
| Qty Near Expired | `MedicineStock.quantity` dalam ambang setting | Derived state berdasarkan `expired_warning_days` | Warning/reporting, bukan mutation |

### 3.3 Single Source of Truth Result

- Tidak ditemukan penghitungan availability baru di consumer yang diaudit; Purchase Request memakai `InventoryEngine`.
- Sales allocation, Sale product availability, dan Prescription stock options memakai sellable stock scope yang sama.
- Report, analytics, procurement dashboard, dan low-stock notification menggunakan exclusion quarantine yang sama.
- Expired dan near-expired tetap berasal dari stock identity dan tanggal expiry yang sama.
- Movement creation hanya ditemukan pada `InventoryEngine::recordMovement()`.
- Direct stock save hanya terjadi di `InventoryEngine::applyToLockedStock()` setelah row lock dan negative guard.

### 3.4 Legacy Warehouse Compatibility

Stock lama dengan `warehouse_id = null` tetap valid dan ditampilkan sebagai `Stok Cabang (Legacy)`. Nilai tersebut tetap dapat dipakai sebagai stok operasional selama memenuhi expiry dan quantity rule. Ini menjaga backward compatibility tanpa migration data paksa.

## 4. Stock Movement Review

### 4.1 Movement Type Matrix

| Movement | Source Document / Event | Direction | Reference |
| --- | --- | --- | --- |
| Initial | Legacy initialization | Masuk | Source existing |
| Opening Stock | Opening Stock document | Masuk | Opening number |
| Purchase | Goods Receiving | Masuk | PO/receipt reference |
| Sale | Paid sale / approved stock-minus sale | Keluar | Sale number |
| Sale Void | Void paid sale tanpa return aktif | Masuk | Sale number |
| Sale Return | Customer Return setelah inspection/disposition | Masuk | Return number |
| Purchase Return | Supplier Return inventory posting | Keluar | Return number |
| Transfer Out | Warehouse Transfer shipped | Keluar | Transfer number |
| Transfer In | Warehouse Transfer received | Masuk | Transfer number |
| Adjustment In | Manual adjustment | Masuk | Mandatory reference |
| Adjustment Out | Manual adjustment | Keluar | Mandatory reference |
| Correction | Manual correction atau approved opname difference | Target balance | Mandatory reference / opname number |
| Opname enum | Reserved compatibility label | Tidak dipakai sebagai posting terpisah | Opname memakai `Correction` agar before/target jelas |

Expired dan near-expired tidak membuat movement otomatis karena berlalunya waktu tidak mengubah physical quantity. Damaged receiving juga tidak membuat movement masuk karena barang non-good tidak diakui sebagai stok normal. Disposal atau write-off harus memakai supplier return atau adjustment keluar dengan referensi.

### 4.2 Movement Integrity

Setiap movement menyimpan:

- Branch, warehouse, medicine, stock identity relation, batch, dan expired date.
- Movement type dan transaction reference.
- `quantity_before`, `quantity_change`, dan `quantity_after`.
- Unit quantity dan conversion factor bila relevan.
- Actor, movement timestamp, dan notes.

Invariant yang diverifikasi:

`quantity_after = quantity_before + quantity_change`

Movement berurutan pada stock identity yang sama juga memenuhi:

`movement[n].quantity_before = movement[n-1].quantity_after`

### 4.3 Negative Stock Control

- Default `InventoryEngine` menolak saldo akhir di bawah 0.
- Warehouse transfer, adjustment out, supplier return, dan normal sale tidak dapat menghasilkan negative stock tanpa policy.
- Stock minus hanya tersedia melalui Sale workflow existing, synthetic batch `STOCK-MINUS`, note eksplisit, permission/ApprovalEngine, dan `stockMinusPolicy()`.
- Rekonsiliasi database aktif menemukan 0 saldo negatif.
- Dengan demikian tidak ditemukan negative stock yang tidak sah. Negative stock yang secara eksplisit diizinkan policy tetap memiliki sale number, actor, dan movement.

### 4.4 Audit Trail Interpretation

`StockMovement` adalah audit ledger primer untuk kuantitas. Business transaction tetap memiliki document history dan `AuditLog` sesuai service masing-masing. Empat movement lama pada database aktif tidak memiliki notes, tetapi seluruhnya memiliki reference dan berasal dari system-generated purchase/sale flow; mandatory reason diterapkan pada semua manual adjustment dan opname baru.

## 5. Transfer Review

### 5.1 Lifecycle

`Diminta -> Disetujui -> Dikirim -> Diterima`

Alternative terminal state dari `Diminta` adalah `Ditolak`.

### 5.2 Inventory Recognition

| Stage | Source Stock | In Transit | Destination Stock |
| --- | ---: | ---: | ---: |
| Requested | Tetap | 0 | Tetap |
| Approved | Tetap | 0 | Tetap |
| Shipped | Berkurang | Bertambah | Tetap |
| Received | Sudah berkurang | Kembali 0 | Bertambah |

Conservation rule:

`Source + In Transit + Destination = constant quantity`

### 5.3 Control Result

- Source dan destination warehouse wajib berbeda.
- Source stock harus berasal dari source warehouse yang dipilih.
- Branch authorization dan transfer permission diverifikasi.
- Qty dikonversi ke base unit dan tidak boleh melebihi source stock.
- Medicine, batch, expiry, unit, dan conversion factor dibawa ke destination.
- Satu source stock tidak boleh diduplikasi pada item transfer yang sama, baik pada FormRequest maupun service guard.
- Status transition memakai row lock; ship/receive tidak dapat dijalankan dua kali.
- Movement `Transfer Out` dan `Transfer In` memakai transfer number yang sama.
- Detail UI menampilkan requested, shipped, received, outstanding, dan in-transit pada document serta item.
- Confirmation menjelaskan bahwa approval belum mengubah saldo, shipment memindahkan qty ke in-transit, dan receipt menambah destination.

### 5.4 Accepted Existing Design

Transfer saat ini bersifat all-or-none per dokumen pada tahap ship dan receive. Tidak ada partial shipment, shortage-in-transit, atau damaged-in-transit settlement. Desain ini konsisten dengan model dan workflow existing serta tidak menyebabkan kehilangan stok pada skenario yang didukung.

## 6. Adjustment Review

### 6.1 Supported Adjustment

- Penyesuaian Masuk.
- Penyesuaian Keluar.
- Koreksi Saldo.

Movement type lain ditolak oleh `StockService`.

### 6.2 Governance

- Branch access dan permission diperiksa sebelum mutation.
- Pengguna dengan hak apply dapat memproses adjustment secara langsung.
- Pengguna tanpa hak apply membuat `ApprovalRequest` existing untuk module `inventory`, action `stock-adjustment`.
- Approval request dikunci dan hanya dapat diproses dari status pending.
- Adjustment memakai idempotency key.
- Reference number dan alasan diwajibkan pada request validation dan service-level validation.
- Negative saldo ditolak oleh `InventoryEngine`.
- Unit conversion memakai service existing dan movement menyimpan base serta entered quantity.

### 6.3 Operational Control

Adjustment tidak dapat dipakai sebagai silent repair karena hasilnya selalu menghasilkan movement yang menunjukkan saldo sebelum, perubahan, saldo sesudah, actor, reference, dan reason. UI juga memberi confirmation bahwa ledger tidak dapat dihapus dari histori.

### 6.4 Financial Impact

Adjustment existing adalah inventory quantity event dan tidak membuat `FinancialRecord` otomatis. Ini adalah accounting design existing. Perubahan valuation atau write-off accounting memerlukan BA terpisah dan tidak dilakukan dalam Part 2B.

## 7. Stock Opname Review

### 7.1 Lifecycle

1. Petugas memilih stock identity yang spesifik sampai gudang, produk, batch, dan expiry.
2. Sistem mengunci stock dan mengambil `system_quantity`.
3. Petugas memasukkan physical `counted_quantity` dan mandatory inspection note.
4. Sistem menyimpan difference dan opname history.
5. Difference 0 langsung selesai tanpa movement tambahan.
6. Difference nonzero membuat ApprovalRequest untuk correction.
7. Pada approval, snapshot stock diverifikasi ulang di dalam transaction dan row lock.
8. Jika saldo berubah setelah count, approval ditolak dan physical count harus diulang.
9. Jika snapshot valid, correction diposting dengan opname number sebagai reference dan status menjadi selesai.

### 7.2 Integrity Result

- Physical count, system count, difference, item identity, note, actor, dan date tersimpan.
- Tidak ada correction sebelum approval jika user tidak memiliki hak apply.
- Stale opname tidak dapat menimpa purchase, sale, return, transfer, atau adjustment yang terjadi setelah count.
- Duplicate submit dikendalikan idempotency.
- Correction movement mempertahankan full ledger arithmetic.
- Opname history tetap dapat ditelusuri melalui document, approval, stock item, movement reference, dan actor.

## 8. Damaged Review

Damaged inventory ditangani menurut titik ditemukannya kondisi:

| Skenario | Existing Handling | Inventory Result |
| --- | --- | --- |
| Rusak saat supplier receiving | Kondisi non-good ditolak dari posting stock | Tidak bercampur dengan stock normal |
| Rusak pada Customer Return | Inspection dan disposition ke quarantine warehouse | Physical stock terlihat, operational stock tidak bertambah |
| Rusak ditemukan pada stock existing | Adjustment Out dengan mandatory reference/reason | Movement keluar dapat diaudit |
| Rusak dikembalikan ke supplier | Supplier Return lifecycle | Purchase Return movement sesuai posting point |

Tidak ada saldo `damaged_quantity` kedua yang dapat bertentangan dengan `MedicineStock`. Ownership kondisi berada pada receipt/return disposition dan alasan movement. Report stock tetap dapat menunjukkan warehouse karantina, batch, expiry, dan movement history.

Financial impact mengikuti dokumen sumber existing. Part 2B tidak menambahkan automatic write-off karena hal tersebut merupakan business/accounting rule baru.

## 9. Expired Review

### 9.1 Sale Protection

- Produk dengan `uses_expiry = true` hanya mengambil stock dengan `expired_at >= today`.
- Expired stock dikeluarkan dari normal sale allocation, sale product availability, prescription options, dan low-stock operational metric.
- Produk generik yang secara eksplisit tidak memakai expiry tetap mengikuti `uses_expiry` existing.
- UI menampilkan `Tidak Dapat Dijual - Expired`.

### 9.2 Traceability and Reporting

- Expired stock tidak dihapus dan tetap berada pada physical stock ledger.
- Batch, warehouse, received date, expiry, quantity, dan movement tetap dapat ditelusuri.
- Expired Product workspace dan stock report tetap menampilkan expired quantity dan nilai risiko.
- Disposal harus menghasilkan supplier return atau Adjustment Out, bukan background quantity deletion.

### 9.3 Accepted Existing Design

Expiry adalah derived state berdasarkan tanggal. Tidak dibuat movement hanya karena kalender melewati expiry date. Setting legacy `block_expired_medicine` tidak dipakai untuk melonggarkan rule; aplikasi fail-closed dan selalu memblokir expired stock dari penjualan. Semantik setting perlu dinormalisasi pada enhancement terpisah, tetapi kondisi saat ini lebih aman dan tidak membuka stock expired untuk dijual.

## 10. Near Expired Review

### 10.1 Configuration Consistency

Ambang near-expired berasal dari satu key existing:

`SystemSetting.expired_warning_days`

Consumer yang diverifikasi menggunakan value tersebut dengan minimum 1 hari dan fallback default 90 hari:

- Stock query dan status.
- Stock detail dan filter.
- Expired Product workspace.
- Report near-expiry.
- Notification header.

Tidak ditemukan hardcode 30/60/90 hari pada inventory near-expiry consumer. Nilai 30 hari lain yang ditemukan digunakan untuk Credit Note expiry dan bukan policy inventory.

### 10.2 FEFO and Warning

- Sale allocation memakai stock operasional yang diurutkan menurut expiry terdekat lalu received date.
- Stock workspace menyediakan strategi FEFO/FIFO untuk pembacaan.
- Near-expired status diberi label, filter, highlight, summary, dan recommendation.
- Quarantine stock tetap muncul pada near-expiry risk report agar risiko disposal tidak tersembunyi, walaupun tidak dihitung sebagai available sale stock.

### 10.3 Discount Ownership

Near-expired tidak memberikan discount otomatis. Discount tetap dimiliki Promotion dan Sale policy existing. Pemisahan ini mencegah perubahan harga tersembunyi atau hardcoded discount berdasarkan expiry. Promo near-expired dapat dibuat secara eksplisit melalui mekanisme promotion bila business owner menghendaki.

## 11. Hold Stock Review

### 11.1 Hold Definition

Hold stock existing berasal dari Customer Return item dengan disposition `quarantined` dan `disposition_warehouse_id`. Alasan hold, hasil inspection, return document, actor, waktu posting, batch, dan warehouse tersimpan pada lifecycle return.

### 11.2 Usage Control

- Warehouse yang digunakan sebagai quarantine disposition dikeluarkan dari `sellableStockQuery()`.
- Hold stock tidak menambah available sale, Purchase Request stock insight, sale selector, prescription selector, low-stock report, dashboard stock health, atau low-stock notification.
- Hold stock tetap terlihat pada stock list dengan badge `Karantina / Ditahan`.
- Hold stock tetap terlihat dalam expired/near-expired reporting agar risiko tidak hilang.
- Release ke stock operasional dapat dilakukan melalui Warehouse Transfer existing setelah keputusan operasional yang sah, sehingga Transfer Out/Transfer In menjadi audit trail release.

### 11.3 Accepted Existing Design

Tidak ada general-purpose hold document di luar Customer Return disposition. Quarantine warehouse ditentukan dari disposition history, bukan kolom `warehouse_purpose`. Model ini cukup untuk scope existing dan backward compatible, tetapi dedicated warehouse purpose direkomendasikan jika general hold workflow ditambahkan pada BA berikutnya.

## 12. Inventory Consistency Review

### 12.1 Mutation Path Audit

Static scan menemukan:

- Satu lokasi pembuatan `StockMovement`: `InventoryEngine::recordMovement()`.
- Satu lokasi mutation balance: `InventoryEngine::applyToLockedStock()`.
- Stock identity creation memakai upsert quantity 0 dan langsung dilanjutkan row lock.
- Tidak ditemukan controller yang melakukan increment/decrement qty secara langsung.
- Tidak ditemukan service transaksi yang melewati `InventoryEngine` untuk posting kuantitas.

Control yang mencegah hidden, silent, direct, duplicate, atau missing movement:

- Database transaction.
- `lockForUpdate()` pada stock dan document state.
- Status transition guard.
- Idempotency key pada mutation utama.
- Transaction retry pada concurrency-sensitive approval.
- Movement arithmetic dan reference.
- Unique stock identity.
- Branch authorization dan permission.

### 12.2 Real Inventory Operation Simulation

| Scenario | Expected Inventory Behavior | Result |
| --- | --- | --- |
| Barang masuk sebagian | Hanya qty baik yang diterima diposting; outstanding tetap pada PO/GR | PASS |
| Barang masuk lebih | Memerlukan exception confirmation; actual received menjadi movement | PASS |
| Barang rusak saat receive | Tidak diposting sebagai stock normal | PASS |
| Barang expired | Tetap traceable tetapi tidak sellable | PASS |
| Barang near-expired | Warning/report mengikuti setting dan FEFO | PASS |
| Transfer antar gudang | Source turun saat ship, in-transit naik, destination naik saat receive | PASS |
| Selisih stock opname | Pending approval; stale snapshot tidak dapat diposting | PASS |
| Koreksi stok | Mandatory reference/reason dan ledger before/change/after | PASS |
| Batch berbeda | Stock identity dan movement tetap terpisah | PASS |
| Barang ditahan | Masuk quarantine, terlihat untuk audit, tidak available | PASS |
| Customer Return | Posting setelah inspection/disposition; sale tidak dapat di-void ulang | PASS |
| Supplier Return | Purchase Return movement mengurangi batch yang terkait | PASS |
| Authorized stock minus | Synthetic batch, approval/policy, sale reference, dan reason tercatat | PASS |

### 12.3 Traceability Chain

Traceability yang diverifikasi:

`Dashboard/Notification -> Report/Stock workspace -> Stock identity -> Stock movement -> Reference number -> Business document -> Batch/Expiry/Warehouse -> Actor/Audit history`

Tidak ditemukan qty pada database aktif yang gagal ditelusuri sampai stock identity dan document reference.

### 12.4 Cross-Module Consistency

- Procurement memakai availability terpusat untuk shortage dan recommendation.
- Sales memakai availability yang sama sebelum allocation.
- Reporting, analytics, dashboard, notification, stock UI, dan prescription consumer menggunakan semantics operational/quarantine yang konsisten.
- Tidak ada consumer yang menambahkan quarantine stock ke operational low-stock denominator.
- Read path tidak membuat movement atau mengubah saldo; ini dibuktikan oleh integration test lintas layer.

## 13. Inventory Reconciliation Review

### 13.1 Reconciliation Formula

Untuk setiap stock identity:

`Current Stock = First Movement Before + Sum(All Movement Changes)`

dan:

`Current Stock = Latest Movement After`

Untuk transfer selesai:

`Transfer Out Base Qty = Transfer In Base Qty`

Untuk transfer dikirim tetapi belum diterima:

`In Transit = Base Shipped - Base Received`

### 13.2 Active Database Reconciliation

Read-only reconciliation pada 2026-07-16 menghasilkan:

| Metric | Result |
| --- | ---: |
| Stock rows | 5 |
| Total physical stock quantity | 159.00 |
| Movement rows | 7 |
| Total movement quantity change | 159.00 |
| Negative stock | 0 |
| Duplicate stock identity | 0 |
| Orphan movement to stock | 0 |
| Orphan movement to branch | 0 |
| Orphan movement to medicine | 0 |
| Missing movement creator | 0 |
| Missing movement reference | 0 |
| Arithmetic mismatch | 0 |
| Movement continuity mismatch | 0 |
| Latest movement/stock mismatch | 0 |
| Ledger balance mismatch | 0 |
| Branch/warehouse/medicine/batch/expiry identity mismatch | 0 |

Empat system-generated movement lama tidak memiliki notes. Seluruhnya memiliki document reference dan bukan manual adjustment/opname. Mandatory notes sekarang berlaku pada manual integrity-sensitive path.

### 13.3 Reporting and Dashboard Reconciliation

Executable cross-layer scenario memakai 5 unit stock operasional dan 50 unit quarantine:

- `InventoryEngine` menghasilkan operational on hand 5, reserved 0, available 5.
- Low-stock report hanya mengembalikan stock operasional 5.
- Analytics low-stock hanya mengembalikan stock operasional 5.
- Procurement dashboard menghitung minimum stock berdasarkan qty 5, bukan 55.
- Stock UI menampilkan gudang operasional sebagai `Stok Operasional` dan gudang quarantine sebagai `Karantina / Ditahan`.
- Near-expiry report tetap memuat quarantine stock 50 untuk risk visibility.
- Seluruh read tersebut menghasilkan 0 stock movement baru dan 0 perubahan qty.

### 13.4 Financial Reconciliation Boundary

Inventory tidak menghitung nilai finansial sendiri. Purchase, sale, return, dan void memanggil Financial Recording existing pada recognition point masing-masing. Adjustment dan opname quantity tidak membuat valuation posting otomatis. Full financial and inventory integration regression lulus, termasuk pencegahan sale void setelah Customer Return.

## 14. Navigation Review

### 14.1 Workspace Map

| Workspace | Purpose | Main Actions |
| --- | --- | --- |
| Stok | Saldo per cabang/gudang/batch/expiry | Detail, Adjustment, Opname |
| Mutasi Stok | Ledger before/change/after | Filter branch/product/type dan trace reference |
| Transfer Gudang | Movement antar warehouse | Request, approve/reject, ship, receive, detail |
| Produk Expired | Monitoring normal/near-expired/expired | Filter, summary, recommendation, report |
| Goods Receiving | Penerimaan PO eligible | Partial/full/over receipt dan batch posting |
| Customer/Supplier Return | Return disposition dan settlement | Inspection, quarantine, return posting |
| Approval Center | Governance adjustment/opname | Approve/reject dengan note |

### 14.2 Navigation Result

- Stock balance dan movement dipisahkan sebagai panel yang jelas pada satu workspace.
- Transfer tetap menjadi workspace sendiri karena memiliki lifecycle dan role berbeda.
- Expiry monitoring tetap menjadi workspace risiko, bukan disembunyikan pada sale screen.
- Adjustment dan Opname hanya terlihat sesuai policy/permission.
- Detail stock menampilkan lokasi, batch, expiry, status stok, status expiry, dan availability.
- 442 application route tetap terdaftar; 14 route terkait stock dan 8 route terkait warehouse transfer.
- Tidak ada perubahan route atau API pada Part 2B.

## 15. UX Review

### 15.1 Improvements Applied

- Menambahkan kolom dan detail `Gudang / Lokasi` pada saldo dan movement.
- Menambahkan status availability `Stok Operasional`, `Karantina / Ditahan`, `Tidak Dapat Dijual - Expired`, dan `Tidak Tersedia`.
- Memperjelas header menjadi `Tanggal Expired`, `Status Stok`, dan `Status Expired`.
- Menambahkan penjelasan bahwa stock per batch/gudang dapat tampil pada baris berbeda.
- Menandai reference dan reason Adjustment sebagai mandatory beserta helper yang benar.
- Menandai hasil pemeriksaan Opname sebagai mandatory.
- Menghilangkan helper global yang keliru menyatakan mandatory reference boleh dikosongkan.
- Menambahkan confirmation konsekuensi sebelum Adjustment dan Opname disimpan.
- Menambahkan requested, shipped, received, outstanding, dan in-transit pada detail Transfer.
- Menambahkan confirmation konsekuensi pada approve, reject, ship, dan receive Transfer.
- Menyeragamkan label `Saldo Awal Stok`, `Stok Opname`, dan `Menunggu Persetujuan`.

### 15.2 State Review

| UX Dimension | Result |
| --- | --- |
| Status and badge | Availability, stock, expiry, opname, dan movement dapat dibedakan |
| Tooltip/helper | Field relation dan helper operasional tersedia; mandatory reference tidak ambigu |
| Alert | Expired/quarantine warning dan near-expired notification tersedia |
| Validation | Inline field error dan service guard konsisten |
| Confirmation | Adjustment, opname, dan transfer menjelaskan dampak saldo |
| Loading | Existing loading state tetap dipakai pada async action |
| Empty state | Existing DataTable/summary empty state tetap tersedia |
| Responsive | Horizontal table scroll terlokalisasi; body tidak overflow |

### 15.3 Browser Validation

| Viewport | Workspace | Evidence | Result |
| --- | --- | --- | --- |
| 1280x720 | Stock | 14 kolom, warehouse, availability, detail, adjustment helper | PASS |
| 1280x720 | Transfer | Document/item movement summary dan consequence confirmation | PASS |
| 390x844 | Stock | Body width stabil; table scroll lokal; modal adjustment fit | PASS |
| 390x844 | Transfer | Body width stabil; table scroll lokal; action tetap dapat digunakan | PASS |

Browser menemukan 0 console error. Satu AutoNumeric minimum-value warning existing bersifat non-blocking dan tidak memengaruhi input, mutation, atau layout.

## 16. Root Cause Analysis

| Finding | Classification | Cause | Impact / Risk | Alternatives | Chosen Resolution and Reason |
| --- | --- | --- | --- | --- | --- |
| F-INV-001 | Business, Inventory, Architecture Finding | Availability dan beberapa operational metric menjumlahkan seluruh positive stock tanpa membedakan quarantine warehouse | Customer Return quarantine berpotensi dijual kembali dan menyamarkan low-stock | Tambah warehouse type DB; exclude berdasarkan nama; reuse disposition metadata | Centralize sellable scope di `InventoryEngine` dan reuse quarantine disposition. Minimal, tidak memakai nama, tanpa migration |
| F-INV-002 | Inventory, Technical, Operational Finding | Approval opname mempercayai snapshot lama tanpa membandingkan saldo terkini | Movement setelah count dapat tertimpa oleh target correction lama | Recalculate otomatis; serialize seluruh operasi; reject stale snapshot | Lock opname/item/stock dan reject jika saldo berubah. Physical count lama tidak boleh ditafsir ulang otomatis |
| F-INV-003 | Business, Inventory, Technical Finding | Sale void hanya memeriksa status paid dan tidak memeriksa Customer Return | Sale Return dan Sale Void dapat memulihkan stock dua kali serta merusak financial reconciliation | Void sisa net qty; reverse return; block void | Block void untuk return aktif/selesai, sebelum dan di dalam transaction. Return adalah lifecycle terpisah dan tidak aman di-net secara implisit |
| F-INV-004 | Inventory, Audit, Operational Finding | Reference dan reason adjustment nullable pada request/service | Manual movement dapat tidak memiliki alasan bisnis yang dapat diaudit | DB NOT NULL; UI-only required; request + service guard | Request dan service validation dipilih agar seluruh caller terlindungi tanpa migration dan tetap backward compatible pada histori |
| F-INV-005 | Inventory, Technical Finding | Source stock yang sama dapat dikirim sebagai dua item transfer | Duplicate movement, ambiguous quantity, dan risiko double deduction | Aggregate otomatis; unique DB index; reject duplicate | FormRequest `distinct` dan service duplicate guard. Input ambigu ditolak tanpa mengubah schema |
| F-INV-006 | UX, Navigation, Operational, Documentation Finding | UI tidak menonjolkan warehouse, availability, in-transit, konsekuensi action; helper global salah menginfer reference optional | Petugas dapat salah membaca stock operasional/hold dan dampak transfer/adjustment | Workflow baru; dashboard baru; enrich existing payload/view | Existing controller/view/JS diperkaya dengan status, helper, summary, dan confirmation. Tidak ada workflow atau API baru |

## 17. Finding Register

### 17.1 Closed Findings

| ID | Severity | Primary Classification | Resolution Evidence | Status |
| --- | --- | --- | --- | --- |
| F-INV-001 | High | Inventory Finding | Central sellable/quarantine scope; cross-layer integration test | CLOSED |
| F-INV-002 | High | Inventory Finding | Locked stale opname snapshot validation dan regression | CLOSED |
| F-INV-003 | High | Business Finding | Active/completed return guard pada Sale Void dan regression | CLOSED |
| F-INV-004 | Medium | Audit/Operational Finding | Mandatory reference/reason pada request + service + UI | CLOSED |
| F-INV-005 | Medium | Technical/Inventory Finding | Duplicate source validation pada request + service | CLOSED |
| F-INV-006 | Medium | UX/Navigation Finding | Warehouse/availability/in-transit/helper/confirmation refinement | CLOSED |

### 17.2 Finding Summary

| Severity | Found | Closed | Open |
| --- | ---: | ---: | ---: |
| Critical | 0 | 0 | 0 |
| High | 3 | 3 | 0 |
| Medium | 3 | 3 | 0 |
| Low | 0 implementation defect | 0 | 0 |

### 17.3 Accepted Existing Design Register

| ID | Design | Classification | Decision |
| --- | --- | --- | --- |
| AED-INV-001 | `warehouse_id` nullable untuk legacy branch stock | Accepted Existing Design | Dipertahankan untuk compatibility |
| AED-INV-002 | Expired/near-expired adalah derived state tanpa automatic movement | Accepted Existing Design | Dipertahankan; disposal harus bertransaksi |
| AED-INV-003 | Transfer ship/receive all-or-none | Accepted Existing Design | Dipertahankan sesuai workflow existing |
| AED-INV-004 | Reservation dimiliki pada level branch/product, bukan warehouse/batch | Accepted Existing Design | Dipertahankan; enhancement perlu perubahan model |
| AED-INV-005 | Adjustment/opname quantity tidak otomatis membuat valuation journal | Accepted Existing Design | Dipertahankan; accounting BA diperlukan |
| AED-INV-006 | Quarantine warehouse dikenali dari return disposition history | Accepted Existing Design | Dipertahankan tanpa DB change |
| AED-INV-007 | Expired sale protection fail-closed walau setting legacy tersedia | Accepted Existing Design | Dipertahankan untuk patient safety |

## 18. Regression Result

### 18.1 Automated Regression

| Gate | Coverage | Result |
| --- | --- | --- |
| Inventory Regression | Stock, opening stock, expiry, unit conversion, policy | 105 test / 925 assertion PASS |
| Movement/Transfer/Return Focus | Stock, WarehouseTransfer, ReturnOrder | 33 test / 287 assertion PASS |
| Cross-Layer Focus | Enterprise inventory, Report, Analytics, Procurement Dashboard, Concurrency | 24 test / 267 assertion PASS |
| Full Regression | Seluruh repository | **455 test / 3.633 assertion / 0 failure PASS** |

Focused suite saling overlap dan tidak dijumlahkan. Full regression adalah angka resmi final.

### 18.2 Mandatory Coverage Mapping

| Required Regression | Main Evidence | Result |
| --- | --- | --- |
| Inventory | `StockTest`, `OpeningStockTest`, `EnterpriseInventoryIntegrityTest` | PASS |
| Movement | `StockTest`, active DB reconciliation | PASS |
| Transfer | `WarehouseTransferTest` | PASS |
| Adjustment | `StockTest`, `ConcurrencyHardeningTest` | PASS |
| Stock Opname | `StockTest` stale snapshot and ledger tests | PASS |
| Return | `ReturnOrderTest` | PASS |
| Reporting | `ReportTest`, `EnterpriseInventoryIntegrityTest` | PASS |
| Dashboard | `ProcurementDashboardTest`, integration test | PASS |
| Audit Trail | Audit/production regression and movement traceability | PASS |
| Integration | Enterprise consistency suites | PASS |
| Full Regression | `php artisan test --compact` | PASS |

### 18.3 Static and Runtime Quality Gate

| Check | Result |
| --- | --- |
| PHP lint Part 2B files | PASS |
| JavaScript parse stock/transfer | PASS |
| Laravel Pint targeted | PASS |
| Blade compile/cache | PASS |
| Vite production build, 88 modules | PASS |
| Composer security advisory | 0 |
| npm vulnerability | 0 |
| Routes | 442 registered; no route change |
| Migration | 69 Ran; 0 pending; no new migration |
| Browser desktop/mobile | PASS |
| Active database reconciliation | PASS |
| `git diff --check` | PASS |

## 19. Risk Register

Seluruh residual risk berikut berlevel Low dan tidak memblokir Part 2B.

| Risk ID | Risk | Level | Existing Control | Future Owner / Action |
| --- | --- | --- | --- | --- |
| R-INV-001 | Quarantine purpose berasal dari disposition history, bukan warehouse master attribute | Low | Central exclusion memakai warehouse ID, bukan nama | Product/Architecture: BA dedicated warehouse purpose bila general hold dibutuhkan |
| R-INV-002 | Reservation belum dialokasikan per warehouse/batch | Low | Availability tetap konservatif pada level branch | Inventory Product Owner: desain allocation model sebelum multi-warehouse reservation |
| R-INV-003 | Setting `block_expired_medicine` memiliki semantik legacy tetapi runtime fail-closed | Low | Expired selalu dikeluarkan dari sale scope | Product/Governance: deprecate atau dokumentasikan invariant pada BA setting berikutnya |
| R-INV-004 | Adjustment/opname tidak otomatis membuat valuation write-off | Low | Quantity ledger dan reason lengkap; financial event tetap transaction-owned | Finance/Product: definisikan accounting policy terpisah jika perpetual valuation diwajibkan |
| R-INV-005 | Transfer tidak mendukung partial/loss/damaged in transit | Low | All-or-none status guard dan conservation test | Warehouse Product Owner: BA transfer exception bila operasi memerlukannya |
| R-INV-006 | Satu AutoNumeric warning dan Vite bundle-size advisory existing | Low | Tidak ada runtime error; build dan browser pass | Frontend maintenance: optimasi konfigurasi/chunk pada performance cycle |

## 20. Recommendation

### 20.1 Immediate Operational Recommendation

1. Wajib gunakan reference document dan reason yang spesifik untuk seluruh adjustment dan opname.
2. Pisahkan warehouse karantina secara operasional dan jangan gunakan sebagai lokasi stock normal.
3. Tinjau daftar transfer berstatus Dikirim setiap hari sampai in-transit kembali 0.
4. Tolak stale opname dan lakukan physical count ulang; jangan melakukan correction kedua sebagai kompensasi.
5. Rekonsiliasi `MedicineStock` dan `StockMovement` secara berkala dengan formula pada bagian 13.
6. Tinjau near-expired stock termasuk quarantine stock agar risiko disposal tidak tersembunyi.

### 20.2 Future Enhancement Recommendation

Enhancement berikut memerlukan BA terpisah dan tidak termasuk Part 2B:

- Dedicated warehouse purpose/type untuk operational, quarantine, damaged, dan transit.
- Warehouse/batch-level reservation allocation.
- Partial transfer shipment/receipt serta loss/damaged-in-transit settlement.
- Structured adjustment reason code dan dedicated damaged inventory analytics.
- Inventory valuation journal untuk approved adjustment/write-off.
- Normalisasi setting expired protection agar UI dan fail-closed invariant memiliki semantik yang sama.

### 20.3 Architecture Recommendation

- Pertahankan `InventoryEngine` sebagai satu-satunya mutation boundary.
- Jangan membuat `InventoryLedgerEngine`, `TransferEngine`, `AdjustmentEngine`, atau engine baru.
- Consumer baru wajib memakai `availability()` atau `sellableStockQuery()` dan tidak menghitung stock operasional sendiri.
- Setiap mutation baru wajib memiliki transaction reference, actor, movement before/change/after, branch authorization, idempotency, dan concurrency guard.
- Reporting/dashboard harus readonly dan diuji bahwa read tidak membuat movement.

### 20.4 Implementation Footprint

Perubahan Part 2B terbatas pada existing inventory service, consumer read model, request validation, controller payload, view/JavaScript, enum label, dan regression test. Tidak ada perubahan database, migration, route, API, atau engine.

## 21. Final Decision

### 21.1 Final Quality Gate

| Gate | Decision |
| --- | --- |
| Seluruh Inventory Lifecycle direview | YES |
| Seluruh perubahan stock dapat dijelaskan | YES |
| Stock mismatch | 0 |
| Duplicate stock identity/movement anomaly | 0 |
| Orphan movement | 0 |
| Hidden/silent/direct update | 0 ditemukan |
| Unauthorized negative stock | 0 |
| Audit ledger lengkap | YES |
| Reporting konsisten | YES |
| Dashboard konsisten | YES |
| Full regression | 455 PASS / 3.633 assertions |
| Open Critical finding | 0 |
| Open High finding | 0 |
| Open Medium finding | 0 |
| New migration/database/API/route/engine | 0 |
| Business rule/workflow change | 0 |

### 21.2 Enterprise Decision

| Decision | Result |
| --- | --- |
| ERP-INV-001 Status | **PASS** |
| Inventory Integrity | YES |
| Inventory Traceability | YES |
| Inventory Reconciliation | YES |
| Inventory Consistency | YES |
| Inventory Auditability | YES |
| Single Source of Truth | YES |
| Architecture Stable | YES |
| Enterprise Inventory Ready | YES |
| Source Baseline Production Ready | YES, dengan target environment gate existing tetap wajib |

**Final statement:** ERP-INV-001 Master Enterprise Validation Framework Part 2B dinyatakan **PASS**. Seluruh finding Critical/High/Medium telah ditutup, inventory ledger dan materialized stock balance dapat direkonsiliasi, seluruh stock mutation memiliki jalur yang dapat dijelaskan, dan implementasi siap menjadi baseline untuk Batch, FEFO, Policy Engine, serta autonomous business simulation berikutnya.
