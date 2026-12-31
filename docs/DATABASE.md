# Rancangan Database

## ERD

```mermaid
erDiagram
    countries ||--o{ country_aliases : "punya ejaan lain"
    countries ||--o{ trade_records : "reporter"
    countries ||--o{ trade_records : "partner"
    products  ||--o{ trade_records : ""
    sources   ||--o{ trade_records : ""
    trade_records ||--|{ trade_record_versions : "riwayat nilai"
    trade_records |o--o| trade_record_versions : "versi yang berlaku"
    trade_record_versions |o--o{ trade_record_versions : "merevisi"
    users ||--o{ trade_record_versions : "mengajukan / memeriksa"
    users ||--o{ import_batches : "mengunggah"
    sources ||--o{ import_batches : ""
    import_batches ||--|{ import_rows : ""
    import_batches |o--o{ trade_record_versions : "asal data"
    trade_record_versions |o--o{ import_rows : "hasil baris"
    users ||--o{ activity_logs : ""
    users ||--o{ ai_questions : "bertanya"

    countries { bigint id PK
        char iso3 UK "boleh kosong"
        string name UK }
    country_aliases { bigint id PK
        bigint country_id FK
        string alias UK }
    products { bigint id PK
        string hs_code UK "teks, bukan angka"
        string name }
    sources { bigint id PK
        string code UK
        string name UK
        string data_group
        boolean is_default }
    trade_records { bigint id PK
        bigint reporter_id FK
        bigint partner_id FK
        bigint product_id FK
        smallint year
        enum flow "export, import"
        bigint source_id FK
        bigint published_version_id FK "kosong = belum terbit" }
    trade_record_versions { bigint id PK
        bigint trade_record_id FK
        int version_no
        decimal value_usd
        enum status "pending, approved, rejected"
        bigint base_version_id FK
        bigint import_batch_id FK
        bigint submitted_by FK
        timestamp submitted_at
        bigint reviewed_by FK
        timestamp reviewed_at
        string rejection_reason
        bigint pending_record_id UK "kolom turunan" }
    import_batches { bigint id PK
        bigint user_id FK
        bigint source_id FK
        string filename
        char file_hash
        timestamp committed_at "kosong selama pratinjau"
        char committed_hash UK "diisi saat dikirim" }
    import_rows { bigint id PK
        bigint import_batch_id FK
        int row_no
        enum result "new, revision, duplicate, conflict, invalid"
        string message
        bigint trade_record_version_id FK }
    users { bigint id PK
        string email UK
        enum role "operator, verifikator, viewer" }
    ai_questions { bigint id PK
        bigint user_id FK
        string question
        string model
        json form "isian mentah AI"
        json query "pilihan yang lolos pemeriksaan"
        string reason "alasan bila ditolak" }
    activity_logs { bigint id PK
        bigint user_id FK
        string action
        string subject_type
        bigint subject_id
        json properties }
```

## Ide utamanya: identitas dipisah dari nilai

`trade_records` hanya menyimpan **identitas** data (siapa, dengan siapa, produk apa, tahun berapa, arah mana, dari sumber mana). **Nilainya** ada di `trade_record_versions`. Karena itu tiga kasus di soal bisa dibedakan dengan jelas:

| Kasus | Identitas | Nilai | Yang terjadi | Contoh |
|---|---|---|---|---|
| Duplikat | sama | sama | dicatat di `import_rows`, tidak jadi data baru | ID 2 |
| Sumber berbeda | sumbernya lain | bebas | record baru yang berdiri sendiri | ID 3 |
| Revisi | sama | beda | versi baru berstatus pending; nilai lama tetap berlaku | ID 8 |

## Primary key dan foreign key

