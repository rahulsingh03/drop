<?php

namespace App\Console\Commands;

use App\Domain\Drops\Drop;
use Illuminate\Console\Command;
use App\Domain\Drops\DropStatus;
use Illuminate\Support\Facades\Redis;
use App\Domain\Drops\Actions\WarmUpStock;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;

#[Signature('drop:warm-up {drop?}')]
#[Description('Warms up drop stocks to corresponding cache key')]
class WarmUpDropStock extends Command
{
    public function handle()
    {
        try{
            $assignedDrop = $this->argument('drop');

            if(isset($assignedDrop)){
                $drops = collect([Drop::findOrFail($this->argument('drop'))]);
            } else {
                $drops = Drop::where('status', DropStatus::Scheduled)
                    ->whereBetween('starts_at',[now(), now()->addMinutes(10)])
                    ->get();
            }

            foreach($drops as $drop) {
                $result = app(WarmUpStock::class)($drop);
                $units = Redis::get("drop:{{$drop->id}}:stock");

                $this->info("{$result->value} drop {$drop->id}: {$units} units");
            }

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