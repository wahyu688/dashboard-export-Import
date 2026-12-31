<?php

namespace App\Services\Ask;

use App\Enums\QuestionType;
use App\Enums\TradeFlow;
use App\Models\Country;
use App\Models\Product;
use App\Models\Source;
use App\Services\DashboardQuery;
use App\Support\LocalName;
use App\Support\Usd;
use App\Support\UsdScale;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Menghitung jawaban dari data terbit. Tidak ada AI di sini: kalimat dan angkanya disusun aplikasi. */
class AnswerQuery
{
    private const MAX_GAPS = 10;

    private const EXPORT = "SUM(CASE WHEN r.flow = 'export' THEN v.value_usd END)";

    private const IMPORT = "SUM(CASE WHEN r.flow = 'import' THEN v.value_usd END)";

    public function __construct(private DashboardQuery $data) {}

    public function answer(TradeQuestion $question): Answer
    {
        $source = Source::findOrFail($question->sourceId);
        $partner = Country::find($question->partnerId);
        $product = Product::find($question->productId);

        if ($question->type === QuestionType::SourceGap) {
            return $this->sourceGap($question, $partner, $product);
        }

        $years = $this->data->years($source);
        if ($years->isEmpty()) {
            return new Answer("Belum ada data terbit dari {$source->label}.", found: false);
        }
        $year = $question->year ?? $years->last();
        $compareYear = $question->compareYear ?? $year - 1;
        [$from, $to] = [min($year, $compareYear), max($year, $compareYear)];

        $facts = array_filter([
            'Pencarian' => $question->type->label(),
            'Perdagangan' => match ($question->flow) {
                'export' => 'Ekspor', 'import' => 'Impor', default => 'Neraca (ekspor dikurangi impor)'
            },
            'Mitra' => $partner->label ?? 'Semua negara mitra',
            'Produk' => $product ? "HS {$product->hs_code} {$product->full_name}" : 'Semua produk',
            'Tahun' => match ($question->type) {
                QuestionType::Trend => "{$years->first()} sampai {$years->last()}",
                QuestionType::Growth => "{$from} ke {$to}",
                default => (string) $year,
            },
            'Sumber' => $source->label,
        ]);
        $notes = $question->year === null && $question->type !== QuestionType::Trend
            ? ['Tahun tidak disebut, jadi dipakai tahun terbaru yang ada datanya.'] : [];

        $needed = match ($question->type) {
            QuestionType::Trend => [],
            QuestionType::Growth => [$from, $to],
            default => [$year],
        };
        if ($missing = array_diff($needed, $years->all())) {
            return new Answer('Tidak ada data terbit tahun '.implode(' dan ', $missing).'. Yang tersedia: '.$years->implode(', ').'.', found: false, facts: $facts, notes: $notes);
        }

        $query = fn () => $this->data->withValues($source)
            ->when($partner, fn (Builder $q) => $q->where('r.partner_id', $partner->id))
            ->when($product, fn (Builder $q) => $q->where('r.product_id', $product->id))
            ->when($question->flow !== 'balance', fn (Builder $q) => $q->where('r.flow', $question->flow));

        [$headline, $columns, $rows, $extra] = match ($question->type) {
            QuestionType::Value => $this->perYear($query(), $question, $partner, $product, $years->intersect([$year - 1, $year]), $year),
            QuestionType::Trend => $this->perYear($query(), $question, $partner, $product, $years, null),
            QuestionType::Ranking => $this->ranking($query()->where('r.year', $year), $question, $partner, $product, $year),
            QuestionType::Growth => $this->growth($query()->whereIn('r.year', [$from, $to]), $question, $partner, $product, $from, $to, $source),
        };
        $counted = $question->type === QuestionType::Trend ? $query() : $query()->whereIn('r.year', $needed);

        return new Answer(
            headline: $headline,
            found: $rows !== [],
            columns: $columns,
            rows: $rows,
            facts: $facts,
            notes: [...$notes, ...$extra],
            records: $rows === [] ? null : $counted->count(),
            url: $rows === [] ? null : route('trades.index', array_filter([
                'source' => $source->id,
                'partner' => $partner?->id,
                'q' => $product?->hs_code,
                'year' => in_array($question->type, [QuestionType::Value, QuestionType::Ranking], true) ? $year : null,
                'flow' => $question->flow === 'balance' ? null : $question->flow,
                'status' => 'terbit',
                'sort' => 'nilai_desc',
            ])),
        );
    }

