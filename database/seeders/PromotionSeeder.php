<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Promotion;
use Illuminate\Database\Seeder;

class PromotionSeeder extends Seeder
{
    public function run(): void
    {
        Promotion::firstOrCreate(['code' => 'WELCOME10'], [
            'name' => 'Welcome 10% off', 'type' => 'percent', 'value_minor' => 10,
            'max_discount_minor' => 30000, 'minimum_order_minor' => 50000,
            'usage_limit' => 500, 'per_customer_limit' => 1,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3), 'is_active' => true,
        ]);
        Promotion::firstOrCreate(['code' => 'FREEDEL'], [
            'name' => 'Free delivery', 'type' => 'free_delivery', 'value_minor' => 0,
            'minimum_order_minor' => 150000,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3), 'is_active' => true,
        ]);
        Promotion::firstOrCreate(['code' => 'FLAT200'], [
            'name' => 'Flat Rs 200 off', 'type' => 'fixed', 'value_minor' => 20000,
            'minimum_order_minor' => 100000,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'is_active' => true,
        ]);
    }
}
