@props(['record'])
<dl {{ $attributes->class('grid gap-x-8 gap-y-4 sm:grid-cols-3') }}>
    @foreach ([
        'Reporter' => $record->reporter->label,
        'Mitra' => $record->partner->label,
        'Jenis' => $record->flow->label(),
        'Tahun' => $record->year,
        'Sumber' => $record->source->label,
        'Produk' => $record->product->hs_code.' '.$record->product->full_name,
    ] as $label => $text)
        <div>
            <dt class="text-sm text-muted">{{ $label }}</dt>
            <dd class="font-medium">{{ $text }}</dd>
        </div>
    @endforeach
</dl>
