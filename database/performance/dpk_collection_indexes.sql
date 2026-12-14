-- Inspect existing indexes first; skip any index that already has the same
-- leading columns. Run these on the DPK database, not db_bank_api.
-- Building indexes on large DPK tables can take time and disk space; schedule
-- the required statements during a low-traffic period.

SELECT
    TABLE_NAME,
    INDEX_NAME,
    GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
      'nominatif',
      'transaksi_kredit',
      'nominatif_proyeksi_va',
      'mapping_ao_remedial',
      'transaksi_ph'
  )
GROUP BY TABLE_NAME, INDEX_NAME
ORDER BY TABLE_NAME, INDEX_NAME;

-- Run only when an equivalent index is not already present.
CREATE INDEX idx_api_nom_created_cabang_rekening
    ON nominatif (created, kode_cabang, no_rekening);

CREATE INDEX idx_api_transaksi_kredit_kantor_tgl_rekening
    ON transaksi_kredit (kode_kantor, tgl_trans, no_rekening);

CREATE INDEX idx_api_proyeksi_created_rekening
    ON nominatif_proyeksi_va (created, no_rekening);

CREATE INDEX idx_api_mapping_remedial_kantor_rekening
    ON mapping_ao_remedial (kode_kantor, no_rekening);

CREATE INDEX idx_api_transaksi_ph_kantor_tanggal_rekening
    ON transaksi_ph (kode_kantor, tanggal_transaksi, no_rekening);
