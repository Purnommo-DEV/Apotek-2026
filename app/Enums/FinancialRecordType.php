<?php

namespace App\Enums;

enum FinancialRecordType: string
{
    case PurchaseReceived = 'purchase_received';
    case SalePaid = 'sale_paid';
    case SaleVoid = 'sale_void';
    case PurchaseReturn = 'purchase_return';
    case SaleReturn = 'sale_return';
    case CustomerExchangeSettlement = 'customer_exchange_settlement';
    case SupplierDebtCreated = 'supplier_debt_created';
    case PatientReceivableCreated = 'patient_receivable_created';
    case SupplierDebtPayment = 'supplier_debt_payment';
    case PatientReceivablePayment = 'patient_receivable_payment';
    case OperationalExpense = 'operational_expense';
    case CreditNoteRegistered = 'credit_note_registered';
    case CreditNoteUsage = 'credit_note_usage';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseReceived => 'Pembelian Diterima',
            self::SalePaid => 'Penjualan Lunas',
            self::SaleVoid => 'Pembatalan Penjualan',
            self::PurchaseReturn => 'Retur Pembelian',
            self::SaleReturn => 'Retur Penjualan',
            self::CustomerExchangeSettlement => 'Settlement Exchange Customer',
            self::SupplierDebtCreated => 'Hutang Supplier Manual',
            self::PatientReceivableCreated => 'Piutang Pasien Manual',
            self::SupplierDebtPayment => 'Pembayaran Hutang Supplier',
            self::PatientReceivablePayment => 'Pembayaran Piutang Pasien',
            self::OperationalExpense => 'Pengeluaran Operasional',
            self::CreditNoteRegistered => 'Credit Note Supplier',
            self::CreditNoteUsage => 'Penggunaan Credit Note',
        };
    }
}
