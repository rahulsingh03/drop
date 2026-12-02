<?php

namespace App\Http\Controllers;

use App\Domain\Drops\Drop;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use App\Domain\Reservations\ReserveOutcome;
use App\Domain\Reservations\Actions\Reservations;

class ReserveController extends Controller
{
    public function __invoke(Drop $drop, Reservations $reservations): JsonResponse
    {
        [$outcome, $reserveId] = $reservations($drop, Auth::id());

        return match($outcome){
            ReserveOutcome::Reserved => response()->json([
                'reservation_id' => $reserveId
            ], 201),
            ReserveOutcome::SoldOut => response()->json([
                'reason' => 'sold_out'
            ], 409),
            ReserveOutcome::LimitReached => response()->json([
                'reason' => 'limit_reached'
            ], 409),
            ReserveOutcome::NotOpen => response()->json([
                'reason' => 'not_open'
            ], 409),
            ReserveOutcome::DuplicateId => throw new \LogicException('Duplicate reservation ID generated')
        };
    }
}