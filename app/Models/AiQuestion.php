<?php

namespace App\Models;

use App\Enums\UnansweredReason;
use App\Services\Ask\TradeQuestion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'question', 'model', 'form', 'query', 'reason'])]
class AiQuestion extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['form' => 'array', 'query' => 'array', 'reason' => UnansweredReason::class];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tradeQuestion(): ?TradeQuestion
    {
        return $this->query ? TradeQuestion::fromArray($this->query) : null;
    }
}
