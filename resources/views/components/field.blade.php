@props(['name', 'label', 'hint' => null, 'optional' => false])
{{-- Isi slot memakai id yang sama dengan name; keterangan dan pesan salah dihubungkan lewat aria-describedby. --}}
<div {{ $attributes }}>
    <label for="{{ $name }}" class="mb-1.5 block font-medium">
        {{ $label }} @if ($optional)<span class="font-normal text-muted">(opsional)</span>@endif
    </label>
    {{ $slot }}
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-1.5 text-sm text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" class="mt-1.5 text-sm font-medium text-bad">{{ $message }}</p>
    @enderror
</div>
