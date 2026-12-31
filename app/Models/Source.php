<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'data_group', 'is_default'])]
class Source extends Model
{
    /** Kelompok data untuk angka contoh dari soal, yang bukan nilai perdagangan sebenarnya. */
    public const SAMPLE_GROUP = 'contoh';

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function isSample(): bool
    {
        return $this->data_group === self::SAMPLE_GROUP;
    }

    /** Nama untuk ditampilkan. Kolom name tidak diubah karena dipakai mencocokkan sumber di file upload. */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->name.($this->isSample() ? ' (data contoh)' : ''));
    }
}
