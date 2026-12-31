-- 2. Data yang nilainya berbeda di dua sumber atau lebih.
-- Hanya nilai terpublikasi, dan hanya antar-sumber dalam kelompok data yang sama
-- (angka dummy dari soal tidak dibandingkan dengan dataset asli).
SELECT reporter, partner, hs_code, year, flow,
       COUNT(*) AS jumlah_sumber,
       GROUP_CONCAT(CONCAT(source, ': ', FORMAT(value_usd, 0)) ORDER BY source SEPARATOR ' | ') AS nilai_per_sumber,
       MAX(value_usd) - MIN(value_usd) AS selisih_usd,
       ROUND((MAX(value_usd) - MIN(value_usd)) / NULLIF(MIN(value_usd), 0) * 100, 2) AS selisih_persen
FROM published_trades
GROUP BY data_group, reporter_id, partner_id, product_id, year, flow, reporter, partner, hs_code
HAVING COUNT(*) >= 2 AND MIN(value_usd) <> MAX(value_usd)
ORDER BY selisih_usd DESC;
