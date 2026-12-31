<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable(['country_id', 'alias'])]
class CountryAlias extends Model
{
    public $timestamps = false;

    /** "Côte_d_Ivoire", "cote d'ivoire", dan "COTE D IVOIRE" menjadi satu bentuk. */
    public static function normalize(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($name))));
    }
}
