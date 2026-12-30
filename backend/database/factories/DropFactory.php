<?php

namespace Database\Factories;

use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Drop>
 */
class DropFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->words(3, true),
            'slug' => $this->faker->unique()->slug(),
            'price_cents' => $this->faker->numberBetween(1000, 50000),
            'total_stock' => 500,
            'status' => DropStatus::Live,
            'starts_at' => now(),
            'ends_at' => now()->addDays(2),
            'per_user_limit' => 1,
            'reservation_ttl_seconds' => 300,
        ];
    }
}
