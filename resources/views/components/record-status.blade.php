@props(['record'])
@php($latest = $record->latestVersion?->status)
<div class="flex flex-wrap gap-1.5">
    @if ($record->published_version_id)
        <x-badge tone="ok">Terbit</x-badge>
    @endif
    @if ($latest === App\Enums\VersionStatus::Pending)
        <x-badge tone="wait">{{ $record->published_version_id ? 'Revisi menunggu' : 'Menunggu verifikasi' }}</x-badge>
    @elseif ($latest === App\Enums\VersionStatus::Rejected)
        <x-badge tone="bad">{{ $record->published_version_id ? 'Revisi ditolak' : 'Ditolak' }}</x-badge>
    @endif
</div>
