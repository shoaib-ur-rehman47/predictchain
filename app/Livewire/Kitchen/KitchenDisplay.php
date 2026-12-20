<?php

declare(strict_types=1);

namespace App\Livewire\Kitchen;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderStateMachine;
use App\Services\PosService;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Kitchen display screen. Listens on the Reverb branch channel
 * (Echo in the view, via the #[On] listener below) for instant
 * updates, and polls every config('pos.kitchen_poll_seconds') as a
 * fallback when the websocket is down. Tickets are grouped by
 * station — derived from the item's category, because the menu has
 * no station column — and sorted oldest first. A ticket turns late
 * (red) after config('pos.kitchen_late_minutes'); a new ticket sets
 * $playAlert, and the view plays a short beep (WebAudio, no audio
 * file needed).
 */
final class KitchenDisplay extends Component
{
    public string $station = 'all';

    public bool $playAlert = false;

    public int $previousCount = 0;

    /** Branch this board shows. Used by the Echo channel placeholder. */
    public int $branchId = 0;

    public function mount(): void
    {
        $this->branchId = (int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1));
    }

    /**
     * A status change on this branch's channel re-renders the board
     * immediately. The leading dot on the event name matters: the
     * event is broadcast with broadcastAs('order.status-changed'), so
     * Echo must not prepend its namespace. wire:poll in the view
     * stays as the fallback when Echo is unavailable.
     */
    #[On('echo-private:branch.{branchId}.orders,.order.status-changed')]
    public function refreshBoard(): void
    {
        // No body needed: invoking the listener re-renders the board.
    }

    /** @var array<string, string> category slug fragment => station */
    private const STATION_MAP = [
        'burger' => 'grill',
        'broast' => 'fryer',
        'fried' => 'fryer',
        'fries' => 'fryer',
        'drink' => 'drinks',
        'shake' => 'drinks',
        'dessert' => 'dessert',
        'wrap' => 'grill',
        'pizza' => 'grill',
    ];

    public function render(): View
    {
        $branchId = $this->branchId !== 0
            ? $this->branchId
            : (int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1));
        $orders = Order::query()
            ->forBranch($branchId)
            ->whereIn('status', [OrderStatus::SentToKitchen, OrderStatus::Preparing, OrderStatus::Ready])
            ->with(['items.item.category', 'items.combo', 'table'])
            ->orderBy('created_at')
            ->get();

        if ($this->station !== 'all') {
            $orders = $orders->filter(fn (Order $order): bool => $this->orderStation($order) === $this->station)->values();
        }

        // Audible alert: the board gained a ticket since the last render.
        $this->playAlert = $orders->count() > $this->previousCount && $this->previousCount > 0;
        $this->previousCount = $orders->count();

        return view('livewire.kitchen.kitchen-display', [
            'orders' => $orders,
            'lateMinutes' => (int) config('pos.kitchen_late_minutes', 15),
            'pollSeconds' => (int) config('pos.kitchen_poll_seconds', 10),
            'stations' => ['all' => 'All stations', 'grill' => 'Grill', 'fryer' => 'Fryer', 'drinks' => 'Drinks', 'dessert' => 'Dessert'],
        ])->layout('layouts.staff');
    }

    public function orderStation(Order $order): string
    {
        foreach ($order->items as $line) {
            $slug = strtolower($line->item?->category?->slug ?? $line->item?->category?->name ?? '');
            foreach (self::STATION_MAP as $fragment => $station) {
                if (str_contains($slug, $fragment)) {
                    return $station;
                }
            }
        }

        return 'grill';
    }

    public function ageMinutes(Order $order): int
    {
        return (int) $order->created_at->diffInMinutes(now());
    }

    public function isLate(Order $order): bool
    {
        return $this->ageMinutes($order) >= (int) config('pos.kitchen_late_minutes', 15);
    }

    public function bump(int $orderId, OrderStateMachine $stateMachine, PosService $pos): void
    {
        $order = Order::query()->findOrFail($orderId);
        $this->authorize('bump', $order);

        $next = match ($order->status) {
            OrderStatus::SentToKitchen => OrderStatus::Preparing,
            OrderStatus::Preparing => OrderStatus::Ready,
            OrderStatus::Ready => OrderStatus::Served,
            default => null,
        };
        if ($next === null) {
            return;
        }

        $moved = $stateMachine->transition($order, $next, auth()->user());

        // Served + fully paid = done: served -> paid.
        if ($next === OrderStatus::Served && $pos->balanceDueMinor($moved->fresh()) === 0) {
            $stateMachine->transition($moved->fresh(), OrderStatus::Paid, auth()->user(), 'Paid in full.');
        }
    }
}
