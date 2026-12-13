<?php

namespace App\Infrastructure\Kafka;

use RdKafka\Conf;
use RdKafka\Producer;
use App\Infrastructure\Kafka\KafkaPublishException;

class KafkaProducer
{
    private Producer $producer;

    private array $failed = [];

    private const PERMANENT_ERRORS = [RD_KAFKA_RESP_ERR_MSG_SIZE_TOO_LARGE, RD_KAFKA_RESP_ERR_INVALID_MSG];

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
            throw new KafkaPublishException("Produce rejected for key '{$key}': {$e->getMessage()}", $e->getCode(), in_array($e->getCode(), self::PERMANENT_ERRORS), $e);
        } 
        catch (\JsonException $e) {
            throw new KafkaPublishException("JSON encode failed for key '{$key}': {$e->getMessage()}", $e->getCode(), true, $e);
        }

        $result = $this->producer->flush(10000); // producer puts message on an in-memory queue, flush() blocks until queue is empty or for at most 10s

        if($result !== RD_KAFKA_RESP_ERR_NO_ERROR) {
            /* 
                remove the internal queue messages(after flush exceeds 10s, on second 2nd attempt
                it executes message from previous publish() also, throwing misleading exception if old message fails and current passes)
                hence, throwing duplicate message to broker on 3rd attempt.
            */
            $this->producer->purge( RD_KAFKA_PURGE_F_QUEUE | RD_KAFKA_PURGE_F_INFLIGHT );
            $this->producer->flush(1000);
            throw new KafkaPublishException('Flush did not finish: ' . rd_kafka_err2str($result), $result, false);
        }

        if($this->failed) {
            $m = $this->failed[0];
            throw new KafkaPublishException("Delivery failed for key '{$m->key}': {$m->errstr()}", $m->err, in_array($m->err, self::PERMANENT_ERRORS));
        }
    }
}