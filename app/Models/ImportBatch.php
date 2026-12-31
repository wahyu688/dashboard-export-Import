<?php

namespace App\Models;

use App\Enums\SubmissionResult;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id', 'source_id', 'filename', 'file_hash', 'total_rows', 'new_rows',
    'revision_rows', 'duplicate_rows', 'conflict_rows', 'invalid_rows', 'committed_at', 'committed_hash',
])]
class ImportBatch extends Model
{
    protected function casts(): array
    {
        return ['committed_at' => 'datetime'];
    }

    public function isPreview(): bool
    {
        return $this->committed_at === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Hitung ulang ringkasan dari baris-barisnya. */
    public function refreshCounts(): void
    {
        $counts = $this->rows()->toBase()->selectRaw('result, COUNT(*) AS total')->groupBy('result')->pluck('total', 'result');

        $this->update([
            'total_rows' => $counts->sum(),
            ...collect(SubmissionResult::cases())
                ->mapWithKeys(fn ($result) => ["{$result->value}_rows" => $counts[$result->value] ?? 0])->all(),
        ]);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
