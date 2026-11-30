-- =====================================================================
-- Migrasi: Level Akses (superadmin / admin / user)
-- Tanggal : 2026-11-28
-- Database: db_qc
--
-- Tabel users sekarang punya DUA kolom yang berbeda fungsi:
--   role        = JABATAN di alur kerja QC (operator_test, foreman, supervisor, ...)
--                 -> menentukan form yang diisi & level approval yang boleh di-approve.
--   level_akses = HAK AKSES aplikasi (superadmin / admin / user)
--                 -> menentukan siapa boleh kelola akun, lihat semua modul, dst.
--
-- Aman dijalankan ulang (idempotent).
-- =====================================================================

-- 1. Tambah jabatan 'admin_sistem' untuk akun yang tidak ikut alur input/approval
--    (mis. superadmin pengelola aplikasi).
ALTER TABLE users
  MODIFY role ENUM(
    'operator_test',
    'operator_final_inspection',
    'operator_packing',
    'foreman',
    'supervisor',
    'assistant_manager',
    'manager',
    'admin_sistem'
  ) NOT NULL;

-- 2. Kolom level akses. Default 'user' supaya akun lama & baru otomatis level terendah.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS level_akses ENUM('superadmin','admin','user')
  NOT NULL DEFAULT 'user' AFTER role;

-- 3. Pembagian awal:
--    admin = Supervisor, Assistant Manager, Manager
--    user  = Operator & Foreman (default)
UPDATE users
   SET level_akses = 'admin'
 WHERE role IN ('supervisor','assistant_manager','manager')
   AND level_akses = 'user';

-- 4. Akun superadmin (Nuria Yunika) dibuat terpisah, bukan di file ini,
--    supaya password tidak ikut tersimpan di repository.
