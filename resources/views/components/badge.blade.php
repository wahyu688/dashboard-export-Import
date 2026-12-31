@props(['tone' => 'plain'])
<span {{ $attributes->class(['inline-block rounded px-2 py-0.5 text-sm font-medium whitespace-nowrap', match ($tone) {
    'ok' => 'bg-ok-soft text-ok',
    'wait' => 'bg-wait-soft text-wait',
    'bad' => 'bg-bad-soft text-bad',
    'info' => 'bg-accent-soft text-accent',
    default => 'bg-page text-muted',
}]) }}>{{ $slot }}</span>
