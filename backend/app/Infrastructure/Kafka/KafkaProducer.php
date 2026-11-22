<?php

namespace App\Infrastructure\Kafka;

use RdKafka\Conf;
use RdKafka\Producer;
use RuntimeException;

class KafkaProducer
{
    private Producer $producer;

    public function __construct()
    {
        $conf = new Conf();
        $conf->set('bootstrap.servers', config('kafka.brokers'));
        $conf->set('acks', 'all');
        $conf->set('enable.idempotence', 'true');
        
        $this->producer = new Producer($conf);
    }

    public function publish(string $topic, string $key, array $payload): void
    {
        $this->producer->newTopic($topic)->produce(RD_KAFKA_PARTITION_UA, 0, json_encode($payload), $key);
        $result = $this->producer->flush(10000);

        if($result !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            throw new RuntimeException('Failed to publish message: ' . rd_kafka_err2str($result));
        }
    }
}