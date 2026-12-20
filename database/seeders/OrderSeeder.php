<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::where('slug', 'gulshan-main')->first();
        if (! $branch) {
            return;
        }
        $sales = User::where('role', 'sales')->first();
        $items = Item::available()->inRandomOrder()->take(12)->get();
        if ($items->isEmpty()) {
            return;
        }

        $statuses = [OrderStatus::Delivered, OrderStatus::Delivered, OrderStatus::Delivered, OrderStatus::Cancelled, OrderStatus::Received, OrderStatus::Preparing];
        foreach (range(1, 12) as $i) {
            $customer = Customer::factory()->create();
            $picked = $items->random(random_int(1, 3));
            $subtotal = 0;
            $lines = [];
            foreach ($picked as $item) {
                $qty = random_int(1, 2);
                $lines[] = ['item' => $item, 'qty' => $qty, 'line' => $item->base_price_minor * $qty];
                $subtotal += $item->base_price_minor * $qty;
            }
            $tax = (int) round($subtotal * 0.16);
            $channel = fake()->randomElement([OrderChannel::Online, OrderChannel::Online, OrderChannel::Counter, OrderChannel::Phone]);
            $status = $statuses[array_rand($statuses)];
            $order = Order::create([
                'order_number' => 'FB-'.now()->format('Ymd').'-S'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'channel' => $channel,
                'fulfillment' => $channel === OrderChannel::Online ? FulfillmentType::Delivery : FulfillmentType::Pickup,
                'status' => $status,
                'branch_id' => $branch->id,
                'customer_id' => $customer->id,
                'salesperson_id' => $sales?->id,
                'customer_name' => $customer->name,
                'customer_phone' => $customer->phone,
                'subtotal_minor' => $subtotal,
                'tax_minor' => $tax,
                'delivery_fee_minor' => 15000,
                'total_minor' => $subtotal + $tax + 15000,
                'created_at' => now()->subDays(random_int(0, 6))->subHours(random_int(1, 10)),
            ]);
            foreach ($lines as $line) {
                OrderItem::create([
                    'order_id' => $order->id, 'item_id' => $line['item']->id,
                    'name' => $line['item']->name, 'unit_price_minor' => $line['item']->base_price_minor,
                    'quantity' => $line['qty'], 'line_total_minor' => $line['line'],
                ]);
            }
            Payment::create([
                'order_id' => $order->id,
                'method' => $channel === OrderChannel::Online ? PaymentMethod::CashOnDelivery : PaymentMethod::Cash,
                'gateway' => 'cod',
                'status' => $status === OrderStatus::Cancelled ? PaymentStatus::Failed : PaymentStatus::Paid,
                'amount_minor' => $order->total_minor,
            ]);
            OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => null, 'to_status' => OrderStatus::Received->value, 'note' => 'Seeded sample order']);
            if ($status !== OrderStatus::Received) {
                OrderStatusHistory::create(['order_id' => $order->id, 'from_status' => OrderStatus::Received->value, 'to_status' => $status->value]);
            }
        }
    }
}
