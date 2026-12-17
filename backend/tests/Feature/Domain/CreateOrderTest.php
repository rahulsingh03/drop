<?php

use Carbon\Carbon;
use App\Models\User;
use App\Domain\Drops\Drop;
use Illuminate\Support\Str;
use App\Domain\Orders\Order;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\OrderOutcome;
use App\Domain\Reservations\Reservation;
use App\Domain\Orders\Actions\CreateOrder;
use App\Domain\Reservations\ReservationStatus;

it('create everything once', function (){
    $drop = Drop::factory()->create();
    $user = User::factory()->create();
    $reservationId = Str::uuid7();
    $reservationTimestamp = now()->addMinute()->timestamp;

    $result = app(CreateOrder::class)([
        'drop_id' => (string) $drop->id,
        'user_id' => (string) $user->id,
        'reservation_id' => (string) $reservationId,
        'expires_at' => (string) $reservationTimestamp
    ]);

    $this->assertDatabaseHas('reservations', [
        'id' => (string) $reservationId,
        'user_id' => (string) $user->id,
        'drop_id' => (string) $drop->id,
        'status' => ReservationStatus::Active,
        'expires_at' => Carbon::createFromTimestamp($reservationTimestamp) 
    ]);

    $this->assertDatabaseHas('orders', [
        'user_id' => (string) $user->id,
        'reservation_id' => (string) $reservationId,
        'amount_cents' => (string) $drop->price_cents,
        'status' => OrderStatus::PendingPayment      
    ]);

    expect($drop->refresh()->allocated)->toBe(1)
        ->and($result)->toBe(OrderOutcome::Created);
});

it('the same event twice', function (){
    $drop = Drop::factory()->create();
    $user = User::factory()->create();

    $reservationId = Str::uuid7();
    $reservationTimestamp = now()->addMinute()->timestamp;

    app(CreateOrder::class)([
        'drop_id' => (string) $drop->id,
        'user_id' => (string) $user->id,
        'reservation_id' => (string) $reservationId,
        'expires_at' => (string) $reservationTimestamp
    ]);

    $event2 = app(CreateOrder::class)([
        'drop_id' => (string) $drop->id,
        'user_id' => (string) $user->id,
        'reservation_id' => (string) $reservationId,
        'expires_at' => (string) $reservationTimestamp
    ]);

    expect($event2)->toBe(OrderOutcome::Duplicate)
        ->and(Order::count())->toBe(1)
        ->and(Reservation::count())->toBe(1)
        ->and($drop->refresh()->allocated)->toBe(1);
});

it('drop already full', function (){
    $drop = Drop::factory()->create(['total_stock' => 5, 'allocated' => 5]);
    $user = User::factory()->create();

    $reservationId = Str::uuid7();
    $reservationTimestamp = now()->addMinute()->timestamp;

    $event = app(CreateOrder::class)([
        'drop_id' => (string) $drop->id,
        'user_id' => (string) $user->id,
        'reservation_id' => (string) $reservationId,
        'expires_at' => (string) $reservationTimestamp
    ]);

    expect($event)->toBe(OrderOutcome::OversellPrevented)
        ->and($drop->refresh()->allocated)->toBe(5)
        ->and(Order::where('reservation_id', $reservationId)->get())->toBeEmpty()
        ->and(Reservation::find($reservationId))->toBenull();
});

it('missing drop', function (){
    $user = User::factory()->create();

    $reservationId = Str::uuid7();
    $reservationTimestamp = now()->addMinute()->timestamp;

    expect(function () use ($reservationId, $reservationTimestamp, $user){
        app(CreateOrder::class)([
                'drop_id' => (string) 9991,
                'user_id' => (string) $user->id,
                'reservation_id' => (string) $reservationId,
                'expires_at' => (string) $reservationTimestamp
        ]);
    })->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
});