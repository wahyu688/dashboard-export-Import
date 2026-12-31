<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'data_group', 'is_default'])]
class Source extends Model
{
    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
