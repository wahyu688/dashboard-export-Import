@use('App\Support\Usd')
<x-layout title="Verifikasi">
    <h1 class="page-title">Verifikasi</h1>
    <p class="mt-1 mb-6 text-muted">Usulan yang menunggu keputusan, dari yang paling lama.</p>

    <form method="GET" class="panel mb-6 grid items-end gap-4 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-field name="usulan" label="Jenis usulan">
            <x-select name="usulan" :options="['baru' => 'Data baru', 'revisi' => 'Revisi']" :selected="$filters['usulan'] ?? null" placeholder="Semua usulan" />
        </x-field>
        <x-field name="pengaju" label="Pengaju">
            <x-select name="pengaju" :options="$submitters" :selected="$filters['pengaju'] ?? null" placeholder="Semua operator" />
        </x-field>
        <x-field name="file" label="Asal file">
            <x-select name="file" :options="$batches" :selected="$filters['file'] ?? null" placeholder="Semua asal" />
        </x-field>
        <div class="flex gap-3">
            <button class="btn btn-primary">Terapkan</button>
            @if ($filters)
                <a href="{{ route('reviews.index') }}" class="btn">Hapus filter</a>
            @endif
        </div>
    </form>

    @if ($versions->isEmpty())
        <div class="panel px-6 py-12 text-center">
            <p class="font-medium">{{ $filters ? 'Tidak ada usulan yang cocok dengan filter ini.' : 'Tidak ada usulan yang menunggu.' }}</p>
        </div>
    @else
        <form id="keputusan" method="POST" action="{{ route('reviews.reject', $filters) }}" class="panel mb-4 p-4">
            @csrf
            @error('ids')
                <p role="alert" class="mb-3 font-medium text-bad">{{ $message }}</p>
            @enderror
            <p data-selected-count aria-live="polite" class="mb-3 text-muted">Centang data yang ingin diputuskan.</p>
            {{-- Tolak ditaruh lebih dulu: menekan Enter di kolom alasan harus menolak, bukan menyetujui. --}}
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-60 flex-1">
                    <label for="reason" class="sr-only">Alasan penolakan</label>
                    <x-input name="reason" maxlength="500" placeholder="Alasan penolakan" autocomplete="off" required />
                    @error('reason')
                        <p id="reason-error" class="mt-1.5 text-sm font-medium text-bad">{{ $message }}</p>
                    @enderror
                </div>
                <button class="btn" data-busy="Menolak...">Tolak terpilih</button>
                <button class="btn btn-primary sm:ml-4" formaction="{{ route('reviews.approve', $filters) }}" formnovalidate data-busy="Menyetujui...">Setujui terpilih</button>
            </div>
        </form>

        <div class="panel overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col"><input type="checkbox" data-select-all class="size-5" aria-label="Pilih semua di halaman ini"></th>
                        <th scope="col">Produk</th>
                        <th scope="col">Mitra</th>
                        <th scope="col">Sumber</th>
                        <th scope="col" class="num">Berlaku</th>
                        <th scope="col" class="num">Usulan</th>
                        <th scope="col">Diajukan</th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($versions as $version)
                        @php($record = $version->record)
                        @php($label = "{$record->product->hs_code} {$record->partner->label} {$record->year}")
                        <tr>
                            <td><input type="checkbox" form="keputusan" name="ids[]" value="{{ $version->id }}" class="size-5" aria-label="Pilih {{ $label }}" @checked(in_array((string) $version->id, (array) old('ids', []), true))></td>
                            <td class="min-w-44">
                                <span class="font-medium tabular-nums">{{ $record->product->hs_code }}</span>
                                <span class="line-clamp-1 text-muted" title="{{ $record->product->name }}">{{ $record->product->label }}</span>
                            </td>
                            <td>{{ $record->partner->label }}<span class="block whitespace-nowrap text-muted">{{ $record->flow->label() }} {{ $record->year }}</span></td>
                            <td class="min-w-32">{{ $record->source->label }}</td>
                            <td class="num">{{ $version->base ? Usd::format($version->base->value_usd) : 'Data baru' }}</td>
                            <td class="num font-medium">
                                {{ Usd::format($version->value_usd) }}
                                @if ($change = Usd::percentChange($version->base?->value_usd, $version->value_usd))
                                    <span class="block font-normal text-muted">{{ $change }}</span>
                                @endif
                            </td>
                            <td>{{ $version->submitter->name }}<span class="block text-muted"><x-time :at="$version->submitted_at" /></span></td>
                            <td><a class="link" href="{{ route('reviews.show', [$version, ...$filters]) }}">Periksa<span class="sr-only"> {{ $label }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-pager :items="$versions" />
    @endif
</x-layout>
