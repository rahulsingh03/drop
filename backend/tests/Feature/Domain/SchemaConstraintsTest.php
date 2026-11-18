<?php

use App\Models\User;
use App\Domain\Drops\Drop;
use App\Domain\Orders\Order;
use App\Models\IdempotencyKey;
use App\Domain\Payments\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

it('rejects a second order for the same reservation', function (){
    $order = Order::factory()->create();

    expect(fn () => Order::factory()->create([
        'reservation_id' => $order->reservation_id,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('prevent overselling at database level', function (){
    $drop = Drop::factory()->create(['total_stock' => 1]);

    $first  = DB::table('drops')->where('id', $drop->id)->whereColumn('allocated', '<', 'total_stock')->increment('allocated');
    $second = DB::table('drops')->where('id', $drop->id)->whereColumn('allocated', '<', 'total_stock')->increment('allocated');

    expect($first)->toBe(1)
        ->and($second)->toBe(0)
        ->and($drop->fresh()->allocated)->toBe(1);
    
});

it('prevents duplicate idempotency keys', function (){
    $key = 'test-key';
    $insert = fn (User $user, string $key) => IdempotencyKey::insert(['key' => $key, 'user_id' => $user->id, 'request_hash' => str_repeat('a',64), 'expires_at' => now()->addHours(1)]);

    $user = User::factory()->create();
    $insert($user, $key);
    
    expect(fn () => $insert($user, $key))->toThrow(UniqueConstraintViolationException::class);
});

it('allows the same idempotency key for different users', function () {
    [$alice, $bob] = User::factory()->count(2)->create();
    $key = 'test-key';
    $insert = fn (User $user, string $key) => IdempotencyKey::insert(['key' => $key, 'user_id' => $user->id, 'request_hash' => str_repeat('a',64), 'expires_at' => now()->addHours(1)]);
    
    $insert($alice, $key); //pass
    expect(fn () => $insert($bob, $key))->not->toThrow(UniqueConstraintViolationException::class);
});

it('reject the same payment twice', function () {
    $order = Order::factory()->create();
    $pay = fn (int $attempt) => Payment::create([
        'order_id' => $order->id,
        'attempt' => $attempt
    ]);
    $pay(1);
    expect(fn () => $pay(1))->toThrow(UniqueConstraintViolationException::class);
});

it('blocks deleting a drop that has reservations', function (){
    $drop = Drop::factory()->create();
    $drop->reservations()->create(['user_id' => User::factory()->create()->id, 'expires_at'=> now()->addMinutes(10)]);

    expect(fn () => $drop->delete())->toThrow(QueryException::class);
});