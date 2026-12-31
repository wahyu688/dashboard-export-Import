<?php

namespace App\Models;

use App\Support\LocalName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['iso3', 'name'])]
class Country extends Model
{
    /** Nama untuk ditampilkan. Kolom name tidak diubah karena dipakai file upload dan API. */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => LocalName::country($this->iso3, $this->name));
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(CountryAlias::class);
    }
}
