<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Item;
use App\Models\Order;
use App\Services\OrderStateMachine;
use App\Services\PosService;
use App\Services\ShiftService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Counter POS: fast keyboard + touch. The cart holds choices only; the
 * server re-prices everything at checkout (PosService). A held tab is
 * an order in status "open"; resuming one voids it and pulls its lines
 * back into the working cart, so a tab can never be charged twice.
 */
final class CounterPos extends Component
{
    public string $search = '';

    public ?int $categoryId = null;

    public string $channel = 'counter';

    public string $fulfillment = 'dine_in';

    public ?int $tableId = null;

    public string $customerName = '';

    public string $customerPhone = '';

    public string $specialNote = '';

    /** @var array<int, array{item_id:int, variant_id:?int, name:string, unit_price_minor:int, qty:int, addon_ids:array, removed:array, note:?string}> */
    public array $cart = [];

    public float $discountPercent = 0.0;

    public string $managerPin = '';

    public string $paymentMethod = 'cash';

    public ?int $paymentAmountMinor = null;

    public ?int $lastOrderId = null;

    public ?string $notice = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->paymentMethod = 'cash';
    }

    private function pos(): PosService
    {
        return app(PosService::class);
    }

    private function shifts(): ShiftService
    {
        return app(ShiftService::class);
    }

    private function branch(): Branch
    {
        return Branch::query()->findOrFail((int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1)));
    }

    public function render(): View
    {
        $branch = $this->branch();
        $items = Item::query()->available()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branch->id))
            ->when($this->categoryId !== null, fn ($q) => $q->where('category_id', $this->categoryId))
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->with(['category', 'variants' => fn ($q) => $q->available()])
            ->orderBy('sort_order')
            ->limit(60)
            ->get();

        return view('livewire.pos.counter-pos', [
            'branch' => $branch,
            'categories' => Category::query()->active()->get(),
            'items' => $items,
            'tables' => $branch->tables()->active()->orderBy('number')->get(),
            'heldTabs' => $this->pos()->openTabs($branch->id),
            'shift' => $this->shifts()->currentShift(auth()->user()),
            'cartSubtotalMinor' => $this->cartSubtotalMinor(),
        ])->layout('layouts.staff');
    }

    public function cartSubtotalMinor(): int
    {
        return array_sum(array_map(
            static fn (array $line): int => $line['unit_price_minor'] * $line['qty'],
            $this->cart,
        ));
    }

    public function addItem(int $itemId, ?int $variantId = null): void
    {
        $this->error = null;
        $item = Item::query()->available()->with('variants')->findOrFail($itemId);
        $variant = $variantId !== null
            ? $item->variants->firstWhere('id', $variantId)
            : null;
        $unit = $variant !== null ? $variant->price_minor : $item->base_price_minor;
        $key = $item->id.'-'.($variant?->id ?? 0);

        if (isset($this->cart[$key])) {
            $this->cart[$key]['qty'] = min(20, $this->cart[$key]['qty'] + 1);
        } else {
            $this->cart[$key] = [
                'item_id' => $item->id,
                'variant_id' => $variant?->id,
                'name' => $item->name.($variant !== null ? ' ('.$variant->name.')' : ''),
                'unit_price_minor' => $unit,
                'qty' => 1,
                'addon_ids' => [],
                'removed' => [],
                'note' => null,
            ];
        }
        $this->dispatch('cart-updated');
    }

    public function setQty(string $key, int $qty): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }
        if ($qty <= 0) {
            unset($this->cart[$key]);
        } else {
            $this->cart[$key]['qty'] = min(20, $qty);
        }
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->discountPercent = 0.0;
        $this->managerPin = '';
    }

    /** @return array<int, array<string, mixed>> */
    private function cartLines(): array
    {
        return array_values(array_map(fn (array $line): array => [
            'item_id' => $line['item_id'],
            'variant_id' => $line['variant_id'],
            'qty' => $line['qty'],
            'addon_ids' => $line['addon_ids'],
            'removed' => $line['removed'],
            'note' => $line['note'],
        ], $this->cart));
    }

    public function holdTab(): void
    {
        $this->checkout(sendToKitchen: false);
    }

    public function sendToKitchen(): void
    {
        $this->checkout(sendToKitchen: true);
    }

    private function checkout(bool $sendToKitchen): void
    {
        $this->error = null;
        if ($this->cart === []) {
            $this->error = 'The cart is empty.';

            return;
        }

        try {
            $order = $this->pos()->createOrder([
                'branch_id' => $this->branch()->id,
                'channel' => $this->channel,
                'fulfillment' => $this->fulfillment,
                'table_id' => $this->tableId,
                'customer_name' => $this->customerName !== '' ? $this->customerName : null,
                'customer_phone' => $this->customerPhone !== '' ? $this->customerPhone : null,
                'special_note' => $this->specialNote !== '' ? $this->specialNote : null,
                'lines' => $this->cartLines(),
            ], auth()->user());

            if ($this->discountPercent > 0) {
                $pinVerified = $this->discountPercent <= (float) config('predictchain.max_discount_percent_without_pin', 10.0)
                    || $this->shifts()->verifyManagerPin($this->managerPin, $order->branch_id);
                $order = $this->pos()->applyDiscount($order, $this->discountPercent, $pinVerified, auth()->user());
            }

            if ($sendToKitchen) {
                $order = app(OrderStateMachine::class)
                    ->transition($order, OrderStatus::SentToKitchen, auth()->user());
            }

            if ($this->paymentAmountMinor !== null && $this->paymentAmountMinor > 0) {
                $this->pos()->recordPayment(
                    $order->fresh(),
                    PaymentMethod::from($this->paymentMethod),
                    $this->paymentAmountMinor,
                    auth()->user(),
                );
            }

            $this->lastOrderId = $order->id;
            $this->notice = ($sendToKitchen ? 'Sent to kitchen. ' : 'Tab held. ').'Order #'.$order->order_number
                .($order->token_number !== null ? ' — token '.$order->token_number : '');
            $this->dispatch('pos-open-drawer');
            $this->clearCart();
            $this->paymentAmountMinor = null;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function resumeTab(int $orderId): void
    {
        $this->error = null;
        $order = Order::query()->with(['items.addons'])->findOrFail($orderId);
        $this->authorize('update', $order);
        if ($order->status !== OrderStatus::Open) {
            $this->error = 'Only an open tab can be resumed.';

            return;
        }

        $this->cart = [];
        foreach ($order->items as $line) {
            $key = $line->item_id.'-'.($line->item_variant_id ?? 0);
            $this->cart[$key] = [
                'item_id' => $line->item_id,
                'variant_id' => $line->item_variant_id,
                'name' => $line->name,
                'unit_price_minor' => $line->unit_price_minor,
                'qty' => $line->quantity,
                'addon_ids' => $line->addons->pluck('addon_id')->all(),
                'removed' => $line->removed_ingredients ?? [],
                'note' => $line->special_note,
            ];
        }
        $this->tableId = $order->table_id;
        $this->channel = $order->channel->value;
        $this->customerName = $order->customer_name ?? '';
        $this->customerPhone = $order->customer_phone ?? '';

        // The held order is voided (audited) now that its lines live in
        // the working cart — it can never be charged twice.
        $this->pos()->voidOrder($order->fresh(), 'Resumed into POS cart', auth()->user());
        $this->notice = 'Tab #'.$order->order_number.' resumed in the cart.';
    }

    public function mergeTabs(int $intoOrderId, int $fromOrderId): void
    {
        try {
            $into = Order::query()->findOrFail($intoOrderId);
            $from = Order::query()->findOrFail($fromOrderId);
            $this->authorize('update', $into);
            $merged = $this->pos()->mergeTabs($into, $from, auth()->user());
            $this->notice = 'Tabs merged into #'.$merged->order_number.'.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function splitTab(int $orderId, array $orderItemIds): void
    {
        try {
            $order = Order::query()->findOrFail($orderId);
            $this->authorize('update', $order);
            $split = $this->pos()->splitBill($order, array_map('intval', $orderItemIds), auth()->user());
            $this->notice = 'Split off as new tab #'.$split->order_number.'.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function voidTab(int $orderId, string $reason, string $pin): void
    {
        try {
            $order = Order::query()->findOrFail($orderId);
            $this->authorize('void', $order);
            if (! $this->shifts()->verifyManagerPin($pin, $order->branch_id)) {
                $this->error = 'A valid manager PIN is required to void an order.';

                return;
            }
            $this->pos()->voidOrder($order, $reason, auth()->user());
            $this->notice = 'Order #'.$order->order_number.' voided.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function printReceipt(): void
    {
        if ($this->lastOrderId === null) {
            return;
        }
        $this->dispatch('print-receipt', url: route('pos.orders.receipt', $this->lastOrderId));
    }
}
