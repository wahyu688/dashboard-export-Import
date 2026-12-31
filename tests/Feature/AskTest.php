<?php

namespace Tests\Feature;

use App\Enums\TradeFlow;
use App\Enums\UnansweredReason;
use App\Enums\UserRole;
use App\Models\AiQuestion;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\User;
use App\Services\TradeKey;
use App\Services\TradeRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Isian AI dipalsukan di sini; yang diuji adalah apa yang dilakukan aplikasi dengan isian itu. */
class AskTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    private const EMPTY_FORM = [
        'type' => 'value', 'reason' => 'none', 'flow' => 'export', 'rank_by' => 'none', 'order' => 'highest', 'limit' => null,
        'partner_iso3' => null, 'partner_text' => null, 'hs_code' => null, 'product_text' => null, 'year' => null, 'compare_year' => null,
    ];

    private const JAPAN = ['partner_iso3' => 'JPN', 'partner_text' => 'Jepang'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        config(['services.gemini.key' => 'kunci-tes']);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->role(UserRole::Viewer)->create());
    }

    private function fakeForm(array $form): void
    {
        $this->fakeResponse([
            'status' => 'completed',
            'steps' => [
                ['type' => 'thought'],
                ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => json_encode([...self::EMPTY_FORM, ...$form])]]],
            ],
        ]);
    }

    /** Pemalsuan sebelumnya dibuang dulu, karena Http::fake selalu memakai yang pertama cocok. */
    private function fakeResponse(array $body, int $status = 200): void
    {
        Http::swap(new HttpFactory);
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($body, $status)]);
    }

    private function ask(string $question, array $form, string $source = 'TRADEMAP'): TestResponse
    {
        $this->fakeForm($form);

        return $this->followingRedirects()->post('/tanya', ['question' => $question, 'source' => $source])->assertOk();
    }

    private function publish(string $partner, string $hs, int $year, TradeFlow $flow, string $value, string $source = 'TRADEMAP'): TradeRecord
    {
        $service = app(TradeRecordService::class);
        $version = $service->submit(new TradeKey(
            Country::where('iso3', 'IDN')->value('id'), Country::where('iso3', $partner)->value('id'), Product::where('hs_code', $hs)->value('id'),
            $year, $flow, Source::where('code', $source)->value('id'),
        ), $value, User::where('role', 'operator')->first())->version;
        $service->approve($version, User::where('role', 'verifikator')->first());

        return $version->record;
    }

    /** Dihitung langsung dari tabel versi, tanpa kode yang dipakai aplikasi. */
    private function publishedSum(string $where): string
    {
        return DB::selectOne("SELECT SUM(v.value_usd) AS total FROM trade_record_versions v
            JOIN trade_records r ON r.published_version_id = v.id JOIN countries c ON c.id = r.partner_id
            JOIN products p ON p.id = r.product_id JOIN sources s ON s.id = r.source_id WHERE s.code = 'TRADEMAP' AND {$where}")->total;
    }

    private function usd(string $value): string
    {
        return 'US$'.number_format((float) $value, 0, ',', '.');
    }

    public function test_value_comes_from_published_data_of_the_chosen_source(): void
    {
        $this->publish('JPN', '1511', 2024, TradeFlow::Export, '3000000');
        $this->publish('JPN', '1511', 2024, TradeFlow::Export, '9999999', 'UNCOMTRADE');
        $total = $this->publishedSum("c.iso3 = 'JPN' AND r.flow = 'export' AND r.year = 2024");

        $this->ask('Berapa nilai ekspor Indonesia ke Jepang pada 2024?', [...self::JAPAN, 'year' => 2024])
            ->assertSee('Ekspor Indonesia ke Jepang tahun 2024 sebesar')->assertSee($this->usd($total))->assertDontSee('9.999.999');
    }

    public function test_pending_revision_does_not_change_the_answer_until_approved(): void
    {
        $record = $this->publish('JPN', '1511', 2024, TradeFlow::Export, '3000000');
        $form = [...self::JAPAN, 'hs_code' => '1511', 'product_text' => 'sawit', 'year' => 2024];
        $service = app(TradeRecordService::class);
        $key = new TradeKey($record->reporter_id, $record->partner_id, $record->product_id, $record->year, $record->flow, $record->source_id);
        $revision = $service->submit($key, '4000000', User::where('role', 'operator')->first(), note: 'koreksi')->version;

        $this->ask('Ekspor sawit ke Jepang 2024', $form)->assertSee('US$3.000.000')->assertDontSee('US$4.000.000');

        $service->approve($revision, User::where('role', 'verifikator')->first());
        // Pertanyaan yang sama dibuka lagi, tanpa bertanya ke AI.
        $this->get('/tanya/'.AiQuestion::sole()->id)->assertSee('US$4.000.000')->assertDontSee('US$3.000.000');
        Http::assertSentCount(1);
    }

    public function test_link_to_the_data_lists_exactly_the_counted_records(): void
    {
        $this->publish('JPN', '1511', 2024, TradeFlow::Export, '3000000');
        $response = $this->ask('Ekspor ke Jepang 2024', [...self::JAPAN, 'year' => 2024]);
        $answer = $response->viewData('answer');

        $this->assertSame($answer->records, $this->get($answer->url)->assertOk()->viewData('records')->total());
    }

    public function test_balance_is_not_calculated_when_one_side_is_missing(): void
    {
        $this->publish('AUS', '1511', 2024, TradeFlow::Export, '5000000');
        $form = ['flow' => 'balance', 'partner_iso3' => 'AUS', 'partner_text' => 'Australia', 'year' => 2024];
        $this->ask('Neraca dengan Australia 2024', $form)->assertSee('belum bisa dihitung karena data impornya tidak ada');

        $this->publish('AUS', '2701', 2024, TradeFlow::Import, '7500000');
        $this->ask('Neraca dengan Australia 2024', $form)->assertSee('defisit US$2,5 juta')->assertSee('-US$2.500.000');
    }

    public function test_ranking_and_growth_are_ordered_by_the_database(): void
    {
        $this->publish('AUS', '4001', 2023, TradeFlow::Export, '900000000');
        $this->publish('AUS', '4001', 2024, TradeFlow::Export, '450000000');
        $this->publish('AUS', '0901', 2023, TradeFlow::Export, '1000000');
        $this->publish('AUS', '0901', 2024, TradeFlow::Export, '30000000');

        $australia = ['partner_iso3' => 'AUS', 'partner_text' => 'Australia', 'rank_by' => 'product'];
        $rows = fn (string $question, array $form) => array_column($this->ask($question, [...$australia, ...$form])->viewData('answer')->rows, 'detail');

        $this->assertSame(['HS 4001', 'HS 0901'], $rows('Produk ekspor terbesar ke Australia 2024', ['type' => 'ranking', 'year' => 2024]));
        $this->assertSame(['HS 0901'], $rows('1 produk ekspor terkecil ke Australia 2024', ['type' => 'ranking', 'year' => 2024, 'order' => 'lowest', 'limit' => 1]));
        $this->assertSame(['HS 0901', 'HS 4001'], $rows('Produk apa yang pertumbuhan ekspornya tertinggi ke Australia?', ['type' => 'growth']));
        $this->get('/tanya/'.AiQuestion::latest('id')->value('id'))->assertSee('adalah HS 0901 Kopi, +2.900,0%')->assertSee('-50,0%')->assertSee('2023 ke 2024');
    }

    public function test_growth_in_the_dataset_ignores_tiny_starting_values(): void
    {
        foreach ([['4001', '20000000', '30000000'], ['0901', '1000', '900000']] as [$hs, $before, $after]) {
            $this->publish('AUS', $hs, 2023, TradeFlow::Export, $before, 'TRADEMAP_DS');
            $this->publish('AUS', $hs, 2024, TradeFlow::Export, $after, 'TRADEMAP_DS');
        }

        $answer = $this->ask('Produk dengan pertumbuhan ekspor tertinggi', ['type' => 'growth', 'rank_by' => 'product'], 'TRADEMAP_DS')
            ->assertSee('di bawah US$10,0 juta tidak diikutkan')->viewData('answer');
        $this->assertSame(['HS 4001'], array_column($answer->rows, 'detail'));
    }

    public function test_source_gap_only_compares_sources_in_the_same_group(): void
    {
        $this->publish('AUS', '1511', 2024, TradeFlow::Export, '1000000');
        $this->publish('AUS', '1511', 2024, TradeFlow::Export, '1500000', 'UNCOMTRADE');
        $this->publish('AUS', '1511', 2024, TradeFlow::Export, '7000000', 'TRADEMAP_DS');

        $this->ask('Apakah ada beda nilai antar sumber untuk Australia?', ['type' => 'source_gap', 'flow' => 'none', 'partner_iso3' => 'AUS', 'partner_text' => 'Australia'])
            ->assertSee('Ya, 1 dari 1 data')->assertSee('+50,0%')->assertDontSee('7.000.000');
    }

    public function test_source_named_in_the_question_wins_over_the_selected_one(): void
    {
        $this->publish('JPN', '1511', 2024, TradeFlow::Export, '9999999', 'UNCOMTRADE');

        $this->ask('Ekspor ke Jepang 2024 menurut UN Comtrade', [...self::JAPAN, 'year' => 2024])->assertSee('US$9.999.999');
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function mismatches(): array
    {
        return [
            'negara lain' => ['Ekspor ke Jepang 2024', ['partner_iso3' => 'CHN', 'partner_text' => 'Jepang', 'year' => 2024]],
            'negara diabaikan' => ['Ekspor ke Jepang 2024', ['year' => 2024]],
            'negara tidak disebut' => ['Total ekspor 2024', [...self::JAPAN, 'year' => 2024]],
            'tahun lain' => ['Ekspor ke Jepang 2023', [...self::JAPAN, 'year' => 2024]],
            'tahun diabaikan' => ['Ekspor ke Jepang 2023', self::JAPAN],
            'arah terbalik' => ['Berapa impor dari Jepang 2024?', [...self::JAPAN, 'year' => 2024]],
            'kode HS lain' => ['Ekspor HS 1511 tahun 2024', ['hs_code' => '2701', 'product_text' => 'HS 1511', 'year' => 2024]],
            'kode HS tidak ada' => ['Ekspor sepatu roda 2024', ['hs_code' => '0000', 'product_text' => 'sepatu roda', 'year' => 2024]],
            'produk tanpa kode' => ['Ekspor durian 2024', ['product_text' => 'durian', 'year' => 2024]],
            'jenis di luar daftar' => ['Ekspor 2024', ['type' => 'DROP TABLE', 'year' => 2024]],
        ];
    }

    #[DataProvider('mismatches')]
    public function test_form_that_contradicts_the_question_is_rejected(string $question, array $form): void
    {
        $this->ask($question, $form)->assertSee('Tidak bisa dijawab dari data ini')->assertSee(UnansweredReason::Unclear->message())->assertViewHas('answer', null);
    }

    public function test_two_countries_are_not_answered_with_one_of_them(): void
    {
        $this->ask('Ekspor ke Jepang dan Tiongkok 2024', [...self::JAPAN, 'year' => 2024])->assertSee(UnansweredReason::Several->message());
    }

    public function test_unsupported_question_shows_the_applications_own_reason(): void
    {
        $this->ask('Berapa ekspor tahun 2030?', ['type' => 'unsupported', 'reason' => 'forecast'])->assertSee(UnansweredReason::Forecast->message());
        $this->ask('Siapa presiden Indonesia?', ['type' => 'unsupported', 'reason' => 'Jawabannya 999'])
            ->assertSee(UnansweredReason::Unclear->message())->assertDontSee('999');
    }

    public function test_year_without_data_is_said_to_be_missing_instead_of_zero(): void
    {
        $answer = $this->ask('Ekspor ke Jepang 2015', [...self::JAPAN, 'year' => 2015])->assertSee('Tidak ada data terbit tahun 2015')->viewData('answer');
        $this->assertFalse($answer->found);
        $this->assertSame([], $answer->rows);
    }

    public function test_invented_year_is_replaced_by_the_latest_and_said_so(): void
    {
        $this->publish('JPN', '1511', 2024, TradeFlow::Export, '3000000');
        $this->ask('Berapa ekspor ke Jepang?', [...self::JAPAN, 'year' => 2021])->assertSee('tahun 2024')->assertSee('Tahun tidak disebut');
    }

    public function test_only_the_question_is_sent_and_not_stored_by_the_provider(): void
    {
        $this->ask('Ekspor ke Jepang 2024', [...self::JAPAN, 'year' => 2024]);

        Http::assertSent(function (Request $request) {
            $sent = $request->body();

            return $request['input'] === 'Ekspor ke Jepang 2024' && $request['store'] === false
                && $request->hasHeader('x-goog-api-key', 'kunci-tes') && ! str_contains($request->url(), 'kunci-tes')
                && ! str_contains($sent, auth()->user()->name) && ! str_contains($sent, auth()->user()->email);
        });
    }

    public function test_provider_failure_keeps_the_question_and_saves_nothing(): void
    {
        foreach ([429 => 'Batas pemakaian', 400 => 'Periksa GEMINI_API_KEY', 503 => 'sedang terganggu'] as $status => $message) {
            $this->fakeResponse(['error' => ['message' => 'pesan-internal']], $status);
            $this->from('/tanya')->followingRedirects()->post('/tanya', ['question' => 'Ekspor ke Jepang 2024'])
                ->assertSee($message)->assertSee('value="Ekspor ke Jepang 2024"', false)->assertDontSee('pesan-internal');
        }

        $this->fakeResponse(['status' => 'incomplete', 'steps' => []]);
        $this->followingRedirects()->post('/tanya', ['question' => 'Ekspor ke Jepang 2024'])->assertSee('tidak terbaca');
        $this->assertDatabaseCount('ai_questions', 0);
    }

    public function test_page_opens_without_a_key_but_cannot_send(): void
    {
        config(['services.gemini.key' => null]);

        $this->get('/tanya')->assertOk()->assertSee('GEMINI_API_KEY belum diisi')->assertSee('disabled', false);
        $this->post('/tanya', ['question' => 'Ekspor ke Jepang 2024'])->assertSessionHasErrors('question');
        Http::assertNothingSent();
    }

    public function test_questions_are_private_limited_and_need_login(): void
    {
        $this->ask('Ekspor ke Jepang 2024', [...self::JAPAN, 'year' => 2024]);
        $id = AiQuestion::sole()->id;
        $this->post('/tanya', ['question' => 'abc'])->assertSessionHasErrors('question');
        $this->post('/tanya', ['question' => str_repeat('a', 301)])->assertSessionHasErrors('question');
        foreach (range(1, 8) as $i) {
            $this->post('/tanya', ['question' => 'Ekspor ke Jepang 2024', 'source' => 'TRADEMAP'])->assertRedirect();
        }
        $this->followingRedirects()->post('/tanya', ['question' => 'Ekspor ke Jepang 2024'])->assertSee('Terlalu banyak pertanyaan');

        $this->actingAs(User::factory()->role(UserRole::Viewer)->create())->get("/tanya/{$id}")->assertNotFound();
        auth()->logout();
        $this->get('/tanya')->assertRedirect('/login');
    }
}
