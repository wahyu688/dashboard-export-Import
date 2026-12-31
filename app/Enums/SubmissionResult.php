<?php

namespace App\Enums;

enum SubmissionResult: string
{
    /** Identitas data belum ada sama sekali. */
    case New = 'new';
    /** Identitas sama, nilai berbeda: usulan versi baru. */
    case Revision = 'revision';
    /** Identitas dan nilai sama dengan data yang berlaku atau yang sedang menunggu. */
    case Duplicate = 'duplicate';
    /** Bertabrakan dengan usulan lain atau disusun dari versi yang sudah usang. */
    case Conflict = 'conflict';
    /** Tidak lengkap atau tidak valid. */
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Data baru',
            self::Revision => 'Revisi',
            self::Duplicate => 'Duplikat',
            self::Conflict => 'Konflik',
            self::Invalid => 'Tidak valid',
        };
    }

    /** Hanya dua hasil ini yang diteruskan ke verifikator. */
    public function isSubmittable(): bool
    {
        return $this === self::New || $this === self::Revision;
    }
}
