<?php

namespace App\Http\Resources;

use App\Models\TradeRecord;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hanya memuat nilai yang sudah terbit. Usulan pending dan nama pengguna tidak ikut keluar.
 *
 * @mixin TradeRecord
 */
class PublishedTradeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reporter' => ['iso3' => $this->reporter->iso3, 'name' => $this->reporter->name],
            'partner' => ['iso3' => $this->partner->iso3, 'name' => $this->partner->name],
            'product' => ['hs_code' => $this->product->hs_code, 'name' => $this->product->name],
            'year' => $this->year,
            'flow' => $this->flow->value,
            // Teks, bukan angka: pembaca JSON yang memakai float bisa menggeser nilai yang sangat besar.
            'value_usd' => $this->publishedVersion->value_usd,
            'source' => ['code' => $this->source->code, 'name' => $this->source->name],
            'version' => $this->publishedVersion->version_no,
            'published_at' => $this->publishedVersion->reviewed_at->toIso8601String(),
        ];
    }
}
