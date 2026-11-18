<?php

namespace Database\Factories;

use App\Models\User;
use App\Domain\Drops\Drop;
use App\Domain\Reservations\Reservation;
use App\Domain\Reservations\ReservationStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'drop_id' => Drop::factory(),
            'user_id' => User::factory(),
            'status' => ReservationStatus::Active,
            'expires_at' => now()->addMinutes(10),
        ];
    }
}
