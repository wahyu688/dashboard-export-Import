<x-layout title="Upload">
    <h1 class="mb-6 page-title">Upload data</h1>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div>
            <form method="POST" action="{{ route('uploads.store') }}" enctype="multipart/form-data" class="panel space-y-5 p-6">
                @csrf
                <x-field name="file" label="File data" hint="CSV, XLS, atau XLSX. Paling besar 5 MB dan {{ number_format(App\Services\UploadParser::MAX_ROWS, 0, ',', '.') }} data.">
                    <input id="file" name="file" type="file" accept=".csv,.xls,.xlsx" required aria-describedby="file-hint{{ $errors->has('file') ? ' file-error' : '' }}"
                        class="block w-full cursor-pointer rounded-lg border border-control bg-white text-sm file:mr-4 file:min-h-10 file:cursor-pointer file:border-0 file:bg-accent-soft file:px-4 file:font-medium file:text-accent">
                </x-field>
                <button class="btn btn-primary" data-busy="Memeriksa file...">Periksa file</button>
                <p class="text-sm text-muted">File diperiksa dulu dan hasilnya ditampilkan. Data baru dikirim setelah Anda menyetujuinya.</p>
            </form>
        </div>

        <section aria-labelledby="format">
            <h2 id="format" class="mb-2 font-semibold">Format yang diterima</h2>
            <p>Tabel dengan kolom <span class="font-medium">Reporter, Partner, HS Code, Tahun, Jenis, Nilai (USD), Sumber</span>. Urutan kolom bebas dan kolom lain diabaikan.</p>
            <p class="mt-2"><a class="link" href="{{ asset('template-upload.csv') }}" download>Unduh template CSV</a></p>
            <p class="mt-4">File bilateral Trade Map juga bisa langsung diunggah, asalkan nama filenya memuat negara dan jenisnya, misalnya <span class="font-medium">Spain_export_clean.xls</span>.</p>
        </section>
    </div>

    <h2 class="mt-10 mb-3 text-lg font-semibold">Upload terakhir Anda</h2>
    @if ($batches->isEmpty())
        <p class="text-muted">Belum ada file yang diunggah.</p>
    @else
        <div class="panel overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">File</th>
                        <th scope="col">Waktu</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="num">Data baru</th>
                        <th scope="col" class="num">Revisi</th>
                        <th scope="col" class="num">Tidak dikirim</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($batches as $batch)
                        <tr>
                            <td class="min-w-48"><a class="link break-all" href="{{ route('uploads.show', $batch) }}">{{ $batch->filename }}</a></td>
                            <td><x-time :at="$batch->committed_at ?? $batch->created_at" /></td>
                            <td><x-badge :tone="$batch->isPreview() ? 'wait' : 'ok'">{{ $batch->isPreview() ? 'Belum dikirim' : 'Terkirim' }}</x-badge></td>
                            <td class="num">{{ number_format($batch->new_rows, 0, ',', '.') }}</td>
                            <td class="num">{{ number_format($batch->revision_rows, 0, ',', '.') }}</td>
                            <td class="num">{{ number_format($batch->duplicate_rows + $batch->conflict_rows + $batch->invalid_rows, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layout>
