<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OrderStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly string $previousStatus,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = str_replace('_', ' ', $this->order->status instanceof \BackedEnum ? $this->order->status->value : (string) $this->order->status);

        return (new MailMessage)
            ->subject("Order #{$this->order->order_number}: {$status}")
            ->line("Your PredictChain order #{$this->order->order_number} is now: {$status}.")
            ->action('Track your order', route('track'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_status_updated',
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'previous_status' => $this->previousStatus,
            'status' => $this->order->status instanceof \BackedEnum ? $this->order->status->value : (string) $this->order->status,
            'message' => "Order #{$this->order->order_number} is now ".str_replace('_', ' ', $this->order->status instanceof \BackedEnum ? $this->order->status->value : (string) $this->order->status).'.',
        ];
    }

    public function toSms(): string
    {
        $status = str_replace('_', ' ', $this->order->status instanceof \BackedEnum ? $this->order->status->value : (string) $this->order->status);

        return "PredictChain: order #{$this->order->order_number} is now {$status}.";
    }
}
