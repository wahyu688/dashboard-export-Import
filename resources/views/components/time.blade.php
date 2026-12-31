@props(['at'])
@if ($at)
    <time datetime="{{ $at->toIso8601String() }}" class="whitespace-nowrap tabular-nums">{{ $at->timezone(config('trade.display_timezone'))->format('d/m/Y H:i') }}</time>
@else
    -
@endif
