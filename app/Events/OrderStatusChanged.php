<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast over Reverb whenever an order changes status. Kitchen screens
 * listen on `branch.{id}.orders`, the customer tracking page on
 * `order.{id}`. The payload carries no cost prices and no customer PII
 * beyond the order number and token — staff screens join the branch
 * channel, customers only their own order channel (see
 * routes/channels.php in the auth slice).
 */
class OrderStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $fromStatus,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('branch.'.$this->order->branch_id.'.orders'),
            new PrivateChannel('order.'.$this->order->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.status-changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'channel' => $this->order->channel->value,
            'fulfillment' => $this->order->fulfillment->value,
            'from_status' => $this->fromStatus->value,
            'to_status' => $this->order->status->value,
            'token_number' => $this->order->token_number,
            'table_id' => $this->order->table_id,
            'total_minor' => $this->order->total_minor,
            'changed_at' => now()->toIso8601String(),
        ];
    }
}
