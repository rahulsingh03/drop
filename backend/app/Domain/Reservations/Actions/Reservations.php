<?php

namespace App\Domain\Reservations\Actions;

use App\Domain\Drops\Drop;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Redis;
use App\Domain\Reservations\ReserveOutcome;

final class Reservations{
    private const GRACE_SECONDS = 600;

    public function __invoke(Drop $drop, int $userId): array{
        $reservationId = (string) Str::uuid7();
        $tag = "drop:{{$drop->id}}";

        $code = Redis::eval(
            file_get_contents(base_path('resources/lua/reserve.lua')),
            5,
            "{$tag}:stock", "{$tag}:buyers", "{$tag}:resv:{$reservationId}", "{$tag}:expiries", "{$tag}:outbox",
            $userId,
            $drop->per_user_limit,
            $reservationId,
            $drop->reservation_ttl_seconds,
            self::GRACE_SECONDS,
            $drop->id
            
        );

        if( !is_int($code) ){
            throw new \RuntimeException('Redis Lua failed: ' . Redis::client()->getLastError());
        }

        $outcome = ReserveOutcome::from($code);

        return [$outcome, $outcome === ReserveOutcome::Reserved ? $reservationId : null];
    }
}