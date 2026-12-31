# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

Bila kebutuhan bertabrakan, pimpinan didahulukan.

- **Pimpinan (utama).** Membuka dashboard untuk cepat memahami ekspor, impor, dan neraca Indonesia. Jarang memakai aplikasi, jadi tidak bisa diandaikan hafal istilah atau letak menu. Masuk dengan peran Viewer dan hanya melihat data terbit.
- **Operator.** Menambah data satu per satu atau lewat file, mengajukan revisi, dan memperbaiki usulan yang ditolak.
- **Verifikator.** Memeriksa antrean usulan, membandingkan nilainya, lalu menyetujui atau menolak dengan alasan.
- **Penilai technical test.** Melihat aplikasi saat wawancara atau membukanya sendiri secara online. Perlu bisa mengenali syarat soal yang sudah terpenuhi, tetapi bukan alasan untuk mengorbankan kebutuhan pimpinan.

## Product Purpose

Prototipe untuk mengelola data perdagangan internasional dari berbagai sumber: data masuk, diperiksa, lalu terbit, dan setiap perubahannya bisa ditelusuri. Dibuat untuk technical test magang Fullstack Developer 2027.

Berhasil bila pimpinan bisa membaca keadaan perdagangan dari dashboard tanpa dijelaskan, dan setiap angka di sana bisa ditelusuri ke sumber dan keputusan verifikasinya.

## Positioning

Angka yang tampil adalah versi terakhir yang sudah disetujui, dari satu sumber yang dipilih. Kiriman ulang, nilai dari sumber lain, dan revisi dibedakan, sehingga tidak ada yang terhitung dua kali.

Tanya data mengikuti aturan yang sama: AI hanya membaca maksud pertanyaan, sedangkan angka dan kalimat jawabannya disusun aplikasi dari database.

## Operating Context

- Alur data: input atau upload, validasi sistem, menunggu verifikasi, lalu disetujui atau ditolak. Data yang ditolak bisa diperbaiki dan diajukan lagi.
- Tampilan harus bekerja di empat situasi:
  - laptop, dengan tabel dan formulir yang padat;
  - proyektor atau share screen saat wawancara, jadi harus terbaca dari jauh;
  - HP, terutama untuk melihat dashboard;
  - online, dibuka penilai tanpa pendampingan.
- File masuk berupa CSV, XLS, atau XLSX, termasuk file bilateral Trade Map.

## Capabilities and Constraints

**Sudah ada:** login tiga peran, dashboard, daftar data dengan pencarian, filter, dan pengurutan, input manual, revisi, upload dengan hasil validasi per baris, verifikasi satuan dan massal, riwayat perubahan, Tanya data, dan REST API baca-saja.

**Aturan yang tidak boleh dilanggar tampilan:**

- Viewer hanya melihat data terbit. Hak akses dibatasi di frontend dan backend.
- Pengaju tidak bisa memeriksa datanya sendiri. Penolakan wajib disertai alasan.
- Nilai lama tetap terbit sampai revisinya disetujui.
- "Tidak ada data" tidak pernah ditulis sebagai nol, dan neracanya tidak dihitung.
- Semua angka di visualisasi berasal dari database, tidak ditulis di source code.
- Sumber hanya dibandingkan dengan sumber dalam kelompok data yang sama.
- Pertanyaan tanpa data pendukung ditolak dengan alasannya.

**Batas teknis:** Laravel 13, Blade, Tailwind 4, dan MariaDB. Dashboard dihitung langsung tanpa cache, sekitar 1,8 detik untuk 333 ribu data di laptop pengembangan. Tanya data membutuhkan `GEMINI_API_KEY`; tanpa key, bagian lain tetap berjalan.

**Istilah:** ekspor, impor, neraca, surplus, mitra, kode HS, sumber, usulan, revisi, terbit. Status verifikasi: Menunggu verifikasi, Disetujui, Ditolak.

**Belum diputuskan:**

- Alamat dan tempat deploy.
- Cara penilai masuk ke versi online. Tombol akun demo hanya tampil di mode lokal, sehingga akun harus diberikan dengan cara lain.

## Brand Commitments

- Nama aplikasi: **Sistem Data Perdagangan**.
- Identitas netral. Nama dan logo Kemenlu tidak dipakai, supaya prototipe tidak terlihat seperti situs resmi.
- Seluruh antarmuka berbahasa Indonesia, dengan format angka Indonesia (`US$235,3 miliar`).

## Evidence on Hand

- Delapan baris contoh dari soal, dibuat oleh `database/seeders/SampleTradeSeeder.php`. Ini data dummy, bukan angka perdagangan sebenarnya.
- Dataset Trade Map 2021-2024 dari Google Drive di `../dataset`, tidak ikut ke Git. Semua negara sudah dimuat: 192 mitra, sekitar 333 ribu data. Dimuat lewat `php artisan trade:import-dataset` dengan `--partners=all`.
- Soal asli di `../Fullstack Developer.pdf`.
- Rancangan tampilan yang dibuat sebelumnya di `../desain`, dengan gambar referensi di `../desain/referensi`.
- Belum ada pengguna nyata, testimoni, atau hasil uji dengan pimpinan. Jangan dikarang.

## Product Principles

1. **Jawaban dulu, rincian kemudian.** Pimpinan harus menangkap keadaan sebelum menemui tabel atau filter.
2. **Setiap angka punya asal.** Tahun, satuan, dan sumbernya terlihat, dan rinciannya bisa dibuka oleh yang berhak.
3. **Jujur soal yang tidak diketahui.** Data kosong, selisih antar sumber, dan pertanyaan yang tidak bisa dijawab dikatakan apa adanya.
4. **Keputusan selalu bisa dilacak.** Siapa, kapan, dan alasannya tidak pernah hilang saat data berubah.
5. **Bisa dipahami tanpa pendamping.** Penilai yang membuka sendiri dan pimpinan yang jarang masuk tidak butuh penjelasan lisan.

## Accessibility & Inclusion

- Standar resmi belum ditetapkan.
- Yang sudah ada dan perlu dipertahankan: tautan "Langsung ke isi", penanda fokus keyboard, dan label untuk pembaca layar.
- Teks dan grafik harus terbaca di proyektor dan di HP.
