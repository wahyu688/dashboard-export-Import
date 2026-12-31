<?php

namespace App\Services;

use App\Enums\TradeFlow;
use App\Enums\VersionStatus;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Models\TradeRecord;
use App\Models\TradeRecordVersion;
use App\Support\LocalName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua angka dashboard, sebagian dipakai juga oleh Tanya data. Dihitung langsung dari nilai yang terbit setiap kali halaman dibuka,
 * tanpa cache, jadi data yang baru disetujui langsung ikut terhitung.
 */
class DashboardQuery
{
    private const TOP = 5;

    public const MAX_COMPARISONS = 100;

    /** Dataset dipakai lebih dulu karena paling lengkap; tanpa itu, sumber bawaan. */
    public function defaultSource(): Source
    {
        $dataset = Source::firstWhere('code', config('trade.dataset.source_code'));

        return $dataset && $this->published($dataset)->exists()
            ? $dataset
            : Source::orderByDesc('is_default')->orderBy('id')->firstOrFail();
    }

    /** @return Collection<int, int> Tahun yang punya data terbit, dari yang terlama. */
    public function years(Source $source): Collection
    {
        return $this->published($source)->distinct()->orderBy('r.year')->pluck('r.year')->map(fn ($year) => (int) $year);
    }

    /**
     * Total per tahun. Ekspor atau impor yang tidak punya data bernilai null, bukan nol, dan
     * neracanya ikut null: selisih dengan data yang tidak ada akan menyesatkan.
     *
     * @param  Collection<int, int>  $years
     * @return array{yearly: Collection<int, object>, partners: Collection<int, object>, partner_count: int, last_approved: ?CarbonImmutable}
     */
    public function summary(Source $source, ?Product $product, Collection $years, int $year): array
    {
        $rows = $this->withValues($source)
            ->when($product, fn (Builder $query) => $query->where('r.product_id', $product->id))
            ->groupBy('r.year', 'r.flow', 'r.partner_id')
            ->get(['r.year', 'r.flow', 'r.partner_id', DB::raw('SUM(v.value_usd) AS value'), DB::raw('MAX(v.reviewed_at) AS reviewed_at')]);
        $approved = $rows->max('reviewed_at');

        $thisYear = $rows->where('year', $year)->groupBy('partner_id');
        $partners = $thisYear->map(fn (Collection $group) => $this->balance($group))
            ->sortBy([fn ($a, $b) => bccomp($b->total, $a->total, 2)])
            ->take(self::TOP);
        $names = Country::findMany($partners->keys())->mapWithKeys(fn (Country $country) => [$country->id => LocalName::country($country->iso3, $country->name)]);

        return [
            'yearly' => $years->mapWithKeys(fn (int $y) => [$y => $this->balance($rows->where('year', $y))]),
            'partners' => $partners->each(fn (object $row, int $id) => $row->name = $names[$id])->values(),
            'partner_count' => $thisYear->count(),
            'last_approved' => $approved ? CarbonImmutable::parse($approved) : null,
        ];
    }

    /**
     * Lima produk terbesar pada tahun terpilih, beserta nilainya di semua tahun.
     *
     * @return Collection<int, object{hs_code: string, name: string, label: string, values: Collection<int, string>}>
     */
    public function topProducts(Source $source, TradeFlow $flow, int $year): Collection
    {
        $query = fn () => $this->withValues($source)->where('r.flow', $flow->value);

        $ids = $query()->where('r.year', $year)->groupBy('r.product_id')
            ->orderByRaw('SUM(v.value_usd) DESC')->orderBy('r.product_id')
            ->limit(self::TOP)->pluck('r.product_id');
        $values = $query()->whereIn('r.product_id', $ids)->groupBy('r.product_id', 'r.year')
            ->get(['r.product_id', 'r.year', DB::raw('SUM(v.value_usd) AS value')])->groupBy('product_id');
        $products = Product::findMany($ids)->keyBy('id');

        return $ids->map(fn (int $id) => (object) [
            'hs_code' => $products[$id]->hs_code,
            'name' => $products[$id]->name,
            'label' => LocalName::product($products[$id]->hs_code, $products[$id]->name),
            'values' => $values[$id]->pluck('value', 'year'),
        ]);
    }

