<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Item;
use App\Services\OrderStateMachine;
use App\Services\PosService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Self-service kiosk: large touch targets, takeaway only, pay at the
 * counter. Idle reset: every poll checks the last interaction; after
 * config('pos.kiosk_idle_seconds') of inactivity the cart is cleared so
 * the next customer never sees (or pays for) the previous order.
 */
final class KioskView extends Component
{
    public string $search = '';

    public ?int $categoryId = null;

    /** @var array<string, array{item_id:int, variant_id:?int, name:string, unit_price_minor:int, qty:int}> */
    public array $cart = [];

    public int $lastActivityAt;

    public ?string $tokenNumber = null;

    public ?string $orderNumber = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->lastActivityAt = time();
    }

    public function render(): View
    {
        $branchId = (int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1));
        $items = Item::query()->available()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->when($this->categoryId !== null, fn ($q) => $q->where('category_id', $this->categoryId))
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->with(['category', 'variants' => fn ($q) => $q->available()])
            ->orderBy('sort_order')
            ->limit(40)
            ->get();

        return view('livewire.pos.kiosk-view', [
            'categories' => Category::query()->active()->get(),
            'items' => $items,
            'cartSubtotalMinor' => array_sum(array_map(
                static fn (array $line): int => $line['unit_price_minor'] * $line['qty'],
                $this->cart,
            )),
            'idleSeconds' => (int) config('pos.kiosk_idle_seconds', 90),
        ])->layout('layouts.staff');
    }

    /** Called on every poll (5s): reset the kiosk after the idle window. */
    public function checkIdle(): void
    {
        if ($this->cart !== [] && time() - $this->lastActivityAt >= (int) config('pos.kiosk_idle_seconds', 90)) {
            $this->cart = [];
            $this->orderNumber = null;
            $this->tokenNumber = null;
            $this->dispatch('kiosk-reset');
        }
    }

    public function touch(): void
    {
        $this->lastActivityAt = time();
    }

    public function addItem(int $itemId, ?int $variantId = null): void
    {
        $this->touch();
        $item = Item::query()->available()->with('variants')->findOrFail($itemId);
        $variant = $variantId !== null ? $item->variants->firstWhere('id', $variantId) : null;
        $key = $item->id.'-'.($variant?->id ?? 0);

        if (isset($this->cart[$key])) {
            $this->cart[$key]['qty'] = min(20, $this->cart[$key]['qty'] + 1);
        } else {
            $this->cart[$key] = [
                'item_id' => $item->id,
                'variant_id' => $variant?->id,
                'name' => $item->name.($variant !== null ? ' ('.$variant->name.')' : ''),
                'unit_price_minor' => $variant !== null ? $variant->price_minor : $item->base_price_minor,
                'qty' => 1,
            ];
        }
    }

    public function setQty(string $key, int $qty): void
    {
        $this->touch();
        if (! isset($this->cart[$key])) {
            return;
        }
        if ($qty <= 0) {
            unset($this->cart[$key]);
        } else {
            $this->cart[$key]['qty'] = min(20, $qty);
        }
    }

    public function checkout(PosService $pos, OrderStateMachine $stateMachine): void
    {
        $this->touch();
        $this->error = null;
        if ($this->cart === []) {
            $this->error = 'Your order is empty.';

            return;
        }

        try {
            $branchId = (int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1));
            $order = $pos->createOrder([
                'branch_id' => $branchId,
                'channel' => 'counter',
                'fulfillment' => 'pickup',
                'lines' => array_values(array_map(fn (array $line): array => [
                    'item_id' => $line['item_id'],
                    'variant_id' => $line['variant_id'],
                    'qty' => $line['qty'],
                    'addon_ids' => [],
                    'removed' => [],
                    'note' => null,
                ], $this->cart)),
            ], auth()->user());
            $stateMachine->transition($order, OrderStatus::SentToKitchen, auth()->user());
            $this->orderNumber = $order->order_number;
            $this->tokenNumber = $order->token_number;
            $this->cart = [];
            $this->lastActivityAt = time();
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
