@props(['items'])
@php($number = fn ($value) => number_format($value, 0, ',', '.'))
@if ($items->total())
    <nav aria-label="Halaman" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
        <p class="text-muted tabular-nums">{{ $number($items->firstItem()) }}–{{ $number($items->lastItem()) }} dari {{ $number($items->total()) }}</p>
        @if ($items->hasPages())
            <div class="flex items-center gap-3">
                @if ($items->onFirstPage())
                    <span class="btn pointer-events-none opacity-50" aria-disabled="true">Sebelumnya</span>
                @else
                    <a class="btn" rel="prev" href="{{ $items->previousPageUrl() }}">Sebelumnya</a>
                @endif
                <span class="tabular-nums">Halaman {{ $number($items->currentPage()) }} dari {{ $number($items->lastPage()) }}</span>
                @if ($items->hasMorePages())
                    <a class="btn" rel="next" href="{{ $items->nextPageUrl() }}">Berikutnya</a>
                @else
                    <span class="btn pointer-events-none opacity-50" aria-disabled="true">Berikutnya</span>
                @endif
            </div>
        @endif
    </nav>
@endif
