# Tanya Data

Pengguna menulis pertanyaan dengan kalimat biasa, aplikasi menjawab dari data yang sudah terbit.

```
kalimat -> Gemini mengisi formulir -> aplikasi memeriksa isian -> query database -> jawaban
```

Gemini hanya memilih jenis pencarian, negara, kode HS, dan tahun. Gemini tidak menerima angka dari database, tidak menulis SQL, dan teksnya tidak pernah ditampilkan. Kalimat jawaban, angka, dan alasan penolakan semuanya disusun aplikasi.

## Pertanyaan yang bisa dijawab

| Jenis | Contoh |
|---|---|
| Nilai pada satu tahun | Berapa nilai ekspor Indonesia ke Jepang pada 2024? |
| Perkembangan per tahun | Gimana perkembangan ekspor CPO ke India? |
| Peringkat | Mitra impor terbesar 2024 |
| Peringkat pertumbuhan | Produk apa yang pertumbuhan ekspornya tertinggi? |
| Beda nilai antar sumber | Apakah terdapat perbedaan nilai antar sumber? |

## Pertanyaan tanpa data pendukung

Ada tiga hasil yang dibedakan:

- **Di luar kemampuan data.** Prediksi, penyebab, volume, harga, topik lain, atau perdagangan antara dua negara lain. Ditolak dengan alasannya.
- **Bisa dicari, tetapi datanya tidak ada.** Misalnya tahun 2015. Jawabannya "tidak ada data terbit", bukan nol.
- **Tidak terbaca dengan pasti.** Isian AI bertentangan dengan kalimatnya. Pengguna diminta menulis ulang.

## Memastikan jawaban tidak bertentangan dengan database

1. **Angka tidak lewat AI.** Semua angka dihitung `AnswerQuery` dari versi terakhir yang disetujui, satu sumber, sama dengan dashboard.
2. **Isian AI dicocokkan dengan kalimat asli tanpa AI** (`QuestionReader::check`):
   - negara yang tertulis harus sama dengan yang diisi, dua arah;
   - tahun yang tertulis harus dipakai;
   - "impor" tidak boleh menjadi ekspor, dan sebaliknya;
   - kode HS harus ada di daftar produk, dan sebutan produknya ada di kalimat.

   Bila ada yang tidak cocok, pertanyaan tidak dijawab.
3. **Pilihan yang dipakai selalu ditampilkan** di bawah jawaban, dengan jumlah data dan tautan ke daftar datanya. Ini penting untuk produk: nama produk ke kode HS adalah tebakan AI yang tidak bisa dipastikan aplikasi, jadi nama HS resminya ditampilkan supaya bisa dinilai pembaca.
4. **Tes otomatis** (`tests/Feature/AskTest.php`) membandingkan jawaban dengan SQL terpisah dan mencoba isian AI yang salah.
5. **Uji dengan AI sungguhan**: `php artisan tanya:uji` mengirim 18 pertanyaan tetap dan mencocokkan pilihannya. Jalankan setelah mengganti model atau petunjuk. Lamanya satu sampai dua menit. Hasil 31 Desember 2026 dengan `gemini-3.5-flash-lite`: 18 dari 18 sesuai.
6. **Riwayat** di tabel `ai_questions` menyimpan pertanyaan, isian mentah AI, dan hasil pemeriksaannya. Angka jawaban tidak disimpan, melainkan dihitung ulang setiap dibuka.

## Mengaktifkan

1. Buat key di [Google AI Studio](https://aistudio.google.com/apikey).
2. Isi `GEMINI_API_KEY` di `.env`. Jangan di `.env.example`, karena file itu ikut ke Git.
3. Jalankan `php artisan config:clear`.

Modelnya `gemini-3.5-flash-lite` dan bisa diganti lewat `GEMINI_MODEL`. Pada jalur gratis, Google memakai isi pertanyaan untuk mengembangkan produknya, jadi halaman mengingatkan pengguna agar tidak menulis data rahasia. Tiap pengguna dibatasi 10 pertanyaan per menit.

## Batasan

- Satu negara dan satu produk per pertanyaan.
- Produk dicari dengan satu kode HS empat digit, bukan kelompok seperti "tekstil".
- Percakapan lanjutan belum ada; tiap pertanyaan berdiri sendiri.
