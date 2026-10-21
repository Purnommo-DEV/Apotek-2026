<?php

namespace App\Http\Requests\Purchase;

use App\Enums\MedicineStatus;
use App\Enums\ProcurementLetterType;
use App\Enums\SupplierStatus;
use App\Support\ProductGenericSupport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->hasPermission('purchases.create') ?? false)
            && (! $this->filled('branch_id') || $user->canAccessBranch($this->input('branch_id')));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'source_mode' => ['nullable', 'string', Rule::in(['manual', 'purchase_request'])],
            'purchase_request_id' => [
                'nullable',
                'required_if:source_mode,purchase_request',
                'integer',
                Rule::exists('purchase_requests', 'id')->whereNull('deleted_at'),
            ],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'supplier_id' => [
                'required',
                'integer',
                Rule::exists('suppliers', 'id')
                    ->where('status', SupplierStatus::Active->value)
                    ->whereNull('deleted_at'),
            ],
            'procurement_letter_id' => ['nullable', 'integer', Rule::exists('procurement_letters', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'procurement_letter_type' => ['nullable', Rule::enum(ProcurementLetterType::class)],
            'purchase_number' => ['nullable', 'string', 'max:100', Rule::unique('purchase_orders', 'purchase_number')],
            'supplier_invoice_number' => ['nullable', 'string', 'max:120', Rule::unique('purchase_orders', 'supplier_invoice_number')->whereNull('deleted_at')],
            'delivery_note_number' => ['nullable', 'string', 'max:120'],
            'purchase_date' => ['required', 'date'],
            'invoice_date' => ['nullable', 'date'],
            'received_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:purchase_date'],
            'salesman_name' => ['nullable', 'string', 'max:160'],
            'order_method' => ['required', 'string', Rule::in(['sales_visit', 'whatsapp', 'phone', 'email', 'marketplace', 'other'])],
            'payment_method' => ['required', 'string', Rule::in(['credit', 'cash', 'transfer', 'qris', 'debit_card', 'credit_card', 'e_wallet'])],
            'paid_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'cash_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'bank_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'credit_note_usage_mode' => ['nullable', 'string', Rule::in(['none', 'all', 'partial'])],
            'credit_note_usage_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'payment_reference_number' => ['nullable', 'string', 'max:100'],
            'admin_fee' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => [
                'required',
                'integer',
                Rule::exists('medicines', 'id')
                    ->where('status', MedicineStatus::Active->value)
                    ->whereNull('deleted_at'),
            ],
            'items.*.unit_id' => ['nullable', 'integer', Rule::exists('medicine_units', 'id')->whereNull('deleted_at')],
            'items.*.batch_number' => ['nullable', 'string', 'max:100'],
            'items.*.expired_at' => ['nullable', 'date'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'items.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $items = is_array($this->input('items', []))
            ? ProductGenericSupport::normalizeInventoryRows($this->input('items', []))
            : $this->input('items', []);

        $this->merge([
            'source_mode' => $this->input('source_mode') ?: ($this->input('purchase_request_id') ? 'purchase_request' : 'manual'),
            'purchase_request_id' => $this->input('purchase_request_id') ?: null,
            'purchase_number' => $this->input('purchase_number') ? str($this->input('purchase_number'))->upper()->replace(' ', '-')->toString() : null,
            'supplier_invoice_number' => $this->input('supplier_invoice_number')
                ? str($this->input('supplier_invoice_number'))->upper()->replace(' ', '-')->toString()
                : null,
            'delivery_note_number' => $this->input('delivery_note_number')
                ? str($this->input('delivery_note_number'))->upper()->replace(' ', '-')->toString()
                : null,
            'procurement_letter_id' => $this->input('procurement_letter_id') ?: null,
            'procurement_letter_type' => $this->input('procurement_letter_type') ?: null,
            'invoice_date' => $this->input('invoice_date') ?: $this->input('purchase_date'),
            'received_date' => $this->input('received_date') ?: null,
            'due_date' => $this->input('due_date') ?: null,
            'salesman_name' => $this->input('salesman_name') ? trim((string) $this->input('salesman_name')) : null,
            'order_method' => $this->input('order_method') ?: 'sales_visit',
            'payment_method' => $this->input('payment_method') ?: 'credit',
            'paid_amount' => $this->input('paid_amount') ?? 0,
            'cash_amount' => $this->input('cash_amount') ?? 0,
            'bank_amount' => $this->input('bank_amount') ?? 0,
            'credit_note_usage_mode' => $this->input('credit_note_usage_mode') ?: 'none',
            'credit_note_usage_amount' => $this->input('credit_note_usage_amount') ?? 0,
            'payment_reference_number' => $this->input('payment_reference_number')
                ? str($this->input('payment_reference_number'))->upper()->replace(' ', '-')->toString()
                : null,
            'admin_fee' => $this->input('admin_fee') ?? 0,
            'shipping_cost' => $this->input('shipping_cost') ?? 0,
            'items' => $items,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $items = $this->input('items', []);

            if (is_array($items)) {
                ProductGenericSupport::addInventoryRowErrors($validator, $items);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'required_if' => ':attribute wajib diisi untuk sumber Purchase Request.',
            'integer' => ':attribute tidak valid.',
            'exists' => ':attribute tidak ditemukan atau sudah tidak aktif.',
            'numeric' => ':attribute harus berupa angka.',
            'date' => ':attribute harus berupa tanggal yang valid.',
            'after_or_equal' => ':attribute tidak boleh sebelum tanggal Purchase Order.',
            'in' => ':attribute yang dipilih tidak valid.',
            'min' => ':attribute harus bernilai minimal :min.',
            'max' => ':attribute melebihi batas yang diperbolehkan.',
            'purchase_number.unique' => 'Nomor Purchase Order sudah digunakan.',
            'supplier_invoice_number.unique' => 'Nomor faktur supplier yang sama pernah digunakan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'source_mode' => 'Sumber Purchase Order',
            'purchase_request_id' => 'Purchase Request',
            'branch_id' => 'Cabang',
            'supplier_id' => 'Supplier',
            'procurement_letter_id' => 'Surat pemesanan',
            'procurement_letter_type' => 'Jenis Surat Pesanan',
            'purchase_number' => 'Nomor Purchase Order',
            'supplier_invoice_number' => 'Nomor faktur supplier',
            'delivery_note_number' => 'Nomor surat jalan',
            'purchase_date' => 'Tanggal Purchase Order',
            'invoice_date' => 'Tanggal faktur',
            'received_date' => 'Estimasi pengiriman',
            'due_date' => 'Tanggal jatuh tempo',
            'order_method' => 'Metode pemesanan',
            'payment_method' => 'Metode pembayaran',
            'items' => 'Daftar produk',
            'items.*.medicine_id' => 'Produk',
            'items.*.unit_id' => 'Satuan',
            'items.*.batch_number' => 'Batch',
            'items.*.expired_at' => 'Tanggal kedaluwarsa',
            'items.*.quantity' => 'Jumlah produk',
            'items.*.unit_price' => 'Harga produk',
            'items.*.discount_percent' => 'Diskon produk',
        ];
    }
}
