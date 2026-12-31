<?php

namespace App\Support;

use App\Models\DesignQuote;
use App\Pipelines\AddPersonalizationPrice;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Lunar\Models\Cart;
use Lunar\Models\CartLine;
use Lunar\Models\OrderLine;
use Lunar\Models\Product;
use Lunar\Pipelines\CartLine\GetUnitPrice;
use RuntimeException;

class ProductPersonalization
{
    public const OPTIONS = [
        'back_name' => ['handle' => 'personalizacion_espalda_nombre', 'label' => 'Nombre del jugador', 'zone' => 'Espalda', 'kind' => 'text'],
        'back_number' => ['handle' => 'personalizacion_espalda_numero', 'label' => 'Número', 'zone' => 'Espalda', 'kind' => 'number'],
        'back_sponsor' => ['handle' => 'personalizacion_espalda_sponsor', 'label' => 'Sponsor', 'zone' => 'Espalda', 'kind' => 'image'],
        'front_crest' => ['handle' => 'personalizacion_frontal_escudo', 'label' => 'Escudo del equipo', 'zone' => 'Frontal', 'kind' => 'image'],
        'front_sponsor' => ['handle' => 'personalizacion_frontal_sponsor', 'label' => 'Sponsor', 'zone' => 'Frontal', 'kind' => 'image'],
        'right_sleeve' => ['handle' => 'personalizacion_manga_derecha', 'label' => 'Manga derecha', 'zone' => 'Manga derecha', 'kind' => 'contact'],
        'left_sleeve' => ['handle' => 'personalizacion_manga_izquierda', 'label' => 'Manga izquierda', 'zone' => 'Manga izquierda', 'kind' => 'contact'],
    ];

    public const IMAGE_LIMIT_MB = 12;

    public const IMAGE_LIMIT_BYTES = self::IMAGE_LIMIT_MB * 1024 * 1024;

    public static function imageRules(): array
    {
        return [
            'image',
            'mimes:jpg,jpeg,png',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if ($value instanceof UploadedFile && $value->getSize() >= self::IMAGE_LIMIT_BYTES) {
                    $fail('La imagen debe pesar menos de '.self::IMAGE_LIMIT_MB.' MB.');
                }
            },
        ];
    }

    public static function pricingIsConfigured(): bool
    {
        $pipelines = config('lunar.cart.pipelines.cart_lines', []);
        $basePriceIndex = array_search(GetUnitPrice::class, $pipelines, true);
        $personalizationIndex = array_search(AddPersonalizationPrice::class, $pipelines, true);

        return $basePriceIndex !== false && $personalizationIndex !== false && $personalizationIndex > $basePriceIndex;
    }

    public static function available(Product $product): array
    {
        return array_filter(self::OPTIONS, fn (array $option): bool => (bool) $product->attribute_data?->get($option['handle'])?->getValue());
    }

    public static function price(array $selection, int $currencyFactor): int
    {
        $zonePriceCents = Config::integer('personalization.zone_price_cents');
        if ($zonePriceCents < 0) {
            throw new InvalidArgumentException('El precio de personalización por zona no puede ser negativo.');
        }

        $zones = [];

        foreach (array_keys($selection) as $key) {
            if (isset(self::OPTIONS[$key])) {
                $zones[self::OPTIONS[$key]['zone']] = true;
            }
        }

        return count($zones) * intdiv($zonePriceCents * $currencyFactor + 50, 100);
    }

    public static function summary(array $personalization): array
    {
        $summary = [];

        foreach ($personalization['options'] ?? [] as $key => $value) {
            if (! isset(self::OPTIONS[$key])) {
                continue;
            }

            $option = self::OPTIONS[$key];
            $detail = match ($option['kind']) {
                'text', 'number' => ': '.($value['value'] ?? ''),
                'image' => ! empty($value['file']) ? ': imagen adjunta' : (! empty($value['file_deleted']) ? ': imagen eliminada' : ': imagen pendiente de envío'),
                default => ': detalles por contacto',
            };
            $summary[] = $option['zone'].' - '.$option['label'].$detail;
        }

        if (! empty($personalization['notes'])) {
            $summary[] = 'Observaciones: '.$personalization['notes'];
        }

        return $summary;
    }

    public static function stockIsAvailable(Cart $cart, array $quantities = [], bool $includeQuoteLines = true): bool
    {
        $groups = $cart->lines
            ->filter(fn ($line): bool => $includeQuoteLines || data_get($line->meta, 'quote_only') !== true)
            ->groupBy(fn ($line): string => $line->purchasable_type.':'.$line->purchasable_id);

        foreach ($groups as $lines) {
            $quantity = $lines->sum(fn ($line): int => (int) ($quantities[$line->id] ?? $line->quantity));

            if (! $lines->first()->purchasable->canBeFulfilledAtQuantity($quantity)) {
                return false;
            }
        }

        return true;
    }

    public static function removeUnreferencedImages(array $personalization): void
    {
        $imageKeys = array_keys(array_filter(self::OPTIONS, fn (array $option): bool => $option['kind'] === 'image'));

        foreach ($imageKeys as $key) {
            $path = data_get($personalization, "options.{$key}.file");
            if (! is_string($path) || ! preg_match('/\Apersonalizations\/[a-zA-Z0-9]+\.(jpg|jpeg|png)\z/i', $path)) {
                continue;
            }

            $referenced = fn (Builder $query): Builder => $query->where(function (Builder $query) use ($imageKeys, $path): void {
                foreach ($imageKeys as $imageKey) {
                    $query->orWhere("meta->personalization->options->{$imageKey}->file", $path);
                }
            });

            if (CartLine::query()->where($referenced)->exists() || OrderLine::query()->where($referenced)->exists()) {
                continue;
            }

            $quotedImage = DesignQuote::query()->select(['id', 'images'])
                ->whereLike('images', '%'.basename($path).'%')
                ->lazyById()->contains(fn (DesignQuote $quote): bool => in_array($path, array_column($quote->images, 'path'), true));
            if ($quotedImage) {
                continue;
            }

            if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
                throw new RuntimeException('No se ha podido eliminar la imagen de la prenda retirada del carrito.');
            }
        }
    }
}
