<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['iso3', 'name'])]
class Country extends Model
{
    public function aliases(): HasMany
    {
        return $this->hasMany(CountryAlias::class);
    }
}