- **Primary key** memakai angka auto-increment. Identitas data terdiri dari enam kolom; kalau dijadikan primary key, keenamnya harus disalin ke setiap tabel anak. Keunikannya tetap dijaga lewat `UNIQUE uq_trade_business_key`.
- **Foreign key** memakai `RESTRICT`, jadi negara, produk, atau pengguna yang sudah punya data tidak bisa terhapus dan merusak riwayat.
- **`published_version_id`** menunjuk versi yang sedang berlaku. FK-nya gabungan (`published_version_id`, `id`), sehingga sebuah record tidak mungkin menunjuk versi milik record lain.
- **Sumber baru** cukup ditambah sebagai satu baris di `sources`, tanpa mengubah tabel perdagangan.

## Aturan integritas yang dijaga database

| Aturan | Penjaganya |
|---|---|
| Satu identitas hanya boleh ada satu | `uq_trade_business_key` |
| File yang sama tidak bisa dikirim dua kali | unik di `committed_hash`, dan `ck_batch_committed` |
| Maksimal satu usulan pending per data | unik di kolom turunan `pending_record_id` |
| Pemeriksa bukan pengaju | `ck_version_not_self_reviewed` |
| Penolakan wajib punya alasan | `ck_version_reject_reason` |
| Nilai tidak negatif | `ck_version_value` |
| Data yang sudah diputuskan pasti ada pemeriksanya | `ck_version_reviewed` |

Yang dijaga aplikasi, bukan database: hanya verifikator yang boleh memutuskan, isi versi lama tidak boleh diubah atau dihapus, dan versi yang dipublikasikan harus berstatus approved. Orang yang punya akses langsung ke database masih bisa melewati aturan ini.

`pending_record_id` berisi id record selama statusnya pending dan `NULL` setelah diputuskan. Unique index mengabaikan `NULL`, jadi riwayat boleh banyak tetapi yang pending hanya satu. Cara ini dipakai karena MariaDB tidak punya partial unique index.

## Penanganan data

- **Upload dua langkah:** file diperiksa dulu dan hasil per barisnya ditampilkan (`committed_at` masih kosong). Setelah operator menekan kirim, setiap baris diperiksa ulang karena data bisa berubah di antaranya, lalu masuk sebagai pending.
- **Tidak lengkap:** ditandai `invalid` beserta alasannya di `import_rows` dan tidak masuk ke data perdagangan. Sel kosong tidak pernah dianggap nol.
- **Duplikat:** ditandai `duplicate` dan menunjuk ke versi yang sudah ada.
- **Lebih dari satu versi:** agregasi hanya membaca view `published_trades`, yang isinya satu baris per data, yaitu versi terakhir yang disetujui.
- **Lebih dari satu sumber:** setiap agregasi memilih satu `source_id`. Menjumlahkan dua sumber berarti menghitung perdagangan yang sama dua kali.

## Dataset Google Drive

386 file Trade Map, satu file per negara mitra dan arah, tahun 2021-2024. Yang perlu diketahui:

1. **Judul kolomnya berulang.** Setiap file punya 12 kolom nilai, dan "Value in 2021" sampai "Value in 2024" muncul tiga kali. Hanya kolom C-F (Indonesia dengan mitra) yang dipakai. G-J adalah perdagangan mitra dengan dunia, K-N perdagangan Indonesia dengan dunia.
2. **Satuannya ribuan USD**, dikalikan 1.000 saat impor.
3. **Pembuktiannya:** kalau C-F dari semua negara dijumlahkan, hasilnya 99,7-99,9% dari kolom K-N di setiap tahun, untuk ekspor maupun impor.
4. **Ejaan negara tidak seragam** (`Hongkong` dan `Hong_Kong__China`, `Bostwana`, `Solomond Island`), jadi dipetakan lewat `country_aliases`.
5. **Trinidad punya dua file impor** dengan isi sama tetapi byte berbeda. Pemeriksaan hash file tidak menangkapnya; pemeriksaan per baris menangkapnya (76 duplikat).
6. Produk yang nilainya 0 di keempat tahun untuk suatu mitra tidak dimuat.

Angka contoh di soal adalah dummy, padahal identitasnya sama dengan sebagian data asli. Keduanya disimpan sebagai sumber terpisah: `TRADEMAP` untuk contoh soal dan `TRADEMAP_DS` untuk dataset.
