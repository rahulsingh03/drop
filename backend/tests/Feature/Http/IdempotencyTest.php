<?php

use App\Models\User;
use App\Domain\Drops\Drop;
use Illuminate\Support\Facades\Redis;

beforeEach(fn () => Redis::flushdb());

it('requires the header', function (){
    $user = User::factory()->create();
    $drop = Drop::factory()->create();
    
    $response = $this->actingAs($user)->postJson("/drops/{$drop->id}/reserve");
    
    $response->assertStatus(400);
});

it('replays the same reservation for a repeated key', function (){
    $user = User::factory()->create();
    $drop = Drop::factory()->create();

    $idemKey = (string) Str::uuid();

    Redis::set("drop:{{$drop->id}}:stock", 10);

    $response = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");
    
    $response1 = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");
    
    expect($response->getStatusCode())->toBe(201)
        ->and($response['reservation_id'])->toBe($response1['reservation_id'])
        ->and($response1->headers->get('Idempotent-replayed'))->toBe('true')
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe('9');

});

it('replays a 409 sold_out as 409, not 201', function (){
    $user  = User::factory()->create();
    $drop  = Drop::factory()->create();

    $idemKey = (string) Str::uuid();

    Redis::set("drop:{{$drop->id}}:stock", 0);

    $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");
    
    $response1 = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");

    expect($response1->getStatusCode())->toBe(409)
        ->and($response1['reason'])->toBe('sold_out');
    
});

it('rejects the same key for a different drop', function (){
    $user  = User::factory()->create();
    $drop  = Drop::factory()->create();
    $drop2 = Drop::factory()->create();

    $idemKey = (string) Str::uuid();

    Redis::set("drop:{{$drop->id}}:stock", 0);

    $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");
    
    $response1 = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop2->id}/reserve");

    expect($response1->getStatusCode())->toBe(422);
});

it('returns in_progress while the key is pending', function (){
    $user  = User::factory()->create();
    $drop  = Drop::factory()->create();

    $idemKey = (string) Str::uuid();

    Redis::set("drop:{{$drop->id}}:stock", 10);
    
    $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");

    $redisKey = "idem:{$user->id}:{$idemKey}";
    $stored = json_decode(Redis::get($redisKey));

    Redis::set($redisKey, json_encode([
        'status' => 'pending',
        'body' => $stored->body,
        'hash' => $stored->hash
    ]), 'EX', 86400);
    
    $response = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey)
        ->postJson("/drops/{$drop->id}/reserve");
        
    expect($response['reason'])->toBe('still_pending')
        ->and($response->getStatusCode())->toBe(409)
        ->and(Redis::get("drop:{{$drop->id}}:stock"))->toBe('9');
});

it('treats different keys as different requests', function (){
    $user = User::factory()->create();
    $drop = Drop::factory()->create();

    $idemKey1 = (string) Str::uuid();
    $idemKey2 = uniqid("idem_drop_", true);

    Redis::set("drop:{{$drop->id}}:stock", 10);

    $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey1)
        ->postJson("/drops/{$drop->id}/reserve");
    
    $response1 = $this->actingAs($user)
        ->withHeader('Idempotency-Key', $idemKey2)
        ->postJson("/drops/{$drop->id}/reserve");
    
    expect($response1->getStatusCode())->toBe(409)
        ->and($response1['reason'])->toBe('limit_reached');
});