<?php

namespace App\Support;

use Filament\Actions\Action;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lunar\Admin\Support\Extending\BaseExtension;
use Lunar\Models\Currency;
use Lunar\Models\Product;
use RuntimeException;

class JimSportsProductStatusExtension extends BaseExtension
{
    public function headerActions(array $actions): array
    {
        foreach ($actions as $action) {
            if ($action instanceof Action && $action->getName() === 'update_status') {
                $action->before(function (array $data, Product $record) use ($action): void {
                    if (($data['status'] ?? null) === 'published') {
                        try {
                            $this->validatePublication($record);
                        } catch (ValidationException $exception) {
                            $livewire = $action->getLivewire();
                            $schemaName = $livewire->getMountedActionSchemaName();
                            $statePath = $schemaName ? $livewire->getSchema($schemaName)?->getStatePath() : null;
                            if (! $statePath) {
                                throw $exception;
                            }
                            throw ValidationException::withMessages([
                                $statePath.'.status' => $exception->errors()['status'],
                            ]);
                        }
                    }
                });
            }
        }

        return $actions;
    }

    private function validatePublication(Product $product): void
    {
        $variants = $product->variants()->with('prices')->get();
        $links = DB::table('jim_sports_variant_links')->whereIn('variant_id', $variants->modelKeys())->get();
        if ($links->isEmpty()) {
            return;
        }
        if ($links->count() !== $variants->count() || $links->pluck('supplier_product_id')->unique()->count() !== 1) {
            throw ValidationException::withMessages([
                'status' => 'Todas las variantes deben estar vinculadas al mismo producto de Jim Sports.',
            ]);
        }
        $currencyId = Currency::getDefault()?->id;
        foreach ($variants as $variant) {
            $hasPrice = $variant->prices->contains(fn ($price): bool => $currencyId !== null
                && (int) $price->currency_id === (int) $currencyId
                && $price->customer_group_id === null && (int) $price->min_quantity === 1
                && (int) $price->getRawOriginal('price') > 0);
            if (! $hasPrice) {
                throw ValidationException::withMessages([
                    'status' => 'Configura un precio de venta positivo para cada variante antes de publicar.',
                ]);
            }
        }

        $supplierId = (int) $links->first()->supplier_product_id;
        try {
            $client = app(JimSportsClient::class);
            $ids = $client->get('products');
            $supplierProduct = $client->get('product/'.$supplierId);
        } catch (HttpClientException|RuntimeException $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'status' => 'No se ha podido comprobar la disponibilidad en Jim Sports. Inténtalo de nuevo más tarde.',
            ]);
        }

        if (! in_array($supplierId, $ids, true) || ($supplierProduct['web'] ?? null) !== true
            || ! is_array($supplierProduct['variants'] ?? null)) {
            throw ValidationException::withMessages([
                'status' => 'Jim Sports no tiene este producto disponible para la venta.',
            ]);
        }
        $available = $supplierProduct['variants'] === []
            ? ['simple']
            : collect($supplierProduct['variants'])->pluck('id')->map(fn ($id): string => (string) $id)->all();
        foreach ($links as $link) {
            if (! in_array($link->supplier_variant_key, $available, true)) {
                throw ValidationException::withMessages([
                    'status' => 'Una variante vinculada ya no está disponible en Jim Sports.',
                ]);
            }
        }
    }
}
