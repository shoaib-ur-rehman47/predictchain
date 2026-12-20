<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Burgers', 'Smash patties, toasted brioche, house sauces.', 1],
            ['Fried Chicken', 'Crispy, juicy, brined overnight.', 2],
            ['Pizza', 'Hand-stretched, stone-baked, generous cheese.', 3],
            ['Wraps & Shawarma', 'Char-grilled, wrapped fresh to order.', 4],
            ['Fries & Sides', 'The supporting cast that steals the show.', 5],
            ['Drinks & Desserts', 'Cold drinks, shakes, and something sweet.', 6],
        ];
        foreach ($categories as [$name, $description, $order]) {
            Category::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'description' => $description, 'sort_order' => $order, 'is_active' => true],
            );
        }
    }
}
