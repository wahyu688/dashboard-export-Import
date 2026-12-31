<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\CountryAlias;
use App\Models\Product;
use App\Models\Source;
use Illuminate\Database\Seeder;

class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->csv('countries.csv') as [$iso3, $name, $aliases]) {
            $country = Country::updateOrCreate(['name' => $name], ['iso3' => $iso3 ?: null]);
            foreach (array_filter([$name, ...explode('|', $aliases)]) as $alias) {
                CountryAlias::updateOrCreate(['alias' => CountryAlias::normalize($alias)], ['country_id' => $country->id]);
            }
        }

        foreach (array_chunk($this->csv('hs_products.csv'), 500) as $chunk) {
            Product::upsert(array_map(fn ($row) => ['hs_code' => $row[0], 'name' => $row[1]], $chunk), ['hs_code'], ['name']);
        }

        // Contoh soal dan dataset sama-sama berasal dari "Trade Map", tetapi angka contoh soal adalah
        // dummy. Keduanya dipisah supaya data dummy tidak tercampur dengan data asli.
        foreach ([
            ['TRADEMAP', 'Trade Map', 'contoh', true],
            ['UNCOMTRADE', 'UN Comtrade', 'contoh', false],
            ['TRADEMAP_DS', 'Trade Map (dataset 2021-2024)', 'dataset', false],
        ] as [$code, $name, $group, $default]) {
            Source::updateOrCreate(['code' => $code], ['name' => $name, 'data_group' => $group, 'is_default' => $default]);
        }
    }

    /** @return list<list<string>> */
    private function csv(string $file): array
    {
        $handle = fopen(database_path("data/{$file}"), 'r');
        fgetcsv($handle, escape: '');
        $rows = [];
        while ($row = fgetcsv($handle, escape: '')) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}
