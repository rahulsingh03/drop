<?php

namespace App\Domain\Orders\Actions;

use Carbon\Carbon;
use App\Domain\Drops\Drop;
use App\Domain\Orders\Order;
use App\Domain\Orders\OrderStatus;
use Illuminate\Support\Facades\DB;
use App\Domain\Orders\OrderOutcome;
use App\Domain\Reservations\Reservation;
use App\Domain\Orders\OversellException;
use App\Domain\Reservations\ReservationStatus;
use Illuminate\Database\UniqueConstraintViolationException;

final class CreateOrder{

    /*
        @param array{reservation_id:string, user_id: string, expires_at: string, drop_id: string}
    */
    public function __invoke(array $event): OrderOutcome{

        $drop = Drop::findOrFail($event['drop_id']);

        try{
            return DB::transaction(function () use ($drop, $event){
                Reservation::create([
                    'id' => $event['reservation_id'],
                    'drop_id' => $drop->id,
                    'user_id' => $event['user_id'],
                    'status' => ReservationStatus::Active,
                    'expires_at' => Carbon::createFromTimestamp((int) $event['expires_at']),
                ]);

                Order::create([
                    'reservation_id' => $event['reservation_id'],
                    'drop_id' => $drop->id,
                    'user_id' => $event['user_id'],
                    'status' => OrderStatus::PendingPayment,
                    'amount_cents' => $drop->price_cents
                ]);

                $allocated = Drop::whereKey($drop->id)
                    ->whereColumn('allocated', '<', 'total_stock')
                    ->increment('allocated');

                if($allocated === 0){
                    throw new OversellException();
                }
                
                return OrderOutcome::Created;
            });
        } catch (UniqueConstraintViolationException){
            return OrderOutcome::Duplicate;
        } catch (OversellException){
            return OrderOutcome::OversellPrevented;
        }
    }
}