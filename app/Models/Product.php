<?php

namespace App\Models;

use App\Support\LocalName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['hs_code', 'name'])]
class Product extends Model
{
    /** Nama pendek untuk ditampilkan. Kolom name tetap nama resmi HS. */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => LocalName::product($this->hs_code, $this->name));
    }

    /** Nama pendek beserta nama resminya, untuk tempat yang harus pasti produknya. */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => $this->label === $this->name ? $this->name : "{$this->label} / {$this->name}");
    }
}
