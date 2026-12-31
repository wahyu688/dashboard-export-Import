@use('App\Enums\SubmissionResult')
@use('App\Support\Usd')
@php($number = fn ($value) => number_format($value, 0, ',', '.'))
@php($sendable = $batch->new_rows + $batch->revision_rows)
@php($tones = ['new' => 'ok', 'revision' => 'info', 'duplicate' => 'plain', 'conflict' => 'wait', 'invalid' => 'bad'])
<x-layout title="Hasil pemeriksaan file">
    <p class="mb-4"><a class="link" href="{{ route('uploads.create') }}">Kembali ke upload</a></p>

    <h1 class="text-2xl font-semibold break-all">{{ $batch->filename }}</h1>
    <p class="mt-1 mb-6 text-muted">
        @if ($batch->isPreview())
            Belum ada yang dikirim. Periksa hasilnya dulu.
        @else
            Dikirim <x-time :at="$batch->committed_at" />
        @endif
    </p>

    @if ($batch->isPreview())
        <div class="panel mb-6 flex flex-wrap items-center justify-between gap-4 p-4">
            <p>
                @if ($sendable)
                    <strong>{{ $number($sendable) }} dari {{ $number($batch->total_rows) }} data</strong> siap dikirim ke verifikator. Sisanya dilewati.
                @else
                    <strong>Tidak ada data yang bisa dikirim</strong> dari file ini.
                @endif
            </p>
            <div class="flex gap-3">
                <form method="POST" action="{{ route('uploads.destroy', $batch) }}">
                    @csrf @method('DELETE')
                    <button class="btn">Batalkan</button>
                </form>
                @if ($sendable)
                    <form method="POST" action="{{ route('uploads.commit', $batch) }}">
                        @csrf
                        <button class="btn btn-primary" data-busy="Mengirim...">Kirim {{ $number($sendable) }} data</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <nav aria-label="Saring hasil" class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('uploads.show', $batch) }}" @class(['btn', 'border-navy bg-navy-soft text-navy' => ! $filter]) @if (! $filter) aria-current="true" @endif>Semua {{ $number($batch->total_rows) }}</a>
        @foreach (SubmissionResult::cases() as $result)
            @if ($batch["{$result->value}_rows"])
                <a href="{{ route('uploads.show', ['batch' => $batch, 'hasil' => $result->value]) }}" @class(['btn', 'border-navy bg-navy-soft text-navy' => $filter === $result])
                    @if ($filter === $result) aria-current="true" @endif>{{ $result->label() }} {{ $number($batch["{$result->value}_rows"]) }}</a>
            @endif
        @endforeach
    </nav>

    <div class="panel overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Baris</th>
                    <th scope="col">Hasil</th>
                    <th scope="col">Produk</th>
                    <th scope="col">Partner</th>
                    <th scope="col">Tahun</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Sumber</th>
                    <th scope="col" class="num">Nilai</th>
                    <th scope="col">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="tabular-nums">{{ $row->row_no }}</td>
                        <td><x-badge :tone="$tones[$row->result->value]">{{ $row->result->label() }}</x-badge></td>
                        {{-- Baris tidak valid menampilkan isi aslinya, supaya mudah dicari di file. --}}
                        <td class="tabular-nums">{{ $row->product?->hs_code ?? $row->raw['hs_code'] ?? '-' }}</td>
                        <td>{{ $row->partner?->name ?? $row->raw['partner'] ?? '-' }}</td>
                        <td class="tabular-nums">{{ $row->year ?? $row->raw['year'] ?? '-' }}</td>
                        <td>{{ $row->flow?->label() ?? $row->raw['flow'] ?? '-' }}</td>
                        <td>{{ $row->source?->name ?? $row->raw['source'] ?? '-' }}</td>
                        <td class="num">{{ $row->value_usd !== null ? Usd::format($row->value_usd) : ($row->raw['value'] ?? '-') }}</td>
                        <td class="min-w-56">{{ $row->message }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <x-pager :items="$rows" />
</x-layout>
