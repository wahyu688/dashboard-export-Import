<?php

namespace Tests\Feature;

use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class UploadTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private const HEADER = 'ID;REPORTER;PARTNER;HS CODE;TAHUN;JENIS;NILAI (USD);SUMBER';

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->operator = User::where('role', 'operator')->orderBy('id')->first();
        $this->actingAs($this->operator);
    }

    private function upload(string $content, string $name = 'data.csv')
    {
        return $this->post('/upload', ['file' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    private function csv(string ...$lines): string
    {
        return implode("\n", [self::HEADER, ...$lines]);
    }

    /** @return array<int, string> */
    private function results(): array
    {
        return ImportRow::where('import_batch_id', ImportBatch::max('id'))->orderBy('id')->get()->map(fn ($row) => $row->result->value)->all();
    }

    private function excel(array $rows, string $format): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'up');
        IOFactory::createWriter($book, $format)->save($path);
        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    public function test_every_kind_of_row_is_recognised_before_anything_is_saved(): void
    {
        $versions = TradeRecordVersion::count();

        $this->upload($this->csv(
            '1;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map',   // baru
            '2;Indonesia;Japan;2701;2024;Export;750.000;Trade Map',     // sama dengan yang terbit
            '3;Indonesia;Japan;2701;2024;Import;160.000;trade map',     // revisi
            '4;Indonesia;China;1511;2024;Export;890.000;Trade Map',     // sudah ada usulan pending
            '5;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map',   // kembar di file yang sama
            '6;Indonesia;Japan;1511;2024;Export;2.000.000;Trade Map',   // bentrok di file yang sama
            '7;Indonesia;Atlantis;1511;1800;Export;;Trade Map',         // tidak lengkap dan tidak dikenal
            ';;;;;;;',
        ))->assertRedirect();

        $this->assertSame(['new', 'duplicate', 'revision', 'conflict', 'duplicate', 'conflict', 'invalid'], $this->results());
        $this->assertSame($versions, TradeRecordVersion::count());

        $message = ImportRow::latest('id')->value('message');
        foreach (['Partner tidak dikenal: Atlantis', 'Tahun tidak dikenal: 1800', 'Nilai kosong'] as $part) {
            $this->assertStringContainsString($part, $message);
        }
        $this->get('/upload/'.ImportBatch::max('id'))->assertSee('2 dari 7 data')->assertSee('Atlantis');
    }

    public function test_sending_creates_pending_versions_only(): void
    {
        $published = DB::table('published_trades')->sum('value_usd');
        $this->upload($this->csv('1;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map', '2;Indonesia;Japan;2701;2024;Import;160.000;Trade Map'));
        $batch = ImportBatch::latest('id')->first();

        $this->post("/upload/{$batch->id}/kirim")->assertSessionHas('success', '2 data terkirim dan menunggu verifikasi.');

        $this->assertSame(2, TradeRecordVersion::where(['import_batch_id' => $batch->id, 'status' => 'pending'])->count());
        $this->assertEquals($published, DB::table('published_trades')->sum('value_usd'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'upload.committed', 'user_id' => $this->operator->id, 'subject_id' => $batch->id]);
    }

    public function test_same_file_twice_is_refused(): void
    {
        $file = $this->csv('1;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map');
        $this->upload($file);
        $batch = ImportBatch::latest('id')->first();
        $this->post("/upload/{$batch->id}/kirim");
        $versions = TradeRecordVersion::count();

        $this->actingAs(User::where('role', 'operator')->orderByDesc('id')->first());
        $this->upload($file, 'nama-lain.csv')->assertSessionHasErrors('file');
        $this->post("/upload/{$batch->id}/kirim")->assertNotFound();
        $this->actingAs($this->operator)->post("/upload/{$batch->id}/kirim")->assertSessionHas('warning', 'File ini sudah dikirim.');

        // Isi sama tetapi filenya diutak-atik: lolos dari hash, tertangkap per baris.
        $this->upload($file."\n\n", 'diubah-sedikit.csv')->assertRedirect();
        $this->assertSame(['duplicate'], $this->results());
        $this->assertSame($versions, TradeRecordVersion::count());
    }

    public function test_abandoned_preview_does_not_block_the_same_file(): void
    {
        $file = $this->csv('1;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map');
        $this->upload($file)->assertSessionHasNoErrors();
        $this->upload($file)->assertSessionHasNoErrors();

        $this->assertSame(1, ImportBatch::whereNull('committed_at')->count());
    }

    public function test_preview_can_be_cancelled_but_sent_file_cannot(): void
    {
        $this->upload($this->csv('1;Indonesia;Japan;1511;2024;Export;1.000.000;Trade Map'));
        $batch = ImportBatch::latest('id')->first();
        $this->delete("/upload/{$batch->id}")->assertRedirect('/upload');
        $this->assertModelMissing($batch);

        $sent = ImportBatch::whereNotNull('committed_at')->sole();
        $this->delete("/upload/{$sent->id}")->assertSessionHas('warning');
        $this->assertModelExists($sent);
    }

    public function test_rows_are_checked_again_when_sent(): void
    {
        $this->upload($this->csv(
            '1;Indonesia;Japan;2701;2024;Import;160.000;Trade Map', '2;Indonesia;Japan;2701;2024;Export;760.000;Trade Map',
            '3;Indonesia;Japan;1511;2024;Export;5.000;Trade Map',
        ));
        $batch = ImportBatch::latest('id')->first();
        $this->assertSame(['revision', 'revision', 'new'], $this->results());

        // Sementara itu revisi lain untuk baris 1 diajukan dan disetujui.
        $record = TradeRecord::whereRelation('product', 'hs_code', '2701')->where(['year' => 2024, 'flow' => 'import'])->sole();
        $this->post(route('revisions.store', $record), ['value' => '155000', 'note' => 'x', 'base_version_id' => $record->published_version_id]);
        app(TradeRecordService::class)->approve($record->latestVersion()->first(), User::where('role', 'verifikator')->first());

        $this->post("/upload/{$batch->id}/kirim")->assertSessionHas('success');
        $this->assertSame(['conflict', 'revision', 'new'], $this->results());
    }

    public function test_excel_numbers_and_lost_leading_zero(): void
    {
        $content = $this->excel([
            ['Reporter', 'Partner', 'HS Code', 'Tahun', 'Jenis', 'Nilai (USD)', 'Sumber'],
            ['Indonesia', 'Hongkong', 101, 2024, 'ekspor', 1234.5, 'UN Comtrade'],
        ], 'Xls');

        $this->upload($content, 'data.xls')->assertSessionHasNoErrors();

        $row = ImportRow::latest('id')->first();
        $this->assertSame(['new', '0101', 'HKG', '1234.50'], [$row->result->value, $row->product->hs_code, $row->partner->iso3, $row->value_usd]);
    }

    public function test_xlsx_is_read_or_refused_with_a_reason(): void
    {
        if (! extension_loaded('zip')) {
            $this->upload('PK', 'data.xlsx')->assertSessionHasErrors('file');
            $this->assertStringContainsString('ekstensi PHP zip', session('errors')->first('file'));

            return;
        }

        $this->upload($this->excel([
            ['Reporter', 'Partner', 'HS Code', 'Tahun', 'Jenis', 'Nilai (USD)', 'Sumber'],
            ['Indonesia', 'Japan', '1511', 2024, 'Export', '1.000.000', 'Trade Map'],
        ], 'Xlsx'), 'data.xlsx')->assertSessionHasNoErrors();
        $this->assertSame(['new'], $this->results());
    }

    public function test_trade_map_file_is_recognised(): void
    {
        $years = ['Value in 2021', 'Value in 2022', 'Value in 2023', 'Value in 2024'];
        $content = $this->excel([
            ['HsCode', 'Label', ...$years, ...$years, ...$years],
            ["'1511", 'Palm oil', 0, 1, 2, 3, ...array_fill(0, 8, 999)],
            ["'2701", 'Coal', 0, 0, 0, 0, ...array_fill(0, 8, 999)],
        ], 'Xls');

        $this->upload($content, 'Spain_export_clean.xls')->assertSessionHasNoErrors();
        $this->assertSame(['0.00', '1000.00', '2000.00', '3000.00'], ImportRow::where('import_batch_id', ImportBatch::max('id'))->orderBy('id')->pluck('value_usd')->all());

        $this->upload($content, 'laporan.xls')->assertSessionHasErrors(['file' => 'Nama file tidak dikenali: laporan.xls']);
    }

    public function test_unreadable_files_get_a_clear_message(): void
    {
        $error = fn (string $content, string $name) => $this->upload($content, $name)->assertSessionHasErrors('file')->getSession()->get('errors')->first('file');

        $this->assertStringContainsString('Kolom tidak ditemukan: partner', $error("Reporter,HS Code\nIndonesia,1511", 'kurang.csv'));
        $this->assertSame('File tidak berisi baris data.', $error(self::HEADER, 'kosong.csv'));
        $this->assertStringContainsString('tidak bisa dibaca', $error('bukan excel', 'palsu.xls'));
        $this->assertStringContainsString('harus berformat', $error('<?php', 'jahat.php'));
        $this->assertStringContainsString('lebih dari 5.000 data', $error($this->csv(...array_fill(0, 5001, '1;Indonesia;Japan;1511;2024;Export;1;Trade Map')), 'besar.csv'));
        $this->assertSame(1, ImportBatch::count());
    }

    public function test_cell_content_is_escaped_on_the_page(): void
    {
        $this->upload($this->csv('1;Indonesia;<script>alert(1)</script>;1511;2024;Export;1;Trade Map'));

        $this->get('/upload/'.ImportBatch::max('id'))->assertOk()->assertDontSee('<script>alert(1)', false)->assertSee('&lt;script&gt;', false);
    }
}
