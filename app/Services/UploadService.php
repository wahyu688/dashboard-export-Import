<?php

namespace App\Services;

use App\Enums\SubmissionResult;
use App\Enums\TradeFlow;
use App\Enums\VersionStatus;
use App\Exceptions\TradeRuleException;
use App\Models\ActivityLog;
use App\Models\CountryAlias;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Support\Usd;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Upload dua langkah: periksa dan tampilkan hasilnya dulu, baru kirim ke verifikator. */
class UploadService
{
    public function __construct(
        private readonly UploadParser $parser,
        private readonly TradeRecordService $service,
    ) {}

    public function preview(UploadedFile $file, User $user): ImportBatch
    {
        $hash = hash_file('sha256', $file->getRealPath());

        if ($sent = ImportBatch::with('user')->where('committed_hash', $hash)->first()) {
            $when = $sent->committed_at->timezone(config('trade.display_timezone'))->format('d/m/Y H:i');
            throw new TradeRuleException("File ini sudah pernah dikirim oleh {$sent->user->name} pada {$when} dengan nama {$sent->filename}.");
        }

        $rows = $this->validateRows($this->parser->parse($file->getRealPath(), $file->getClientOriginalName()));

        return DB::transaction(function () use ($file, $user, $hash, $rows) {
            // Satu operator cukup punya satu pratinjau; yang lama ditinggalkan berarti batal.
            ImportBatch::where('user_id', $user->id)->whereNull('committed_at')->get()->each(fn ($old) => $this->discard($old));

            $batch = ImportBatch::create([
                'user_id' => $user->id,
                'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'file_hash' => $hash,
            ]);
            foreach (array_chunk($rows, 500) as $chunk) {
                ImportRow::insert(array_map(fn ($row) => ['import_batch_id' => $batch->id, ...$row], $chunk));
            }
            $batch->refreshCounts();

            return $batch;
        });
    }

    public function commit(ImportBatch $batch, User $user): ImportBatch
    {
        try {
            return DB::transaction(function () use ($batch, $user) {
                $batch = ImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
                if (! $batch->isPreview()) {
                    throw new TradeRuleException('File ini sudah dikirim.');
                }
                if ($batch->new_rows + $batch->revision_rows === 0) {
                    throw new TradeRuleException('Tidak ada data yang bisa dikirim dari file ini.');
                }

                // Mengunci hash lebih dulu, supaya file kembar yang dikirim bersamaan langsung ditolak.
                $batch->update(['committed_at' => now(), 'committed_hash' => $batch->file_hash]);

                $submittable = [SubmissionResult::New, SubmissionResult::Revision];
                // eachById, bukan each: hasil baris berubah di dalam loop, sehingga offset bisa melompati baris.
                $batch->rows()->whereIn('result', $submittable)->eachById(function (ImportRow $row) use ($batch, $user) {
                    // Diperiksa ulang: data bisa berubah sejak pratinjau dibuat.
                    $submission = $this->service->submit(
                        new TradeKey($row->reporter_id, $row->partner_id, $row->product_id, $row->year, $row->flow, $row->source_id),
                        $row->value_usd, $user, $batch, baseVersionId: $row->trade_record_version_id, checkBase: true,
                    );
                    $row->update([
                        'result' => $submission->result,
                        'message' => $submission->message,
                        'trade_record_version_id' => $submission->version?->id,
                    ]);
                }, 500);

                $batch->refreshCounts();
                ActivityLog::record($user, 'upload.committed', $batch, [
                    'filename' => $batch->filename, 'new' => $batch->new_rows, 'revision' => $batch->revision_rows,
                    'duplicate' => $batch->duplicate_rows, 'conflict' => $batch->conflict_rows, 'invalid' => $batch->invalid_rows,
                ]);

                return $batch;
            });
        } catch (UniqueConstraintViolationException) {
            throw new TradeRuleException('File yang sama baru saja dikirim oleh operator lain.');
        }
    }

    public function discard(ImportBatch $batch): void
    {
        if (! $batch->isPreview()) {
            throw new TradeRuleException('File yang sudah dikirim tidak bisa dibatalkan.');
        }

        DB::transaction(function () use ($batch) {
            $batch->rows()->delete();
            $batch->delete();
        });
    }

