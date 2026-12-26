<?php

namespace App\Console\Commands;

use RdKafka\Conf;
use RuntimeException;
use RdKafka\KafkaConsumer;
use Illuminate\Console\Command;
use App\Domain\Orders\OrderOutcome;
use App\Domain\Orders\Actions\CreateOrder;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Attributes\Description;

#[Signature('kafka:consumer-orders-reserved')]
#[Description('Handle the consumer offset commits for orders')]
class ConsumerOrdersReserved extends Command
{

    private bool $running = true;
    /**
     * Execute the console command.
     */
    public function handle(CreateOrder $createOrder): void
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
                    $outcome = $this->processWithRetry($message, $createOrder);

                    if($outcome === OrderOutcome::OversellPrevented){
                        $this->error("Oversell prevented for order: {$message->key}");
                    }

                    $consumer->commit($message); 
                    $this->info("outcome: {$outcome->value}, partition: {$message->partition} offset: {$message->offset} key: {$message->key} value: {$message->payload}");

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

    private function processWithRetry(\RdKafka\Message $message, CreateOrder $createOrder) {
        $event = json_decode($message->payload, true, 512, JSON_THROW_ON_ERROR);

        for($attempt = 1; $attempt < 4; $attempt++){
            try{
                return $createOrder($event);
            } catch (\Throwable $e){
                $this->warn("Attempt {$attempt} failed for {$message->key}: {$e->getMessage()}");
                
                if($attempt === 3){
                    throw $e;
                }
                sleep(2 ** ($attempt - 1));
            }
        }
    }
}
