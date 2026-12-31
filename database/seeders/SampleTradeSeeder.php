<?php

namespace Database\Seeders;

use App\Enums\SubmissionResult;
use App\Enums\TradeFlow;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\Source;
use App\Models\User;
use App\Services\TradeKey;
use App\Services\TradeRecordService;
use Illuminate\Database\Seeder;

/**
 * Delapan baris contoh dari soal, dikirim berurutan lewat alur pengajuan yang sebenarnya.
 * Hasil akhirnya: ID 2 tercatat sebagai duplikat, dan ID 8 menunggu verifikasi sebagai revisi ID 1.
 */
class SampleTradeSeeder extends Seeder
{
    private const ROWS = [
        1 => ['China', '1511', 2024, 'export', '850000', 'TRADEMAP'],
        2 => ['China', '1511', 2024, 'export', '850000', 'TRADEMAP'],
        3 => ['China', '1511', 2024, 'export', '870000', 'UNCOMTRADE'],
        4 => ['Japan', '2701', 2024, 'export', '750000', 'TRADEMAP'],
        5 => ['Japan', '2701', 2024, 'import', '150000', 'TRADEMAP'],
        6 => ['China', '1511', 2023, 'export', '650000', 'TRADEMAP'],
        7 => ['Japan', '2701', 2023, 'export', '700000', 'TRADEMAP'],
        8 => ['China', '1511', 2024, 'export', '880000', 'TRADEMAP'],
    ];

    public function run(TradeRecordService $service): void
    {
        $operator = User::where('role', UserRole::Operator)->orderBy('id')->firstOrFail();
        $verifikator = User::where('role', UserRole::Verifikator)->orderBy('id')->firstOrFail();
        $sources = Source::pluck('id', 'code');
        $hash = hash('sha256', serialize(self::ROWS));

        if (ImportBatch::where('file_hash', $hash)->exists()) {
            return;
        }

        $batch = ImportBatch::create([
            'user_id' => $operator->id, 'source_id' => $sources['TRADEMAP'],
            'filename' => 'contoh-data-soal', 'file_hash' => $hash, 'committed_at' => now(), 'committed_hash' => $hash,
        ]);
        $reporterId = Country::where('iso3', 'IDN')->value('id');

        foreach (self::ROWS as $id => [$partner, $hs, $year, $flow, $value, $source]) {
            $key = new TradeKey(
                $reporterId, Country::where('name', $partner)->value('id'), Product::where('hs_code', $hs)->value('id'),
                $year, TradeFlow::from($flow), $sources[$source],
            );
            $submission = $service->submit($key, $value, $operator, $batch, note: "Contoh data soal ID {$id}");

            $batch->rows()->create([
                ...$key->toArray(), 'row_no' => $id, 'value_usd' => $value, 'result' => $submission->result,
                'message' => $submission->message, 'trade_record_version_id' => $submission->version?->id,
                'raw' => compact('id', 'partner', 'hs', 'year', 'flow', 'value', 'source'),
            ]);

            // Revisi (ID 8) sengaja dibiarkan pending untuk didemokan.
            if ($submission->result === SubmissionResult::New) {
                $service->approve($submission->version, $verifikator);
            }
        }

        $batch->refreshCounts();
    }
}
