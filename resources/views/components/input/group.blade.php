@props([
    'label' => null,
    'errors' => [],
    'required' => false,
])

<label {{ $attributes->merge(['class' => 'block space-y-1.5']) }}>
    <span class="block text-sm font-bold">
        {{ $label }} @if ($required)
            <small class="text-accent">&#42;</small>
        @endif
    </span>

    {{ $slot }}
    @foreach ($errors as $error)
        <p class="my-1 text-sm text-red-700">
            {{ $error }}
        </p>
    @endforeach
</label>
