<?php

namespace Tests\Feature;

use App\Livewire\Admin\ProductVariantsWidget;
use App\Livewire\Admin\VariantProfit;
use App\Livewire\CategoryLandingPage;
use App\Livewire\CheckoutPage;
use App\Livewire\CollectionPage;
use App\Livewire\Components\AddToCart;
use App\Livewire\Components\Cart as CartComponent;
use App\Livewire\Components\MinimumOrderBar;
use App\Livewire\Components\QuoteRequest;
use App\Livewire\Home;
use App\Livewire\ProductPage;
use App\Livewire\SearchPage;
use App\Mail\OrderAdminNotificationMail;
use App\Mail\OrderConfirmationMail;
use App\Mail\QuoteRequestAdminMail;
use App\Models\DesignQuote;
use App\Pipelines\AddPersonalizationPrice;
use App\Support\DesignQuoteMail;
use App\Support\ManageDesignQuotes;
use App\Support\OrderConfirmationEmails;
use App\Support\ProductPersonalization;
use Database\Seeders\ProductPersonalizationSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\OrderResource\Pages\Components\OrderItemsTable;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\EditProduct;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductPricing;
use Lunar\Admin\Filament\Resources\ProductResource\Pages\ManageProductVariants;
use Lunar\Admin\Filament\Resources\ProductVariantResource\Pages\ManageVariantPricing;
use Lunar\Admin\Models\Staff;
use Lunar\DataTypes\Price as PriceValue;
use Lunar\DataTypes\ShippingOption;
use Lunar\Exceptions\Carts\CartException;
use Lunar\Facades\CartSession;
use Lunar\Facades\ShippingManifest;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\Toggle;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\AttributeGroup;
use Lunar\Models\Brand;
use Lunar\Models\Cart;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Discount;
use Lunar\Models\Language;
use Lunar\Models\Order;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxRate;
use Lunar\Models\TaxRateAmount;
use Lunar\Models\TaxZone;
use Lunar\Pipelines\CartLine\GetUnitPrice;
use Lunar\Shipping\Models\ShippingMethod;
use Lunar\Shipping\Models\ShippingRate;
use Lunar\Shipping\Models\ShippingZone;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_unknown_pages_show_the_branded_error_with_a_way_back_to_the_store(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant(), 3);

        foreach (['/pagina-que-no-existe', '/products/producto-retirado', '/categorias/no-existe'] as $brokenLink) {
            $this->get($brokenLink)->assertNotFound()
                ->assertSee('Balón fuera')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('action="'.route('search.view').'"', false)
                ->assertSee(route('category.view', 'futbol'))
                ->assertSee('Running shoes');
        }
    }

    public function test_missing_records_in_the_admin_panel_show_the_error_without_the_storefront_cart(): void
    {
        $this->prepareStorefront();
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');

        $this->get('/lunar/orders/999999')->assertNotFound()
            ->assertSee('Balón fuera')
            ->assertDontSee('Abrir mi bolsa');
    }

    public function test_unknown_pages_requested_as_json_return_a_json_error(): void
    {
        $this->getJson('/pagina-que-no-existe')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_shipping_schedule_is_translated_into_spanish(): void
    {
        app()->setLocale('es');

        $this->assertSame('Horario de disponibilidad', __('lunarpanel.shipping::shippingmethod.form.schedule.label'));
        $this->assertSame('Lunes', __('lunarpanel.shipping::shippingmethod.form.schedule.days.monday'));
        $this->assertSame('Domingo', __('lunarpanel.shipping::shippingmethod.form.schedule.days.sunday'));
        $this->assertSame('Desde', __('lunarpanel.shipping::shippingmethod.form.schedule.from.label'));
        $this->assertSame('Hasta', __('lunarpanel.shipping::shippingmethod.form.schedule.to.label'));
        $this->assertSame('Peso mínimo', __('lunarpanel.shipping::shippingmethod.form.min_weight.label'));
        $this->assertSame('Nombre', __('lunarpanel.shipping::shippingmethod.form.name.label'));
        $this->assertSame('Sincronizar precios', __('lunarpanel::currency.table.sync_prices.label'));
        $this->assertSame('Clientes', __('lunarpanel::discount.relationmanagers.customers.title'));
        $this->assertSame('Borrador', __('lunarpanel::product.tabs.draft'));
        $this->assertSame('Añadir regla', __('lunarpanel.shipping::discounts.shipping_discount.form.methods.add_label'));
        $this->assertSame('Activado', __('lunarpanel.shipping::relationmanagers.shipping_rates.table.enabled.label'));
        $this->assertSame('No se ha podido cargar.', __('filament::loading.error'));
    }

    public function test_catalog_shows_only_published_available_products(): void
    {
        $this->prepareStorefront();
        $visible = $this->variant('Visible shoes');
        $this->variant('Draft shoes')->product->update(['status' => 'draft']);
        $hidden = $this->variant('Hidden shoes')->product;
        $hidden->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);
        $private = $this->variant('Private shoes')->product;
        $private->customerGroups()->updateExistingPivot(CustomerGroup::getDefault()->id, [
            'enabled' => false, 'visible' => false,
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Visible shoes')
            ->assertDontSee('Draft shoes')
            ->assertDontSee('Hidden shoes')
            ->assertDontSee('Private shoes');
        $this->get(route('product.view', $visible->product->defaultUrl->slug))->assertOk();
        $this->get(route('product.view', $hidden->defaultUrl->slug))->assertNotFound();
        $this->get(route('product.view', $private->defaultUrl->slug))->assertNotFound();
    }

    public function test_product_structured_data_reflects_out_of_stock_variants(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 0, 'purchasable' => 'in_stock']);

        $this->get(route('product.view', $variant->product->defaultUrl->slug))
            ->assertOk()
            ->assertSee('https://schema.org/OutOfStock')
            ->assertDontSee('https://schema.org/InStock');
    }

    public function test_search_finds_translated_names_and_skus_without_a_search_service(): void
    {
        $this->prepareStorefront();
        Language::factory()->create(['code' => 'es', 'default' => false]);
        $variant = $this->variant('Running shoes');
        $variant->product->update(['attribute_data' => [
            'name' => new TranslatedText(['en' => 'Running shoes', 'es' => 'Zapatillas de fútbol']),
        ]]);
        $variant->update(['sku' => 'SPORT-123']);
        $this->variant('Tennis racket');
        $this->variant('Draft running shoes')->product->update(['status' => 'draft']);

        $this->get('/search?term=Running')
            ->assertOk()->assertSee('Running shoes')->assertDontSee('Tennis racket')
            ->assertDontSee('Draft running shoes');
        $this->get('/search?term=SPORT-123')->assertOk()->assertSee('Running shoes');
        $this->get(route('search.view', ['term' => 'Zapatillas de fútbol']))
            ->assertOk()->assertSee('Running shoes')->assertDontSee('Tennis racket');
        $this->get('/search?term=missing')->assertOk()->assertSee('No hemos encontrado productos.');
    }

    public function test_search_finds_names_and_skus_with_case_sensitive_database_comparisons(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant('BALON SOFTEE HAND');
        $variant->update(['sku' => 'SPECIAL-123']);
        $this->variant('Tennis racket');

        DB::statement('PRAGMA case_sensitive_like = ON');
        try {
            foreach (['hand', 'special-123'] as $term) {
                $this->get(route('search.view', ['term' => $term]))
                    ->assertOk()->assertSee('BALON SOFTEE HAND')->assertDontSee('Tennis racket');
            }
        } finally {
            DB::statement('PRAGMA case_sensitive_like = OFF');
        }
    }

    #[TestWith(['futbol'])]
    #[TestWith(['Fútbol'])]
    #[TestWith(['football'])]
    public function test_search_finds_category_products_without_duplicates_or_unavailable_products(string $term): void
    {
        $this->prepareStorefront();
        Language::factory()->create(['code' => 'es', 'default' => false]);
        $category = Collection::factory()->create(['attribute_data' => [
            'name' => new TranslatedText(['en' => 'Football', 'es' => 'Fútbol']),
        ]]);
        $category->defaultUrl->update(['slug' => 'futbol']);
        $otherCategory = Collection::factory()->create(['attribute_data' => [
            'name' => new Text('Football / Fútbol / futbol'),
        ]]);
        $first = $this->variant('Match shirt')->product;
        $second = $this->variant('Training shorts')->product;
        $draft = $this->variant('Draft shirt')->product;
        $draft->update(['status' => 'draft']);
        $hidden = $this->variant('Hidden shirt')->product;
        $hidden->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);
        $private = $this->variant('Private shirt')->product;
        $private->customerGroups()->updateExistingPivot(CustomerGroup::getDefault()->id, [
            'enabled' => false, 'visible' => false,
        ]);
        $category->products()->attach([$first->id, $second->id, $draft->id, $hidden->id, $private->id]);
        $otherCategory->products()->attach($first);
        $this->variant('Tennis racket');

        $this->get(route('search.view', ['term' => $term]))
            ->assertOk()->assertSee('2 productos')
            ->assertSee('Match shirt')->assertSee('Training shorts')
            ->assertDontSee('Tennis racket')->assertDontSee('Draft shirt')
            ->assertDontSee('Hidden shirt')->assertDontSee('Private shirt');
    }

    public function test_collection_lists_only_available_products_and_hides_unavailable_collections(): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Sports')]]);
        $collection->products()->attach($this->variant('Visible ball')->product);
        $draft = $this->variant('Draft ball')->product;
        $draft->update(['status' => 'draft']);
        $collection->products()->attach($draft);

        $this->get(route('collection.view', $collection->defaultUrl->slug))
            ->assertOk()->assertSee('Visible ball')->assertDontSee('Draft ball');

        $collection->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);
        $this->get(route('collection.view', $collection->defaultUrl->slug))->assertNotFound();
    }

    public function test_home_categories_link_to_their_landings_even_without_visible_collections(): void
    {
        $this->prepareStorefront();
        $padel = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $padel->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);

        $response = $this->get('/')->assertOk();
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $section = '//*[@id="home-categories-title"]/ancestor::section[1]';

        $this->assertSame(7, $xpath->query($section.'//h3')->length);
        foreach (['Fútbol' => 'futbol', 'Pádel' => 'padel', 'Atletismo' => 'atletismo', 'Baloncesto' => 'baloncesto', 'Balonmano' => 'balonmano', 'Running' => 'running', 'Voleibol' => 'voleibol'] as $name => $slug) {
            $this->assertSame(route('category.view', $slug), $xpath->query($section.'//a[.//h3[text()="'.$name.'"]]')->item(0)->getAttribute('href'));
        }
    }

    #[TestWith(['/'])]
    #[TestWith(['/search'])]
    #[TestWith(['/aviso-legal'])]
    #[TestWith(['/pagina-que-no-existe'])]
    #[TestWith(['/checkout'])]
    public function test_storefront_pages_are_covered_by_the_loader_until_they_are_ready(string $url): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());

        $this->get($url)->assertSeeInOrder(['<html lang="es" data-page-loading>', '<div class="page-loader"', '<main'], false);
    }

    public function test_home_highlights_personalized_sportswear_and_service_in_toledo(): void
    {
        $this->prepareStorefront();

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Proveedor de Material Deportivo y Ropa Deportiva al por Mayor en Toledo | '.config('app.name').'</title>', false)
            ->assertSee('escuelas y clubes de pádel, otros deportes')
            ->assertSee('La Puebla de Montalbán')
            ->assertSee('toda la provincia de Toledo')
            ->assertSee('por teléfono, videollamada o en reuniones presenciales')
            ->assertSee(route('category.view', 'padel'));
    }

    public function test_padel_and_personalization_pages_describe_local_service(): void
    {
        $this->prepareStorefront();

        $this->get(route('category.view', 'padel'))
            ->assertOk()
            ->assertSee('<title>Ropa de pádel personalizada en Toledo | '.config('app.name').'</title>', false)
            ->assertSee('escuelas y clubes de pádel de toda la provincia de Toledo')
            ->assertSee('La Puebla de Montalbán');

        $this->get(route('category.view', 'personalizacion'))
            ->assertOk()
            ->assertSee('<title>Equipación deportiva personalizada en Toledo | '.config('app.name').'</title>', false)
            ->assertSee('escuelas deportivas y clubes de la provincia de Toledo')
            ->assertSee('por teléfono, videollamada o reuniones presenciales');
    }

    public function test_category_landings_and_listings_only_show_their_own_products(): void
    {
        $this->prepareStorefront();
        $categories = [
            'futbol' => ['Fútbol', 'Balón exclusivo', 'Equipación y ropa de fútbol', 'Descubre nuestra selección de ropa y equipación de fútbol para entrenar y disfrutar de cada partido.'],
            'padel' => ['Pádel', 'Pala exclusiva', 'Ropa de pádel personalizada en Toledo', 'Equipación de pádel personalizada para escuelas y clubes de toda la provincia de Toledo, con atención personal para tu proyecto.'],
            'atletismo' => ['Atletismo', 'Zapatillas exclusivas', 'Ropa y equipación de atletismo', 'Descubre nuestra selección de ropa y equipación de atletismo para entrenar y avanzar a tu propio ritmo.'],
            'balonmano' => ['Balonmano', 'Balón de balonmano exclusivo', 'Ropa y equipación de balonmano', 'Descubre nuestra selección de ropa, balones y equipación de balonmano para entrenar y competir en equipo.'],
            'running' => ['Running', 'Camiseta de running exclusiva', 'Ropa y equipación de running', 'Descubre nuestra selección de ropa y equipación de running para entrenar y disfrutar de cada kilómetro.'],
            'voleibol' => ['Voleibol', 'Balón de voleibol exclusivo', 'Ropa y equipación de voleibol', 'Descubre nuestra selección de ropa, balones y equipación de voleibol para cada entrenamiento y partido.'],
        ];

        foreach ($categories as $slug => [$name, $productName]) {
            $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text($name)]]);
            $collection->products()->attach($this->variant($productName)->product);
            $categories[$slug][] = $collection;
        }

        $draft = $this->variant('Producto en borrador')->product;
        $draft->update(['status' => 'draft']);
        $categories['padel'][4]->products()->attach($draft);

        foreach ($categories as $slug => [$name, $productName, $title, $description, $collection]) {
            $landing = $this->get(route('category.view', $slug))
                ->assertOk()
                ->assertSee('<title>'.$title.' | '.config('app.name').'</title>', false)
                ->assertSee('content="'.$description.'"', false)
                ->assertSee($productName)
                ->assertDontSee('Producto en borrador')
                ->assertSee(route('collection.view', $collection->defaultUrl->slug));
            $listing = $this->get(route('collection.view', $collection->defaultUrl->slug))
                ->assertOk()->assertSee($productName);

            foreach ($categories as $otherSlug => [, $otherProduct]) {
                if ($otherSlug !== $slug) {
                    $landing->assertDontSee($otherProduct);
                    $listing->assertDontSee($otherProduct);
                }
            }
        }
    }

    public function test_category_landing_does_not_expose_products_from_hidden_collections(): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $collection->products()->attach($this->variant('Pala oculta')->product);
        $collection->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);

        $this->get(route('category.view', 'padel'))
            ->assertOk()
            ->assertSee('Estamos preparando nuestra selección de Pádel.')
            ->assertDontSee('Pala oculta')
            ->assertDontSee(route('collection.view', $collection->defaultUrl->slug));
        $this->get(route('category.view', 'desconocida'))->assertNotFound();
    }

    #[TestWith(['futbol'])]
    #[TestWith(['padel'])]
    #[TestWith(['atletismo'])]
    #[TestWith(['baloncesto'])]
    #[TestWith(['balonmano'])]
    #[TestWith(['running'])]
    #[TestWith(['voleibol'])]
    #[TestWith(['personalizacion'])]
    public function test_category_pages_render_the_application_faq_configuration(string $category): void
    {
        $this->prepareStorefront();

        $this->withoutExceptionHandling()->get(route('category.view', $category))
            ->assertOk();
    }

    public function test_category_pages_show_only_their_own_faqs_after_the_products(): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Fútbol')]]);
        $collection->products()->attach($this->variant('Camiseta del club')->product);
        config([
            'category_faqs.futbol' => [
                ['question' => '¿Cómo encuentro mi equipación de fútbol?', 'answer' => 'Puedes filtrar por talla y color.'],
                ['question' => '¿Dónde veo el precio?', 'answer' => 'En la ficha de cada producto.'],
            ],
            'category_faqs.padel' => [
                ['question' => '¿Qué equipación de pádel hay?', 'answer' => 'Consulta los productos de esta categoría.'],
            ],
        ]);

        $response = $this->get(route('category.view', 'futbol'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $this->assertSame(2, $xpath->query('//*[@aria-labelledby="category-faqs-title"]//details/summary')->length);
        $response->assertSeeInOrder([
            'Camiseta del club',
            'Preguntas frecuentes sobre Fútbol',
            '¿Cómo encuentro mi equipación de fútbol?',
            'Puedes filtrar por talla y color.',
            '¿Dónde veo el precio?',
            'En la ficha de cada producto.',
        ])->assertDontSee('¿Qué equipación de pádel hay?');

        $this->get(route('category.view', 'padel'))->assertOk()
            ->assertSee('¿Qué equipación de pádel hay?')
            ->assertSee('Consulta los productos de esta categoría.')
            ->assertDontSee('¿Cómo encuentro mi equipación de fútbol?');
    }

    public function test_category_pages_hide_the_faq_section_when_no_questions_are_configured(): void
    {
        $this->prepareStorefront();
        config(['category_faqs.futbol' => []]);

        $this->get(route('category.view', 'futbol'))->assertOk()
            ->assertDontSee('id="category-faqs-title"', false);
    }

    public function test_category_faq_questions_and_answers_are_escaped(): void
    {
        $this->prepareStorefront();
        config(['category_faqs.futbol' => [[
            'question' => '<script>alert("question")</script>',
            'answer' => '<img src=x onerror=alert("answer")>',
        ]]]);

        $this->get(route('category.view', 'futbol'))->assertOk()
            ->assertSee('<script>alert("question")</script>')
            ->assertSee('<img src=x onerror=alert("answer")>')
            ->assertDontSee('<script>alert("question")</script>', false)
            ->assertDontSee('<img src=x onerror=alert("answer")>', false);
    }

    #[TestWith([CategoryLandingPage::class])]
    #[TestWith([SearchPage::class])]
    public function test_product_listings_filter_by_brand_and_price_and_sort_products(string $componentClass): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $cheaper = $this->variant('Pala economica');
        $moreExpensive = $this->variant('Pala premium');
        $brand = Brand::factory()->create(['name' => 'Marca de pádel']);
        $cheaper->product->update(['brand_id' => $brand->id]);
        $cheaper->prices()->update(['price' => 1000]);
        $moreExpensive->prices()->update(['price' => 3000]);
        $collection->products()->attach([$cheaper->product_id, $moreExpensive->product_id]);

        Livewire::test($componentClass, $componentClass === CategoryLandingPage::class ? ['category' => 'padel'] : [])
            ->set('sort', 'price_asc')
            ->assertSeeInOrder(['Pala economica', 'Pala premium'])
            ->set('sort', 'price_desc')
            ->assertSeeInOrder(['Pala premium', 'Pala economica'])
            ->set('sort', 'name_asc')
            ->assertSeeInOrder(['Pala economica', 'Pala premium'])
            ->set('sort', 'name_desc')
            ->assertSeeInOrder(['Pala premium', 'Pala economica'])
            ->set('brand', (string) $brand->id)
            ->assertSee('Pala economica')
            ->assertDontSee('Pala premium')
            ->set('brand', '')
            ->set('minPrice', '20')
            ->assertSee('Pala premium')
            ->assertDontSee('Pala economica')
            ->assertSee('1 producto')
            ->set('minPrice', '')
            ->set('maxPrice', '15')
            ->assertSee('Pala economica')
            ->assertDontSee('Pala premium');
    }

    public function test_category_price_sort_uses_one_lowest_price_for_products_with_multiple_variants(): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $first = $this->variant('Pala con variantes');
        $second = $this->variant('Pala intermedia');
        $first->prices()->update(['price' => 3000]);
        $second->prices()->update(['price' => 2000]);
        $extraVariant = ProductVariant::factory()->create([
            'product_id' => $first->product_id,
            'tax_class_id' => TaxClass::getDefault()->id,
        ]);
        Price::factory()->create([
            'priceable_type' => $extraVariant->getMorphClass(),
            'priceable_id' => $extraVariant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 1000,
            'min_quantity' => 1,
        ]);
        $collection->products()->attach([$first->product_id, $second->product_id]);
        $sortQueries = [];
        DB::listen(function ($event) use (&$sortQueries): void {
            if (str_contains($event->sql, 'COALESCE((')) {
                $sortQueries[] = $event->sql;
            }
        });

        Livewire::test(CategoryLandingPage::class, ['category' => 'padel'])
            ->set('sort', 'price_asc')
            ->assertSeeInOrder(['Pala con variantes', 'Pala intermedia'])
            ->set('sort', 'price_desc')
            ->assertSeeInOrder(['Pala intermedia', 'Pala con variantes']);

        $this->assertCount(2, $sortQueries);
        foreach ($sortQueries as $sortQuery) {
            $this->assertMatchesRegularExpression('/\blimit\s+1\s*\)/i', $sortQuery);
        }
    }

    #[TestWith([CategoryLandingPage::class])]
    #[TestWith([SearchPage::class])]
    public function test_product_listings_filter_by_variant_options_stock_offers_and_personalization(string $componentClass): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $personalized = $this->variant('Camiseta personalizada');
        $unavailable = $this->variant('Camiseta agotada');
        $unavailable->update(['stock' => 0]);
        $unavailable->prices()->update(['compare_price' => 1000]);
        $personalized->prices()->update(['price' => 2000, 'compare_price' => 3000]);
        $attributes = $personalized->product->attribute_data->all();
        $attributes['personalizacion_espalda_nombre'] = new Toggle(true);
        $personalized->product->update(['attribute_data' => $attributes]);

        $size = ProductOption::factory()->create([
            'handle' => 'size',
            'name' => ['en' => 'Talla'],
            'label' => ['en' => 'Talla'],
        ]);
        $sizeValue = ProductOptionValue::factory()->create([
            'product_option_id' => $size->id,
            'name' => ['en' => 'M'],
        ]);
        $personalized->values()->attach($sizeValue);
        $collection->products()->attach([$personalized->product_id, $unavailable->product_id]);

        $component = Livewire::test($componentClass, $componentClass === CategoryLandingPage::class ? ['category' => 'padel'] : [])
            ->set('optionFilters.'.$size->id, (string) $sizeValue->id)
            ->assertSee('Camiseta personalizada')
            ->assertDontSee('Camiseta agotada')
            ->set('optionFilters.'.$size->id, '')
            ->set('offersOnly', true)
            ->assertSee('Camiseta personalizada')
            ->assertDontSee('Camiseta agotada')
            ->set('offersOnly', false)
            ->set('availableOnly', true)
            ->assertSee('Camiseta personalizada')
            ->assertDontSee('Camiseta agotada')
            ->set('personalizableOnly', true)
            ->assertSee('Camiseta personalizada')
            ->assertDontSee('Camiseta agotada');
    }

    #[TestWith([CategoryLandingPage::class])]
    #[TestWith([SearchPage::class])]
    public function test_product_filters_merge_equivalent_options_and_match_all_products(string $componentClass): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Fútbol')]]);
        $colorOptions = [];
        $colorValues = [];
        $sizeOptions = [];
        $sizeValues = [];

        foreach ([
            ['Camiseta roja', 'Color', 'Rojo', 'M'],
            ['Pantalón rojo', ' COLOR ', ' rojo ', 'L'],
            ['Camiseta azul', 'Color', 'Azul', 'M'],
        ] as [$name, $colorLabel, $colorName, $sizeName]) {
            $variant = $this->variant($name);
            $collection->products()->attach($variant->product_id);
            $colorOptions[] = $color = ProductOption::factory()->create([
                'name' => ['en' => 'Color'], 'label' => ['en' => $colorLabel], 'shared' => false,
            ]);
            $sizeOptions[] = $size = ProductOption::factory()->create([
                'name' => ['en' => 'Talla'], 'label' => ['en' => 'Talla'], 'shared' => false,
            ]);
            $colorValues[] = $colorValue = ProductOptionValue::factory()->create([
                'product_option_id' => $color->id, 'name' => ['en' => $colorName],
            ]);
            $sizeValues[] = $sizeValue = ProductOptionValue::factory()->create([
                'product_option_id' => $size->id, 'name' => ['en' => $sizeName],
            ]);
            $variant->values()->attach([$colorValue->id, $sizeValue->id]);
        }

        $component = Livewire::test($componentClass, $componentClass === CategoryLandingPage::class ? ['category' => 'futbol'] : []);
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$component->html(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $filters = '//select[starts-with(@id, "category-option-")]';
        $this->assertSame(2, $xpath->query($filters)->length);
        $this->assertSame(1, $xpath->query($filters.'/option[text()="Rojo"]')->length);
        $this->assertSame(1, $xpath->query($filters.'/option[text()="M"]')->length);
        $this->assertSame(1, $xpath->query($filters.'/option[text()="L"]')->length);
        $this->assertSame(1, $xpath->query($filters.'/option[text()="Azul"]')->length);

        $component->set('optionFilters.'.$colorOptions[0]->id, (string) $colorValues[0]->id)
            ->assertSee('Camiseta roja')->assertSee('Pantalón rojo')->assertDontSee('Camiseta azul')
            ->set('optionFilters.'.$sizeOptions[0]->id, (string) $sizeValues[1]->id)
            ->assertSee('Pantalón rojo')->assertDontSee('Camiseta roja')->assertDontSee('Camiseta azul')
            ->call('clearFilters')
            ->assertSee('3 productos')
            ->set('optionFilters.'.$colorOptions[0]->id, (string) $colorValues[2]->id)
            ->assertSee('Camiseta azul')->assertDontSee('Camiseta roja')->assertDontSee('Pantalón rojo');
    }

    public function test_category_landing_paginates_all_products_instead_of_limiting_the_selection(): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);

        for ($number = 1; $number <= 13; $number++) {
            $name = $number === 1 ? 'Pala primera' : 'Pala número '.$number;
            $collection->products()->attach($this->variant($name)->product);
        }

        Livewire::test(CategoryLandingPage::class, ['category' => 'padel'])
            ->assertSee('13 productos')
            ->assertDontSee('Pala primera')
            ->call('setPage', 2)
            ->assertSee('Pala primera');
    }

    #[TestWith([CategoryLandingPage::class])]
    #[TestWith([CollectionPage::class])]
    #[TestWith([SearchPage::class])]
    public function test_product_listings_default_to_twelve_and_allow_changing_page_size(string $componentClass): void
    {
        $this->prepareStorefront();
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Fútbol')]]);
        for ($number = 1; $number <= 25; $number++) {
            $collection->products()->attach($this->variant('Producto '.$number)->product_id);
        }
        $this->variant('Artículo ajeno');
        $draft = $this->variant('Producto borrador')->product;
        $draft->update(['status' => 'draft']);
        $collection->products()->attach($draft);
        $parameters = match ($componentClass) {
            CategoryLandingPage::class => ['category' => 'futbol'],
            CollectionPage::class => ['slug' => $collection->defaultUrl->slug],
            SearchPage::class => ['term' => 'Producto'],
        };
        $viewKey = $componentClass === SearchPage::class ? 'results' : 'products';

        Livewire::test($componentClass, $parameters)
            ->assertSee('wire:model.live="perPage"', false)
            ->assertViewHas($viewKey, fn (LengthAwarePaginator $products): bool => $products->count() === 12
                && $products->total() === 25 && $products->hasPages())
            ->call('setPage', 2)
            ->assertViewHas($viewKey, fn (LengthAwarePaginator $products): bool => $products->currentPage() === 2)
            ->set('perPage', '24')
            ->assertViewHas($viewKey, fn (LengthAwarePaginator $products): bool => $products->count() === 24
                && $products->currentPage() === 1 && $products->hasPages())
            ->set('perPage', '48')
            ->assertViewHas($viewKey, fn (LengthAwarePaginator $products): bool => $products->count() === 25
                && ! $products->hasPages())
            ->set('perPage', '12')
            ->call('setPage', 2)
            ->set('perPage', 'all')
            ->assertViewHas($viewKey, fn (LengthAwarePaginator $products): bool => $products->count() === 25
                && $products->total() === 25 && $products->currentPage() === 1 && ! $products->hasPages())
            ->assertDontSee('Artículo ajeno')
            ->assertDontSee('Producto borrador');
    }

    public function test_showing_all_products_handles_empty_results_and_page_query_parameters(): void
    {
        $this->prepareStorefront();

        Livewire::withQueryParams(['perPage' => 'all', 'page' => 2])
            ->test(SearchPage::class)
            ->assertSet('perPage', 'all')
            ->assertViewHas('results', fn (LengthAwarePaginator $products): bool => $products->count() === 0
                && $products->total() === 0 && $products->currentPage() === 1 && ! $products->hasPages())
            ->assertSee('No hemos encontrado productos.');
    }

    public function test_product_listings_reject_unsupported_page_sizes(): void
    {
        $this->prepareStorefront();

        $this->get(route('search.view', ['perPage' => '0']))->assertUnprocessable();
    }

    public function test_home_shows_at_most_six_random_visible_products(): void
    {
        $this->prepareStorefront();
        for ($number = 1; $number <= 8; $number++) {
            $this->variant('Producto '.$number);
        }
        $this->variant('Producto borrador')->product->update(['status' => 'draft']);
        $queries = [];
        DB::listen(function ($event) use (&$queries): void {
            $queries[] = $event->sql;
        });

        Livewire::test(Home::class)
            ->assertViewHas('products', fn (EloquentCollection $products): bool => $products->count() === 6)
            ->assertDontSee('Producto borrador');

        $this->assertNotEmpty(array_filter($queries, fn (string $query): bool => str_contains($query, 'RANDOM()')));
    }

    public function test_search_filters_remain_scoped_to_the_term_and_clearing_keeps_the_term_and_page_size(): void
    {
        $this->prepareStorefront();
        $cheaper = $this->variant('Camiseta club');
        $cheaper->prices()->update(['price' => 1000]);
        $premium = $this->variant('Camiseta entrenamiento');
        $premium->prices()->update(['price' => 3000]);
        $other = $this->variant('Pantalón ajeno');
        $other->product->update(['brand_id' => Brand::factory()->create(['name' => 'Marca ajena'])->id]);

        Livewire::test(SearchPage::class, ['term' => 'Camiseta'])
            ->assertSee('Solo disponibles')->assertSee('Personalizables')
            ->assertDontSee('Marca ajena')
            ->set('perPage', '24')
            ->call('setPage', 2)
            ->set('minPrice', '25')
            ->assertViewHas('results', fn (LengthAwarePaginator $products): bool => $products->currentPage() === 1
                && $products->total() === 1)
            ->assertSee('Camiseta entrenamiento')->assertDontSee('Camiseta club')
            ->call('clearFilters')
            ->assertSet('term', 'Camiseta')->assertSet('perPage', '24')
            ->assertSee('Camiseta entrenamiento')->assertSee('Camiseta club')
            ->assertDontSee('Pantalón ajeno');
    }

    public function test_collection_pagination_stays_within_the_category(): void
    {
        $this->prepareStorefront();
        $padel = Collection::factory()->create(['attribute_data' => ['name' => new Text('Pádel')]]);
        $football = Collection::factory()->create(['attribute_data' => ['name' => new Text('Fútbol')]]);

        for ($i = 1; $i <= 25; $i++) {
            $padel->products()->attach($this->variant('Pala '.$i)->product);
        }
        $football->products()->attach($this->variant('Balón de otra categoría')->product);

        Livewire::test(CollectionPage::class, ['slug' => $padel->defaultUrl->slug])
            ->call('setPage', 3)
            ->assertSee('Pala 25')
            ->assertDontSee('Balón de otra categoría');
    }

    public function test_missing_catalog_urls_return_not_found(): void
    {
        $this->prepareStorefront();

        $this->get('/products/missing')->assertNotFound();
        $this->get('/collections/missing')->assertNotFound();
        $this->get('/search')->assertOk()->assertSee('No hemos encontrado productos.');
    }

    public function test_public_storefront_pages_render_seo_metadata_and_canonicals(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant('SEO shoes');

        $this->get('/')
            ->assertOk()
            ->assertSee('<title>Proveedor de Material Deportivo y Ropa Deportiva al por Mayor en Toledo | ', false)
            ->assertSee('<link rel="canonical" href="'.route('home').'"', false)
            ->assertSee('<meta name="robots" content="index, follow">', false);

        $this->get(route('category.view', 'futbol'))
            ->assertOk()
            ->assertSee('<title>Equipación y ropa de fútbol | ', false)
            ->assertSee('<link rel="canonical" href="'.route('category.view', 'futbol').'"', false);

        $this->get(route('product.view', $variant->product->defaultUrl->slug))
            ->assertOk()
            ->assertSee('<title>SEO shoes | ', false)
            ->assertSee('<link rel="canonical" href="'.route('product.view', $variant->product->defaultUrl->slug).'"', false)
            ->assertSee('"@type":"Product"', false);

        $this->get('/search?term=SEO')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<link rel="canonical" href="'.route('search.view').'"', false);
    }

    public function test_sitemap_lists_visible_catalog_and_category_pages(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant('Sitemap shoes');
        $collection = Collection::factory()->create(['attribute_data' => ['name' => new Text('Sitemap collection')]]);
        $collection->products()->attach($variant->product);

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee(route('home'), false)
            ->assertSee(route('category.view', 'futbol'), false)
            ->assertSee(route('category.view', 'balonmano'), false)
            ->assertSee(route('category.view', 'running'), false)
            ->assertSee(route('category.view', 'voleibol'), false)
            ->assertSee(route('legal-notice.view'), false)
            ->assertSee(route('privacy-policy.view'), false)
            ->assertSee(route('cookie-policy.view'), false)
            ->assertSee(route('purchase-terms.view'), false)
            ->assertSee(route('shipping-policy.view'), false)
            ->assertSee(route('returns.view'), false)
            ->assertSee(route('collection.view', $collection->defaultUrl->slug), false)
            ->assertSee(route('product.view', $variant->product->defaultUrl->slug), false);

        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee('Disallow: /checkout', false)
            ->assertSee('Sitemap: '.route('sitemap'), false);
    }

    public function test_incomplete_products_and_missing_option_combinations_do_not_crash(): void
    {
        $this->prepareStorefront();
        $product = Product::factory()->create(['attribute_data' => ['name' => new Text('Coming soon')]]);
        $this->get(route('product.view', $product->defaultUrl->slug))
            ->assertOk()->assertSee('Esta combinación no está disponible.');

        $variant = $this->variant('Option shoes');
        $option = ProductOption::factory()->create();
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id]);
        $variant->values()->attach($value);

        Livewire::test(ProductPage::class, ['slug' => $variant->product->defaultUrl->slug])
            ->set('selectedOptionValues', [$option->id => 99999])
            ->assertSee('Esta combinación no está disponible.');
    }

    public function test_product_description_renders_safe_rich_text_and_removes_scripts(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $attributes = $variant->product->attribute_data->all();
        $attributes['description'] = new Text(
            '<p>Balón de <strong>cuero</strong>.</p><table><thead><tr><th>Composición</th></tr></thead><tbody><tr><td>EVA, PU</td></tr></tbody></table><script>alert("xss")</script>'
        );
        $variant->product->update(['attribute_data' => $attributes]);

        Livewire::test(ProductPage::class, ['slug' => $variant->product->defaultUrl->slug])
            ->assertSee('<p>Balón de <strong>cuero</strong>.</p>', false)
            ->assertSee('<table>', false)
            ->assertSee('<td>EVA, PU</td>', false)
            ->assertDontSee('<script', false)
            ->assertDontSee('alert("xss")', false);
    }

    #[TestWith([[], '', '', ''])]
    #[TestWith([['medium' => true], 'medium', 'medium', ''])]
    #[TestWith([['large' => true, 'medium' => true, 'small' => true], 'large', 'medium', 'small'])]
    public function test_product_images_use_available_conversions_or_the_original(
        array $generatedConversions,
        string $mainConversion,
        string $cardConversion,
        string $thumbnailConversion,
    ): void {
        $this->prepareStorefront();
        Storage::fake('public');
        Queue::fake([PerformConversionsJob::class]);
        config([
            'media-library.queue_conversions_by_default' => true,
            'media-library.queue_conversions_after_database_commit' => false,
        ]);
        $product = $this->variant()->product;
        $image = $product->addMedia(UploadedFile::fake()->image('running-shoes.png'))
            ->withCustomProperties(['primary' => true])
            ->toMediaCollection('images', 'public');
        $image->update(['generated_conversions' => $generatedConversions]);

        $this->get(route('product.view', $product->defaultUrl->slug))
            ->assertOk()
            ->assertSeeInOrder([
                'src="'.$image->getUrl($mainConversion).'"',
                'aria-label="Imágenes del producto"',
                'src="'.$image->getUrl($thumbnailConversion).'"',
            ], false);
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('src="'.$image->getUrl($cardConversion).'"', false);

        Storage::disk('public')->assertExists($image->getPathRelativeToRoot());
        Queue::assertPushed(PerformConversionsJob::class);
    }

    public function test_adding_a_product_uses_lunar_inventory_rules_and_session_cart(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 0, 'purchasable' => 'always']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->set('quantity', 2)->call('addToCart')
            ->assertHasNoErrors()->assertDispatched('add-to-cart');

        $this->assertDatabaseHas('lunar_cart_lines', [
            'cart_id' => CartSession::current()->id,
            'purchasable_id' => $variant->id,
            'quantity' => 2,
        ]);
    }

    #[TestWith([false, 'search.view'])]
    #[TestWith([true, 'checkout.view'])]
    public function test_purchase_buttons_add_the_product_before_navigating(bool $checkout, string $destination): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')
            ->call('addToCart', $checkout)
            ->assertHasNoErrors()->assertRedirect(route($destination));

        $line = CartSession::current()->lines->sole();
        $this->assertSame('ANA', data_get($line->meta, 'personalization.options.back_name.value'));
        $this->assertSame(2200, $line->subTotal->value);
    }

    public function test_purchase_buttons_do_not_navigate_when_validation_fails(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])
            ->call('startGarmentList')
            ->call('addToCart', true)->assertHasErrors('garments.0.name')->assertNoRedirect();

        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_selection_summary_updates_for_quantity_and_personalization(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest', 'front_sponsor']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertSet('garments.0.variant', $variant->id)
            ->call('removeGarment', 0)
            ->assertSee('Añade una prenda para calcular el importe.')
            ->call('addGarment')->call('addGarment')
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest', 'front_sponsor'])
            ->assertSee(['2 unidades', 'Precio web con IVA', '€40.00', 'Personalización con IVA', '€4.00', 'Total prendas con IVA', '€44.00'])
            ->set('garments.0.variant', 999999)
            ->assertSee('No se puede calcular el importe. Revisa las tallas y cantidades o contacta con la tienda.');
    }

    public function test_selection_prices_include_the_cart_tax_zone_for_each_personalized_garment(): void
    {
        $this->prepareStorefront();
        $zone = TaxZone::factory()->create(['default' => false]);
        $rate = TaxRate::factory()->create(['tax_zone_id' => $zone->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 10]);
        CartSession::manager()->setTaxZone($zone);
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name', 'front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertSee('€22.00')
            ->assertSee('+€2.20 / prenda')
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'front_crest'])
            ->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.1.name', 'LUIS')
            ->assertSee(['2 unidades', 'Precio web con IVA', '€44.00', 'Personalización con IVA', '€8.80', 'Total prendas con IVA', '€52.80', '€26.40', 'IVA incluido'])
            ->assertDontSee('sin IVA')
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(5280, CartSession::current()->total->value);
    }

    public function test_selection_summary_rounds_tax_for_the_full_cart_line(): void
    {
        $this->prepareStorefront();
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 21]);
        $variant = $this->variant();
        $variant->prices()->update(['price' => 101]);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('quantity', 3)
            ->assertSee('€3.67')
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(367, CartSession::current()->total->value);
    }

    public function test_selection_summary_rounds_tax_for_identical_personalized_garments_together(): void
    {
        $this->prepareStorefront();
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 21]);
        $variant = $this->variant();
        $variant->prices()->update(['price' => 102]);
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])
            ->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.1.name', 'ANA')
            ->assertSee('€7.31')
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(731, CartSession::current()->total->value);
    }

    public function test_identical_personalized_garments_use_the_cart_quantity_price(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 1500,
            'min_quantity' => 2,
        ]);
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])
            ->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.1.name', 'ANA')
            ->assertSee(['€30.00', '€4.00', '€34.00'])
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(3400, CartSession::current()->total->value);
    }

    public function test_selection_summary_does_not_add_tax_twice_to_tax_inclusive_prices(): void
    {
        $this->prepareStorefront();
        config(['lunar.pricing.stored_inclusive_of_tax' => true]);
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 21]);
        $variant = $this->variant();

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertSee(['Precio web con IVA', '€20.00', 'Total prendas con IVA'])
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(2000, CartSession::current()->total->value);
    }

    public function test_selection_summary_uses_the_price_for_the_selected_quantity(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 1500,
            'min_quantity' => 2,
        ]);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('quantity', 2)
            ->assertSee(['€30.00', '€0.00'])
            ->call('addToCart', true)->assertHasNoErrors();

        $this->assertSame(3000, CartSession::current()->subTotal->value);
    }

    public function test_personalization_attributes_can_be_installed_idempotently(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();

        $this->seed(ProductPersonalizationSeeder::class);
        $this->seed(ProductPersonalizationSeeder::class);

        $attributes = $variant->product->productType->productAttributes()
            ->whereIn('handle', array_column(ProductPersonalization::OPTIONS, 'handle'))->get();
        $this->assertCount(7, $attributes);
        $this->assertTrue($attributes->every(fn ($attribute) => $attribute->type === Toggle::class));
    }

    public function test_staff_can_enable_personalization_in_the_product_editor(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->seed(ProductPersonalizationSeeder::class);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(EditProduct::class, ['record' => $variant->product_id])
            ->assertSee('Personalización')
            ->assertSee('Espalda - Nombre del jugador')
            ->fillForm(['attribute_data.personalizacion_espalda_nombre' => true])
            ->call('save')->assertHasNoErrors();

        $this->assertTrue($variant->product->fresh()->attribute_data->get('personalizacion_espalda_nombre')->getValue());
    }

    public function test_purchase_cost_and_margins_are_saved_per_variant_for_all_euro_prices(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $otherVariant = ProductVariant::factory()->create([
            'product_id' => $variant->product_id,
            'tax_class_id' => $variant->tax_class_id,
        ]);
        Price::factory()->create([
            'priceable_type' => $otherVariant->getMorphClass(),
            'priceable_id' => $otherVariant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 10000,
            'min_quantity' => 1,
        ]);
        $variant->basePrices()->first()->update(['price' => 10000]);
        $group = CustomerGroup::factory()->create(['name' => 'Club']);
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'customer_group_id' => $group->id,
            'price' => 8000,
            'min_quantity' => 1,
        ]);
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'customer_group_id' => null,
            'price' => 5000,
            'min_quantity' => 5,
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $profit = Livewire::test(VariantProfit::class, ['variantId' => $variant->id])
            ->assertSee('No disponible')
            ->set('purchaseCost', '60.00')
            ->call('saveCost')->assertHasNoErrors()
            ->assertSee('40,00 %')
            ->assertSee('25,00 %')
            ->assertSee('-20,00 %')
            ->assertSee('Club');

        $variant->basePrices()->first()->update(['price' => 12000]);
        $profit->call('refreshPrices')->assertSee('50,00 %');

        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 6000]);
        Livewire::test(VariantProfit::class, ['variantId' => $otherVariant->id])->assertSee('No disponible');
        $singleVariant = $this->variant('Single size');
        Livewire::test(ManageProductPricing::class, ['record' => $singleVariant->product_id])->assertSee('Precio de compra y margen');
        Livewire::test(ManageVariantPricing::class, ['record' => $variant->id])->assertSee('Precio de compra y margen');
    }

    public function test_purchase_cost_validation_and_zero_sale_price(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->basePrices()->first()->update(['price' => 0]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');

        Livewire::test(VariantProfit::class, ['variantId' => $variant->id])
            ->set('purchaseCost', '-1')->call('saveCost')->assertHasErrors('purchaseCost')
            ->set('purchaseCost', '1.999')->call('saveCost')->assertHasErrors('purchaseCost')
            ->set('purchaseCost', '0')->call('saveCost')->assertHasNoErrors()
            ->assertSee('No disponible');

        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 0]);

        Livewire::test(VariantProfit::class, ['variantId' => $variant->id])
            ->set('purchaseCost', '')->call('saveCost')->assertHasNoErrors();
        $this->assertDatabaseMissing('variant_purchase_costs', ['variant_id' => $variant->id]);
    }

    public function test_purchase_cost_is_not_accessible_without_staff_permission(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();

        Livewire::test(VariantProfit::class, ['variantId' => $variant->id])->assertForbidden();

        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        Livewire::test(VariantProfit::class, ['variantId' => $variant->id])->assertForbidden();
    }

    public function test_variant_table_saves_costs_and_shows_margin(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '4']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($value);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ManageProductVariants::class, ['record' => $variant->product_id])
            ->assertSee('Compra sin IVA (€)')->assertSee('Margen');
        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('variants.0.price', '100.00')
            ->set('variants.0.purchase_cost', '60.00')
            ->assertSee('40,00 %')
            ->callAction('saveVariants')->assertHasNoErrors();

        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 6000]);
        $this->assertSame(10000, $variant->fresh()->basePrices->first()->price->value);
        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product->fresh()])
            ->assertSet('variants.0.purchase_cost', '60.00')->assertSee('40,00 %');
    }

    public function test_variant_table_creates_a_sale_price_when_an_imported_variant_has_none(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->basePrices()->delete();
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => 'Única']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($value);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('variants.0.price', '19.99')
            ->set('variants.0.purchase_cost', '10.00')
            ->callAction('saveVariants')->assertHasNoErrors();

        $this->assertDatabaseHas('lunar_prices', [
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 1999,
            'min_quantity' => 1,
        ]);
        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 1000]);
    }

    public function test_variant_table_saves_purchase_cost_for_new_sizes(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $existing = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '4']]);
        ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '5']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($existing);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('configuredOptions.0.option_values.1.enabled', true)
            ->call('updateConfiguredOptions')
            ->set('variants.0.purchase_cost', '12.00')
            ->set('variants.1.purchase_cost', '15.00')
            ->callAction('saveVariants')->assertHasNoErrors();

        $newVariant = $variant->product->variants()->where('id', '!=', $variant->id)->firstOrFail();
        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $variant->id, 'cost' => 1200]);
        $this->assertDatabaseHas('variant_purchase_costs', ['variant_id' => $newVariant->id, 'cost' => 1500]);
    }

    public function test_variant_table_rejects_invalid_costs_without_changing_prices(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '4']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($value);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('variants.0.price', '100.00')
            ->set('variants.0.purchase_cost', '-1')
            ->callAction('saveVariants')->assertHasErrors(['variants.0.purchase_cost']);

        $this->assertSame(2000, $variant->fresh()->basePrices->first()->price->value);
        $this->assertDatabaseMissing('variant_purchase_costs', ['variant_id' => $variant->id]);
    }

    public function test_variant_table_does_not_update_another_products_variant(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $otherVariant = $this->variant('Another product');
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '4']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($value);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('variants.0.variant_id', $otherVariant->id)
            ->set('variants.0.purchase_cost', '60.00')
            ->mountAction('saveVariants')->assertForbidden();

        $this->assertDatabaseMissing('variant_purchase_costs', ['variant_id' => $otherVariant->id]);
    }

    public function test_variant_table_rolls_back_if_lunar_cannot_save_a_variant(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $option = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $value = ProductOptionValue::factory()->create(['product_option_id' => $option->id, 'name' => ['en' => '4']]);
        $variant->product->productOptions()->attach($option, ['position' => 1]);
        $variant->values()->attach($value);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $widget = Livewire::test(ProductVariantsWidget::class, ['record' => $variant->product])
            ->set('variants.0.sku', 'changed')
            ->set('variants.0.purchase_cost', '60.00')
            ->set('variants.0.values', ['Talla' => 'No existe']);
        $variant->basePrices()->delete();
        $transactionLevel = DB::transactionLevel();
        $failure = null;
        try {
            $widget->callAction('saveVariants');
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $this->assertInstanceOf(\ErrorException::class, $failure);
        $this->assertSame($transactionLevel, DB::transactionLevel());
        $this->assertNotSame('changed', $variant->fresh()->sku);
        $this->assertDatabaseMissing('lunar_prices', [
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'min_quantity' => 1,
        ]);
        $this->assertDatabaseMissing('variant_purchase_costs', ['variant_id' => $variant->id]);
    }

    public function test_product_editor_preserves_translated_description_tables_after_saving(): void
    {
        $this->prepareStorefront();
        Language::factory()->create(['code' => 'es', 'default' => false]);
        $variant = $this->variant();
        $group = AttributeGroup::factory()->create(['attributable_type' => Product::morphName()]);
        $attribute = Attribute::factory()->create([
            'attribute_group_id' => $group->id,
            'attribute_type' => Product::morphName(),
            'handle' => 'description',
            'type' => TranslatedText::class,
            'configuration' => ['richtext' => true],
        ]);
        $variant->product->productType->mappedAttributes()->syncWithoutDetaching([$attribute->id]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $document = [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Descripción']]],
                ['type' => 'table', 'content' => [
                    ['type' => 'tableRow', 'content' => [
                        ['type' => 'tableHeader', 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Material']]],
                        ]],
                        ['type' => 'tableCell', 'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Cuero']]],
                        ]],
                    ]],
                ]],
            ],
        ];

        Livewire::test(EditProduct::class, ['record' => $variant->product_id])
            ->set('data.attribute_data.description.en', $document)
            ->set('data.attribute_data.description.es', '<p>Texto en español</p>')
            ->call('save')->assertHasNoErrors();

        $description = $variant->product->fresh()->translateAttribute('description', 'en');
        $this->assertStringContainsString('<table>', $description);
        $this->assertStringContainsString('<th', $description);
        $this->assertStringContainsString('<td', $description);
        $this->assertStringContainsString('Cuero', $description);
        $this->assertSame('<p>Texto en español</p>', $variant->product->fresh()->translateAttribute('description', 'es'));

        Livewire::test(EditProduct::class, ['record' => $variant->product_id])
            ->assertSet('data.attribute_data.description.en', $description)
            ->call('save')->assertHasNoErrors();

        $this->assertStringContainsString('<table>', $variant->product->fresh()->translateAttribute('description', 'en'));
    }

    public function test_personalization_options_render_valid_values_and_can_be_added_to_the_cart(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest', 'front_sponsor', 'back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertSee('value="front_crest" wire:model.live="selection"', false)
            ->assertSee('value="front_sponsor" wire:model.live="selection"', false)
            ->assertSee('value="back_name" wire:model.live="selection"', false)
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest', 'front_sponsor'])
            ->call('startGarmentList')
            ->assertSee('+€2.00 / prenda')
            ->assertSee('€22.00')
            ->assertSee('wire:model="images.front_crest"', false)
            ->assertSee('wire:model="images.front_sponsor"', false)
            ->set('selection', ['front_crest', 'front_sponsor', 'back_name'])
            ->assertSee('€24.00')
            ->assertSee('wire:model="garments.0.name"', false)
            ->set('garments.0.name', 'ANA')
            ->call('addToCart')->assertHasNoErrors()->assertDispatched('add-to-cart');

        $cart = CartSession::current();
        $this->assertSame(2400, $cart->subTotal->value);
        $this->assertSame('ANA', data_get($cart->lines->sole()->meta, 'personalization.options.back_name.value'));
        $this->assertTrue(data_get($cart->lines->sole()->meta, 'personalization.no_returns_accepted'));
    }

    public function test_personalized_products_require_accepting_the_no_returns_conditions(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertDontSee('Entiendo que los productos personalizados', false)
            ->set('selection', ['back_name'])->set('garments.0.name', 'ANA')
            ->assertSee('Entiendo que los productos personalizados', false)
            ->assertSee(route('personalized-returns.view'), false)
            ->call('addToCart')->assertHasErrors(['acceptsNoReturns' => 'accepted'])
            ->assertSee(AddToCart::NO_RETURNS_MESSAGE)->assertNotDispatched('add-to-cart');

        $this->assertTrue(CartSession::current()?->lines->isEmpty() ?? true);
    }

    public function test_products_without_personalization_do_not_require_accepting_the_no_returns_conditions(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->call('addToCart')->assertHasNoErrors()->assertDispatched('add-to-cart');

        $this->assertNull(data_get(CartSession::current()->lines->sole()->meta, 'personalization'));
    }

    public function test_legal_pages_are_reachable_and_linked_in_the_footer(): void
    {
        $this->prepareStorefront();

        $pages = [
            'legal-notice.view' => 'Aviso legal',
            'privacy-policy.view' => 'Política de privacidad',
            'cookie-policy.view' => 'Política de cookies',
            'purchase-terms.view' => 'Condiciones de compra',
            'shipping-policy.view' => 'Envíos y entregas',
            'returns.view' => 'Devoluciones y desistimiento',
        ];

        foreach ($pages as $routeName => $heading) {
            $this->get(route($routeName))->assertOk()->assertSee($heading);
        }

        $footer = $this->get(route('legal-notice.view'))->assertOk();

        foreach (array_keys($pages) as $routeName) {
            $footer->assertSee(route($routeName), false);
        }
    }

    public function test_returns_page_explains_withdrawal_and_custom_product_exception(): void
    {
        $this->prepareStorefront();

        $this->get(route('returns.view'))->assertOk()
            ->assertSee('14 días naturales')
            ->assertSee('artículo 103.c');
    }

    public function test_configured_personalization_price_is_used_in_the_selection_and_cart(): void
    {
        $this->prepareStorefront();
        config(['personalization.zone_price_cents' => 250]);
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 21]);
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name', 'back_number', 'front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertSee('+€3.03 / prenda')
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'back_number', 'front_crest'])
            ->set('garments.0.name', 'ANA')->set('garments.0.number', '07')
            ->assertSee(['€24.20', '€6.05', '€30.25'])
            ->call('addToCart')->assertHasNoErrors();

        $cart = CartSession::current();
        $this->assertSame(2500, $cart->subTotal->value);
        $this->assertSame(3025, $cart->total->value);
        Livewire::test(CheckoutPage::class)->assertSee('Recargo de personalización: €5.00 por prenda');
    }

    public function test_personalization_price_rejects_negative_configuration(): void
    {
        config(['personalization.zone_price_cents' => -1]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('El precio de personalización por zona no puede ser negativo.');

        ProductPersonalization::price(['back_name' => []], 100);
    }

    public function test_personalization_costs_once_per_zone_per_item_and_is_saved_in_order(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create(['tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => 21]);
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        $this->enablePersonalization($variant, ['back_name', 'back_number', 'front_crest', 'front_sponsor', 'right_sleeve']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'back_number', 'front_crest', 'front_sponsor', 'right_sleeve'])
            ->call('startGarmentList')->call('addGarment')
            ->set('garments.0.name', 'GARCÍA')->set('garments.1.name', 'GARCÍA')
            ->set('garments.0.number', '07')->set('garments.1.number', '07')
            ->assertSee(['+€2.42 / prenda', '€31.46', '€48.40', '€14.52', '€62.92'])
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->set('personalizationNotes', 'Consultar diseño adicional')
            ->call('addToCart')->assertHasNoErrors();

        $cart = CartSession::current();
        $line = $cart->lines->first();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');
        Storage::disk('local')->assertExists($path);
        $this->assertSame(2600, $line->unitPrice->value);
        $this->assertSame(5200, $cart->subTotal->value);
        $this->assertSame(1092, $cart->taxTotal->value);
        $this->assertSame(6292, $cart->total->value);
        $cart->updateLine($line->id, 2);

        Livewire::test(CheckoutPage::class)
            ->assertSee('GARCÍA')->assertSee('imagen pendiente de envío')
            ->assertSee('Recargo de personalización: €6.00 por prenda')
            ->assertSee('€26.00')
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->call('checkout')->assertHasNoErrors();

        $order = Order::query()->sole();
        $orderLine = $order->lines->first();
        $this->assertSame(9438, $order->total->value);
        $this->assertSame('07', data_get($orderLine->meta, 'personalization.options.back_number.value'));
        $this->assertSame($path, data_get($orderLine->meta, 'personalization.options.front_crest.file'));
        $this->assertSame('Consultar diseño adicional', data_get($orderLine->meta, 'personalization.notes'));
    }

    public function test_personalized_orders_are_blocked_when_the_pricing_pipeline_is_missing(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        config(['lunar.cart.pipelines.cart_lines' => [GetUnitPrice::class]]);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')
            ->call('addToCart')->assertHasErrors('selection')
            ->assertSee('La personalización no está disponible en este momento. Contacta con la tienda.');
        $this->assertDatabaseCount('lunar_cart_lines', 0);

        config(['lunar.cart.pipelines.cart_lines' => [
            AddPersonalizationPrice::class,
            GetUnitPrice::class,
        ]]);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')
            ->call('addToCart')->assertHasErrors('selection');
        $this->assertDatabaseCount('lunar_cart_lines', 0);

        config(['lunar.cart.pipelines.cart_lines' => [
            GetUnitPrice::class,
            AddPersonalizationPrice::class,
        ]]);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')
            ->call('addToCart')->assertHasNoErrors();

        config(['lunar.cart.pipelines.cart_lines' => [GetUnitPrice::class]]);
        Livewire::test(CheckoutPage::class)
            ->assertHasErrors('checkout')
            ->call('checkout')->assertHasErrors('checkout')
            ->assertSee('La personalización no está disponible en este momento. Contacta con la tienda.');
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_multiple_garments_can_have_different_variants_names_and_numbers_with_shared_images(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        $otherVariant = ProductVariant::factory()->create([
            'product_id' => $variant->product_id,
            'tax_class_id' => TaxClass::getDefault()->id,
            'stock' => 10,
            'purchasable' => 'in_stock',
            'shippable' => false,
        ]);
        Price::factory()->create([
            'priceable_type' => $otherVariant->getMorphClass(),
            'priceable_id' => $otherVariant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 3000,
            'min_quantity' => 1,
        ]);
        $this->enablePersonalization($variant, ['back_name', 'back_number', 'front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'back_number', 'front_crest'])
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('startGarmentList')->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.0.number', '07')
            ->set('garments.1.variant', $otherVariant->id)
            ->set('garments.1.name', 'LUIS')->set('garments.1.number', '12')
            ->call('addGarment')
            ->set('garments.2.name', 'MARIA')->set('garments.2.number', '3')
            ->assertSee('€24.00')
            ->assertSee('€34.00')
            ->assertSee(['3 unidades', 'Precio web con IVA', '€70.00', 'Personalización con IVA', '€12.00', 'Total prendas con IVA', '€82.00'])
            ->call('addToCart')->assertHasNoErrors()->assertDispatched('add-to-cart');

        $cart = CartSession::current();
        $this->assertCount(3, $cart->lines);
        $this->assertSame(8200, $cart->subTotal->value);
        $first = $cart->lines->firstWhere('purchasable_id', $variant->id);
        $second = $cart->lines->firstWhere('purchasable_id', $otherVariant->id);
        $this->assertSame('ANA', data_get($first->meta, 'personalization.options.back_name.value'));
        $this->assertSame('07', data_get($first->meta, 'personalization.options.back_number.value'));
        $this->assertSame('LUIS', data_get($second->meta, 'personalization.options.back_name.value'));
        $this->assertSame('12', data_get($second->meta, 'personalization.options.back_number.value'));
        $firstPath = data_get($first->meta, 'personalization.options.front_crest.file');
        $secondPath = data_get($second->meta, 'personalization.options.front_crest.file');
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertExists([$firstPath, $secondPath]);
        $this->assertSame('MARIA', data_get($cart->lines->last()->meta, 'personalization.options.back_name.value'));

        $cart->setBillingAddress($this->address());
        $order = $cart->createOrder();
        $this->assertCount(3, $order->lines);
        $this->assertSame(['ANA', 'LUIS', 'MARIA'], $order->lines->map(
            fn ($line) => data_get($line->meta, 'personalization.options.back_name.value')
        )->all());
    }

    public function test_multiple_garments_reject_other_products_and_insufficient_combined_stock(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 1]);
        $otherProductVariant = $this->variant('Another product');
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])
            ->call('startGarmentList')->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.1.name', 'LUIS')
            ->set('garments.1.variant', $otherProductVariant->id)
            ->call('addToCart')->assertHasErrors('garments.1.variant')
            ->assertSee('Selecciona una talla disponible de este producto.')
            ->set('garments.1.variant', $variant->id)
            ->call('addToCart')->assertHasErrors('garments')
            ->assertSee('No hay existencias suficientes para todas las unidades de esta talla.');

        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_personalizable_products_require_a_garment_before_purchase(bool $checkout): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->assertDontSee('wire:model.live="quantity"', false)
            ->assertSet('garments', [['variant' => $variant->id, 'name' => '', 'number' => '']])
            ->call('removeGarment', 0)
            ->call('addToCart', $checkout)
            ->assertHasErrors('garments')
            ->assertDispatched('garment-required')
            ->assertSee('Falta completar algunos datos')
            ->assertNoRedirect();

        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_personalizable_garments_are_limited_to_selected_color(): void
    {
        $this->prepareStorefront();
        Storage::fake('public');
        Queue::fake([PerformConversionsJob::class]);
        $white = $this->variant();
        $red = ProductVariant::factory()->create([
            'product_id' => $white->product_id,
            'tax_class_id' => TaxClass::getDefault()->id,
            'stock' => 10,
            'purchasable' => 'in_stock',
        ]);
        Price::factory()->create([
            'priceable_type' => $red->getMorphClass(),
            'priceable_id' => $red->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => 2000,
            'min_quantity' => 1,
        ]);
        $color = ProductOption::factory()->create(['name' => ['en' => 'Colour', 'es' => 'Color']]);
        $size = ProductOption::factory()->create(['name' => ['en' => 'Talla']]);
        $whiteValue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'name' => ['en' => 'Blanco']]);
        $redValue = ProductOptionValue::factory()->create(['product_option_id' => $color->id, 'name' => ['en' => 'Rojo']]);
        $sizeValue = ProductOptionValue::factory()->create(['product_option_id' => $size->id, 'name' => ['en' => 'M']]);
        $white->values()->attach([$whiteValue->id, $sizeValue->id]);
        $red->values()->attach([$redValue->id, $sizeValue->id]);
        $redImage = $red->product->addMedia(UploadedFile::fake()->image('red.png'))
            ->toMediaCollection('images', 'public');
        $red->images()->attach($redImage);
        $this->enablePersonalization($white, ['back_name']);

        Livewire::test(ProductPage::class, ['slug' => $white->product->defaultUrl->slug])
            ->assertDontSee('<legend class="text-sm font-bold">Talla</legend>', false)
            ->dispatch('personalization-color-changed', variantId: $red->id)
            ->assertSet('selectedOptionValues.'.$color->id, $redValue->id)
            ->assertSee($redImage->getAvailableUrl(['large', 'medium']));

        Livewire::test(AddToCart::class, ['purchasable' => $white->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])
            ->set('personalizationNotes', 'Nota común')
            ->assertSee($redImage->getAvailableUrl(['small']))
            ->call('startGarmentList')
            ->set('garments.0.name', 'ANA')
            ->assertSee('Blanco, M')
            ->assertDontSee('Rojo, M')
            ->set('garments.0.variant', $red->id)
            ->call('addToCart')->assertHasErrors('garments.0.variant')
            ->call('selectColor', $redValue->id)
            ->assertSet('garments', [['variant' => $red->id, 'name' => '', 'number' => '']])
            ->assertSet('selection', ['back_name'])
            ->assertSet('personalizationNotes', 'Nota común')
            ->assertDispatched('personalization-color-changed')
            ->set('garments.0.name', 'ANA')
            ->call('addToCart')->assertHasNoErrors();

        $this->assertDatabaseHas('lunar_cart_lines', ['purchasable_id' => $red->id]);
    }

    public function test_multiple_garments_validate_each_name_and_number_and_allow_removing_a_row(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name', 'back_number']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'back_number'])
            ->call('startGarmentList')->call('addGarment')
            ->set('garments.0.name', 'ANA')->set('garments.0.number', '07')
            ->set('garments.1.number', 'abc')
            ->call('addToCart')
            ->assertHasErrors(['garments.1.name', 'garments.1.number'])
            ->assertSee('Falta completar algunos datos')
            ->assertSee('Prenda 2: Introduce el nombre del jugador.')
            ->assertSee('El dorsal solo puede contener números.')
            ->call('removeGarment', 1)
            ->assertDontSee('Falta completar algunos datos')
            ->call('addToCart')->assertHasNoErrors();

        $line = CartSession::current()->lines->sole();
        $this->assertSame('ANA', data_get($line->meta, 'personalization.options.back_name.value'));
        $this->assertSame('07', data_get($line->meta, 'personalization.options.back_number.value'));
    }

    public function test_personalization_limits_name_and_number_length(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name', 'back_number']);

        $component = Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'back_number'])
            ->assertSee('type="text" maxlength="13" placeholder="Ej. GARCÍA Máx. 13 caracteres"', false)
            ->assertSee('inputmode="numeric" maxlength="2"', false)
            ->set('garments.0.name', 'ABCDEFGHIJKLMN')->set('garments.0.number', '123')
            ->call('addToCart')
            ->assertHasErrors(['garments.0.name' => 'max', 'garments.0.number' => 'max'])
            ->assertSee('El nombre no puede superar 13 caracteres.')
            ->assertSee('El dorsal no puede superar 2 cifras.')
            ->assertNotDispatched('add-to-cart');

        $this->assertDatabaseCount('lunar_cart_lines', 0);

        $component->set('garments.0.name', 'ABCDEFGHIJKLM')->set('garments.0.number', '07')
            ->call('addToCart')->assertHasNoErrors()->assertDispatched('add-to-cart');

        $line = CartSession::current()->lines->sole();
        $this->assertSame('ABCDEFGHIJKLM', data_get($line->meta, 'personalization.options.back_name.value'));
        $this->assertSame('07', data_get($line->meta, 'personalization.options.back_number.value'));
    }

    public function test_personalization_rejects_disabled_options_and_invalid_files(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'Test')
            ->call('addToCart')->assertHasErrors('selection.0')
            ->assertSee('Esta opción de personalización ya no está disponible. Actualiza la página.');
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png')->size(12288))
            ->call('addToCart')->assertHasErrors('images.front_crest')
            ->assertSee('No se ha podido utilizar la imagen. Debe ser PNG o JPG y pesar menos de 12 MB.')
            ->set('images.front_crest', null)->assertHasNoErrors('images.front_crest');
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->create('test.pdf', 10, 'application/pdf'))
            ->call('addToCart')->assertHasErrors('images.front_crest');
        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_deselected_image_does_not_prevent_adding_a_product(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png')->size(12288))
            ->set('selection', [])
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(2000, CartSession::current()->subTotal->value);
        $this->assertNull(data_get(CartSession::current()->lines->sole()->meta, 'personalization'));
    }

    public function test_deselected_invalid_number_does_not_prevent_adding_a_product(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_number']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_number'])
            ->call('startGarmentList')
            ->set('garments.0.number', 'abc')
            ->set('selection', [])
            ->call('addToCart')->assertHasNoErrors();

        $this->assertSame(2000, CartSession::current()->subTotal->value);
    }

    public function test_an_image_one_byte_below_twelve_megabytes_is_accepted(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_sponsor']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_sponsor'])
            ->call('startGarmentList')
            ->set('images.front_sponsor', UploadedFile::fake()->image('sponsor.jpg')->size(12288 - 1 / 1024))
            ->call('addToCart')->assertHasNoErrors();

        $path = data_get(CartSession::current()->lines->sole()->meta, 'personalization.options.front_sponsor.file');
        Storage::disk('local')->assertExists($path);
    }

    public function test_personalization_images_can_be_previewed_replaced_and_removed(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest']);
        $component = Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest']);

        $component->set('images.front_crest', UploadedFile::fake()->image('original.png'))
            ->assertSeeHtml('alt="Vista previa de original.png"');

        $this->get($component->get('images.front_crest')->temporaryUrl())->assertOk()->assertHeader('Content-Type', 'image/png');

        $component->set('images.front_crest', UploadedFile::fake()->image('replacement.jpg'))
            ->assertSeeHtml('alt="Vista previa de replacement.jpg"')
            ->assertDontSeeHtml('alt="Vista previa de original.png"')
            ->set('images.front_crest', null)
            ->assertDontSeeHtml('alt="Vista previa de replacement.jpg"')
            ->assertHasNoErrors();
    }

    #[TestWith([12582911, true])]
    #[TestWith([12582912, false])]
    #[TestWith([12582913, false])]
    public function test_personalization_image_size_limit_is_exclusive(int $bytes, bool $accepted): void
    {
        $image = UploadedFile::fake()->image('design.png')->size($bytes / 1024);

        $validation = Validator::make(['image' => $image], ['image' => ProductPersonalization::imageRules()]);

        $this->assertSame($accepted, $validation->passes());
        $this->assertSame($accepted ? [] : ['La imagen debe pesar menos de 12 MB.'], $validation->errors()->all());
    }

    public function test_removing_a_cart_line_deletes_its_unreferenced_image(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['front_crest']);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('addToCart')->assertHasNoErrors();
        $line = CartSession::current()->lines->sole();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');

        Livewire::test(CartComponent::class)->call('removeLine', $line->id)->assertHasNoErrors();

        Storage::disk('local')->assertMissing($path);
    }

    public function test_removing_a_cart_line_does_not_delete_an_image_used_by_an_order(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        $this->enablePersonalization($variant, ['front_crest']);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('addToCart')->assertHasNoErrors();
        $cart = CartSession::current();
        $cart->setBillingAddress($this->address());
        $order = $cart->createOrder();
        $line = $cart->lines->sole();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');

        Livewire::test(CartComponent::class)->call('removeLine', $line->id)->assertHasNoErrors();

        Storage::disk('local')->assertExists($path);
        $this->assertSame($path, data_get($order->lines->sole()->meta, 'personalization.options.front_crest.file'));
    }

    public function test_distinct_personalizations_share_stock_and_remain_separate_lines(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 2]);
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')->call('addToCart')->assertHasNoErrors();
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'LUIS')->call('addToCart')->assertHasNoErrors();
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->call('startGarmentList')->call('addToCart')->assertHasErrors('garments');
        $this->assertCount(2, CartSession::current()->lines);

        Livewire::test(CartComponent::class)
            ->set('lines.0.quantity', 2)->call('updateLines')->assertHasErrors('cart');
        $this->assertSame(2, CartSession::current()->lines->sum('quantity'));
    }

    public function test_checkout_rechecks_combined_stock_for_separately_personalized_lines(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 2, 'shippable' => false]);
        $this->enablePersonalization($variant, ['back_name']);
        foreach (['ANA', 'LUIS'] as $name) {
            Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
                ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', $name)->call('addToCart')->assertHasNoErrors();
        }
        $checkout = Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing');
        $variant->update(['stock' => 1]);

        $checkout->call('checkout')->assertHasErrors('checkout');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_personalization_is_rejected_if_prices_are_tax_inclusive(): void
    {
        $this->prepareStorefront();
        config(['lunar.pricing.stored_inclusive_of_tax' => true]);
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['left_sleeve']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['left_sleeve'])
            ->call('startGarmentList')
            ->call('addToCart')->assertHasErrors('selection')
            ->assertSee('La personalización no está disponible en este momento.');

        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_percentage_discount_applies_to_the_product_and_personalization(): void
    {
        $this->prepareStorefront();
        Discount::factory()->create(['starts_at' => now()->subMinute(), 'data' => ['percentage' => 10]]);
        $variant = $this->variant();
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['back_name'])->call('startGarmentList')->set('garments.0.name', 'ANA')->call('addToCart')->assertHasNoErrors();

        $cart = CartSession::current();
        $this->assertSame(2200, $cart->subTotal->value);
        $this->assertSame(220, $cart->discountTotal->value);
        $this->assertSame(1980, $cart->total->value);
    }

    public function test_order_staff_can_download_and_manually_delete_private_images(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        $this->enablePersonalization($variant, ['front_crest']);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('addToCart')->assertHasNoErrors();
        Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->call('checkout')->assertHasNoErrors();
        $order = Order::query()->sole();
        $line = $order->lines->sole();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');
        $staff = Staff::factory()->create(['admin' => true]);
        $this->actingAs($staff, 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(OrderItemsTable::class, ['record' => $order])
            ->assertSee('Frontal - Escudo del equipo')
            ->callAction(TestAction::make('downloadPersonalization')->table($line), ['image' => 'front_crest'])
            ->assertFileDownloaded('front_crest.png');
        Livewire::test(OrderItemsTable::class, ['record' => $order])
            ->callAction(TestAction::make('deletePersonalization')->table($line), ['image' => 'front_crest']);

        Storage::disk('local')->assertMissing($path);
        $this->assertTrue(data_get($line->fresh()->meta, 'personalization.options.front_crest.file_deleted'));
    }

    public function test_staff_without_order_permission_cannot_manage_personalization_images(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        $this->enablePersonalization($variant, ['front_crest']);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('addToCart')->assertHasNoErrors();
        Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->call('checkout')->assertHasNoErrors();
        $order = Order::query()->sole();
        $line = $order->lines->sole();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(OrderItemsTable::class, ['record' => $order])
            ->assertActionHidden(TestAction::make('downloadPersonalization')->table($line))
            ->assertActionHidden(TestAction::make('deletePersonalization')->table($line));

        Storage::disk('local')->assertExists($path);
    }

    public function test_staff_cannot_delete_images_from_a_draft_order(): void
    {
        $this->prepareStorefront();
        Storage::fake('local');
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        $this->enablePersonalization($variant, ['front_crest']);
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('acceptsNoReturns', true)->set('selection', ['front_crest'])
            ->call('startGarmentList')
            ->set('images.front_crest', UploadedFile::fake()->image('crest.png'))
            ->call('addToCart')->assertHasNoErrors();
        $cart = CartSession::current();
        $cart->setBillingAddress($this->address());
        $order = $cart->createOrder();
        $line = $order->lines->sole();
        $path = data_get($line->meta, 'personalization.options.front_crest.file');
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(OrderItemsTable::class, ['record' => $order])
            ->assertActionHidden(TestAction::make('deletePersonalization')->table($line));

        Storage::disk('local')->assertExists($path);
    }

    #[TestWith([0])]
    #[TestWith([1.5])]
    #[TestWith([10001])]
    #[TestWith([0, true])]
    #[TestWith([1.5, true])]
    #[TestWith([10001, true])]
    public function test_invalid_cart_quantities_are_rejected(int|float $quantity, bool $forQuote = false): void
    {
        $this->prepareStorefront();

        Livewire::test(AddToCart::class, ['purchasable' => $this->variant()])
            ->set('quantity', $quantity)->call('addToCart', false, $forQuote)->assertHasErrors('quantity');
        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_stock_failure_is_shown_without_adding_a_line(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 1, 'purchasable' => 'in_stock']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->set('quantity', 2)->call('addToCart')->assertHasErrors('quantity');
        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_missing_prices_are_visible_and_cannot_create_a_cart_line(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->prices()->delete();

        $this->get(route('product.view', $variant->product->defaultUrl->slug))
            ->assertOk()->assertSee('Precio no disponible');
        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->call('addToCart')->assertHasErrors('quantity')
            ->assertSee('Price unavailable. Please contact the store.');
        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_cart_cannot_remove_another_sessions_line(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());
        $foreign = Cart::factory()->create([
            'currency_id' => Currency::getDefault()->id,
            'channel_id' => Channel::getDefault()->id,
        ])->add($this->variant('Other shoes'))->lines->first();

        Livewire::test(CartComponent::class)->call('removeLine', $foreign->id)->assertNotFound();
        $this->assertDatabaseHas('lunar_cart_lines', ['id' => $foreign->id, 'quantity' => 1]);
    }

    public function test_cart_updates_and_removes_its_own_lines(): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant());
        $line = $cart->lines->first();

        $component = Livewire::test(CartComponent::class)
            ->set('lines.0.quantity', 3)->call('updateLines')->assertHasNoErrors()
            ->assertSee('Finalizar compra');
        $this->assertDatabaseHas('lunar_cart_lines', ['id' => $line->id, 'quantity' => 3]);

        $component->call('removeLine', $line->id)
            ->assertSee('Tu bolsa espera su primer fichaje.')
            ->assertDontSee('Finalizar compra');
        $this->assertDatabaseMissing('lunar_cart_lines', ['id' => $line->id]);
    }

    public function test_minimum_order_bar_updates_when_products_are_added_changed_and_removed(): void
    {
        $this->prepareStorefront();
        $this->get(route('home'))->assertOk()
            ->assertSee('data-minimum-order-bar', false)->assertSee('€65.00');
        $bar = Livewire::test(MinimumOrderBar::class)
            ->assertSee('Te faltan')->assertSee('€65.00')
            ->assertSee('aria-valuenow="0"', false);

        $cart = CartSession::manager()->add($this->variant());
        $bar->dispatch('add-to-cart')->assertSee('€45.00');
        $cart->updateLine($cart->lines->sole()->id, 4);
        $bar->dispatch('cartUpdated')->assertSee('¡Pedido mínimo alcanzado!')
            ->assertSee('aria-valuenow="100"', false)->assertDontSee('Te faltan');
        $cart->remove($cart->lines->sole()->id);
        $bar->dispatch('cartUpdated')->assertSee('Te faltan')->assertSee('€65.00');
    }

    public function test_cart_only_offers_checkout_when_the_minimum_is_reached(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());

        Livewire::test(CartComponent::class)
            ->assertSee('Te faltan €45.00')
            ->assertDontSee('href="'.route('checkout.view').'"', false)
            ->set('lines.0.quantity', 4)->call('updateLines')->assertHasNoErrors()
            ->assertSee('href="'.route('checkout.view').'"', false)
            ->set('lines.0.quantity', 1)->call('updateLines')->assertHasNoErrors()
            ->assertDontSee('href="'.route('checkout.view').'"', false);
    }

    public function test_cart_quote_requests_snapshot_its_products_and_only_clear_that_cart_after_success(): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant(), 2);
        $cart->add($this->variant('Team jersey', 3000));
        $foreign = Cart::factory()->create([
            'currency_id' => Currency::getDefault()->id, 'channel_id' => Channel::getDefault()->id,
        ])->add($this->variant('Another customer'))->lines->sole();
        Livewire::test(CartComponent::class)->assertSee('Solo quiero pedir presupuesto personalizado');
        Livewire::test(CheckoutPage::class)->assertSee('Solo quiero pedir presupuesto personalizado');

        $form = Livewire::test(QuoteRequest::class)->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('formVisible', true)->assertSee('Teléfono')->assertDontSee('Teléfono (opcional)')
            ->set('quotePhone', ' 600 123 456 ')
            ->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $form->assertRedirect($quote->customerUrl())->call('requestQuote')->assertRedirect($quote->customerUrl());
        $this->assertSame('requested', $quote->status);
        $this->assertSame('manual', $quote->origin);
        $this->assertSame('ana@example.test', $quote->email);
        $this->assertSame('600 123 456', $quote->phone);
        (new QuoteRequestAdminMail($quote))->assertSeeInHtml('600 123 456');
        $this->assertSame(['Running shoes', 'Team jersey'], array_column($quote->garments, 'product_name'));
        $this->assertSame([2, 1], array_column($quote->garments, 'quantity'));
        $this->assertNull($quote->total_amount);
        $this->assertNull(CartSession::current());
        $this->assertCount(0, $cart->fresh()->lines);
        $this->assertDatabaseHas('lunar_cart_lines', ['id' => $foreign->id, 'quantity' => 1]);
        $this->assertDatabaseCount('design_quotes', 1);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseHas('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-request']);
        $this->get($quote->customerUrl())->assertOk()->assertSee('Solicitud recibida');
    }

    public function test_cart_quote_requests_reject_invalid_contact_details_without_clearing_products(): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant(price: 6500));

        Livewire::test(QuoteRequest::class)->set('quoteName', '   ')->set('quoteEmail', 'invalid')
            ->set('formVisible', true)
            ->set('quotePhone', str_repeat('1', 51))
            ->call('requestQuote')->assertHasErrors(['quoteName', 'quoteEmail', 'quotePhone'])
            ->assertSee('Introduce tu teléfono (máximo 50 caracteres).');

        $this->assertSame($cart->id, CartSession::current()->id);
        $this->assertCount(1, $cart->fresh()->lines);
        $this->assertDatabaseCount('design_quotes', 0);
        $this->assertDatabaseCount('customer_confirmation_emails', 0);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    public function test_cart_quote_requests_require_a_phone_without_clearing_the_cart(string $phone): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant(price: 6500));

        Livewire::test(QuoteRequest::class)->set('formVisible', true)
            ->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')->set('quotePhone', $phone)
            ->call('requestQuote')->assertHasErrors('quotePhone')
            ->assertSee('Introduce tu teléfono (máximo 50 caracteres).');

        $this->assertSame($cart->id, CartSession::current()->id);
        $this->assertCount(1, $cart->fresh()->lines);
        $this->assertDatabaseCount('design_quotes', 0);
        $this->assertDatabaseCount('customer_confirmation_emails', 0);
    }

    public function test_cart_quote_requests_cannot_bypass_the_minimum_after_discounts(): void
    {
        $this->prepareStorefront();
        Discount::factory()->create(['starts_at' => now()->subMinute(), 'data' => ['percentage' => 20]]);
        $cart = CartSession::manager()->add($this->variant(price: 7000));

        Livewire::test(QuoteRequest::class)->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '600123456')
            ->call('requestQuote')->assertHasErrors('quoteRequest')->assertSee('Te faltan €9.00');

        $this->assertSame($cart->id, CartSession::current()->id);
        $this->assertCount(1, $cart->fresh()->lines);
        $this->assertDatabaseCount('design_quotes', 0);
    }

    public function test_out_of_stock_products_offer_quotes_with_a_quantity_and_the_same_minimum(): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant('Existing cart'));
        $variant = $this->variant('Sold out jersey');
        $variant->update(['stock' => 0]);
        $this->get(route('search.view'))->assertOk()->assertSee('Pedir presupuesto');
        $this->get(route('product.view', $variant->product->defaultUrl->slug))->assertOk()
            ->assertSee('Añadir al carrito para presupuesto')->assertDontSee('Tramitar compra');

        Livewire::test(QuoteRequest::class, ['purchasable' => $variant])
            ->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '+34 600 123 456')
            ->call('requestQuote')->assertHasErrors('quoteRequest')->assertSee('Te faltan €45.00')
            ->set('quantity', 4)->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $this->assertSame($variant->id, $quote->garments[0]['variant_id']);
        $this->assertSame(4, $quote->garments[0]['quantity']);
        $this->assertSame('+34 600 123 456', $quote->phone);
        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertSame($cart->id, CartSession::current()->id);
        $this->assertCount(1, $cart->fresh()->lines);
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    #[TestWith([0])]
    #[TestWith([1.5])]
    #[TestWith([10001])]
    public function test_out_of_stock_quote_quantities_are_validated(int|float $quantity): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 0]);

        Livewire::test(QuoteRequest::class, ['purchasable' => $variant])
            ->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')->set('quantity', $quantity)
            ->set('quotePhone', '600123456')
            ->call('requestQuote')->assertHasErrors('quantity')
            ->assertSee('Introduce entre 1 y 10000 unidades.');

        $this->assertDatabaseCount('design_quotes', 0);
    }

    public function test_out_of_stock_products_can_join_a_cart_and_the_quote_minimum_applies_to_the_combined_total(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant('Sold out jersey');
        $variant->update(['stock' => 0]);

        Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->call('addToCart', false, true)->assertHasNoErrors()->assertDispatched('add-to-cart')
            ->assertRedirect(route('search.view'));
        CartSession::manager()->add($this->variant('Available shorts', 2500));
        $cart = CartSession::current();
        $form = Livewire::test(QuoteRequest::class)->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '600123456')
            ->call('requestQuote')->assertHasErrors('quoteRequest')->assertSee('Te faltan €20.00');
        $this->assertDatabaseCount('design_quotes', 0);
        $this->assertCount(2, $cart->fresh()->lines);

        Livewire::test(CartComponent::class)->assertSee('Añadido para presupuesto')
            ->set('lines.0.quantity', 2)->call('updateLines')->assertHasNoErrors()
            ->assertSee('Puedes solicitar un presupuesto, pero no finalizar la compra.')
            ->assertDontSee('href="'.route('checkout.view').'"', false);
        $form->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $form->assertRedirect($quote->customerUrl());
        $this->assertSame(['Sold out jersey', 'Available shorts'], array_column($quote->garments, 'product_name'));
        $this->assertSame([2, 1], array_column($quote->garments, 'quantity'));
        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertCount(0, $cart->fresh()->lines);
        $this->assertNull(CartSession::current());
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    #[TestWith(['bank-transfer'])]
    #[TestWith(['stripe'])]
    public function test_quote_cart_quantities_above_stock_cannot_be_purchased(string $paymentMethod): void
    {
        $this->prepareStorefront();
        config(['services.stripe.secret' => 'sk_test_quote', 'services.stripe.webhook_secret' => 'whsec_quote']);
        Http::preventStrayRequests();
        $variant = $this->variant();
        $variant->update(['stock' => 1, 'shippable' => false]);

        Livewire::test(AddToCart::class, ['purchasable' => $variant])->set('quantity', 4)
            ->assertSee('Añadir al carrito para presupuesto')->assertDontSee('Tramitar compra')
            ->call('addToCart', true, true)->assertHasNoErrors()->assertRedirect(route('search.view'));
        $this->assertSame(4, CartSession::current()->lines->sole()->quantity);
        Livewire::test(CheckoutPage::class)->set('billing', $this->address())->call('saveAddress', 'billing')
            ->set('paymentMethod', $paymentMethod)->call('checkout')->assertHasErrors('checkout');

        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseCount('design_quotes', 0);
        Http::assertNothingSent();
    }

    public function test_creating_an_order_directly_cannot_bypass_quote_cart_stock_checks(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 0, 'shippable' => false]);
        Livewire::test(AddToCart::class, ['purchasable' => $variant])->set('quantity', 4)
            ->call('addToCart', false, true)->assertHasNoErrors();
        $cart = CartSession::current()->setBillingAddress($this->address());

        $this->assertFalse($cart->canCreateOrder());
        $this->expectException(CartException::class);
        $this->expectExceptionMessage('No hay existencias suficientes para comprar todas las unidades.');
        $cart->createOrder();
    }

    public function test_adding_products_for_a_quote_cannot_bypass_storefront_visibility(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['stock' => 0]);
        $form = Livewire::test(AddToCart::class, ['purchasable' => $variant]);
        $variant->product->update(['status' => 'draft']);

        $form->call('addToCart', false, true)->assertNotFound();

        $this->assertDatabaseCount('lunar_cart_lines', 0);
        $this->assertDatabaseCount('design_quotes', 0);
    }

    public function test_out_of_stock_cart_quotes_preserve_each_garments_personalization(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant(price: 3500);
        $variant->update(['stock' => 0]);
        $this->enablePersonalization($variant, ['back_name']);

        Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
            ->set('selection', ['back_name'])->set('acceptsNoReturns', true)
            ->set('garments.0.name', 'ANA')->call('addGarment')->set('garments.1.name', 'LUIS')
            ->call('addToCart', false, true)->assertHasNoErrors();
        Livewire::test(QuoteRequest::class)->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '600123456')
            ->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $this->assertSame(['ANA', 'LUIS'], array_map(
            fn (array $garment): string => data_get($garment, 'personalization.options.back_name.value'),
            $quote->garments,
        ));
        $this->assertSame([1, 1], array_column($quote->garments, 'quantity'));
        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_personalized_cart_quotes_keep_names_and_private_images_when_prices_are_edited_and_the_offer_is_accepted(): void
    {
        $this->prepareStorefront();
        config(['mail.default' => 'smtp']);
        Storage::fake('local');
        Mail::fake();
        $variant = $this->variant(price: 4000);
        $this->enablePersonalization($variant, ['back_name', 'front_crest']);
        foreach (['ANA', 'LUIS'] as $name) {
            Livewire::test(AddToCart::class, ['purchasable' => $variant->fresh()])
                ->set('acceptsNoReturns', true)->set('selection', ['back_name', 'front_crest'])
                ->call('startGarmentList')->set('garments.0.name', $name)
                ->set('images.front_crest', UploadedFile::fake()->image($name.'.png'))
                ->call('addToCart')->assertHasNoErrors();
        }
        Livewire::test(QuoteRequest::class)->set('quoteName', 'Ana')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '600123456')
            ->call('requestQuote')->assertHasNoErrors();
        $quote = DesignQuote::query()->sole();
        $path = $quote->garments[0]['personalization']['options']['front_crest']['file'];
        ProductPersonalization::removeUnreferencedImages($quote->garments[0]['personalization']);
        Storage::disk('local')->assertExists($path);
        $this->get(route('design-quotes.image', ['quotation' => $quote->token, 'index' => 0]))->assertOk();
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ManageDesignQuotes::class)
            ->assertActionHidden(TestAction::make('sendManualQuote')->table($quote))
            ->callAction(TestAction::make('editManualDraft')->table($quote), [
                'name' => 'Ana', 'email' => 'ana@example.test', 'phone' => '',
                'items' => collect($quote->garments)->map(fn (array $item): array => [
                    'key' => $item['key'], 'variant_id' => $item['variant_id'], 'quantity' => $item['quantity'], 'unit_price' => '35',
                ])->all(),
                'shipping_amount' => '0', 'vat_percent' => '21', 'message' => 'Precio personalizado acordado.',
            ])->assertHasNoErrors()
            ->callAction(TestAction::make('sendManualQuote')->table($quote))->assertHasNoErrors();

        $quote->refresh();
        $this->assertSame(8470, $quote->total_amount);
        $this->assertSame(['ANA', 'LUIS'], array_map(fn (array $item): string => $item['personalization']['options']['back_name']['value'], $quote->garments));
        $this->assertCount(2, $quote->images);
        $this->assertDatabaseCount('lunar_orders', 0);
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, function (DesignQuoteMail $mail) use ($quote): bool {
            $mail->assertSeeInHtml($quote->customerUrl());

            return $mail->hasTo('ana@example.test') && $mail->quote->status === 'quoted';
        });
        auth()->guard('staff')->logout();
        auth()->shouldUse('web');

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [
            ...$this->address(), 'revision' => $quote->revision, 'accept_terms' => true, 'payment_method' => 'bank-transfer',
        ])->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());

        $order = Order::query()->sole();
        $this->assertSame(8470, $order->total->value);
        $this->assertSame(['ANA', 'LUIS'], $order->lines->map(fn ($line): string => data_get($line->meta, 'personalization.options.back_name.value'))->all());
        $this->assertSame($path, data_get($order->lines->first()->meta, 'personalization.options.front_crest.file'));
    }

    #[TestWith([6499, 0, 0, 'bank-transfer'])]
    #[TestWith([6499, 0, 0, 'stripe'])]
    #[TestWith([7000, 20, 0, 'bank-transfer'])]
    #[TestWith([5371, 0, 21, 'bank-transfer'])]
    public function test_checkout_blocks_orders_below_the_minimum_even_when_shipping_takes_the_total_above_it(
        int $price,
        int $discount,
        int $tax,
        string $paymentMethod,
    ): void {
        $this->prepareStorefront();
        config(['services.stripe.secret' => 'sk_test_checkout', 'services.stripe.webhook_secret' => 'whsec_checkout']);
        Http::fake();
        if ($discount) {
            Discount::factory()->create(['starts_at' => now()->subMinute(), 'data' => ['percentage' => $discount]]);
        }
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create([
            'tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => $tax,
        ]);
        $cart = CartSession::manager()->add($this->variant(price: $price));
        $cart->setShippingAddress($this->address());
        $cart->setBillingAddress($this->address());
        ShippingManifest::addOption($shipping = new ShippingOption(
            name: 'Existing delivery', description: 'Existing delivery', identifier: 'existing',
            price: new PriceValue(2000, Currency::getDefault()), taxClass: TaxClass::getDefault(),
        ));
        $cart->setShippingOption($shipping);
        $this->assertGreaterThanOrEqual(6500, $cart->total->value);

        Livewire::test(CheckoutPage::class)->set('paymentMethod', $paymentMethod)
            ->call('checkout')->assertHasErrors('checkout')
            ->assertSee('El pedido mínimo es de €65.00')
            ->assertSee('después de descuentos y sin envío');

        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseCount('customer_confirmation_emails', 0);
        Http::assertNothingSent();
    }

    #[TestWith([6500, 0, 0, 6500])]
    #[TestWith([6501, 0, 0, 6501])]
    #[TestWith([5372, 0, 21, 6500])]
    #[TestWith([6000, 10, 21, 6534])]
    public function test_checkout_accepts_the_minimum_with_tax_after_discounts(
        int $price,
        int $discount,
        int $tax,
        int $expectedTotal,
    ): void {
        $this->prepareStorefront();
        if ($discount) {
            Discount::factory()->create(['starts_at' => now()->subMinute(), 'data' => ['percentage' => $discount]]);
        }
        $rate = TaxRate::factory()->create(['tax_zone_id' => TaxZone::getDefault()->id]);
        TaxRateAmount::factory()->create([
            'tax_rate_id' => $rate->id, 'tax_class_id' => TaxClass::getDefault()->id, 'percentage' => $tax,
        ]);
        $variant = $this->variant(price: $price);
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant)->setBillingAddress($this->address());

        Livewire::test(CheckoutPage::class)->call('checkout')->assertHasNoErrors()
            ->assertRedirect(route('checkout-success.view'));

        $this->assertSame($expectedTotal, Order::query()->sole()->total->value);
    }

    public function test_resuming_a_draft_rechecks_the_minimum_after_the_cart_has_changed(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant(price: 4000);
        $variant->update(['shippable' => false]);
        $cart = CartSession::manager()->add($variant, 2);
        $cart->setBillingAddress($this->address());
        $draft = $cart->createOrder();
        $checkout = Livewire::test(CheckoutPage::class);
        $cart->updateLine($cart->lines->sole()->id, 1);

        $checkout->call('checkout')->assertHasErrors('checkout')->assertSee('Te faltan €25.00');

        $this->assertNull($draft->fresh()->placed_at);
        $this->assertSame(8000, $draft->fresh()->total->value);
        $this->assertDatabaseCount('lunar_transactions', 0);
    }

    public function test_cart_cannot_update_another_sessions_line(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());
        $foreign = Cart::factory()->create([
            'currency_id' => Currency::getDefault()->id,
            'channel_id' => Channel::getDefault()->id,
        ])->add($this->variant('Other shoes'))->lines->first();

        Livewire::test(CartComponent::class)
            ->set('lines.0.id', $foreign->id)
            ->set('lines.0.quantity', 5)
            ->call('updateLines')->assertNotFound();
        $this->assertDatabaseHas('lunar_cart_lines', ['id' => $foreign->id, 'quantity' => 1]);
    }

    public function test_checkout_and_confirmation_redirect_without_a_cart_or_order(): void
    {
        $this->prepareStorefront();

        $this->get('/checkout')->assertRedirect(route('home'));
        $this->get('/checkout/success')->assertRedirect(route('home'));
        $this->get('/lunar/login')->assertOk();
    }

    public function test_checkout_validates_addresses_and_does_not_accept_model_attributes(): void
    {
        $this->prepareStorefront();
        $cart = CartSession::manager()->add($this->variant());
        $component = Livewire::test(CheckoutPage::class)
            ->call('saveAddress', 'shipping')
            ->assertHasErrors(['shipping.first_name', 'shipping.contact_email'])
            ->assertHasNoErrors('shipping.country_id')
            ->assertNotDispatched('checkout-step-changed');

        $component->set('shipping', [...$this->address(), 'cart_id' => 9999, 'shipping_option' => 'forged'])
            ->call('saveAddress', 'shipping')->assertHasNoErrors();

        $cart->refresh();
        $this->assertSame('Ada', $cart->shippingAddress->first_name);
        $this->assertSame('Ada', $cart->billingAddress->first_name);
        $this->assertNull($cart->shippingAddress->shipping_option);
        $this->assertSame($cart->id, $cart->shippingAddress->cart_id);
    }

    public function test_checkout_always_uses_spain_as_the_address_country(): void
    {
        $this->prepareStorefront();
        $spain = Country::query()->where('iso2', 'ES')->sole();
        $france = Country::factory()->create(['name' => 'France', 'iso2' => 'FR', 'iso3' => 'FRA']);
        $cart = CartSession::manager()->add($this->variant());

        Livewire::test(CheckoutPage::class)
            ->assertDontSee('Selecciona un país')
            ->set('shipping', [...$this->address(), 'country_id' => $france->id])
            ->call('saveAddress', 'shipping')->assertHasNoErrors();

        $cart->refresh();
        $this->assertSame($spain->id, $cart->shippingAddress->country_id);
        $this->assertSame($spain->id, $cart->billingAddress->country_id);
    }

    public function test_checkout_rejects_a_previously_saved_address_outside_spain(): void
    {
        $this->prepareStorefront();
        $france = Country::factory()->create(['name' => 'France', 'iso2' => 'FR', 'iso3' => 'FRA']);
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant)->setBillingAddress([...$this->address(), 'country_id' => $france->id]);

        Livewire::test(CheckoutPage::class)->call('checkout')->assertHasErrors('billing.country_id');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_physical_checkout_without_shipping_is_explicitly_blocked(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());

        Livewire::test(CheckoutPage::class)
            ->set('shipping', $this->address())->call('saveAddress', 'shipping')
            ->assertSee('No hay métodos de envío disponibles')
            ->set('chosenShipping', 'forged')->call('saveShippingOption')
            ->assertHasErrors('chosenShipping')
            ->call('checkout')->assertHasErrors('checkout');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_configured_shipping_rate_is_available_in_checkout(): void
    {
        $this->prepareStorefront();
        $zone = ShippingZone::factory()->create(['name' => 'España', 'type' => 'countries']);
        $zone->countries()->attach(Country::query()->where('iso2', 'ES')->firstOrFail());
        $method = ShippingMethod::factory()->create([
            'name' => 'Envío estándar', 'code' => 'standard', 'driver' => 'flat-rate',
        ]);
        $method->customerGroups()->attach(CustomerGroup::getDefault(), ['enabled' => true, 'visible' => true]);
        $rate = ShippingRate::factory()->create([
            'shipping_method_id' => $method->id, 'shipping_zone_id' => $zone->id, 'enabled' => true,
        ]);
        Price::factory()->create([
            'priceable_type' => $rate->getMorphClass(), 'priceable_id' => $rate->id,
            'currency_id' => Currency::getDefault()->id, 'price' => 500, 'min_quantity' => 1,
        ]);
        CartSession::manager()->add($this->variant(price: 6500));

        Livewire::test(CheckoutPage::class)
            ->set('shipping', $this->address())->call('saveAddress', 'shipping')
            ->assertSee('Envío estándar')
            ->assertDispatched('checkout-step-changed', step: 2)
            ->set('chosenShipping', 'standard')->call('saveShippingOption')
            ->assertHasNoErrors()
            ->assertDispatched('checkout-step-changed', step: 4)
            ->call('checkout')->assertHasNoErrors()
            ->assertRedirect(route('checkout-success.view'));

        $this->assertSame(7000, Order::query()->sole()->total->value);
    }

    public function test_shipping_configuration_routes_require_login(): void
    {
        $this->get('/lunar/shipping-methods')->assertRedirect('/lunar/login');
        $this->get('/lunar/shipping-zones')->assertRedirect('/lunar/login');
    }

    public function test_checkout_cannot_skip_persisted_address_validation(): void
    {
        $this->prepareStorefront();
        CartSession::manager()->add($this->variant());

        Livewire::test(CheckoutPage::class)
            ->set('currentStep', 4)->call('checkout')->assertHasErrors('billing.first_name');
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_offline_order_uses_existing_shipping_and_confirmation_is_session_scoped(): void
    {
        $this->prepareStorefront();
        config([
            'mail.default' => 'smtp',
            'services.order_notification_email' => 'gestion@example.com',
            'services.stripe.secret' => null,
            'services.stripe.webhook_secret' => null,
        ]);
        Mail::fake();
        $variant = $this->variant(price: 6500);
        CartSession::manager()->add($variant);
        ShippingManifest::addOption(new ShippingOption(
            name: 'Existing delivery',
            description: 'Existing delivery',
            identifier: 'existing',
            price: new PriceValue(500, Currency::getDefault(), 1),
            taxClass: TaxClass::getDefault(),
        ));

        Livewire::test(CheckoutPage::class)
            ->set('shipping', $this->address())->call('saveAddress', 'shipping')
            ->set('chosenShipping', 'existing')->call('saveShippingOption')
            ->assertSet('currentStep', 4)
            ->assertSee('Transferencia bancaria')
            ->assertSee('Tarjeta bancaria')
            ->assertSee('Configura las claves de Stripe para activar el pago con tarjeta.')
            ->call('checkout')->assertHasNoErrors()
            ->assertRedirect(route('checkout-success.view'));

        $order = Order::query()->sole();
        $this->assertSame('payment-offline', $order->status);
        $this->assertSame('bank-transfer', data_get($order->meta, 'payment_method'));
        $this->assertSame('ES00 0000 0000 0000 0000 0000', data_get($order->meta, 'bank_transfer.iban'));
        $this->assertNotNull($order->placed_at);
        $this->assertSame(7000, $order->total->value);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'order', 'sent_at' => null]);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'admin-order', 'sent_at' => null]);
        $this->assertDatabaseMissing('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'payment']);
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(OrderConfirmationMail::class, function (OrderConfirmationMail $mail) use ($order): bool {
            $mail->assertSeeInHtml('pendiente hasta que comprobemos la transferencia');
            $mail->assertSeeInHtml('ES00 0000 0000 0000 0000 0000');

            return $mail->type === 'order' && $mail->hasTo('customer@example.com') && $mail->order->is($order);
        });
        Mail::assertSent(OrderAdminNotificationMail::class, function (OrderAdminNotificationMail $mail) use ($order, $variant): bool {
            $mail->assertSeeInHtml('Ada Lovelace');
            $mail->assertSeeInHtml('customer@example.com');
            $mail->assertSeeInHtml('Example street 1');
            $mail->assertSeeInHtml('Spain');
            $mail->assertSeeInHtml('1 × Running shoes');
            $mail->assertSeeInHtml((string) $variant->sku);
            $mail->assertSeeInHtml($order->total->formatted());
            $mail->assertSeeInHtml('Pendiente de transferencia bancaria');

            return $mail->hasTo('gestion@example.com') && $mail->order->is($order);
        });
        $order->update(['status' => 'payment-received']);
        app(OrderConfirmationEmails::class)->sendPending();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->type === 'payment' && $mail->hasTo('customer@example.com'));
        Mail::assertSentCount(3);
        $this->assertDatabaseHas('lunar_order_lines', [
            'order_id' => $order->id, 'identifier' => $variant->sku, 'quantity' => 1,
        ]);
        config(['lunar.payments.types.bank-transfer.iban' => 'changed']);
        $this->get('/checkout/success')->assertOk()->assertSee($order->reference)
            ->assertSee('Pago pendiente')
            ->assertSee('No se ha realizado ningún cargo online.')
            ->assertSee('Tienda de prueba')
            ->assertSee('ES00 0000 0000 0000 0000 0000')
            ->assertDontSee('changed');
        $this->get('/checkout/success')->assertOk()->assertSee($order->reference);
        $this->get('/checkout')->assertRedirect(route('home'));
        $this->assertDatabaseCount('lunar_orders', 1);
        session()->forget('storefront.order_id');
        $this->get('/checkout/success?order_id='.$order->id)->assertRedirect(route('home'));
    }

    public function test_digital_order_does_not_require_shipping(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant);

        Livewire::test(CheckoutPage::class)
            ->assertSet('currentStep', 3)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->call('checkout')->assertHasNoErrors()
            ->assertRedirect(route('checkout-success.view'));
        $this->assertDatabaseCount('lunar_orders', 1);
    }

    public function test_unavailable_card_payment_cannot_be_submitted(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant);

        Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->set('paymentMethod', 'stripe')->call('checkout')
            ->assertHasErrors('paymentMethod')
            ->assertSee('El pago con tarjeta no está disponible en este momento.');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_stripe_checkout_creates_a_pending_order_and_redirects_to_stripe(): void
    {
        $order = $this->startStripeCheckout();

        $this->assertSame('awaiting-payment', $order->status);
        $this->assertNotNull($order->placed_at);
        $this->assertSame('stripe', data_get($order->meta, 'payment_method'));
        $this->assertSame('cs_test_checkout', data_get($order->meta, 'stripe.checkout_session_id'));
        $this->assertSame(6500, $order->total->value);
        $this->assertSame($order->id, session('storefront.order_id'));

        Http::assertSent(function (Request $request) use ($order): bool {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->hasHeader('Idempotency-Key')
                && $request->hasHeader('Stripe-Version', '2026-12-16.endive')
                && $data['mode'] === 'payment'
                && ($data['allowed_payment_method_types'] ?? null) === ['card']
                && ! array_key_exists('payment_method_types', $data)
                && $data['line_items'][0]['price_data']['currency'] === 'eur'
                && (int) $data['line_items'][0]['price_data']['unit_amount'] === 6500
                && $data['metadata']['order_id'] === (string) $order->id;
        });
    }

    public function test_stripe_webhook_marks_the_order_paid_once_and_rejects_invalid_signatures(): void
    {
        $order = $this->startStripeCheckout();
        config(['mail.default' => 'smtp', 'services.order_notification_email' => 'gestion@example.com']);
        Mail::fake();
        $event = [
            'id' => 'evt_test_checkout',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'object' => 'checkout.session',
                    'id' => 'cs_test_checkout',
                    'mode' => 'payment',
                    'payment_status' => 'paid',
                    'livemode' => false,
                    'amount_total' => 6500,
                    'currency' => 'eur',
                    'payment_intent' => 'pi_test_checkout',
                    'metadata' => ['order_id' => (string) $order->id],
                ],
            ],
        ];

        $timestamp = now()->timestamp;
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $signature = 't='.$timestamp.',v1='.str_repeat('0', 64);

        $this->postStripeWebhook($payload, $signature)->assertStatus(400);
        $this->assertSame('awaiting-payment', $order->fresh()->status);
        $this->assertDatabaseCount('lunar_transactions', 0);
        $this->assertDatabaseMissing('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'payment']);

        $event['data']['object']['amount_total'] = 6499;
        $this->postStripeWebhook(json_encode($event, JSON_THROW_ON_ERROR))->assertStatus(400);
        $this->assertSame('awaiting-payment', $order->fresh()->status);

        $event['data']['object']['amount_total'] = 6500;
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $order->update(['status' => 'dispatched']);
        $this->postStripeWebhook($payload)->assertNoContent();
        $this->postStripeWebhook($payload)->assertNoContent();

        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertDatabaseCount('lunar_transactions', 1);
        $this->assertDatabaseCount('customer_confirmation_emails', 3);
        app(OrderConfirmationEmails::class)->sendPending();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->type === 'payment' && $mail->hasTo('customer@example.com'));
        Mail::assertSent(OrderAdminNotificationMail::class, function (OrderAdminNotificationMail $mail): bool {
            $mail->assertSeeInHtml('Pago recibido');

            return $mail->hasTo('gestion@example.com');
        });
        Mail::assertSentCount(3);
        $this->assertDatabaseHas('lunar_transactions', [
            'order_id' => $order->id,
            'driver' => 'stripe',
            'reference' => 'pi_test_checkout',
            'type' => 'capture',
            'amount' => 6500,
            'success' => true,
        ]);
        $this->get('/checkout/success')->assertOk()->assertSee('Pago recibido');
    }

    public function test_failed_order_confirmation_is_retried_after_mail_is_configured(): void
    {
        $order = $this->startStripeCheckout();
        config([
            'mail.default' => 'log',
            'services.order_notification_email' => 'gestion@example.com',
        ]);
        Mail::fake();
        Exceptions::fake();

        app(OrderConfirmationEmails::class)->sendPending();

        $this->assertDatabaseHas('customer_confirmation_emails', [
            'order_id' => $order->id, 'type' => 'order', 'sent_at' => null, 'attempts' => 1,
        ]);
        $this->assertDatabaseHas('customer_confirmation_emails', [
            'order_id' => $order->id, 'type' => 'admin-order', 'sent_at' => null, 'attempts' => 1,
        ]);
        Mail::assertNothingSent();
        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->type === 'order');
        Mail::assertSent(OrderAdminNotificationMail::class, fn (OrderAdminNotificationMail $mail): bool => $mail->hasTo('gestion@example.com'));
        $this->assertNotNull(DB::table('customer_confirmation_emails')->where('order_id', $order->id)->value('sent_at'));
    }

    #[TestWith(['account_holder'])]
    #[TestWith(['iban'])]
    public function test_transfer_requires_configured_bank_details(string $missingField): void
    {
        $this->prepareStorefront();
        config(["lunar.payments.types.bank-transfer.{$missingField}" => ' ']);
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant);

        Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->call('checkout')->assertHasErrors('checkout')
            ->assertSee('La transferencia bancaria no está disponible');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_resuming_a_draft_uses_the_current_cart_quantities_and_totals(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        $cart = CartSession::manager()->add($variant);
        $cart->setBillingAddress($this->address());
        $draft = $cart->createOrder();
        $cart->updateLine($cart->lines->first()->id, 3);

        Livewire::test(CheckoutPage::class)->call('checkout')->assertHasNoErrors();

        $this->assertDatabaseCount('lunar_orders', 1);
        $this->assertSame(19500, $draft->fresh()->total->value);
        $this->assertDatabaseHas('lunar_order_lines', ['order_id' => $draft->id, 'quantity' => 3]);
    }

    public function test_checkout_rechecks_stock_before_placing_an_order(): void
    {
        $this->prepareStorefront();
        $variant = $this->variant();
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant);
        $component = Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing');
        $variant->update(['stock' => 0, 'purchasable' => 'in_stock']);

        $component->call('checkout')->assertHasErrors('checkout');
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    private function prepareStorefront(): void
    {
        config([
            'scout.driver' => null,
            'lunar.payments.types.bank-transfer.account_holder' => 'Tienda de prueba',
            'lunar.payments.types.bank-transfer.iban' => 'ES00 0000 0000 0000 0000 0000',
        ]);
        app()->setLocale('en');
        Channel::factory()->create(['default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true, 'exchange_rate' => 1]);
        CustomerGroup::factory()->create(['default' => true]);
        Language::factory()->create(['code' => 'en', 'default' => true]);
        Country::factory()->create(['name' => 'Spain', 'iso2' => 'ES', 'iso3' => 'ESP']);
        TaxClass::factory()->create(['default' => true]);
        TaxZone::factory()->create([
            'default' => true, 'zone_type' => 'country', 'price_display' => 'tax_inclusive',
        ]);
    }

    private function startStripeCheckout(): Order
    {
        $this->prepareStorefront();
        config([
            'services.stripe.secret' => 'sk_test_checkout',
            'services.stripe.webhook_secret' => 'whsec_checkout',
        ]);
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_checkout',
                'url' => 'https://checkout.stripe.test/session',
                'expires_at' => now()->addHour()->timestamp,
            ]),
        ]);

        $variant = $this->variant(price: 6500);
        $variant->update(['shippable' => false]);
        CartSession::manager()->add($variant);

        Livewire::test(CheckoutPage::class)
            ->set('billing', $this->address())->call('saveAddress', 'billing')
            ->set('paymentMethod', 'stripe')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertRedirect('https://checkout.stripe.test/session');

        return Order::query()->sole();
    }

    private function postStripeWebhook(string $payload, ?string $signature = null): TestResponse
    {
        if ($signature === null) {
            $timestamp = now()->timestamp;
            $signature = 't='.$timestamp.',v1='.hash_hmac(
                'sha256',
                "{$timestamp}.{$payload}",
                (string) config('services.stripe.webhook_secret'),
            );
        }

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ], $payload);
    }

    private function variant(string $name = 'Running shoes', int $price = 2000): ProductVariant
    {
        $product = Product::factory()->create(['attribute_data' => [
            'name' => new Text($name), 'description' => new Text('Sports equipment'),
        ]]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tax_class_id' => TaxClass::getDefault()->id,
            'stock' => 10,
            'purchasable' => 'in_stock',
        ]);
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(),
            'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id,
            'price' => $price,
            'min_quantity' => 1,
        ]);

        return $variant;
    }

    private function enablePersonalization(ProductVariant $variant, array $keys): void
    {
        $data = $variant->product->attribute_data->all();
        foreach ($keys as $key) {
            $data[ProductPersonalization::OPTIONS[$key]['handle']] = new Toggle(true);
        }
        $variant->product->update(['attribute_data' => $data]);
    }

    private function address(): array
    {
        return [
            'first_name' => 'Ada', 'last_name' => 'Lovelace',
            'line_one' => 'Example street 1', 'city' => 'Madrid', 'postcode' => '28001',
            'country_id' => Country::query()->firstOrFail()->id,
            'contact_email' => 'customer@example.com',
        ];
    }
}
