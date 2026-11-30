-- =====================================================================
-- QC Yadin — tiket masuk dari portal login ke modul (database db_qc_user)
--
-- Portal membuat tiket sekali pakai (berlaku 60 detik, hanya untuk satu modul);
-- modul menukarnya dengan sesi modulnya sendiri. Yang disimpan hanya hash token.
-- Jalankan SETELAH qcproduct/database/merger/01_db_qc_user.sql. Aman dijalankan ulang.
-- =====================================================================
USE db_qc_user;

CREATE TABLE IF NOT EXISTS tiket_masuk (
  id          INT(11)     NOT NULL AUTO_INCREMENT,
  token_hash  CHAR(64)    NOT NULL,
  id_user     INT(11)     NOT NULL,
  aplikasi    VARCHAR(30) NOT NULL,
  expires_at  DATETIME    NOT NULL,
  used_at     DATETIME    NULL DEFAULT NULL,
  created_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip          VARCHAR(45) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_token (token_hash),
  KEY idx_kedaluwarsa (expires_at),
  CONSTRAINT fk_tiket_user FOREIGN KEY (id_user) REFERENCES users (id_user) ON DELETE CASCADE,
  CONSTRAINT fk_tiket_app  FOREIGN KEY (aplikasi) REFERENCES aplikasi (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
