<?php

namespace App\Services;

use App\Enums\SubmissionResult;
use App\Enums\UserRole;
use App\Enums\VersionStatus;
use App\Exceptions\TradeRuleException;
use App\Models\ActivityLog;
use App\Models\ImportBatch;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Support\Usd;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya jalur untuk mengajukan dan memutuskan perubahan nilai perdagangan.
 * Baris record dikunci selama transaksi, jadi dua pengajuan bersamaan diproses bergantian.
 */
class TradeRecordService
{
    private const INVALID_VALUE = 'Nilai harus berupa angka USD, minimal 0, maksimal 2 desimal.';

    /** Hasil yang akan terjadi bila data ini diajukan sekarang, tanpa menyimpan apa pun. */
    public function check(TradeKey $key, string $valueUsd): Submission
    {
        if (! $this->isValidValue($valueUsd)) {
            return new Submission(SubmissionResult::Invalid, self::INVALID_VALUE);
        }

        $record = TradeRecord::with('publishedVersion')->where($key->toArray())->first();

        return $this->classify(
            $record?->publishedVersion,
            $record?->versions()->where('status', VersionStatus::Pending)->first(),
            $valueUsd,
        );
    }

    /** Satu-satunya tempat yang memutuskan baru, revisi, duplikat, atau konflik. */
    public function classify(?TradeRecordVersion $published, ?TradeRecordVersion $pending, string $valueUsd): Submission
    {
        foreach ([[$pending, 'yang sedang menunggu verifikasi'], [$published, 'yang sudah dipublikasikan']] as [$existing, $label]) {
            if ($existing && bccomp($existing->value_usd, $valueUsd, 2) === 0) {
                return new Submission(SubmissionResult::Duplicate, "Sama dengan data {$label}.", $existing);
            }
        }

        if ($pending) {
            return new Submission(SubmissionResult::Conflict, 'Masih ada usulan lain untuk data ini yang menunggu verifikasi.', $pending);
        }

        return $published
            ? new Submission(SubmissionResult::Revision, 'Nilai yang berlaku sekarang '.Usd::format($published->value_usd).'.', $published)
            : new Submission(SubmissionResult::New, 'Belum ada data dengan identitas ini.');
    }

    /**
     * @param  string  $valueUsd  Angka desimal polos, mis. "850000.00".
     * @param  int|null  $baseVersionId  Versi terbit yang dilihat operator saat mulai mengisi.
     * @param  bool  $checkBase  Tolak bila versi terbit sekarang bukan lagi $baseVersionId.
     */
    public function submit(
        TradeKey $key,
        string $valueUsd,
        User $user,
        ?ImportBatch $batch = null,
        ?int $baseVersionId = null,
        ?string $note = null,
        bool $checkBase = false,
    ): Submission {
        if (! $user->hasRole(UserRole::Operator)) {
            throw new TradeRuleException('Hanya operator yang dapat mengajukan data.');
        }

        return DB::transaction(function () use ($key, $valueUsd, $user, $batch, $baseVersionId, $note, $checkBase) {
            if (! $this->isValidValue($valueUsd)) {
                return new Submission(SubmissionResult::Invalid, self::INVALID_VALUE);
            }

            $record = $this->lockOrCreate($key);
            $published = $record->publishedVersion;
            $pending = $record->versions()->where('status', VersionStatus::Pending)->first();

            $check = $this->classify($published, $pending, $valueUsd);
            if (! $check->result->isSubmittable()) {
                return $check;
            }

            if ($checkBase && $baseVersionId !== $published?->id) {
                return new Submission(SubmissionResult::Conflict, 'Data sudah berubah sejak Anda membukanya. Muat ulang lalu ajukan kembali.', $published);
            }

            $version = $record->versions()->create([
                'version_no' => (int) $record->versions()->max('version_no') + 1,
                'value_usd' => $valueUsd,
                'status' => VersionStatus::Pending,
                'base_version_id' => $published?->id,
                'import_batch_id' => $batch?->id,
                'change_note' => $note,
                'submitted_by' => $user->id,
                'submitted_at' => now(),
            ]);

            ActivityLog::record($user, 'version.submitted', $version, [
                'trade_record_id' => $record->id,
                'version_no' => $version->version_no,
                'old_value_usd' => $published?->value_usd,
                'new_value_usd' => $version->value_usd,
            ]);

            return new Submission($check->result, $check->message, $version);
        }, attempts: 3);
    }

    public function approve(TradeRecordVersion $version, User $user): TradeRecordVersion
    {
        return $this->review($version, $user, VersionStatus::Approved);
    }

    public function reject(TradeRecordVersion $version, User $user, string $reason): TradeRecordVersion
    {
        if (trim($reason) === '') {
            throw new TradeRuleException('Alasan penolakan wajib diisi.');
        }

        return $this->review($version, $user, VersionStatus::Rejected, trim($reason));
    }

    private function review(TradeRecordVersion $version, User $user, VersionStatus $decision, ?string $reason = null): TradeRecordVersion
    {
        if (! $user->hasRole(UserRole::Verifikator)) {
            throw new TradeRuleException('Hanya verifikator yang dapat memeriksa data.');
        }

        return DB::transaction(function () use ($version, $user, $decision, $reason) {
            $record = TradeRecord::whereKey($version->trade_record_id)->lockForUpdate()->firstOrFail();
            $version = TradeRecordVersion::whereKey($version->id)->lockForUpdate()->firstOrFail();

            if ($version->status !== VersionStatus::Pending) {
                throw new TradeRuleException('Data ini sudah diperiksa.');
            }

            if ($version->submitted_by === $user->id) {
                throw new TradeRuleException('Anda tidak dapat memeriksa data yang Anda ajukan sendiri.');
            }

            $version->update([
                'status' => $decision,
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            // Publikasi terjadi di transaksi yang sama, jadi data yang disetujui langsung berlaku.
            if ($decision === VersionStatus::Approved) {
                $record->forceFill(['published_version_id' => $version->id])->save();
            }

            ActivityLog::record($user, "version.{$decision->value}", $version, array_filter([
                'trade_record_id' => $record->id,
                'version_no' => $version->version_no,
                'value_usd' => $version->value_usd,
                'reason' => $reason,
            ], fn ($value) => $value !== null));

            return $version;
        }, attempts: 3);
    }

    private function isValidValue(string $valueUsd): bool
    {
        return preg_match('/^\d{1,18}(\.\d{1,2})?$/', $valueUsd) === 1;
    }

    private function lockOrCreate(TradeKey $key): TradeRecord
    {
        $find = fn () => TradeRecord::where($key->toArray())->lockForUpdate()->first();

        if ($record = $find()) {
            return $record;
        }

        try {
            return TradeRecord::create($key->toArray());
        } catch (UniqueConstraintViolationException) {
            // Operator lain lebih dulu menyimpan data yang sama; lanjutkan dengan miliknya.
            return $find();
        }
    }
}
