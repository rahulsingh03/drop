<?php

namespace App\Domain\Orders;

use App\Models\User;
use App\Domain\Drops\Drop;
use App\Domain\Payments\Payment;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Model;
use App\Domain\Reservations\Reservation;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;

#[UseFactory(OrderFactory::class)]
class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'drop_id',
        'reservation_id',
        'status',
        'amount_cents'
    ];
    
    protected function casts(): array{
        return [
            'status' => OrderStatus::class
        ];
    }
    
    public function payments(): HasMany{
        return $this->hasMany(Payment::class);
    }

    public function reservation(): BelongsTo{
        return $this->belongsTo(Reservation::class);
    }

    public function drop(): BelongsTo{
        return $this->belongsTo(Drop::class);
    }

    public function user(): BelongsTo{
        return $this->belongsTo(User::class);
    }
}
