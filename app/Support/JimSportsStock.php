<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use RuntimeException;
use Throwable;

class JimSportsStock
{
    public function __construct(private JimSportsClient $client) {}

    public function sync(): int
    {
        $links = DB::table('jim_sports_variant_links')->get();
        if ($links->isEmpty()) {
            return 0;
        }

        try {
            $this->client->assertCatalogKey();
            $products = $this->client->get('products', waitForLimit: true);
            if (! array_is_list($products) || $products === [] || collect($products)->contains(fn ($id): bool => ! is_int($id) || $id < 1)) {
                throw new RuntimeException('El listado de productos de Jim Sports está vacío o no es válido.');
            }
            $productIds = array_fill_keys($products, true);
            $feed = $this->client->get('stock', waitForLimit: true);
            if (! array_is_list($feed) || $feed === []) {
                throw new RuntimeException('El listado de stock de Jim Sports está vacío o no es válido.');
            }

            $stock = [];
            foreach ($feed as $row) {
                if (! is_array($row) || ! is_int($row['product_id'] ?? null)
                    || ! array_key_exists('variant_id', $row) || ! is_numeric($row['stock'] ?? null)) {
                    throw new RuntimeException('El listado de stock de Jim Sports contiene datos inválidos.');
                }
                $variantKey = $row['variant_id'] === null ? 'simple' : (string) $row['variant_id'];
                $key = $row['product_id'].':'.$variantKey;
                if (array_key_exists($key, $stock)) {
                    throw new RuntimeException('El listado de stock contiene variantes duplicadas.');
                }
                $stock[$key] = max(0, (int) floor((float) $row['stock']));
            }

            $allowedVariants = [];
            $unavailableProducts = [];
            $publishedVariantIds = ProductVariant::query()
                ->whereIn('id', DB::table('jim_sports_variant_links')->select('variant_id'))
                ->whereHas('product', fn ($query) => $query->where('status', 'published'))
                ->pluck('id')->all();
            $publishedVariants = array_fill_keys($publishedVariantIds, true);
            $productsToCheck = [];
            foreach ($links as $link) {
                if (isset($publishedVariants[$link->variant_id])) {
                    $productsToCheck[$link->supplier_product_id] = true;
                }
            }
            foreach ($links->pluck('supplier_product_id')->unique() as $supplierId) {
                if (! isset($productIds[$supplierId])) {
                    $unavailableProducts[] = $supplierId;

                    continue;
                }
                if (! isset($productsToCheck[$supplierId])) {
                    continue;
                }

                $product = $this->client->get('product/'.$supplierId, waitForLimit: true);
                if (! is_bool($product['web'] ?? null)) {
                    throw new RuntimeException('El estado de publicación de un producto de Jim Sports no es válido.');
                }
                if (! $product['web']) {
                    $unavailableProducts[] = $supplierId;

                    continue;
                }
                if (! is_array($product['variants'] ?? null)) {
                    throw new RuntimeException('El listado de variantes de un producto de Jim Sports no es válido.');
                }
                if ($product['variants'] === []) {
                    $allowedVariants[$supplierId.':simple'] = true;
                } else {
                    foreach ($product['variants'] as $variant) {
                        if (! is_int($variant['id'] ?? null) || $variant['id'] < 1) {
                            throw new RuntimeException('Una variante de Jim Sports tiene un identificador inválido.');
                        }
                        $allowedVariants[$supplierId.':'.$variant['id']] = true;
                    }
                }
            }

            $missing = [];
            DB::transaction(function () use ($links, $stock, $allowedVariants, $productsToCheck, $productIds, $unavailableProducts, &$missing): void {
                foreach ($links as $link) {
                    $key = $link->supplier_product_id.':'.$link->supplier_variant_key;
                    if (! array_key_exists($key, $stock)) {
                        $missing[] = $key;
                    }
                    ProductVariant::query()->whereKey($link->variant_id)->update([
                        'stock' => isset($productIds[$link->supplier_product_id])
                            && (! isset($productsToCheck[$link->supplier_product_id]) || isset($allowedVariants[$key]))
                            ? ($stock[$key] ?? 0) : 0,
                        'purchasable' => 'in_stock',
                        'backorder' => 0,
                    ]);
                }
                if ($unavailableProducts !== []) {
                    $variantIds = $links->whereIn('supplier_product_id', $unavailableProducts)->pluck('variant_id');
                    Product::query()->whereHas('variants', fn ($query) => $query->whereIn('id', $variantIds))
                        ->update(['status' => 'draft']);
                }
            });
            if ($missing !== []) {
                Log::warning('Variantes de Jim Sports ausentes del listado de stock; se han marcado sin existencias.', ['variants' => $missing]);
            }
        } catch (Throwable $exception) {
            ProductVariant::query()->whereIn('id', DB::table('jim_sports_variant_links')->select('variant_id'))
                ->update(['stock' => 0, 'purchasable' => 'in_stock', 'backorder' => 0]);
            throw $exception;
        }

        return $links->count();
    }
}
