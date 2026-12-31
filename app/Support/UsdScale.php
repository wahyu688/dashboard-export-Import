<?php

namespace App\Support;

/** Satu satuan (miliar, juta, ribu) untuk semua angka dalam satu panel, supaya bisa dibandingkan langsung. */
final readonly class UsdScale
{
    private function __construct(private float $divisor, public string $word) {}

    /** @param iterable<string|int|float|null> $values Satuan mengikuti angka terbesar. */
    public static function for(iterable $values): self
    {
        $max = 0.0;
        foreach ($values as $value) {
            $max = max($max, abs((float) $value));
        }

        return match (true) {
            $max >= 1e9 => new self(1e9, 'miliar'),
            $max >= 1e6 => new self(1e6, 'juta'),
            $max >= 1e3 => new self(1e3, 'ribu'),
            default => new self(1, ''),
        };
    }

    /** "Miliar US$", atau "US$" saja untuk angka kecil. */
    public function unit(): string
    {
        return trim(ucfirst($this->word).' US$');
    }

    /** Angka sumbu: desimal hanya bila perlu, mis. "300" atau "1,25". */
    public function tick(float $value): string
    {
        return rtrim(rtrim(number_format($value / $this->divisor, 3, ',', '.'), '0'), ',');
    }

    /** Angka tanpa satuan, mis. "235,3". Hanya untuk tampilan; hitungan memakai nilai penuh. */
    public function format(string|int|float|null $value, bool $signed = false): string
    {
        if ($value === null) {
            return 'Tidak ada data';
        }

        $text = number_format((float) $value / $this->divisor, 1, ',', '.');
        if ($text === '-0,0') {
            $text = '0,0';
        }

        return $signed && $text !== '0,0' && (float) $value > 0 ? '+'.$text : $text;
    }
}
