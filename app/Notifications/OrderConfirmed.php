<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OrderConfirmed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;

        return (new MailMessage)
            ->subject("Your PredictChain order #{$order->order_number} is confirmed")
            ->greeting("Thanks, {$order->customer?->name} — order confirmed.")
            ->line("Order #{$order->order_number} · {$order->items->count()} items · total ".money($order->total_minor).'.')
            ->line($order->fulfillment === 'delivery'
                ? 'Your food is being prepared. We will text you when the rider leaves.'
                : 'Your food is being prepared. We will text you when it is ready for pickup.')
            ->action('Track your order', route('track'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'order_confirmed',
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'total_minor' => $this->order->total_minor,
            'message' => "Order #{$this->order->order_number} confirmed.",
        ];
    }

    public function toSms(): string
    {
        return "PredictChain: order #{$this->order->order_number} confirmed. Total ".money($this->order->total_minor).'. Track: '.route('track');
    }
}
