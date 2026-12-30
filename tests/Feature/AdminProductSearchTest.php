<?php

namespace Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ListProducts;
use Lunar\Admin\Models\Staff;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Brand;
use Lunar\Models\Currency;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Tests\TestCase;

class AdminProductSearchTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_products_can_be_searched_by_name_brand_and_sku(): void
    {
        config(['scout.driver' => null]);
        app()->setLocale('es');
        Language::factory()->create(['code' => 'es', 'default' => true]);
        Language::factory()->create(['code' => 'en', 'default' => false]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true]);
        TaxClass::factory()->create(['default' => true]);
        $type = ProductType::factory()->create();
        $brand = Brand::factory()->create(['name' => 'Softee']);
        $product = Product::factory()->create([
            'product_type_id' => $type->id,
            'brand_id' => $brand->id,
            'attribute_data' => ['name' => new TranslatedText(['es' => 'balón baloncesto softee hand', 'en' => 'basketball hand'])],
        ]);
        ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'SPECIAL-123']);
        $other = Product::factory()->create([
            'product_type_id' => $type->id,
            'attribute_data' => ['name' => new Text('Raqueta de pádel')],
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $table = Livewire::test(ListProducts::class)->loadTable();
        foreach (['hand', 'balón baloncesto softee hand', 'basketball', 'SPECIAL-123', 'Softee'] as $search) {
            $table->searchTable($search)
                ->assertCanSeeTableRecords([$product])
                ->assertCanNotSeeTableRecords([$other]);
        }

        $table->searchTable('pádel')
            ->assertCanSeeTableRecords([$other])
            ->assertCanNotSeeTableRecords([$product]);
    }

    public function test_product_name_search_ignores_case_with_case_sensitive_database_comparisons(): void
    {
        config(['scout.driver' => null]);
        Language::factory()->create(['code' => 'es', 'default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true]);
        TaxClass::factory()->create(['default' => true]);
        $product = Product::factory()->create([
            'attribute_data' => ['name' => new TranslatedText(['es' => 'BALON BALONCESTO SOFTEE HAND'])],
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        DB::statement('PRAGMA case_sensitive_like = ON');
        try {
            Livewire::test(ListProducts::class)->loadTable()
                ->searchTable('hand')
                ->assertCanSeeTableRecords([$product]);
        } finally {
            DB::statement('PRAGMA case_sensitive_like = OFF');
        }
    }
}
