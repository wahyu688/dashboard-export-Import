---
name: Sistem Data Perdagangan
description: Lembar neraca perdagangan yang tenang, dengan angka sebagai isi utamanya.
colors:
  ink: "#121826"
  muted: "#586174"
  line: "#e3e6eb"
  control: "#8a94a3"
  page: "#f5f6f8"
  surface: "#ffffff"
  accent: "#1d5fd1"
  accent-dark: "#174ba6"
  accent-soft: "#eaf1fd"
  export: "#1d5fd1"
  import: "#d9660f"
  ok: "#17633f"
  ok-soft: "#e3f2ea"
  wait: "#7a4b00"
  wait-soft: "#fdf0d5"
  bad: "#a3211f"
  bad-soft: "#fbe8e7"
typography:
  display:
    fontFamily: "Figtree Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "3.25rem"
    fontWeight: 700
    lineHeight: "3.5rem"
    letterSpacing: "-0.025em"
  headline:
    fontFamily: "Figtree Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.75rem"
    fontWeight: 700
    lineHeight: 1.25
    letterSpacing: "-0.025em"
  title:
    fontFamily: "Figtree Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "1.125rem"
    fontWeight: 600
    lineHeight: "1.75rem"
  body:
    fontFamily: "Figtree Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.9375rem"
    fontWeight: 400
    lineHeight: 1.5
  label:
    fontFamily: "Figtree Variable, ui-sans-serif, system-ui, sans-serif"
    fontSize: "0.875rem"
    fontWeight: 400
    lineHeight: "1.25rem"
rounded:
  sm: "4px"
  md: "6px"
  lg: "8px"
  xl: "12px"
spacing:
  control-gap: "10px"
  cell: "12px"
  gutter: "16px"
  panel: "24px"
  page: "32px"
components:
  button:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "8px 16px"
  button-hover:
    textColor: "{colors.accent}"
  button-primary:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.surface}"
    rounded: "{rounded.lg}"
    padding: "8px 16px"
  button-primary-hover:
    backgroundColor: "{colors.accent-dark}"
    textColor: "{colors.surface}"
  input:
    backgroundColor: "{colors.surface}"
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  panel:
    backgroundColor: "{colors.surface}"
    rounded: "{rounded.xl}"
    padding: "{spacing.panel}"
  badge-ok:
    backgroundColor: "{colors.ok-soft}"
    textColor: "{colors.ok}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "2px 8px"
  badge-wait:
    backgroundColor: "{colors.wait-soft}"
    textColor: "{colors.wait}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "2px 8px"
  badge-bad:
    backgroundColor: "{colors.bad-soft}"
    textColor: "{colors.bad}"
    typography: "{typography.label}"
    rounded: "{rounded.sm}"
    padding: "2px 8px"
  nav-link:
    textColor: "{colors.ink}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  nav-link-active:
    backgroundColor: "{colors.accent-soft}"
    textColor: "{colors.accent}"
    rounded: "{rounded.lg}"
    padding: "8px 12px"
  segment-active:
    backgroundColor: "{colors.ink}"
    textColor: "{colors.surface}"
    rounded: "{rounded.md}"
---

# Design System: Sistem Data Perdagangan

## Overview

**Creative North Star: "Lembar Neraca"**

Tampilan ini dibaca seperti lembar laporan: ekspor dikurangi impor sama dengan neraca. Angka adalah tulisan terbesar dan paling tebal di halaman. Latar abu muda, panel putih, dan garis tipis hanya bertugas memisahkan satu kelompok angka dari yang lain.

Warna dipakai untuk memberi arti. Biru dan oranye membedakan ekspor dan impor, dan tiga warna lembut menandai status. Selain itu, halaman tetap netral. Tidak ada bayangan, gradasi, atau animasi yang bersaing dengan angkanya.

Tanya data memakai panel, tabel, dan huruf yang sama dengan halaman lain. Jawabannya tampil sebagai hasil hitungan dari data, bukan sebagai obrolan.

**Key Characteristics:**

- Angka besar dan tebal, keterangannya kecil dan abu.
- Panel putih bergaris tipis di atas latar abu muda, tanpa bayangan.
- Satu keluarga huruf untuk semuanya, termasuk angka.
- Biru untuk ekspor dan tindakan, oranye hanya untuk impor.
- Satu tema terang.

