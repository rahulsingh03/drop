<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Domain\Drops\Drop;
use App\Domain\Drops\DropStatus;
use Illuminate\Support\Facades\Redis;
use App\Infrastructure\Kafka\KafkaProducer;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;
use App\Infrastructure\Kafka\KafkaPublishException;

#[Signature('outbox:relay')]
#[Description('This command act as a relay that reads Redis Outbox and send message to publish message to Kafka')]
class RelayOutbox extends Command
{
    private bool $running = true;
    private KafkaProducer $producer;

    public function handle()
    {
    
        $this->trap([SIGTERM,SIGINT], function () {
            $this->running = false;
        });

        $refreshAt      = 0;
        $refreshTime    = 30; //s
        $streams        = [];
        $topic          = config('kafka.topics.orders_reserved');

        $this->producer = app(KafkaProducer::class);

        while ($this->running) {
            if(time() > $refreshAt){
                $streams = $this->refreshStreams($streams);
                $refreshAt = time() + $refreshTime;
            }

            if(!$streams) { sleep(1); continue; } //nothing open: XREADGROUP needs >=1 stream

            $batch = Redis::xreadgroup('relay', 'relay-1', $streams, 100, 1000);

            if($batch === false){
                $error = Redis::client()->getLastError();
                Redis::client()->clearLastError();

                if(str_starts_with((string) $error, 'NOGROUP')){
                    $this->warn('Consumer group missing, recreating it');
                    $refreshAt = 0;
                    continue;
                }

                throw new \RuntimeException("XREADGROUP failed: {$error}");   //anything else: crash loudly
            }

            // Process entries
            foreach ($batch ?: [] as $streamName => $entries) {
                $published    = [];
                $deadLettered = [];

                $stream = substr($streamName, strlen(config('database.redis.options.prefix')));

                if(!$entries) { 
                    $streams[$stream] = '>';
                    continue; 
                }

                foreach ($entries as $id => $fields) {
                    try{
                        if( !isset($fields['reservation_id']) ) {
                            if($this->tryDeadLetter($stream, $id, $fields, 'Missing reservation id', 0)){
                                $deadLettered[] = $id;
                                continue;
                            }
                            break;
                        }

                        $this->producer->publish($topic, $fields['reservation_id'], $fields);
                        $published[] = $id;
                    } 
                    catch (KafkaPublishException $th){
                        if($th->permanent){
                            try{
                                $unencodable = $th->getPrevious() instanceof \JsonException;
                                $this->deadLetter($stream, $id, $fields, $th->getMessage(), $th->getCode(), $unencodable);
                                $deadLettered[] = $id;
                                continue;
                            }
                            catch (KafkaPublishException $dlqTh){
                                $this->error("DLQ failed for {$id}: (cause: {$th->getMessage()}) {$dlqTh->getMessage()}");
                                break;
                            }
                        }
                        
                        $this->error("Publish failed for {$id}: {$th->getMessage()}");
                        break;  
                    } 
                }
                // Acknowledge the message
                $done = [...$published, ...$deadLettered];
                if($done){  Redis::xack($stream, 'relay', $done); }

                if(count($published) + count($deadLettered) < count($entries)){
                    $streams[$stream] = '0'; //retry with un-acked entries next round
                    sleep(1);
                }
            }
        }

        $this->info("Relay stopped cleanly");
    }

    //to quit early when no Id is availble
    //prevent false exception message (publish failed instead dlq failed)
    private function tryDeadLetter(string $stream, string $id, array $fields, string $reason, int $code, bool $unencodable = false): bool{
        try{
            $this->deadLetter($stream, $id, $fields, $reason, $code, $unencodable);
            return true;
        } catch (KafkaPublishException $e){
            return false;
        }
    }

    private function deadLetter(string $stream, string $outboxId, array $fields, string $reason, int $code, bool $unencodable): void{

        $dlqTopic  = config('kafka.topics.orders_reserved_dlq');
        $oversized = $code === RD_KAFKA_RESP_ERR_MSG_SIZE_TOO_LARGE;

        $this->producer->publish(
            $dlqTopic, 
            $fields['reservation_id'] ?? $outboxId, 
            [
                'source' => 'relay',
                'outbox_id' => $outboxId,
                'outbox_stream' => $stream,
                'reason' => $reason,
                'error_code' => $code,
                'failed_at' => time(), 
                'payload' => ($oversized || $unencodable) ? null : $fields, 
                'payload_bytes' => array_sum(array_map('strlen', $fields))
            ]
        );

        $this->warn("Dead-lettered {$outboxId}: {$reason}");
    }

    private function refreshStreams(array $current): array{
        // => '0' reads from beginning of the stream
        // 'relay' => consumer group's name
        $drops = Drop::whereIn('status', [DropStatus::Live, DropStatus::Scheduled])
                ->where('starts_at', '<=', now())
                ->where(function($query) {
                    $query->whereNull('ends_at')
                        ->orWhere('ends_at', '>=', now()->subDay());
                })
                ->get();

        $streams = [];

        foreach($drops as $drop){
            $stream           = "drop:{{$drop->id}}:outbox";
            $streams[$stream] = $current[$stream] ?? '0';

            Redis::xgroup('CREATE', $stream, 'relay', '0', true);
            Redis::client()->clearLastError();

        }

        return $streams;
    }
}
