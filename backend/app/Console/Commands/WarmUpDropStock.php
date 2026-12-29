<?php

namespace App\Console\Commands;

use App\Domain\Drops\Drop;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use App\Domain\Drops\Actions\WarmUpStock;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;

#[Signature('drop:warm-up {drop}')]
#[Description('Warms up drop stocks to corresponding cache key')]
class WarmUpDropStock extends Command
{
    public function handle()
    {
        try{
            $drop = Drop::findOrFail($this->argument('drop'));
            $result = app(WarmUpStock::class)($drop);
            $units = Redis::get("drop:{{$drop->id}}:stock");

            $this->info("{$result->value} up drop {$drop->id} with {$units} units");

            return self::SUCCESS;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->error('Drop not found');
            return self::FAILURE;
        } catch (\DomainException $e){
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}