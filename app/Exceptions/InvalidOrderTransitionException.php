<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Models\Order;
use RuntimeException;

/**
 * Canonical exception for illegal order state moves. Thrown by
 * OrderStateMachine::transition() and caught by the POS / kitchen / sales
 * UI as a 422 with the message shown to staff.
 */
class InvalidOrderTransitionException extends RuntimeException
{
    public static function illegal(Order $order, OrderStatus $from, OrderStatus $to): self
    {
        return new self(sprintf(
            'Order %s cannot move from "%s" to "%s".',
            $order->order_number,
            $from->value,
            $to->value,
        ));
    }
}
