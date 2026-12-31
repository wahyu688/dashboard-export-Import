@props(['flow'])
<span {{ $attributes->class('inline-flex items-center gap-2') }}><span class="size-2.5 rounded-[3px] {{ $flow === 'export' ? 'bg-export' : 'bg-import' }}" aria-hidden="true"></span>{{ $flow === 'export' ? 'Ekspor' : 'Impor' }}</span>