    /**
     * @param  Collection<int, int>  $years
     * @param  int|null  $year  Tahun yang ditanyakan, atau null untuk perkembangan semua tahun.
     * @return array{string, list<string>, list<array<string, mixed>>, list<string>}
     */
    private function perYear(Builder $query, TradeQuestion $question, ?Country $partner, ?Product $product, Collection $years, ?int $year): array
    {
        $subject = $this->subject($question->flow, $partner, $product);
        $found = $query->whereIn('r.year', $years)->groupBy('r.year')->orderBy('r.year')
            ->get(['r.year', DB::raw(self::EXPORT.' AS export'), DB::raw(self::IMPORT.' AS import')])
            ->each(fn (object $row) => $row->value = $this->value($row, $question->flow))->keyBy('year');
        $asked = $year ? $found->get($year) : $found->last(fn (object $row) => $row->value !== null);

        if (! $asked) {
            return ["Tidak ada data terbit untuk {$this->lower($subject)}".($year ? " tahun {$year}." : '.'), [], [], []];
        }

        $previous = null;
        $rows = [];
        foreach ($found as $row) {
            $rows[] = ['label' => (string) $row->year, 'cells' => $question->flow === 'balance'
                ? [Usd::format($row->export), Usd::format($row->import), Usd::format($row->value)]
                : [Usd::format($row->value), Usd::percentChange($previous, $row->value) ?? '-']];
            $previous = $row->value;
        }
        $columns = $question->flow === 'balance' ? ['Tahun', 'Ekspor', 'Impor', 'Neraca'] : ['Tahun', 'Nilai', 'Perubahan'];

        if ($asked->value === null) {
            $side = $asked->export === null ? 'ekspor' : 'impor';

            return ["Neraca tahun {$asked->year} belum bisa dihitung karena data {$side}nya tidak ada.", $columns, $rows, []];
        }

        $first = $found->first(fn (object $row) => $row->value !== null);
        if ($year || $first === $asked) {
            $headline = "{$subject} tahun {$asked->year} ".$this->amount($question->flow, $asked->value).'.';
        } elseif ($question->flow === 'balance') {
            $headline = "{$subject} ".$this->amount('balance', $first->value)." pada {$first->year} dan ".$this->amount('balance', $asked->value)." pada {$asked->year}.";
        } else {
            $change = Usd::percentChange($first->value, $asked->value);
            $direction = ['tetap', 'naik', 'turun'][bccomp($asked->value, $first->value, 2) === -1 ? 2 : bccomp($asked->value, $first->value, 2)];
            $headline = "{$subject} {$direction}".($change && $direction !== 'tetap' ? ' '.ltrim($change, '+-') : '')
                ." dari {$first->year} ke {$asked->year}, dari {$this->money($first->value)} menjadi {$this->money($asked->value)}.";
        }

        return [$headline, $columns, $rows, []];
    }

    /** @return array{string, list<string>, list<array<string, mixed>>, list<string>} */
    private function ranking(Builder $query, TradeQuestion $question, ?Country $partner, ?Product $product, int $year): array
    {
        $rows = $this->grouped($query, $question->by, [
            DB::raw(self::EXPORT.' AS export'), DB::raw(self::IMPORT.' AS import'),
            DB::raw($this->metric($question->flow).' AS value'),
        ])->havingNotNull('value')->orderBy('value', $question->highest ? 'desc' : 'asc')->orderBy('g.id')->limit($question->limit)->get();
        $what = $question->by === 'product' ? 'Produk' : 'Negara mitra';
        $scope = $this->scope($question->by === 'product' ? $partner : null, $question->by === 'partner' ? $product : null, $question->flow);

        if ($rows->isEmpty()) {
            return ["Tidak ada data terbit untuk pilihan ini tahun {$year}.", [], [], []];
        }

        $top = $rows->first();
        $size = $question->flow === 'balance' ? ($question->highest ? 'neraca tertinggi' : 'neraca terendah')
            : ($question->flow === 'export' ? 'ekspor' : 'impor').($question->highest ? ' terbesar' : ' terkecil');
        $headline = "{$what} dengan {$size}{$scope} tahun {$year} adalah {$this->entity($top, $question->by)}, "
            .$this->amount($question->flow, $top->value, plain: true).'.';

        return [
            $headline,
            $question->flow === 'balance' ? [$what, 'Ekspor', 'Impor', 'Neraca'] : [$what, "Nilai {$year}"],
            $rows->map(fn (object $row) => [...$this->rowLabel($row, $question->by), 'cells' => $question->flow === 'balance'
                ? [Usd::format($row->export), Usd::format($row->import), Usd::format($row->value)]
                : [Usd::format($row->value)]])->all(),
            [],
        ];
    }

