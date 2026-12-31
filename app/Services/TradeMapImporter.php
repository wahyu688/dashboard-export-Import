<?php

namespace App\Services;

use App\Enums\SubmissionResult;
use App\Enums\UserRole;
use App\Enums\VersionStatus;
use App\Exceptions\TradeRuleException;
use App\Models\ActivityLog;
use App\Models\Country;
use App\Models\CountryAlias;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pemuatan awal dataset Trade Map secara massal.
 *
 * Data baru langsung disetujui atas nama verifikator yang menjalankan pemuatan. Nilai yang
 * berbeda dari data yang sudah ada tidak ditimpa, tetapi masuk sebagai usulan revisi biasa.
 */
class TradeMapImporter
{
    private const CHUNK = 1000;

    public function __construct(
        private readonly TradeMapFileReader $reader,
        private readonly TradeRecordService $service,
    ) {}

    /** @return ImportBatch|null Null bila file yang sama persis sudah pernah dimuat. */
    public function import(string $path, User $operator, User $verifikator): ?ImportBatch
    {
        if (! $operator->hasRole(UserRole::Operator) || ! $verifikator->hasRole(UserRole::Verifikator)) {
            throw new TradeRuleException('Pemuatan dataset membutuhkan satu operator dan satu verifikator.');
        }

        $source = Source::where('code', config('trade.dataset.source_code'))->firstOrFail();
        $hash = hash_file('sha256', $path);

        if (ImportBatch::where('committed_hash', $hash)->exists()) {
            return null;
        }

        $file = $this->reader->read($path);
        $partnerId = CountryAlias::where('alias', CountryAlias::normalize($file['partner']))->value('country_id')
            ?? throw new TradeRuleException("Negara tidak dikenal: {$file['partner']}");
        $reporterId = Country::where('iso3', config('trade.reporter_iso3'))->firstOrFail()->id;

        return DB::transaction(function () use ($path, $hash, $file, $source, $partnerId, $reporterId, $operator, $verifikator) {
            $batch = ImportBatch::create([
                'user_id' => $operator->id, 'source_id' => $source->id,
                'filename' => basename($path), 'file_hash' => $hash, 'committed_at' => now(), 'committed_hash' => $hash,
            ]);
            $scope = ['reporter_id' => $reporterId, 'partner_id' => $partnerId, 'flow' => $file['flow']->value, 'source_id' => $source->id];
            $existing = $this->publishedValues($scope);
            $products = Product::pluck('id', 'hs_code');

            $new = [];
            $rows = [];
            foreach ($file['rows'] as $row) {
                // Produk yang tidak pernah diperdagangkan dengan mitra ini (0 di semua tahun) dilewati.
                if (array_filter($row['values']) === []) {
                    continue;
                }

                $productId = $products[$row['hs_code']] ?? null;
                foreach ($row['values'] as $year => $thousands) {
                    $value = $thousands === null ? null : bcmul((string) $thousands, config('trade.dataset.unit_multiplier'), 2);
                    $line = [...$scope, 'import_batch_id' => $batch->id, 'row_no' => $row['row_no'], 'product_id' => $productId,
                        'year' => $year, 'value_usd' => $value, 'message' => null, 'trade_record_version_id' => null];
                    $slot = "{$productId}|{$year}";

                    if ($productId === null || $value === null || $thousands < 0) {
                        $line['value_usd'] = $thousands < 0 ? null : $value;
                        $line['result'] = SubmissionResult::Invalid->value;
                        $line['message'] = $productId === null ? "Kode HS {$row['hs_code']} tidak dikenal." : 'Nilai kosong atau negatif.';
                    } elseif (! isset($existing[$slot])) {
                        $line['result'] = SubmissionResult::New->value;
                        $new[$slot] = [...$scope, 'product_id' => $productId, 'year' => $year, 'value' => $value];
                    } elseif ($existing[$slot]['value'] !== null && bccomp($existing[$slot]['value'], $value, 2) === 0) {
                        $line['result'] = SubmissionResult::Duplicate->value;
                        $line['message'] = 'Sama dengan data yang sudah dipublikasikan.';
                        $line['trade_record_version_id'] = $existing[$slot]['version_id'];
                    } else {
                        $submission = $this->service->submit(
                            new TradeKey($reporterId, $partnerId, $productId, $year, $file['flow'], $source->id), $value, $operator, $batch
                        );
                        $line['result'] = $submission->result->value;
                        $line['message'] = $submission->message;
                        $line['trade_record_version_id'] = $submission->version?->id;
                    }

                    $rows[] = $line;
                }
            }

            $this->insertApproved($new, $scope, $batch, $operator, $verifikator);
            $this->insertRows($rows, $batch);

            $batch->refreshCounts();
            $counts = array_count_values(array_column($rows, 'result'));

            ActivityLog::record($operator, 'dataset.imported', $batch, ['filename' => $batch->filename, ...$counts]);
            if ($new) {
                ActivityLog::record($verifikator, 'dataset.approved', $batch, ['versions' => count($new)]);
            }

            return $batch;
        });
    }

