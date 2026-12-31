<x-layout title="Ajukan perubahan">
    <h1 class="mb-6 text-2xl font-semibold">{{ $record->publishedVersion ? 'Ajukan revisi' : 'Perbaiki dan ajukan kembali' }}</h1>

    <div class="max-w-3xl">
        <section aria-label="Data yang diubah" class="panel mb-6 p-6">
            <x-trade-identity :record="$record" />
            <p class="mt-5 border-t border-line pt-4">
                @if ($record->publishedVersion)
                    Nilai yang berlaku sekarang: <strong class="tabular-nums">{{ App\Support\Usd::format($record->publishedVersion->value_usd) }}</strong>
                @else
                    Belum ada nilai yang terbit. Usulan terakhir {{ App\Support\Usd::format($record->latestVersion?->value_usd) }} ditolak:
                    <strong>{{ $record->latestVersion?->rejection_reason }}</strong>
                @endif
            </p>
        </section>

        <form method="POST" action="{{ route('revisions.store', $record) }}" class="panel space-y-5 p-6">
            @csrf
            <input type="hidden" name="base_version_id" value="{{ old('base_version_id', $record->published_version_id) }}">
            <x-field name="value" label="Nilai baru (USD)" hint="Contoh: 850000 atau 850.000,50">
                <x-input name="value" :value="$proposed" inputmode="decimal" autocomplete="off" required autofocus hinted />
            </x-field>
            <x-field name="note" label="Alasan perubahan" hint="Dibaca verifikator dan tersimpan di riwayat.">
                <x-input name="note" maxlength="500" required hinted />
            </x-field>
            <div class="flex gap-3">
                <button class="btn btn-primary" data-busy="Mengirim...">Ajukan untuk verifikasi</button>
                <a href="{{ route('trades.show', $record) }}" class="btn">Batal</a>
            </div>
        </form>
    </div>
</x-layout>
