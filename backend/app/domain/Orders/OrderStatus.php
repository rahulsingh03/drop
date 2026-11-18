<?php

namespace App\Domain\Orders;

enum OrderStatus: string {
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Failed = 'failed';
}
