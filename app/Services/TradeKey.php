<?php

namespace App\Services;

use App\Enums\TradeFlow;

/** Identitas satu data perdagangan. Nilai sengaja tidak termasuk di dalamnya. */
final readonly class TradeKey
{
    public function __construct(
        public int $reporterId,
        public int $partnerId,
        public int $productId,
        public int $year,
        public TradeFlow $flow,
        public int $sourceId,
    ) {}

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'reporter_id' => $this->reporterId,
            'partner_id' => $this->partnerId,
            'product_id' => $this->productId,
            'year' => $this->year,
            'flow' => $this->flow->value,
            'source_id' => $this->sourceId,
        ];
    }
}
