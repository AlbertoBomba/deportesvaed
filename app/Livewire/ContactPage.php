<?php

namespace App\Livewire;

use App\Mail\ContactMessageMail;
use App\Models\NewsletterSubscription;
use App\Support\QuoteMailDelivery;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Component;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ContactPage extends Component
{
    public string $name = '';

    public string $email = '';

    public string $message = '';

    public string $website = '';

    public bool $privacyAccepted = false;

    public bool $newsletter = false;

    public bool $sent = false;

    public function submit(QuoteMailDelivery $delivery): void
    {
        $this->sent = false;
        $this->resetValidation();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:255', 'not_regex:/^\s*$/u'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'min:10', 'max:10000', 'not_regex:/^\s*$/u'],
            'website' => ['nullable', 'string', 'max:0'],
            'privacyAccepted' => ['accepted'],
            'newsletter' => ['boolean'],
        ], [
            'name.*' => 'Introduce tu nombre (máximo 255 caracteres).',
            'email.*' => 'Introduce un correo electrónico válido.',
            'message.*' => 'Escribe tu mensaje (entre 10 y 10000 caracteres).',
            'privacyAccepted.accepted' => 'Debes leer y aceptar la política de privacidad.',
            'website.max' => 'No se ha podido validar el formulario.',
        ]);
        $key = 'contact:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('contact', 'Has enviado demasiados mensajes. Inténtalo dentro de unos minutos.');

            return;
        }
        RateLimiter::hit($key, 600);
        $recipient = config('services.contact_email');
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            report(new RuntimeException('La dirección del formulario de contacto no es válida.'));
            $this->addError('contact', 'El formulario no está disponible. Inténtalo más tarde.');

            return;
        }
        try {
            $delivery->ensureConfigured();
            Mail::to($recipient)->send(new ContactMessageMail(
                trim($data['name']), trim($data['email']), trim($data['message']), $data['newsletter'],
            ));
        } catch (TransportExceptionInterface $exception) {
            report($exception);
            $this->addError('contact', 'No se ha podido enviar el mensaje. Inténtalo más tarde.');

            return;
        }
        if ($data['newsletter']) {
            NewsletterSubscription::query()->updateOrCreate(['email' => mb_strtolower(trim($data['email']))], [
                'name' => trim($data['name']), 'consented_at' => now(), 'consent_source' => 'contact',
                'withdrawn_at' => null,
            ]);
        }
        $this->reset(['name', 'email', 'message', 'privacyAccepted', 'newsletter']);
        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.contact-page')->layout('layouts.storefront', [
            'title' => 'Contacto | VAED', 'description' => 'Cuéntanos qué necesita tu equipo. Contacta con VAED.',
            'canonical' => route('contact.view'),
        ]);
    }
}
