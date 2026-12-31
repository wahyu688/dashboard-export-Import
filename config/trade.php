<?php

return [
    'reporter_iso3' => 'IDN',

    // Waktu disimpan dalam UTC dan ditampilkan dalam zona ini.
    'display_timezone' => 'Asia/Jakarta',

    // Selisih antar sumber di atas batas ini diberi peringatan di dashboard.
    'compare_warn_percent' => 10,

    // Password akun demo dari UserSeeder.
    'seed_password' => env('SEED_USER_PASSWORD', 'password'),

    /*
     | Dataset Trade Map memakai satuan ribuan USD, sedangkan database menyimpan USD.
     */
    'dataset' => [
        'source_code' => 'TRADEMAP_DS',
        'unit_multiplier' => '1000',
        'years' => [2021, 2022, 2023, 2024],

        // 25 mitra dengan total ekspor + impor 2024 terbesar di dataset.
        'main_partners' => [
            'CHN', 'USA', 'JPN', 'SGP', 'IND', 'MYS', 'KOR', 'THA', 'VNM', 'AUS', 'PHL', 'TWN', 'BRA',
            'SAU', 'DEU', 'NLD', 'ARE', 'HKG', 'PAK', 'ITA', 'RUS', 'CAN', 'NGA', 'BGD', 'GBR',
        ],
    ],
];
