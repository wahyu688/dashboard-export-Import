<?php

namespace App\Services;

use App\Exceptions\TradeRuleException;
use App\Models\Source;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

/**
 * Mengubah file upload menjadi baris mentah yang seragam. Dua bentuk yang diterima:
 * tabel seperti contoh soal (satu baris satu data), dan file bilateral dari Trade Map.
 */
class UploadParser
{
    public const MAX_ROWS = 5000;

    private const COLUMNS = [
        'reporter' => ['reporter', 'negara reporter'],
        'partner' => ['partner', 'negara mitra', 'mitra'],
        'hs_code' => ['hs code', 'hscode', 'kode hs', 'hs'],
        'year' => ['tahun', 'year'],
        'flow' => ['jenis', 'flow'],
        'value' => ['nilai usd', 'nilai', 'value usd', 'value'],
        'source' => ['sumber', 'source'],
    ];

    public function __construct(private readonly TradeMapFileReader $tradeMap) {}

    /**
     * @return list<array{row_no: int, reporter: mixed, partner: mixed, hs_code: mixed, year: mixed, flow: mixed, value: mixed, source: mixed}>
     */
    public function parse(string $path, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $sheet = $extension === 'csv' ? $this->readCsv($path) : $this->readExcel($path, $extension);

        if ($sheet === []) {
            throw new TradeRuleException('File kosong.');
        }

        $rows = $this->tradeMap->matches($sheet[0]) ? $this->fromTradeMap($sheet, $originalName) : $this->fromTable($sheet);

        if ($rows === []) {
            throw new TradeRuleException('File tidak berisi baris data.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new TradeRuleException('File berisi lebih dari '.number_format(self::MAX_ROWS, 0, ',', '.').' data. Pecah menjadi beberapa file.');
        }

        return $rows;
    }

    private function fromTable(array $sheet): array
    {
        $header = array_map(fn ($cell) => trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $cell))), $sheet[0]);
        $positions = [];
        foreach (self::COLUMNS as $column => $names) {
            $position = array_key_first(array_intersect($header, $names));
            if ($position === null) {
                $missing[] = $names[0];
            }
            $positions[$column] = $position;
        }
        if (isset($missing)) {
            throw new TradeRuleException('Kolom tidak ditemukan: '.implode(', ', $missing).'. Pakai template yang tersedia.');
        }

        $rows = [];
        foreach (array_slice($sheet, 1, preserve_keys: true) as $index => $cells) {
            if (array_filter($cells, fn ($cell) => trim((string) $cell) !== '') === []) {
                continue;
            }
            $rows[] = ['row_no' => $index + 1, ...array_map(fn ($position) => $cells[$position] ?? null, $positions)];
        }

        return $rows;
    }

    private function fromTradeMap(array $sheet, string $originalName): array
    {
        $file = $this->tradeMap->fromSheet($sheet, $originalName);
        $source = Source::where('code', config('trade.dataset.source_code'))->value('name');

        $rows = [];
        foreach ($file['rows'] as $row) {
            if (array_filter($row['values']) === []) {
                continue;
            }
            foreach ($row['values'] as $year => $thousands) {
                $rows[] = [
                    'row_no' => $row['row_no'], 'reporter' => 'Indonesia', 'partner' => $file['partner'], 'hs_code' => $row['hs_code'],
                    'year' => $year, 'flow' => $file['flow']->value,
                    'value' => $thousands === null ? null : bcmul((string) $thousands, config('trade.dataset.unit_multiplier'), 2),
                    'source' => $source,
                ];
            }
        }

        return $rows;
    }

    /** Dibaca sebagai teks apa adanya, supaya "0101" dan "850.000" tidak diubah menjadi angka. */
    private function readCsv(string $path): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($path));
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($candidate) => substr_count($firstLine, $candidate))->first();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $sheet = [];
        while (($cells = fgetcsv($handle, separator: $delimiter, escape: '')) !== false && count($sheet) <= self::MAX_ROWS + 1) {
            $sheet[] = $cells;
        }
        fclose($handle);

        return $sheet;
    }

    private function readExcel(string $path, string $extension): array
    {
        if ($extension === 'xlsx' && ! extension_loaded('zip')) {
            throw new TradeRuleException('Server belum bisa membaca .xlsx karena ekstensi PHP zip belum aktif. Simpan sebagai .xls atau .csv.');
        }

        try {
            $reader = IOFactory::createReader($extension === 'xlsx' ? IOFactory::READER_XLSX : IOFactory::READER_XLS);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class implements IReadFilter
            {
                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= UploadParser::MAX_ROWS + 2 && strlen($columnAddress) === 1;
                }
            });
            $book = $reader->load($path);
            $sheet = $book->getActiveSheet()->toArray(null, false, false, false);
            $book->disconnectWorksheets();

            return $sheet;
        } catch (Throwable $e) {
            report($e);

            throw new TradeRuleException('File tidak bisa dibaca. Pastikan isinya benar-benar file Excel dan tidak rusak.');
        }
    }
}
