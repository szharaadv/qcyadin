-- =====================================================================
-- Migrasi: antrian pengiriman data QC Product ke sistem produksi
-- Database: db_qc
--
-- Setiap data yang harus dikirim ke API produksi (test_run, reject, rework)
-- disimpan dulu di sini, baru dikirim. Kalau server produksi mati, data tetap
-- tersimpan dan dikirim ulang otomatis (lihat kirim_produksi.php & cron_kirim_produksi.php).
-- Aman dijalankan ulang (idempotent).
-- =====================================================================

CREATE TABLE IF NOT EXISTS kirim_produksi (
  id              INT(11)      NOT NULL AUTO_INCREMENT,
  id_kirim        VARCHAR(40)  NOT NULL,                 -- ID unik untuk produksi, mis. QC-REJ-000123
  jenis           VARCHAR(20)  NOT NULL,                 -- test_run / reject / rework
  engine_no       VARCHAR(50)  NULL DEFAULT NULL,
  tahap           VARCHAR(30)  NULL DEFAULT NULL,        -- Test Running / Final Inspection / Packing
  sumber_id       INT(11)      NULL DEFAULT NULL,        -- approvals.id pemicunya (approve Foreman / reject)
  record_id       INT(11)      NULL DEFAULT NULL,        -- id baris di tabel tahap (result_test_run / final_inspection_data / packing_data)
  payload         LONGTEXT     NOT NULL,                 -- JSON yang dikirim, disimpan apa adanya
  status          ENUM('menunggu','terkirim','ditolak') NOT NULL DEFAULT 'menunggu',
  percobaan       INT(11)      NOT NULL DEFAULT 0,
  coba_lagi_at    DATETIME     NULL DEFAULT NULL,        -- kapan dicoba lagi (NULL = secepatnya)
  http_code       INT(11)      NULL DEFAULT NULL,        -- jawaban terakhir dari produksi
  pesan_terakhir  VARCHAR(500) NULL DEFAULT NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  terkirim_at     DATETIME     NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_id_kirim (id_kirim),
  KEY idx_antrian (status, coba_lagi_at),
  KEY idx_engine (engine_no),
  KEY idx_record (tahap, record_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
