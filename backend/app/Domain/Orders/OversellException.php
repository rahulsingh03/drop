<?php

namespace App\Domain\Orders;

class OversellException extends \Exception
{
    public function __construct(string $message = 'Oversell prevented', int $code = 0, ?\Throwable $previous = null){
        parent::__construct($message, $code, $previous);
    }
}