    /** @return array{string, list<string>, list<array<string, mixed>>, list<string>} */
    private function growth(Builder $query, TradeQuestion $question, ?Country $partner, ?Product $product, int $from, int $to, Source $source): array
    {
        $minimum = config("trade.growth_min_basis.{$source->data_group}", 0);
        [$before, $after] = ["SUM(CASE WHEN r.year = {$from} THEN v.value_usd END)", "SUM(CASE WHEN r.year = {$to} THEN v.value_usd END)"];
        $rows = $this->grouped($query, $question->by, [
            DB::raw("{$before} AS before_value"), DB::raw("{$after} AS after_value"), DB::raw("{$after} / NULLIF({$before}, 0) AS ratio"),
        ])->havingRaw('before_value > 0 AND before_value >= ? AND after_value IS NOT NULL', [$minimum])
            ->orderBy('ratio', $question->highest ? 'desc' : 'asc')->orderBy('g.id')->limit($question->limit)->get();
        $what = $question->by === 'product' ? 'Produk' : 'Negara mitra';
        $scope = $this->scope($question->by === 'product' ? $partner : null, $question->by === 'partner' ? $product : null, $question->flow);
        $notes = $minimum ? ["{$what} dengan nilai {$from} di bawah {$this->money((string) $minimum)} tidak diikutkan, karena kenaikan dari angka yang sangat kecil menghasilkan persentase yang menyesatkan."] : [];

        if ($rows->isEmpty()) {
            return ["Tidak ada data yang bisa dibandingkan antara {$from} dan {$to}.", [], [], $notes];
        }

        $top = $rows->first();
        $flow = $question->flow === 'export' ? 'ekspor' : 'impor';

        return [
            "{$what} dengan pertumbuhan {$flow} ".($question->highest ? 'tertinggi' : 'terendah')."{$scope} dari {$from} ke {$to} adalah {$this->entity($top, $question->by)}, "
                .Usd::percentChange($top->before_value, $top->after_value).'.',
            [$what, (string) $from, (string) $to, 'Perubahan'],
            $rows->map(fn (object $row) => [...$this->rowLabel($row, $question->by), 'cells' => [
                Usd::format($row->before_value), Usd::format($row->after_value), Usd::percentChange($row->before_value, $row->after_value),
            ]])->all(),
            $notes,
        ];
    }

    private function sourceGap(TradeQuestion $question, ?Country $partner, ?Product $product): Answer
    {
        $flow = $question->flow === null ? null : TradeFlow::tryFrom($question->flow);
        $facts = [
            'Pencarian' => $question->type->label(),
            'Perdagangan' => $flow?->label() ?? 'Ekspor dan impor',
            'Mitra' => $partner->label ?? 'Semua negara mitra',
            'Produk' => $product ? "HS {$product->hs_code} {$product->full_name}" : 'Semua produk',
            'Tahun' => (string) ($question->year ?? 'Semua tahun'),
        ];
        $compared = $this->data->comparisons($product, $partner?->id, $question->year, $flow)
            ->map(function (object $item) {
                $values = $this->data->comparedValues($item);
                $item->values = $values;
                $item->differs = $values->pluck('value_usd')->unique()->count() > 1;

                return $item;
            });

        if ($compared->isEmpty()) {
            return new Answer('Tidak ada data yang dicatat oleh dua sumber untuk pilihan ini, jadi tidak ada yang bisa dibandingkan.', found: false, facts: $facts);
        }

        $different = $compared->where('differs', true);
        $rows = $different->take(self::MAX_GAPS)->flatMap(function (object $item) {
            $reference = $item->values->first();

            return $item->values->map(fn (object $row, int $i) => [
                'label' => $i === 0 ? "{$item->flow->label()} HS {$item->hs_code} ".($item->flow === TradeFlow::Export ? 'ke' : 'dari').' '.LocalName::country($item->partner_iso3, $item->partner).", {$item->year}" : '',
                'cells' => [$row->source, Usd::format($row->value_usd), $i === 0 ? 'Acuan' : (Usd::percentChange($reference->value_usd, $row->value_usd) ?? '-')],
            ]);
        })->values()->all();

        return new Answer(
            headline: $different->isEmpty()
                ? "Tidak ada. {$compared->count()} data yang dicatat dua sumber nilainya sama."
                : "Ya, {$different->count()} dari {$compared->count()} data yang dicatat dua sumber nilainya berbeda.",
            columns: $rows ? ['Data', 'Sumber', 'Nilai', 'Selisih'] : [],
            rows: $rows,
            facts: $facts,
            notes: [
                'Hanya sumber dalam kelompok data yang sama yang dibandingkan. Angka contoh soal tidak dibandingkan dengan dataset.',
                ...($compared->contains('data_group', Source::SAMPLE_GROUP) ? ['Nilai yang dibandingkan termasuk data contoh dari soal, bukan nilai perdagangan sebenarnya.'] : []),
                ...($compared->count() === DashboardQuery::MAX_COMPARISONS ? ['Yang diperiksa hanya '.DashboardQuery::MAX_COMPARISONS.' data dengan selisih terbesar.'] : []),
                ...($different->count() > self::MAX_GAPS ? ['Yang ditampilkan '.self::MAX_GAPS.' data dengan selisih terbesar.'] : []),
            ],
        );
    }

