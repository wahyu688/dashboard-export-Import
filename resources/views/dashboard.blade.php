@use('App\Support\LocalName')
@use('App\Support\Usd')
@use('App\Support\UsdScale')
@php
    $url = fn (array $change) => route('home', array_filter([...$choices, ...$change], fn ($value) => $value !== null));
    $now = $yearly[$year] ?? null;
    $before = $yearly[$year - 1] ?? null;
    // Ekspor, impor, dan neraca memakai satu satuan supaya hitungannya terbaca. Arahnya ditulis dengan kata, jadi tanpa minus.
    $unit = UsdScale::for([$now?->export, $now?->import]);
    $amount = function (string $value) use ($unit): array {
        $text = $unit->format(ltrim($value, '-'));

        return $text === '0,0' && bccomp($value, '0', 2) !== 0 ? ['kurang dari ', '0,1'] : ['', $text];
    };
    $side = fn (string $balance) => bccomp($balance, '0', 2) < 0 ? 'Defisit' : 'Surplus';
    $balanceNews = function (string $from, string $to) use ($amount, $side, $unit, $year): string {
        $before = $year - 1;
        if ($side($from) !== $side($to)) {
            return "{$before}: ".Str::lower($side($from)).' '.implode('US$', $amount($from))." {$unit->word}";
        }
        $change = bcsub(ltrim($to, '-'), ltrim($from, '-'), 2);

        return match (bccomp($change, '0', 2)) {
            0 => "Sama dengan {$before}",
            1 => 'Naik '.implode('US$', $amount($change))." {$unit->word} dari {$before}",
            -1 => 'Turun '.implode('US$', $amount($change))." {$unit->word} dari {$before}",
        };
    };
    $productLabel = $product ? LocalName::product($product->hs_code, $product->name) : null;
    $firstYear = $years->first();
