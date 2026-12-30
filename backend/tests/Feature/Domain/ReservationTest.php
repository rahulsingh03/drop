<?php

use App\Models\User;
use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use Illuminate\Support\Facades\Redis;
use App\Domain\Reservations\ReserveOutcome;
use App\Domain\Reservations\Actions\Reservations;

beforeEach(fn () => Redis::flushdb());

it('reserves one unit', function () {
    $drop = Drop::factory()->create(['total_stock' => 10]);
    $user = User::factory()->create();
    
    Redis::set("drop:{{$drop->id}}:stock", 20);

    $reservations = new Reservations();
    [$outcome, $reservationId] = $reservations($drop, $user->id);
    
    $key = fn (string $s) => "drop:{{$drop->id}}:{$s}";
    $resv = Redis::hgetall($key("resv:{$reservationId}"));

    expect(Redis::get($key('stock')))->toBe('19')
        ->and($outcome)->toBe(ReserveOutcome::Reserved)
        ->and($resv['status'])->toBe('active')
        ->and($resv['user_id'])->toBe((string) $user->id)
        ->and((int) Redis::zscore($key('expiries'), $reservationId))->toBe((int) $resv['expires_at'])
        ->and(Redis::xlen($key('outbox')))->toBe(1);
});

it('returns SoldOut when stock is 0 and writes nothing', function () {
    $drop = Drop::factory()->create(['total_stock' => 10]);
    $user = User::factory()->create();
    
    Redis::set("drop:{{$drop->id}}:stock", 0);

    $reservations = new Reservations();
    [$outcome, $reservationId] = $reservations($drop, $user->id);

    $key = fn (string $s) => "drop:{{$drop->id}}:{$s}";

    expect(Redis::get($key('stock')))->toBe('0')
        ->and($outcome)->toBe(ReserveOutcome::SoldOut)
        ->and(Redis::xlen($key('outbox')))->toBe(0)
        ->and(Redis::hExists($key("buyers"), $user->id))->toBe(false);
});

it('returns LimitReached on the second call for the same user', function (){
    $drop = Drop::factory()->create(['total_stock' => 20, 'starts_at' => now()->subMinutes(5), 'ends_at' => now()->addDay()]);
    $user = User::factory()->create();
    
    Redis::set("drop:{{$drop->id}}:stock", 20);

    $reservations = new Reservations();
    [$firstOutcome] = $reservations($drop, $user->id);
    [$secondOutcome] = $reservations($drop, $user->id);

    $key = fn (string $s) => "drop:{{$drop->id}}:{$s}"; 
    
    expect($firstOutcome)->toBe(ReserveOutcome::Reserved);
    expect($secondOutcome)->toBe(ReserveOutcome::LimitReached);
    expect(Redis::get("drop:{{$drop->id}}:stock"))->toBe('19')
        ->and(Redis::xlen($key('outbox')))->toBe(1);

}); // stock dropped by 1, not 2

it('fails closed when the stock key is missing', function (){
    $drop = Drop::factory()->create(['total_stock' => 10]);
    $user = User::factory()->create();

    $reservations = new Reservations();
    [$firstOutcome, $reservationId] = $reservations($drop, $user->id);
    
    expect($firstOutcome)->toBe(ReserveOutcome::NotOpen)
        ->and(Redis::xlen("drop:{{$drop->id}}:outbox"))->toBe(0);
});

it('reserve before starts_at', function () {
    $drop = Drop::factory()->create(['total_stock' => 10, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(3)]);
    $user = User::factory()->create();
    
    Redis::set("drop:{{$drop->id}}:stock", 20);

    $reservations = new Reservations();
    [$outcome, $reservationId] = $reservations($drop, $user->id);
    
    $key = fn (string $s) => "drop:{{$drop->id}}:{$s}";

    expect(Redis::get($key('stock')))->toBe('20')
        ->and($outcome)->toBe(ReserveOutcome::NotOpen);
});

it('reserve after ends_at', function () {
    $drop = Drop::factory()->create(['total_stock' => 10, 'status' => DropStatus::Scheduled, 'starts_at' => now()->subMinutes(3), 'ends_at' => now()->subMinute()]);
    $user = User::factory()->create();
    
    Redis::set("drop:{{$drop->id}}:stock", 20);

    $reservations = new Reservations();
    [$outcome, $reservationId] = $reservations($drop, $user->id);
    
    $key = fn (string $s) => "drop:{{$drop->id}}:{$s}";

    expect(Redis::get($key('stock')))->toBe('20')
        ->and($outcome)->toBe(ReserveOutcome::NotOpen);
});

it('reserves on a live drop with no ends_at', function () {
    $drop = Drop::factory()->create(['total_stock' => 10, 'starts_at' => now()->subMinute(), 'ends_at' => null]);
    $user = User::factory()->create();

    Redis::set("drop:{{$drop->id}}:stock", 10);

    [$outcome] = (new Reservations())($drop, $user->id);

    expect($outcome)->toBe(ReserveOutcome::Reserved)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe('9');
});
