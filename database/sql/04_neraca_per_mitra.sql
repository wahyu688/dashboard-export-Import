-- 4. Neraca perdagangan Indonesia per negara mitra (ekspor - impor).
SELECT id INTO @source_id FROM sources WHERE code = 'TRADEMAP_DS';
SET @tahun = 2024;

SELECT partner,
       SUM(IF(flow = 'export', value_usd, 0)) AS ekspor_usd,
       SUM(IF(flow = 'import', value_usd, 0)) AS impor_usd,
       SUM(IF(flow = 'export', value_usd, -value_usd)) AS neraca_usd,
       IF(SUM(IF(flow = 'export', value_usd, -value_usd)) >= 0, 'Surplus', 'Defisit') AS posisi
FROM published_trades
WHERE source_id = @source_id AND reporter_iso3 = 'IDN' AND year = @tahun
GROUP BY partner_id, partner
ORDER BY neraca_usd DESC;
