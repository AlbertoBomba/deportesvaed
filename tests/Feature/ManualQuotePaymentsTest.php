<?php

namespace Tests\Feature;

use App\Mail\OrderStatusMail;
use App\Mail\QuoteAcceptedMail;
use App\Mail\QuotePaymentReviewMail;
use App\Mail\SharedQuoteUpdateMail;
use App\Models\DesignQuote;
use App\Support\DesignQuoteMail;
use App\Support\DesignQuotes;
use App\Support\ManageDesignQuotes;
use App\Support\ManualQuoteDrafts;
use App\Support\ManualQuotePayments;
use App\Support\OrderConfirmationEmails;
use App\Support\OrderStatusEmails;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Lunar\Admin\Filament\Resources\OrderResource\Pages\ListOrders;
use Lunar\Admin\Filament\Resources\OrderResource\Pages\ManageOrder;
use Lunar\Admin\Models\Staff;
use Lunar\FieldTypes\Text;
use Lunar\Models\Channel;
use Lunar\Models\Country;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Order;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Lunar\Models\TaxClass;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ManualQuotePaymentsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_staff_can_choose_recipients_and_queue_a_status_message(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        Mail::fake();
        auth()->shouldUse('staff');

        Livewire::test(ManageOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('update_status', [
                'status' => 'dispatched',
                'recipient_addresses' => ['ana@example.test'],
                'additional_email' => 'other@example.test',
                'additional_content' => 'El paquete sale hoy.',
            ])->assertHasNoErrors();

        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertSame(2, DB::table('customer_confirmation_emails')->where('type', 'like', 'order-status:%')->count());
        Mail::assertNothingSent();
        $order->update(['status' => 'payment-review']);
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(OrderStatusMail::class, function (OrderStatusMail $mail): bool {
            $mail->assertSeeInHtml('El paquete sale hoy.');
            $mail->assertSeeInHtml('Enviado');

            return $mail->hasTo('ana@example.test')
                && $mail->statusLabel === 'Enviado' && $mail->message === 'El paquete sale hoy.';
        });
        Mail::assertSent(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->hasTo('other@example.test'));
    }

    public function test_status_changes_without_recipients_do_not_queue_status_email(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        auth()->shouldUse('staff');

        Livewire::test(ManageOrder::class, ['record' => $order->getRouteKey()])
            ->callAction('update_status', ['status' => 'dispatched'])->assertHasNoErrors();

        $this->assertSame('dispatched', $order->fresh()->status);
        $this->assertSame(0, DB::table('customer_confirmation_emails')->where('type', 'like', 'order-status:%')->count());
    }

    public function test_bulk_status_update_queues_only_selected_notifications_and_retries_failures(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        Mail::fake();
        Exceptions::fake();
        auth()->shouldUse('staff');

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('update_status', [$order], [
                'status' => 'dispatched',
                'notify_customer' => true,
                'additional_content' => 'Enviado.',
            ])->assertHasNoErrors();

        $this->assertSame('dispatched', $order->fresh()->status);
        $pending = DB::table('customer_confirmation_emails')->where('type', 'like', 'order-status:%')->sole();
        config(['mail.default' => 'log']);
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertSame(1, DB::table('customer_confirmation_emails')->where('id', $pending->id)->value('attempts'));
        $this->assertNull(DB::table('customer_confirmation_emails')->where('id', $pending->id)->value('sent_at'));
        Mail::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->hasTo('ana@example.test'));
        $this->assertNotNull(DB::table('customer_confirmation_emails')->where('id', $pending->id)->value('sent_at'));
    }

    public function test_status_update_rejects_unselected_addresses_and_unauthorized_staff(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $initialStatus = $order->status;

        try {
            OrderStatusEmails::update(new Collection([$order]), [
                'status' => 'dispatched', 'recipient_addresses' => ['foreign@example.test'],
            ], false);
            $this->fail('A foreign recipient must not be accepted as a contact address.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('recipient_addresses', $exception->errors());
        }
        $this->assertSame($initialStatus, $order->fresh()->status);
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        $this->expectException(HttpException::class);
        OrderStatusEmails::update(new Collection([$order]), ['status' => 'dispatched'], true);
    }

    public function test_staff_can_send_a_manual_quote_with_the_agreed_prices(): void
    {
        $quote = $this->draft();
        Mail::fake();

        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('sendManualQuote')->table($quote))
            ->assertHasNoErrors();

        $this->assertSame('quoted', $quote->fresh()->status);
        $this->assertSame(4417, $quote->fresh()->total_amount);
        Mail::assertNothingSent();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->hasTo('ana@example.test'));
        $this->get($quote->customerUrl())->assertOk()->assertSee('44,17 €')->assertSee('Pago compartido');
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_quote_shows_one_choice_per_payment_method_and_one_shared_payment_form(): void
    {
        $quote = $this->issued();

        $response = $this->get($quote->customerUrl())->assertOk()
            ->assertSee('Transferencia bancaria')
            ->assertSee('Pago compartido')
            ->assertSee('el capitán de un equipo', false);

        $html = $response->getContent();
        $this->assertSame(3, substr_count($html, 'name="payment_method"'));
        $this->assertSame(1, substr_count($html, 'name="participants"'));
        $this->assertSame(1, substr_count($html, 'name="payment_days"'));
        $this->assertStringContainsString('x-show="paymentMethod === \'shared\'"', $html);
    }

    #[TestWith(['log'])]
    #[TestWith(['array'])]
    public function test_non_sending_mailer_retries_the_quote_after_configuration(string $mailer): void
    {
        $quote = $this->draft();
        config(['mail.default' => $mailer]);
        Mail::fake();
        Exceptions::fake();

        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('sendManualQuote')->table($quote));
        Notification::assertNotified('Presupuesto guardado; correo pendiente de envío');
        $this->assertSame('quoted', $quote->fresh()->status);
        $this->assertNull($quote->fresh()->emailed_at);
        Mail::assertNothingSent();

        app(OrderConfirmationEmails::class)->sendPending();
        Exceptions::assertReported(TransportException::class);
        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertNotNull($quote->fresh()->emailed_at);
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->hasTo('ana@example.test'));
    }

    public function test_failover_to_log_does_not_mark_a_payment_review_alert_as_sent(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 1]);
        $this->travel(2)->days();
        config(['mail.default' => 'failover']);
        Mail::fake();
        Exceptions::fake();
        app(ManualQuotePayments::class)->checkReviews();
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertNull($quote->fresh()->payment_review_notified_at);
        Mail::assertNothingSent();
        Exceptions::assertReported(TransportException::class);
        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertNotNull($quote->fresh()->payment_review_notified_at);
        Mail::assertSent(QuotePaymentReviewMail::class, fn ($mail): bool => $mail->hasTo('alerts@example.test'));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_manual_transfer_creates_one_order_for_the_exact_agreed_amount(bool $cachedRoutes): void
    {
        $quote = $this->issued();
        if ($cachedRoutes) {
            $router = app('router');
            $router->setCompiledRoutes($router->getRoutes()->compile());
        }
        $this->get($quote->customerUrl())->assertOk()
            ->assertSee(route('design-quotes.accept', ['quotation' => $quote->token]));
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame(4417, $order->total->value);
        $this->assertSame(3150, $order->sub_total->value);
        $this->assertSame(605, $order->shipping_total->value);
        $this->assertSame(767, $order->tax_total->value);
        $this->assertSame('payment-offline', $order->status);
        $this->assertSame(1050, $order->lines->first()->unit_price->value);
        $this->assertSame(4417, $order->lines->sum('total.value'));
        $this->assertSame(105, $order->lines->firstWhere('type', 'shipping')->tax_total->value);
        $this->get($quote->customerUrl())->assertOk()->assertSee($order->reference)->assertSee('ES00 0000');
    }

    #[TestWith(['bank-transfer'])]
    #[TestWith(['stripe'])]
    #[TestWith(['shared'])]
    public function test_issued_quotes_can_be_accepted_and_paid_without_stock(string $method): void
    {
        $quote = $this->issued();
        ProductVariant::query()->findOrFail($quote->garments[0]['variant_id'])->update(['stock' => 0]);
        if ($method !== 'bank-transfer') {
            $this->fakeStripe();
        }

        $this->postAcceptance($quote, [
            'payment_method' => $method, 'participants' => "Ana\nLuis", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();
        if ($method !== 'bank-transfer') {
            $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
            foreach ($shares as $index => $share) {
                if ($method === 'shared') {
                    $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), [
                        'receipt_email' => 'payer@example.test',
                    ])->assertRedirectContains('checkout.stripe.com');
                }
                $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $share->id)->sole();
                $this->postWebhook($share, $attempt, $index + 1)->assertNoContent();
            }
        }

        $order = Order::query()->sole();
        $this->assertSame(4417, $order->total->value);
        $this->assertSame(3, $order->productLines->sum('quantity'));
        $this->assertSame($method === 'bank-transfer' ? 'payment-offline' : 'payment-received', $order->status);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertSame($order->id, $quote->fresh()->order_id);
    }

    public function test_private_quote_pdf_can_be_downloaded_before_acceptance(): void
    {
        $quote = $this->issued();
        $url = route('design-quotes.pdf', ['quotation' => $quote->token]);
        $this->get($quote->customerUrl())->assertOk()->assertSee($url)->assertSee('Descargar presupuesto en PDF');

        $response = $this->get($url)->assertOk()
            ->assertDownload('presupuesto-'.$quote->id.'.pdf')
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringEndsWith("%%EOF\n", $response->getContent());
        $this->view('pdf.design-quote', ['quote' => $quote])
            ->assertSee('44,17')->assertSee('Entrega acordada.')->assertSee('Camiseta');
        $this->assertSame('quoted', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->get(route('design-quotes.pdf', ['quotation' => $quote->id]))->assertNotFound();
        $this->get(route('design-quotes.pdf', ['quotation' => str_repeat('x', 64)]))->assertNotFound();
    }

    #[TestWith([604799, true, 'bank-transfer'])]
    #[TestWith([604800, false, 'bank-transfer'])]
    #[TestWith([604801, false, 'bank-transfer'])]
    #[TestWith([604800, false, 'shared'])]
    #[TestWith([604800, false, 'stripe'])]
    public function test_quote_acceptance_has_an_exact_seven_day_deadline(int $seconds, bool $allowed, string $method): void
    {
        $this->freezeSecond();
        $quote = $this->issued();
        $this->travel($seconds)->seconds();

        $response = $this->postAcceptance($quote, [
            'payment_method' => $method, 'participants' => "Ana\nLuis", 'payment_days' => 7,
        ])->assertRedirect($quote->customerUrl());

        if ($allowed) {
            $response->assertSessionHasNoErrors();
            $this->assertSame('accepted', $quote->fresh()->status);
            $this->assertDatabaseCount('lunar_orders', 1);
        } else {
            $response->assertSessionHasErrors(['accept' => 'El plazo de 7 días para aceptar este presupuesto ha terminado. Contacta con VAED para solicitar un nuevo enlace.']);
            $this->assertSame('quoted', $quote->fresh()->status);
            $this->assertDatabaseCount('lunar_orders', 0);
            $this->assertDatabaseCount('manual_quote_shares', 0);
            $this->assertDatabaseMissing('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-accepted']);
            $this->get($quote->customerUrl())->assertOk()->assertSee('Solicitar un nuevo enlace')
                ->assertDontSee('name="accept_terms"', false)->assertSee('Descargar presupuesto en PDF');
            $this->get(route('design-quotes.pdf', ['quotation' => $quote->token]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_acceptance_before_expiry_can_be_repeated_and_shared_payments_can_finish_after_the_offer_expires(): void
    {
        $this->freezeSecond();
        $quote = $this->issued();
        $payment = ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 30];
        $this->postAcceptance($quote, $payment)->assertSessionHasNoErrors();
        $this->travel(8)->days();

        $this->postAcceptance($quote, $payment)->assertSessionHasNoErrors();
        $payments = app(ManualQuotePayments::class);
        foreach (DB::table('manual_quote_shares')->get() as $share) {
            $payments->markManual($quote, $share->id, 'payer@example.test');
        }

        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_orders', 1);
        $this->assertSame('payment-received', Order::query()->sole()->status);
    }

    public function test_staff_can_renew_an_expired_quote_with_a_new_link_and_seven_days_to_accept(): void
    {
        $this->freezeSecond();
        $quote = $this->issued();
        $oldUrl = $quote->customerUrl();
        $oldToken = $quote->token;
        $this->travel(7)->days();
        Mail::fake();
        auth()->shouldUse('staff');

        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('renewQuote')->table($quote))->assertHasNoErrors();

        $quote->refresh();
        $this->assertNotSame($oldToken, $quote->token);
        $this->assertSame(2, $quote->revision);
        $this->assertTrue($quote->offered_at->eq(now()));
        auth()->shouldUse('web');
        $this->get($oldUrl)->assertNotFound();
        $this->get($quote->customerUrl())->assertOk()->assertSee('name="accept_terms"', false);
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, fn (DesignQuoteMail $mail): bool => $mail->quote->token === $quote->token);
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer', 'revision' => 2])
            ->assertSessionHasNoErrors()->assertRedirect($quote->customerUrl());
        $this->assertSame('accepted', $quote->fresh()->status);
    }

    #[TestWith(['quoted'])]
    #[TestWith(['accepted'])]
    #[TestWith(['collecting'])]
    public function test_renewal_cannot_replace_an_active_or_already_accepted_offer(string $status): void
    {
        $quote = $this->issued();
        if ($status !== 'quoted') {
            $this->postAcceptance($quote, [
                'payment_method' => $status === 'accepted' ? 'bank-transfer' : 'shared',
                'participants' => "Ana\nLuis", 'payment_days' => 30,
            ])->assertSessionHasNoErrors();
        }
        $original = $quote->fresh()->getRawOriginal();

        try {
            app(DesignQuotes::class)->renew($quote);
            $this->fail('An active or accepted quote must not be renewed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('quotation', $exception->errors());
        }

        $this->assertSame($original, $quote->fresh()->getRawOriginal());
    }

    public function test_renewing_an_expired_quote_requires_authorized_staff(): void
    {
        $quote = $this->issued();
        $this->travel(7)->days();
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');

        $this->expectException(HttpException::class);
        app(DesignQuotes::class)->renew($quote);
    }

    #[TestWith(['draft'])]
    #[TestWith(['requested'])]
    public function test_unissued_quotes_do_not_expose_a_pdf(string $status): void
    {
        $quote = $this->draft();
        $quote->update(['status' => $status]);

        $this->get(route('design-quotes.pdf', ['quotation' => $quote->token]))->assertNotFound();
    }

    #[TestWith(['bank-transfer'])]
    #[TestWith(['shared'])]
    public function test_acceptance_emails_a_pdf_once_and_retries_failed_delivery(string $method): void
    {
        $quote = $this->issued();
        Mail::fake();
        Exceptions::fake();
        $payment = ['payment_method' => $method, 'participants' => "Ana\nLuis", 'payment_days' => 7];
        $this->postAcceptance($quote, $payment)->assertSessionHasNoErrors();
        $this->postAcceptance($quote, $payment)->assertSessionHasNoErrors();
        config(['mail.default' => 'log']);

        app(OrderConfirmationEmails::class)->sendPending();

        Mail::assertNothingSent();
        $this->assertDatabaseHas('customer_confirmation_emails', [
            'design_quote_id' => $quote->id, 'type' => 'quote-accepted', 'attempts' => 1, 'sent_at' => null,
        ]);
        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        app(OrderConfirmationEmails::class)->sendPending();

        Mail::assertSent(QuoteAcceptedMail::class, function (QuoteAcceptedMail $mail) use ($quote): bool {
            $mail->assertSeeInHtml('Adjuntamos el presupuesto en PDF');
            $this->assertCount(1, $mail->rawAttachments);
            $attachment = $mail->rawAttachments[0];
            $this->assertSame('presupuesto-'.$quote->id.'.pdf', $attachment['name']);
            $this->assertSame('application/pdf', $attachment['options']['mime']);
            $this->assertStringStartsWith('%PDF-', $attachment['data']);

            return $mail->hasTo('ana@example.test') && $mail->quote->is($quote);
        });
        Mail::assertSent(QuoteAcceptedMail::class, 1);
        Exceptions::assertReported(TransportException::class);
    }

    public function test_accepted_payment_method_cannot_be_changed_by_reposting_the_offer(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7])
            ->assertSessionHasNoErrors();
        $this->postAcceptance($quote, ['payment_method' => 'bank-transfer'])->assertSessionHasErrors('payment_method');

        $this->assertSame('shared', $quote->fresh()->payment_method);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseCount('manual_quote_shares', 2);
    }

    public function test_single_card_payment_creates_an_order_and_confirms_it_once(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();

        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertRedirectContains('checkout.stripe.com');
        $this->assertDatabaseCount('lunar_orders', 0);
        $share = DB::table('manual_quote_shares')->sole();
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        $this->postWebhook($share, $attempt, 1)->assertNoContent();
        $this->postWebhook($share, $attempt, 1)->assertNoContent();

        $this->assertSame('payment-received', Order::query()->sole()->fresh()->status);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => Order::query()->sole()->id, 'type' => 'payment']);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => Order::query()->sole()->id, 'type' => 'order']);
        $this->assertDatabaseCount('customer_confirmation_emails', 4);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_transactions', 1);
        $this->assertDatabaseHas('lunar_transactions', ['amount' => 4417, 'reference' => 'pi_test_1']);
        $this->assertSame('evt_test_1', DB::table('manual_quote_payment_attempts')->sole()->stripe_event_id);
        Http::assertSent(function (Request $request) use ($quote): bool {
            $data = $request->data();

            return $request->hasHeader('Idempotency-Key')
                && $request->hasHeader('Stripe-Version', '2026-12-16.endive')
                && $data['allowed_payment_method_types'] === ['card']
                && $data['line_items'][0]['price_data']['unit_amount'] === 4417
                && $data['line_items'][0]['price_data']['currency'] === 'eur'
                && ! str_contains($data['success_url'], $quote->token)
                && ! str_contains($data['cancel_url'], $quote->token);
        });
    }

    public function test_shared_payments_are_split_and_only_create_an_order_when_every_share_is_paid(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, [
            'payment_method' => 'shared', 'participants' => "Ana\nLuis\nCarmen", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();
        $this->postAcceptance($quote, [
            'payment_method' => 'shared', 'participants' => "Ana\nLuis\nCarmen", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();
        $this->assertSame([1473, 1472, 1472], DB::table('manual_quote_shares')->orderBy('id')->pluck('amount')->all());
        $this->assertDatabaseCount('lunar_orders', 0);

        $payments = app(ManualQuotePayments::class);
        $url = $payments->statusUrl($quote);
        $this->get($url)->assertOk()->assertSee('Participación 1')->assertDontSee('Ana')
            ->assertDontSee('ana@example.test')->assertDontSee($quote->token);
        $this->get($payments->statusUrl($quote, true))->assertOk()->assertSee('Ana')->assertSee('Luis')->assertSee('Carmen')
            ->assertSee('14,73 €')->assertSee('14,72 €')
            ->assertDontSee('ana@example.test')->assertDontSee($quote->token);
        $this->get($url.'&participants=1')->assertForbidden();
        $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
        foreach ($shares->take(2) as $index => $share) {
            $this->post($payments->shareUrl($quote, $share->id), ['receipt_email' => "payer{$index}@example.test"])->assertRedirectContains('checkout.stripe.com');
            $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $share->id)->sole();
            $this->postWebhook($share, $attempt, $index + 1)->assertNoContent();
            $this->assertDatabaseCount('lunar_orders', 0);
            $this->assertDatabaseMissing('customer_confirmation_emails', ['type' => 'payment']);
        }
        $payments->markManual($quote, $shares[2]->id, 'carmen@example.test');

        $order = Order::query()->sole();
        $this->assertSame(4417, $order->total->value);
        $this->assertSame('payment-received', $order->status);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'order']);
        $this->assertDatabaseHas('customer_confirmation_emails', ['order_id' => $order->id, 'type' => 'payment']);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertSame(4417, $order->transactions->sum('amount.value'));
        $this->assertDatabaseCount('lunar_transactions', 3);
    }

    public function test_shared_payment_page_escapes_participant_names(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, [
            'payment_method' => 'shared', 'participants' => "Ana <script>alert(1)</script>\nLuis", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();

        $this->get(app(ManualQuotePayments::class)->statusUrl($quote, true))
            ->assertOk()
            ->assertSee('Ana &lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_shared_payment_link_keeps_names_visible_after_card_checkout(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, [
            'payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7,
        ])->assertSessionHasNoErrors();
        $payments = app(ManualQuotePayments::class);
        $share = DB::table('manual_quote_shares')->first();

        $this->get($quote->customerUrl())->assertSee($payments->statusUrl($quote, true));
        $this->post($payments->shareUrl($quote, $share->id, true), ['receipt_email' => 'payer@example.test'])->assertRedirectContains('checkout.stripe.com');

        Http::assertSent(fn (Request $request): bool => $request->data()['success_url'] === $payments->statusUrl($quote, true)
            && $request->data()['cancel_url'] === $payments->statusUrl($quote, true));
    }

    public function test_each_confirmed_shared_payment_notifies_the_payer_and_organizer_once(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->orderBy('id')->first();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test']);
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        $this->postWebhook($share, $attempt, 1)->assertNoContent();
        $this->postWebhook($share, $attempt, 1)->assertNoContent();
        $this->assertDatabaseCount('lunar_orders', 0);

        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'payment-payer') {
                return false;
            }
            $mail->assertSeeInHtml('22,09')->assertSeeInHtml('Ana');
            $mail->assertDontSeeInHtml('No se ha realizado ningún cargo real.');
            $mail->assertDontSeeInHtml('Luis');
            $mail->assertHasSubject('Pago recibido · Presupuesto #'.$mail->quote->id);

            return $mail->hasTo('payer@example.test');
        });
        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'payment-organizer' || ! $mail->hasTo('ana@example.test')) {
                return false;
            }
            $mail->assertSeeInHtml('Ana: pagado')->assertSeeInHtml('Luis: pendiente');
            $mail->assertDontSeeInHtml('No se ha realizado ningún cargo real.');

            return true;
        });
        Mail::assertSent(SharedQuoteUpdateMail::class, 2);
    }

    public function test_shared_payment_sends_one_confirmation_when_payer_is_the_organizer(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->orderBy('id')->first();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => 'Ana@Example.test']);
        $this->postWebhook($share, DB::table('manual_quote_payment_attempts')->sole(), 1)->assertNoContent();

        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'payment-payer' || ! $mail->hasTo('Ana@Example.test')) {
                return false;
            }
            $mail->assertSeeInHtml('Ana: pagado')->assertSeeInHtml('Luis: pendiente');

            return true;
        });
        Mail::assertSent(SharedQuoteUpdateMail::class, 1);
    }

    public function test_manually_recorded_shared_payment_notifies_payer_and_organizer(): void
    {
        $quote = $this->issued();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->orderBy('id')->first();

        app(ManualQuotePayments::class)->markManual($quote, $share->id, 'payer@example.test');
        $this->artisan('confirmations:send')->assertSuccessful();

        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'payment-payer' || ! $mail->hasTo('payer@example.test')) {
                return false;
            }
            $mail->assertDontSeeInHtml('No se ha realizado ningún cargo real.');

            return true;
        });
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'payment-organizer' && $mail->hasTo('ana@example.test'));
        Mail::assertSent(SharedQuoteUpdateMail::class, 2);
    }

    public function test_organizer_sees_current_payment_status_when_confirmation_is_delayed(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        foreach (DB::table('manual_quote_shares')->orderBy('id')->get() as $index => $share) {
            $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => "payer{$index}@example.test"]);
            $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $share->id)->sole();
            $this->postWebhook($share, $attempt, $index + 1)->assertNoContent();
        }

        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'payment-organizer' || $mail->participant !== 'Ana' || ! $mail->hasTo('ana@example.test')) {
                return false;
            }
            $mail->assertSeeInHtml('Ana: pagado')->assertSeeInHtml('Luis: pagado');

            return true;
        });
    }

    public function test_shared_payment_confirmations_retry_after_mail_configuration_is_restored(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        Exceptions::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->orderBy('id')->first();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test']);
        $this->postWebhook($share, DB::table('manual_quote_payment_attempts')->sole(), 1)->assertNoContent();

        config(['mail.default' => 'log']);
        app(OrderConfirmationEmails::class)->sendPending();
        $this->assertNotNull(DB::table('manual_quote_shares')->where('id', $share->id)->value('paid_at'));
        $this->assertSame(2, DB::table('customer_confirmation_emails')->where('type', 'like', 'shared-payment:%')
            ->where('attempts', 1)->whereNull('sent_at')->count());
        Mail::assertNotSent(SharedQuoteUpdateMail::class);

        config(['mail.default' => 'smtp']);
        $this->travel(5)->minutes();
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(SharedQuoteUpdateMail::class, 2);
        $this->assertSame(2, DB::table('customer_confirmation_emails')->where('type', 'like', 'shared-payment:%')
            ->whereNotNull('sent_at')->count());
    }

    public function test_legacy_payment_without_payer_email_still_notifies_organizer(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->orderBy('id')->first();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test']);
        DB::table('manual_quote_payment_attempts')->update(['receipt_email' => null]);
        $this->postWebhook($share, DB::table('manual_quote_payment_attempts')->sole(), 1)->assertNoContent();

        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'payment-organizer' && $mail->hasTo('ana@example.test'));
        Mail::assertSent(SharedQuoteUpdateMail::class, 1);
    }

    public function test_shared_payment_requires_a_receipt_email_and_keeps_attempts_bound_to_it(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $payments = app(ManualQuotePayments::class);
        $share = DB::table('manual_quote_shares')->first();
        $status = $payments->statusUrl($quote, true);
        $url = $payments->shareUrl($quote, $share->id, true);

        $this->get($status)->assertOk()->assertSee('Camiseta')->assertSee('Tiempo de juego')
            ->assertSee('Tu correo para el resguardo')->assertDontSee('ana@example.test')->assertDontSee($quote->token);
        $this->from($status)->post($url, [])->assertSessionHasErrors('receipt_email');
        $this->from($status)->post($url, ['receipt_email' => 'incorrecto'])->assertSessionHasErrors('receipt_email');
        $this->post($url, ['receipt_email' => 'payer@example.test'])->assertRedirectContains('checkout.stripe.com');
        $this->from($status)->followingRedirects()->post($url, ['receipt_email' => 'other@example.test'])
            ->assertSee('role="alertdialog"', false)->assertSee('Cerrar la sesión anterior y continuar');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->data()['customer_email'] === 'payer@example.test'
            && $request->data()['payment_intent_data']['receipt_email'] === 'payer@example.test');
        $this->travelTo(now()->addDays(7)->subMinutes(31));
        $this->get($status)->assertDontSee('name="receipt_email"', false)->assertSee('Ya no queda tiempo suficiente');
    }

    public function test_a_confirmed_replacement_closes_an_unpaid_legacy_session_before_creating_another(): void
    {
        $quote = $this->issued();
        $creates = 0;
        Http::fake(function (Request $request) use (&$creates) {
            if ($request->method() === 'GET') {
                return Http::response(['id' => 'cs_first', 'status' => 'open', 'payment_status' => 'unpaid', 'livemode' => false]);
            }
            if (str_ends_with($request->url(), '/expire')) {
                return Http::response(['id' => 'cs_first', 'status' => 'expired', 'payment_status' => 'unpaid', 'livemode' => false]);
            }
            $creates++;

            return Http::response([
                'id' => $creates === 1 ? 'cs_first' : 'cs_replacement',
                'url' => 'https://checkout.stripe.com/'.$creates,
                'expires_at' => (int) $request->data()['expires_at'],
            ]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $payments = app(ManualQuotePayments::class);
        $url = $payments->shareUrl($quote, $share->id, true);
        $status = $payments->statusUrl($quote, true);
        $this->post($url, ['receipt_email' => 'old@example.test'])->assertRedirectContains('checkout.stripe.com');
        DB::table('manual_quote_payment_attempts')->update(['receipt_email' => null]);

        $this->followingRedirects()->post($url, ['receipt_email' => 'new@example.test'])
            ->assertSee('role="alertdialog"', false)->assertSee('Cerrar la sesión anterior y continuar');
        $this->post($url, ['receipt_email' => 'new@example.test', 'replace_payment' => '1'])->assertRedirect('https://checkout.stripe.com/2');
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_first', 'status' => 'expired']);
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_replacement', 'status' => 'open', 'receipt_email' => 'new@example.test']);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/expire')
            && $request->hasHeader('Idempotency-Key')
            && $request->hasHeader('Content-Type', 'application/x-www-form-urlencoded'));
    }

    public function test_a_paid_or_unconfirmed_stripe_session_is_never_replaced(): void
    {
        $quote = $this->issued();
        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response(['id' => 'cs_first', 'status' => 'complete', 'payment_status' => 'paid', 'livemode' => false]);
            }

            return Http::response(['id' => 'cs_first', 'url' => 'https://checkout.stripe.com/first', 'expires_at' => (int) $request->data()['expires_at']]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $payments = app(ManualQuotePayments::class);
        $url = $payments->shareUrl($quote, $share->id);
        $this->post($url, ['receipt_email' => 'old@example.test'])->assertRedirectContains('checkout.stripe.com');
        $this->post($url, ['receipt_email' => 'new@example.test', 'replace_payment' => '1'])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('manual_quote_payment_attempts', 1);
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_first', 'status' => 'open']);
        Http::assertSentCount(2);
    }

    public function test_a_replacement_is_blocked_if_stripe_cannot_confirm_the_expiration(): void
    {
        $quote = $this->issued();
        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                return Http::response(['id' => 'cs_first', 'status' => 'open', 'payment_status' => 'unpaid', 'livemode' => false]);
            }
            if (str_ends_with($request->url(), '/expire')) {
                return Http::failedConnection();
            }

            return Http::response(['id' => 'cs_first', 'url' => 'https://checkout.stripe.com/first', 'expires_at' => (int) $request->data()['expires_at']]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $url = app(ManualQuotePayments::class)->shareUrl($quote, $share->id);
        $this->post($url, ['receipt_email' => 'old@example.test'])->assertRedirectContains('checkout.stripe.com');
        $this->post($url, ['receipt_email' => 'new@example.test', 'replace_payment' => '1'])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('manual_quote_payment_attempts', 1);
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_first', 'status' => 'open']);
    }

    public function test_replacement_can_resume_after_a_timeout_if_stripe_confirms_expiration(): void
    {
        $quote = $this->issued();
        $expired = false;
        $creates = 0;
        Http::fake(function (Request $request) use (&$expired, &$creates) {
            if ($request->method() === 'GET') {
                return Http::response(['id' => 'cs_first', 'status' => $expired ? 'expired' : 'open', 'payment_status' => 'unpaid', 'livemode' => false]);
            }
            if (str_ends_with($request->url(), '/expire')) {
                $expired = true;

                return Http::failedConnection();
            }
            $creates++;

            return Http::response([
                'id' => $creates === 1 ? 'cs_first' : 'cs_new',
                'url' => 'https://checkout.stripe.com/'.$creates,
                'expires_at' => (int) $request->data()['expires_at'],
            ]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $url = app(ManualQuotePayments::class)->shareUrl($quote, $share->id);
        $this->post($url, ['receipt_email' => 'old@example.test'])->assertRedirectContains('checkout.stripe.com');
        $this->post($url, ['receipt_email' => 'new@example.test', 'replace_payment' => '1'])->assertSessionHasErrors('payment');
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_first', 'status' => 'open']);
        $this->post($url, ['receipt_email' => 'new@example.test', 'replace_payment' => '1'])->assertRedirect('https://checkout.stripe.com/2');
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_session_id' => 'cs_first', 'status' => 'expired']);
        $this->assertDatabaseCount('manual_quote_payment_attempts', 2);
    }

    public function test_deadline_notifies_payer_and_admin_and_allows_only_a_reconciled_partial_order(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 1]);
        $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
        $payments = app(ManualQuotePayments::class);
        $this->post($payments->shareUrl($quote, $shares[0]->id), ['receipt_email' => 'payer@example.test']);
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        $this->postWebhook($shares[0], $attempt, 1)->assertNoContent();
        $this->travel(2)->days();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('confirmations:send')->assertSuccessful();

        Mail::assertSent(SharedQuoteUpdateMail::class, function (SharedQuoteUpdateMail $mail): bool {
            if ($mail->kind !== 'admin') {
                return false;
            }
            $mail->assertSeeInHtml('Camiseta')->assertSeeInHtml('Ana')->assertSeeInHtml('Luis');

            return $mail->hasTo('gestion@vaed.es');
        });
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'deadline' && $mail->hasTo('payer@example.test'));
        Mail::assertSent(SharedQuoteUpdateMail::class, 4);
        $this->assertSame('payment_review', $quote->fresh()->status);
        $data = ['items' => [['index' => 0, 'quantity' => 1, 'unit_price' => '18.26']], 'shipping_amount' => '0'];
        $unresolvedId = DB::table('manual_quote_payment_attempts')->insertGetId([
            'manual_quote_share_id' => $shares[1]->id,
            'request_key' => (string) Str::uuid(),
            'expires_at' => now(),
            'status' => 'creating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            $payments->createPartialOrder($quote, $data);
            $this->fail('No se puede tramitar mientras haya un intento sin resolver.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        DB::table('manual_quote_payment_attempts')->where('id', $unresolvedId)->update(['status' => 'expired']);
        try {
            $payments->createPartialOrder($quote, [...$data, 'shipping_amount' => '1']);
            $this->fail('El total debe coincidir con los pagos recibidos.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }
        auth()->shouldUse('staff');
        Livewire::test(ManageDesignQuotes::class)
            ->callAction(TestAction::make('createPartialOrder')->table($quote->fresh()), $data)
            ->assertHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame(2209, $order->total->value);
        $this->assertSame(1, $order->lines()->where('type', 'physical')->sum('quantity'));
        $this->assertSame(2209, $order->transactions->sum('amount.value'));
        $this->assertSame(4417, $quote->fresh()->total_amount);
        $this->assertSame('accepted', $quote->fresh()->status);
        $this->get($payments->statusUrl($quote, true))->assertSee('Pedido revisado por VAED')->assertSee('Total del pedido revisado')->assertSee('22,09 €');
        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'partial' && $mail->hasTo('payer@example.test'));
    }

    public function test_all_payers_receive_order_and_status_updates(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        foreach (DB::table('manual_quote_shares')->orderBy('id')->get() as $index => $share) {
            $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => "player{$index}@example.test"]);
            $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $share->id)->sole();
            $this->postWebhook($share, $attempt, $index + 1)->assertNoContent();
        }
        $order = Order::query()->sole();
        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'completed' && $mail->hasTo('player0@example.test'));
        Mail::assertSent(SharedQuoteUpdateMail::class, fn (SharedQuoteUpdateMail $mail): bool => $mail->kind === 'completed' && $mail->hasTo('player1@example.test'));
        OrderStatusEmails::update(new Collection([$order]), ['status' => 'dispatched'], false);
        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSent(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->hasTo('player0@example.test'));
        Mail::assertSent(OrderStatusMail::class, fn (OrderStatusMail $mail): bool => $mail->hasTo('player1@example.test'));
    }

    public function test_an_open_stripe_attempt_cannot_be_marked_as_manually_paid(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $payments = app(ManualQuotePayments::class);
        $this->post($payments->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test'])->assertRedirectContains('checkout.stripe.com');
        $this->post($payments->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test'])->assertRedirectContains('checkout.stripe.com');
        Http::assertSentCount(1);
        $this->expectException(ValidationException::class);
        $payments->markManual($quote, $share->id, 'payer@example.test');
    }

    public function test_mismatched_webhook_does_not_confirm_a_share(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id), ['receipt_email' => 'payer@example.test']);
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        $this->postWebhook($share, $attempt, 1, ['amount_total' => 1])->assertStatus(400);
        $this->postWebhook($share, $attempt, 1, ['id' => 'cs_wrong'])->assertStatus(400);
        $this->postWebhook($share, $attempt, 1, [], 't='.now()->timestamp.',v1='.str_repeat('0', 64))->assertStatus(400);
        $this->assertNull(DB::table('manual_quote_shares')->where('id', $share->id)->value('paid_at'));
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_expired_shared_quotes_are_reviewed_and_an_admin_is_emailed(): void
    {
        $quote = $this->issued();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 1]);
        $this->travel(2)->days();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        Mail::assertNothingSent();
        $this->artisan('confirmations:send')->assertSuccessful();

        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertNotNull($quote->fresh()->payment_review_notified_at);
        Mail::assertSent(QuotePaymentReviewMail::class, fn ($mail): bool => $mail->hasTo('alerts@example.test'));
        Mail::assertSent(SharedQuoteUpdateMail::class, fn ($mail): bool => $mail->kind === 'admin' && $mail->hasTo('gestion@vaed.es'));
        Mail::assertSentCount(3);
        $this->assertDatabaseCount('lunar_orders', 0);

        $quote->refresh()->update(['payment_review_notified_at' => null, 'payment_review_reason' => 'Nueva incidencia']);
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('confirmations:send')->assertSuccessful();
        Mail::assertSentCount(4);
    }

    public function test_payment_completion_with_a_deleted_variant_is_kept_for_review(): void
    {
        $quote = $this->issued();
        Mail::fake();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        ProductVariant::query()->findOrFail($quote->garments[0]['variant_id'])->delete();
        $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
        $payments = app(ManualQuotePayments::class);
        $payments->markManual($quote, $shares[0]->id, 'ana@example.test');
        $payments->markManual($quote, $shares[1]->id, 'luis@example.test');

        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertSame(2, DB::table('manual_quote_shares')->whereNotNull('paid_at')->count());
        $this->assertDatabaseHas('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-payment']);
        app(OrderConfirmationEmails::class)->sendPending();
        Mail::assertSent(DesignQuoteMail::class, function (DesignQuoteMail $mail): bool {
            $mail->assertSeeInHtml('necesita revisión');

            return $mail->paymentReceived && $mail->hasTo('ana@example.test');
        });
    }

    public function test_shared_payment_cannot_start_if_the_variant_has_been_deleted(): void
    {
        $quote = $this->issued();
        ProductVariant::query()->findOrFail($quote->garments[0]['variant_id'])->delete();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7])
            ->assertSessionHasErrors('accept');

        $this->assertSame('quoted', $quote->fresh()->status);
        $this->assertDatabaseCount('manual_quote_shares', 0);
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_single_card_payment_with_a_deleted_variant_is_recorded_and_sent_for_review(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertRedirectContains('checkout.stripe.com');
        ProductVariant::query()->findOrFail($quote->garments[0]['variant_id'])->delete();
        $this->postWebhook(DB::table('manual_quote_shares')->sole(), DB::table('manual_quote_payment_attempts')->sole(), 1)
            ->assertNoContent();

        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseHas('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-payment']);
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['stripe_payment_intent' => 'pi_test_1', 'status' => 'paid']);
    }

    public function test_webhook_can_confirm_a_session_before_its_creation_response_is_saved(): void
    {
        $quote = $this->issued();
        Http::fake(function (Request $request) {
            $data = $request->data();
            $share = DB::table('manual_quote_shares')->where('id', $data['metadata']['manual_quote_share_id'])->sole();
            $attempt = DB::table('manual_quote_payment_attempts')->where('manual_quote_share_id', $share->id)->sole();
            $this->assertNull($attempt->stripe_session_id);
            $this->assertTrue(app(ManualQuotePayments::class)->receiveStripe([
                'id' => 'cs_early', 'payment_intent' => 'pi_early', 'amount_total' => $share->amount,
                'currency' => 'eur', 'metadata' => [
                    'manual_quote_share_id' => (string) $share->id,
                    'manual_quote_attempt_key' => $attempt->request_key,
                ],
            ], 'evt_early'));

            return Http::response(['id' => 'cs_early', 'url' => 'https://checkout.stripe.com/test', 'expires_at' => (int) $data['expires_at']]);
        });

        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertRedirectContains('checkout.stripe.com');
        $this->assertSame('paid', DB::table('manual_quote_payment_attempts')->sole()->status);
        $this->assertSame('payment-received', Order::query()->sole()->status);
        $this->assertDatabaseCount('lunar_transactions', 1);
    }

    public function test_late_webhook_records_the_payment_without_creating_a_shared_order(): void
    {
        $quote = $this->issued();
        $this->fakeStripe();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 1]);
        $shares = DB::table('manual_quote_shares')->orderBy('id')->get();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $shares[0]->id), ['receipt_email' => 'payer@example.test']);
        $attempt = DB::table('manual_quote_payment_attempts')->sole();
        app(ManualQuotePayments::class)->markManual($quote, $shares[1]->id, 'luis@example.test');
        $this->travel(2)->days();
        $this->postWebhook($shares[0], $attempt, 1)->assertNoContent();

        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertNotNull(DB::table('manual_quote_shares')->where('id', $shares[0]->id)->value('paid_at'));
        $this->assertDatabaseCount('lunar_orders', 0);
        $this->assertDatabaseHas('customer_confirmation_emails', ['design_quote_id' => $quote->id, 'type' => 'quote-payment']);
    }

    public function test_an_expired_unpaid_stripe_session_can_be_replaced_after_checking_stripe(): void
    {
        $quote = $this->issued();
        $count = 0;
        Http::fake(function (Request $request) use (&$count) {
            if ($request->method() === 'GET') {
                return Http::response(['id' => 'cs_first', 'status' => 'expired', 'payment_status' => 'unpaid', 'livemode' => false]);
            }
            $count++;

            return Http::response([
                'id' => $count === 1 ? 'cs_first' : 'cs_new',
                'url' => $count === 1 ? 'https://checkout.stripe.com/first' : 'https://checkout.stripe.com/new',
                'expires_at' => (int) $request->data()['expires_at'],
            ]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $url = app(ManualQuotePayments::class)->shareUrl($quote, $share->id);
        $this->post($url, ['receipt_email' => 'payer@example.test'])->assertRedirectContains('checkout.stripe.com');
        $first = DB::table('manual_quote_payment_attempts')->sole();
        $this->travel(24)->hours();
        $this->post($url, ['receipt_email' => 'payer@example.test'])->assertRedirect('https://checkout.stripe.com/new');
        $this->assertDatabaseHas('manual_quote_payment_attempts', ['id' => $first->id, 'status' => 'expired']);
        $this->assertDatabaseCount('manual_quote_payment_attempts', 2);
    }

    public function test_a_completed_previous_stripe_session_cannot_be_charged_again(): void
    {
        $quote = $this->issued();
        Http::fake(fn (Request $request) => $request->method() === 'GET'
            ? Http::response(['id' => 'cs_first', 'status' => 'complete', 'payment_status' => 'paid', 'livemode' => false])
            : Http::response(['id' => 'cs_first', 'url' => 'https://checkout.stripe.com/first', 'expires_at' => (int) $request->data()['expires_at']]));
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $url = app(ManualQuotePayments::class)->shareUrl($quote, $share->id);
        $this->post($url, ['receipt_email' => 'payer@example.test']);
        $this->travel(24)->hours();
        $this->from(app(ManualQuotePayments::class)->statusUrl($quote))->post($url, ['receipt_email' => 'payer@example.test'])->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('manual_quote_payment_attempts', 1);
        Http::assertSentCount(2);
    }

    public function test_shared_payment_requires_valid_configuration_and_a_sufficient_amount_per_person(): void
    {
        $quote = $this->issued();
        config(['services.quote_alert_email' => null]);
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7])
            ->assertSessionHasErrors('payment_method');
        config(['services.quote_alert_email' => 'alerts@example.test']);
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\n", 'payment_days' => 7])
            ->assertSessionHasErrors('participants');
        $this->postAcceptance($quote, [
            'payment_method' => 'shared', 'participants' => implode("\n", array_fill(0, 100, 'Participante')), 'payment_days' => 7,
        ])->assertSessionHasErrors('participants');
        $this->assertSame('quoted', $quote->fresh()->status);
        $this->assertDatabaseCount('manual_quote_shares', 0);
    }

    public function test_a_payment_attempt_with_an_unknown_result_is_retried_with_the_same_key(): void
    {
        $quote = $this->issued();
        $requests = 0;
        $keys = [];
        Http::fake(function (Request $request) use (&$requests, &$keys) {
            $requests++;
            $keys[] = $request->header('Idempotency-Key')[0];
            if ($requests === 1) {
                return Http::failedConnection();
            }

            return Http::response(['id' => 'cs_retry', 'url' => 'https://checkout.stripe.com/retry', 'expires_at' => (int) $request->data()['expires_at']]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertSessionHasErrors('payment');
        $share = DB::table('manual_quote_shares')->sole();
        $this->post(app(ManualQuotePayments::class)->shareUrl($quote, $share->id))->assertRedirect('https://checkout.stripe.com/retry');

        $this->assertSame($keys[0], $keys[1]);
        $this->assertDatabaseCount('manual_quote_payment_attempts', 1);
        $this->assertDatabaseCount('lunar_orders', 0);
    }

    public function test_unresolved_session_is_flagged_and_notified_before_the_stripe_key_can_expire(): void
    {
        $quote = $this->issued();
        Mail::fake();
        Http::fake(fn () => Http::failedConnection());
        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertSessionHasErrors('payment');
        $this->travel(23)->hours();
        $this->artisan('quotes:check-payments')->assertSuccessful();
        $this->artisan('confirmations:send')->assertSuccessful();

        $this->assertSame('payment_review', $quote->fresh()->status);
        $this->assertStringContainsString('Stripe', $quote->fresh()->payment_review_reason);
        Mail::assertSent(QuotePaymentReviewMail::class, fn ($mail): bool => $mail->hasTo('alerts@example.test'));
    }

    public function test_scheduler_reconciles_a_paid_stripe_session_if_the_webhook_was_delayed(): void
    {
        $quote = $this->issued();
        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                $attempt = DB::table('manual_quote_payment_attempts')->sole();
                $share = DB::table('manual_quote_shares')->sole();

                return Http::response([
                    'object' => 'checkout.session', 'id' => $attempt->stripe_session_id,
                    'mode' => 'payment', 'status' => 'complete', 'payment_status' => 'paid', 'livemode' => false,
                    'amount_total' => $share->amount, 'currency' => 'eur', 'payment_intent' => 'pi_delayed',
                    'metadata' => ['manual_quote_share_id' => (string) $share->id, 'manual_quote_attempt_key' => $attempt->request_key],
                ]);
            }

            return Http::response(['id' => 'cs_delayed', 'url' => 'https://checkout.stripe.com/test', 'expires_at' => (int) $request->data()['expires_at']]);
        });
        $this->postAcceptance($quote, ['payment_method' => 'stripe'])->assertRedirectContains('checkout.stripe.com');
        $this->travel(24)->hours();
        $this->artisan('quotes:check-payments')->assertSuccessful();

        $this->assertSame('accepted', $quote->fresh()->status);
        $this->assertSame('payment-received', Order::query()->sole()->status);
        $this->assertDatabaseHas('lunar_transactions', ['reference' => 'pi_delayed', 'amount' => 4417]);
    }

    public function test_shared_payment_links_require_signatures_and_manual_payment_requires_staff_permission(): void
    {
        $quote = $this->issued();
        $this->postAcceptance($quote, ['payment_method' => 'shared', 'participants' => "Ana\nLuis", 'payment_days' => 7]);
        $share = DB::table('manual_quote_shares')->first();
        $this->post(route('design-quotes.pay-share', ['quotation' => $quote->id, 'share' => $share->id]))->assertForbidden();
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        $this->expectException(HttpException::class);
        app(ManualQuotePayments::class)->markManual($quote, $share->id, 'payer@example.test');
    }

    private function draft(): DesignQuote
    {
        config([
            'scout.driver' => null,
            'mail.default' => 'smtp',
            'services.stripe.secret' => 'sk_test_example',
            'services.stripe.webhook_secret' => 'whsec_example',
            'services.stripe.test_mode' => true,
            'services.quote_alert_email' => 'alerts@example.test',
            'lunar.payments.types.bank-transfer.account_holder' => 'Tienda de prueba',
            'lunar.payments.types.bank-transfer.iban' => 'ES00 0000 0000 0000',
        ]);
        app()->setLocale('en');
        Channel::factory()->create(['default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true, 'exchange_rate' => 1]);
        CustomerGroup::factory()->create(['default' => true]);
        Language::factory()->create(['code' => 'en', 'default' => true]);
        Country::factory()->create(['name' => 'Spain', 'iso2' => 'ES', 'iso3' => 'ESP']);
        TaxClass::factory()->create(['default' => true]);
        $product = Product::factory()->create(['attribute_data' => ['name' => new Text('Camiseta')]]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id, 'tax_class_id' => TaxClass::getDefault()->id,
            'stock' => 10, 'purchasable' => 'in_stock', 'sku' => 'CAM-M',
        ]);
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));

        $quote = app(ManualQuoteDrafts::class)->save([
            'name' => 'Ana', 'email' => 'ana@example.test', 'phone' => '',
            'items' => [['variant_id' => $variant->id, 'quantity' => 3, 'unit_price' => '10.50']],
            'shipping_amount' => '5', 'vat_percent' => '21', 'message' => 'Entrega acordada.',
        ]);
        auth()->shouldUse('web');

        return $quote;
    }

    private function issued(): DesignQuote
    {
        return app(ManualQuotePayments::class)->issue($this->draft());
    }

    private function postAcceptance(DesignQuote $quote, array $payment): TestResponse
    {
        return $this->post(route('design-quotes.accept', ['quotation' => $quote->token]), [
            'revision' => 1, 'accept_terms' => '1', 'first_name' => 'Ana', 'last_name' => 'García',
            'line_one' => 'Calle de prueba 1', 'city' => 'Madrid', 'postcode' => '28001',
            'country_id' => Country::query()->sole()->id, ...$payment,
        ]);
    }

    private function fakeStripe(): void
    {
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => Http::response([
            'id' => 'cs_test_'.$request->data()['metadata']['manual_quote_share_id'],
            'url' => 'https://checkout.stripe.com/test',
            'expires_at' => (int) $request->data()['expires_at'],
        ]));
    }

    private function postWebhook(object $share, object $attempt, int $number, array $changes = [], ?string $signatureHeader = null): TestResponse
    {
        $event = [
            'id' => 'evt_test_'.$number,
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'object' => 'checkout.session', 'id' => $attempt->stripe_session_id,
                'mode' => 'payment', 'payment_status' => 'paid', 'livemode' => false,
                'amount_total' => $share->amount, 'currency' => 'eur', 'payment_intent' => 'pi_test_'.$number,
                'metadata' => ['manual_quote_share_id' => (string) $share->id, 'manual_quote_attempt_key' => $attempt->request_key],
                ...$changes,
            ]],
        ];
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_example');

        return $this->call('POST', route('stripe.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $signatureHeader ?? 't='.$timestamp.',v1='.$signature,
        ], $payload);
    }
}
