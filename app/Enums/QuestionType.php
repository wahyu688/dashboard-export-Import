<?php

namespace App\Enums;

/** Jenis pencarian yang boleh dipilih AI. Di luar ini, pertanyaannya tidak dijawab. */
enum QuestionType: string
{
    case Value = 'value';
    case Trend = 'trend';
    case Ranking = 'ranking';
    case Growth = 'growth';
    case SourceGap = 'source_gap';

    public function label(): string
    {
        return match ($this) {
            self::Value => 'Nilai pada satu tahun',
            self::Trend => 'Perkembangan per tahun',
            self::Ranking => 'Peringkat',
            self::Growth => 'Peringkat pertumbuhan',
            self::SourceGap => 'Beda nilai antar sumber',
        };
    }
}
