<?php

declare(strict_types=1);

namespace App\Livewire\Pos;

use App\Models\Category;
use App\Models\Item;
use App\Models\Table;
use App\Services\PosService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Guest QR table ordering. No login: the order is tied to the table
 * number, the customer pays at the counter (or online later), and the
 * kitchen ticket shows the table number. If the table already has an
 * open tab, new lines are added to it by creating a second order for
 * the same table — the kitchen groups by table number.
 */
final class TableOrder extends Component
{
    public Table $table;

    public string $search = '';

    public ?int $categoryId = null;

    public string $customerName = '';

    public string $customerPhone = '';

    public string $specialNote = '';

    /** @var array<string, array{item_id:int, variant_id:?int, name:string, unit_price_minor:int, qty:int, addon_ids:array, removed:array, note:?string}> */
    public array $cart = [];

    public ?string $submittedOrderNumber = null;

    public ?string $error = null;

    public function mount(Table $table): void
    {
        $this->table = $table;
    }

    public function render(): View
    {
        $items = Item::query()->available()
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $this->table->branch_id))
            ->when($this->categoryId !== null, fn ($q) => $q->where('category_id', $this->categoryId))
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->with(['category', 'variants' => fn ($q) => $q->available()])
            ->orderBy('sort_order')
            ->limit(60)
            ->get();

        return view('livewire.pos.table-order', [
            'categories' => Category::query()->active()->get(),
            'items' => $items,
            'cartSubtotalMinor' => array_sum(array_map(
                static fn (array $line): int => $line['unit_price_minor'] * $line['qty'],
                $this->cart,
            )),
            'openTab' => $this->table->openOrder(),
        ]); // No layout: embedded in pos.table, which extends layouts.guest.
    }

    public function addItem(int $itemId, ?int $variantId = null): void
    {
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
                'addon_ids' => [],
                'removed' => [],
                'note' => null,
            ];
        }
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

    public function submitOrder(PosService $pos): void
    {
        $this->error = null;
        $this->validate([
            'customerName' => ['required', 'string', 'max:120'],
            'customerPhone' => ['nullable', 'string', 'max:20'],
            'specialNote' => ['nullable', 'string', 'max:500'],
        ]);

        if ($this->cart === []) {
            $this->error = 'Add at least one item before sending the order.';

            return;
        }

        try {
            $order = $pos->createOrder([
                'branch_id' => $this->table->branch_id,
                'channel' => 'dine_in',
                'fulfillment' => 'dine_in',
                'table_id' => $this->table->id,
                'customer_name' => $this->customerName,
                'customer_phone' => $this->customerPhone !== '' ? $this->customerPhone : null,
                'special_note' => $this->specialNote !== '' ? $this->specialNote : null,
                'lines' => array_values(array_map(fn (array $line): array => [
                    'item_id' => $line['item_id'],
                    'variant_id' => $line['variant_id'],
                    'qty' => $line['qty'],
                    'addon_ids' => $line['addon_ids'],
                    'removed' => $line['removed'],
                    'note' => $line['note'],
                ], $this->cart)),
            ]);
            $this->submittedOrderNumber = $order->order_number;
            $this->cart = [];
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
