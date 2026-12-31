<?php

namespace App\Services\Ask;

use App\Enums\QuestionType;

/** Pertanyaan yang sudah lolos pemeriksaan: jenis pencarian dan parameternya, tanpa satu pun angka hasil. */
final readonly class TradeQuestion
{
    public function __construct(
        public QuestionType $type,
        public int $sourceId,
        /** export, import, atau balance. Null hanya untuk beda antar sumber. */
        public ?string $flow = null,
        public ?int $partnerId = null,
        public ?int $productId = null,
        /** Null berarti tahun terbaru yang ada datanya. */
        public ?int $year = null,
        public ?int $compareYear = null,
        /** product atau partner, untuk peringkat. */
        public ?string $by = null,
        public bool $highest = true,
        public int $limit = 5,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [...get_object_vars($this), 'type' => $this->type->value];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(...[...$data, 'type' => QuestionType::from($data['type'])]);
    }
}
