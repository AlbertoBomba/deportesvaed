<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Brand;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use RuntimeException;
use Throwable;

class JimSportsImport
{
    public function __construct(private JimSportsClient $client) {}

    public function import(int $supplierId, int $productTypeId, ?array $productData = null, bool $waitForLimit = false, ?Closure $afterImport = null): Product
    {
        $this->client->assertCatalogKey();
        if (DB::table('jim_sports_variant_links')->where('supplier_product_id', $supplierId)->exists()) {
            throw new RuntimeException('Este producto de Jim Sports ya está importado.');
        }

        ProductType::query()->findOrFail($productTypeId);
        $data = $productData ?? $this->client->get('product/'.$supplierId, waitForLimit: $waitForLimit);
        if (($data['web'] ?? null) !== true) {
            throw new RuntimeException('Jim Sports no permite vender este producto: no figura como disponible en web.');
        }
        $name = $data['name']['es-ES'] ?? null;
        $reference = $data['reference'] ?? null;
        if (! is_string($name) || trim($name) === '' || ! is_string($reference) || $reference === '') {
            throw new RuntimeException('El producto no tiene nombre o referencia válidos.');
        }

        $variants = $data['variants'] ?? null;
        if (! is_array($variants)) {
            throw new RuntimeException('Las variantes del producto no son válidas.');
        }
        $simple = $variants === [];
        if ($simple) {
            $variants = [$data];
        }
        $attributes = $simple ? [] : collect($this->client->get('attributes', 3600, $waitForLimit))->keyBy('id')->all();
        $values = $simple ? [] : collect($this->client->get('attribute_values', 3600, $waitForLimit))->keyBy('id')->all();
        $brands = collect($this->client->get('brands', 3600, $waitForLimit))->keyBy('id');
        $brandName = $brands->get($data['brand_id'] ?? null)['name'] ?? null;

        $urls = $data['images'] ?? [];
        foreach ($variants as $variant) {
            $urls = array_merge($urls, $variant['images'] ?? []);
        }
        $images = [];
        foreach (array_unique($urls) as $url) {
            $images[$url] = $this->downloadImage($url);
        }

        $createdMedia = [];
        try {
            return DB::transaction(function () use ($supplierId, $productTypeId, $data, $reference, $variants, $simple, $attributes, $values, $brandName, $images, $afterImport, &$createdMedia): Product {
                if (DB::table('jim_sports_variant_links')->where('supplier_product_id', $supplierId)->exists()) {
                    throw new RuntimeException('Este producto de Jim Sports ya está importado.');
                }

                $fields = ['name' => $this->field('name', $data['name'])];
                if (is_array($data['description'] ?? null)) {
                    $fields['description'] = $this->field('description', $data['description']);
                }
                $product = Product::query()->create([
                    'status' => 'draft',
                    'product_type_id' => $productTypeId,
                    'brand_id' => is_string($brandName) && $brandName !== ''
                        ? Brand::query()->firstOrCreate(['name' => $brandName])->id : null,
                    'attribute_data' => $fields,
                ]);

                $mediaByUrl = [];
                $primaryUrl = ($data['images'] ?? [])[0] ?? array_key_first($images);
                foreach ($images as $url => $image) {
                    try {
                        $media = $product->addMediaFromString($image['body'])
                            ->usingFileName(Str::uuid().'.'.$image['extension'])
                            ->withCustomProperties(['primary' => $url === $primaryUrl])
                            ->toMediaCollection(config('lunar.media.collection'));
                    } catch (Throwable $exception) {
                        foreach ($product->media()->get() as $existingMedia) {
                            $createdMedia[$existingMedia->id] = $existingMedia;
                        }
                        throw $exception;
                    }
                    $createdMedia[$media->id] = $media;
                    $mediaByUrl[$url] = $media->id;
                }

                $options = [];
                $optionValues = [];
                foreach ($variants as $variantData) {
                    $variantKey = $simple ? 'simple' : (string) ($variantData['id'] ?? '');
                    $sku = $variantData['reference'] ?? ($simple ? $reference : null);
                    if ($variantKey === '' || ! is_string($sku) || $sku === '' || ! is_numeric($variantData['stock'] ?? null)) {
                        throw new RuntimeException('Una variante no tiene identificador, referencia o stock válidos.');
                    }
                    if (ProductVariant::withTrashed()->where('sku', $sku)->exists()) {
                        throw new RuntimeException('Ya existe una variante con la referencia '.$sku.'. Revisa el producto antes de importarlo.');
                    }
                    $variant = $product->variants()->create([
                        'tax_class_id' => TaxClass::getDefault()?->id ?? throw new RuntimeException('Configura primero una clase de impuestos predeterminada.'),
                        'sku' => $sku,
                        'ean' => $variantData['ean13'] ?? null,
                        'stock' => max(0, (int) floor((float) $variantData['stock'])),
                        'purchasable' => 'in_stock',
                        'backorder' => 0,
                    ]);
                    DB::table('jim_sports_variant_links')->insert([
                        'supplier_product_id' => $supplierId,
                        'supplier_variant_key' => $variantKey,
                        'variant_id' => $variant->id,
                    ]);

                    $cost = $variantData['price'] ?? null;
                    if ($cost !== null) {
                        if (! is_numeric($cost) || $cost < 0) {
                            throw new RuntimeException('El precio de coste recibido no es válido.');
                        }
                        PurchaseCost::save($variant->id, number_format((float) $cost, 2, '.', ''));
                    }

                    $variantValues = [];
                    foreach ($variantData['attribute_value'] ?? [] as $valueId) {
                        $value = $values[$valueId] ?? null;
                        $attributeId = $value['attribute_id'] ?? null;
                        $attribute = $attributes[$attributeId] ?? null;
                        if (! is_array($value) || ! is_array($attribute) || empty($value['name']['es-ES']) || empty($attribute['name']['es-ES'])) {
                            throw new RuntimeException('No se han podido identificar las opciones de una variante.');
                        }
                        if (! isset($options[$attributeId])) {
                            $options[$attributeId] = ProductOption::query()->create([
                                'name' => $this->translations($attribute['name']),
                                'label' => $this->translations($attribute['name']),
                                'shared' => false,
                            ]);
                            $product->productOptions()->attach($options[$attributeId], ['position' => count($options)]);
                        }
                        if (! isset($optionValues[$valueId])) {
                            $optionValues[$valueId] = $options[$attributeId]->values()->create([
                                'name' => $this->translations($value['name']),
                            ]);
                        }
                        $variantValues[] = $optionValues[$valueId]->id;
                    }
                    if (! $simple && $variantValues === []) {
                        throw new RuntimeException('Una variante no tiene opciones identificables.');
                    }
                    $variant->values()->sync($variantValues);
                    $variantImages = [];
                    foreach ($variantData['images'] ?? [] as $position => $url) {
                        $variantImages[$mediaByUrl[$url]] = ['primary' => $position === 0, 'position' => $position + 1];
                    }
                    $variant->images()->sync($variantImages);
                }

                if ($afterImport !== null) {
                    $afterImport($product);
                }

                return $product;
            });
        } catch (Throwable $exception) {
            foreach ($createdMedia as $media) {
                $media->delete();
            }
            throw $exception;
        }
    }

