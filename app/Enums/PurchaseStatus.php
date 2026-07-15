<?php

namespace App\Enums;

enum PurchaseStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case FullyReceived = 'fully_received';
    case Closed = 'closed';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Diajukan',
            self::Approved => 'Disetujui',
            self::Ordered => 'Dipesan',
            self::PartiallyReceived => 'Diterima Sebagian',
            self::FullyReceived, self::Received => 'Diterima Penuh',
            self::Closed => 'Ditutup',
            self::Cancelled => 'Dibatalkan',
        };
    }

    /**
     * @return array<int, self>
     */
    public static function workflowTimeline(): array
    {
        return [
            self::Draft,
            self::Submitted,
            self::Approved,
            self::Ordered,
            self::PartiallyReceived,
            self::FullyReceived,
            self::Closed,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function receivedValues(): array
    {
        return [
            self::Received->value,
            self::FullyReceived->value,
            self::Closed->value,
        ];
    }

    public function workflowKey(): string
    {
        return $this === self::Received ? self::FullyReceived->value : $this->value;
    }

    public function isReceivedEquivalent(): bool
    {
        return in_array($this->value, self::receivedValues(), true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }
}
