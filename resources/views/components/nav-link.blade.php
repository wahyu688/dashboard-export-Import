@props(['icon', 'active' => false])
<a {{ $attributes->class(['flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 font-medium whitespace-nowrap lg:min-h-11', 'bg-accent-soft text-accent' => $active, 'hover:bg-page' => ! $active]) }}
    @if ($active) aria-current="page" @endif>
    <svg viewBox="0 0 20 20" class="hidden size-5 shrink-0 lg:block" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="{{ [
            'grid' => 'M3 3h5.5v5.5H3zM11.5 3H17v5.5h-5.5zM3 11.5h5.5V17H3zM11.5 11.5H17V17h-5.5z',
            'list' => 'M3 5h14M3 10h14M3 15h14',
            'chat' => 'M3 4h14v10H9l-4 3v-3H3z',
            'check' => 'M3.5 10.5l4 4 9-9',
            'plus' => 'M10 4v12M4 10h12',
            'upload' => 'M10 13V4M6 7.5L10 3.5l4 4M3.5 13v3.5h13V13',
        ][$icon] }}" />
    </svg>
    {{ $slot }}
</a>
