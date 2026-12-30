<?php

namespace App\Support;

use App\Mail\JimSportsCatalogMail;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use RuntimeException;
use Throwable;

class JimSportsCatalog
{
    public function __construct(private JimSportsClient $client, private JimSportsImport $importer) {}

    public function sync(): int
    {
        if (! config('services.jim_sports.auto_import')) {
            return 0;
        }

        $typeName = config('services.jim_sports.product_type');
        $key = config('services.jim_sports.key');
        if (! is_string($typeName) || trim($typeName) === '' || ! is_string($key) || $key === '') {
            throw new RuntimeException('Configura la clave y el tipo de producto para la importación automática de Jim Sports.');
        }
        $types = ProductType::query()->where('name', $typeName)->get();
        if ($types->count() !== 1) {
            throw new RuntimeException('El tipo de producto configurado para Jim Sports no existe o no es único.');
        }

        $lock = Cache::lock('jim-sports:catalog-import', 7200);
        if (! $lock->get()) {
            throw new RuntimeException('Ya se está ejecutando la importación automática de Jim Sports.');
        }

        try {
            $fingerprint = $this->client->fingerprint();
            $state = DB::table('jim_sports_catalog_state')->where('id', 1)->first();
            $this->client->assertCatalogKey();
            $this->deliverAlerts();
            $availableProducts = $this->discover($fingerprint, $state);
            $items = DB::table('jim_sports_catalog_items')
                ->where(function ($query): void {
                    $query->where('status', 'pending')->orWhere(function ($query): void {
                        $query->whereIn('status', ['skipped', 'failed'])->where('next_attempt_at', '<=', now());
                    });
                })
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->orderBy('supplier_product_id')
                ->limit(5)
                ->get();

            $imported = 0;
            foreach ($items as $item) {
                if (! isset($availableProducts[$item->supplier_product_id])) {
                    $this->updateItem((int) $item->supplier_product_id, 'absent');

                    continue;
                }
                try {
                    if ($this->process($item, (int) $types->sole()->id)) {
                        $imported++;
                    }
                } catch (Throwable $exception) {
                    DB::table('jim_sports_catalog_items')->where('supplier_product_id', $item->supplier_product_id)->update([
                        'status' => 'failed',
                        'attempts' => $item->attempts + 1,
                        'attempted_at' => now(),
                        'next_attempt_at' => now()->addHour(),
                        'updated_at' => now(),
                    ]);
                    Log::error('No se ha podido importar un producto de Jim Sports.', [
                        'supplier_product_id' => $item->supplier_product_id,
                        'exception' => $exception,
                    ]);
                    if ($exception instanceof HttpClientException) {
                        break;
                    }
                }
            }

            $this->completeInitialImport();
            $this->deliverAlerts();

            return $imported;
        } finally {
            $lock->release();
        }
    }

