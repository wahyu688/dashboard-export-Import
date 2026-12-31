-- 1. Data yang berpotensi duplikat.
-- Dicari di import_rows (semua kiriman, termasuk yang ditahan sistem), karena trade_records
-- sudah dijaga UNIQUE sehingga tidak mungkin berisi duplikat.
-- Duplikat   = identitas DAN nilai sama, sumber sama.
-- Bukan duplikat: sumber berbeda (ID 3), atau nilai berbeda = revisi (ID 8).
SELECT rc.name AS reporter, pc.name AS partner, p.hs_code, i.year, i.flow, s.name AS source, i.value_usd,
       COUNT(*) AS jumlah_kiriman,
       GROUP_CONCAT(CONCAT(b.filename, ' baris ', i.row_no) ORDER BY i.id SEPARATOR ', ') AS asal
FROM import_rows i
JOIN import_batches b ON b.id = i.import_batch_id
JOIN countries rc ON rc.id = i.reporter_id
JOIN countries pc ON pc.id = i.partner_id
JOIN products p ON p.id = i.product_id
JOIN sources s ON s.id = i.source_id
WHERE i.value_usd IS NOT NULL AND b.committed_at IS NOT NULL -- pratinjau yang belum dikirim diabaikan
GROUP BY i.reporter_id, i.partner_id, i.product_id, i.year, i.flow, i.source_id, i.value_usd,
         rc.name, pc.name, p.hs_code, s.name
HAVING COUNT(*) > 1
ORDER BY s.name, i.value_usd DESC
LIMIT 20;
