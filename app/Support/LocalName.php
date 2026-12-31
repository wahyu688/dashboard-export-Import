<?php

namespace App\Support;

/** Nama Indonesia yang pendek dari lang/id. Bila belum ada, dipakai nama asli dari database. */
final class LocalName
{
    public static function product(string $hsCode, string $name): string
    {
        return self::products()[$hsCode] ?? $name;
    }

    public static function country(?string $iso3, string $name): string
    {
        return once(fn () => (array) __('countries'))[$iso3 ?? ''] ?? $name;
    }

    /** Kode HS dari nama Indonesia yang diketik utuh, mis. "kopi" menjadi "0901". */
    public static function hsCode(string $name): ?string
    {
        $code = array_search(mb_strtolower(trim($name)), array_map('mb_strtolower', self::products()), true);

        return $code === false ? null : (string) $code;
    }

    /** @return list<string> Kode HS yang nama Indonesianya memuat kata ini, mis. "sawit". */
    public static function hsCodesContaining(string $term): array
    {
        $found = array_filter(self::products(), fn (string $name) => mb_stripos($name, $term) !== false);

        return array_map(strval(...), array_keys($found));
    }

    /** Dibaca sekali per halaman: dashboard memakainya untuk seluruh daftar produk. */
    private static function products(): array
    {
        return once(fn () => (array) __('products'));
    }
}
