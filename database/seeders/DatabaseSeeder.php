<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BranchSeeder::class,
            UserSeeder::class,
            CategorySeeder::class,
            ItemSeeder::class,
            TableSeeder::class,
            PromotionSeeder::class,
            OrderSeeder::class,
        ]);
    }
}
