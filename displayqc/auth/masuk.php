<?php
/**
 * Masuk ke E-Display QC dari portal QC Yadin.
 * Portal mengirim tiket sekali pakai (?tiket=...). Tiket ditukar dengan sesi E-Display;
 * baris users lokal diselaraskan dulu supaya id lokal (dipakai semua riwayat) tetap sama.
 */
session_start();
include '../config/koneksi.php';
include '../config/user_pusat.php';
require __DIR__ . '/../../shared/akun.php';
/** @var mysqli $conn */

$akun = qy_pakai_tiket((string)($_GET['tiket'] ?? ''), 'displayqc');
if (!$akun || !in_array($akun['jabatan'], UP_ROLES, true)) {
    header('Location: ../../portal/pilih.php?lihat=1');
    exit;
}

$idLokal = upSelaraskan($conn, $akun['nik']);
if ($idLokal <= 0) {
    header('Location: ../../portal/pilih.php?lihat=1');
    exit;
}

session_regenerate_id(true);
$_SESSION = [
    'id'       => $idLokal,
    'nik'      => $akun['nik'],
    'nama'     => $akun['nama_lengkap'],
    'role'     => $akun['jabatan'],
    'qy_multi' => $akun['jumlah_aplikasi'] > 1,   // tampilkan menu "Switch App"
];

if ($akun['jabatan'] === 'admin') {
    header("Location: ../admin/dashboard.php");
} elseif ($akun['jabatan'] === 'foreman') {
    header("Location: ../foreman/absensi.php");
} else {
    header("Location: ../menu.php");
}
exit;
