<?php

namespace App\Enums;

enum TradeFlow: string
{
    case Export = 'export';
    case Import = 'import';

    public function label(): string
    {
        return $this === self::Export ? 'Ekspor' : 'Impor';
    }
}
