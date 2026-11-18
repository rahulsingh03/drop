<?php

namespace App\Domain\Reservations;

use App\Models\User;
use App\Domain\Drops\Drop;
use App\Domain\Orders\Order;
use Illuminate\Database\Eloquent\Model;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;

#[UseFactory(ReservationFactory::class)]
class Reservation extends Model
{
    use HasFactory, HasUuids;
    protected $fillable = [
        'id',
        'drop_id',
        'user_id',
        'status',
        'expires_at'
    ];
    
    protected function casts(): array{
        return [
            'expires_at' => 'datetime',
            'status' => ReservationStatus::class
        ];
    }

    public function drop(): BelongsTo{
        return $this->belongsTo(Drop::class);
    }
    
    public function user(): BelongsTo{
        return $this->belongsTo(User::class);
    }

    public function order(): HasOne{
        return $this->hasOne(Order::class);
    }
}
