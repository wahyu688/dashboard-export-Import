-- 5. Riwayat perubahan nilai untuk satu produk, negara mitra, tahun, dan sumber.
-- Contoh: ekspor HS 1511 ke China tahun 2024 menurut Trade Map (ID 1 dan revisinya, ID 8).
SELECT v.version_no, v.status, base.value_usd AS nilai_sebelumnya, v.value_usd AS nilai_diajukan,
       v.value_usd - base.value_usd AS selisih,
       u.name AS diajukan_oleh, v.submitted_at, rv.name AS diperiksa_oleh, v.reviewed_at,
       v.rejection_reason, v.change_note,
       IF(v.id = r.published_version_id, 'ya', '') AS sedang_berlaku
FROM trade_records r
JOIN trade_record_versions v ON v.trade_record_id = r.id
LEFT JOIN trade_record_versions base ON base.id = v.base_version_id
JOIN countries rc ON rc.id = r.reporter_id
JOIN countries pc ON pc.id = r.partner_id
JOIN products p ON p.id = r.product_id
JOIN sources s ON s.id = r.source_id
JOIN users u ON u.id = v.submitted_by
LEFT JOIN users rv ON rv.id = v.reviewed_by
WHERE rc.iso3 = 'IDN' AND pc.iso3 = 'CHN' AND p.hs_code = '1511'
  AND r.year = 2024 AND r.flow = 'export' AND s.code = 'TRADEMAP'
ORDER BY v.version_no;
