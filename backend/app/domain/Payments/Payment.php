<?php

namespace App\Domain\Payments;

use App\Domain\Orders\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'attempt',
        'status',
        'failure_reason'
    ];
    
    protected function casts(): array{
        return [
            'status' => PaymentStatus::class
        ];
    }

    public function order(): BelongsTo{
        return $this->belongsTo(Order::class);
    }
}
