<?php

declare(strict_types=1);

namespace App\Livewire\Sales;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Item;
use App\Services\PosService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Phone order entry: creates an order with channel = "phone". The
 * customer is found (or created) by phone number; prices are computed
 * server-side by PosService from the database, never from the form.
 */
final class PhoneOrderEntry extends Component
{
    public string $customerName = '';

    public string $customerPhone = '';

    public string $fulfillment = 'delivery';

    public string $deliveryAddress = '';

    public string $specialNote = '';

    public string $search = '';

    public ?int $categoryId = null;

    /** @var array<string, array{item_id:int, variant_id:?int, name:string, unit_price_minor:int, qty:int, addon_ids:array, removed:array, note:?string}> */
    public array $cart = [];

    public ?string $submittedOrderNumber = null;

    public ?string $error = null;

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

        return view('livewire.sales.phone-order-entry', [
            'categories' => Category::query()->active()->get(),
            'items' => $items,
            'cartSubtotalMinor' => array_sum(array_map(
                static fn (array $line): int => $line['unit_price_minor'] * $line['qty'],
                $this->cart,
            )),
        ]);
    }

    public function lookupCustomer(): void
    {
        $phone = Customer::normalizePhone($this->customerPhone);
        $customer = Customer::query()->byPhone($phone)->first();
        if ($customer !== null) {
            $this->customerName = $customer->name;
            $address = $customer->defaultAddress();
            if ($address !== null) {
                $this->deliveryAddress = $address->address_line;
            }
        }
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

    public function submit(PosService $pos): void
    {
        $this->error = null;
        $this->validate([
            'customerName' => ['required', 'string', 'max:120'],
            'customerPhone' => ['required', 'string', 'max:20'],
            'fulfillment' => ['required', 'in:pickup,delivery'],
            'deliveryAddress' => ['nullable', 'string', 'max:500'],
            'specialNote' => ['nullable', 'string', 'max:500'],
        ]);
        if ($this->cart === []) {
            $this->error = 'Add at least one item.';

            return;
        }

        try {
            $customer = $pos->findOrCreateCustomerByPhone($this->customerPhone, $this->customerName);
            $order = $pos->createOrder([
                'branch_id' => (int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1)),
                'channel' => 'phone',
                'fulfillment' => $this->fulfillment,
                'customer_id' => $customer->id,
                'customer_name' => $this->customerName,
                'customer_phone' => $this->customerPhone,
                'delivery_address' => $this->deliveryAddress !== '' ? $this->deliveryAddress : null,
                'special_note' => $this->specialNote !== '' ? $this->specialNote : null,
                'lines' => array_values(array_map(fn (array $line): array => [
                    'item_id' => $line['item_id'],
                    'variant_id' => $line['variant_id'],
                    'qty' => $line['qty'],
                    'addon_ids' => $line['addon_ids'],
                    'removed' => $line['removed'],
                    'note' => $line['note'],
                ], $this->cart)),
            ], auth()->user());
            $this->submittedOrderNumber = $order->order_number;
            $this->cart = [];
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
