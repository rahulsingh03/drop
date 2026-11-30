<?php

namespace App\Domain\Drops;

use App\Domain\Reservations\Reservation;
use App\Domain\Orders\Order;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Database\Factories\DropFactory;

#[UseFactory(DropFactory::class)]
class Drop extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_cents',
        'total_stock',
        'allocated',
        'per_user_limit',
        'reservation_ttl_seconds',
        'status',
        'starts_at',
        'ends_at'
    ];
    
    protected function casts(): array{
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => DropStatus::class
        ];
    }

    public function reservations(): HasMany{
        return $this->hasMany(Reservation::class);
    }

    public function orders(): HasMany{
        return $this->hasMany(Order::class);
    }
}

