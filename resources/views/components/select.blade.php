@props(['name', 'options', 'selected' => null, 'placeholder' => null])
<select id="{{ $name }}" name="{{ $name }}" aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
    aria-describedby="{{ $errors->has($name) ? "{$name}-error" : '' }}" {{ $attributes->class('input') }}>
    @if ($placeholder !== null)
        <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $text)
        <option value="{{ $value }}" @selected((string) $value === (string) $selected)>{{ $text }}</option>
    @endforeach
</select>
