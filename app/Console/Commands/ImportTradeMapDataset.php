<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Exceptions\TradeRuleException;
use App\Models\Country;
use App\Models\CountryAlias;
use App\Models\User;
use App\Services\TradeMapFileReader;
use App\Services\TradeMapImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('trade:import-dataset {path : Folder Dataset yang berisi export/ dan import/}
    {--partners=main : "main" (25 mitra utama), "all", atau daftar ISO3 dipisah koma}')]
#[Description('Muat dataset Trade Map dari Google Drive ke database')]
class ImportTradeMapDataset extends Command
{
    public function handle(TradeMapFileReader $reader, TradeMapImporter $importer): int
    {
        $files = glob(rtrim($this->argument('path'), '/\\').'/{export,import}/*.{xls,xlsx}', GLOB_BRACE);
        if (! $files) {
            $this->error('Tidak ada file .xls/.xlsx di folder export/ atau import/.');

            return self::FAILURE;
        }

        $operator = User::where(['role' => UserRole::Operator, 'is_active' => true])->orderBy('id')->firstOrFail();
        $verifikator = User::where(['role' => UserRole::Verifikator, 'is_active' => true])->orderBy('id')->firstOrFail();
        $wanted = $this->wantedCountryIds();
        $failed = 0;
        $totals = ['new' => 0, 'revision' => 0, 'duplicate' => 0, 'conflict' => 0, 'invalid' => 0];

        foreach ($files as $path) {
            try {
                [$partner] = $reader->parseFilename(basename($path));
                $countryId = CountryAlias::where('alias', CountryAlias::normalize($partner))->value('country_id');
                if ($wanted !== null && $countryId !== null && ! in_array($countryId, $wanted, true)) {
                    continue;
                }

                $batch = $importer->import($path, $operator, $verifikator);
            } catch (TradeRuleException $e) {
                $failed++;
                $this->error($e->getMessage());

                continue;
            }

            if ($batch === null) {
                $this->line(basename($path).': dilewati, file ini sudah pernah dimuat');

                continue;
            }

            foreach ($totals as $key => $_) {
                $totals[$key] += $batch["{$key}_rows"];
            }
            $this->line("{$batch->filename}: {$batch->new_rows} baru, {$batch->duplicate_rows} duplikat, {$batch->revision_rows} revisi, {$batch->invalid_rows} tidak valid");
        }

        $this->table(array_keys($totals), [$totals]);

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<int>|null Null berarti semua negara. */
    private function wantedCountryIds(): ?array
    {
        $option = $this->option('partners');

        return $option === 'all' ? null : Country::whereIn(
            'iso3', $option === 'main' ? config('trade.dataset.main_partners') : explode(',', strtoupper($option))
        )->pluck('id')->all();
    }
}
