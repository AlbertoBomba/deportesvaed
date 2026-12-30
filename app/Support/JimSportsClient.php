<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use RuntimeException;

class JimSportsClient
{
    private const BASE_URL = 'https://api.jimsports.com/v1/';

    public function fingerprint(): string
    {
        $key = config('services.jim_sports.key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Configura la clave de la API de Jim Sports antes de continuar.');
        }

        return hash('sha256', $key);
    }

    public function assertCatalogKey(): void
    {
        if (! Schema::hasTable('jim_sports_catalog_state')) {
            return;
        }
        $state = DB::table('jim_sports_catalog_state')->where('id', 1)->first();
        if ($state && ! hash_equals($state->key_fingerprint, $this->fingerprint())) {
            throw new RuntimeException('La clave de Jim Sports ha cambiado. Detén la importación y revisa cómo separar el catálogo anterior antes de continuar.');
        }
    }

    public function get(string $path, int $cacheSeconds = 0, bool $waitForLimit = false): array
    {
        $key = config('services.jim_sports.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Configura la clave de la API de Jim Sports antes de continuar.');
        }

        $fetch = function () use ($path, $key, $waitForLimit): array {
            do {
                try {
                    $allowed = Cache::lock('jim-sports:api-budget', 10)->block(5, function (): bool {
                        if (RateLimiter::tooManyAttempts('jim-sports-api', 50)) {
                            return false;
                        }
                        RateLimiter::hit('jim-sports-api', 60);

                        return true;
                    });
                } catch (LockTimeoutException $exception) {
                    throw new RuntimeException('No se ha podido reservar una consulta a Jim Sports.', previous: $exception);
                }
                if (! $allowed && $waitForLimit) {
                    Sleep::sleep(max(1, RateLimiter::availableIn('jim-sports-api')));
                }
            } while (! $allowed && $waitForLimit);

            if (! $allowed) {
                throw new RuntimeException('Se ha alcanzado el límite de consultas a Jim Sports. Espera un minuto.');
            }

            $response = Http::acceptJson()->withHeaders(['ClientAuth' => $key])
                ->connectTimeout(5)->timeout(30)->get(self::BASE_URL.$path)->throw();
            $data = $response->json();
            if (! is_array($data)) {
                throw new RuntimeException('Jim Sports ha devuelto una respuesta no válida.');
            }

            return $data;
        };

        return $cacheSeconds > 0
            ? Cache::remember('jim-sports:'.hash('sha256', $key.':'.$path), $cacheSeconds, $fetch)
            : $fetch();
    }

    public function categoryProducts(int $categoryId, int $page): array
    {
        $category = $this->get('category/'.$categoryId, 3600);
        $ids = $category['products'] ?? null;
        if (! is_array($ids)) {
            throw new RuntimeException('La categoría de Jim Sports no contiene un listado válido de productos.');
        }

        $options = [];
        foreach (array_slice($ids, ($page - 1) * 5, 5) as $id) {
            if (! is_int($id) || $id < 1) {
                throw new RuntimeException('La categoría contiene un identificador de producto inválido.');
            }
            $product = $this->get('product/'.$id, 300);
            $name = $product['name']['es-ES'] ?? null;
            if (! is_string($name) || $name === '') {
                throw new RuntimeException('Un producto de Jim Sports no tiene nombre en español.');
            }
            $options[$id] = $name.' — '.($product['reference'] ?? $id);
        }

        return $options;
    }
}
