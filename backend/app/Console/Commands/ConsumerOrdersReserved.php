<?php

namespace App\Console\Commands;

use RdKafka\Conf;
use RuntimeException;
use RdKafka\KafkaConsumer;
use Illuminate\Support\Str;
use Illuminate\Console\Command;
use App\Domain\Orders\OrderOutcome;
use App\Domain\Orders\PoisonMessage;
use Illuminate\Database\QueryException;
use App\Domain\Orders\Actions\CreateOrder;
use App\Infrastructure\Kafka\KafkaProducer;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;
use Illuminate\Database\Eloquent\ModelNotFoundException;

#[Signature('kafka:consumer-orders-reserved')]
#[Description('Create orders from the reservation message')]
class ConsumerOrdersReserved extends Command
{

    private bool $running = true;

    private const int MAX_RETRIES = 3;
    
    /**
     * Execute the console command.
     */
    public function handle(CreateOrder $createOrder, KafkaProducer $producer): void
    {
        $this->trap([SIGTERM, SIGINT], function (){
            $this->running = false;
        });

        $conf = new Conf();
        $conf->set('bootstrap.servers', config('kafka.brokers'));
        $conf->set('group.id', config('kafka.consumer_group'));
        $conf->set('enable.auto.commit', 'false');
        $conf->set('auto.offset.reset', 'earliest');

        $consumer = new KafkaConsumer($conf);
        $consumer->subscribe([config('kafka.topics.orders_reserved')]);

        while($this->running){
            $message = $consumer->consume(1000); //ms

            switch($message->err){
                case RD_KAFKA_RESP_ERR_NO_ERROR:
                    $result = '';
                    try{
                        $event   = $this->parse($message);
                        $outcome = $this->processWithRetry($message, $event, $createOrder);
                        $result = $outcome->value;
                        if($outcome === OrderOutcome::OversellPrevented){
                            $this->info("Oversell prevented partition: {$message->partition} offset: {$message->offset} key: {$message->key} value: {$message->payload}");
                            $this->deadLetter($producer, $message, 'oversell_prevented', 'Oversell prevented');
                        }
                    } catch (PoisonMessage $e){
                        $this->info("Poison message partition: {$message->partition} offset: {$message->offset} key: {$message->key} value: {$message->payload} reason: {$e->reason}");
                        $this->deadLetter($producer, $message, $e->reason, $e->getMessage());
                        $result = "dead-lettered {$e->reason}";
                    }

                    $this->info("{$result} {$message->key}");
                    $consumer->commit($message);

                    break;
                case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                case RD_KAFKA_RESP_ERR__TIMED_OUT:
                    // keep looping, nothing new
                    break;
                default:
                    throw new RuntimeException($message->errstr());
            }
        }

        $consumer->close();
        $this->info('Consumer stopped cleanly.');
    }

    private function processWithRetry(\RdKafka\Message $message, array $event,  CreateOrder $createOrder) : OrderOutcome{
        // Only QueryException is retried (connection lost, deadlock, lock wait timeout).
        // Any other error escapes on purpose: no commit, the worker crashes, Docker restarts it,
        // and the message is redelivered from the last committed offset.
        for($attempt = 1; ; $attempt++){
            try{
                return $createOrder($event);
            } catch (ModelNotFoundException $e) {
                throw new PoisonMessage('drop_not_found', $e->getMessage(), previous: $e);
            } catch (QueryException $e) {
                if (($e->errorInfo[1] ?? null) === 1452) {
                    throw new PoisonMessage('foreign_key', $e->getMessage(), previous: $e);
                }
                // Log the retry attempt
                $this->warn("Attempt {$attempt} failed for {$message->key}: {$e->getMessage()}");

                if($attempt === self::MAX_RETRIES){
                    throw $e;
                }
                sleep(2 ** ($attempt - 1));
            }
        }
    }

    private function parse(\RdKafka\Message $message): array {
        try{
            $event = json_decode((string) $message->payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e){
            throw new PoisonMessage('invalid_json', $e->getMessage(), previous: $e);
        }

        if(!is_array($event)){
            throw new PoisonMessage('invalid_event', 'Payload is not a JSON object');
        }

        foreach(['reservation_id', 'user_id', 'drop_id', 'expires_at'] as $field){
            if(!isset($event[$field]) || !is_string($event[$field])){
                throw new PoisonMessage('invalid_event', "Missing or non-string {$field}");
            }
        }

        if(!Str::isUuid($event['reservation_id'])){
            throw new PoisonMessage('invalid_event', 'reservation_id is not a UUID');
        }

        foreach(['user_id', 'drop_id', 'expires_at'] as $field){
            if(!ctype_digit($event[$field])){
                throw new PoisonMessage('invalid_event', "{$field} is not a positive integer");
            }
        }

        return $event;
    }

    private function deadLetter(KafkaProducer $producer, \RdKafka\Message $message, string $reason, string $error): void{
        $producer->publish(
            config('kafka.topics.orders_reserved_dlq'),
            $message->key ?? "p{$message->partition}@{$message->offset}", // reservation_id, so the DLQ can be searched by it
            [
                'source'     => 'order-worker',
                'reason'     => $reason,
                'error'      => $error,
                'topic'      => $message->topic_name,
                'partition'  => $message->partition,
                'offset'     => $message->offset,      // with partition, enough to find the original in Kafka
                'failed_at'  => time(),
                'payload'    => mb_check_encoding($message->payload, 'UTF-8') ? $message->payload : null,
            ]
        );
    }
}
