<?php
/**
 * Lookup nama dari NIK untuk sapaan "Hi, (nama)" di halaman login.
 * Hanya mengembalikan nama depan + role user yang AKTIF di E-Display — tidak ada data lain.
 * Data dari akun gabungan (db_qc_user). Read-only (GET), jadi tanpa CSRF.
 */
include '../config/koneksi.php';
include '../config/user_pusat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$nik = trim($_GET['nik'] ?? '');
if (!preg_match('/^[A-Za-z0-9._-]{3,20}$/', $nik)) {
    echo json_encode(['found' => false]);
    exit;
}

$u = upCariAkun($nik);
if (!upBolehMasuk($u)) {
    echo json_encode(['found' => false]);
    exit;
}

$ROLE = ['admin' => 'Manager', 'foreman' => 'Foreman', 'qc' => 'QC Staff', 'operator' => 'Operator'];
echo json_encode([
    'found' => true,
    'nama'  => $u['nama_lengkap'],
    'role'  => $ROLE[$u['role']] ?? ucfirst($u['role']),
]);
