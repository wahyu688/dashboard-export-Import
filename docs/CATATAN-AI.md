# Catatan Penggunaan AI

| Alat | Tujuan | Bagian yang dibantu | Verifikasi yang sudah dijalankan |
|---|---|---|---|
| Claude Code (Claude Opus 5.6) | Membaca soal dan dataset | Rencana kerja, analisis struktur 386 file dataset | Jumlah semua mitra dibandingkan dengan kolom total dunia di file |
| Claude Code (Claude Opus 5.6) | Fondasi aplikasi | Skema database, model, layanan pengajuan dan verifikasi, importer, seeder | 27 tes otomatis; total database dicocokkan dengan file sumber |
| Claude Code (Claude Opus 5.6) | Query SQL | Lima query di `database/sql` | Dijalankan pada contoh soal dan dataset; hasil contoh soal dicek di tes |
| Claude Code (Claude Opus 5.6) | Halaman web | Login, pembatasan tiga peran, daftar dan riwayat data, input, revisi, upload | Tes otomatis untuk akses tiap peran, input, dan upload; dicoba di browser sebagai operator dan viewer |
| Claude Code (Claude Opus 5.6) | Verifikasi | Antrean, halaman pemeriksaan, setujui dan tolak (satuan dan massal) | Tes otomatis, termasuk dua verifikator yang memutuskan data sama; dicoba di browser dengan 1.217 usulan |
| Claude Code (Claude Opus 5.6) | REST API | Endpoint daftar dan detail, filter, pagination, `docs/API.md` | Tes otomatis; hasil ekspor bab HS 15 ke China 2024 dicocokkan dengan file Excel sumber |
| Claude Code (Claude Opus 5.6) | Dashboard dan tampilan | Desain di FigCraft, perhitungan dan halaman dashboard, gaya baru untuk semua halaman | Tes otomatis; total per tahun, mitra, dan produk dicocokkan dengan query SQL terpisah; dicoba di browser untuk tiga peran |
| Claude Code (Claude Opus 5.6) | Dokumentasi | `README.md` dan `docs/` | - |

## Pemeriksaan dan perubahan oleh peserta

Diisi sendiri oleh peserta: bagian mana yang sudah dibaca dan diuji ulang, dan apa yang diubah.

| Tanggal | Yang diperiksa | Perubahan |
|---|---|---|
| | | |
