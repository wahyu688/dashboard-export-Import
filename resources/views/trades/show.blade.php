@use('App\Support\Usd')
<x-layout title="Riwayat data">
    <p class="mb-4"><a class="link" href="{{ route('trades.index') }}">Kembali ke daftar data</a></p>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">{{ $record->flow->label() }} HS {{ $record->product->hs_code }}, {{ $record->partner->name }} {{ $record->year }}</h1>
            <div class="mt-2"><x-record-status :record="$record" /></div>
        </div>
        @can('review-trades')
            @if ($record->latestVersion?->status === App\Enums\VersionStatus::Pending)
                <a class="btn btn-primary" href="{{ route('reviews.show', $record->latestVersion) }}">Periksa usulan</a>
            @endif
        @endcan
        @can('submit-trades')
            @if ($record->latestVersion?->status !== App\Enums\VersionStatus::Pending)
                <a class="btn btn-primary" href="{{ route('revisions.create', $record) }}">{{ $record->published_version_id ? 'Ajukan revisi' : 'Perbaiki dan ajukan kembali' }}</a>
            @endif
        @endcan
    </div>

    <section aria-label="Identitas data" class="panel mb-8 p-6">
        <x-trade-identity :record="$record" />
        <p class="mt-5 border-t border-line pt-4">Nilai yang berlaku: <strong class="tabular-nums">{{ $record->publishedVersion ? Usd::format($record->publishedVersion->value_usd) : 'belum ada' }}</strong></p>
    </section>

    <h2 class="mb-3 text-lg font-semibold">Riwayat nilai</h2>
    <div class="panel mb-8 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Versi</th>
                    <th scope="col" class="num">Nilai</th>
                    <th scope="col" class="num">Selisih</th>
                    <th scope="col">Status</th>
                    <th scope="col">Diajukan</th>
                    <th scope="col">Diperiksa</th>
                    <th scope="col">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($record->versions->reverse() as $version)
                    @php($base = $record->versions->firstWhere('id', $version->base_version_id))
                    @php($diff = $base ? bcsub($version->value_usd, $base->value_usd, 2) : null)
                    <tr>
                        <td class="tabular-nums">{{ $version->version_no }}</td>
                        <td class="num font-medium">{{ Usd::format($version->value_usd) }}</td>
                        <td class="num">{{ $diff === null ? '-' : (bccomp($diff, '0', 2) > 0 ? '+' : '').Usd::format($diff) }}</td>
                        <td>
                            <x-badge :tone="['pending' => 'wait', 'approved' => 'ok', 'rejected' => 'bad'][$version->status->value]">{{ $version->status->label() }}</x-badge>
                            @if ($version->id === $record->published_version_id)
                                <span class="mt-1 block text-muted">Berlaku sekarang</span>
                            @endif
                        </td>
                        <td>{{ $version->submitter->name }}<span class="block text-muted"><x-time :at="$version->submitted_at" /></span></td>
                        <td>{{ $version->reviewer?->name ?? '-' }}@if ($version->reviewed_at)<span class="block text-muted"><x-time :at="$version->reviewed_at" /></span>@endif</td>
                        <td class="min-w-48">
                            {{ $version->change_note }}
                            @if ($version->rejection_reason)
                                <span class="block font-medium text-bad">Ditolak: {{ $version->rejection_reason }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($logs->isNotEmpty())
        <h2 class="mb-3 text-lg font-semibold">Log aktivitas</h2>
        <ul class="panel divide-y divide-line text-sm">
            @foreach ($logs as $log)
                <li class="flex flex-wrap gap-x-4 px-4 py-3">
                    <span class="text-muted"><x-time :at="$log->created_at" /></span>
                    <span>{{ $log->user?->name }} {{ ['version.submitted' => 'mengajukan', 'version.approved' => 'menyetujui', 'version.rejected' => 'menolak'][$log->action] ?? $log->action }} versi {{ $log->properties['version_no'] ?? '' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-layout>
