<x-mail::layout>
<x-slot:header>
DEPORTES VAED
</x-slot:header>

{{ $slot }}

@isset($subcopy)
<x-slot:subcopy>
{{ $subcopy }}
</x-slot:subcopy>
@endisset

<x-slot:footer>
¿Necesitas ayuda?
Estamos aquí para ayudarte con tu pedido o presupuesto.
Correo: gestion@vaed.es
Web: https://deportes.vaed.es
@if (config('mail.whatsapp_url'))
WhatsApp: {{ config('mail.whatsapp_url') }}
@endif

Protección de datos: Tus datos se utilizarán para gestionar tu pedido o presupuesto, atenderte y cumplir las obligaciones legales aplicables. Responsable del tratamiento: José Alberto Martin Bomba, trabajador autónomo, Miraltajo, 37, 45516 La Puebla de Montalbán (Toledo).

Puedes ejercer tus derechos de acceso, rectificación, supresión y demás derechos aplicables escribiendo a gestion@vaed.es.
Política de privacidad: {{ route('privacy-policy.view') }}
Aviso legal: {{ route('legal-notice.view') }}

© {{ date('Y') }} Deportes VAED
</x-slot:footer>
</x-mail::layout>