    /** @return array<int, true> */
    private function discover(string $fingerprint, ?object $state): array
    {
        $ids = $this->client->get('products', waitForLimit: true);
        if (! array_is_list($ids) || $ids === [] || collect($ids)->contains(fn ($id): bool => ! is_int($id) || $id < 1)
            || count($ids) !== count(array_unique($ids))) {
            throw new RuntimeException('El catálogo de Jim Sports está vacío o contiene identificadores inválidos.');
        }

        DB::transaction(function () use ($state, $fingerprint, $ids): void {
            if (! $state) {
                DB::table('jim_sports_catalog_state')->insert([
                    'id' => 1,
                    'key_fingerprint' => $fingerprint,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $known = array_fill_keys(DB::table('jim_sports_catalog_items')->pluck('supplier_product_id')->all(), true);
            $new = [];
            foreach ($ids as $id) {
                if (! isset($known[$id])) {
                    $new[] = [
                        'supplier_product_id' => $id,
                        'initial' => ! $state,
                        'status' => 'pending',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
            foreach (array_chunk($new, 500) as $chunk) {
                DB::table('jim_sports_catalog_items')->insert($chunk);
            }
            if (DB::table('jim_sports_catalog_items')->where('status', 'absent')->exists()) {
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table('jim_sports_catalog_items')->where('status', 'absent')
                        ->whereIn('supplier_product_id', $chunk)->update(['status' => 'pending', 'updated_at' => now()]);
                }
            }
        });

        return array_fill_keys($ids, true);
    }

    private function process(object $item, int $typeId): bool
    {
        $id = (int) $item->supplier_product_id;
        if (DB::table('jim_sports_variant_links')->where('supplier_product_id', $id)->exists()) {
            $this->updateItem($id, 'imported');

            return false;
        }

        $data = $this->client->get('product/'.$id, waitForLimit: true);
        if (! is_bool($data['web'] ?? null)) {
            throw new RuntimeException('El estado web del producto de Jim Sports no es válido.');
        }
        if (! $data['web']) {
            $this->updateItem($id, 'skipped', now()->addDay());

            return false;
        }

        $queueConversions = config('media-library.queue_conversions_by_default');
        config(['media-library.queue_conversions_by_default' => false]);
        try {
            $this->importer->import($id, $typeId, $data, true, function (Product $product) use ($id, $item): void {
                $this->updateItem($id, 'imported');
                $initialComplete = DB::table('jim_sports_catalog_state')->where('id', 1)->whereNotNull('initial_completed_at')->exists();
                if (! $item->initial || ($item->attempted_at !== null && $initialComplete)) {
                    $this->addAlert(
                        'Nuevo producto de Jim Sports',
                        'Se ha importado como borrador el producto de la tienda '.$product->id
                            .' (Jim Sports '.$id.'). Revisa sus datos y configura sus precios antes de publicarlo.',
                    );
                }
            });
        } finally {
            config(['media-library.queue_conversions_by_default' => $queueConversions]);
        }

        return true;
    }

    private function updateItem(int $id, string $status, ?CarbonInterface $nextAttempt = null): void
    {
        DB::table('jim_sports_catalog_items')->where('supplier_product_id', $id)->update([
            'status' => $status,
            'attempts' => DB::raw('attempts + 1'),
            'attempted_at' => now(),
            'next_attempt_at' => $nextAttempt,
            'updated_at' => now(),
        ]);
    }

    private function completeInitialImport(): void
    {
        DB::transaction(function (): void {
            $state = DB::table('jim_sports_catalog_state')->where('id', 1)->lockForUpdate()->first();
            if (! $state || $state->initial_completed_at !== null
                || DB::table('jim_sports_catalog_items')->where('initial', true)->whereNull('attempted_at')->exists()) {
                return;
            }
            $counts = DB::table('jim_sports_catalog_items')->where('initial', true)
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
            $this->addAlert(
                'Resumen de importación inicial de Jim Sports',
                'Productos importados o ya vinculados: '.($counts['imported'] ?? 0)
                    .'. No vendibles omitidos: '.($counts['skipped'] ?? 0)
                    .'. Retirados del catálogo: '.($counts['absent'] ?? 0)
                    .'. Pendientes de reintento por error: '.($counts['failed'] ?? 0).'.',
            );
            DB::table('jim_sports_catalog_state')->where('id', 1)->update([
                'initial_completed_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    private function addAlert(string $title, string $body): void
    {
        DB::table('jim_sports_catalog_alerts')->insert([
            'title' => $title,
            'body' => $body,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function deliverAlerts(): void
    {
        $panelAlerts = DB::table('jim_sports_catalog_alerts')->whereNull('panel_sent_at')->orderBy('id')->limit(10)->get();
        foreach ($panelAlerts as $alert) {
            try {
                DB::transaction(function () use ($alert): void {
                    $staff = Staff::query()->where('admin', true)->get();
                    if ($staff->isEmpty()) {
                        throw new RuntimeException('No hay administradores para recibir avisos de Jim Sports.');
                    }
                    foreach ($staff as $recipient) {
                        $recipient->notifyNow(Notification::make()->title($alert->title)->body($alert->body)->toDatabase());
                    }
                    DB::table('jim_sports_catalog_alerts')->where('id', $alert->id)->update(['panel_sent_at' => now(), 'updated_at' => now()]);
                });
            } catch (Throwable $exception) {
                Log::error('No se ha podido enviar un aviso de Jim Sports al panel.', ['alert_id' => $alert->id, 'exception' => $exception]);
            }
        }
        $emailAlerts = DB::table('jim_sports_catalog_alerts')->whereNull('email_sent_at')
            ->where(function ($query): void {
                $query->whereNull('next_email_attempt_at')->orWhere('next_email_attempt_at', '<=', now());
            })->orderBy('id')->limit(10)->get();
        foreach ($emailAlerts as $alert) {
            try {
                $recipient = config('services.order_notification_email');
                if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Configura el correo de avisos de pedidos para recibir los avisos de Jim Sports.');
                }
                Mail::to($recipient)->send(new JimSportsCatalogMail($alert->title, $alert->body));
                DB::table('jim_sports_catalog_alerts')->where('id', $alert->id)->update(['email_sent_at' => now(), 'updated_at' => now()]);
            } catch (Throwable $exception) {
                DB::table('jim_sports_catalog_alerts')->where('id', $alert->id)->update([
                    'next_email_attempt_at' => now()->addMinutes(15),
                    'updated_at' => now(),
                ]);
                Log::error('No se ha podido enviar un correo de Jim Sports.', ['alert_id' => $alert->id, 'exception' => $exception]);
            }
        }
    }
}
