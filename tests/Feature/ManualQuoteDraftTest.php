<?php

namespace Tests\Feature;

use App\Models\DesignQuote;
use App\Support\DesignQuoteResource;
use App\Support\ManageDesignQuotes;
use App\Support\ManualQuoteDrafts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Channel;
use Lunar\Models\Language;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ManualQuoteDraftTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_product_selector_searches_names_and_skus_without_matching_other_attributes(): void
    {
        app()->setLocale('es');
        Language::factory()->create(['default' => true, 'code' => 'es']);
        Language::factory()->create(['default' => false, 'code' => 'en']);
        $product = Product::factory()->create(['attribute_data' => [
            'name' => new TranslatedText(['es' => 'Camiseta deportiva edición', 'en' => 'Sports jersey']),
            'description' => new Text('Equipación de equipo'),
        ]]);
        $first = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'CAM-M']);
        $second = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'CAM-L']);
        $other = Product::factory()->create(['attribute_data' => ['name' => new Text('Pantalón')]]);
        $otherVariant = ProductVariant::factory()->create(['product_id' => $other->id, 'sku' => 'PAN-M']);

        $repeater = collect(DesignQuoteResource::manualDraftSchema())->first(fn ($component): bool => $component instanceof Repeater);
        $select = collect($repeater->getDefaultChildComponents())->first(fn ($component): bool => $component instanceof Select);

        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($select->getSearchResults('Camiseta')));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($select->getSearchResults('jersey')));
        $this->assertEqualsCanonicalizing([$first->id, $second->id], array_keys($select->getSearchResults('edición')));
        $this->assertSame([$otherVariant->id], array_keys($select->getSearchResults('Pantalón')));
        $this->assertSame([$otherVariant->id], array_keys($select->getSearchResults('PAN-M')));
        $this->assertSame([], $select->getSearchResults('Equipación'));
        $this->assertSame([], $select->getSearchResults('es'));
    }

    public function test_staff_can_create_and_edit_a_manual_draft_without_exposing_it_to_the_customer(): void
    {
        app()->setLocale('en');
        Channel::factory()->create(['default' => true]);
        Language::factory()->create(['default' => true, 'code' => 'en']);
        $product = Product::factory()->create(['attribute_data' => ['name' => new Text('Camiseta')]]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'sku' => 'CAM-M']);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        Livewire::test(ManageDesignQuotes::class)->callAction('createManualDraft', [
            'name' => 'Ana', 'email' => 'ana@example.test', 'phone' => '',
            'items' => [['variant_id' => $variant->id, 'quantity' => 3, 'unit_price' => '10,50']],
            'shipping_amount' => '5', 'vat_percent' => '21', 'message' => 'Entrega acordada.',
        ])->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $this->assertSame('draft', $quote->status);
        $this->assertSame('manual', $quote->origin);
        $this->assertSame(4417, $quote->total_amount);
        $this->assertSame(1050, $quote->garments[0]['unit_price']);
        $this->get($quote->customerUrl())->assertNotFound();

        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('editManualDraft')->table($quote), [
                'name' => 'Ana', 'email' => 'ana@example.test', 'phone' => '',
                'items' => [['variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '10']],
                'shipping_amount' => '0', 'vat_percent' => '21',
            ])->assertHasNoErrors();
        $this->assertSame(2420, $quote->fresh()->total_amount);
    }

    public function test_draft_rejects_an_invalid_variant_and_requires_staff_authorization(): void
    {
        Channel::factory()->create(['default' => true]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        $data = [
            'name' => 'Ana', 'email' => 'ana@example.test',
            'items' => [['variant_id' => 99999, 'quantity' => 1, 'unit_price' => '10']],
            'shipping_amount' => '0', 'vat_percent' => '21',
        ];
        try {
            app(ManualQuoteDrafts::class)->save($data);
            $this->fail('Se debería rechazar la variante inexistente.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        $this->assertDatabaseCount('design_quotes', 0);

        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        $this->expectException(HttpException::class);
        app(ManualQuoteDrafts::class)->save($data);
    }
}
