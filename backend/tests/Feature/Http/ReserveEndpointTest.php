<?php

use App\Models\User;
use App\Domain\Drops\Drop;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Redis;

beforeEach(fn () => Redis::flushdb());

it('returns 201 with a reservation id', function (){
    $drop = Drop::factory()->create(['total_stock' => 20]);
    $user = User::factory()->create();

    Redis::set("drop:{{$drop->id}}:stock", 10);

    $response = $this->actingAs($user)
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson("/drops/{$drop->id}/reserve");

    $response->assertStatus(201)
        ->assertJsonStructure([
            'reservation_id'
        ]);
});

it('returns 409 sold_out when stock is 0', function (){
    $drop = Drop::factory()->create(['total_stock' => 0]);

    $user = User::factory()->create();

    Redis::set("drop:{{$drop->id}}:stock", 0);

    $response = $this->actingAs($user)
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson("/drops/{$drop->id}/reserve");

    $response->assertStatus(409)
        ->assertJson([
            'reason' => 'sold_out'
        ]);
});

it('rejects guests with 401', function (){
    $drop = Drop::factory()->create(['total_stock' => 10]);

    $response = $this
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson("/drops/{$drop->id}/reserve");

    $response->assertStatus(401);
});