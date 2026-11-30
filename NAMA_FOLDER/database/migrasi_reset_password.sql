-- =====================================================================
-- Migrasi: Token reset password lewat email
-- Tanggal : 2026-11-28
-- Database: db_qc
--
-- Yang disimpan hanya HASH (sha256) dari token, bukan token aslinya,
-- jadi isi tabel ini tidak bisa dipakai untuk reset password.
-- Token berlaku singkat (lihat RESET_TOKEN_MENIT di auth.php) dan hanya sekali pakai.
-- Aman dijalankan ulang (idempotent).
-- =====================================================================

CREATE TABLE IF NOT EXISTS password_reset (
  id          INT(11)     NOT NULL AUTO_INCREMENT,
  id_user     INT(11)     NOT NULL,
  token_hash  CHAR(64)    NOT NULL,
  expires_at  DATETIME    NOT NULL,
  used_at     DATETIME    NULL DEFAULT NULL,
  created_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ip          VARCHAR(45) NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_token_hash (token_hash),
  KEY idx_user_created (id_user, created_at),
  CONSTRAINT fk_password_reset_user FOREIGN KEY (id_user)
    REFERENCES users (id_user) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
