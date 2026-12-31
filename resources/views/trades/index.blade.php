<x-layout title="Data perdagangan">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="page-title">Data perdagangan</h1>
            <p class="mt-1 text-muted">{{ $seesAll ? 'Semua data, termasuk yang belum terbit.' : 'Data yang sudah disetujui dan dipublikasikan.' }}</p>
        </div>
        @can('submit-trades')
            <div class="flex gap-3">
                <a href="{{ route('uploads.create') }}" class="btn">Upload file</a>
                <a href="{{ route('trades.create') }}" class="btn btn-primary">Tambah data</a>
            </div>
        @endcan
    </div>

    <form method="GET" role="search" class="panel mb-6 grid gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field name="q" label="Produk" class="lg:col-span-2">
            <input id="q" name="q" type="search" class="input" value="{{ $filters['q'] ?? '' }}" placeholder="Kode HS atau nama, misalnya 1511 atau minyak sawit">
        </x-field>
        <x-field name="partner" label="Mitra">
            <x-select name="partner" :options="$partners" :selected="$filters['partner'] ?? null" placeholder="Semua negara" />
        </x-field>
        <x-field name="source" label="Sumber">
            <x-select name="source" :options="$sources" :selected="$filters['source'] ?? null" placeholder="Semua sumber" />
        </x-field>
        <x-field name="year" label="Tahun">
            <x-select name="year" :options="$years->combine($years)" :selected="$filters['year'] ?? null" placeholder="Semua tahun" />
        </x-field>
        <x-field name="flow" label="Jenis">
            <x-select name="flow" :options="['export' => 'Ekspor', 'import' => 'Impor']" :selected="$filters['flow'] ?? null" placeholder="Ekspor dan impor" />
        </x-field>
        @if ($seesAll)
            <x-field name="status" label="Status">
                <x-select name="status" :options="['terbit' => 'Sudah terbit', 'pending' => 'Menunggu verifikasi', 'ditolak' => 'Ditolak']" :selected="$filters['status'] ?? null" placeholder="Semua status" />
            </x-field>
        @endif
        <x-field name="sort" label="Urutkan">
            <x-select name="sort" :selected="$filters['sort'] ?? 'terbaru'" :options="[
                'terbaru' => 'Terbaru masuk', 'nilai_desc' => 'Nilai terbesar', 'nilai_asc' => 'Nilai terkecil',
                'tahun_desc' => 'Tahun terbaru', 'tahun_asc' => 'Tahun terlama', 'hs' => 'Kode HS',
            ]" />
        </x-field>
        <div class="flex items-end gap-3 sm:col-span-2 lg:col-span-4">
            <button class="btn btn-primary">Terapkan</button>
            @if ($filters)
                <a href="{{ route('trades.index') }}" class="btn">Hapus filter</a>
            @endif
        </div>
    </form>

    @if ($records->isEmpty())
        <div class="panel px-6 py-12 text-center">
            <p class="font-medium">Tidak ada data yang cocok.</p>
            <p class="mt-1 text-muted">Coba kurangi filter atau periksa ejaan nama produk.</p>
        </div>
    @else
        <div class="panel overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Produk</th>
                        <th scope="col">Mitra</th>
                        <th scope="col">Tahun</th>
                        <th scope="col">Jenis</th>
                        <th scope="col">Sumber</th>
                        <th scope="col" class="num">Nilai</th>
                        @if ($seesAll)
                            <th scope="col">Status</th>
                            <th scope="col"><span class="sr-only">Tindakan</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($records as $record)
                        <tr>
                            <td class="min-w-48">
                                <span class="font-medium tabular-nums">{{ $record->product->hs_code }}</span>
                                <span class="line-clamp-2 text-muted" title="{{ $record->product->name }}">{{ $record->product->label }}</span>
                            </td>
                            <td>{{ $record->partner->label }}</td>
                            <td class="tabular-nums">{{ $record->year }}</td>
                            <td>{{ $record->flow->label() }}</td>
                            <td class="min-w-28">{{ $record->source->label }}</td>
                            <td class="num font-medium">
                                {{ App\Support\Usd::format($record->publishedVersion?->value_usd) }}
                                @if ($seesAll && $record->latestVersion && $record->latestVersion->id !== $record->published_version_id && $record->latestVersion->status->value === 'pending')
                                    <span class="block font-normal text-wait">Usulan {{ App\Support\Usd::format($record->latestVersion->value_usd) }}</span>
                                @endif
                            </td>
                            @if ($seesAll)
                                <td><x-record-status :record="$record" /></td>
                                <td><a class="link" href="{{ route('trades.show', $record) }}">Riwayat<span class="sr-only"> {{ $record->product->hs_code }} {{ $record->partner->label }} {{ $record->year }}</span></a></td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pager :items="$records" />
    @endif
</x-layout>
