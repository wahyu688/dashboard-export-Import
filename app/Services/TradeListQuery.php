<?php

namespace App\Services;

use App\Enums\VersionStatus;
use App\Models\Product;
use App\Models\TradeRecord;
use App\Support\LocalName;
use Illuminate\Database\Eloquent\Builder;

/** Pencarian, filter, dan urutan untuk daftar data. */
class TradeListQuery
{
    /** @param array<string, mixed> $filters */
    public function build(array $filters, bool $includeUnpublished): Builder
    {
        $query = TradeRecord::query()
            ->with(['reporter', 'partner', 'product', 'source', 'publishedVersion'])
            ->when(isset($filters['reporter']), fn ($q) => $q->where('reporter_id', $filters['reporter']))
            ->when(isset($filters['partner']), fn ($q) => $q->where('partner_id', $filters['partner']))
            ->when(isset($filters['year']), fn ($q) => $q->where('year', $filters['year']))
            ->when(isset($filters['flow']), fn ($q) => $q->where('flow', $filters['flow']))
            ->when(isset($filters['source']), fn ($q) => $q->where('trade_records.source_id', $filters['source']))
            ->when(isset($filters['hs_code']), fn ($q) => $q->whereIn('product_id', Product::where('hs_code', 'like', "{$filters['hs_code']}%")->pluck('id')))
            ->when(isset($filters['q']), fn ($q) => $q->whereIn('product_id', $this->productIds($filters['q'])));

        if ($includeUnpublished) {
            $query->with('latestVersion')
                ->when(($filters['status'] ?? null) === 'terbit', fn ($q) => $q->whereNotNull('published_version_id'))
                ->when(($filters['status'] ?? null) === 'pending', fn ($q) => $q->whereIn('trade_records.id', fn ($sub) => $sub
                    ->select('pending_record_id')->from('trade_record_versions')->where('status', VersionStatus::Pending->value)))
                ->when(($filters['status'] ?? null) === 'ditolak', fn ($q) => $q->whereIn('trade_records.id', fn ($sub) => $sub
                    ->select('v.trade_record_id')->from('trade_record_versions as v')->where('v.status', VersionStatus::Rejected->value)
                    ->whereNotExists(fn ($later) => $later->from('trade_record_versions as l')
                        ->whereColumn('l.trade_record_id', 'v.trade_record_id')->whereColumn('l.version_no', '>', 'v.version_no'))));
        } else {
            $query->whereNotNull('published_version_id');
        }

        return match ($filters['sort'] ?? 'terbaru') {
            'tahun_desc' => $query->orderByDesc('year')->orderBy('trade_records.id'),
            'tahun_asc' => $query->orderBy('year')->orderBy('trade_records.id'),
            // leftJoin supaya trade_records dibaca lebih dulu. Dengan join biasa, MariaDB mulai dari products dan jauh lebih lambat.
            'hs' => $query->leftJoin('products', 'products.id', '=', 'trade_records.product_id')
                ->select('trade_records.*')->orderBy('products.hs_code')->orderBy('trade_records.id'),
            'nilai_desc', 'nilai_asc' => $query->leftJoin('trade_record_versions as pv', 'pv.id', '=', 'trade_records.published_version_id')
                ->select('trade_records.*')->orderBy('pv.value_usd', $filters['sort'] === 'nilai_desc' ? 'desc' : 'asc')->orderBy('trade_records.id'),
            'terlama' => $query->orderBy('trade_records.id'),
            default => $query->orderByDesc('trade_records.id'),
        };
    }

    /**
     * Produk dicari dulu di tabel kecil (sekitar 1.200 baris), supaya LIKE tidak memindai
     * tabel perdagangan yang jauh lebih besar.
     *
     * @return list<int>
     */
    private function productIds(string $term): array
    {
        $like = addcslashes($term, '%_\\');

        return Product::where('hs_code', 'like', "{$like}%")->orWhere('name', 'like', "%{$like}%")
            ->orWhereIn('hs_code', LocalName::hsCodesContaining($term))->pluck('id')->all();
    }
}
