<?php

namespace App\Enums;

/** Alasan pertanyaan tidak dijawab. Kalimatnya dari aplikasi, bukan karangan AI. */
enum UnansweredReason: string
{
    case OtherTopic = 'other_topic';
    case NotIndonesia = 'not_indonesia';
    case Forecast = 'forecast';
    case Cause = 'cause';
    case OtherMeasure = 'other_measure';
    case ProductGroup = 'product_group';
    case Several = 'several';
    case Unclear = 'unclear';

    public function message(): string
    {
        return match ($this) {
            self::OtherTopic => 'Pertanyaan ini di luar data ekspor dan impor yang tersimpan di aplikasi.',
            self::NotIndonesia => 'Data yang tersedia hanya perdagangan Indonesia dengan negara mitranya.',
            self::Forecast => 'Aplikasi ini hanya menyimpan nilai yang sudah tercatat, tidak ada perkiraan ke depan.',
            self::Cause => 'Database hanya mencatat nilai perdagangan, tidak mencatat penyebab naik turunnya.',
            self::OtherMeasure => 'Database hanya mencatat nilai dalam US$. Volume, harga, dan tarif tidak ada.',
            self::ProductGroup => 'Pencarian memakai satu kode HS empat digit. Sebutkan produk yang lebih khusus atau kode HS-nya.',
            self::Several => 'Tanyakan satu negara dan satu produk dalam satu pertanyaan.',
            self::Unclear => 'Pertanyaannya belum terbaca dengan pasti. Sebutkan ekspor atau impor, negara, produk, dan tahunnya.',
        };
    }

    /** Petunjuk untuk AI tentang kapan alasan ini dipakai. */
    public function guidance(): string
    {
        return match ($this) {
            self::OtherTopic => 'bukan tentang nilai ekspor, impor, atau neraca',
            self::NotIndonesia => 'perdagangan antara dua negara yang bukan Indonesia, atau negara lain sebagai pelapor',
            self::Forecast => 'meminta prediksi atau perkiraan',
            self::Cause => 'menanyakan sebab, dampak, pendapat, atau saran',
            self::OtherMeasure => 'menanyakan volume, berat, harga, tarif, kurs, atau ukuran lain selain nilai US$',
            self::ProductGroup => 'produknya kelompok luas yang tidak bisa diwakili satu kode HS empat digit, misalnya "tekstil" atau "hasil pertanian"',
            self::Several => 'menyebut lebih dari satu negara mitra atau lebih dari satu produk',
            self::Unclear => 'maksudnya tidak jelas',
        };
    }
}
