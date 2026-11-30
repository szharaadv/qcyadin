<?php
session_start();
include '../config/koneksi.php';
include '../config/csrf.php';
include '../config/user_pusat.php';
/** @var mysqli $conn */

csrfVerify();

$nik      = trim($_POST['nik']      ?? '');
$password = (string)($_POST['password'] ?? '');

if (empty($nik) || empty($password)) {
    header("Location: login.php?error=1");
    exit;
}

// Login memakai akun GABUNGAN (db_qc_user), sama dengan QC Product
$akun = upCariAkun($nik);

if (!upBolehMasuk($akun) || !password_verify($password, $akun['password'])) {
    header("Location: login.php?error=1");
    exit;
}

// Wajib ganti password dulu (akun baru / di-reset admin / hasil penggabungan akun)
if ((int)$akun['wajib_ganti_password'] === 1) {
    session_regenerate_id(true);
    $_SESSION['wajib_ganti_nik'] = $akun['nik'];
    header("Location: ganti_password.php?wajib=1");
    exit;
}

// Selaraskan baris users lokal (id lokal dipakai semua riwayat: order, absensi, overtime)
$idLokal = upSelaraskan($conn, $akun['nik']);
if ($idLokal <= 0) {
    header("Location: login.php?error=1");
    exit;
}

session_regenerate_id(true);
unset($_SESSION['wajib_ganti_nik']);
$_SESSION['id']   = $idLokal;
$_SESSION['nik']  = $akun['nik'];
$_SESSION['nama'] = $akun['nama_lengkap'];
$_SESSION['role'] = $akun['role'];

if ($akun['role'] === 'admin') {
    header("Location: ../admin/dashboard.php");
} elseif ($akun['role'] === 'foreman') {
    header("Location: ../foreman/absensi.php");
} else {
    header("Location: ../menu.php");
}
exit;
