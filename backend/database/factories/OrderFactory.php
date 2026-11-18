<?php

namespace Database\Factories;

use App\Domain\Orders\Order;
use App\Domain\Orders\OrderStatus;
use App\Domain\Reservations\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory(),
            'drop_id' => fn (array $attributes) => Reservation::find($attributes['reservation_id'])->drop_id,
            'user_id' => fn (array $attributes) => Reservation::find($attributes['reservation_id'])->user_id,
            'status' => OrderStatus::PendingPayment,
            'amount_cents' => 1000,
        ];
    }
}
