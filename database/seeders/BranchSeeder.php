<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Models\OpeningHour;
use Illuminate\Database\Seeder;

class BranchSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::firstOrCreate(
            ['slug' => 'gulshan-main'],
            [
                'name' => 'PredictChain Gulshan Main',
                'phone' => '021-34980000',
                'address' => 'Main University Road, Gulshan-e-Iqbal, Karachi',
                'city' => 'Karachi',
                'latitude' => 24.9200,
                'longitude' => 67.0900,
                'is_active' => true,
                'tax_percent' => 16,
            ],
        );

        foreach (range(0, 6) as $day) {
            OpeningHour::firstOrCreate(
                ['branch_id' => $branch->id, 'day_of_week' => $day],
                ['opens_at' => '12:00:00', 'closes_at' => '02:00:00', 'is_closed' => false],
            );
        }

        DeliveryZone::firstOrCreate(
            ['branch_id' => $branch->id, 'name' => 'Gulshan & surroundings'],
            ['radius_km' => 8, 'fee_minor' => 15000, 'minimum_order_minor' => 50000],
        );
    }
}
