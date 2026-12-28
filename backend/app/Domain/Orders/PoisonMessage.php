<?php

namespace App\Domain\Orders;

final class PoisonMessage extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message, ?\Throwable $previous = null) 
    {
        parent::__construct($message, 0, $previous);
    }
}
