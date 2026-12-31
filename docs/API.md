# REST API

API untuk membaca data perdagangan yang sudah terbit. Data yang masih menunggu verifikasi, ditolak, atau versi lamanya tidak ikut dikirim.

- **Alamat dasar:** `http://localhost:8000/api/v1`
- **Format:** JSON
- **Akses:** terbuka tanpa login, karena isinya hanya data yang sudah dipublikasikan
- **Batas:** 60 permintaan per menit per alamat IP
- **Hanya baca:** perubahan data harus lewat pengajuan dan verifikasi di aplikasi web

## Daftar data

`GET /trades`

| Parameter | Isi | Contoh |
|---|---|---|
| `reporter` | Kode ISO tiga huruf atau nama negara pelapor | `IDN` |
| `partner` | Kode ISO tiga huruf atau nama negara mitra | `CHN`, `Japan` |
| `year` | Tahun | `2024` |
| `hs_code` | Kode HS 4 digit, atau 2 digit untuk seluruh bab | `1511`, `15` |
| `flow` | `export` atau `import` | `export` |
| `source` | `TRADEMAP`, `UNCOMTRADE`, atau `TRADEMAP_DS` | `TRADEMAP_DS` |
| `page` | Nomor halaman, mulai dari 1 | `2` |
| `per_page` | Data per halaman, 1 sampai 100 (bawaan 25) | `50` |

Semua parameter opsional dan bisa digabung. Urutannya dari data yang paling dulu masuk.

> **Menjumlahkan nilai?** Pakai satu `source` saja. Sumber yang berbeda bisa mencatat perdagangan yang sama, sehingga menjumlahkan semuanya berarti menghitung dua kali.

### Contoh

```bash
curl "http://localhost:8000/api/v1/trades?partner=CHN&year=2024&hs_code=1511&flow=export&source=TRADEMAP_DS"
```

```json
{
  "data": [
    {
      "id": 9430,
      "reporter": { "iso3": "IDN", "name": "Indonesia" },
      "partner": { "iso3": "CHN", "name": "China" },
      "product": {
        "hs_code": "1511",
        "name": "Palm oil and its fractions, whether or not refined (excl. chemically modified)"
      },
      "year": 2024,
      "flow": "export",
      "value_usd": "2131241000.00",
      "source": { "code": "TRADEMAP_DS", "name": "Trade Map (dataset 2021-2024)" },
      "version": 1,
      "published_at": "2026-12-31T09:03:54+00:00"
    }
  ],
  "meta": { "page": 1, "per_page": 25, "total": 1, "last_page": 1 },
  "links": { "first": "...", "last": "...", "prev": null, "next": null }
}
```

| Kolom | Keterangan |
|---|---|
| `value_usd` | Nilai dalam USD, berupa teks supaya angka besar tidak dibulatkan |
| `version` | Versi yang berlaku; lebih dari 1 berarti pernah diajukan ulang |
| `published_at` | Waktu disetujui, dalam UTC |

`id` bisa berbeda di setiap instalasi.

### Mengambil semua halaman

Ikuti `links.next` sampai isinya `null`. Filter sudah ikut di dalamnya.

```js
let url = 'http://localhost:8000/api/v1/trades?hs_code=1511&source=TRADEMAP_DS&per_page=100';
const trades = [];

while (url) {
  const response = await fetch(url);
  if (!response.ok) throw new Error((await response.json()).message);
  const page = await response.json();
  trades.push(...page.data);
  url = page.links.next;
}
```

## Satu data

`GET /trades/{id}`

```bash
curl "http://localhost:8000/api/v1/trades/9430"
```

Isinya satu objek yang sama di dalam `data`. Data yang belum terbit dijawab 404.

## Kesalahan

| Kode | Kapan | Yang perlu dilakukan |
|---|---|---|
| 404 | Data tidak ada atau belum terbit, atau alamatnya salah | Periksa alamat |
| 405 | Mencoba mengubah data (`POST`, `PUT`, `PATCH`, `DELETE`) | Ajukan perubahan lewat aplikasi web |
| 422 | Parameter salah atau tidak dikenal | Lihat `errors` |
| 429 | Lebih dari 60 permintaan per menit | Tunggu sesuai header `Retry-After` |

Parameter yang salah ketik ditolak, bukan diabaikan. Kalau diabaikan, `?tahun=2024` akan mengembalikan data semua tahun tanpa ada yang sadar.

```bash
curl "http://localhost:8000/api/v1/trades?tahun=2024"
```

```json
{
  "message": "Parameter tidak valid.",
  "errors": {
    "tahun": ["Parameter tidak dikenal. Yang tersedia: reporter, partner, year, hs_code, flow, source, page, per_page."]
  }
}
```
