<?php

namespace App\Models;

use App\Enums\TradeFlow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['reporter_id', 'partner_id', 'product_id', 'year', 'flow', 'source_id'])]
class TradeRecord extends Model
{
    protected function casts(): array
    {
        return ['flow' => TradeFlow::class, 'year' => 'integer'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'reporter_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'partner_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TradeRecordVersion::class)->orderBy('version_no');
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(TradeRecordVersion::class)->ofMany('version_no', 'max');
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(TradeRecordVersion::class, 'published_version_id');
    }
}
