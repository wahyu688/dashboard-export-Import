<?php

namespace App\Services;

use App\Enums\TradeFlow;
use App\Exceptions\TradeRuleException;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Membaca file "Bilateral trade" Trade Map dari dataset.
 *
 * Setiap file punya 12 kolom nilai dengan judul yang diulang tiga kali (2021-2024):
 *   C-F  perdagangan Indonesia dengan negara mitra   <- hanya ini yang dipakai
 *   G-J  perdagangan negara mitra dengan dunia
 *   K-N  perdagangan Indonesia dengan dunia
 */
class TradeMapFileReader
{
    /**
     * @return array{partner: string, flow: TradeFlow, rows: list<array{row_no: int, hs_code: string, label: string, values: array<int, ?int>}>}
     */
    public function read(string $path): array
    {
        $this->parseFilename(basename($path)); // tolak lebih awal sebelum membaca isinya

        $reader = IOFactory::createReaderForFile($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
        $reader->setReadDataOnly(true);
        $book = $reader->load($path);
        $sheet = $book->getActiveSheet()->toArray(null, false, false, false);
        $book->disconnectWorksheets();

        return $this->fromSheet($sheet, basename($path));
    }

    /** Ciri khas file Trade Map: dua belas kolom "Value in ..." setelah kode dan label. */
    public function matches(array $header): bool
    {
        return str_starts_with(trim((string) ($header[2] ?? '')), 'Value in ');
    }

    /** @return array{partner: string, flow: TradeFlow, rows: list<array{row_no: int, hs_code: string, label: string, values: array<int, ?int>}>} */
    public function fromSheet(array $sheet, string $filename): array
    {
        [$partner, $flow] = $this->parseFilename($filename);
        $years = config('trade.dataset.years');
        $this->assertHeader($sheet[0] ?? [], $years, $filename);

        $rows = [];
        foreach (array_slice($sheet, 1, preserve_keys: true) as $index => $cells) {
            $code = ltrim(trim((string) $cells[0]), "'");
            if ($code === '') {
                continue;
            }

            $values = [];
            foreach ($years as $offset => $year) {
                $value = $cells[2 + $offset];
                // Sel kosong tetap null: "tidak ada data" tidak sama dengan nol.
                $values[$year] = is_numeric($value) ? (int) $value : null;
            }

            $rows[] = ['row_no' => $index + 1, 'hs_code' => $code, 'label' => trim((string) $cells[1]), 'values' => $values];
        }

        return ['partner' => $partner, 'flow' => $flow, 'rows' => $rows];
    }

    /** @return array{0: string, 1: TradeFlow} */
    public function parseFilename(string $filename): array
    {
        if (! preg_match('/^(.+?)[_ ](export|import|impor)(_clean)?\.xlsx?$/iu', $filename, $match)) {
            throw new TradeRuleException("Nama file tidak dikenali: {$filename}");
        }

        return [$match[1], strtolower($match[2]) === 'export' ? TradeFlow::Export : TradeFlow::Import];
    }

    private function assertHeader(array $header, array $years, string $filename): void
    {
        $expected = array_map(fn ($year) => "Value in {$year}", [...$years, ...$years, ...$years]);

        if (array_map(fn ($cell) => trim((string) $cell), array_slice($header, 2, 12)) !== $expected) {
            throw new TradeRuleException("Susunan kolom tidak sesuai format Trade Map: {$filename}");
        }
    }
}
