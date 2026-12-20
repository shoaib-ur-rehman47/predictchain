<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ItemFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'category_id' => Category::factory(),
            'name' => Str::title($name),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 9999),
            'description' => fake()->sentence(),
            'base_price_minor' => fake()->numberBetween(20000, 120000),
            'cost_price_minor' => fake()->numberBetween(10000, 60000),
            'is_available' => true,
            'prep_time_minutes' => fake()->numberBetween(8, 25),
            'sort_order' => 0,
        ];
    }
}
