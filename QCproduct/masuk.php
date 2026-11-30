<?php
/**
 * Masuk ke QC Product dari portal QC Yadin.
 * Portal mengirim tiket sekali pakai (?tiket=...). Tiket ditukar dengan sesi QC Product
 * berdasarkan akses akun di db_qc_user (level & jabatan QC Product).
 */
session_start();
require __DIR__ . '/../shared/akun.php';

$akun = qy_pakai_tiket((string)($_GET['tiket'] ?? ''), 'qcproduct');
if (!$akun) {
    // Tiket salah / kedaluwarsa / sudah dipakai, atau akses QC Product sudah dicabut
    header('Location: ../portal/pilih.php?lihat=1');
    exit;
}

session_regenerate_id(true);
$_SESSION = [
    'id_user'      => (int)$akun['id_user'],      // id di db_qc_user
    'nik'          => $akun['nik'],
    'nama_lengkap' => $akun['nama_lengkap'],
    'role'         => $akun['jabatan'],           // jabatan alur kerja QC
    'level_akses'  => $akun['level_akses'],       // superadmin / admin / user
    'qy_multi'     => $akun['jumlah_aplikasi'] > 1,  // tampilkan tombol "Pindah Aplikasi"
    'status'       => (int)$akun['wajib_ganti_password'] === 1 ? 'wajib_ganti' : 'login',
];
header('Location: ' . ($_SESSION['status'] === 'login' ? 'index.php' : 'ganti_password.php'));
exit;
