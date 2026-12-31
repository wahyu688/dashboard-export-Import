<?php

namespace Tests\Feature;

use App\Enums\TradeFlow;
use App\Enums\UserRole;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\DashboardQuery;
use App\Services\TradeKey;
use App\Services\TradeRecordService;
use App\Support\UsdScale;
use App\View\Components\TrendChart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Data awalnya contoh soal: sawit ke China, batu bara dari/ke Jepang, satu revisi menunggu. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private User $operator;

    private User $verifikator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->operator = User::where('role', 'operator')->first();
        $this->verifikator = User::where('role', 'verifikator')->first();
        $this->actingAs(User::factory()->role(UserRole::Viewer)->create());
    }

    private function submit(string $partner, string $hs, int $year, string $flow, string $value, string $source = 'TRADEMAP', string $reporter = 'IDN', bool $approve = true): TradeRecordVersion
    {
        $service = app(TradeRecordService::class);
        $version = $service->submit(new TradeKey(
            Country::where('iso3', $reporter)->value('id'), Country::where('iso3', $partner)->value('id'), Product::where('hs_code', $hs)->value('id'),
            $year, TradeFlow::from($flow), Source::where('code', $source)->value('id'),
        ), $value, $this->operator)->version;
        if ($approve) {
            $service->approve($version, $this->verifikator);
        }

        return $version;
    }

    private function dashboard(string $query = ''): TestResponse
    {
        return $this->get("/?{$query}")->assertOk();
    }

    public function test_every_role_sees_it_but_guests_do_not(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->actingAs(User::factory()->role($role)->create());
            $page = $this->dashboard()->assertSee('Perdagangan Indonesia 2024');
            $role === UserRole::Verifikator ? $page->assertSee('Periksa 1 usulan') : $page->assertDontSee('Periksa 1 usulan');
            $role === UserRole::Viewer ? $page->assertDontSee('status=pending', false) : $page->assertSee('status=pending', false);
        }

        $this->post('/logout');
        $this->get('/')->assertRedirect('/login');
    }

    public function test_totals_balance_and_partners(): void
    {
        $page = $this->dashboard();

        // Ekspor 850.000 + 750.000, impor 150.000. Usulan revisi 880.000 belum boleh terhitung.
        $this->assertSame('1600000.00', $page['yearly'][2024]->export);
        $this->assertSame('150000.00', $page['yearly'][2024]->import);
        $this->assertSame('1450000.00', $page['yearly'][2024]->balance);
        $this->assertSame(['Jepang', 'Tiongkok'], $page['partners']->pluck('name')->all());
        $this->assertSame(['600000.00', null], $page['partners']->pluck('balance')->all());
        $page->assertSee('Surplus')->assertSee('US$1.450.000')->assertSee('Ekspor US$1.600.000, Impor US$150.000')
            ->assertSeeInOrder(['>0,5</span>', '>1</span>', '>1,5</span>'], false)->assertSee('Dengan 2 negara mitra');
    }

    public function test_approved_value_counts_immediately(): void
    {
        app(TradeRecordService::class)->approve(TradeRecordVersion::query()->pending()->sole(), $this->verifikator);

        $page = $this->dashboard();
        $this->assertSame('1630000.00', $page['yearly'][2024]->export);
        $this->assertSame(['pending' => 0, 'approved' => 6, 'rejected' => 0], $page['statusCounts']);
    }

    public function test_missing_side_is_not_treated_as_zero(): void
    {
        $page = $this->dashboard('year=2023');

        $this->assertNull($page['yearly'][2023]->import);
        $this->assertNull($page['yearly'][2023]->balance);
        $page->assertSee('Belum bisa dihitung, data impor tidak ada.')->assertDontSee('Defisit')->assertDontSee('US$1.350.000,00');
    }

    public function test_deficit_is_named(): void
    {
        $this->submit('USA', '2701', 2024, 'import', '5000000');

        $this->dashboard()->assertSee('Defisit')->assertSee('-US$3.550.000');
    }

    public function test_filters_by_year_product_and_source(): void
    {
        $this->assertSame('1350000.00', $this->dashboard('year=2023')['yearly'][2023]->export);
        $this->assertSame('750000.00', $this->dashboard('product=2701')['yearly'][2024]->export);
        $this->assertSame('870000.00', $this->dashboard('source=UNCOMTRADE')['yearly'][2024]->export);
        $this->dashboard('product=0101')->assertSee('Belum ada data terbit untuk pilihan ini.');
        // Pilihan yang rusak kembali ke bawaan.
        $this->assertSame(2024, $this->dashboard('year=1999&product=xxxx&source=zzz&flow=apa&compare=abc')['year']);
        $this->dashboard('year[]=1&product[]=2&source[]=3&flow[]=4&compare[]=5');
    }

    public function test_source_without_published_data_opens(): void
    {
        $this->dashboard('source=TRADEMAP_DS')->assertSee('Belum ada data terbit untuk pilihan ini.');
    }

    public function test_dataset_becomes_the_default_source_once_it_has_data(): void
    {
        $this->assertSame('TRADEMAP', $this->dashboard()['source']->code);
        $this->submit('CHN', '1511', 2022, 'export', '9000', 'TRADEMAP_DS');
        $this->assertSame('TRADEMAP_DS', $this->dashboard()['source']->code);
        $this->assertSame(2022, $this->dashboard()['year']);
    }

    public function test_only_indonesia_as_reporter_is_counted(): void
    {
        $this->submit('CHN', '1511', 2024, 'export', '99000000', reporter: 'JPN');

        $this->assertSame('1600000.00', $this->dashboard()['yearly'][2024]->export);
    }

    public function test_top_five_are_ordered_and_limited(): void
    {
        foreach (['USA', 'IND', 'SGP', 'MYS', 'THA'] as $i => $partner) {
            $this->submit($partner, "010{$this->hs($i)}", 2024, 'export', (string) (2000000 + $i));
        }
        $page = $this->dashboard();

        $this->assertCount(5, $page['partners']);
        $this->assertSame('Thailand', $page['partners'][0]->name);
        $this->assertCount(5, $page['topProducts']);
        $this->assertSame($page['topProducts']->map(fn ($row) => (float) $row->values[2024])->sortDesc()->values()->all(), $page['topProducts']->map(fn ($row) => (float) $row->values[2024])->all());
        $this->assertSame(['2701'], $this->dashboard('flow=import')['topProducts']->pluck('hs_code')->all());
    }

    private function hs(int $index): string
    {
        return Product::where('hs_code', 'like', '010%')->orderBy('hs_code')->pluck('hs_code')->map(fn ($code) => $code[3])[$index];
    }

    public function test_comparison_stays_within_one_data_group(): void
    {
        // Dataset memuat perdagangan yang sama, tapi kelompoknya berbeda dari contoh soal.
        $this->submit('CHN', '1511', 2024, 'export', '2131241000', 'TRADEMAP_DS');
        $page = $this->dashboard();

        $this->assertCount(1, $page['comparisons']);
        $this->assertSame(['Trade Map', 'UN Comtrade'], $page['comparedValues']->pluck('source')->all());
        $page->assertSee('+2,4%')->assertDontSee('perlu dicek');
    }

    public function test_product_can_be_picked_by_suggestion_code_or_name(): void
    {
        foreach (['2701 - Batu bara', '2701', 'batu bara'] as $typed) {
            $page = $this->dashboard(http_build_query(['product' => $typed]));
            $this->assertSame('2701', $page['product']?->hs_code, $typed);
            $page->assertSee('Perdagangan Indonesia 2024: Batu bara')->assertSee('Lihat semua produk')->assertDontSee('tidak ditemukan');
        }

        $page = $this->dashboard('product=kopii');
        $this->assertNull($page['product']);
        $page->assertSee('Produk "kopii" tidak ditemukan', false)->assertDontSee('Lihat semua produk');
        // Produk tanpa nama Indonesia memakai kodenya di judul.
        $this->dashboard('product=0101')->assertSee('Perdagangan Indonesia 2024: HS 0101');
    }

    public function test_balance_change_is_stated(): void
    {
        $this->submit('JPN', '2701', 2023, 'import', '100000');
        $this->dashboard()->assertSee('Naik US$0,2 juta dari 2023');

        $this->submit('USA', '2701', 2023, 'import', '4000000');
        $this->dashboard()->assertSee('2023: defisit US$2,8 juta')->assertDontSee('Naik US$');
        $this->submit('USA', '2701', 2024, 'import', '3500000');
        $this->dashboard()->assertSee('Turun US$0,7 juta dari 2023');
    }

    public function test_balance_uses_one_unit(): void
    {
        $this->submit('JPN', '1511', 2024, 'import', '10');

        // Impor US$10 di samping ekspor ratusan ribu tidak ditulis sebagai angka 10 maupun nol.
        $this->dashboard('product=1511')->assertSeeInOrder(['kurang dari ', 'US$0,1', 'ribu', 'Surplus'])->assertSee('US$10</dd>', false);
    }

    public function test_page_says_when_data_was_last_approved(): void
    {
        $this->travelTo('2027-03-04 20:00:00'); // 5 Maret di Jakarta
        $this->submit('USA', '2701', 2024, 'export', '10');

        $this->dashboard()->assertSee('terakhir 5 Maret 2027');
    }

    public function test_question_form_is_hidden_until_the_ai_service_is_ready(): void
    {
        $this->dashboard()->assertSee('layanan AI belum diaktifkan')->assertDontSee('name="question"', false);
        config(['services.gemini.key' => 'kunci-uji']);
        $this->dashboard()->assertDontSee('layanan AI belum diaktifkan')->assertSee('name="question"', false);
    }

    public function test_sample_data_is_labelled_and_real_data_is_not(): void
    {
        $notice = 'Sumber ini berisi data contoh dari soal';
        $this->dashboard()->assertSee($notice)->assertSee('Trade Map (data contoh)')->assertSee('UN Comtrade (data contoh)');

        // Dataset asli tidak diberi tanda, tetapi panel perbandingannya masih memakai angka contoh.
        $this->submit('CHN', '1511', 2024, 'export', '2131241000', 'TRADEMAP_DS');
        $this->dashboard()->assertDontSee($notice)->assertDontSee('Trade Map (dataset 2021-2024) (data contoh)')
            ->assertSee('Angka dari soal, bukan nilai perdagangan sebenarnya.');
        $this->get('/data')->assertSee('Trade Map (data contoh)');
    }

    public function test_largest_difference_is_shown_first_with_a_warning(): void
    {
        $this->submit('JPN', '2701', 2024, 'export', '900000', 'UNCOMTRADE');
        $page = $this->dashboard();

        $this->assertSame(['2701', '1511'], $page['comparisons']->pluck('hs_code')->all());
        $page->assertSee('+20,0%')->assertSee('perlu dicek');
        $this->dashboard("compare={$page['comparisons'][1]->id}")->assertSee('+2,4%')->assertDontSee('perlu dicek');
    }

    public function test_status_counts_match_the_filtered_list(): void
    {
        app(TradeRecordService::class)->reject($this->submit('USA', '2701', 2024, 'export', '10', approve: false), $this->verifikator, 'Salah satuan');
        $counts = app(DashboardQuery::class)->statusCounts();
        $this->assertSame(['pending' => 1, 'approved' => 6, 'rejected' => 1], $counts);

        $this->actingAs($this->verifikator);
        foreach (['pending' => 'pending', 'approved' => 'terbit', 'rejected' => 'ditolak'] as $status => $filter) {
            $this->assertSame($counts[$status], $this->get("/data?status={$filter}")->viewData('records')->total());
        }
    }

    public function test_chart_geometry(): void
    {
        $this->assertEquals([150, 200, 250, 300], TrendChart::niceTicks(176, 260));
        $this->assertEquals([0, 500, 1000], TrendChart::niceTicks(1000, 1000));
        $this->assertEquals([1.25, 1.5, 1.75, 2], TrendChart::niceTicks(1.3, 1.95));
        $this->assertSame(['1,25', '300', '0'], [UsdScale::for([2e9])->tick(1.25e9), UsdScale::for([3e11])->tick(3e11), UsdScale::for([5])->tick(0)]);
        $this->assertSame([0, 1], TrendChart::niceTicks(0, 0));

        $row = fn (?string $export, ?string $import) => (object) ['export' => $export, 'import' => $import, 'balance' => $export && $import ? bcsub($export, $import, 2) : null];
        $chart = new TrendChart(new Collection([2021 => $row('10', '30'), 2022 => $row('20', null), 2023 => $row('30', '10')]), 2023);
        $this->assertFalse($chart->points(0)[0]->above);
        $this->assertTrue($chart->points(2)[0]->above);
        $this->assertSame(2, substr_count($chart->line('import'), 'M'));  // garis terputus di 2022
        $this->assertSame('', $chart->area());
    }
}
