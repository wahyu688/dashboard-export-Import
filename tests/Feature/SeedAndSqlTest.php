<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Menjalankan file SQL yang sama dengan yang dipresentasikan, terhadap contoh data dari soal. */
class SeedAndSqlTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Bukan lewat $seed: itu mengisi database di luar transaksi dan bocor ke kelas tes lain.
        $this->seed();
    }

    /** @return list<object> Hasil statement terakhir di file. */
    private function runSql(string $file, array $replace = []): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(database_path("sql/{$file}")));
        $statements = array_values(array_filter(array_map('trim', explode(';', strtr($sql, $replace)))));
        $last = array_pop($statements);
        array_map(fn ($statement) => DB::unprepared($statement), $statements);

        return DB::select($last);
    }

    public function test_seeding_twice_adds_nothing(): void
    {
        $this->seed();

        $this->assertDatabaseCount('import_rows', 8);
        $this->assertDatabaseCount('trade_records', 6);
        $this->assertDatabaseCount('trade_record_versions', 7);
        $this->assertDatabaseCount('users', 4);
    }

    public function test_query_1_finds_only_the_resent_row(): void
    {
        $rows = $this->runSql('01_potensi_duplikat.sql');

        $this->assertCount(1, $rows);
        $this->assertSame('contoh-data-soal baris 1, contoh-data-soal baris 2', $rows[0]->asal);
    }

    public function test_query_2_finds_the_difference_between_sources(): void
    {
        $rows = $this->runSql('02_beda_antar_sumber.sql');

        $this->assertCount(1, $rows);
        $this->assertEquals([20000, 2.35], [$rows[0]->selisih_usd, $rows[0]->selisih_persen]);
    }

    public function test_query_3_ranks_export_growth(): void
    {
        $rows = $this->runSql('03_pertumbuhan_ekspor.sql', ['TRADEMAP_DS' => 'TRADEMAP', '10000000' => '0']);

        $this->assertEquals([['1511', 30.77], ['2701', 7.14]], array_map(fn ($r) => [$r->hs_code, $r->pertumbuhan_persen], $rows));
    }

    public function test_query_4_uses_one_source_and_follows_approval(): void
    {
        $balance = fn () => collect($this->runSql('04_neraca_per_mitra.sql', ['TRADEMAP_DS' => 'TRADEMAP']))
            ->mapWithKeys(fn ($r) => [$r->partner => (int) $r->neraca_usd])->all();

        $this->assertSame(['China' => 850000, 'Japan' => 600000], $balance());

        app(TradeRecordService::class)->approve(
            TradeRecordVersion::where('status', 'pending')->sole(), User::where('role', UserRole::Verifikator)->sole()
        );

        $this->assertSame(['China' => 880000, 'Japan' => 600000], $balance());
    }

    public function test_query_5_shows_the_full_history(): void
    {
        $rows = $this->runSql('05_riwayat_perubahan.sql');

        $this->assertEquals(
            [[1, 'approved', null, 850000, 'ya'], [2, 'pending', 850000, 880000, '']],
            array_map(fn ($r) => [$r->version_no, $r->status, $r->nilai_sebelumnya, $r->nilai_diajukan, $r->sedang_berlaku], $rows)
        );
    }
}
