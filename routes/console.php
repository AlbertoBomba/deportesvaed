<?php

use App\Support\JimSportsCatalog;
use App\Support\JimSportsStock;
use App\Support\ManualQuotePayments;
use App\Support\OrderConfirmationEmails;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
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

Artisan::command('jim-sports:sync-stock', function (JimSportsStock $stock): void {
    $this->info('Variantes sincronizadas: '.$stock->sync());
})->purpose('Sincronizar las existencias de productos importados de Jim Sports');

Schedule::command('jim-sports:sync-stock')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('jim-sports:import-catalog', function (JimSportsCatalog $catalog): void {
    if (! config('services.jim_sports.auto_import')) {
        $this->warn('La importación automática de Jim Sports está desactivada.');

        return;
    }
    $this->info('Productos importados en este lote: '.$catalog->sync());
})->purpose('Importar productos nuevos de Jim Sports como borradores');

Schedule::command('jim-sports:import-catalog')->everyMinute()->withoutOverlapping(120)->runInBackground()
    ->when(fn (): bool => (bool) config('services.jim_sports.auto_import'));

Artisan::command('jim-sports:catalog-status', function (): void {
    $state = DB::table('jim_sports_catalog_state')->where('id', 1)->first();
    $counts = DB::table('jim_sports_catalog_items')->selectRaw('status, count(*) as total')
        ->groupBy('status')->pluck('total', 'status');
    $this->info('Importación automática: '.(config('services.jim_sports.auto_import') ? 'activada' : 'desactivada'));
    $this->line('Carga inicial: '.(! $state ? 'no iniciada' : ($state->initial_completed_at ? 'revisada' : 'en curso')));
    foreach (['pending' => 'Pendientes', 'imported' => 'Importados o ya vinculados', 'skipped' => 'No vendibles', 'absent' => 'Retirados del catálogo', 'failed' => 'Con error, pendientes de reintento'] as $status => $label) {
        $this->line($label.': '.($counts[$status] ?? 0));
    }
    $this->line('Avisos pendientes en el panel: '.DB::table('jim_sports_catalog_alerts')->whereNull('panel_sent_at')->count());
    $this->line('Correos pendientes: '.DB::table('jim_sports_catalog_alerts')->whereNull('email_sent_at')->count());
})->purpose('Consultar el avance de la importación automática de Jim Sports');
