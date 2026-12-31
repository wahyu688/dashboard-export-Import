<?php

namespace App\Support;

/** Menulis dan membaca nilai USD tanpa lewat float, supaya angka besar tidak bergeser. */
final class Usd
{
    /** 1234567.50 -> "US$1.234.567,50"; desimal nol tidak ditampilkan. */
    public static function format(string|int|null $value): string
    {
        if ($value === null) {
            return '-';
        }

        [$whole, $cents] = [...explode('.', (string) $value), '00'];
        $negative = str_starts_with($whole, '-');
        $grouped = strrev(implode('.', str_split(strrev(ltrim($whole, '-')), 3)));

        return ($negative ? '-' : '').'US$'.$grouped.(rtrim($cents, '0') === '' ? '' : ','.str_pad($cents, 2, '0'));
    }

    /** Besar perubahan, mis. "+3,5%". Null bila tidak ada pembanding atau pembandingnya nol. */
    public static function percentChange(?string $from, string $to): ?string
    {
        if ($from === null || bccomp($from, '0', 2) === 0) {
            return null;
        }

        $percent = ((float) $to - (float) $from) / (float) $from * 100;

        return ($percent > 0 ? '+' : '').number_format($percent, 1, ',', '.').'%';
    }

    /**
     * Terima "850000", "850000.50", "850.000", "850.000,50", dan "850,000.50".
     *
     * Nilai USD paling banyak punya dua desimal, jadi pemisah yang diikuti tiga digit pasti
     * pemisah ribuan: "850.000" selalu berarti delapan ratus lima puluh ribu.
     *
     * @return string|null Angka polos, atau null bila tidak terbaca.
     */
    public static function parse(mixed $input): ?string
    {
        if (is_int($input) || is_float($input)) {
            return $input >= 0 && $input < 1e18 ? number_format($input, 2, '.', '') : null;
        }

        $text = preg_replace('/^(US\$|USD|\$)\s*|\s+/i', '', trim((string) $input));

        return match (1) {
            preg_match('/^\d{1,18}$/', $text) => $text,
            preg_match('/^\d{1,18}[.,]\d{1,2}$/', $text) => strtr($text, ',', '.'),
            preg_match('/^\d{1,3}(\.\d{3}){1,5}(,\d{1,2})?$/', $text) => strtr($text, ['.' => '', ',' => '.']),
            preg_match('/^\d{1,3}(,\d{3}){1,5}(\.\d{1,2})?$/', $text) => strtr($text, [',' => '']),
            default => null,
        };
    }
}
