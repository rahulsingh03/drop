<?php

namespace App\Domain\Drops;

enum DropStatus: string{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Ended = 'ended';
}
