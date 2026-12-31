@props(['title'])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#isi" class="btn absolute top-2 left-2 z-10 -translate-y-20 focus:translate-y-0">Langsung ke isi</a>

    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-8 gap-y-2 px-4 py-3 sm:px-6">
            <a href="{{ route('trades.index') }}" class="font-semibold text-navy">{{ config('app.name') }}</a>

            <nav aria-label="Menu utama" class="order-last flex w-full gap-1 sm:order-none sm:w-auto">
                <x-nav-link :href="route('trades.index')" :active="request()->routeIs('trades.index', 'trades.show', 'revisions.*')">Data</x-nav-link>
                @can('review-trades')
                    <x-nav-link :href="route('reviews.index')" :active="request()->routeIs('reviews.*')">Verifikasi ({{ number_format(App\Models\TradeRecordVersion::query()->pending()->count(), 0, ',', '.') }})</x-nav-link>
                @endcan
                @can('submit-trades')
                    <x-nav-link :href="route('trades.create')" :active="request()->routeIs('trades.create')">Tambah data</x-nav-link>
                    <x-nav-link :href="route('uploads.create')" :active="request()->routeIs('uploads.*')">Upload</x-nav-link>
                @endcan
            </nav>

            <div class="ml-auto flex items-center gap-4 text-sm">
                <span>{{ auth()->user()->name }} <span class="text-muted">({{ auth()->user()->role->label() }})</span></span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="link min-h-10 cursor-pointer">Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main id="isi" class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        @foreach (['success' => 'bg-ok-soft text-ok', 'warning' => 'bg-wait-soft text-wait'] as $type => $style)
            @if (session($type))
                <p role="status" class="mb-6 rounded-md px-4 py-3 font-medium {{ $style }}">{{ session($type) }}</p>
            @endif
        @endforeach

        {{ $slot }}
    </main>
</body>
</html>
