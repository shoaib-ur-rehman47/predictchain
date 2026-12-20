<?php

declare(strict_types=1);

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Models\Order;
use App\Services\PosService;
use Illuminate\View\View;
use Livewire\Component;

/** Customer lookup by phone number, with one-click reorder of their last order. */
final class CustomerLookup extends Component
{
    public string $phone = '';

    public ?Customer $customer = null;

    public ?string $notice = null;

    public ?string $error = null;

    public function render(): View
    {
        return view('livewire.sales.customer-lookup', [
            'orders' => $this->customer !== null
                ? $this->customer->orders()->with('items')->latest()->limit(5)->get()
                : collect(),
        ]);
    }

    public function search(): void
    {
        $this->error = null;
        $this->notice = null;
        $phone = Customer::normalizePhone($this->phone);
        if ($phone === '') {
            $this->error = 'Enter a phone number to look up.';

            return;
        }
        $this->customer = Customer::query()->byPhone($phone)->with('addresses')->first();
        if ($this->customer === null) {
            $this->error = 'No customer found for '.$phone.'.';
        }
    }

    public function reorder(int $orderId, PosService $pos): void
    {
        $this->error = null;
        $source = Order::query()->with(['items.addons'])->findOrFail($orderId);
        $this->authorize('view', $source);

        try {
            $new = $pos->reorder($source, [
                'channel' => 'phone',
                'fulfillment' => $source->fulfillment->value,
            ], auth()->user());
            $this->notice = 'Reordered as #'.$new->order_number.'.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
