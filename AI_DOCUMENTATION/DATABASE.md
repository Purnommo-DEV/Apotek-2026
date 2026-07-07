# Database Documentation

Dokumen ini merangkum desain database berdasarkan migration project. Gunakan migration sebagai sumber kebenaran teknis terakhir.

## Daftar Isi

- [Prinsip Desain](#prinsip-desain)
- [ERD Ringkas](#erd-ringkas)
- [Relasi Utama](#relasi-utama)
- [Aturan Kolom Umum](#aturan-kolom-umum)
- [Kamus Tabel](#kamus-tabel)
- [Index dan Constraint](#index-dan-constraint)

## Prinsip Desain

- Database dinormalisasi per domain.
- Master data menggunakan `code` unik dan soft delete bila data historis perlu dijaga.
- Dokumen transaksi menggunakan nomor unik: `sale_number`, `purchase_number`, `prescription_number`, dan sejenisnya.
- Stok dikelola per branch, warehouse, medicine/product, batch, dan expired date.
- Perubahan stok wajib dicatat pada `stock_movements`.
- Status disimpan sebagai string dan dipetakan ke Enum di Laravel.
- Angka uang menggunakan `decimal(15,2)`.
- Faktor konversi unit menggunakan `decimal(18,6)`.
- API token disimpan sebagai hash, bukan plaintext.

## ERD Ringkas

```mermaid
erDiagram
    users ||--o{ role_user : has
    roles ||--o{ role_user : maps
    roles ||--o{ permission_role : has
    permissions ||--o{ permission_role : maps
    branches ||--o{ branch_user : maps
    users ||--o{ branch_user : assigned

    branches ||--o{ warehouses : owns
    warehouses ||--o{ warehouse_mappings : maps
    branches ||--o{ warehouse_mappings : maps
    warehouses ||--o{ warehouse_transfers : source
    warehouses ||--o{ warehouse_transfers : destination

    medicine_categories ||--o{ medicines : categorizes
    medicine_groups ||--o{ medicines : groups
    dosage_forms ||--o{ medicines : shapes
    medicine_units ||--o{ medicines : default_unit
    medicines ||--o{ medicine_unit_conversions : converts
    medicines ||--o{ medicine_stocks : stocked
    medicines ||--o{ product_suppliers : supplied_by
    medicines ||--o{ product_price_histories : has_history
    medicines ||--o{ product_prices : priced_for
    medicine_stocks ||--o{ stock_movements : moves

    suppliers ||--o{ purchase_orders : supplies
    suppliers ||--o{ product_suppliers : offers
    suppliers ||--o{ product_price_histories : prices
    purchase_orders ||--o{ purchase_order_items : contains
    purchase_orders ||--o{ product_price_histories : records
    medicines ||--o{ purchase_order_items : bought
    customer_types ||--o{ product_prices : receives
    customer_types ||--o{ sales : classifies

    patients ||--o{ patient_visits : visits
    patients ||--o{ patient_queues : queues
    patients ||--o{ medical_examinations : examined
    doctors ||--o{ medical_examinations : performs
    medical_examinations ||--o{ prescriptions : generates
    prescriptions ||--o{ prescription_items : contains

    patients ||--o{ sales : buys
    sales ||--o{ sale_items : contains
    sales ||--o{ sale_payments : paid_by
    medicines ||--o{ sale_items : sold
    cash_sessions ||--o{ sales : records

    sales ||--o{ return_orders : sale_return
    purchase_orders ||--o{ return_orders : purchase_return
    return_orders ||--o{ return_order_items : contains

    patients ||--o{ patient_memberships : has
    membership_levels ||--o{ patient_memberships : level
    patient_memberships ||--o{ loyalty_point_transactions : records
    sales ||--o{ loyalty_point_transactions : earns

    suppliers ||--o{ supplier_debts : owes
    patients ||--o{ patient_receivables : owes
    approval_matrices ||--o{ approval_requests : governs
```

## Relasi Utama

- User memiliki banyak role melalui `role_user`.
- Role memiliki banyak permission melalui `permission_role`.
- User dapat dipetakan ke banyak cabang melalui `branch_user`.
- Branch memiliki warehouse, stock, shift session, cash session, purchase, sale, patient visit, queue, examination.
- Product disimpan pada tabel `medicines`; nama tabel ini adalah nama teknis aplikasi untuk entitas Master Produk.
- Product memiliki kategori, golongan, bentuk sediaan, unit default/base/purchase/selling, manufacturer, dan unit conversions.
- Product dapat memiliki banyak supplier melalui `product_suppliers`.
- Product memiliki riwayat harga beli melalui `product_price_histories`.
- Product dapat memiliki harga khusus per tipe pelanggan melalui `product_prices`.
- Stock dipisah pada `medicine_stocks`; mutasi dicatat di `stock_movements`.
- Purchase menghasilkan `purchase_order_items` dan saat receive menambah stock.
- Sale mengambil stock FEFO, membuat `sale_items`, `sale_payments`, menyimpan `customer_type_id` bila ada, dan memperbarui cash/poin/piutang.
- Clinic flow menghubungkan patient visit, queue, examination, prescription, dan sale.
- Approval policy disiapkan melalui `approval_matrices` dan `approval_requests`.
- Receipt Engine tidak membuat tabel khusus print history; aktivitas print dicatat ke `audit_logs` event `print.*`.

## Aturan Kolom Umum

- `id`: primary key bigint auto increment.
- `created_at`, `updated_at`: timestamp Laravel.
- `deleted_at`: soft delete bila tabel memiliki `softDeletes()`.
- `status`: string status dengan Enum di application layer.
- `*_id`: foreign key.
- `notes`: catatan bebas.
- `code`: kode master data unik.
- `*_number`: nomor dokumen transaksi unik.

## Kamus Tabel

### Authentication, Access, Session

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `users` | id, name, email, password, status, force_password_change, last_login_at, password_changed_at, remember_token, timestamps, deleted_at | email unique, status index | Akun pengguna aplikasi. |
| `password_reset_tokens` | email, token, created_at | email primary | Token reset password. |
| `sessions` | id, user_id, ip_address, user_agent, payload, last_activity | id primary, user_id index, last_activity index | Session Laravel. |
| `login_histories` | user_id, email, ip_address, user_agent, logged_in_at, logged_out_at, status, failure_reason | email index, status index, user_id/logged_in_at index | Riwayat login sukses/gagal/logout. |
| `roles` | name, display_name, description, is_system, timestamps, deleted_at | name unique, is_system index | Master role. |
| `permissions` | module, action, name, display_name, description, is_system, timestamps, deleted_at | name unique, module/action unique | Master permission granular. |
| `role_user` | role_id, user_id, timestamps | role_id/user_id unique | Pivot user-role. |
| `permission_role` | permission_id, role_id, timestamps | permission_id/role_id unique | Pivot role-permission. |
| `api_tokens` | user_id, name, token_hash, abilities, last_used_at, expires_at, revoked_at, timestamps | token_hash unique, expires_at index, revoked_at index | API token berbasis hash. |

### Organization

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `branches` | code, name, phone, address, city, province, postal_code, status, timestamps, deleted_at | code unique, city/province/status index | Master cabang. |
| `branch_operating_hours` | branch_id, day_of_week, open_time, close_time, is_closed, timestamps | branch_id/day_of_week unique | Jam operasional cabang. |
| `branch_user` | branch_id, user_id, is_primary, status, timestamps | branch_id/user_id unique, user_id/status index | Mapping user-cabang. |
| `warehouses` | branch_id, code, name, type, status, is_default, address, phone, notes, timestamps, deleted_at | code unique, type/status index | Master gudang. |
| `warehouse_mappings` | branch_id, warehouse_id, is_primary, notes, timestamps | branch_id/warehouse_id unique | Mapping cabang-gudang. |

### People and Clinic Master

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `doctors` | user_id, code, name, specialization, sip_number, str_number, phone, email, service_fee, status, notes, timestamps, deleted_at | user_id unique, code unique, SIP/STR unique | Master dokter. |
| `doctor_schedules` | doctor_id, branch_id, day_of_week, start_time, end_time, quota, is_active, timestamps | branch/day/is_active index | Jadwal praktik dokter. |
| `pharmacists` | code, name, sip_number, phone, email, status, notes, timestamps, deleted_at | code unique, sip_number index | Master apoteker. |
| `pharmacist_sip_histories` | pharmacist_id, sip_number, issued_at, expired_at, notes, timestamps | pharmacist/expired index | Riwayat SIP apoteker. |
| `pharmacist_documents` | pharmacist_id, uploaded_by, title, file_path, file_name, mime_type, file_size, notes, timestamps | pharmacist index | Dokumen apoteker. |
| `patients` | code, medical_record_number, name, gender, birth_date, phone, email, address, city, status, notes, timestamps, deleted_at | code unique, medical_record_number unique, status index | Master pasien. |
| `patient_visits` | patient_id, branch_id, doctor_id, created_by, visit_number, visit_date, status, complaint, notes, timestamps, deleted_at | visit_number unique, branch/date index | Kunjungan pasien. |
| `patient_queues` | branch_id, patient_id, doctor_id, shift_session_id, created_by, queue_number, queue_date, sequence, status, called_at, served_at, finished_at, skipped_at, notes, timestamps | branch/date/status index, doctor/date index | Antrian pasien. |

### Product and Inventory

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `medicine_categories` | code, name, description, status, timestamps, deleted_at | code unique, status index | Kategori produk. |
| `medicine_groups` | code, name, requires_prescription, description, status, timestamps, deleted_at | code unique, status index | Golongan produk/obat. |
| `dosage_forms` | code, name, description, status, timestamps, deleted_at | code unique, status index | Bentuk sediaan. |
| `medicine_units` | code, name, symbol, is_smallest, sort_order, description, status, timestamps, deleted_at | code unique, status index | Master satuan. |
| `medicine_manufacturers` | code, name, phone, email, address, description, status, timestamps, deleted_at | code unique, status index | Manufacturer/produsen. |
| `medicines` | code, barcode, internal_barcode, manufacturer_barcode, product_type, name, generic_name, brand, sub_category, classification, photo_path, description, medicine_category_id, medicine_group_id, dosage_form_id, medicine_unit_id, base_unit_id, purchase_unit_id, selling_unit_id, allow_fraction_sale, medicine_manufacturer_id, purchase_price, selling_price, margin_percent, tax_percent, rack, minimum_stock, maximum_stock, uses_batch, uses_expiry, requires_prescription, status, notes, timestamps, deleted_at | code/barcode/internal_barcode unique, category/status/classification indexes | Master produk. |
| `medicine_unit_conversions` | medicine_id, unit_id, base_unit_id, conversion_factor, is_base, is_purchase_unit, is_selling_unit, status, notes, timestamps | medicine_id/unit_id unique | Konversi satuan per produk. |
| `medicine_stocks` | branch_id, warehouse_id, medicine_id, batch_number, expired_at, received_at, quantity, timestamps | unique branch/warehouse/medicine/batch/expired, expiry indexes | Saldo stok per batch. |
| `stock_movements` | branch_id, warehouse_id, medicine_id, medicine_stock_id, unit_id, created_by, movement_type, reference_number, batch_number, expired_at, quantity_before, quantity_change, unit_quantity, conversion_factor, quantity_after, movement_at, notes, timestamps | branch/medicine/date index, warehouse/medicine/date index | Ledger pergerakan stok. |
| `stock_reservations` | branch_id, medicine_id, medicine_stock_id, user_id, session_key, reserved_quantity, status, expires_at, timestamps | branch/medicine/status and stock/status indexes | Fondasi reserved stock. |
| `stock_opnames` | branch_id, created_by, opname_number, opname_date, status, notes, completed_at, timestamps | opname_number unique, branch/date index | Dokumen stock opname. |
| `stock_opname_items` | stock_opname_id, medicine_stock_id, medicine_id, batch_number, expired_at, system_quantity, counted_quantity, difference_quantity, notes, timestamps | medicine/batch index | Detail stock opname. |

### Purchase, Sales, Return, Cash

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `suppliers` | code, name, pic_name, phone, email, address, city, province, postal_code, tax_number, payment_term_days, is_pkp, lead_time_days, is_favorite, priority_score, status, notes, timestamps, deleted_at | code unique, city/status/favorite/priority indexes | Master supplier. |
| `customer_types` | code, name, default_discount_percent, is_default, is_active, notes, timestamps, deleted_at | code unique, default/active indexes | Tipe pelanggan POS dan pricing. |
| `product_suppliers` | medicine_id, supplier_id, last_purchase_price, average_purchase_price, lowest_purchase_price, last_purchase_date, lead_time_days, is_favorite, priority_score, status, notes, timestamps | medicine/supplier unique, supplier/status and medicine/status/priority indexes | Relasi produk-supplier dan statistik harga beli. |
| `product_price_histories` | medicine_id, supplier_id, purchase_order_id, purchase_order_item_id, changed_by, old_purchase_price, new_purchase_price, recommended_selling_price, effective_date, change_notes, timestamps | medicine/date and supplier/date indexes | Riwayat harga beli dan rekomendasi harga jual. |
| `product_prices` | medicine_id, customer_type_id, price, discount_percent, is_active, notes, timestamps | medicine/customer_type unique, customer_type/active index | Harga khusus produk per tipe pelanggan. |
| `purchase_orders` | branch_id, supplier_id, created_by, received_by, purchase_number, purchase_date, received_at, subtotal, discount_total, tax_total, grand_total, status, notes, timestamps, deleted_at | purchase_number unique, branch/date index | Pembelian. |
| `purchase_order_items` | purchase_order_id, medicine_id, unit_id, medicine_stock_id, batch_number, expired_at, quantity, received_quantity, conversion_factor, base_quantity, base_received_quantity, unit_price, discount_percent, discount_amount, tax_percent, tax_amount, line_total, notes, timestamps | medicine/batch index | Detail pembelian. |
| `sales` | branch_id, patient_id, customer_type_id, prescription_id, promotion_id, cash_session_id, cashier_id, voided_by, sale_number, sale_date, payment_method, subtotal, discount_total, promo_discount_amount, tax_total, grand_total, paid_amount, change_amount, status, voided_at, notes, void_notes, timestamps, deleted_at | sale_number unique, branch/date/status indexes | Penjualan/POS. |
| `sale_items` | sale_id, medicine_id, unit_id, medicine_stock_id, prescription_item_id, batch_number, expired_at, quantity, conversion_factor, base_quantity, unit_price, discount_percent, discount_amount, tax_percent, tax_amount, line_total, notes, timestamps | sale/medicine index | Detail penjualan. |
| `sale_payments` | sale_id, payment_method, amount, reference_number, notes, timestamps | sale/payment_method index | Split payment. |
| `cash_sessions` | branch_id, shift_session_id, opened_by, closed_by, approved_by, cash_date, opening_cash, expected_cash, actual_cash, variance, status, opened_at, closed_at, approved_at, rejected_at, notes, timestamps | shift_session_id unique, branch/date/status index | Kas harian. |
| `return_orders` | branch_id, sale_id, purchase_order_id, patient_id, supplier_id, created_by, approved_by, return_number, type, return_date, subtotal, status, approved_at, notes, approval_notes, timestamps, deleted_at | return_number unique, branch/status index | Retur penjualan/pembelian. |
| `return_order_items` | return_order_id, sale_item_id, purchase_order_item_id, medicine_id, unit_id, medicine_stock_id, quantity, conversion_factor, base_quantity, unit_price, line_total, reason, timestamps | medicine index | Detail retur. |

### Clinic Transaction

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `medical_examinations` | branch_id, patient_id, patient_visit_id, patient_queue_id, doctor_id, created_by, examination_number, examination_date, status, subjective fields, vital signs, diagnosis, ICD, treatment plan, control_date, notes, completed_at, timestamps, deleted_at | examination_number unique, branch/doctor/date index | Pemeriksaan klinik. |
| `prescriptions` | branch_id, patient_id, patient_visit_id, doctor_id, pharmacist_id, created_by, verified_by, medical_examination_id, prescription_number, prescription_date, verified_at, status, notes, verification_notes, timestamps, deleted_at | prescription_number unique, patient/date index | Resep. |
| `prescription_items` | prescription_id, medicine_id, dose, usage_rule, duration, quantity, notes, timestamps | prescription/medicine index | Detail resep. |
| `medical_record_attachments` | patient_id, branch_id, medical_examination_id, patient_visit_id, prescription_id, uploaded_by, title, category, file_path, file_name, mime_type, file_size, notes, is_active, archived_at, timestamps | patient/category and active indexes | Lampiran rekam medis. |
| `medical_record_audits` | patient_id, actor_id, medical_examination_id, patient_visit_id, prescription_id, medical_record_attachment_id, action, source_type, source_id, before, after, notes, created_at | patient/created_at, source indexes | Audit rekam medis. |

### Membership, Promotion, Receivable, Debt

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `membership_levels` | code, name, min_points, discount_percent, is_default, is_active, notes, timestamps, deleted_at | code unique, default/active indexes | Level membership. |
| `patient_memberships` | patient_id, membership_level_id, member_number, status, points_balance, registered_at, expired_at, notes, timestamps, deleted_at | member_number unique, patient/status index | Membership pasien. |
| `membership_histories` | patient_id, membership_level_id, changed_by, member_number, status, started_at, ended_at, notes, timestamps | patient/started_at index | Riwayat membership. |
| `loyalty_point_transactions` | patient_id, patient_membership_id, sale_id, created_by, type, points, balance_before, balance_after, expires_at, occurred_at, reference_number, description, timestamps | patient/occurred_at, membership/type indexes | Ledger poin. |
| `promotions` | branch_id, medicine_category_id, supplier_id, buy_medicine_id, get_medicine_id, code, name, type, discount_percent, discount_amount, minimum_purchase, buy_quantity, get_quantity, starts_at, ends_at, usage_limit, usage_count, is_active, notes, timestamps, deleted_at | code unique, date and scope indexes | Promo. |
| `supplier_debts` | branch_id, supplier_id, purchase_order_id, created_by, invoice_number, invoice_date, term_days, due_date, amount, paid_amount, remaining_amount, status, notes, timestamps, deleted_at | invoice_number unique, supplier/status index | Hutang supplier. |
| `supplier_debt_payments` | supplier_debt_id, paid_by, payment_date, amount, payment_method, reference_number, notes, timestamps | payment_date, reference index | Pembayaran hutang. |
| `patient_receivables` | branch_id, patient_id, sale_id, created_by, receivable_number, receivable_date, term_days, due_date, amount, paid_amount, remaining_amount, status, notes, timestamps, deleted_at | receivable_number unique, patient/status index | Piutang pasien. |
| `patient_receivable_payments` | patient_receivable_id, paid_by, payment_date, amount, payment_method, reference_number, notes, timestamps | payment_date, reference index | Pembayaran piutang. |

### Warehouse Transfer

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `warehouse_transfers` | source_warehouse_id, destination_warehouse_id, requested_by, approved_by, shipped_by, received_by, transfer_number, requested_at, approved_at, shipped_at, received_at, status, notes, rejection_notes, timestamps, deleted_at | transfer_number unique, source/status and destination/status indexes | Transfer antar gudang. |
| `warehouse_transfer_items` | warehouse_transfer_id, medicine_id, unit_id, source_stock_id, destination_stock_id, batch_number, expired_at, requested_quantity, shipped_quantity, received_quantity, conversion_factor, base quantities, notes, timestamps | transfer/medicine index | Detail transfer gudang. |

### System, Audit, Queue Infrastructure

| Tabel | Kolom utama | Constraint/Index | Fungsi |
| --- | --- | --- | --- |
| `system_settings` | group, key, label, type, value, options, sort_order, timestamps | key unique, group index | Konfigurasi sistem. |
| `approval_matrices` | code, name, module, action, role_id, permission_name, method, is_active, notes, timestamps | code unique, module/action/active index | Matrix policy approval. |
| `approval_requests` | approval_matrix_id, requested_by, approved_by, module, action, approvable_type, approvable_id, status, payload, reason, approval_notes, approved_at, timestamps | module/action/status and morph indexes | Request approval operasional. |
| `database_backups` | created_by, disk, file_name, path, size, status, notes, completed_at, timestamps | status index | Riwayat backup database. |
| `audit_logs` | user_id, event, module, auditable_type, auditable_id, action, description, before, after, ip_address, user_agent, created_at | event/module/action/user/date indexes | Audit trail umum. |
| `document_number_settings` | type, label, prefix, suffix, separator, number_length, start_number, reset_period, include_date, date_format, auto_generate, notes, timestamps | type unique, reset_period index | Setting generator nomor. |
| `document_number_sequences` | type, period_key, last_number, timestamps | type/period_key unique | Running number concurrency-safe. |
| `shifts` | code, name, start_time, end_time, is_cross_day, status, notes, timestamps, deleted_at | code unique, status index | Master shift. |
| `shift_sessions` | branch_id, shift_id, user_id, pharmacist_id, shift_date, status, opened_at, closed_at, notes, timestamps | branch/date/status, shift/date indexes | Sesi shift harian. |
| `attendance_records` | user_id, branch_id, shift_id, shift_session_id, attendance_date, status, check_in_at, break times, check_out_at, overtime_minutes, notes, timestamps | user/date unique | Absensi. |
| `attendance_requests` | user_id, branch_id, shift_session_id, approved_by, type, date range, time range, total_minutes, reason, status, approved_at, notes, timestamps, deleted_at | user/type, branch/status indexes | Request izin/lembur. |

### Laravel Infrastructure

| Tabel | Kolom utama | Fungsi |
| --- | --- | --- |
| `cache`, `cache_locks` | key, value/owner, expiration | Cache Laravel. |
| `jobs`, `job_batches`, `failed_jobs` | queue payload dan status job | Queue Laravel. |

## Index dan Constraint

Constraint penting:

- Unique code: branches, doctors, suppliers, medicine support, products, warehouses, membership levels, promotions.
- Unique document number: sales, purchases, prescriptions, returns, transfers, opnames, receivables, debts.
- Unique pivot: role_user, permission_role, branch_user, warehouse_mappings.
- Unique stock batch: branch + warehouse + medicine + batch + expired.
- Unique sequence: type + period_key.
- Unique product supplier: medicine + supplier.
- Unique product price: medicine + customer type.
- Unique customer type code and approval matrix code.

Index penting:

- Semua `status` dominan memiliki index.
- Semua tanggal transaksi dominan memiliki index.
- Stock memiliki index pada branch/warehouse/medicine/expired.
- Report query ditopang index branch/date/status.
- Audit dan medical record ditopang index actor/source/patient/date.
- Phase 3.9 menambahkan index produksi non-destruktif untuk query report sales/purchase, low stock/expiry, stock movement, audit trail, login history, dan backup pruning.
