<?php

namespace App\Enums;

enum ReturnOrderStatus: string
{
    case Draft = 'draft';
    case WaitingApproval = 'waiting_approval';
    case Submitted = 'submitted';
    case WaitingPharmacistApproval = 'waiting_pharmacist_approval';
    case WaitingOwnerApproval = 'waiting_owner_approval';
    case Pending = 'pending';
    case Approved = 'approved';
    case WaitingPickup = 'waiting_pickup';
    case Shipping = 'shipping';
    case SentToSupplier = 'sent_to_supplier';
    case ReceivedBySupplier = 'received_by_supplier';
    case WaitingCreditNote = 'waiting_credit_note';
    case CreditNoteRegistered = 'credit_note_registered';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::WaitingApproval => 'Menunggu Persetujuan',
            self::Submitted => 'Diajukan',
            self::WaitingPharmacistApproval => 'Menunggu Persetujuan Apoteker',
            self::WaitingOwnerApproval => 'Menunggu Persetujuan Pemilik',
            self::Pending => 'Menunggu',
            self::Approved => 'Disetujui',
            self::WaitingPickup => 'Menunggu Penjemputan',
            self::Shipping => 'Sedang Dikirim',
            self::SentToSupplier => 'Dikirim ke Supplier',
            self::ReceivedBySupplier => 'Diterima Supplier',
            self::WaitingCreditNote => 'Menunggu Nota Kredit',
            self::CreditNoteRegistered => 'Nota Kredit Terdaftar',
            self::Completed => 'Selesai',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function isOpenReturnable(): bool
    {
        return in_array($this, [
            self::Draft,
            self::WaitingApproval,
            self::Submitted,
            self::WaitingPharmacistApproval,
            self::WaitingOwnerApproval,
            self::Pending,
            self::Approved,
            self::WaitingPickup,
            self::Shipping,
            self::SentToSupplier,
            self::ReceivedBySupplier,
            self::WaitingCreditNote,
            self::CreditNoteRegistered,
        ], true);
    }
}
