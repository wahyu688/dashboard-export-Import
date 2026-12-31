-- 3. Tiga produk dengan pertumbuhan nilai ekspor tertinggi, 2024 dibanding 2023.
-- Satu sumber saja, versi terakhir yang disetujui. Ganti kode sumber: TRADEMAP (contoh soal)
-- atau TRADEMAP_DS (dataset).
SELECT id INTO @source_id FROM sources WHERE code = 'TRADEMAP_DS';

-- Produk dengan basis 2023 sangat kecil menghasilkan persentase ekstrem yang menyesatkan,
-- jadi dipakai batas minimal. Untuk contoh soal isi 0.
SET @min_basis_usd = 10000000;

SELECT hs_code, product,
       SUM(IF(year = 2023, value_usd, 0)) AS ekspor_2023,
       SUM(IF(year = 2024, value_usd, 0)) AS ekspor_2024,
       ROUND((SUM(IF(year = 2024, value_usd, 0)) / SUM(IF(year = 2023, value_usd, 0)) - 1) * 100, 2) AS pertumbuhan_persen
FROM published_trades
WHERE source_id = @source_id AND reporter_iso3 = 'IDN' AND flow = 'export' AND year IN (2023, 2024)
GROUP BY product_id, hs_code, product
-- Produk tanpa data 2023 atau tanpa data 2024 tidak punya pertumbuhan yang bisa dihitung.
HAVING ekspor_2023 > 0 AND ekspor_2023 >= @min_basis_usd AND COUNT(DISTINCT year) = 2
ORDER BY pertumbuhan_persen DESC
LIMIT 3;
