<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use App\Infrastructure\Kafka\KafkaProducer;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;

#[Signature('outbox:relay {drop}')]
#[Description('This command act as a relay that reads Redis Outbox and send message to publish message to Kafka')]
class RelayOutbox extends Command
{
    private bool $running = true;

    private const PERMANENT_ERRORS = [RD_KAFKA_RESP_ERR_MSG_SIZE_TOO_LARGE, RD_KAFKA_RESP_ERR_INVALID_MSG, JSON_THROW_ON_ERROR];
 
    public function handle()
    {
        $stream = "drop:{{$this->argument('drop')}}:outbox";
        // => '0' reads from beginning of the stream
        // 'relay' => consumer group's name
        Redis::xgroup('CREATE', $stream, 'relay', '0', true);
    
        $this->trap([SIGTERM,SIGINT], function () {
            $this->running = false;
        });

        $readFrom = '0';  // '0' or any specific ID means entries already delivered to relay's consumer but not yet ACKed.
        $topic    = config('kafka.topics.orders_reserved');
        $producer = app(KafkaProducer::class);

        while ($this->running) {
            $batch = Redis::xreadgroup('relay', 'relay-1', [$stream => $readFrom], 100, 1000);

            if($batch === false){
                $error = Redis::client()->getLastError();
                Redis::client()->clearLastError();

                if(str_starts_with((string) $error, 'NOGROUP')){
                    $this->warn('Consumer group missing, recreating it');
                    Redis::xgroup('CREATE', $stream, 'relay', '0', true);
                    continue;
                }

                throw new \RuntimeException("XREADGROUP failed: {$error}");   //anything else: crash loudly
            }

            $entries = $batch ? reset($batch) : [];

            if( !$entries ) {
                $readFrom = '>'; // '>' reads undelivered messages
                continue;
            }
            
            $published    = [];
            $deadLettered = [];

            // Process entries
            foreach ($entries as $id => $fields) {
                try{
                    if( !array_key_exists('reservation_id', $fields) ) {
                        $this->deadLetter($stream, $id, $fields, 'Missing reservation id');
                        $deadLettered[] = $id;
                        continue;
                    }

                    $producer->publish($topic, $fields['reservation_id'], $fields);
                    $published[] = $id;
                } 
                catch (\Throwable $th){
                    if(in_array($th->getCode(), self::PERMANENT_ERRORS, true)){
                        $this->deadLetter($stream, $id, $fields, $th->getMessage());
                        $deadLettered[] = $id;
                        continue;
                    }
                    $this->error("Publish failed for {$id}: {$th->getMessage()}");
                    break;                            
                }
            }

            // Acknowledge the message
            if($published){
                Redis::xack($stream, 'relay', $published);            
            }

            if(count($published) + count($deadLettered) < count($entries)){
                $readFrom = '0';                        //retry with un-acked entries next round
                sleep(1);
            }
        }

        $this->info("Relay stopped cleanly");
    }

    private function deadLetter(string $stream, string $id, array $fields, string $reason): void{

        $key = "drop:{{$this->argument('drop')}}:outbox:dlq";
        Redis::xadd($key, '*', [...$fields, 'outbox_id' => $id, 'reason' => $reason, 'failed_at' => (string) time() ]);
        Redis::xack($stream, 'relay', [$id]);
        $this->warn("Dead-lettered {$id}: {$reason}");
    }
}