    /** @param list<mixed> $columns */
    private function grouped(Builder $query, string $by, array $columns): Builder
    {
        [$table, $key, $code] = $by === 'product' ? ['products as g', 'r.product_id', 'g.hs_code'] : ['countries as g', 'r.partner_id', 'g.iso3'];

        return $query->join($table, 'g.id', '=', $key)->groupBy('g.id', 'g.name', $code)
            ->select(['g.id', 'g.name', "{$code} as code", ...$columns]);
    }

    private function metric(string $flow): string
    {
        return match ($flow) {
            'export' => self::EXPORT,
            'import' => self::IMPORT,
            // Null bila salah satunya tidak ada: selisih dengan data yang tidak ada akan menyesatkan.
            'balance' => self::EXPORT.' - '.self::IMPORT,
        };
    }

    private function value(object $row, string $flow): ?string
    {
        return $flow !== 'balance' ? $row->$flow
            : ($row->export === null || $row->import === null ? null : bcsub($row->export, $row->import, 2));
    }

    private function subject(string $flow, ?Country $partner, ?Product $product): string
    {
        $goods = $product ? " HS {$product->hs_code}" : '';

        return match ($flow) {
            'export' => "Ekspor{$goods} Indonesia",
            'import' => "Impor{$goods} Indonesia",
            'balance' => "Neraca perdagangan{$goods} Indonesia",
        }.$this->scope($partner, null, $flow);
    }

    private function scope(?Country $partner, ?Product $product, string $flow): string
    {
        return ($product ? " HS {$product->hs_code}" : '')
            .($partner ? ' '.['export' => 'ke', 'import' => 'dari', 'balance' => 'dengan'][$flow]." {$partner->label}" : '');
    }

    /** Nama resmi HS panjang, jadi di kalimat cukup bagian depannya. Nama Indonesia sudah pendek dan dipakai utuh. */
    private function entity(object $row, string $by): string
    {
        $label = $this->rowLabel($row, $by)['label'];
        if ($by !== 'product') {
            return $label;
        }

        return "HS {$row->code} ".($label === $row->name ? Str::limit(preg_split('/\s*["(;,]/', $label)[0], 70) : $label);
    }

    /** @return array{label: string, detail?: string} */
    private function rowLabel(object $row, string $by): array
    {
        return $by === 'product' ? ['label' => LocalName::product($row->code, $row->name), 'detail' => "HS {$row->code}"]
            : ['label' => LocalName::country($row->code, $row->name)];
    }

    private function amount(string $flow, string $value, bool $plain = false): string
    {
        if ($flow !== 'balance') {
            return ($plain ? '' : 'sebesar ').$this->money($value);
        }

        return (bccomp($value, '0', 2) < 0 ? 'defisit ' : 'surplus ').$this->money(ltrim($value, '-'));
    }

    /** Dibulatkan mulai dari jutaan; angka penuhnya selalu ada di tabel. */
    private function money(string $value): string
    {
        $scale = UsdScale::for([$value]);

        return in_array($scale->word, ['miliar', 'juta'], true) ? "US\${$scale->format($value)} {$scale->word}" : Usd::format($value);
    }

    private function lower(string $text): string
    {
        return Str::lcfirst($text);
    }
}