## Colors

Hampir seluruhnya netral kebiruan, dengan satu biru yang bekerja dan satu oranye yang hanya muncul di data. Semua warna didefinisikan di `resources/css/app.css`.

### Primary

- **Biru Kerja** (#1d5fd1, `accent`): tombol utama, tautan, menu yang aktif, dan garis fokus. Nilainya sama dengan `export`, warna ekspor di grafik dan keterangannya.
- **Biru Tekan** (#174ba6, `accent-dark`): tombol utama dan tautan saat disorot.
- **Biru Kertas** (#eaf1fd, `accent-soft`): latar neraca, menu aktif, dan pilihan saringan yang aktif.

### Secondary

- **Oranye Impor** (#d9660f, `import`): garis, batang, dan kotak keterangan impor. Tidak dipakai di tempat lain.

### Tertiary

Warna status selalu berpasangan: teks gelap di atas latar lembutnya.

- **Hijau Terbit** (#17633f di atas #e3f2ea, `ok`): disetujui, terbit, dan pesan berhasil.
- **Kuning Tunggu** (#7a4b00 di atas #fdf0d5, `wait`): menunggu verifikasi dan peringatan.
- **Merah Tolak** (#a3211f di atas #fbe8e7, `bad`): ditolak dan tidak valid. Tanpa latar, juga untuk pesan kesalahan isian.

### Neutral

- **Tinta** (#121826, `ink`): teks utama, angka, pilihan tahun yang aktif, dan keterangan grafik saat disorot.
- **Abu Keterangan** (#586174, `muted`): satuan, keterangan, dan kepala tabel.
- **Abu Kendali** (#8a94a3, `control`): garis tepi tombol dan kolom isian.
- **Garis** (#e3e6eb, `line`): tepi panel, pemisah baris, dan garis bantu grafik.
- **Latar** (#f5f6f8, `page`): latar halaman.
- **Kertas** (#ffffff, `surface`): panel, menu, dan kolom isian. Di kode ditulis langsung sebagai `bg-white`.

### Named Rules

**Aturan Oranye Data.** Oranye hanya berarti impor. Oranye tidak pernah menjadi tombol, tautan, peringatan, atau hiasan.

**Aturan Biru Dua Tugas.** Biru boleh berarti tindakan dan ekspor. Di grafik, setiap seri biru harus didampingi tulisan "Ekspor" supaya tidak terbaca sebagai tautan.

**Aturan Warna Berteman Kata.** Warna tidak pernah menjadi satu-satunya penanda. Status selalu tertulis di dalam labelnya, dan seri grafik selalu punya keterangan.

## Typography

**Display Font:** Figtree Variable (dengan ui-sans-serif, system-ui, sans-serif)
**Body Font:** Figtree Variable, keluarga yang sama

Figtree bulat dan mudah dibaca, sehingga angka besar tidak terasa kaku. Perbedaan tingkat dibuat dari ukuran, ketebalan, dan warna abu, bukan dari huruf kedua.

### Hierarchy

- **Display** (700, 3.25rem, 3.5rem, -0.025em): nilai neraca di layar 1536px ke atas. Mengecil menjadi 2.75rem dari 1280px dan 1.875rem di bawahnya. Nilai ekspor dan impor selalu satu tingkat lebih kecil: 2.75rem, 2.25rem, lalu 1.5rem.
- **Headline** (700, 1.75rem, 1.25, -0.025em): judul halaman, satu di setiap halaman.
- **Title** (600, 1.125rem, 1.75rem): judul panel dan bagian.
- **Body** (400, 0.9375rem atau 15px, 1.5): teks, isian, tombol, dan angka di tabel dashboard. Tombol dan label isian memakai ketebalan 500. Kalimat pembuka dibatasi 42rem.
- **Label** (400, 0.875rem, 1.25rem): satuan, keterangan, kepala tabel, label status, dan isi tabel data. Ini ukuran terkecil di aplikasi.

Di layar 1800px ke atas (proyektor dan monitor besar), ukuran dasarnya naik menjadi 120%. Karena semua ukuran memakai rem, huruf, jarak, dan lebar isi membesar bersama.

### Named Rules

**Aturan Angka Sejajar.** Angka di tabel rata kanan, tidak terpotong baris, dan memakai angka selebar sama (`tabular-nums`).

**Aturan Satu Satuan.** Semua angka dalam satu panel memakai satu satuan, yang ditulis di bawah judulnya ("Miliar US$"). Nilai yang terlalu kecil untuk satuan itu ditulis "kurang dari 0,1", bukan pindah satuan. Nilai lengkapnya muncul saat angka disorot, dan di panel neraca juga lewat "Lihat nilai lengkap" supaya bisa dibuka di HP.

**Aturan Kata, Bukan Tanda.** Data yang tidak ada ditulis "Tidak ada data" dengan warna abu, bukan "-" atau nol.

**Aturan Nama Indonesia.** Semua halaman memakai nama produk dan negara dari `lang/id` lewat `->label`. Nama resmi HS tetap tampil di rincian produk. File upload, templatenya, dan API tetap memakai nama asli. Nama yang belum ada memakai nama aslinya.

## Layout

Di layar 1024px ke atas, menu berada di kolom kiri selebar 14.5rem yang tetap terlihat saat halaman digulir. Di bawah itu, menu menjadi satu baris di atas yang bisa digeser. Isi halaman paling lebar 80rem, dengan jarak tepi 32px, atau 16px di HP.

Halaman disusun dari atas ke bawah: judul dan satu kalimat keterangan, pilihan atau tindakan, lalu panel. Jarak antar panel 24px. Isi panel berjarak 24px dari tepinya; panel saringan dan tindakan 16px.

- **Dashboard:** neraca satu baris penuh, lalu dua panel sama lebar, lalu panel 3:2. Pembagian kolom baru berlaku dari 1280px.
- **Halaman periksa dan upload:** dua kolom 3:2 dari 1024px, dengan bahan bacaan di kiri dan tindakan atau petunjuk di kanan.
- **Formulir tambah data:** paling lebar 48rem, dua kolom dari 640px.
- **Tabel data:** digulir ke samping di dalam panelnya sendiri bila tidak muat.
- **Tabel dashboard di HP:** kolom tahun lain disembunyikan, tahun yang dipilih tetap tampil.

## Elevation & Depth

Datar, tanpa satu pun `box-shadow`. Kedalaman dibuat dari dua lapis warna: panel putih di atas latar abu muda, dibatasi garis 1px. Bagian yang terpenting di dalam panel diberi latar Biru Kertas, seperti nilai neraca.

Satu-satunya elemen yang melayang adalah keterangan grafik, yang dibedakan dengan latar Tinta dan teks putih.

### Named Rules

**Aturan Datar.** Panel, tombol, dan menu tidak memakai bayangan, baik saat diam maupun saat disorot.

## Shapes

Sudut mengikuti ukuran bendanya: panel 12px, tombol dan isian 8px, pilihan di dalamnya 6px, dan label status 4px. Tidak ada tombol atau label berbentuk kapsul.

Garis tepi selalu 1px. Garis panel memakai warna `line` yang samar, sedangkan tombol dan isian memakai `control` yang lebih gelap supaya terlihat bisa dipakai. Batang grafik rata di sisi nol dan membulat 4px di ujung nilainya. Titik grafik bulat dengan tepi putih 2px.

Ikon hanya ada di menu layar lebar: garis 1.6 pada bidang 20px, tanpa isian.

## Components

### Buttons

Tenang dan jelas, seperti tombol formulir.

- **Shape:** sudut 8px, tinggi paling kecil 40px, teks 500.
- **Biasa:** putih dengan garis `control`. Saat disorot, garis dan teksnya menjadi biru.
- **Utama:** biru dengan teks putih. Saat disorot menjadi `accent-dark`.
- **Focus:** garis luar 2px `accent` berjarak 2px, sama untuk semua elemen.
- **Disabled:** kepekatan 60%. Tombol yang sedang mengirim dikunci dan teksnya berubah, misalnya "Menyimpan...".
- **Tolak** memakai tombol biasa, tidak merah. Warna merah disimpan untuk hasil dan kesalahan.

### Chips

- **Label status:** teks 14px dengan ketebalan 500, latar lembut, sudut 4px. Lima nada: `ok`, `wait`, `bad`, info (biru), dan polos (abu).
- **Pilihan sebaris:** tahun dan ekspor/impor berada dalam satu bingkai 8px. Pilihan aktif berlatar Tinta dengan teks putih 600. Tingginya 44px di HP.
- **Saringan hasil upload:** tombol biasa. Yang aktif bergaris biru dengan latar Biru Kertas.

### Cards / Containers

- **Panel:** putih, garis 1px `line`, sudut 12px, tanpa bayangan. Panel tidak ditaruh di dalam panel; pemisah di dalamnya cukup garis.
- **Keadaan kosong:** panel dengan dua kalimat di tengah: apa yang tidak ada, lalu apa yang bisa dicoba.

### Inputs / Fields

- **Style:** putih, garis `control`, sudut 8px, tinggi paling kecil 40px.
- **Label:** di atas isian, ketebalan 500. Petunjuk di bawahnya berwarna abu 14px.
- **Error:** garis menjadi merah dan pesannya tertulis di bawah isian. Keduanya terhubung untuk pembaca layar.
- **Pilihan di dashboard:** tahun, produk, dan sumber langsung berlaku begitu dipilih, tanpa tombol. Produk dicari dengan mengetik nama atau kode HS.
- **Placeholder:** #6b7583, hanya untuk contoh dan bukan pengganti label. Isian tanpa label yang terlihat tetap punya label untuk pembaca layar.

### Navigation

- **Layar lebar:** ikon dan teks, tinggi 44px. Yang aktif berlatar Biru Kertas dengan teks biru; yang lain berlatar abu saat disorot.
- **HP:** teks saja, dalam baris yang bisa digeser.
- **Jumlah menunggu:** label kuning di menu Verifikasi, hanya bila ada antrean.

### Tables

- **Tabel data** (`.table`): 14px, jarak sel 12px, garis antar baris. Keterangan tambahan ditulis abu di baris kedua sel yang sama.
- **Tabel dashboard** (`.dash-table`): 15px, nama baris 600, tanpa jarak samping supaya sejajar dengan judul panel.

### Pesan

- **Berhasil dan peringatan:** kotak hijau atau kuning di atas isi halaman, sudut 8px, teks 500, tanpa ikon.

### Baris Neraca

Panel khas aplikasi ini: Ekspor − Impor = Surplus atau Defisit. Tanda hitungnya ikut tertulis dari 1280px; di bawah itu ketiganya bersusun dengan angka di kanan. Hasilnya paling besar dan berlatar Biru Kertas. Ketiganya memakai satu satuan, dan perubahan neraca ditulis dengan kata: "Turun US$6,0 miliar dari 2023". Bila salah satu data tidak ada, neraca diganti kalimat penjelasan.

### Grafik Ekspor dan Impor

Dua garis 2px dengan bidang biru 15% di antaranya sebagai selisih. Angka ditulis langsung di dekat titik, dan selisihnya di bawah tahun. Setiap kolom tahun adalah tautan untuk memilih tahun itu. Garis tren kecil di tabel produk hanya menunjukkan bentuk; angkanya selalu ada di kolom sebelahnya.

## Do's and Don'ts

### Do:

- **Jadikan** angka tulisan terbesar di panelnya, dengan satuan dan keterangan abu yang lebih kecil.
- **Pakai** warna dari `resources/css/app.css` dan komponen di `resources/views/components` sebelum membuat yang baru.
- **Tulis** satuan, tahun, dan cara mengurutkan di bawah judul panel.
- **Pisahkan** isi panel dengan garis 1px `line` dan jarak.
- **Jaga** kontras teks paling kecil 4,5:1. Oranye Impor hanya 3,6:1 di atas putih, jadi angkanya tetap ditulis dengan Tinta.

### Don't:

- **Jangan** beri hiasan pada angka: gradasi, bayangan, ikon besar, atau animasi.
- **Jangan** buat Tanya data terlihat seperti aplikasi AI: tidak ada ungu, kilau, atau gelembung chat.
- **Jangan** pakai oranye selain untuk impor.
- **Jangan** pakai teks lebih kecil dari 14px.
- **Jangan** tampilkan status hanya dengan warna atau titik tanpa tulisan.
