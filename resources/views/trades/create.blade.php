<x-layout title="Tambah data">
    <h1 class="mb-6 text-2xl font-semibold">Tambah data</h1>

    @if ($existing = session('existing'))
        <div role="alert" class="mb-6 max-w-3xl rounded-md bg-wait-soft px-4 py-3 text-wait">
            <p class="font-semibold">
                @switch ($existing['result'])
                    @case('duplicate') Data ini sudah ada, jadi tidak disimpan lagi. @break
                    @case('revision') Data ini sudah terbit dengan nilai lain. @break
                    @default Data ini belum bisa diajukan.
                @endswitch
            </p>
            <p class="mt-1">{{ $existing['message'] }}</p>
            <p class="mt-2">
                @if ($existing['result'] === 'revision')
                    <a class="font-medium underline" href="{{ route('revisions.create', ['record' => $existing['record_id'], 'nilai' => $existing['value']]) }}">Ajukan {{ App\Support\Usd::format($existing['value']) }} sebagai revisi</a>
                @elseif ($existing['record_id'])
                    <a class="font-medium underline" href="{{ route('trades.show', $existing['record_id']) }}">Lihat data yang sudah ada</a>
                @endif
            </p>
        </div>
    @endif

    <form method="POST" action="{{ route('trades.store') }}" class="panel grid max-w-3xl gap-5 p-6 sm:grid-cols-2">
        @csrf
        <x-field name="reporter_id" label="Negara reporter">
            <x-select name="reporter_id" :options="$countries" :selected="old('reporter_id', $indonesiaId)" required />
        </x-field>
        <x-field name="partner_id" label="Negara mitra">
            <x-select name="partner_id" :options="$countries" :selected="old('partner_id')" placeholder="Pilih negara" required />
        </x-field>
        <x-field name="hs_code" label="Produk" hint="Ketik kode HS 4 digit atau nama produk, lalu pilih dari daftar." class="sm:col-span-2">
            <x-input name="hs_code" list="daftar-produk" autocomplete="off" required hinted />
            <datalist id="daftar-produk">
                @foreach ($products as $product)
                    <option value="{{ $product->hs_code }} - {{ Str::limit($product->name, 80) }}"></option>
                @endforeach
            </datalist>
        </x-field>
        <x-field name="flow" label="Jenis">
            <x-select name="flow" :options="collect($flows)->mapWithKeys(fn ($flow) => [$flow->value => $flow->label()])" :selected="old('flow')" placeholder="Pilih jenis" required />
        </x-field>
        <x-field name="year" label="Tahun">
            <x-input name="year" type="number" min="1990" :max="now()->year" :value="now()->year - 1" required />
        </x-field>
        <x-field name="source_id" label="Sumber">
            <x-select name="source_id" :options="$sources" :selected="old('source_id')" placeholder="Pilih sumber" required />
        </x-field>
        <x-field name="value" label="Nilai (USD)" hint="Contoh: 850000 atau 850.000,50">
            <x-input name="value" inputmode="decimal" autocomplete="off" required hinted />
        </x-field>
        <x-field name="note" label="Catatan" optional class="sm:col-span-2">
            <x-input name="note" maxlength="500" />
        </x-field>
        <div class="flex gap-3 sm:col-span-2">
            <button class="btn btn-primary" data-busy="Menyimpan...">Ajukan untuk verifikasi</button>
            <a href="{{ route('trades.index') }}" class="btn">Batal</a>
        </div>
    </form>
</x-layout>
