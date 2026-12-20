<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TableFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'number' => 'T-'.fake()->unique()->numberBetween(1, 40),
            'seats' => fake()->randomElement([2, 4, 6, 8]),
            'qr_token' => Str::random(48),
            'is_active' => true,
        ];
    }
}
