<?php

namespace Tests\Feature;

use App\Mail\JimSportsCatalogMail;
use App\Support\JimSportsCatalog;
use App\Support\JimSportsClient;
use App\Support\JimSportsImport;
use App\Support\JimSportsStock;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Channel;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductType;
use Lunar\Models\TaxClass;
use RuntimeException;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Tests\TestCase;

class JimSportsAutomaticImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_initial_catalog_imports_sellable_products_as_drafts_and_sends_one_summary(): void
    {
        $staff = $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100, 200]),
            'https://api.jimsports.com/v1/product/100' => Http::response($this->product(100)),
            'https://api.jimsports.com/v1/product/200' => Http::response(['web' => false]),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        $this->assertSame(1, app(JimSportsCatalog::class)->sync());
        $this->assertSame(0, app(JimSportsCatalog::class)->sync());

        $this->assertDatabaseCount('lunar_products', 1);
        $this->assertSame('draft', Product::query()->sole()->status);
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 100, 'status' => 'imported']);
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 200, 'status' => 'skipped']);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 1);
        $this->assertSame(1, $staff->notifications()->count());
        Mail::assertSent(JimSportsCatalogMail::class, fn (JimSportsCatalogMail $mail): bool => str_contains($mail->title, 'Resumen'));
        Http::assertSentCount(5);
    }

    public function test_mysql_migrations_generate_supported_index_names(): void
    {
        $defaultConnection = DB::getDefaultConnection();
        $connection = DB::connection('mysql');
        try {
            DB::setDefaultConnection('mysql');
            $queries = $connection->pretend(function (): void {
                (require database_path('migrations/2026_12_29_172537_create_jim_sports_catalog_import_tables.php'))->up();
                (require database_path('migrations/2026_12_29_172538_create_notifications_table.php'))->up();
            });
        } finally {
            DB::setDefaultConnection($defaultConnection);
        }
        $sql = implode("\n", array_column($queries, 'query'));
        preg_match_all('/add (?:index|unique|constraint) `([^`]+)`/i', $sql, $matches);

        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $name) {
            $this->assertLessThanOrEqual(64, strlen($name));
        }
    }

    public function test_later_new_product_is_imported_once_and_announced_in_panel_and_email(): void
    {
        $staff = $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::sequence()->push([100])->push([100, 200])->push([100, 200]),
            'https://api.jimsports.com/v1/product/100' => Http::response($this->product(100)),
            'https://api.jimsports.com/v1/product/200' => Http::response($this->product(200)),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        app(JimSportsCatalog::class)->sync();
        app(JimSportsCatalog::class)->sync();
        app(JimSportsCatalog::class)->sync();

        $this->assertDatabaseCount('lunar_products', 2);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 2);
        $this->assertSame(2, $staff->notifications()->count());
        Mail::assertSent(JimSportsCatalogMail::class, 2);
        Mail::assertSent(JimSportsCatalogMail::class, fn (JimSportsCatalogMail $mail): bool => str_contains($mail->messageBody, '200'));
    }

    public function test_initial_import_resumes_in_batches_and_only_sends_summary_after_the_last_batch(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([1, 2, 3, 4, 5, 6]),
            'https://api.jimsports.com/v1/product/*' => fn (Request $request) => Http::response($this->product((int) basename($request->url()))),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        $this->assertSame(5, app(JimSportsCatalog::class)->sync());
        $this->assertDatabaseCount('lunar_products', 5);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 0);
        Mail::assertNothingSent();
        $this->assertSame(1, app(JimSportsCatalog::class)->sync());

        $this->assertDatabaseCount('lunar_products', 6);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 1);
        Mail::assertSent(JimSportsCatalogMail::class, 1);
    }

    public function test_automatic_import_generates_image_conversions_without_a_queue_worker(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Storage::fake('public');
        Queue::fake([PerformConversionsJob::class]);
        config(['media-library.disk_name' => 'public', 'media-library.queue_conversions_by_default' => true]);
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $product = $this->product(100);
        $product['images'] = ['https://cdn.b2b.grupojimsports.com/test.png'];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response($product),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
            'https://cdn.b2b.grupojimsports.com/test.png' => Http::response($png),
        ]);

        app(JimSportsCatalog::class)->sync();

        $media = Product::query()->sole()->media()->sole();
        $this->assertTrue($media->hasGeneratedConversion('small'));
        Storage::disk('public')->assertExists($media->getPathRelativeToRoot('small'));
        Queue::assertNotPushed(PerformConversionsJob::class);
        $this->assertTrue(config('media-library.queue_conversions_by_default'));
    }

    public function test_failed_image_conversion_does_not_leave_product_or_media_files(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Storage::fake('public');
        config(['media-library.disk_name' => 'public']);
        $product = $this->product(100);
        $product['images'] = ['https://cdn.b2b.grupojimsports.com/broken.png'];
        $brokenPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l9sAAAAASUVORK5CYII=');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response($product),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
            'https://cdn.b2b.grupojimsports.com/broken.png' => Http::response($brokenPng),
        ]);

        app(JimSportsCatalog::class)->sync();

        $this->assertDatabaseCount('lunar_products', 0);
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 100, 'status' => 'failed']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_skipped_product_is_imported_and_announced_if_it_becomes_sellable(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::sequence()->push(['web' => false])->push($this->product(100)),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        app(JimSportsCatalog::class)->sync();
        $this->travel(1)->days();
        app(JimSportsCatalog::class)->sync();

        $this->assertDatabaseCount('lunar_products', 1);
        $this->assertSame('draft', Product::query()->sole()->status);
        Mail::assertSent(JimSportsCatalogMail::class, 2);
    }

    public function test_product_removed_during_initial_import_is_skipped_and_imported_if_it_returns(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::sequence()
                ->push([1, 2, 3, 4, 5, 6])->push([1, 2, 3, 4, 5])->push([1, 2, 3, 4, 5, 6]),
            'https://api.jimsports.com/v1/product/*' => fn (Request $request) => Http::response($this->product((int) basename($request->url()))),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        app(JimSportsCatalog::class)->sync();
        app(JimSportsCatalog::class)->sync();
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 6, 'status' => 'absent']);
        $this->assertDatabaseCount('lunar_products', 5);
        app(JimSportsCatalog::class)->sync();

        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 6, 'status' => 'imported']);
        $this->assertDatabaseCount('lunar_products', 6);
        Mail::assertSent(JimSportsCatalogMail::class, 2);
    }

    public function test_changed_api_key_stops_import_before_mixing_catalogs(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response(['web' => false]),
        ]);
        app(JimSportsCatalog::class)->sync();
        config(['services.jim_sports.key' => 'another-test-key']);

        try {
            app(JimSportsCatalog::class)->sync();
            $this->fail('Se esperaba impedir mezclar catálogos con claves distintas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('clave de Jim Sports ha cambiado', $exception->getMessage());
        }

        $this->assertDatabaseCount('jim_sports_catalog_items', 1);
        Http::assertSentCount(2);
    }

    public function test_failed_product_is_retried_after_other_products_and_reported_in_the_summary(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100, 200]),
            'https://api.jimsports.com/v1/product/100' => Http::sequence()->push('temporarily unavailable', 503)->push($this->product(100)),
            'https://api.jimsports.com/v1/product/200' => Http::response($this->product(200)),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);

        app(JimSportsCatalog::class)->sync();
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 100, 'status' => 'failed']);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 0);
        app(JimSportsCatalog::class)->sync();
        Mail::assertSent(JimSportsCatalogMail::class, fn (JimSportsCatalogMail $mail): bool => str_contains($mail->messageBody, 'error: 1'));
        $this->travel(1)->hours();
        app(JimSportsCatalog::class)->sync();

        $this->assertDatabaseCount('lunar_products', 2);
        $this->assertDatabaseHas('jim_sports_catalog_items', ['supplier_product_id' => 100, 'status' => 'imported']);
        Mail::assertSent(JimSportsCatalogMail::class, 2);
    }

    public function test_changed_api_key_blocks_manual_import_and_existing_supplier_stock(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response($this->product(100)),
            'https://api.jimsports.com/v1/brands' => Http::response([]),
        ]);
        app(JimSportsCatalog::class)->sync();
        $variant = Product::query()->sole()->variants()->sole();
        config(['services.jim_sports.key' => 'another-test-key']);

        try {
            app(JimSportsStock::class)->sync();
            $this->fail('Se esperaba impedir sincronizar con una clave distinta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('clave de Jim Sports ha cambiado', $exception->getMessage());
        }
        try {
            app(JimSportsImport::class)->import(200, (int) ProductType::query()->sole()->id);
            $this->fail('Se esperaba impedir importar con una clave distinta.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('clave de Jim Sports ha cambiado', $exception->getMessage());
        }

        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertDatabaseCount('lunar_products', 1);
        Http::assertSentCount(3);
    }

    public function test_email_is_delivered_even_if_panel_delivery_fails_and_panel_is_retried(): void
    {
        $staff = $this->prepareCatalog();
        $staff->forceDelete();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response(['web' => false]),
        ]);

        app(JimSportsCatalog::class)->sync();
        Mail::assertSent(JimSportsCatalogMail::class, 1);
        $this->assertDatabaseHas('jim_sports_catalog_alerts', ['panel_sent_at' => null]);
        $staff = Staff::factory()->create(['admin' => true]);
        app(JimSportsCatalog::class)->sync();

        $this->assertSame(1, $staff->notifications()->count());
        Mail::assertSent(JimSportsCatalogMail::class, 1);
    }

    public function test_failed_email_is_retained_and_retried_after_fifteen_minutes(): void
    {
        $staff = $this->prepareCatalog();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response(['web' => false]),
        ]);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('Correo no disponible.'));
        Mail::shouldReceive('getDefaultDriver')->andReturn('array');

        app(JimSportsCatalog::class)->sync();
        $this->assertSame(1, $staff->notifications()->count());
        $this->assertDatabaseHas('jim_sports_catalog_alerts', ['email_sent_at' => null]);
        Mail::fake();
        app(JimSportsCatalog::class)->sync();
        Mail::assertNothingSent();
        $this->travel(15)->minutes();
        app(JimSportsCatalog::class)->sync();

        Mail::assertSent(JimSportsCatalogMail::class, 1);
        $this->assertSame(1, $staff->notifications()->count());
        $this->assertNotNull(DB::table('jim_sports_catalog_alerts')->value('email_sent_at'));
    }

    public function test_disabled_import_does_not_contact_jim_sports(): void
    {
        config(['services.jim_sports.auto_import' => false]);
        Http::fake();

        $this->assertSame(0, app(JimSportsCatalog::class)->sync());

        $this->assertDatabaseCount('jim_sports_catalog_items', 0);
        Http::assertNothingSent();
    }

    public function test_empty_supplier_catalog_is_rejected_without_recording_a_completed_import(): void
    {
        $this->prepareCatalog();
        Http::preventStrayRequests();
        Http::fake(['https://api.jimsports.com/v1/products' => Http::response([])]);

        try {
            app(JimSportsCatalog::class)->sync();
            $this->fail('Se esperaba rechazar un catálogo vacío.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('catálogo de Jim Sports está vacío', $exception->getMessage());
        }

        $this->assertDatabaseCount('jim_sports_catalog_state', 0);
        $this->assertDatabaseCount('jim_sports_catalog_items', 0);
        $this->assertDatabaseCount('jim_sports_catalog_alerts', 0);
        Http::assertSentCount(1);
    }

    public function test_status_command_reports_initial_progress_and_pending_alerts(): void
    {
        $this->prepareCatalog();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.jimsports.com/v1/products' => Http::response([100]),
            'https://api.jimsports.com/v1/product/100' => Http::response(['web' => false]),
        ]);
        app(JimSportsCatalog::class)->sync();

        $this->artisan('jim-sports:catalog-status')
            ->expectsOutput('Importación automática: activada')
            ->expectsOutput('Carga inicial: revisada')
            ->expectsOutput('No vendibles: 1')
            ->expectsOutput('Correos pendientes: 0')
            ->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_failed_requests_are_counted_towards_the_supplier_rate_limit(): void
    {
        config(['services.jim_sports.key' => 'test-key']);
        RateLimiter::clear('jim-sports-api');
        Http::preventStrayRequests();
        Http::fake(['https://api.jimsports.com/v1/products' => Http::response([], 503)]);

        for ($i = 0; $i < 50; $i++) {
            try {
                app(JimSportsClient::class)->get('products');
                $this->fail('Se esperaba un error de Jim Sports.');
            } catch (RequestException) {
            }
        }
        try {
            app(JimSportsClient::class)->get('products');
            $this->fail('Se esperaba alcanzar el límite de peticiones.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('límite de consultas', $exception->getMessage());
        }

        Http::assertSentCount(50);
    }

    private function prepareCatalog(): Staff
    {
        config([
            'services.jim_sports.key' => 'test-key',
            'services.jim_sports.auto_import' => true,
            'services.jim_sports.product_type' => 'test',
            'services.order_notification_email' => 'store@example.test',
            'scout.driver' => null,
        ]);
        app()->setLocale('es');
        Channel::factory()->create(['default' => true]);
        CustomerGroup::factory()->create(['default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true]);
        Language::factory()->create(['code' => 'es', 'default' => true]);
        TaxClass::factory()->create(['default' => true]);
        ProductType::factory()->create(['name' => 'test']);

        return Staff::factory()->create(['admin' => true]);
    }

    private function product(int $id): array
    {
        return [
            'name' => ['es-ES' => 'Producto '.$id],
            'reference' => 'SKU-'.$id,
            'images' => [],
            'variants' => [],
            'stock' => 5,
            'price' => null,
            'web' => true,
        ];
    }
}
