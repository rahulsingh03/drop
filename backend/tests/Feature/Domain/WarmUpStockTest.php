<?php

use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use App\Domain\Drops\WarmUpOutcome;
use Illuminate\Support\Facades\Redis;
use App\Domain\Drops\Actions\WarmUpStock;

beforeEach(fn() => Redis::flushDB());

it("warms a scheduled drop", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(5)]);
    $stock = (string) ($drop->total_stock - $drop->allocated);

    expect(app(WarmUpStock::class)($drop))->toBe(WarmUpOutcome::Warmed)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe($stock)
        ->and(Redis::ttl("drop:{{$drop->id}}:stock"))->toBe(-1);
});

it("never overwrites existing stock", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(5)]);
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
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(5)]);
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

it("warms a scheduled drop with past due starts_at ", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled, 'starts_at' => now()]);

    expect(fn () => app(WarmUpStock::class)($drop))->toThrow(\DomainException::class)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBeNull();
});

it("warm up refuses Drop's 'Draft' status ", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Draft, 'starts_at' => now()->addMinutes(2)]);

    expect(fn () => app(WarmUpStock::class)($drop))->toThrow(\DomainException::class)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBeNull();
});

it("warmup multiple drops", function (){
    $drop = Drop::factory()->create(['total_stock' => 50, 'allocated' => 3, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(5)]);
    $drop2 = Drop::factory()->create(['total_stock' => 20, 'allocated' => 5, 'status' => DropStatus::Scheduled, 'starts_at' => now()->addMinutes(30)]);
    $drop3 = Drop::factory()->create(['total_stock' => 30, 'allocated' => 23, 'status' => DropStatus::Draft, 'starts_at' => now()->addMinutes(5)]);

    $stock = (string) ($drop->total_stock - $drop->allocated);

    expect($this->artisan("drop:warm-up"))->assertExitCode(0);

    expect(Redis::get("drop:{{$drop->id}}:stock"))->toBe($stock)
        ->and(Redis::get("drop:{{$drop2->id}}:stock"))->toBeNull()
        ->and(Redis::get("drop:{{$drop3->id}}:stock"))->toBeNull();
});

it("command exits 1 for a missing drop", function (){
    $this->artisan("drop:warm-up", ['drop' => 999999])->assertExitCode(1);
});
