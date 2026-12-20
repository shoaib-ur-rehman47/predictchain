<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '03'.fake()->unique()->numerify('#########'),
            'email' => fake()->unique()->safeEmail(),
            'is_blocked' => false,
        ];
    }
}
