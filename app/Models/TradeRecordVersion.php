<?php

namespace App\Models;

use App\Enums\VersionStatus;
use App\Exceptions\TradeRuleException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'trade_record_id', 'version_no', 'value_usd', 'status', 'base_version_id', 'import_batch_id',
    'change_note', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'rejection_reason',
])]
class TradeRecordVersion extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        // Riwayat hanya bisa dipercaya bila isi versi lama tidak pernah berubah.
        static::updating(function (self $version) {
            if ($version->isDirty(['trade_record_id', 'version_no', 'value_usd', 'submitted_by', 'submitted_at'])) {
                throw new TradeRuleException('Isi versi tidak boleh diubah. Ajukan versi baru.');
            }
        });
        static::deleting(fn () => throw new TradeRuleException('Riwayat versi tidak boleh dihapus.'));
    }

    protected function casts(): array
    {
        return [
            'value_usd' => 'decimal:2',
            'status' => VersionStatus::class,
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where('status', VersionStatus::Pending);
    }

    /** Versi terbit yang hendak digantikan; kosong untuk data baru. */
    public function base(): BelongsTo
    {
        return $this->belongsTo(self::class, 'base_version_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(TradeRecord::class, 'trade_record_id');
    }
}
