<?php

namespace Tests\Feature;

use App\Livewire\Components\AddToCart;
use App\Mail\QuoteRequestAdminMail;
use App\Models\DesignQuote;
use App\Support\DesignQuoteMail;
use App\Support\DesignQuoteResource;
use App\Support\DesignQuotes;
use App\Support\ManageDesignQuotes;
use App\Support\ManualQuotePayments;
use App\Support\OrderConfirmationEmails;
use App\Support\ProductPersonalization;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\SesTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\Facades\CartSession;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\Toggle;
use Lunar\Models\Channel;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Order;
use Lunar\Models\Price;
use Lunar\Models\Product;
use Lunar\Models\ProductOption;
use Lunar\Models\ProductOptionValue;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use Lunar\Models\TaxZone;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class DesignQuoteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_amazon_ses_mail_transport_can_be_initialized(): void
    {
        config([
            'services.ses.key' => 'test-key',
            'services.ses.secret' => 'test-secret',
            'services.ses.region' => 'eu-west-1',
        ]);

        $this->assertInstanceOf(SesTransport::class, Mail::mailer('ses')->getSymfonyTransport());
    }

    public function test_custom_design_requests_save_private_images_and_send_a_tracking_link_without_a_purchase(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();

        $component = $this->requestForm($variant)
            ->set('pendingDesignImages', [UploadedFile::fake()->image('front.png')->size(12288 - 1 / 1024)])
            ->assertSet('pendingDesignImages', [])
            ->set('pendingDesignImages', [UploadedFile::fake()->image('back.jpg')])
            ->assertHasNoErrors()
            ->assertSeeHtml('alt="Vista previa de front.png"')
            ->assertSeeHtml('alt="Vista previa de back.jpg"');

        $this->get($component->get('designImages.0')->temporaryUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
        $component->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $component->assertRedirect($quote->customerUrl());
        $this->assertSame('requested', $quote->status);
        $this->assertSame('Camiseta del equipo', $quote->product_name);
        $this->assertSame(3, $quote->garments[0]['quantity']);
        $this->assertSame($variant->id, $quote->garments[0]['variant_id']);
        $this->assertCount(2, $quote->images);
        $this->assertSame(['front.png', 'back.jpg'], array_column($quote->images, 'name'));
        foreach ($quote->images as $image) {
            Storage::disk('local')->assertExists($image['path']);
        }
        $this->assertDatabaseCount('lunar_cart_lines', 0);
        $this->assertDatabaseCount('lunar_orders', 0);
        Mail::assertNothingSent();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->hasTo('ana@example.test') && $mail->quote->id === $quote->id);
        $this->get($quote->customerUrl())->assertOk()->assertSee('Solicitud recibida')
            ->assertSee('Camiseta del equipo')->assertSee('3 ×')
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route('design-quotes.image', ['quotation' => $quote->token, 'index' => 0]))
            ->assertOk()->assertDownload('diseno-1.png');
    }

    public function test_custom_design_mode_replaces_purchase_buttons_and_cannot_add_to_cart(): void
    {
        $variant = $this->prepareProduct();

        Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->set('designMode', true)
            ->assertSee('Solicitar presupuesto')
            ->assertDontSee('Tramitar compra')
            ->assertDontSee('Personalización: 0,00')
            ->call('addToCart')->assertHasErrors('designMode');

        $this->assertDatabaseCount('lunar_cart_lines', 0);
    }

    public function test_design_images_can_be_removed_and_added_without_exceeding_eight(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $images = [];
        for ($index = 0; $index < 8; $index++) {
            $images[] = UploadedFile::fake()->image('design-'.$index.'.png');
        }
        $component = $this->requestForm($variant)->set('pendingDesignImages', $images)->assertHasNoErrors();

        $component->set('pendingDesignImages', [UploadedFile::fake()->image('extra.png')])
            ->assertHasErrors('pendingDesignImages')
            ->assertSee('Puedes subir hasta 8 imágenes. Quita alguna antes de añadir más.')
            ->assertSeeHtml('alt="Vista previa de design-0.png"')
            ->call('requestQuote')->assertHasErrors('pendingDesignImages');

        $this->assertCount(8, $component->get('designImages'));
        $this->assertDatabaseCount('design_quotes', 0);
        Mail::assertNothingSent();

        $component->set('pendingDesignImages', [])
            ->call('removeDesignImage', 3)
            ->assertDontSeeHtml('alt="Vista previa de design-3.png"')
            ->set('pendingDesignImages', [UploadedFile::fake()->image('extra.png')])
            ->assertHasNoErrors()
            ->assertSeeHtml('alt="Vista previa de extra.png"')
            ->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $this->assertSame(['design-0.png', 'design-1.png', 'design-2.png', 'design-4.png', 'design-5.png', 'design-6.png', 'design-7.png', 'extra.png'], array_column($quote->images, 'name'));
        $component->assertRedirect($quote->customerUrl());
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class);
    }

    #[TestWith(['pdf', 'Cada imagen debe ser PNG o JPG.'])]
    #[TestWith(['oversized', 'La imagen debe pesar menos de 12 MB.'])]
    public function test_invalid_design_uploads_preserve_previous_images_and_can_be_discarded(string $type, string $message): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $image = $type === 'pdf'
            ? UploadedFile::fake()->create('invalid.pdf', 10, 'application/pdf')
            : UploadedFile::fake()->image('invalid.png')->size(12288);
        $component = $this->requestForm($variant)
            ->set('pendingDesignImages', [UploadedFile::fake()->image('original.png')]);

        $component->set('pendingDesignImages', [$image])
            ->assertHasErrors('pendingDesignImages.0')->assertSee($message)
            ->assertSeeHtml('alt="Vista previa de original.png"')
            ->assertDontSeeHtml('alt="Vista previa de invalid.png"')
            ->call('requestQuote')->assertHasErrors('pendingDesignImages');

        $this->assertCount(1, $component->get('designImages'));
        $this->assertDatabaseCount('design_quotes', 0);
        Mail::assertNothingSent();

        $component->set('pendingDesignImages', [])
            ->call('requestQuote')->assertHasNoErrors();

        $this->assertSame(['original.png'], array_column(DesignQuote::query()->sole()->images, 'name'));
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class);
    }

    public function test_design_requests_validate_contact_images_and_product_variants(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $foreignVariant = ProductVariant::factory()->create();

        Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->set('designMode', true)->call('requestQuote')
            ->assertHasErrors(['quoteName', 'quoteEmail', 'quotePhone', 'quoteDescription', 'quoteGarments', 'designImages'])
            ->assertSee(['Falta completar algunos datos', 'Introduce tu nombre (máximo 255 caracteres).', 'Sube al menos una imagen de tu diseño.']);
        $this->requestForm($variant)
            ->set('quoteGarments.0.variant', $foreignVariant->id)
            ->set('designImages', [UploadedFile::fake()->image('oversize.jpg')->size(12288)])
            ->call('requestQuote')
            ->assertHasErrors(['quoteGarments.0.variant', 'designImages.0'])
            ->assertSee('La imagen debe pesar menos de 12 MB.')
            ->assertSee('Talla 1: Selecciona una talla disponible del color elegido.');

        $this->assertDatabaseCount('design_quotes', 0);
        Mail::assertNothingSent();
    }

    public function test_staff_can_issue_a_final_quote_and_download_its_private_design(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $path = UploadedFile::fake()->image('design.png')->store('design-quotes', 'local');
        $quote = $this->quote($variant, ['images' => [['path' => $path, 'name' => 'design.png']]]);
        $this->signInStaff();

        Livewire::test(ManageDesignQuotes::class)
            ->assertCanSeeTableRecords([$quote])
            ->callAction(TestAction::make('downloadDesign')->table($quote), ['image' => 0])
            ->assertFileDownloaded('diseno-1.png');
        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('issueQuote')->table($quote), [
                'total_amount' => '121,01', 'vat_percent' => '21', 'message' => 'Diseño acordado, envío incluido.',
            ])->assertHasNoErrors();

        $quote->refresh();
        $this->assertSame('quoted', $quote->status);
        $this->assertSame(12101, $quote->total_amount);
        $this->assertSame(2100, $quote->vat_basis_points);
        $this->assertNull($quote->emailed_at);
        Mail::assertNothingSent();
        app(OrderConfirmationEmails::class)->sendPending();
        $quote->refresh();
        $this->assertNotNull($quote->emailed_at);
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->quote->id === $quote->id);
        $this->app['auth']->shouldUse('web');
        $this->get($quote->customerUrl())->assertOk()->assertSee('121,01 €')->assertSee('Transferencia bancaria');
    }

    public function test_staff_without_order_permission_cannot_manage_quotes(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $this->assertFalse(DesignQuoteResource::canViewAny());
        $this->get(DesignQuoteResource::getUrl('index'))->assertForbidden();

        $this->assertSame('requested', $quote->fresh()->status);
    }

    public function test_acceptance_preserves_the_quoted_total_addresses_and_is_idempotent(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, [
            'status' => 'quoted', 'total_amount' => 12101, 'vat_basis_points' => 2100,
            'revision' => 1, 'message' => 'IVA y envío incluidos.',
        ]);
        CartSession::manager()->add($variant);
        $cartId = CartSession::current()->id;

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [...$this->address(), 'total_amount' => 1])
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());
        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());

        $order = Order::query()->sole();
        $this->assertSame(12101, $order->total->value);
        $this->assertSame(10001, $order->sub_total->value);
        $this->assertSame(2100, $order->tax_total->value);
        $this->assertSame(12101, $order->lines->sum('total.value'));
        $this->assertSame(3, $order->lines->sum('quantity'));
        $this->assertSame('payment-offline', $order->status);
        $this->assertNotNull($order->placed_at);
        $this->assertSame('ana@example.test', $order->billingAddress->contact_email);
        $this->assertSame('Calle de prueba 1', $order->shippingAddress->line_one);
        $this->assertSame($cartId, CartSession::current()->id);
        $this->assertSame($order->id, $quote->fresh()->order_id);
        $this->get($quote->customerUrl())->assertOk()->assertSee($order->reference)
            ->assertSee('ES00 0000 0000 0000 0000 0000')->assertDontSee('Elige cómo pagar');
        $order->update(['status' => 'payment-received']);
        $this->get($quote->customerUrl())->assertOk()->assertSee('Pago recibido')->assertDontSee('Realiza la transferencia');
    }

    public function test_acceptance_form_is_prefilled_with_the_request_details(): void
    {
        $quote = $this->quote($this->prepareProduct(), [
            'status' => 'quoted', 'total_amount' => 12100, 'vat_basis_points' => 2100, 'revision' => 1,
            'name' => 'José Alberto Martín Bomba', 'phone' => '611222333',
        ]);

        $html = $this->get($quote->customerUrl())->assertOk()
            ->assertDontSee('name="country_id"', false)
            ->assertSee('Envíos únicamente a España.')
            ->getContent();

        $this->assertMatchesRegularExpression('/name="first_name"[^>]*value="José Alberto"/', $html);
        $this->assertMatchesRegularExpression('/name="last_name"[^>]*value="Martín Bomba"/', $html);
        $this->assertMatchesRegularExpression('/id="email"[^>]*value="ana@example.test"/', $html);
        $this->assertMatchesRegularExpression('/name="contact_phone"[^>]*value="611222333"/', $html);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_quote_acceptance_sets_spain_without_trusting_a_submitted_country(bool $foreignCountry): void
    {
        $quote = $this->quote($this->prepareProduct(), [
            'status' => 'quoted', 'total_amount' => 12100, 'vat_basis_points' => 2100, 'revision' => 1,
        ]);
        $spain = Country::query()->sole();
        $address = $this->address();
        unset($address['country_id']);
        if ($foreignCountry) {
            $address['country_id'] = Country::factory()->create(['name' => 'France', 'iso2' => 'FR', 'iso3' => 'FRA'])->id;
        }

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $address)
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());

        $order = Order::query()->sole();
        $this->assertSame($spain->id, $order->shippingAddress->country_id);
        $this->assertSame($spain->id, $order->billingAddress->country_id);
        $this->assertSame($spain->id, $quote->fresh()->payment_address['country_id']);
    }

    public function test_quote_acceptance_cannot_create_an_order_without_a_configured_spanish_country(): void
    {
        $quote = $this->quote($this->prepareProduct(), [
            'status' => 'quoted', 'total_amount' => 12100, 'vat_basis_points' => 2100, 'revision' => 1,
        ]);
        Country::query()->sole()->update(['iso2' => 'FR', 'iso3' => 'FRA']);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())
            ->assertSessionHasErrors(['country_id' => 'No se puede tramitar la dirección en España. Contacta con la tienda.']);

        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertSame('quoted', $quote->fresh()->status);
    }

    public function test_an_edited_phone_is_saved_in_the_order_addresses(): void
    {
        $quote = $this->quote($this->prepareProduct(), [
            'status' => 'quoted', 'total_amount' => 12100, 'vat_basis_points' => 2100, 'revision' => 1,
        ]);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [...$this->address(), 'contact_phone' => '699888777'])
            ->assertSessionHasNoErrors();

        $this->assertSame('699888777', Order::query()->sole()->shippingAddress->contact_phone);
    }

    public function test_shared_design_quote_creates_the_order_when_everyone_has_paid(): void
    {
        $quote = $this->payableDesignQuote();
        $payments = app(ManualQuotePayments::class);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [
            ...$this->address(), 'payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();
        $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
        $this->assertSame([6051, 6050], $shares->pluck('amount')->all());
        $this->get($payments->statusUrl($quote, true))->assertOk()->assertSee('Luis');
        $this->signInStaff();
        $payments->markManual($quote, $shares[0]->id, 'ana@example.test');
        $this->assertDatabaseCount('lunar_orders', 0);
        $payments->markManual($quote, $shares[1]->id, 'luis@example.test');

        $order = Order::query()->sole();
        $this->assertSame(12101, $order->total->value);
        $this->assertSame('payment-received', $order->status);
        $this->assertSame(12101, $order->transactions->sum('amount.value'));
        $this->assertSame('accepted', $quote->fresh()->status);
    }

    public function test_card_design_quote_creates_the_order_after_the_payment_is_confirmed(): void
    {
        $quote = $this->payableDesignQuote();
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => Http::response([
            'id' => 'cs_design', 'url' => 'https://checkout.stripe.com/design', 'expires_at' => (int) $request->data()['expires_at'],
        ]));

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [...$this->address(), 'payment_method' => 'stripe'])
            ->assertRedirect('https://checkout.stripe.com/design');
        $this->assertDatabaseCount('lunar_orders', 0);
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        $this->assertTrue(app(ManualQuotePayments::class)->receiveStripe([
            'id' => 'cs_design', 'payment_intent' => 'pi_design', 'amount_total' => 12101, 'currency' => 'eur',
            'metadata' => ['manual_quote_share_id' => (string) $attempt->manual_quote_share_id, 'manual_quote_attempt_key' => $attempt->request_key],
        ], 'evt_design'));

        $order = Order::query()->sole();
        $this->assertSame('payment-received', $order->status);
        $this->assertSame(12101, $order->total->value);
        $this->assertDatabaseHas('lunar_transactions', ['reference' => 'pi_design', 'amount' => 12101]);
    }

    #[TestWith(['requested', 1])]
    #[TestWith(['closed', 1])]
    #[TestWith(['quoted', 2])]
    public function test_unavailable_or_revised_quotes_cannot_be_accepted(string $status, int $revision): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => $status, 'revision' => $revision, 'total_amount' => 12100, 'vat_basis_points' => 2100]);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())
            ->assertSessionHasErrors('accept');

        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertNull($quote->fresh()->order_id);
    }

    public function test_an_issued_design_quote_can_create_an_order_without_stock(): void
    {
        $variant = $this->prepareProduct();
        $variant->update(['stock' => 0]);
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());

        $order = Order::query()->sole();
        $this->assertSame(12100, $order->total->value);
        $this->assertSame(3, $order->lines->sum('quantity'));
        $this->assertSame('payment-offline', $order->status);
        $this->assertSame($order->id, $quote->fresh()->order_id);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_acceptance_errors_return_to_the_quote_even_if_the_previous_request_was_a_missing_resource(bool $changedProduct): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);
        $address = $this->address();
        if ($changedProduct) {
            $variant->delete();
        } else {
            unset($address['line_one']);
        }
        $this->get($quote->customerUrl())->assertOk();
        $this->get('/missing-quote-resource')->assertNotFound();

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $address)
            ->assertRedirect($quote->customerUrl())
            ->assertSessionHasErrors($changedProduct ? 'accept' : 'line_one')
            ->assertSessionHasInput('postcode', '28001');

        $this->get($quote->customerUrl())->assertOk();
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertSame('quoted', $quote->fresh()->status);
    }

    public function test_acceptance_does_not_replace_the_requested_size_if_a_variant_has_changed(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);
        $size = ProductOption::factory()->create();
        $value = ProductOptionValue::factory()->create(['product_option_id' => $size->id]);
        $variant->values()->attach($value);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())
            ->assertSessionHasErrors('accept');

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_private_tracking_and_images_do_not_accept_a_numeric_id_or_another_token(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);

        $this->get('/presupuestos/'.$quote->id)->assertNotFound();
        $this->get('/presupuestos/'.str_repeat('x', 64))->assertNotFound();
        $this->get(route('design-quotes.image', ['quotation' => $quote->token, 'index' => 0]))->assertNotFound();
        $this->post('/presupuestos/'.str_repeat('x', 64).'/aceptar', $this->address())->assertNotFound();

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_failed_confirmation_email_keeps_the_request_and_is_retried(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Exceptions::fake();
        Mail::shouldReceive('to')->once()->with('ana@example.test')->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new TransportException('SMTP unavailable'));
        Mail::shouldReceive('to')->once()->with('gestion@vaed.es')->andReturnSelf();
        Mail::shouldReceive('send')->once()->with(\Mockery::type(QuoteRequestAdminMail::class))->andReturnNull();

        $component = $this->requestForm($variant)
            ->set('designImages', [UploadedFile::fake()->image('design.png')])
            ->call('requestQuote')->assertHasNoErrors();

        $quote = DesignQuote::query()->sole();
        $component->assertRedirect($quote->customerUrl());
        $this->assertNull($quote->emailed_at);
        Storage::disk('local')->assertExists($quote->images[0]['path']);
        $this->get($quote->customerUrl())->assertOk();
        app(OrderConfirmationEmails::class)->sendPending();
        Exceptions::assertReported(TransportException::class);
        $this->assertDatabaseHas('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-request', 'sent_at' => null]);
        Mail::shouldReceive('getDefaultDriver')->andReturn('array');
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->hasTo('ana@example.test'));
        Mail::assertSentCount(1);
        $this->assertNotNull($quote->fresh()->emailed_at);
    }

    public function test_a_failed_quote_email_can_be_retried_without_changing_the_offer(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $this->signInStaff();
        Exceptions::fake();
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new TransportException('SMTP unavailable'));

        Livewire::test(ManageDesignQuotes::class)->callAction(TestAction::make('issueQuote')->table($quote), [
            'total_amount' => '121', 'vat_percent' => '21', 'message' => 'Diseño aprobado.',
        ]);

        $quote->refresh();
        $this->assertSame('quoted', $quote->status);
        $this->assertSame(12100, $quote->total_amount);
        $this->assertNull($quote->emailed_at);
        app(OrderConfirmationEmails::class)->sendPending();
        Exceptions::assertReported(TransportException::class);
        Mail::shouldReceive('getDefaultDriver')->andReturn('array');
        Mail::fake();
        Livewire::test(ManageDesignQuotes::class)->callAction(TestAction::make('resendQuote')->table($quote))->assertHasNoErrors();
        $this->assertSame(1, DB::table('customer_confirmation_emails')->where('design_quote_id', $quote->id)->count());
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertNotNull($quote->fresh()->emailed_at);
        $this->assertSame(1, $quote->fresh()->revision);
        Mail::assertSent(DesignQuoteMail::class);
    }

    public function test_pending_request_email_is_cancelled_if_a_newer_offer_exists(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $emails = app(OrderConfirmationEmails::class);
        $emails->recordQuoteRequest($quote);
        $quote->update(['status' => 'quoted']);
        Mail::fake();

        $emails->sendPending();

        Mail::assertSent(QuoteRequestAdminMail::class, fn (QuoteRequestAdminMail $mail): bool => $mail->hasTo('gestion@vaed.es'));
        Mail::assertNotSent(DesignQuoteMail::class);
        $this->assertDatabaseHas('customer_confirmation_emails', [
            'design_quote_id' => $quote->id, 'type' => 'quote-request', 'sent_at' => null,
        ]);
        $this->assertNotNull(DB::table('customer_confirmation_emails')->where('design_quote_id', $quote->id)
            ->where('type', 'quote-request')->value('cancelled_at'));
    }

    public function test_new_quote_requests_notify_management_once_even_if_the_customer_mail_has_already_been_sent(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $emails = app(OrderConfirmationEmails::class);
        Mail::fake();
        $emails->recordQuoteRequest($quote);
        $emails->recordQuoteRequest($quote);

        $emails->sendPending();
        $emails->sendPending();

        Mail::assertSent(QuoteRequestAdminMail::class, function (QuoteRequestAdminMail $mail) use ($quote): bool {
            $mail->assertSeeInHtml('Camiseta del equipo');
            $mail->assertSeeInHtml('Gestionar presupuestos');

            return $mail->hasTo('gestion@vaed.es') && $mail->quote->is($quote);
        });
        Mail::assertSentCount(2);
        $this->assertDatabaseHas('customer_confirmation_emails', [
            'design_quote_id' => $quote->id, 'type' => 'admin-quote-request', 'attempts' => 1,
        ]);
    }

    public function test_failed_management_notifications_are_retried_without_blocking_the_customer_receipt(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $emails = app(OrderConfirmationEmails::class);
        config(['services.quote_notification_email' => 'invalid']);
        Exceptions::fake();
        Mail::fake();
        $emails->recordQuoteRequest($quote);

        $emails->sendPending();

        Mail::assertSent(DesignQuoteMail::class);
        Mail::assertNotSent(QuoteRequestAdminMail::class);
        Exceptions::assertReported(\RuntimeException::class);
        $this->assertDatabaseHas('customer_confirmation_emails', [
            'design_quote_id' => $quote->id, 'type' => 'admin-quote-request', 'sent_at' => null, 'attempts' => 1,
        ]);
        config(['services.quote_notification_email' => 'gestion@vaed.es']);
        $this->travel(5)->minutes();
        $emails->sendPending();
        $emails->sendPending();

        Mail::assertSent(QuoteRequestAdminMail::class, fn (QuoteRequestAdminMail $mail): bool => $mail->hasTo('gestion@vaed.es'));
        Mail::assertSentCount(2);
    }

    public function test_only_the_latest_pending_quote_revision_is_sent(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant);
        $this->signInStaff();
        Mail::fake();

        $quotes = app(DesignQuotes::class);
        $quotes->issue($quote, ['total_amount' => '100', 'vat_percent' => '21', 'message' => 'Primera oferta']);
        $quotes->issue($quote, ['total_amount' => '120', 'vat_percent' => '21', 'message' => 'Oferta actualizada']);
        app(OrderConfirmationEmails::class)->sendPending();
        app(OrderConfirmationEmails::class)->sendPending();

        Mail::assertSentCount(1);
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->quote->revision === 2
            && $mail->quote->message === 'Oferta actualizada');
        $this->assertSame(1, DB::table('customer_confirmation_emails')
            ->where('design_quote_id', $quote->id)->whereNotNull('cancelled_at')->count());
    }

    public function test_rejected_quotes_do_not_create_orders_and_cannot_be_reissued(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);

        $this->post(route('design-quotes.reject', ['quotation' => $quote->token]), ['revision' => 1])
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());

        $this->assertSame('rejected', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->signInStaff();
        Livewire::test(ManageDesignQuotes::class)->assertActionHidden(TestAction::make('issueQuote')->table($quote));
    }

    public function test_acceptance_requires_transfer_configuration(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);
        config(['lunar.payments.types.bank-transfer.iban' => '']);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $this->address())->assertSessionHasErrors('accept');

        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertSame('quoted', $quote->fresh()->status);
    }

    public function test_acceptance_requires_a_delivery_address_and_explicit_consent(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['status' => 'quoted', 'revision' => 1, 'total_amount' => 12100, 'vat_basis_points' => 2100]);
        $address = $this->address();
        unset($address['line_one'], $address['accept_terms']);

        $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), $address)
            ->assertSessionHasErrors(['line_one', 'accept_terms']);

        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_design_requests_limit_images_and_total_garments(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $images = [];
        for ($index = 0; $index < 9; $index++) {
            $images[] = UploadedFile::fake()->image('design-'.$index.'.png');
        }
        $form = $this->requestForm($variant)->set('designImages', $images);

        $form->call('requestQuote')->assertHasErrors('designImages')->assertSee('Puedes subir hasta 8 imágenes.')
            ->set('designImages', [$images[0]])
            ->set('quoteGarments.0.quantity', 100)->call('addQuoteGarment')
            ->call('requestQuote')->assertHasErrors('quoteGarments')
            ->assertSee('Puedes solicitar hasta 100 prendas por presupuesto.');

        $this->assertDatabaseCount('design_quotes', 0);
        Mail::assertNothingSent();
    }

    public function test_design_requests_require_accepting_that_personalized_products_cannot_be_returned(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();

        $this->requestForm($variant)->set('acceptsNoReturns', false)
            ->set('designImages', [UploadedFile::fake()->image('design.png')])
            ->assertSee('Entiendo que los productos personalizados', false)
            ->assertSee(route('personalized-returns.view'), false)
            ->call('requestQuote')->assertHasErrors(['acceptsNoReturns' => 'accepted'])
            ->assertSee(AddToCart::NO_RETURNS_MESSAGE);

        $this->assertDatabaseCount('design_quotes', 0);
        Mail::assertNothingSent();
    }

    public function test_rate_limited_design_requests_do_not_store_images_or_send_mail(): void
    {
        $variant = $this->prepareProduct();
        Storage::fake('local');
        Mail::fake();
        $key = 'design-quote-email:'.hash('sha256', 'ana@example.test');
        for ($index = 0; $index < 5; $index++) {
            RateLimiter::hit($key, 3600);
        }

        $this->requestForm($variant)->set('designImages', [UploadedFile::fake()->image('design.png')])
            ->call('requestQuote')->assertHasErrors('quoteEmail');

        $this->assertDatabaseCount('design_quotes', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('design-quotes'));
        Mail::assertNothingSent();
    }

    public function test_request_mail_contains_the_private_tracking_link_and_escaped_customer_content(): void
    {
        $variant = $this->prepareProduct();
        $quote = $this->quote($variant, ['name' => '<script>alert(1)</script>']);

        (new DesignQuoteMail($quote))->assertSeeInHtml($quote->customerUrl())
            ->assertDontSeeInHtml('<script>', false);
        $this->get($quote->customerUrl())->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    private function prepareProduct(): ProductVariant
    {
        config([
            'scout.driver' => null,
            'mail.default' => 'smtp',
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
        TaxZone::factory()->create(['default' => true, 'zone_type' => 'country', 'price_display' => 'tax_inclusive']);
        $product = Product::factory()->create(['attribute_data' => [
            'name' => new Text('Camiseta del equipo'),
            ProductPersonalization::OPTIONS['front_crest']['handle'] => new Toggle(true),
        ]]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'tax_class_id' => TaxClass::getDefault()->id,
            'stock' => 10, 'purchasable' => 'in_stock',
        ]);
        Price::factory()->create([
            'priceable_type' => $variant->getMorphClass(), 'priceable_id' => $variant->id,
            'currency_id' => Currency::getDefault()->id, 'price' => 2000, 'min_quantity' => 1,
        ]);

        return $variant;
    }

    private function requestForm(ProductVariant $variant): Testable
    {
        return Livewire::test(AddToCart::class, ['purchasable' => $variant])
            ->set('designMode', true)->call('addQuoteGarment')
            ->set('quoteGarments.0.quantity', 3)
            ->set('quoteName', 'ANA')->set('quoteEmail', 'ana@example.test')
            ->set('quotePhone', '600000000')->set('quoteDescription', 'Diseño en el frontal.')
            ->set('acceptsNoReturns', true);
    }

    private function quote(ProductVariant $variant, array $attributes = []): DesignQuote
    {
        return DesignQuote::factory()->create([
            'product_id' => $variant->product_id, 'channel_id' => Channel::getDefault()->id,
            'product_name' => 'Camiseta del equipo', 'name' => 'ANA', 'email' => 'ana@example.test',
            'offered_at' => ($attributes['status'] ?? null) === 'quoted' ? now() : null,
            'garments' => [['variant_id' => $variant->id, 'quantity' => 3, 'option' => 'M, Rojo', 'sku' => $variant->sku, 'option_value_ids' => $variant->values->pluck('id')->sort()->values()->all()]],
            ...$attributes,
        ]);
    }

    private function payableDesignQuote(): DesignQuote
    {
        config([
            'services.stripe.secret' => 'sk_test_example',
            'services.stripe.webhook_secret' => 'whsec_example',
            'services.stripe.test_mode' => true,
            'services.quote_alert_email' => 'alerts@example.test',
        ]);

        return $this->quote($this->prepareProduct(), [
            'status' => 'quoted', 'total_amount' => 12101, 'vat_basis_points' => 2100, 'revision' => 1, 'message' => 'Todo incluido.',
        ]);
    }

    private function signInStaff(): void
    {
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
    }

    private function address(): array
    {
        return [
            'revision' => 1, 'accept_terms' => '1', 'first_name' => 'Ana', 'last_name' => 'García',
            'line_one' => 'Calle de prueba 1', 'city' => 'Madrid', 'postcode' => '28001',
            'country_id' => Country::query()->sole()->id,
        ];
    }
}
