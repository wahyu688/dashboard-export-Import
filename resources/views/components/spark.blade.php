@props(['values', 'years', 'year', 'flow'])
{{-- Bentuk tren saja; angkanya ada di kolom sebelah, jadi disembunyikan dari pembaca layar. --}}
@php
    $low = (float) $values->min();
    $range = (float) $values->max() - $low;
    $points = $years->values()->filter(fn ($y) => $values->has($y))->map(fn ($y, $i) => [
        round(4 + $i / max(1, $years->count() - 1) * 88, 1),
        round($range > 0 ? 24 - ((float) $values[$y] - $low) / $range * 20 : 14, 1),
        $y,
    ]);
    $current = $points->firstWhere(2, $year);
@endphp
<svg viewBox="0 0 96 28" class="h-7 w-24" aria-hidden="true" fill="none">
    <polyline points="{{ $points->map(fn ($point) => "{$point[0]},{$point[1]}")->implode(' ') }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" class="{{ $flow->value === 'export' ? 'stroke-export' : 'stroke-import' }}" />
    @if ($current)
        <circle cx="{{ $current[0] }}" cy="{{ $current[1] }}" r="4" class="{{ $flow->value === 'export' ? 'fill-export' : 'fill-import' }}" />
    @endif
</svg>
