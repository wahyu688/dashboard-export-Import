@php
    $examples = [
        'Berapa nilai ekspor Indonesia ke Jepang pada 2024?',
        'Produk apa yang pertumbuhan ekspornya tertinggi?',
        'Apakah terdapat perbedaan nilai antar sumber?',
        'Mitra impor terbesar 2024',
        'Neraca dengan Tiongkok dari tahun ke tahun',
    ];
@endphp
<x-layout title="Tanya data">
    <div class="mb-6 max-w-2xl">
        <h1 class="page-title">Tanya data</h1>
        <p class="mt-1 text-muted">AI membaca maksud pertanyaan, lalu aplikasi menghitung jawabannya dari data yang sudah disetujui.</p>
    </div>

    @unless ($ready)
        <p role="status" class="mb-6 rounded-lg bg-wait-soft px-4 py-3 font-medium text-wait">Pertanyaan belum bisa dikirim karena GEMINI_API_KEY belum diisi di file .env.</p>
    @endunless

    <x-ask-form :source="$source" :sources="$sources" :value="$asked?->question ?? ''" :ready="$ready" />
    <p class="mt-2 text-sm text-muted">Teks pertanyaan dikirim ke Google Gemini. Jangan menulis data rahasia atau data pribadi.</p>

    @if ($asked)
        <section aria-labelledby="jawaban" class="panel mt-6 p-6">
            <p class="text-muted">{{ $asked->question }}</p>
            @if (! $answer)
                <h2 id="jawaban" class="mt-1 text-xl font-semibold">Tidak bisa dijawab dari data ini</h2>
                <p class="mt-2 max-w-2xl">{{ $asked->reason->message() }}</p>
            @else
                <h2 id="jawaban" class="mt-1 max-w-4xl text-xl leading-snug font-semibold sm:text-2xl">{{ $answer->headline }}</h2>

                @if ($answer->rows)
                    <div class="mt-5 overflow-x-auto">
                        <table class="table tabular-nums">
                            <thead>
                                <tr>
                                    @foreach ($answer->columns as $column)
                                        <th scope="col" @class(['num' => ! $loop->first && $column !== 'Sumber'])>{{ $column }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($answer->rows as $row)
                                    <tr>
                                        <td @class(['font-medium', 'min-w-48' => strlen($row['label']) > 12])>{{ $row['label'] }}@isset($row['detail'])<span class="block font-normal text-muted">{{ $row['detail'] }}</span>@endisset</td>
                                        @foreach ($row['cells'] as $cell)
                                            <td @class(['num' => $answer->columns[$loop->iteration] !== 'Sumber'])>{{ $cell }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="mt-6 border-t border-line pt-5">
                    <h3 class="font-semibold">Dihitung dengan pilihan ini</h3>
                    <dl class="mt-2 grid gap-x-8 gap-y-1.5 text-sm sm:grid-cols-[auto_1fr]">
                        @foreach ($answer->facts as $label => $value)
                            <dt class="text-muted">{{ $label }}</dt>
                            <dd class="max-sm:mb-1.5">{{ $value }}</dd>
                        @endforeach
                    </dl>
                    @foreach ($answer->notes as $note)
                        <p class="mt-3 max-w-3xl text-sm text-muted">{{ $note }}</p>
                    @endforeach
                    @if ($answer->url)
                        <p class="mt-3 text-sm">Berasal dari {{ number_format($answer->records, 0, ',', '.') }} data terbit. <a class="link" href="{{ $answer->url }}">Lihat datanya</a></p>
                    @endif
                    <p class="mt-3 text-sm text-muted">Kalau pilihannya tidak sesuai maksudnya, tulis ulang pertanyaan dengan lebih lengkap.</p>
                </div>
            @endif
        </section>
    @endif

    <div class="mt-6 grid items-start gap-6 lg:grid-cols-2">
        <section aria-labelledby="contoh" class="panel p-6">
            <h2 id="contoh" class="panel-title">Contoh pertanyaan</h2>
            <form method="POST" action="{{ route('ask.store') }}" class="mt-3 flex flex-col items-start gap-2">
                @csrf
                <input type="hidden" name="source" value="{{ $source->code }}">
                @foreach ($examples as $example)
                    <button name="question" value="{{ $example }}" class="btn text-left" @disabled(! $ready)>{{ $example }}</button>
                @endforeach
            </form>
        </section>

        @if ($recent->isNotEmpty())
            <section aria-labelledby="riwayat" class="panel p-6">
                <h2 id="riwayat" class="panel-title">Pertanyaan terakhir</h2>
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($recent as $item)
                        <li><a href="{{ route('ask.show', $item) }}" @if ($item->id === $asked?->id) aria-current="true" @endif class="block py-2.5 hover:text-accent hover:underline aria-[current]:font-semibold">{{ $item->question }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layout>
