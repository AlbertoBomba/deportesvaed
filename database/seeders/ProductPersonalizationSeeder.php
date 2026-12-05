<?php

namespace Database\Seeders;

use App\Support\ProductPersonalization;
use Illuminate\Database\Seeder;
use Lunar\FieldTypes\Toggle;
use Lunar\Models\Attribute;
use Lunar\Models\AttributeGroup;
use Lunar\Models\Product;
use Lunar\Models\ProductType;

class ProductPersonalizationSeeder extends Seeder
{
    public function run(): void
    {
        $group = AttributeGroup::firstOrCreate([
            'attributable_type' => Product::morphName(),
            'handle' => 'personalizacion',
        ], [
            'name' => ['es' => 'Personalización', 'en' => 'Personalización'],
            'position' => 100,
        ]);

        $ids = [];

        foreach (ProductPersonalization::OPTIONS as $option) {
            $attribute = Attribute::firstOrCreate([
                'attribute_type' => Product::morphName(),
                'handle' => $option['handle'],
            ], [
                'attribute_group_id' => $group->id,
                'name' => ['es' => $option['zone'].' - '.$option['label'], 'en' => $option['zone'].' - '.$option['label']],
                'position' => count($ids) + 1,
                'type' => Toggle::class,
                'required' => false,
                'system' => false,
                'configuration' => [],
            ]);

            if ($attribute->type !== Toggle::class) {
                throw new \RuntimeException("El atributo {$attribute->handle} ya existe con un tipo incompatible.");
            }

            $ids[] = $attribute->id;
        }

        ProductType::query()->each(fn (ProductType $type) => $type->mappedAttributes()->syncWithoutDetaching($ids));
    }
}
