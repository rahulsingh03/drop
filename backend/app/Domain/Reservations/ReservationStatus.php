<?php

namespace App\Domain\Reservations;

enum ReservationStatus: string{
    case Active = 'active';
    case Confirmed = 'confirmed';
    case Released = 'released';
    case Expired = 'expired';
}
