<?php

declare(strict_types=1);

namespace App\Livewire\Public;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

/**
 * Order tracking by order number + phone. The phone must match the one
 * on the order — an order number alone is not enough to see it.
 * Lookups are rate-limited; cancellation is only offered while the
 * state machine allows it (before preparation starts).
 */
class OrderTracker extends Component
{
    public string $orderNumber = '';

    public string $phone = '';

    public ?Order $order = null;

    public ?string $error = null;

    public bool $lookedUp = false;

    public ?string $notice = null;

    /** Ordered steps of the online flow, for the progress timeline. */
    public const STEPS = [
        'received' => 'Order received',
        'accepted' => 'Accepted by the branch',
        'preparing' => 'Preparing',
        'ready' => 'Ready',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
    ];

    public function lookup(OrderService $orders): void
    {
        $this->validate([
            'orderNumber' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:20'],
        ]);

        $key = 'track:'.request()->ip().':'.mb_strtoupper(trim($this->orderNumber));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = 'Too many tries. Wait a minute and try again.';

            return;
        }
        RateLimiter::hit($key, 60);

        $number = mb_strtoupper(trim($this->orderNumber));
        $phone = $orders->normalizePhone($this->phone);

        $order = Order::query()
            ->where('order_number', $number)
            ->with(['items.addons', 'statusHistory', 'branch'])
            ->first();

        $this->lookedUp = true;
        if ($order === null || $orders->normalizePhone($order->customer_phone ?? '') !== $phone) {
            $this->order = null;
            $this->error = 'No order matches that number and phone. Check both and try again.';

            return;
        }

        $this->order = $order;
        $this->error = null;
    }

    public function cancel(OrderService $orders): void
    {
        if ($this->order === null) {
            return;
        }
        if ($orders->cancelOnlineOrder($this->order, $this->phone)) {
            $this->notice = 'Order '.$this->order->order_number.' is cancelled. No charge was made for cash orders; card payments are refunded to the same card.';
            $this->order = $this->order->fresh(['items.addons', 'statusHistory', 'branch']);
        } else {
            $this->error = 'This order can no longer be cancelled — the kitchen has already started it. Call the branch and we will help.';
        }
    }

    /** Index of the current step in STEPS, or -1 for cancelled/refunded/pending payment. */
    public function stepIndex(): int
    {
        if ($this->order === null) {
            return -1;
        }
        $keys = array_keys(self::STEPS);
        $index = array_search($this->order->status->value, $keys, true);

        return $index === false ? -1 : (int) $index;
    }

    public function statusLabel(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::PendingPayment => 'Waiting for payment',
            OrderStatus::Received => 'Order received',
            OrderStatus::Accepted => 'Accepted by the branch',
            OrderStatus::Preparing => 'Preparing',
            OrderStatus::Ready => 'Ready',
            OrderStatus::OutForDelivery => 'Out for delivery',
            OrderStatus::Delivered => 'Delivered',
            OrderStatus::Cancelled => 'Cancelled',
            OrderStatus::Refunded => 'Refunded',
            default => ucfirst(str_replace('_', ' ', $status->value)),
        };
    }

    public function render(): View
    {
        return view('livewire.public.order-tracker');
    }
}
