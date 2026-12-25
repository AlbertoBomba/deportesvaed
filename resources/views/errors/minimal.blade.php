@php
    $code ??= trim($__env->yieldContent('code'));
    [$title, $text] = match ($code) {
        '401', '403' => ['Fuera de juego', 'No tienes permiso para ver esta página. Si has llegado desde un enlace, comprueba que esté completo.'],
        '404' => ['Balón fuera', 'No encontramos la página que buscas. Puede que el enlace haya cambiado o esté incompleto.'],
        '419' => ['Se acabó el tiempo', 'La página ha caducado por seguridad. Vuelve atrás, recárgala e inténtalo de nuevo.'],
        '429' => ['Demasiado ritmo', 'Has hecho muchas peticiones seguidas. Espera un minuto y vuelve a intentarlo.'],
        '503' => ['Tiempo muerto', 'Estamos haciendo mejoras en la tienda. Vuelve a intentarlo en unos minutos.'],
        default => ['Lesión inesperada', 'Algo ha fallado por nuestra parte. Vuelve a intentarlo en unos minutos.'],
    };
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <meta name="robots" content="noindex, nofollow">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-ink antialiased">
    <main class="flex min-h-dvh flex-col">
        <x-page-hero class="flex flex-1 items-center" :eyebrow="'Error '.$code" :title="$title">
            <x-slot:description>
                <p>{{ $text }}</p>
                <div class="flex flex-wrap gap-3 pt-3">
                    <a class="button-primary hover:bg-white hover:text-ink" href="{{ url('/') }}">Volver al inicio <x-store-icon /></a>
                    <a class="button-secondary border-white/40 hover:bg-white hover:text-ink" href="{{ url('/search') }}">Ver la colección</a>
                </div>
            </x-slot:description>
        </x-page-hero>
    </main>
</body>
</html>
