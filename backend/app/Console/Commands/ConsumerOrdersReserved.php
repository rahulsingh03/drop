<?php

namespace App\Console\Commands;

use RdKafka\Conf;
use RuntimeException;
use RdKafka\KafkaConsumer;
use Illuminate\Console\Command;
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
    public function handle(): void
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
        $consumer->subscribe([config('kafka.topics.orders_reserved'), config('kafka.topics.orders_reserved_dlq')]);

        while($this->running){
            $message = $consumer->consume(1000); //ms

            switch($message->err){
                case RD_KAFKA_RESP_ERR_NO_ERROR:
                    $this->info("partition: {$message->partition} offset: {$message->offset} key: {$message->key} value: {$message->payload}");
                    $consumer->commit($message);
                    // Process message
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
}
