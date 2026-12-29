<?php

namespace App\Domain\Drops;

enum WarmUpOutcome: string {
    case AlreadyWarm = 'already_warm';
    case Warmed = 'warmed';
}