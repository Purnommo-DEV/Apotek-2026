<?php

namespace App\Enums;

enum ReturnOrderStatus: string
{
    case Draft = 'draft';
    case WaitingApproval = 'waiting_approval';
    case Submitted = 'submitted';
    case Pending = 'pending';
    case Approved = 'approved';
    case WaitingPickup = 'waiting_pickup';
    case Shipping = 'shipping';
    case SentToSupplier = 'sent_to_supplier';
    case ReceivedBySupplier = 'received_by_supplier';
    case WaitingCreditNote = 'waiting_credit_note';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::WaitingApproval => 'Waiting Approval',
            self::Submitted => 'Submitted',
            self::Pending => 'Menunggu',
            self::Approved => 'Disetujui',
            self::WaitingPickup => 'Waiting Pickup',
            self::Shipping => 'Shipping',
            self::SentToSupplier => 'Dikirim ke Supplier',
            self::ReceivedBySupplier => 'Received by Supplier',
            self::WaitingCreditNote => 'Waiting Credit Note',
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
            self::Pending,
            self::Approved,
            self::WaitingPickup,
            self::Shipping,
            self::SentToSupplier,
            self::ReceivedBySupplier,
            self::WaitingCreditNote,
        ], true);
    }
}
