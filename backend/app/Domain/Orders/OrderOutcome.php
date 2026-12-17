<?php

namespace App\Domain\Orders;

enum OrderOutcome : string
{
    case Created = 'created';
    case Duplicate = 'duplicate';
    case OversellPrevented = 'oversell_prevented';
}
