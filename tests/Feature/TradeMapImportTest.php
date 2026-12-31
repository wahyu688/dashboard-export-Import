<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\TradeRuleException;
use App\Models\Country;
use App\Models\CountryAlias;
use App\Models\Product;
use App\Models\Source;
use App\Models\User;
use App\Services\TradeMapImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class TradeMapImportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private string $dir;

    private User $operator;

    private User $verifikator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/trade-'.uniqid();
        mkdir($this->dir);
        $this->operator = User::factory()->role(UserRole::Operator)->create();
        $this->verifikator = User::factory()->role(UserRole::Verifikator)->create();
        Country::create(['iso3' => 'IDN', 'name' => 'Indonesia']);
        $trinidad = Country::create(['iso3' => 'TTO', 'name' => 'Trinidad and Tobago']);
        foreach (['trinidad and tobago', 'trinidad tobago'] as $alias) {
            CountryAlias::create(['country_id' => $trinidad->id, 'alias' => $alias]);
        }
        Product::insert([['hs_code' => '0101', 'name' => 'Horses'], ['hs_code' => '1511', 'name' => 'Palm oil'], ['hs_code' => '2701', 'name' => 'Coal']]);
        Source::create(['code' => 'TRADEMAP_DS', 'name' => 'Trade Map', 'data_group' => 'dataset']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob("{$this->dir}/*"));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function file(string $name, array $rows, array $firstHeaders = ['HsCode', 'Label'], ?array $years = null): string
    {
        $years ??= [2021, 2022, 2023, 2024];
        $header = [...$firstHeaders, ...array_map(fn ($y) => "Value in {$y}", [...$years, ...$years, ...$years])];
        $book = new Spreadsheet;
        // Kolom G-N berisi angka besar yang tidak boleh ikut terimpor.
        $book->getActiveSheet()->fromArray([$header, ...array_map(fn ($r) => [...$r, ...array_fill(0, 8, 999999)], $rows)], null, 'A1', true);
        IOFactory::createWriter($book, 'Xls')->save($path = "{$this->dir}/{$name}");

        return $path;
    }

    private function import(string $path)
    {
        return app(TradeMapImporter::class)->import($path, $this->operator, $this->verifikator);
    }

    public function test_it_reads_only_bilateral_columns_and_converts_to_usd(): void
    {
        $batch = $this->import($this->file('Trinidad_and_Tobago_export_clean.xls', [
            ["'0101", 'Horses', 0, 0, 0, 0],
            ["'1511", 'Palm oil', 0, 10, 20, 30],
        ]));

        $this->assertSame(4, $batch->new_rows);
        $this->assertEquals([2021 => 0, 2022 => 10000, 2023 => 20000, 2024 => 30000], DB::table('published_trades')
            ->where(['hs_code' => '1511', 'flow' => 'export'])->pluck('value_usd', 'year')->all());
        $this->assertSame(4, DB::table('published_trades')->count());
    }

    public function test_same_file_is_skipped_and_same_content_under_another_name_is_duplicate(): void
    {
        $rows = [["'1511", 'Palm oil', 1, 2, 3, 4]];
        $first = $this->file('Trinidad_and_Tobago_import_clean.xls', $rows);
        $this->import($first);
        $this->assertNull($this->import($first));

        $second = $this->import($this->file('Trinidad Tobago Impor.xls', $rows, ['HS', 'produk']));

        $this->assertSame([0, 4], [$second->new_rows, $second->duplicate_rows]);
        $this->assertEquals(10000, DB::table('published_trades')->sum('value_usd'));
    }

    public function test_changed_value_becomes_a_pending_revision(): void
    {
        $this->import($this->file('Trinidad_and_Tobago_import_clean.xls', [["'1511", 'Palm oil', 1, 2, 3, 4]]));
        $second = $this->import($this->file('Trinidad Tobago Impor.xls', [["'1511", 'Palm oil', 1, 2, 3, 5]]));

        $this->assertSame([1, 3], [$second->revision_rows, $second->duplicate_rows]);
        $this->assertEquals(10000, DB::table('published_trades')->sum('value_usd'));
        $this->assertDatabaseHas('trade_record_versions', ['status' => 'pending', 'value_usd' => 5000]);
    }

    public function test_blank_cells_and_unknown_codes_are_reported_not_stored_as_zero(): void
    {
        $batch = $this->import($this->file('Trinidad_and_Tobago_export_clean.xls', [
            ["'2701", 'Coal', null, 5, 5, 5],
            ["'9998", 'Unknown', 1, 1, 1, 1],
        ]));

        $this->assertSame([3, 5], [$batch->new_rows, $batch->invalid_rows]);
        $this->assertDatabaseMissing('trade_records', ['year' => 2021]);
    }

    public function test_unknown_country_and_wrong_layout_are_refused(): void
    {
        $rows = [["'1511", 'Palm oil', 1, 2, 3, 4]];

        $this->assertThrows(fn () => $this->import($this->file('Atlantis_export_clean.xls', $rows)), TradeRuleException::class, 'Negara tidak dikenal');
        $this->assertThrows(
            fn () => $this->import($this->file('Trinidad Tobago export.xls', $rows, years: [2020, 2021, 2022, 2023])),
            TradeRuleException::class, 'Susunan kolom'
        );
        $this->assertDatabaseCount('import_batches', 0);
    }
}