    /** @return array<string, array{version_id: ?int, value: ?string}> */
    private function publishedValues(array $scope): array
    {
        return TradeRecord::query()->toBase()
            ->leftJoin('trade_record_versions as v', 'v.id', '=', 'trade_records.published_version_id')
            ->where($scope)
            ->get(['product_id', 'year', 'v.id as version_id', 'v.value_usd'])
            ->mapWithKeys(fn ($row) => ["{$row->product_id}|{$row->year}" => ['version_id' => $row->version_id, 'value' => $row->value_usd]])
            ->all();
    }

    private function insertApproved(array $new, array $scope, ImportBatch $batch, User $operator, User $verifikator): void
    {
        if ($new === []) {
            return;
        }

        $now = now();
        foreach (array_chunk($new, self::CHUNK) as $chunk) {
            TradeRecord::insert(array_map(
                fn ($item) => [...array_diff_key($item, ['value' => null]), 'created_at' => $now, 'updated_at' => $now], $chunk
            ));
        }

        $versions = TradeRecord::query()->toBase()->where($scope)->whereNull('published_version_id')
            ->get(['id', 'product_id', 'year'])
            ->filter(fn ($record) => isset($new["{$record->product_id}|{$record->year}"]))
            ->map(fn ($record) => [
                'trade_record_id' => $record->id, 'version_no' => 1,
                'value_usd' => $new["{$record->product_id}|{$record->year}"]['value'],
                'status' => VersionStatus::Approved->value, 'import_batch_id' => $batch->id,
                'submitted_by' => $operator->id, 'submitted_at' => $now,
                'reviewed_by' => $verifikator->id, 'reviewed_at' => $now,
            ]);

        foreach ($versions->chunk(self::CHUNK) as $chunk) {
            DB::table('trade_record_versions')->insert($chunk->values()->all());
        }

        DB::update(
            'UPDATE trade_records r JOIN trade_record_versions v ON v.trade_record_id = r.id
             SET r.published_version_id = v.id
             WHERE v.import_batch_id = ? AND v.status = ? AND r.published_version_id IS NULL',
            [$batch->id, VersionStatus::Approved->value]
        );
    }

    private function insertRows(array $rows, ImportBatch $batch): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            ImportRow::insert($chunk);
        }

        DB::update(
            'UPDATE import_rows i
             JOIN trade_records r ON r.reporter_id = i.reporter_id AND r.partner_id = i.partner_id
              AND r.product_id = i.product_id AND r.year = i.year AND r.flow = i.flow AND r.source_id = i.source_id
             SET i.trade_record_version_id = r.published_version_id
             WHERE i.import_batch_id = ? AND i.result = ?',
            [$batch->id, SubmissionResult::New->value]
        );
    }
}
