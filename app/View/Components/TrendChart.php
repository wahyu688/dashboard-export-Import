<?php

namespace App\View\Components;

use App\Support\UsdScale;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Grafik garis ekspor dan impor per tahun. Garisnya SVG yang ikut melebar, sedangkan titik dan
 * tulisannya HTML dengan posisi persen, jadi ukuran huruf tetap sama di layar mana pun.
 */
class TrendChart extends Component
{
    private const MAX_LABELLED_YEARS = 6;

    public UsdScale $scale;

    /** @var list<float> */
    public array $ticks;

    /** @param Collection<int, object> $yearly Tahun => {export, import, balance} */
    public function __construct(public Collection $yearly, public int $year)
    {
        $values = $yearly->flatMap(fn (object $row) => [$row->export, $row->import])->filter(fn ($value) => $value !== null);
        $this->scale = UsdScale::for($values);
        $this->ticks = self::niceTicks((float) $values->min(), (float) $values->max());
    }

    /**
     * Namanya sengaja beda dari $ticks: method publik menimpa properti bernama sama di view komponen.
     * Tiga sampai enam garis bantu pada angka bulat yang mencakup semua nilai.
     *
     * @return list<float>
     */
    public static function niceTicks(float $min, float $max): array
    {
        if ($max <= 0) {
            return [0, 1];
        }
        if ($max === $min) {
            $min = 0;
        }

        $rough = ($max - $min) / 3;
        $power = 10 ** floor(log10($rough));
        $step = $power * collect([1, 2, 2.5, 5, 10])->first(fn ($nice) => $nice * $power >= $rough, 10);

        return array_map(fn (float $n) => $n * $step, range(floor($min / $step), ceil($max / $step)));
    }

    /** Jarak dari atas bidang gambar, dalam persen. */
    public function y(string|float $value): float
    {
        [$low, $high] = [$this->ticks[0], end($this->ticks)];

        return round(100 - ((float) $value - $low) / ($high - $low) * 100, 2);
    }

    public function x(int $index): float
    {
        return round(($index + 0.5) / $this->yearly->count() * 100, 2);
    }

    /** Garis satu seri; terputus pada tahun tanpa data. */
    public function line(string $flow): string
    {
        $path = '';
        $pen = 'M';
        foreach ($this->yearly->values() as $i => $row) {
            if ($row->$flow === null) {
                $pen = 'M';

                continue;
            }
            $path .= "{$pen}{$this->x($i)} {$this->y($row->$flow)}";
            $pen = 'L';
        }

        return $path;
    }

    /** Bidang di antara kedua garis, hanya pada tahun berurutan yang punya ekspor dan impor. */
    public function area(): string
    {
        $path = '';
        $run = [];
        foreach ([...$this->yearly->values(), null] as $i => $row) {
            if ($row !== null && $row->balance !== null) {
                $run[] = [$this->x($i), $this->y($row->export), $this->y($row->import)];

                continue;
            }
            if (count($run) > 1) {
                $path .= 'M'.implode('L', [
                    ...array_map(fn ($point) => "{$point[0]} {$point[1]}", $run),
                    ...array_map(fn ($point) => "{$point[0]} {$point[2]}", array_reverse($run)),
                ]).'Z';
            }
            $run = [];
        }

        return $path;
    }

    /**
     * Titik dan letak angkanya: yang lebih tinggi ditulis di atas titik, yang lebih rendah di bawah,
     * lalu digeser sedikit bila garis di sebelahnya akan menabrak angka itu.
     *
     * @return list<object>
     */
    public function points(int $index): array
    {
        $rows = $this->yearly->values();
        $row = $rows[$index];
        $points = [];

        foreach (['export' => 'import', 'import' => 'export'] as $flow => $other) {
            if ($row->$flow === null) {
                continue;
            }
            $order = $row->$other === null ? 1 : bccomp($row->$flow, $row->$other, 2);
            $above = $order > 0 || ($order === 0 && $flow === 'export');
            $collides = function (int $neighbour) use ($rows, $row, $flow, $above): bool {
                $value = $rows[$neighbour]->$flow ?? null;
                $rise = $value === null ? 0 : $this->y($row->$flow) - $this->y($value);

                return ($above ? $rise : -$rise) > 12;
            };
            $points[] = (object) [
                'flow' => $flow,
                'y' => $this->y($row->$flow),
                'above' => $above,
                'shift' => ((int) ($index > 0 && $collides($index - 1)) - (int) ($index < $rows->count() - 1 && $collides($index + 1))) * 14,
                'text' => $this->yearly->count() <= self::MAX_LABELLED_YEARS || $this->yearly->keys()[$index] === $this->year
                    ? $this->scale->format($row->$flow) : null,
            ];
        }

        return $points;
    }

    public function render(): View
    {
        return view('components.trend-chart');
    }
}
