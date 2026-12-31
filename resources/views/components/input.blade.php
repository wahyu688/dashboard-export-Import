@props(['name', 'value' => null, 'hinted' => false])
<input id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $value) }}"
    aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
    aria-describedby="{{ trim(($hinted ? "{$name}-hint " : '').($errors->has($name) ? "{$name}-error" : '')) }}"
    {{ $attributes->class('input') }}>
