<x-mail::message>
# {{ $title }}

{{ $messageBody }}

Un saludo,<br>
{{ config('app.name') }}
</x-mail::message>
