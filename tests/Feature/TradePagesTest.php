<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeRecordService;
use App\Support\Usd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TradePagesTest extends TestCase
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
        $this->operator = User::where('role', 'operator')->orderBy('id')->first();
        $this->verifikator = User::where('role', 'verifikator')->first();
        $this->actingAs($this->operator);
    }

    private function form(array $override = []): array
    {
        return [...[
            'reporter_id' => Country::where('iso3', 'IDN')->value('id'), 'partner_id' => Country::where('iso3', 'JPN')->value('id'),
            'hs_code' => '1511 - Palm oil', 'year' => 2024, 'flow' => 'export',
            'source_id' => Source::where('code', 'TRADEMAP')->value('id'), 'value' => '1.250.000,50',
        ], ...$override];
    }

    private function published(string $hs, string $iso, int $year): TradeRecord
    {
        return TradeRecord::whereRelation('product', 'hs_code', $hs)->whereRelation('partner', 'iso3', $iso)
            ->whereRelation('source', 'code', 'TRADEMAP')->where(['year' => $year, 'flow' => 'export'])->sole();
    }

    public function test_new_data_is_saved_as_pending(): void
    {
        $this->post('/data', $this->form())->assertSessionHas('success');

        $version = TradeRecordVersion::latest('id')->first();
        $this->assertSame(['1250000.50', 'pending', $this->operator->id], [$version->value_usd, $version->status->value, $version->submitted_by]);
        $this->assertNull($version->record->published_version_id);
    }

    public function test_duplicate_is_reported_and_not_saved(): void
    {
        $before = TradeRecordVersion::count();

        $this->from('/data/tambah')->followingRedirects()
            ->post('/data', $this->form(['hs_code' => '2701', 'value' => '750.000']))
            ->assertSee('Data ini sudah ada, jadi tidak disimpan lagi.');

        $this->assertSame($before, TradeRecordVersion::count());
    }

    public function test_existing_data_with_another_value_is_offered_as_revision(): void
    {
        $before = TradeRecordVersion::count();

        $this->from('/data/tambah')->followingRedirects()
            ->post('/data', $this->form(['hs_code' => '2701', 'value' => '760000']))
            ->assertSee('Data ini sudah terbit dengan nilai lain.')->assertSee('Ajukan US$760.000 sebagai revisi');

        $this->assertSame($before, TradeRecordVersion::count());
    }

    public function test_form_errors_are_in_indonesian(): void
    {
        $this->post('/data', $this->form(['hs_code' => '9998', 'value' => 'banyak', 'partner_id' => '', 'year' => 3000]))->assertSessionHasErrors([
            'hs_code' => 'Kode HS tidak ditemukan.', 'value', 'partner_id' => 'Negara mitra wajib diisi.', 'year',
        ]);
    }

    public function test_revision_needs_a_reason_and_keeps_the_published_value(): void
    {
        $record = $this->published('2701', 'JPN', 2024);
        $url = route('revisions.store', $record);

        $this->post($url, ['value' => '760000', 'base_version_id' => $record->published_version_id])->assertSessionHasErrors('note');
        $this->post($url, ['value' => '760000', 'note' => 'Koreksi', 'base_version_id' => $record->published_version_id])->assertSessionHas('success');

        $this->get(route('trades.show', $record))->assertSee('US$760.000')->assertSee('+US$10.000')->assertSee('Koreksi');
        $this->assertSame('750000.00', $record->fresh()->publishedVersion->value_usd);
        $this->get(route('revisions.create', $record))->assertRedirect(route('trades.show', $record));
    }

    public function test_form_opened_before_another_revision_was_approved_is_refused(): void
    {
        $record = $this->published('2701', 'JPN', 2024);
        $seen = $record->published_version_id;
        $url = route('revisions.store', $record);
        $this->post($url, ['value' => '760000', 'note' => 'Lebih dulu', 'base_version_id' => $seen]);
        app(TradeRecordService::class)->approve($record->latestVersion()->first(), $this->verifikator);

        $this->actingAs(User::where('role', 'operator')->orderByDesc('id')->first());
        $this->post($url, ['value' => '770000', 'note' => 'Terlambat', 'base_version_id' => $seen])
            ->assertSessionHasErrors(['value' => 'Data sudah berubah sejak Anda membukanya. Muat ulang lalu ajukan kembali.']);
    }

    public function test_rejected_data_can_be_fixed_from_the_page(): void
    {
        $this->post('/data', $this->form(['value' => '1']));
        $version = TradeRecordVersion::latest('id')->first();
        app(TradeRecordService::class)->reject($version, $this->verifikator, 'Satuan keliru');

        $this->get('/data?status=ditolak')->assertSee('Ditolak');
        $this->get(route('revisions.create', $version->trade_record_id))->assertSee('Satuan keliru');
        $this->post(route('revisions.store', $version->trade_record_id), ['value' => '1000', 'note' => 'Diperbaiki'])->assertSessionHas('success');
        $this->get('/data?status=ditolak')->assertSee('Tidak ada data yang cocok');
    }

    public function test_search_filter_sort_and_bad_parameters(): void
    {
        $total = fn (string $query) => $this->get("/data?{$query}")->assertOk()->viewData('records')->total();

        $this->assertSame(6, $total(''));
        $this->assertSame(3, $total('q=1511'));
        $this->assertSame(3, $total('q=palm'));
        $this->assertSame(3, $total('q=SAWIT'));
        $this->assertSame(0, $total('q=%25'));
        $this->assertSame(1, $total('flow=import'));
        $this->assertSame(1, $total('status=pending'));
        $this->assertSame(2, $total('year=2023'));
        $this->assertSame(1, $total('year=2023&q=2701'));
        $this->assertSame(6, $total('sort=ngawur&year[]=1&flow=x'));

        // Nama Indonesia tampil di daftar dan detail; nama resmi HS tetap bisa dilihat di detail.
        $this->get('/data')->assertSee('Minyak sawit')->assertSee('Tiongkok')->assertDontSee('>China<', false);
        $this->get(route('trades.show', TradeRecord::first()))->assertSee('Minyak sawit / Palm oil');

        $values = $this->get('/data?sort=nilai_desc')->viewData('records')->map(fn ($record) => $record->publishedVersion->value_usd)->all();
        $this->assertSame(['870000.00', '850000.00', '750000.00', '700000.00', '650000.00', '150000.00'], $values);

        $codes = $this->get('/data?sort=hs')->viewData('records')->map(fn ($record) => $record->product->hs_code)->all();
        $this->assertSame(['1511', '1511', '1511', '2701', '2701', '2701'], $codes);
    }

    public function test_usd_parsing_and_formatting(): void
    {
        foreach ([
            '850000' => '850000', '850.000' => '850000', '850,000' => '850000', '850.000,50' => '850000.50', '1,234,567.8' => '1234567.8',
            '12.5' => '12.5', '12,50' => '12.50', 'US$ 1.000' => '1000', '0' => '0',
        ] as $input => $expected) {
            $this->assertSame($expected, Usd::parse((string) $input), (string) $input);
        }
        foreach (['', 'abc', '-5', '1.23.456', '1.2345', '12,34,56', '=1+1', '1e5'] as $input) {
            $this->assertNull(Usd::parse($input), $input);
        }
        $this->assertSame('850000.00', Usd::parse(850000));
        $this->assertSame(['US$1.234.567,50', 'US$0', '-US$10.000', 'US$264.189.786.000'],
            array_map(Usd::format(...), ['1234567.50', '0.00', '-10000.00', '264189786000.00']));
    }
}
