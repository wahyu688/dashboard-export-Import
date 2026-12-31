# Sistem Data Perdagangan

Prototipe sistem informasi untuk mengelola data perdagangan internasional dari berbagai sumber, dengan verifikasi sebelum publikasi dan riwayat perubahan yang bisa ditelusuri.

Dibuat dengan Laravel 13 dan MariaDB untuk technical test magang Fullstack Developer 2027.

**Status:** sudah ada database, query SQL, login dengan tiga peran, daftar dan riwayat data, input manual, revisi, upload file, verifikasi, REST API, dashboard, dan Tanya data (fitur AI). Tanya data membutuhkan `GEMINI_API_KEY` dan sudah diuji dengan Gemini sungguhan (31 Desember 2026).

## Menjalankan

Kebutuhan: Node.js 22+; PHP 8.3+ dengan ekstensi `pdo_mysql`, `bcmath`, `mbstring`, `gd`, dan `zip`; Composer; MariaDB 10.11. Di XAMPP, `gd` dan `zip` perlu diaktifkan dulu di `php.ini`.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database `perdagangan` (dan `perdagangan_test` untuk tes) dengan collation `utf8mb4_unicode_ci`, lalu:

```bash
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Buka http://localhost:8000.

`migrate --seed` membuat tabel, data referensi, empat akun demo, dan delapan baris contoh dari soal. Di mode lokal (`APP_ENV=local`), halaman login punya tombol untuk masuk langsung sebagai Operator, Verifikator, atau Viewer; di server online tombol ini mati, jadi pastikan `APP_ENV=production` di sana. Untuk masuk dengan cara biasa, email akun ada di `database/seeders/UserSeeder.php`, password-nya diatur lewat `SEED_USER_PASSWORD` di `.env`.

### Memuat dataset (opsional)

Dataset dari Google Drive tidak disertakan di repositori. Ekstrak dulu, lalu:

```bash
php artisan trade:import-dataset "path/ke/Dataset"                  # 25 mitra utama, sekitar 148 ribu data
php artisan trade:import-dataset "path/ke/Dataset" --partners=all   # semua negara, sekitar 333 ribu data
php artisan trade:import-dataset "path/ke/Dataset" --partners=TTO   # contoh file duplikat (Trinidad)
```

Aman dijalankan berulang: file yang sudah pernah dimuat akan dilewati.

## Peran dan akses

| | Operator | Verifikator | Viewer |
|---|---|---|---|
| Melihat data terbit | ya | ya | ya |
| Melihat usulan dan riwayat | ya | ya | tidak |
| Menambah data, merevisi, upload | ya | tidak | tidak |
| Menyetujui dan menolak | tidak | ya | tidak |

Aturannya didefinisikan sekali sebagai Gate di `app/Providers/AppServiceProvider.php`. Route memakainya lewat middleware `can:` (backend), dan tampilan memakainya lewat `@can` untuk menyembunyikan menu (frontend). Alamat yang dibuka langsung tetap ditolak dengan 403.

## Upload file

CSV, XLS, atau XLSX; paling besar 5 MB dan 5.000 data. Dua bentuk yang diterima:

1. Tabel seperti di soal: Reporter, Partner, HS Code, Tahun, Jenis, Nilai (USD), Sumber. Template ada di halaman upload.
2. File bilateral Trade Map, dengan nama seperti `Spain_export_clean.xls`.

Setiap baris diberi hasil sebelum disimpan: data baru, revisi, duplikat, konflik, atau tidak valid. Hanya data baru dan revisi yang dikirim. `850.000` dan `850,000` sama-sama dibaca 850 ribu, karena nilai USD paling banyak punya dua angka desimal.

## Verifikasi

Verifikator membuka antrean di `/verifikasi`, dari usulan yang paling lama. Setiap usulan menampilkan nilai yang berlaku, nilai yang diusulkan, besar perubahannya, dan nilai terbit dari tahun atau sumber lain sebagai pembanding.

- Data yang disetujui langsung terbit. Penolakan wajib disertai alasan, yang bisa dibaca operator di halaman riwayat.
- Keputusan bisa diberikan sekaligus untuk baris yang dicentang, paling banyak 100, yaitu yang tampil di satu halaman.
- Setiap baris diputuskan sendiri. Baris yang sudah lebih dulu diperiksa verifikator lain dilewati dan dilaporkan, tanpa membatalkan yang lain.
- Pengaju tidak bisa memeriksa datanya sendiri, termasuk bila perannya kemudian berubah menjadi verifikator.

## Dashboard

Halaman awal untuk semua peran. Isinya ekspor, impor, dan neraca; tren per tahun; lima mitra dan lima produk terbesar; perbandingan antar sumber; dan jumlah data per status verifikasi. Bisa disaring menurut tahun, produk, dan sumber. Nama produk dan negara yang sering muncul ditulis dalam bahasa Indonesia di semua halaman, diambil dari `lang/id/products.php` dan `lang/id/countries.php`.

- Semua angka dihitung dari nilai yang sudah terbit, langsung dari database setiap kali halaman dibuka. Tidak ada cache, jadi data yang baru disetujui langsung terhitung. Dengan 333 ribu data dari semua negara, halamannya terbuka dalam sekitar 2 detik di laptop pengembangan.
- Ekspor atau impor yang tidak punya data ditulis "Tidak ada data", bukan nol, dan neracanya tidak dihitung.
- Sumber hanya dibandingkan dengan sumber dalam kelompok data yang sama (`sources.data_group`). Contoh data dari soal tidak dibandingkan dengan dataset asli karena angkanya memang bukan data yang sama.
- Sumber yang berisi angka dari soal ditandai "data contoh" di pilihan sumber, di atas ringkasan, dan di panel perbandingan. Di file upload, nama sumbernya tetap `Trade Map` dan `UN Comtrade`.
- Selisih antar sumber di atas 10% diberi peringatan. Batasnya di `config/trade.php`.

Perhitungannya ada di `app/Services/DashboardQuery.php`.

## Tanya data

Halaman **Tanya data** menjawab pertanyaan seperti "Berapa nilai ekspor Indonesia ke Jepang pada 2024?". Gemini hanya membaca maksud pertanyaan; angkanya dihitung aplikasi dari data terbit, dan pertanyaan tanpa data pendukung ditolak dengan alasannya.

Untuk mengaktifkan, isi `GEMINI_API_KEY` di `.env`. Tanpa key, bagian lain aplikasi tetap berjalan. Cara kerja dan cara memverifikasi jawabannya ada di [docs/TANYA-DATA.md](docs/TANYA-DATA.md).

## REST API

```bash
curl "http://localhost:8000/api/v1/trades?partner=CHN&year=2024&hs_code=1511"
```

Hanya untuk membaca data yang sudah terbit, dengan filter reporter, partner, tahun, kode HS, jenis, dan sumber. Penjelasan lengkapnya di [docs/API.md](docs/API.md).

## Query SQL

Ada di `database/sql` dan bisa dijalankan lewat phpMyAdmin atau `mysql perdagangan < database/sql/01_potensi_duplikat.sql`.

| File | Isi |
|---|---|
| `01_potensi_duplikat.sql` | Data yang berpotensi duplikat |
| `02_beda_antar_sumber.sql` | Nilai yang berbeda antar-sumber |
| `03_pertumbuhan_ekspor.sql` | Tiga produk dengan pertumbuhan ekspor tertinggi 2024 |
| `04_neraca_per_mitra.sql` | Neraca perdagangan per negara mitra |
| `05_riwayat_perubahan.sql` | Riwayat perubahan nilai satu data |

Query 3 dan 4 memakai dataset (`TRADEMAP_DS`). Tanpa dataset, ganti kode sumbernya menjadi `TRADEMAP`; di query 3 isi juga `@min_basis_usd` dengan 0.

## Tes

```bash
php artisan test
```

## Dokumentasi

- [REST API](docs/API.md): parameter, contoh permintaan dan jawaban, kode kesalahan
- [Rancangan database](docs/DATABASE.md): ERD, alasan desain, aturan integritas, catatan dataset
- [Tanya data](docs/TANYA-DATA.md): cara kerja, verifikasi jawaban, batasan
- [Catatan penggunaan AI](docs/CATATAN-AI.md)
