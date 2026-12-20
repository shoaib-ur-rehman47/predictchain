<?php

declare(strict_types=1);

namespace App\Enums;

enum OrderStatus: string
{
    // Online flow
    case PendingPayment = 'pending_payment';
    case Received = 'received';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    // On-site flow
    case Open = 'open';
    case SentToKitchen = 'sent_to_kitchen';
    case Served = 'served';
    case Paid = 'paid';
    case Closed = 'closed';
    case Voided = 'voided';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Delivered, self::Cancelled, self::Refunded, self::Closed, self::Voided], true);
    }
}
