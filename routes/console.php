<?php

use App\Support\ManualQuotePayments;
use App\Support\OrderConfirmationEmails;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('quotes:check-payments', function (ManualQuotePayments $payments): void {
    $payments->checkReviews();
})->purpose('Revisar pagos de presupuestos vencidos o pendientes de atención');

Schedule::command('quotes:check-payments')->everyMinute()->withoutOverlapping();

Artisan::command('confirmations:send', function (OrderConfirmationEmails $emails): void {
    $emails->sendPending();
})->purpose('Enviar y reintentar correos pendientes de pedidos y presupuestos');

Schedule::command('confirmations:send')->everyMinute()->withoutOverlapping(10);
