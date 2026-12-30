<?php

namespace Tests\Feature;

use App\Support\JimSportsImport;
use App\Support\JimSportsStock;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\EditProduct;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ListProducts;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Tests\TestCase;

class JimSportsIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_migration_generates_mysql_indexes_with_supported_names(): void
    {
        $migration = require database_path('migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php');
        $defaultConnection = DB::getDefaultConnection();
        $connection = DB::connection('mysql');
        try {
            DB::setDefaultConnection('mysql');
            $queries = $connection->pretend(fn () => $migration->up());
        } finally {
            DB::setDefaultConnection($defaultConnection);
        }
        $sql = implode("\n", array_column($queries, 'query'));
        preg_match_all('/add (?:unique|constraint) `([^`]+)`/i', $sql, $matches);

        $this->assertStringContainsString('unique `jim_sports_product_variant_unique`', $sql);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $name) {
            $this->assertLessThanOrEqual(64, strlen($name));
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_migration_completes_partial_table_without_losing_links(bool $hasVariantIndex): void
    {
        $this->prepareCatalog();
        $variant = ProductVariant::factory()->create();
        Schema::drop('jim_sports_variant_links');
        Schema::create('jim_sports_variant_links', function (Blueprint $table) use ($hasVariantIndex): void {
            $table->id();
            $table->unsignedBigInteger('supplier_product_id');
            $table->string('supplier_variant_key');
            $table->foreignId('variant_id')->constrained(config('lunar.database.table_prefix').'product_variants')->cascadeOnDelete();
            if ($hasVariantIndex) {
                $table->unique('variant_id', 'jim_sports_variant_unique');
            }
        });
        DB::table('jim_sports_variant_links')->insert([
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
        ]);
        $migration = require database_path('migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php');

        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('jim_sports_variant_links', [
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
        ]);
        $this->assertTrue(Schema::hasIndex('jim_sports_variant_links', ['variant_id'], 'unique'));
        $this->assertTrue(Schema::hasIndex('jim_sports_variant_links', ['supplier_product_id', 'supplier_variant_key'], 'unique'));
        try {
            DB::table('jim_sports_variant_links')->insert([
                'supplier_product_id' => 298, 'supplier_variant_key' => 'simple',
                'variant_id' => ProductVariant::factory()->create()->id,
            ]);
            $this->fail('Se esperaba impedir un vínculo de proveedor duplicado.');
        } catch (QueryException) {
            $this->assertDatabaseCount('jim_sports_variant_links', 1);
        }
        try {
            DB::table('jim_sports_variant_links')->insert([
                'supplier_product_id' => 299, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
            ]);
            $this->fail('Se esperaba impedir un vínculo de variante duplicado.');
        } catch (QueryException) {
            $this->assertDatabaseCount('jim_sports_variant_links', 1);
        }
        $variant->forceDelete();
        $this->assertDatabaseCount('jim_sports_variant_links', 0);
    }

    public function test_migration_rejects_an_unexpected_partial_table_without_losing_data(): void
    {
        Schema::drop('jim_sports_variant_links');
        Schema::create('jim_sports_variant_links', function (Blueprint $table): void {
            $table->id();
            $table->string('unexpected');
        });
        DB::table('jim_sports_variant_links')->insert(['unexpected' => 'preserve']);
        $migration = require database_path('migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php');

        try {
            $migration->up();
            $this->fail('Se esperaba rechazar una tabla incompatible.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('estructura inesperada', $exception->getMessage());
        }

        $this->assertDatabaseHas('jim_sports_variant_links', ['unexpected' => 'preserve']);
    }

    #[TestWith(['type'])]
    #[TestWith(['index'])]
    public function test_migration_rejects_incompatible_partial_table_constraints(string $incompatibility): void
    {
        $this->prepareCatalog();
        $variant = ProductVariant::factory()->create();
        Schema::drop('jim_sports_variant_links');
        Schema::create('jim_sports_variant_links', function (Blueprint $table) use ($incompatibility): void {
            $table->id();
            $table->unsignedBigInteger('supplier_product_id');
            if ($incompatibility === 'type') {
                $table->text('supplier_variant_key');
            } else {
                $table->string('supplier_variant_key');
                $table->unique('supplier_product_id');
            }
            $table->foreignId('variant_id')->constrained(config('lunar.database.table_prefix').'product_variants')->cascadeOnDelete();
        });
        DB::table('jim_sports_variant_links')->insert([
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
        ]);
        $migration = require database_path('migrations/2026_12_29_161744_create_jim_sports_variant_links_table.php');

        try {
            $migration->up();
            $this->fail('Se esperaba rechazar una tabla incompatible.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('inesperado', $exception->getMessage());
        }

        $this->assertDatabaseHas('jim_sports_variant_links', [
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
        ]);
        $this->assertFalse(Schema::hasIndex('jim_sports_variant_links', ['variant_id'], 'unique'));
    }

    public function test_admin_selects_and_imports_a_supplier_product_with_variants_as_a_draft(): void
    {
        $type = $this->prepareCatalog();
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        Http::fake([
            'https://api.jimsports.com/v1/categories' => Http::response([
                ['id' => 10, 'name' => ['es-ES' => 'Pádel'], 'parent_id' => null],
            ]),
            'https://api.jimsports.com/v1/category/10' => Http::response(['products' => [298]]),
            'https://api.jimsports.com/v1/product/298' => Http::response($this->supplierProduct()),
            'https://api.jimsports.com/v1/brands' => Http::response([['id' => 89, 'name' => 'Softee']]),
            'https://api.jimsports.com/v1/attributes' => Http::response([
                ['id' => 34, 'name' => ['es-ES' => 'Color']],
            ]),
            'https://api.jimsports.com/v1/attribute_values' => Http::response([
                ['id' => 3, 'attribute_id' => 34, 'name' => ['es-ES' => 'Rojo']],
                ['id' => 6, 'attribute_id' => 34, 'name' => ['es-ES' => 'Azul']],
            ]),
        ]);

        Livewire::test(ListProducts::class)->callAction('importJimSports', [
            'category_id' => 10, 'page' => 1, 'product_id' => 298, 'product_type_id' => $type->id,
        ])->assertHasNoErrors();

        $product = Product::query()->sole();
        $this->assertSame('draft', $product->status);
        $this->assertSame('Softee', $product->brand->name);
        $this->assertSame('Ladrillo', $product->translateAttribute('name'));
        $this->assertCount(2, $product->variants);
        $this->assertSame(['Rojo', 'Azul'], $product->variants->map(fn (ProductVariant $variant) => $variant->getOption())->all());
        $this->assertSame(0, $product->variants->sum(fn (ProductVariant $variant) => $variant->prices()->count()));
        $this->assertDatabaseCount('jim_sports_variant_links', 2);
        $this->assertDatabaseMissing('variant_purchase_costs', ['variant_id' => $product->variants->first()->id]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('ClientAuth', 'test-key'));
    }

    public function test_stock_sync_only_updates_linked_supplier_variants_and_preserves_prices(): void
    {
        $type = $this->prepareCatalog();
        Http::fake([
            'https://api.jimsports.com/v1/product/41494' => Http::response([
                'name' => ['es-ES' => 'Pala'], 'reference' => 'A005829',
                'brand_id' => 89, 'images' => [], 'variants' => [], 'stock' => 20, 'price' => 99.5, 'web' => true,
            ]),
            'https://api.jimsports.com/v1/brands' => Http::response([['id' => 89, 'name' => 'Softee']]),
            'https://api.jimsports.com/v1/products' => Http::response([41494]),
            'https://api.jimsports.com/v1/stock' => Http::response([
                ['product_id' => 41494, 'variant_id' => null, 'stock' => 7.8],
            ]),
        ]);
        $product = app(JimSportsImport::class)->import(41494, $type->id);
        $variant = $product->variants->sole();
        $price = Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(), 'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id, 'price' => 13500, 'min_quantity' => 1,
        ]);
        $other = ProductVariant::factory()->create(['stock' => 42, 'purchasable' => 'always']);

        $count = app(JimSportsStock::class)->sync();

        $this->assertSame(1, $count);
        $this->assertSame(7, $variant->fresh()->stock);
        $this->assertSame(42, $other->fresh()->stock);
        $this->assertSame('always', $other->fresh()->purchasable);
        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 9950]);
        $this->assertSame(13500, $price->fresh()->price->value);
    }

    public function test_failed_stock_sync_disables_only_linked_supplier_stock(): void
    {
        $this->prepareCatalog();
        $linked = ProductVariant::factory()->create(['stock' => 8, 'purchasable' => 'in_stock']);
        $other = ProductVariant::factory()->create(['stock' => 42, 'purchasable' => 'always']);
        DB::table('jim_sports_variant_links')->insert([
            'supplier_product_id' => 41494, 'supplier_variant_key' => 'simple', 'variant_id' => $linked->id,
        ]);
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([41494]),
            'https://api.jimsports.com/v1/stock' => Http::response([], 200),
        ]);

        try {
            app(JimSportsStock::class)->sync();
            $this->fail('Se esperaba un error al recibir un listado vacío.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('stock', $exception->getMessage());
        }

        $this->assertSame(0, $linked->fresh()->stock);
        $this->assertSame(42, $other->fresh()->stock);
        $this->assertSame('always', $other->fresh()->purchasable);
    }

    public function test_stock_sync_checks_published_products_individually_but_uses_the_stock_feed_for_drafts(): void
    {
        $this->prepareCatalog();
        $published = ProductVariant::factory()->create(['stock' => 1]);
        $published->product->update(['status' => 'published']);
        $draft = ProductVariant::factory()->create(['stock' => 1]);
        $draft->product->update(['status' => 'draft']);
        DB::table('jim_sports_variant_links')->insert([
            ['supplier_product_id' => 100, 'supplier_variant_key' => 'simple', 'variant_id' => $published->id],
            ['supplier_product_id' => 200, 'supplier_variant_key' => 'simple', 'variant_id' => $draft->id],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100, 200]),
            'https://api.jimsports.com/v1/stock' => Http::response([
                ['product_id' => 100, 'variant_id' => null, 'stock' => 2],
                ['product_id' => 200, 'variant_id' => null, 'stock' => 4],
            ]),
            'https://api.jimsports.com/v1/product/100' => Http::response(['web' => true, 'variants' => []]),
        ]);

        app(JimSportsStock::class)->sync();

        $this->assertSame(2, $published->fresh()->stock);
        $this->assertSame(4, $draft->fresh()->stock);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/product/200'));
    }

    public function test_a_removed_supplier_variant_is_not_sellable_even_if_stock_feed_contains_it(): void
    {
        $this->prepareCatalog();
        $available = ProductVariant::factory()->create(['stock' => 5]);
        $removed = ProductVariant::factory()->create(['product_id' => $available->product_id, 'stock' => 5]);
        DB::table('jim_sports_variant_links')->insert([
            ['supplier_product_id' => 298, 'supplier_variant_key' => '16521', 'variant_id' => $available->id],
            ['supplier_product_id' => 298, 'supplier_variant_key' => '25831', 'variant_id' => $removed->id],
        ]);
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([298]),
            'https://api.jimsports.com/v1/product/298' => Http::response(['web' => true, 'variants' => [['id' => 16521]]]),
            'https://api.jimsports.com/v1/stock' => Http::response([
                ['product_id' => 298, 'variant_id' => 16521, 'stock' => 4],
                ['product_id' => 298, 'variant_id' => 25831, 'stock' => 9],
            ]),
        ]);

        app(JimSportsStock::class)->sync();

        $this->assertSame(4, $available->fresh()->stock);
        $this->assertSame(0, $removed->fresh()->stock);
        $this->assertSame('in_stock', $removed->fresh()->purchasable);
    }

    public function test_removed_or_non_web_products_are_unpublished_and_not_automatically_republished(): void
    {
        $this->prepareCatalog();
        $hidden = ProductVariant::factory()->create(['stock' => 8, 'purchasable' => 'in_stock']);
        $removed = ProductVariant::factory()->create(['stock' => 8, 'purchasable' => 'in_stock']);
        $other = ProductVariant::factory()->create(['stock' => 42]);
        $hidden->product->update(['status' => 'published']);
        $removed->product->update(['status' => 'published']);
        $other->product->update(['status' => 'published']);
        DB::table('jim_sports_variant_links')->insert([
            ['supplier_product_id' => 100, 'supplier_variant_key' => 'simple', 'variant_id' => $hidden->id],
            ['supplier_product_id' => 200, 'supplier_variant_key' => 'simple', 'variant_id' => $removed->id],
        ]);
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::sequence()
                ->push(['web' => false, 'variants' => []])
                ->push(['web' => true, 'variants' => []]),
            'https://api.jimsports.com/v1/stock' => Http::response([
                ['product_id' => 100, 'variant_id' => null, 'stock' => 20],
                ['product_id' => 200, 'variant_id' => null, 'stock' => 20],
            ]),
        ]);

        app(JimSportsStock::class)->sync();

        $this->assertSame('draft', $hidden->product->fresh()->status);
        $this->assertSame('draft', $removed->product->fresh()->status);
        $this->assertSame(0, $hidden->fresh()->stock);
        $this->assertSame(0, $removed->fresh()->stock);
        $this->assertSame('published', $other->product->fresh()->status);
        $this->assertSame(42, $other->fresh()->stock);

        app(JimSportsStock::class)->sync();
        $this->assertSame('draft', $hidden->product->fresh()->status);
        $this->assertSame(20, $hidden->fresh()->stock);
    }

    public function test_products_that_are_not_available_on_the_supplier_website_cannot_be_imported(): void
    {
        $type = $this->prepareCatalog();
        Http::fake(['https://api.jimsports.com/v1/product/298' => Http::response(['web' => false])]);

        try {
            app(JimSportsImport::class)->import(298, $type->id);
            $this->fail('Se esperaba un error al importar un producto no vendible.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('no permite vender', $exception->getMessage());
        }

        $this->assertSame(0, Product::query()->count());
    }

    public function test_imported_images_are_attached_to_the_product_and_the_correct_variant(): void
    {
        $type = $this->prepareCatalog();
        Storage::fake('public');
        Queue::fake([PerformConversionsJob::class]);
        config(['media-library.disk_name' => 'public']);
        $data = $this->supplierProduct();
        $data['images'] = ['https://cdn.b2b.grupojimsports.com/images/main.png'];
        $data['variants'][0]['images'] = ['https://cdn.b2b.grupojimsports.com/images/red.png'];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
        Http::fake([
            'https://api.jimsports.com/v1/product/298' => Http::response($data),
            'https://api.jimsports.com/v1/brands' => Http::response([['id' => 89, 'name' => 'Softee']]),
            'https://api.jimsports.com/v1/attributes' => Http::response([['id' => 34, 'name' => ['es-ES' => 'Color']]]),
            'https://api.jimsports.com/v1/attribute_values' => Http::response([
                ['id' => 3, 'attribute_id' => 34, 'name' => ['es-ES' => 'Rojo']],
                ['id' => 6, 'attribute_id' => 34, 'name' => ['es-ES' => 'Azul']],
            ]),
            'https://cdn.b2b.grupojimsports.com/images/*' => Http::response($png),
        ]);

        $product = app(JimSportsImport::class)->import(298, $type->id);

        $this->assertCount(2, $product->media);
        $this->assertNotNull($product->thumbnail);
        $this->assertCount(1, $product->variants->first()->images);
        $this->assertTrue((bool) $product->variants->first()->images->first()->pivot->primary);
        Storage::disk('public')->assertExists($product->thumbnail->getPathRelativeToRoot());
        Queue::assertPushed(PerformConversionsJob::class);
    }

    public function test_admin_product_list_identifies_only_linked_supplier_products(): void
    {
        $this->prepareCatalog();
        $linked = ProductVariant::factory()->create();
        $other = ProductVariant::factory()->create();
        DB::table('jim_sports_variant_links')->insert([
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $linked->id,
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ListProducts::class)->call('loadTable')
            ->assertCanSeeTableRecords([$linked->product, $other->product])
            ->assertSee('Jim Sports')
            ->assertSee('Sin asignar');
    }

    public function test_non_staff_and_unprivileged_staff_cannot_access_product_import(): void
    {
        $this->prepareCatalog();

        $this->get('/lunar/products')->assertRedirect();
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        Livewire::test(ListProducts::class)->assertActionHidden('importJimSports');
    }

    public function test_admin_is_notified_when_supplier_catalog_cannot_be_loaded(): void
    {
        $type = $this->prepareCatalog();
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        Http::fake(['https://api.jimsports.com/v1/categories' => Http::response([], 503)]);

        Livewire::test(ListProducts::class)->callAction('importJimSports', [
            'category_id' => 10, 'page' => 1, 'product_id' => 298, 'product_type_id' => $type->id,
        ])
            ->assertNotified('No se ha podido completar la operación con Jim Sports');

        $this->assertSame(0, Product::query()->count());
    }

    public function test_reimport_does_not_duplicate_or_overwrite_a_supplier_product(): void
    {
        $type = $this->prepareCatalog();
        Http::fake([
            'https://api.jimsports.com/v1/product/41494' => Http::response([
                'name' => ['es-ES' => 'Pala'], 'reference' => 'A005829',
                'brand_id' => 89, 'images' => [], 'variants' => [], 'stock' => 20, 'price' => 99.5, 'web' => true,
            ]),
            'https://api.jimsports.com/v1/brands' => Http::response([['id' => 89, 'name' => 'Softee']]),
        ]);
        $product = app(JimSportsImport::class)->import(41494, $type->id);
        $product->update(['status' => 'published']);

        try {
            app(JimSportsImport::class)->import(41494, $type->id);
            $this->fail('Se esperaba un error al importar un producto ya vinculado.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ya está importado', $exception->getMessage());
        }

        $this->assertSame(1, Product::query()->count());
        $this->assertSame('published', $product->fresh()->status);
    }

    public function test_publication_requires_a_sale_price_and_current_supplier_availability(): void
    {
        $this->prepareCatalog();
        $variant = ProductVariant::factory()->create(['stock' => 5]);
        $variant->product->update(['status' => 'draft']);
        DB::table('jim_sports_variant_links')->insert([
            'supplier_product_id' => 298, 'supplier_variant_key' => 'simple', 'variant_id' => $variant->id,
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([298]),
            'https://api.jimsports.com/v1/product/298' => Http::sequence()
                ->push(['web' => false, 'variants' => []])
                ->push(['web' => true, 'variants' => []]),
        ]);

        Livewire::test(EditProduct::class, ['record' => $variant->product->id])
            ->callAction('update_status', ['status' => 'published'])->assertHasActionErrors(['status']);
        $this->assertSame('draft', $variant->product->fresh()->status);
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(), 'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id, 'price' => 1500, 'min_quantity' => 1,
        ]);
        Livewire::test(EditProduct::class, ['record' => $variant->product->id])
            ->callAction('update_status', ['status' => 'published'])->assertHasActionErrors(['status']);
        $this->assertSame('draft', $variant->product->fresh()->status);
        Livewire::test(EditProduct::class, ['record' => $variant->product->id])
            ->callAction('update_status', ['status' => 'published'])->assertHasNoErrors();
        $this->assertSame('published', $variant->product->fresh()->status);
    }

    private function prepareCatalog(): ProductType
    {
        config(['services.jim_sports.key' => 'test-key', 'scout.driver' => null]);
        app()->setLocale('es');
        Channel::factory()->create(['default' => true]);
        CustomerGroup::factory()->create(['default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true]);
        Language::factory()->create(['code' => 'es', 'default' => true]);
        TaxClass::factory()->create(['default' => true]);

        return ProductType::factory()->create();
    }

    private function supplierProduct(): array
    {
        return [
            'name' => ['es-ES' => 'Ladrillo'], 'description' => ['es-ES' => 'Material deportivo'],
            'reference' => '24190', 'brand_id' => 89, 'images' => [], 'web' => true,
            'variants' => [
                ['id' => 16521, 'reference' => '24190.003.1', 'attribute_value' => [3], 'stock' => 0, 'price' => null, 'images' => []],
                ['id' => 25831, 'reference' => '24190.006.1', 'attribute_value' => [6], 'stock' => 72, 'price' => null, 'images' => []],
            ],
        ];
    }
}
