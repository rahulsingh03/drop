<?php 

namespace App\Infrastructure\Kafka;

use RuntimeException;

final class KafkaPublishException extends RuntimeException{
    public function __construct(string $message, int $code, public readonly bool $permanent, ?\Throwable $previous = null){
        parent::__construct($message, $code, $previous);
    }
}