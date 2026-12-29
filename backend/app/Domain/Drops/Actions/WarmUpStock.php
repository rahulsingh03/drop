<?php

namespace App\Domain\Drops\Actions;

use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use App\Domain\Drops\WarmUpOutcome;
use Illuminate\Support\Facades\Redis;

final class WarmUpStock {

    public function __invoke(Drop $drop): WarmUpOutcome{
        if (in_array($drop->status, [DropStatus::Ended, DropStatus::Live], true)) {
            throw new \DomainException("Drop {$drop->id} is {$drop->status->value}; refusing to warm up");
        }

        $stock = (string)($drop->total_stock - $drop->allocated);

        $set = Redis::setnx("drop:{{$drop->id}}:stock", $stock);

        return $set ? WarmUpOutcome::Warmed : WarmUpOutcome::AlreadyWarm;
    }
}