    /** @return list<array<string, mixed>> Siap dimasukkan ke import_rows. */
    private function validateRows(array $rows): array
    {
        $countries = CountryAlias::pluck('country_id', 'alias');
        $products = Product::pluck('id', 'hs_code');
        $sources = Source::all()->flatMap(fn ($source) => [mb_strtolower($source->name) => $source->id, mb_strtolower($source->code) => $source->id]);

        $rows = array_map(fn ($row) => $this->validateRow($row, $countries, $products, $sources), $rows);
        $existing = $this->existingVersions($rows);
        $seen = [];

        foreach ($rows as &$row) {
            if ($row['result'] === SubmissionResult::Invalid->value) {
                continue;
            }

            $slot = $this->slot($row);
            if (isset($seen[$slot])) {
                $same = bccomp($seen[$slot]['value_usd'], $row['value_usd'], 2) === 0;
                $row['result'] = ($same ? SubmissionResult::Duplicate : SubmissionResult::Conflict)->value;
                $row['message'] = $same
                    ? "Sama dengan baris {$seen[$slot]['row_no']} di file ini."
                    : "Baris {$seen[$slot]['row_no']} di file ini berisi data yang sama dengan nilai berbeda.";

                continue;
            }
            $seen[$slot] = $row;

            $check = $this->service->classify($existing[$slot]['published'] ?? null, $existing[$slot]['pending'] ?? null, $row['value_usd']);
            $row['result'] = $check->result->value;
            $row['message'] = $check->message;
            $row['trade_record_version_id'] = $check->version?->id;
        }

        return $rows;
    }

    private function validateRow(array $row, Collection $countries, Collection $products, Collection $sources): array
    {
        $errors = [];
        $find = function (string $label, mixed $input, callable $lookup) use (&$errors) {
            $text = trim((string) $input);
            if ($text === '') {
                $errors[] = "{$label} kosong.";

                return null;
            }
            $found = $lookup($text);
            if ($found === null) {
                $errors[] = "{$label} tidak dikenal: ".mb_strimwidth($text, 0, 40, '...').'.';
            }

            return $found;
        };

        $country = fn ($text) => $countries[CountryAlias::normalize($text)] ?? null;
        $line = [
            'row_no' => $row['row_no'],
            'raw' => json_encode(array_diff_key($row, ['row_no' => 0]), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
            'reporter_id' => $find('Reporter', $row['reporter'], $country),
            'partner_id' => $find('Partner', $row['partner'], $country),
            'product_id' => $find('Kode HS', $row['hs_code'], fn ($text) => $products[$this->hsCode($text)] ?? null),
            'year' => $find('Tahun', $row['year'], fn ($text) => preg_match('/^\d{4}$/', $text) && $text >= 1990 && $text <= now()->year ? (int) $text : null),
            'flow' => $find('Jenis', $row['flow'], fn ($text) => match (strtolower($text)) {
                'export', 'ekspor' => TradeFlow::Export->value,
                'import', 'impor' => TradeFlow::Import->value,
                default => null,
            }),
            'source_id' => $find('Sumber', $row['source'], fn ($text) => $sources[mb_strtolower($text)] ?? null),
            'value_usd' => $find('Nilai', $row['value'], fn () => Usd::parse($row['value'])),
            'trade_record_version_id' => null,
        ];

        return [...$line,
            'result' => ($errors ? SubmissionResult::Invalid : SubmissionResult::New)->value,
            'message' => $errors ? mb_strimwidth(implode(' ', $errors), 0, 500, '...') : null,
        ];
    }

    /** Excel membuang nol di depan ("0101" menjadi 101). Kode HS selalu berjumlah digit genap. */
    private function hsCode(string $text): string
    {
        $code = ltrim($text, "'");

        return strlen($code) % 2 === 1 ? "0{$code}" : $code;
    }

    private function slot(array $row): string
    {
        return implode('|', [$row['reporter_id'], $row['partner_id'], $row['product_id'], $row['year'], $row['flow'], $row['source_id']]);
    }

    /** @return array<string, array{published: ?TradeRecordVersion, pending: ?TradeRecordVersion}> */
    private function existingVersions(array $rows): array
    {
        $valid = collect($rows)->where('result', '!=', SubmissionResult::Invalid->value);
        if ($valid->isEmpty()) {
            return [];
        }

        $query = TradeRecord::query()->with('publishedVersion')
            ->with(['versions' => fn ($q) => $q->where('status', VersionStatus::Pending)]);
        foreach (['source_id', 'flow', 'year', 'partner_id', 'reporter_id', 'product_id'] as $column) {
            $query->whereIn($column, $valid->pluck($column)->unique()->values());
        }

        // Memuat gabungan semua nilai kolom, jadi bisa sedikit lebih banyak dari yang dibutuhkan.
        $found = [];
        foreach ($query->lazyById(1000) as $record) {
            $found[$this->slot([...$record->only(['reporter_id', 'partner_id', 'product_id', 'year', 'source_id']), 'flow' => $record->flow->value])] = [
                'published' => $record->publishedVersion,
                'pending' => $record->versions->first(),
            ];
        }

        return $found;
    }
}
