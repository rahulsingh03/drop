<?php

namespace App\Domain\Reservations;

enum ReserveOutcome: int {
    case Reserved = 1;
    case SoldOut = 0;
    case LimitReached = -1;
    case NotOpen = -2;
    case DuplicateId = -3;
}
