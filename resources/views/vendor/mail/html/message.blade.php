<x-mail::layout>
<x-slot:header>
<tr>
<td class="header" align="center">
<table class="footer header-inner" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-cell" width="84">
<a href="{{ config('app.url') }}" class="brand"><img src="{{ asset('images/logo/logo_vaed.png') }}" width="56" alt="Deportes VAED" class="brand-logo"></a>
</td>
<td class="brand-text">
<p class="brand-name">DEPORTES VAED</p>
<p class="brand-tagline">El deporte amateur primero</p>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td class="stripe" height="8">&nbsp;</td>
</tr>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="help-cell">
<p class="help-title">¿Necesitas ayuda?</p>
<p class="help-intro">Estamos aquí para ayudarte con tu pedido o presupuesto.</p>
<p class="help-links">
<span aria-hidden="true">✉</span> <a href="mailto:gestion@vaed.es">gestion@vaed.es</a><br>
<span aria-hidden="true">↗</span> <a href="https://deportes.vaed.es">deportes.vaed.es</a>
@if (config('mail.whatsapp_url'))
<br><span aria-hidden="true">◉</span> <a href="{{ config('mail.whatsapp_url') }}">WhatsApp</a>
@endif
</p>
</td>
</tr>
<tr>
<td class="legal-cell">
<p><strong>Protección de datos.</strong> Tus datos se utilizarán para gestionar tu pedido o presupuesto, atenderte y cumplir las obligaciones legales aplicables. Responsable del tratamiento: José Alberto Martin Bomba, trabajador autónomo, Miraltajo, 37, 45516 La Puebla de Montalbán (Toledo).</p>
<p>Puedes ejercer tus derechos de acceso, rectificación, supresión y demás derechos aplicables escribiendo a <a href="mailto:gestion@vaed.es">gestion@vaed.es</a>. Más información en nuestra <a href="{{ route('privacy-policy.view') }}">política de privacidad</a> y <a href="{{ route('legal-notice.view') }}">aviso legal</a>.</p>
<p>© {{ date('Y') }} Deportes VAED</p>
</td>
</tr>
</table>
</td>
</tr>
</x-slot:footer>
</x-mail::layout>