@endphp
<x-layout title="Dashboard">
    <div class="mb-6 flex flex-wrap items-start justify-between gap-x-8 gap-y-4">
        <div class="max-w-2xl">
            <h1 class="page-title">Perdagangan Indonesia {{ $year }}{{ $product ? ': '.($productLabel === $product->name ? "HS {$product->hs_code}" : $productLabel) : '' }}</h1>
            @if ($product)
                <p class="mt-1 font-medium">HS {{ $product->hs_code }} {{ $product->name }}</p>
                <p class="mt-1"><a class="link inline-block py-1" href="{{ $url(['product' => null, 'compare' => null]) }}">Lihat semua produk</a></p>
            @endif
            <p class="mt-1 text-pretty text-muted">Dengan {{ $partner_count }} negara mitra, dari data yang sudah disetujui{{ $last_approved ? ', terakhir '.$last_approved->timezone(config('trade.display_timezone'))->translatedFormat('j F Y') : '' }}. Angka dibulatkan.</p>
        </div>

        <div class="flex w-full flex-wrap gap-2.5 sm:w-auto">
            @if ($years->isNotEmpty())
                <nav aria-label="Tahun" class="flex w-full overflow-x-auto rounded-lg border border-control bg-white p-0.5 sm:w-auto">
                    @foreach ($years as $option)
                        <a href="{{ $url(['year' => $option]) }}" @if ($option === $year) aria-current="true" @endif
                            @class(['flex min-h-11 flex-1 items-center justify-center rounded-md px-3.5 tabular-nums sm:min-h-9', 'bg-ink font-semibold text-white' => $option === $year, 'hover:bg-page' => $option !== $year])>{{ $option }}</a>
                    @endforeach
                </nav>
            @endif
            <form method="GET" data-autosubmit class="flex w-full flex-wrap gap-2.5 sm:w-auto">
                @foreach (['year' => $year, 'flow' => $choices['flow'] ?? null, 'compare' => $choices['compare'] ?? null] as $name => $value)
                    @if ($value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label for="product" class="sr-only">Produk</label>
                <input id="product" name="product" type="search" list="daftar-produk" autocomplete="off" placeholder="Cari produk, misalnya kopi" aria-describedby="langsung"
                    value="{{ $unknownProduct ?? ($product ? "{$product->hs_code} - ".Str::limit($productLabel, 60) : '') }}" class="input sm:w-64">
                <datalist id="daftar-produk">
                    @foreach ($products as $code => $name)
                        <option value="{{ $code }} - {{ Str::limit(LocalName::product($code, $name), 60) }}"></option>
                    @endforeach
                </datalist>
                <label for="source" class="sr-only">Sumber</label>
                <select id="source" name="source" aria-describedby="langsung" class="input sm:w-68">
                    @foreach ($sources as $code => $name)
                        <option value="{{ $code }}" @selected($code === $source->code)>{{ $name }}</option>
                    @endforeach
                </select>
                <span id="langsung" class="sr-only">Halaman langsung berganti setelah dipilih.</span>
                <noscript><button class="btn w-full sm:w-auto">Terapkan</button></noscript>
            </form>
        </div>
    </div>

    @if ($unknownProduct !== null)
        <p role="status" class="mb-6 rounded-lg bg-wait-soft px-4 py-3 font-medium text-wait">Produk "{{ $unknownProduct }}" tidak ditemukan, jadi yang tampil semua produk. Ketik nama atau kode HS, lalu pilih dari saran yang muncul.</p>
    @endif

    @if ($source->isSample())
        <p role="status" class="mb-6 rounded-lg bg-wait-soft px-4 py-3 font-medium text-wait">Sumber ini berisi data contoh dari soal, bukan nilai perdagangan sebenarnya.</p>
    @endif

    @if (! $now || (! $now->export && ! $now->import))
        <div class="panel mb-6 px-6 py-12 text-center">
            <p class="font-medium">Belum ada data terbit untuk pilihan ini.</p>
            <p class="mt-1 text-muted">Coba produk, tahun, atau sumber lain.</p>
        </div>
    @else
        {{-- Ekspor - impor = neraca --}}
        <section aria-label="Neraca perdagangan {{ $year }}" class="panel mb-6 overflow-hidden xl:grid xl:grid-cols-[1fr_auto_1fr_auto_1.1fr]">
            @foreach (['export', 'import'] as $kind)
                <div class="flex items-center justify-between gap-4 px-6 py-4 xl:flex-col xl:items-start xl:justify-center xl:gap-1 xl:py-8">
                    <x-flow-key :flow="$kind" class="text-muted" />
                    @if ($now->$kind === null)
                        <p class="text-lg text-muted">Tidak ada data</p>
                    @else
                        @php([$prefix, $figure] = $amount($now->$kind))
                        <div class="text-right xl:text-left">
                            <p class="whitespace-nowrap" title="{{ Usd::format($now->$kind) }}"><span class="text-muted">{{ $prefix }}</span><span class="text-2xl font-bold tracking-tight xl:text-4xl 2xl:text-[2.75rem] 2xl:leading-13">US${{ $figure }}</span> <span class="ml-0.5 text-muted xl:text-lg">{{ $unit->word }}</span></p>
                            @if ($before?->$kind && $change = Usd::percentChange($before->$kind, $now->$kind))
                                <p class="text-sm text-muted">{{ $change }} dari {{ $year - 1 }}</p>
                            @endif
                        </div>
                    @endif
                </div>
                <span aria-hidden="true" class="hidden self-center text-3xl text-muted xl:block {{ $kind === 'import' ? 'pr-6' : '' }}">{{ $kind === 'export' ? '−' : '=' }}</span>
            @endforeach
            <div class="flex items-center justify-between gap-4 bg-accent-soft px-6 py-4 xl:flex-col xl:items-start xl:justify-center xl:gap-1 xl:py-8">
                @if ($now->balance === null)
                    <p class="font-semibold">Neraca</p>
                    <p class="text-muted">Belum bisa dihitung, data {{ $now->export === null ? 'ekspor' : 'impor' }} tidak ada.</p>
                @else
                    @php([$prefix, $figure] = $amount($now->balance))
                    <p class="font-semibold">{{ $side($now->balance) }}</p>
                    <div class="text-right xl:text-left">
                        <p class="whitespace-nowrap" title="{{ Usd::format($now->balance) }}"><span class="text-muted">{{ $prefix }}</span><span class="text-3xl font-bold tracking-tight xl:text-[2.75rem] xl:leading-13 2xl:text-[3.25rem] 2xl:leading-14">US${{ $figure }}</span> <span class="ml-0.5 text-muted xl:text-lg">{{ $unit->word }}</span></p>
                        @if ($before?->balance !== null)
                            <p class="text-sm text-muted">{{ $balanceNews($before->balance, $now->balance) }}</p>
                        @endif
                    </div>
                @endif
            </div>
            <details class="border-t border-line px-6 text-sm xl:col-span-full">
                <summary class="link flex min-h-11 cursor-pointer items-center">Lihat nilai lengkap</summary>
                <dl class="grid max-w-md grid-cols-[auto_1fr] gap-x-6 gap-y-1 pb-4">
                    @foreach (['Ekspor' => $now->export, 'Impor' => $now->import, $now->balance === null ? 'Neraca' : $side($now->balance) => $now->balance] as $label => $value)
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="num">{{ $value === null ? 'Tidak ada data' : Usd::format(ltrim($value, '-')) }}</dd>
                    @endforeach
                </dl>
            </details>
        </section>

        <div class="mb-6 grid gap-6 xl:grid-cols-2">
            <section aria-labelledby="tren" class="panel p-6">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                    <div>
                        <h2 id="tren" class="panel-title">Ekspor dan impor per tahun</h2>
                        <p class="text-sm text-muted">{{ UsdScale::for($yearly->flatMap(fn ($row) => [$row->export, $row->import]))->unit() }}. Area biru adalah selisihnya, angkanya di bawah tahun.</p>
                    </div>
                    <p class="flex gap-4 text-sm text-muted"><x-flow-key flow="export" /><x-flow-key flow="import" /></p>
                </div>
                <x-trend-chart :yearly="$yearly" :year="$year" />
            </section>

            @php($scale = UsdScale::for($partners->flatMap(fn ($row) => [$row->export, $row->import])))
            @php($largest = (float) $partners->flatMap(fn ($row) => [$row->export, $row->import])->max() ?: 1)
            <section aria-labelledby="mitra" class="panel p-6">
                <div class="mb-3 flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
                    <div>
                        <h2 id="mitra" class="panel-title">{{ $partners->count() === 5 ? 'Lima mitra' : 'Mitra' }} terbesar</h2>
                        <p class="text-sm text-muted">{{ $scale->unit() }}, {{ $year }}. Menurut ekspor + impor.</p>
                    </div>
                    <p class="flex gap-4 text-sm text-muted"><x-flow-key flow="export" /><x-flow-key flow="import" /></p>
                </div>
                <table class="dash-table">
                    <thead>
                        <tr><th scope="col" class="w-24 sm:w-40">Mitra</th><th scope="col">Nilai</th><th scope="col" class="num w-14 sm:w-20">Neraca</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($partners as $partner)
                            <tr>
                                <th scope="row">{{ $partner->name }}</th>
                                <td class="space-y-1">
                                    @foreach (['export' => 'Ekspor', 'import' => 'Impor'] as $kind => $label)
                                        <span class="flex items-center gap-2 text-sm leading-4 tabular-nums">
                                            @if ($partner->$kind !== null)
                                                <span aria-hidden="true" class="h-3 min-w-0.5 rounded-r-sm {{ $kind === 'export' ? 'bg-export' : 'bg-import' }}" style="width: calc((100% - 3rem) * {{ round((float) $partner->$kind / $largest, 4) }})"></span>
                                            @endif
                                            <span class="sr-only">{{ $label }}</span>
                                            <span @if ($partner->$kind === null) class="text-muted" @else title="{{ Usd::format($partner->$kind) }}" @endif>{{ $scale->format($partner->$kind) }}</span>
                                        </span>
                                    @endforeach
                                </td>
                                <td @class(['num', 'font-semibold' => $partner->balance !== null, 'text-sm whitespace-normal text-muted' => $partner->balance === null]) @if ($partner->balance !== null) title="{{ Usd::format($partner->balance) }}" @endif>{{ $scale->format($partner->balance, signed: true) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>
    @endif

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        @php($scale = UsdScale::for($topProducts->flatMap(fn ($row) => $row->values)))
        <section aria-labelledby="produk" class="panel p-6">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div>
                    <h2 id="produk" class="panel-title">{{ $topProducts->count() === 5 ? 'Lima produk' : 'Produk' }} {{ Str::lower($flow->label()) }} terbesar {{ $year }}</h2>
                    <p class="text-sm text-muted">{{ $scale->unit() }}. Klik produk untuk melihat rinciannya di atas.</p>
                </div>
                <nav aria-label="Jenis perdagangan" class="flex rounded-lg border border-control p-0.5 text-sm">
                    @foreach (App\Enums\TradeFlow::cases() as $option)
                        <a href="{{ $url(['flow' => $option->value]) }}#produk" @if ($option === $flow) aria-current="true" @endif
                            @class(['flex min-h-11 items-center rounded-md px-3 sm:min-h-8', 'bg-ink font-semibold text-white' => $option === $flow, 'hover:bg-page' => $option !== $flow])>{{ $option->label() }}</a>
                    @endforeach
                </nav>
            </div>
            @if ($topProducts->isEmpty())
                <p class="py-6 text-muted">Belum ada data {{ Str::lower($flow->label()) }} yang terbit untuk {{ $year ?? 'sumber ini' }}.</p>
            @else
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th scope="col">Produk</th>
                            <th scope="col" class="w-28">Tren</th>
                            @foreach ($years as $option)
                                <th scope="col" @class(['num w-16 xl:max-[1400px]:w-14', 'hidden sm:table-cell' => $option !== $year])>{{ $option }}</th>
                            @endforeach
                            @if ($year !== $firstYear)
                                <th scope="col" class="num hidden w-24 sm:table-cell xl:max-[1400px]:hidden">Sejak {{ $firstYear }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($topProducts as $row)
                            <tr>
                                <th scope="row">
                                    <a href="{{ $url(['product' => $row->hs_code, 'compare' => null]) }}" title="{{ $row->name }}" @if ($row->hs_code === $product?->hs_code) aria-current="true" @endif
                                        class="group block pr-3"><span class="line-clamp-2 leading-snug group-hover:text-accent group-hover:underline group-aria-[current]:text-accent">{{ $row->label }}</span><span class="block text-sm font-normal text-muted">HS {{ $row->hs_code }}</span></a>
                                </th>
                                <td><x-spark :values="$row->values" :years="$years" :year="$year" :flow="$flow" /></td>
                                @foreach ($years as $option)
                                    @php($value = $row->values[$option] ?? null)
                                    <td @class(['num', 'font-semibold' => $option === $year, 'hidden sm:table-cell' => $option !== $year, 'text-sm whitespace-normal text-muted' => $value === null]) @if ($value !== null) title="{{ Usd::format($value) }}" @endif>{{ $scale->format($value) }}</td>
                                @endforeach
                                @if ($year !== $firstYear)
                                    @php($change = Usd::percentChange($row->values[$firstYear] ?? null, $row->values[$year]))
                                    <td @class(['num hidden sm:table-cell xl:max-[1400px]:hidden', 'text-sm whitespace-normal text-muted' => $change === null])>{{ $change ?? 'Tidak ada pembanding' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="grid gap-6">
            <section aria-labelledby="sumber" class="panel p-6">
                <h2 id="sumber" class="panel-title">Beda angka antar sumber</h2>
                @if (! $comparison)
                    <p class="mt-1 text-muted">Belum ada {{ $product ? 'nilai produk ini' : 'data' }} yang dicatat oleh dua sumber.</p>
                @else
                    @if ($comparison->data_group === App\Models\Source::SAMPLE_GROUP)
                        <p class="mt-1 text-sm text-muted"><x-badge tone="wait">Data contoh</x-badge> Angka dari soal, bukan nilai perdagangan sebenarnya.</p>
                    @endif
                    @php($describe = fn ($item) => "{$item->flow->label()} HS {$item->hs_code} ".($item->flow->value === 'export' ? 'ke' : 'dari').' '.LocalName::country($item->partner_iso3, $item->partner).", {$item->year}")
                    @if ($comparisons->count() > 1)
                        <form method="GET" action="#sumber" class="mt-3 flex gap-2.5">
                            @foreach (['year' => $year, ...collect($choices)->except(['year', 'compare'])] as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <label for="compare" class="sr-only">Perdagangan yang dibandingkan</label>
                            <select id="compare" name="compare" class="input min-w-0 flex-1">
                                @foreach ($comparisons as $item)
                                    <option value="{{ $item->id }}" @selected($item->id === $comparison->id)>{{ $describe($item) }}</option>
                                @endforeach
                            </select>
                            <button class="btn">Lihat</button>
                        </form>
                    @else
                        <p class="mt-1 font-medium">{{ $describe($comparison) }}</p>
                    @endif
                    <p class="mt-2 line-clamp-1 text-sm text-muted" title="{{ $comparison->product }}">{{ LocalName::product($comparison->hs_code, $comparison->product) }}</p>

                    @php($reference = $comparedValues->first())
                    @php($changes = $comparedValues->skip(1)->map(fn ($row) => Usd::percentChange($reference->value_usd, $row->value_usd)))
                    <table class="dash-table mt-2">
                        <thead>
                            <tr><th scope="col">Sumber</th><th scope="col" class="num">Nilai</th><th scope="col" class="num w-20">Selisih</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($comparedValues as $row)
                                <tr>
                                    <th scope="row">{{ $row->source }}@if ($loop->first)<span class="block text-sm font-normal text-muted">Acuan</span>@endif</th>
                                    <td class="num">{{ Usd::format($row->value_usd) }}</td>
                                    <td class="num">{{ $loop->first ? '' : ($changes[$loop->index] ?? '-') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($comparedValues->skip(1)->contains(fn ($row) => abs((float) $row->value_usd - (float) $reference->value_usd) > (float) $reference->value_usd * config('trade.compare_warn_percent') / 100))
                        <p class="mt-3 rounded-md bg-wait-soft px-3 py-2 text-sm font-semibold text-wait">Selisihnya lebih dari {{ config('trade.compare_warn_percent') }}%, perlu dicek.</p>
                    @endif
                @endif
            </section>

            <section aria-labelledby="tanya" class="panel p-6">
                <h2 id="tanya" class="panel-title">Tanya data ini</h2>
                @if ($askReady)
                    <p class="mt-1 mb-3 text-sm text-muted">Jawaban dihitung dari data yang sudah disetujui.</p>
                    <x-ask-form :source="$source" />
                @else
                    <p class="mt-1 text-muted">Belum bisa dipakai karena layanan AI belum diaktifkan oleh pengelola aplikasi.</p>
                @endif
            </section>

            <section aria-labelledby="status" class="panel p-6">
                <h2 id="status" class="panel-title">Status verifikasi</h2>
                <p class="mb-3 text-sm text-muted">Jumlah data dari semua sumber.</p>
                <dl class="flex justify-between gap-4">
                    @foreach (['pending' => ['wait', 'Menunggu', 'pending'], 'approved' => ['ok', 'Disetujui', 'terbit'], 'rejected' => ['bad', 'Ditolak', 'ditolak']] as $status => [$tone, $label, $filter])
                        <div class="flex flex-col-reverse items-start gap-1">
                            <dt><x-badge :tone="$tone">{{ $label }}</x-badge></dt>
                            <dd class="text-2xl font-semibold tabular-nums">
                                @can('view-unpublished')
                                    <a class="hover:text-accent hover:underline" href="{{ route('trades.index', ['status' => $filter]) }}">{{ number_format($statusCounts[$status], 0, ',', '.') }}</a>
                                @else
                                    {{ number_format($statusCounts[$status], 0, ',', '.') }}
                                @endcan
                            </dd>
                        </div>
                    @endforeach
                </dl>
                @can('review-trades')
                    @if ($statusCounts['pending'])
                        <a href="{{ route('reviews.index') }}" class="btn mt-4 w-full">Periksa {{ number_format($statusCounts['pending'], 0, ',', '.') }} usulan</a>
                    @endif
                @endcan
            </section>
        </div>
    </div>
</x-layout>
