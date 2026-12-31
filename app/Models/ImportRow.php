<?php

namespace App\Models;

use App\Enums\SubmissionResult;
use App\Enums\TradeFlow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'import_batch_id', 'row_no', 'raw', 'reporter_id', 'partner_id', 'product_id', 'year',
    'flow', 'source_id', 'value_usd', 'result', 'message', 'trade_record_version_id',
])]
class ImportRow extends Model
{
    public const UPDATED_AT = null;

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

    protected function casts(): array
    {
        return ['raw' => 'array', 'result' => SubmissionResult::class, 'flow' => TradeFlow::class];
    }
}
