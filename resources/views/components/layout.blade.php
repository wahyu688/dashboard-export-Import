@props(['title'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="lg:grid lg:grid-cols-[14.5rem_minmax(0,1fr)]">
    <a href="#isi" class="btn absolute top-2 left-2 z-20 -translate-y-20 focus:translate-y-0">Langsung ke isi</a>

    {{-- Satu menu untuk semua layar: baris di atas pada HP, kolom di kiri pada layar lebar. --}}
    <header class="flex flex-wrap items-center justify-between gap-x-4 border-b border-line bg-white px-4 pt-3 lg:sticky lg:top-0 lg:h-dvh lg:flex-col lg:flex-nowrap lg:items-stretch lg:justify-start lg:overflow-y-auto lg:border-r lg:border-b-0 lg:pt-7 lg:pb-5">
        <a href="{{ route('home') }}" class="font-semibold lg:mb-7 lg:max-w-36 lg:px-3 lg:leading-snug">{{ config('app.name') }}</a>

        {{-- relative: teks sr-only di menu ikut tergulung, tidak melebarkan halaman. --}}
        <nav aria-label="Menu utama" class="relative order-last -mx-4 flex w-[calc(100%+2rem)] gap-1 overflow-x-auto px-4 py-2 lg:order-none lg:mx-0 lg:w-auto lg:flex-col lg:overflow-visible lg:p-0">
            <x-nav-link icon="grid" :href="route('home')" :active="request()->routeIs('home')">Dashboard</x-nav-link>
            <x-nav-link icon="list" :href="route('trades.index')" :active="request()->routeIs('trades.index', 'trades.show', 'revisions.*')">Data</x-nav-link>
            <x-nav-link icon="chat" :href="route('ask.create')" :active="request()->routeIs('ask.*')">Tanya data</x-nav-link>
            @can('review-trades')
                @php($waiting = App\Models\TradeRecordVersion::query()->pending()->count())
                <x-nav-link icon="check" :href="route('reviews.index')" :active="request()->routeIs('reviews.*')">Verifikasi
                    @if ($waiting)
                        <span class="rounded bg-wait-soft px-2 text-sm font-semibold text-wait tabular-nums lg:ml-auto">{{ number_format($waiting, 0, ',', '.') }}<span class="sr-only"> menunggu</span></span>
                    @endif
                </x-nav-link>
            @endcan
            @can('submit-trades')
                <x-nav-link icon="plus" :href="route('trades.create')" :active="request()->routeIs('trades.create')">Tambah data</x-nav-link>
                <x-nav-link icon="upload" :href="route('uploads.create')" :active="request()->routeIs('uploads.*')">Upload</x-nav-link>
            @endcan
        </nav>

        <div class="flex items-center gap-3 text-sm lg:mt-auto lg:block lg:border-t lg:border-line lg:px-3 lg:pt-4">
            <p><span class="font-semibold">{{ auth()->user()->name }}</span><span class="hidden text-muted lg:block">{{ auth()->user()->role->label() }}</span></p>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="min-h-10 cursor-pointer text-muted underline underline-offset-2 hover:text-ink">Keluar</button>
            </form>
        </div>
    </header>

    <main id="isi" class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-8 sm:py-8">
        @foreach (['success' => 'bg-ok-soft text-ok', 'warning' => 'bg-wait-soft text-wait'] as $type => $style)
            @if (session($type))
                <p role="status" class="mb-6 rounded-lg px-4 py-3 font-medium {{ $style }}">{{ session($type) }}</p>
            @endif
        @endforeach

        {{ $slot }}
    </main>
</body>
</html>
