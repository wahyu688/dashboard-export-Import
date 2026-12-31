<?php

return [
    'required' => ':Attribute wajib diisi.',
    'email' => ':Attribute harus berupa alamat email.',
    'string' => ':Attribute harus berupa teks.',
    'integer' => ':Attribute harus berupa angka bulat.',
    'between' => ['numeric' => ':Attribute harus antara :min dan :max.'],
    'array' => ':Attribute tidak valid.',
    'distinct' => ':Attribute berisi data ganda.',
    'max' => [
        'array' => 'Paling banyak :max data sekali proses.',
        'string' => ':Attribute paling panjang :max karakter.',
        'file' => ':Attribute paling besar :max KB.',
    ],
    'min' => ['string' => ':Attribute paling pendek :min karakter.'],
    'exists' => ':Attribute tidak ditemukan.',
    'enum' => ':Attribute tidak valid.',
    'file' => ':Attribute harus berupa file.',
    'uploaded' => ':Attribute gagal diunggah. Ukurannya mungkin melebihi batas server.',
    'extensions' => ':Attribute harus berformat: :values.',

    'custom' => [
        'ids' => ['required' => 'Pilih minimal satu data.'],
    ],

    'attributes' => [
        'ids' => 'pilihan data',
        'reason' => 'alasan penolakan',
        'email' => 'email',
        'password' => 'password',
        'reporter_id' => 'negara reporter',
        'partner_id' => 'negara mitra',
        'hs_code' => 'kode HS',
        'year' => 'tahun',
        'flow' => 'jenis',
        'source_id' => 'sumber',
        'value' => 'nilai',
        'note' => 'alasan perubahan',
        'file' => 'file',
    ],
];
