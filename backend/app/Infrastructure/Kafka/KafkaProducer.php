<?php

namespace App\Infrastructure\Kafka;

use RdKafka\Conf;
use RdKafka\Producer;
use RuntimeException;

class KafkaProducer
{
    private Producer $producer;

    private array $failed = [];

    public function __construct()
    {
        $conf = new Conf();
        /*
            the first broker producer contact, to find the partition leader, 
            so it can talk directly to the leaders
        */
        $conf->set('bootstrap.servers', config('kafka.brokers'));
        /*
            acks=all ensures that the message is replicated to all in-sync replicas (ISRs) before acknowledging.
            This prevents data loss if a broker fails.
        */
        $conf->set('acks', 'all');

        // prevents duplicates caused by the producer's own retries.
        $conf->set('enable.idempotence', 'true');
        $conf->set('message.timeout.ms', '5000');
        
        $conf->setDrMsgCb(function ($kafka, $message) {
            if ($message->err) {
                $this->failed[] = $message;
            }
        });

        $this->producer = new Producer($conf);
    }

    public function publish(string $topic, string $key, array $payload): void
    {
        $this->failed = [];

        try {
            $this->producer->newTopic($topic)->produce(RD_KAFKA_PARTITION_UA, 0, json_encode($payload, JSON_THROW_ON_ERROR), $key);
        }
        catch(\RdKafka\Exception $e) {
            throw new RuntimeException("Produce rejected for key '{$key}': {$e->getMessage()}", $e->getCode());
        } catch (\JsonException $e) {
            throw new RuntimeException("JSON encode failed for key '{$key}': {$e->getMessage()}", $e->getCode());
        }

        $result = $this->producer->flush(10000); // producer puts message on an in-memory queue, flush() blocks until queue is empty or for at most 10s

        if($result !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            throw new RuntimeException('Flush did not finish: ' . rd_kafka_err2str($result));
        }

        if($this->failed) {
            $m = $this->failed[0];
            throw new RuntimeException("Delivery failed for key '{$m->key}': {$m->errstr()}", $m->err);
        }
    }
}