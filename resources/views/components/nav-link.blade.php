@props(['active' => false])
<a {{ $attributes->class(['rounded-md px-3 py-2 text-sm font-medium', 'bg-navy-soft text-navy' => $active, 'text-muted hover:text-ink' => ! $active]) }}
    @if ($active) aria-current="page" @endif>{{ $slot }}</a>
