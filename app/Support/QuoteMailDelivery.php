<?php

namespace App\Support;

use Symfony\Component\Mailer\Exception\TransportException;

class QuoteMailDelivery
{
    public function ensureConfigured(): void
    {
        $default = config('mail.default');
        if (! is_string($default) || $default === '') {
            throw new TransportException('No hay un servicio de correo configurado.');
        }
        $this->checkMailer($default, []);
    }

    /**
     * @param  list<string>  $visited
     */
    private function checkMailer(string $name, array $visited): void
    {
        $mailers = config('mail.mailers');
        $mailer = is_array($mailers) ? ($mailers[$name] ?? null) : null;
        if (! is_array($mailer) || in_array($name, $visited, true)) {
            throw new TransportException('La configuración del servicio de correo no es válida.');
        }
        $transport = $mailer['transport'] ?? null;
        if (! is_string($transport) || in_array($transport, ['log', 'array'], true)) {
            throw new TransportException('El servicio de correo configurado no envía mensajes reales.');
        }
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $mailer['mailers'] ?? null;
            if (! is_array($children) || $children === []) {
                throw new TransportException('La configuración del servicio de correo no es válida.');
            }
            foreach ($children as $child) {
                if (! is_string($child)) {
                    throw new TransportException('La configuración del servicio de correo no es válida.');
                }
                $this->checkMailer($child, [...$visited, $name]);
            }
        }
    }
}
