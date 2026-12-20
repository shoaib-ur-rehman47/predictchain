<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class BranchFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->streetName().' Branch';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(1, 999),
            'phone' => '021-'.fake()->numerify('#######'),
            'address' => fake()->streetAddress(),
            'city' => 'Karachi',
            'latitude' => fake()->latitude(24.80, 24.95),
            'longitude' => fake()->longitude(67.00, 67.15),
            'is_active' => true,
            'tax_percent' => 16,
        ];
    }
}
