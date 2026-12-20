<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\FulfillmentType;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

class OrderFactory extends Factory
{
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(30000, 250000);
        $tax = (int) round($subtotal * 0.16);

        return [
            'order_number' => 'FB-'.now()->format('Ymd').'-'.fake()->unique()->numberBetween(1000, 9999),
            'channel' => OrderChannel::Online,
            'fulfillment' => FulfillmentType::Delivery,
            'status' => OrderStatus::Received,
            'branch_id' => Branch::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => '03'.fake()->numerify('#########'),
            'subtotal_minor' => $subtotal,
            'tax_minor' => $tax,
            'delivery_fee_minor' => 15000,
            'total_minor' => $subtotal + $tax + 15000,
        ];
    }
}
