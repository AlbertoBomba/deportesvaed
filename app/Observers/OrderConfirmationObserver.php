<?php

namespace App\Observers;

use App\Support\OrderConfirmationEmails;
use Lunar\Models\Order;

class OrderConfirmationObserver
{
    public function updated(Order $order): void
    {
        $emails = app(OrderConfirmationEmails::class);

        if ($order->wasChanged('status') && $order->status === 'payment-received'
            && data_get($order->meta, 'payment_method') === 'bank-transfer') {
            $emails->recordOrder($order, 'payment');
        }
    }
}
