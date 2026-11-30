-- =====================================================================
-- Merger user QCproduct + E-Display QC
-- Langkah 1: database user GABUNGAN `db_qc_user`
--
-- Satu orang = satu akun (NIK unik) untuk semua aplikasi QC.
-- Hak akses diatur PER aplikasi di tabel user_akses.
-- Data bisnis tiap aplikasi (checksheet, order, absensi, overtime, ...) TIDAK
-- dipindah dan tetap di database masing-masing (db_qc, displayqc).
--
-- Aman dijalankan ulang (idempotent). Tidak menghapus apa pun.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS db_qc_user
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

USE db_qc_user;

-- Daftar aplikasi yang memakai akun gabungan
CREATE TABLE IF NOT EXISTS aplikasi (
  kode  VARCHAR(30)  NOT NULL,
  nama  VARCHAR(100) NOT NULL,
  PRIMARY KEY (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO aplikasi (kode, nama) VALUES
  ('qcproduct', 'QC Product (Checksheet)'),
  ('displayqc', 'E-Display QC');

-- Identitas & login (satu baris per orang)
CREATE TABLE IF NOT EXISTS users (
  id_user               INT(11)      NOT NULL AUTO_INCREMENT,
  nik                   VARCHAR(50)  NOT NULL,
  nama_lengkap          VARCHAR(100) NOT NULL,
  email                 VARCHAR(100) NULL DEFAULT NULL,
  password              VARCHAR(255) NOT NULL,              -- selalu hash (password_hash)
  status                TINYINT(1)   NOT NULL DEFAULT 1,    -- 1 = akun aktif, 0 = nonaktif (mis. resign)
  wajib_ganti_password  TINYINT(1)   NOT NULL DEFAULT 0,    -- 1 = harus ganti password saat login berikutnya
  created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            DATETIME     NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id_user),
  UNIQUE KEY uk_nik (nik)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Hak akses per aplikasi
--   level_akses : superadmin / admin / user  (siapa boleh mengelola akun)
--   jabatan     : role khusus aplikasi itu
--                 qcproduct -> operator_test, operator_final_inspection, operator_packing,
--                              foreman, supervisor, assistant_manager, manager, admin_sistem
--                 displayqc -> admin, foreman, qc, operator
--   aktif       : 1 = boleh masuk aplikasi ini, 0 = akses dicabut sementara
CREATE TABLE IF NOT EXISTS user_akses (
  id_user      INT(11)     NOT NULL,
  aplikasi     VARCHAR(30) NOT NULL,
  level_akses  ENUM('superadmin','admin','user') NOT NULL DEFAULT 'user',
  jabatan      VARCHAR(50) NOT NULL,
  aktif        TINYINT(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (id_user, aplikasi),
  KEY idx_aplikasi (aplikasi, jabatan),
  CONSTRAINT fk_akses_user FOREIGN KEY (id_user) REFERENCES users (id_user) ON DELETE CASCADE,
  CONSTRAINT fk_akses_app  FOREIGN KEY (aplikasi) REFERENCES aplikasi (kode)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Token "Lupa password" (yang disimpan hanya hash sha256 token, bukan token aslinya)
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
  CONSTRAINT fk_reset_user FOREIGN KEY (id_user) REFERENCES users (id_user) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
