@use('App\Support\Usd')
<x-layout title="Periksa usulan">
    <p class="mb-4"><a class="link" href="{{ route('reviews.index', $filters) }}">Kembali ke antrean</a></p>
    <h1 class="mb-6 text-2xl font-semibold">{{ $version->base ? 'Periksa revisi' : 'Periksa data baru' }}</h1>

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div class="space-y-6">
            <section aria-label="Data yang diusulkan" class="panel p-6">
                <x-trade-identity :record="$record" />
                <dl class="mt-5 grid gap-4 border-t border-line pt-5 sm:grid-cols-2">
                    <div>
                        <dt class="text-sm text-muted">Nilai yang berlaku</dt>
                        <dd class="text-xl tabular-nums">{{ $version->base ? Usd::format($version->base->value_usd) : 'Belum ada' }}</dd>
                    </div>
                    <div>
                        <dt class="text-sm text-muted">Nilai yang diusulkan</dt>
                        <dd class="text-xl font-semibold tabular-nums">{{ Usd::format($version->value_usd) }}
                            @if ($change = Usd::percentChange($version->base?->value_usd, $version->value_usd))
                                <span class="text-base font-normal text-muted">{{ $change }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section aria-labelledby="pembanding">
                <h2 id="pembanding" class="mb-3 text-lg font-semibold">Pembanding</h2>
                @if ($comparisons->isEmpty())
                    <p class="text-muted">Belum ada data terbit dari tahun atau sumber lain untuk perdagangan ini.</p>
                @else
                    <div class="panel overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr><th scope="col">Tahun</th><th scope="col">Sumber</th><th scope="col" class="num">Nilai terbit</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($comparisons as $row)
                                    <tr>
                                        <td class="tabular-nums">{{ $row->year }}</td>
                                        <td>{{ $row->source }}</td>
                                        <td class="num">{{ Usd::format($row->value_usd) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <div class="space-y-6">
            <section aria-labelledby="pengajuan" class="panel p-6">
                <h2 id="pengajuan" class="mb-3 font-semibold">Pengajuan</h2>
                <p>{{ $version->submitter->name }}, <x-time :at="$version->submitted_at" /></p>
                @if ($version->batch)
                    <p class="mt-1 break-all">Dari file {{ $version->batch->filename }}</p>
                @endif
                @if ($version->change_note)
                    <p class="mt-3"><span class="block text-sm text-muted">Catatan operator</span>{{ $version->change_note }}</p>
                @endif
                @foreach ($earlierRejections as $rejected)
                    <p class="mt-3"><span class="block text-sm text-muted">Pernah ditolak {{ $rejected->reviewer->name }}, {{ Usd::format($rejected->value_usd) }}</span>{{ $rejected->rejection_reason }}</p>
                @endforeach
                <p class="mt-3"><a class="link" href="{{ route('trades.show', $record) }}">Lihat riwayat lengkap</a></p>
            </section>

            <section aria-labelledby="keputusan" class="panel p-6">
                <h2 id="keputusan" class="mb-3 font-semibold">Keputusan</h2>
                <form method="POST" action="{{ route('reviews.approve', $filters) }}">
                    @csrf
                    <input type="hidden" name="ids[]" value="{{ $version->id }}">
                    <button class="btn btn-primary w-full" data-busy="Menyetujui...">Setujui dan terbitkan</button>
                </form>
                <form method="POST" action="{{ route('reviews.reject', $filters) }}" class="mt-5 space-y-3 border-t border-line pt-5">
                    @csrf
                    <input type="hidden" name="ids[]" value="{{ $version->id }}">
                    <x-field name="reason" label="Alasan penolakan" hint="Dibaca operator untuk memperbaiki datanya.">
                        <textarea id="reason" name="reason" rows="3" maxlength="500" required class="input"
                            aria-invalid="{{ $errors->has('reason') ? 'true' : 'false' }}"
                            aria-describedby="reason-hint{{ $errors->has('reason') ? ' reason-error' : '' }}">{{ old('reason') }}</textarea>
                    </x-field>
                    <button class="btn w-full" data-busy="Menolak...">Tolak</button>
                </form>
            </section>
        </div>
    </div>
</x-layout>
