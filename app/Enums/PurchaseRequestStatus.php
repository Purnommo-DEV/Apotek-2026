<?php

namespace App\Enums;

enum PurchaseRequestStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case WaitingApproval = 'waiting_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case ConvertedToPurchaseOrder = 'converted_to_purchase_order';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Submitted => 'Diajukan',
            self::WaitingApproval => 'Menunggu Persetujuan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
            self::ConvertedToPurchaseOrder => 'Sudah Dibuatkan Purchase Order',
            self::Completed => 'Selesai',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted, self::WaitingApproval => 'amber',
            self::Approved, self::Completed => 'emerald',
            self::Rejected, self::Cancelled => 'rose',
            self::ConvertedToPurchaseOrder => 'blue',
        };
    }
}
