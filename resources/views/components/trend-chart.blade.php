@use('App\Support\Usd')
<div>
    <div class="flex">
        {{-- Angka sumbu --}}
        <div class="relative my-7 h-56 w-12 shrink-0 text-sm text-muted tabular-nums" aria-hidden="true">
            @foreach ($ticks as $tick)
                <span class="absolute right-3 -translate-y-1/2" style="top: {{ $y($tick) }}%">{{ $scale->tick($tick) }}</span>
            @endforeach
        </div>

        <div class="relative flex-1">
            <div class="absolute inset-x-0 top-7 h-56" aria-hidden="true">
                @foreach ($ticks as $tick)
                    <span class="absolute inset-x-0 border-t border-line" style="top: {{ $y($tick) }}%"></span>
                @endforeach
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" class="absolute inset-0 size-full overflow-visible" fill="none" stroke-width="2" stroke-linejoin="round" stroke-linecap="round">
                    <path d="{{ $area() }}" class="fill-export/15" />
                    <path d="{{ $line('import') }}" class="stroke-import" vector-effect="non-scaling-stroke" />
                    <path d="{{ $line('export') }}" class="stroke-export" vector-effect="non-scaling-stroke" />
                </svg>
            </div>

            {{-- Tiap kolom tahun adalah tautan untuk memilih tahun itu; angka lengkapnya muncul saat disorot. --}}
            <ol class="relative grid" style="grid-template-columns: repeat({{ $yearly->count() }}, minmax(0, 1fr))">
                @foreach ($yearly as $y4 => $row)
                    @php($detail = ['Ekspor' => $row->export, 'Impor' => $row->import, 'Selisih' => $row->balance])
                    <li class="group relative">
                        <a href="{{ request()->fullUrlWithQuery(['year' => $y4]) }}" @if ($y4 === $year) aria-current="true" @endif
                            aria-label="{{ $y4 }}: {{ collect($detail)->map(fn ($value, $name) => "{$name} ".($value === null ? 'tidak ada data' : Usd::format($value)))->implode(', ') }}"
                            class="block rounded-md text-center hover:bg-ink/[0.03]">
                            <span class="relative my-7 block h-56">
                                @foreach ($points($loop->index) as $point)
                                    <span class="absolute left-1/2 size-3 -translate-1/2 rounded-full border-2 border-white {{ $point->flow === 'export' ? 'bg-export' : 'bg-import' }}" style="top: {{ $point->y }}%"></span>
                                    @if ($point->text !== null)
                                        <span class="absolute left-1/2 text-sm font-semibold tabular-nums" style="top: {{ $point->y }}%; transform: translate(calc(-50% + {{ $point->shift }}px), {{ $point->above ? 'calc(-100% - 8px)' : '8px' }})">{{ $point->text }}</span>
                                    @endif
                                @endforeach
                            </span>
                            <span class="block text-sm {{ $y4 === $year ? 'font-semibold' : '' }}">{{ $y4 }}</span>
                            <span class="block pb-1 text-sm text-muted tabular-nums">{{ $scale->format($row->balance, signed: true) }}</span>
                        </a>
                        <span aria-hidden="true" @class([
                            'pointer-events-none invisible absolute bottom-[calc(100%-1.5rem)] z-10 w-max rounded-md bg-ink px-3 py-2 text-left text-sm text-white group-focus-within:visible group-hover:visible',
                            'left-0' => $loop->first, 'right-0' => $loop->last && ! $loop->first, 'left-1/2 -translate-x-1/2' => ! $loop->first && ! $loop->last,
                        ])>
                            <span class="block font-semibold">{{ $y4 }}</span>
                            @foreach ($detail as $name => $value)
                                <span class="flex justify-between gap-4 tabular-nums"><span>{{ $name }}</span><span>{{ $value === null ? 'Tidak ada data' : Usd::format($value) }}</span></span>
                            @endforeach
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
    </div>
</div>
