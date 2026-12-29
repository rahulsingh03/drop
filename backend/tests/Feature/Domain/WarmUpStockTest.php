<?php

use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use App\Domain\Drops\WarmUpOutcome;
use Illuminate\Support\Facades\Redis;
use App\Domain\Drops\Actions\WarmUpStock;

beforeEach(fn() => Redis::flushDB());

it("warms a scheduled drop", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled]);
    $stock = (string) ($drop->total_stock - $drop->allocated);

    expect(app(WarmUpStock::class)($drop))->toBe(WarmUpOutcome::Warmed)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe($stock)
        ->and(Redis::ttl("drop:{{$drop->id}}:stock"))->toBe(-1);
});

it("never overwrites existing stock", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled]);
    $stock = (string) ($drop->total_stock - $drop->allocated);
    app(WarmUpStock::class)($drop);

    expect(app(WarmUpStock::class)($drop))->toBe(WarmUpOutcome::AlreadyWarm)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe($stock)
        ->and(Redis::ttl("drop:{{$drop->id}}:stock"))->toBe(-1);
});

it("refuses a live drop", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Live]);
    
    expect(fn () => app(WarmUpStock::class)($drop))->toThrow(\DomainException::class)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBeNull();
});

it("command exits 0 for a scheduled drop", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled]);
    $stock = (string) ($drop->total_stock - $drop->allocated);

    expect($this->artisan("drop:warm-up", ['drop' => $drop->id]))->assertExitCode(0);

    expect(Redis::get("drop:{{$drop->id}}:stock"))->toBe($stock)
        ->and(Redis::ttl("drop:{{$drop->id}}:stock"))->toBe(-1);
});


it("command exits 1 for a live drop", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Live]);

    expect($this->artisan("drop:warm-up", ['drop' => $drop->id]))->assertExitCode(1)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBeNull();

});