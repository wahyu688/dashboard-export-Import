<?php

namespace App\Services\Ask;

/** Jawaban siap tampil. Semua angka di dalamnya berasal dari AnswerQuery. */
final readonly class Answer
{
    /**
     * @param  list<string>  $columns
     * @param  list<array{label: string, detail?: string, cells: list<string>}>  $rows
     * @param  array<string, string>  $facts  Pilihan yang dipakai saat menghitung.
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $headline,
        public bool $found = true,
        public array $columns = [],
        public array $rows = [],
        public array $facts = [],
        public array $notes = [],
        public ?int $records = null,
        public ?string $url = null,
    ) {}
}
