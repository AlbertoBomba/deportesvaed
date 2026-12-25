@props([
    'error' => false,
])
<input {{ $attributes->merge([
        'type' => 'text',
        'class' => 'field',
        'aria-invalid' => $error ? 'true' : 'false',
    ]) }}
       maxlength="255">
