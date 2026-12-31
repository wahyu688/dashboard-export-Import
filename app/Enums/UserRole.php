<?php

namespace App\Enums;

enum UserRole: string
{
    case Operator = 'operator';
    case Verifikator = 'verifikator';
    case Viewer = 'viewer';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