    private function field(string $handle, array $values): Text|TranslatedText
    {
        $type = Attribute::query()->where('attribute_type', Product::morphName())->where('handle', $handle)->value('type') ?? Text::class;

        return match ($type) {
            Text::class => new Text($values['es-ES'] ?? ''),
            TranslatedText::class => new TranslatedText($this->translations($values)),
            default => throw new RuntimeException('El tipo del atributo '.$handle.' no es compatible con la importación.'),
        };
    }

    private function translations(array $values): array
    {
        $result = [];
        foreach (Language::query()->get() as $language) {
            $code = $language->code;
            $result[$code] = $values[$code] ?? $values[match ($code) {
                'es' => 'es-ES', 'en' => 'en-US', 'fr' => 'fr-FR', 'pt' => 'pt-PT', 'it' => 'it-IT',
                default => $code,
            }] ?? $values['es-ES'] ?? '';
        }

        return $result;
    }

    private function downloadImage(string $url): array
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) !== 'cdn.b2b.grupojimsports.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            throw new RuntimeException('La dirección de una imagen de Jim Sports no es válida.');
        }
        $body = Http::withoutRedirecting()->connectTimeout(5)->timeout(30)->get($url)->throw()->body();
        $type = @getimagesizefromstring($body)['mime'] ?? null;
        $extension = match ($type) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            default => throw new RuntimeException('Una imagen de Jim Sports no tiene un formato compatible.'),
        };
        if (strlen($body) > 10 * 1024 * 1024) {
            throw new RuntimeException('Una imagen de Jim Sports supera los 10 MB.');
        }

        return ['body' => $body, 'extension' => $extension];
    }
}