    /**
     * Perdagangan yang nilainya dicatat oleh dua sumber atau lebih, dari selisih terbesar.
     * Hanya sumber dalam kelompok data yang sama: angka contoh dari soal tidak sebanding dengan dataset asli.
     *
     * @return Collection<int, object>
     */
    public function comparisons(?Product $product, ?int $partnerId = null, ?int $year = null, ?TradeFlow $flow = null): Collection
    {
        $comparable = Source::pluck('data_group', 'id')->groupBy(fn (string $group) => $group, true)
            ->filter(fn (Collection $sources) => $sources->count() > 1)->flatMap(fn (Collection $sources) => $sources->keys());

        return $this->withValues()
            ->join('sources as s', 's.id', '=', 'r.source_id')
            ->join('countries as c', 'c.id', '=', 'r.partner_id')
            ->join('products as p', 'p.id', '=', 'r.product_id')
            ->whereIn('r.source_id', $comparable)
            ->when($product, fn (Builder $query) => $query->where('r.product_id', $product->id))
            ->when($partnerId, fn (Builder $query) => $query->where('r.partner_id', $partnerId))
            ->when($year, fn (Builder $query) => $query->where('r.year', $year))
            ->when($flow, fn (Builder $query) => $query->where('r.flow', $flow->value))
            ->groupBy('s.data_group', 'r.partner_id', 'r.product_id', 'r.year', 'r.flow', 'c.name', 'c.iso3', 'p.hs_code', 'p.name')
            ->havingRaw('COUNT(*) > 1')
            ->orderByRaw('(MAX(v.value_usd) - MIN(v.value_usd)) / NULLIF(MIN(v.value_usd), 0) DESC')->orderByRaw('MIN(r.id)')
            ->limit(self::MAX_COMPARISONS)
            ->get([
                DB::raw('MIN(r.id) AS id'), 's.data_group', 'r.partner_id', 'r.product_id', 'r.year', 'r.flow',
                'c.name AS partner', 'c.iso3 AS partner_iso3', 'p.hs_code', 'p.name AS product',
            ])
            ->each(fn (object $row) => $row->flow = TradeFlow::from($row->flow));
    }

    /** @return Collection<int, object> Nilai tiap sumber untuk satu perdagangan; baris pertama adalah acuannya. */
    public function comparedValues(object $comparison): Collection
    {
        return $this->withValues()
            ->join('sources as s', 's.id', '=', 'r.source_id')
            ->where('s.data_group', $comparison->data_group)
            ->where('r.partner_id', $comparison->partner_id)->where('r.product_id', $comparison->product_id)
            ->where('r.year', $comparison->year)->where('r.flow', $comparison->flow->value)
            ->orderByDesc('s.is_default')->orderBy('s.id')
            ->get(['s.name AS source', 'v.value_usd']);
    }

    /**
     * Definisinya sama dengan filter status di daftar data, supaya jumlahnya cocok saat dibuka.
     * Data terbit yang revisinya sedang menunggu terhitung di keduanya.
     *
     * @return array{pending: int, approved: int, rejected: int}
     */
    public function statusCounts(): array
    {
        return [
            'pending' => TradeRecordVersion::query()->pending()->count(),
            'approved' => TradeRecord::whereNotNull('published_version_id')->count(),
            'rejected' => TradeRecordVersion::from('trade_record_versions as v')->where('v.status', VersionStatus::Rejected->value)
                ->whereNotExists(fn (Builder $later) => $later->from('trade_record_versions as l')
                    ->whereColumn('l.trade_record_id', 'v.trade_record_id')->whereColumn('l.version_no', '>', 'v.version_no'))
                ->count(),
        ];
    }

    /** Data Indonesia yang sudah terbit. */
    private function published(?Source $source = null): Builder
    {
        return DB::table('trade_records as r')
            ->where('r.reporter_id', Country::where('iso3', config('trade.reporter_iso3'))->value('id'))
            ->whereNotNull('r.published_version_id')
            ->when($source, fn (Builder $query) => $query->where('r.source_id', $source->id));
    }

    /** Data terbit beserta nilai versi yang berlaku. Dasar semua angka di dashboard dan di Tanya data. */
    public function withValues(?Source $source = null): Builder
    {
        return $this->published($source)->join('trade_record_versions as v', 'v.id', '=', 'r.published_version_id');
    }

    /** @param Collection<int, object> $rows Baris dengan flow dan value. */
    private function balance(Collection $rows): object
    {
        $sum = fn (string $flow) => ($matching = $rows->where('flow', $flow))->isEmpty()
            ? null
            : $matching->reduce(fn (string $total, object $row) => bcadd($total, $row->value, 2), '0');
        [$export, $import] = [$sum('export'), $sum('import')];

        return (object) [
            'export' => $export,
            'import' => $import,
            'balance' => $export === null || $import === null ? null : bcsub($export, $import, 2),
            'total' => bcadd($export ?? '0', $import ?? '0', 2),
        ];
    }
}
