<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmationMail;
use App\Models\DesignQuote;
use App\Support\DesignQuoteMail;
use Lunar\Models\Currency;
use Lunar\Models\Order;
use Tests\TestCase;

class MailBrandingTest extends TestCase
{
    public function test_sender_name_replaces_unresolved_app_name_but_preserves_custom_names(): void
    {
        $originalServerName = $_SERVER['MAIL_FROM_NAME'] ?? null;

        try {
            foreach (['${APP_NAME}', '${APP_Name}', 'Laravel', ''] as $name) {
                $_SERVER['MAIL_FROM_NAME'] = $name;
                $this->assertSame('Deportes VAED', (require config_path('mail.php'))['from']['name']);
            }

            $_SERVER['MAIL_FROM_NAME'] = 'VAED Tienda';
            $this->assertSame('VAED Tienda', (require config_path('mail.php'))['from']['name']);
        } finally {
            if ($originalServerName === null) {
                unset($_SERVER['MAIL_FROM_NAME']);
            } else {
                $_SERVER['MAIL_FROM_NAME'] = $originalServerName;
            }
        }
    }

    public function test_customer_mail_includes_brand_support_and_privacy_information_in_html_and_text(): void
    {
        config(['app.url' => 'https://deportes.vaed.es', 'mail.whatsapp_url' => null]);

        $mail = $this->quoteMail();
        $html = $mail->render();

        $this->assertStringContainsString('https://deportes.vaed.es/images/logo/logo_vaed.png', $html);
        $this->assertStringNotContainsString('laravel.com/img/notification', $html);
        $this->assertStringContainsString('mailto:gestion@vaed.es', $html);
        $this->assertStringContainsString('https://deportes.vaed.es/politica-de-privacidad', $html);
        $this->assertStringContainsString('¿Necesitas ayuda?', $html);
        $this->assertStringContainsString('José Alberto Martin Bomba', $html);
        $this->assertStringNotContainsString('WhatsApp', $html);
        $mail->assertSeeInText('¿Necesitas ayuda?');
        $mail->assertSeeInText('gestion@vaed.es');
        $mail->assertSeeInText('José Alberto Martin Bomba');
        $mail->assertSeeInText('politica-de-privacidad');
        $mail->assertDontSeeInText('WhatsApp');
        $mail->assertSeeInHtml('Consultar mi presupuesto');
        $mail->assertSeeInText('Consultar mi presupuesto');
    }

    public function test_whatsapp_link_appears_in_both_formats_when_configured(): void
    {
        config(['mail.whatsapp_url' => 'https://wa.me/34600000000']);

        $mail = $this->quoteMail();

        $this->assertStringContainsString('href="https://wa.me/34600000000"', $mail->render());
        $mail->assertSeeInText('WhatsApp: https://wa.me/34600000000');
    }

    public function test_order_confirmation_keeps_payment_instructions_in_both_formats(): void
    {
        $order = new Order([
            'reference' => 'VAED-123',
            'total' => 2500,
            'meta' => [
                'payment_method' => 'bank-transfer',
                'bank_transfer' => ['account_holder' => 'VAED', 'iban' => 'ES00 1234'],
            ],
        ]);
        $order->setRelation('currency', new Currency(['code' => 'EUR', 'decimal_places' => 2]));
        $order->setRelation('billingAddress', null);
        $order->setRelation('lines', collect());

        $mail = new OrderConfirmationMail($order, 'order');

        $mail->assertSeeInHtml('VAED-123');
        $mail->assertSeeInHtml('ES00 1234');
        $mail->assertSeeInHtml('¿Necesitas ayuda?');
        $mail->assertSeeInText('VAED-123');
        $mail->assertSeeInText('ES00 1234');
        $mail->assertSeeInText('¿Necesitas ayuda?');
    }

    private function quoteMail(): DesignQuoteMail
    {
        $quote = new DesignQuote([
            'origin' => 'design',
            'status' => 'requested',
            'name' => 'Ana',
            'product_name' => 'Camiseta',
            'garments' => [],
        ]);
        $quote->forceFill(['id' => 42, 'token' => 'test-token']);

        return new DesignQuoteMail($quote);
    }
}
