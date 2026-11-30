<?php
session_start();
include '../config/koneksi.php';
include '../config/csrf.php';
include '../config/user_pusat.php';
/** @var mysqli $conn */

csrfVerify();

$nik              = trim($_POST['nik']               ?? '');
$password_lama    = (string)($_POST['password_lama']     ?? '');
$password_baru    = (string)($_POST['password_baru']     ?? '');
$password_konfirm = (string)($_POST['password_konfirmasi'] ?? '');
$wajib            = !empty($_SESSION['wajib_ganti_nik']);
$balik            = 'ganti_password.php?' . ($wajib ? 'wajib=1&' : '');

if (empty($password_baru)) {
    header("Location: {$balik}error=4");
    exit;
}
if (mb_strlen($password_baru) < UP_PW_MIN) {
    header("Location: {$balik}error=5");
    exit;
}
if ($password_baru !== $password_konfirm) {
    header("Location: {$balik}error=3");
    exit;
}

// Password ada di akun GABUNGAN (db_qc_user): berlaku juga untuk QC Product
$akun = upCariAkun($nik);
if (!upBolehMasuk($akun)) {
    header("Location: {$balik}error=1");
    exit;
}
if (!password_verify($password_lama, $akun['password'])) {
    header("Location: {$balik}error=2");
    exit;
}
if ($password_lama === $password_baru) {
    header("Location: {$balik}error=6");
    exit;
}

$hash = password_hash($password_baru, PASSWORD_DEFAULT);
$id   = (int)$akun['id_user'];
$stmt = mysqli_prepare(upKoneksi(), "UPDATE users SET password = ?, wajib_ganti_password = 0 WHERE id_user = ?");
mysqli_stmt_bind_param($stmt, 'si', $hash, $id);
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

unset($_SESSION['wajib_ganti_nik']);
header("Location: ganti_password.php?success=1");
exit;
