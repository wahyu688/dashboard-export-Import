<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Models\User;
use App\Services\TradeRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $dropViews = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function total(string $query): int
    {
        return $this->getJson("/api/v1/trades?{$query}")->assertOk()->json('meta.total');
    }

    public function test_returns_published_values_only(): void
    {
        // ID 8 di soal (880.000) masih pending, jadi yang keluar tetap 850.000.
        $this->getJson('/api/v1/trades?partner=CHN&year=2024&source=TRADEMAP')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.value_usd', '850000.00')
            ->assertJsonPath('data.0.version', 1)
            ->assertJsonPath('data.0.reporter.iso3', 'IDN')
            ->assertJsonPath('data.0.product.hs_code', '1511')
            ->assertDontSee('880000')->assertDontSee('Operator');

        app(TradeRecordService::class)->approve(TradeRecordVersion::query()->pending()->sole(), User::where('role', 'verifikator')->first());
        $this->getJson('/api/v1/trades?partner=CHN&year=2024&source=TRADEMAP')->assertJsonPath('data.0.value_usd', '880000.00');
    }

    public function test_unpublished_record_is_not_reachable(): void
    {
        $record = TradeRecord::orderBy('id')->first();
        $this->getJson("/api/v1/trades/{$record->id}")->assertOk()->assertJsonPath('data.id', $record->id);

        $record->forceFill(['published_version_id' => null])->save();
        $this->getJson("/api/v1/trades/{$record->id}")->assertNotFound()->assertExactJson(['message' => 'Data atau alamat tidak ditemukan.']);
        $this->assertSame(5, $this->total(''));
    }

    public function test_filters(): void
    {
        $this->assertSame(6, $this->total(''));
        $this->assertSame([6, 0], [$this->total('reporter=IDN'), $this->total('reporter=JPN')]);
        $this->assertSame([3, 3, 3], [$this->total('partner=JPN'), $this->total('partner=jpn'), $this->total('partner=Japan')]);
        $this->assertSame([4, 2], [$this->total('year=2024'), $this->total('year=2023')]);
        $this->assertSame([3, 3, 0], [$this->total('hs_code=1511'), $this->total('hs_code=15'), $this->total('hs_code=9998')]);
        $this->assertSame([1, 1], [$this->total('flow=import'), $this->total('source=UNCOMTRADE')]);
        $this->assertSame(1, $this->total('reporter=Indonesia&partner=Japan&year=2023&hs_code=2701&flow=export'));
    }

    public function test_pagination_covers_every_row_once_and_keeps_the_filters(): void
    {
        $ids = [];
        $url = '/api/v1/trades?reporter=IDN&per_page=4';
        do {
            $page = $this->getJson($url)->assertOk();
            $ids = [...$ids, ...$page->json('data.*.id')];
        } while ($url = $page->json('links.next'));

        $this->assertSame(TradeRecord::orderBy('id')->pluck('id')->all(), $ids);
        $page->assertJsonPath('meta', ['page' => 2, 'per_page' => 4, 'total' => 6, 'last_page' => 2]);
        $this->assertStringContainsString('reporter=IDN', $page->json('links.prev'));
        $this->getJson('/api/v1/trades?page=99')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_wrong_parameters_are_refused_instead_of_ignored(): void
    {
        foreach (['tahun=2024' => 'tahun', 'year=abc' => 'year', 'partner=Atlantis' => 'partner', 'hs_code=1' => 'hs_code', 'hs_code=15%25' => 'hs_code',
            'flow=ekspor' => 'flow', 'source=XX' => 'source', 'per_page=101' => 'per_page', 'per_page=0' => 'per_page', 'page=0' => 'page',
            'partner[]=JPN' => 'partner'] as $query => $field) {
            $this->getJson("/api/v1/trades?{$query}")->assertUnprocessable()->assertJsonPath('message', 'Parameter tidak valid.')->assertJsonValidationErrors($field);
        }
    }

    public function test_nobody_can_change_data_through_the_api(): void
    {
        $id = TradeRecord::min('id');
        $before = TradeRecordVersion::orderBy('id')->get()->toArray();

        foreach ([null, ...UserRole::cases()] as $role) {
            if ($role) {
                $this->actingAs(User::where('role', $role)->first());
            }
            foreach ([['POST', '/api/v1/trades'], ['PUT', "/api/v1/trades/{$id}"], ['PATCH', "/api/v1/trades/{$id}"], ['DELETE', "/api/v1/trades/{$id}"]] as [$method, $url]) {
                $this->json($method, $url, ['value_usd' => '1'])->assertMethodNotAllowed()
                    ->assertHeader('Allow', 'GET, HEAD')->assertJsonPath('message', fn ($message) => str_contains($message, 'hanya untuk membaca'));
            }
        }

        $this->assertSame($before, TradeRecordVersion::orderBy('id')->get()->toArray());
    }

    public function test_errors_are_json_even_when_opened_in_a_browser(): void
    {
        $this->get('/api/v1/tidak-ada')->assertNotFound()->assertExactJson(['message' => 'Data atau alamat tidak ditemukan.']);
        $this->get('/api/v1/trades?year=x')->assertUnprocessable()->assertHeader('Content-Type', 'application/json');
    }

    public function test_requests_are_limited(): void
    {
        foreach (range(1, 60) as $_) {
            $this->getJson('/api/v1/trades/1');
        }
        $this->getJson('/api/v1/trades/1')->assertTooManyRequests()->assertHeader('Retry-After')->assertJsonPath('message', 'Terlalu banyak permintaan. Coba lagi sebentar.');
    }
}
