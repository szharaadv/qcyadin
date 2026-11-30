<?php
/** Keluar dari SEMUA: sesi portal dan sesi kedua modul. */
require __DIR__ . '/../shared/akun.php';
qy_sesi_portal();

$_SESSION = [];
session_destroy();
// Hapus cookie sesi portal & modul (sesi modul jadi tidak terpakai lagi)
foreach (array_merge([QY_SESI_PORTAL], QY_SESI_MODUL) as $nama) {
    setcookie($nama, '', time() - 3600, '/');
}

$pesan = preg_match('/^[a-z_]{1,20}$/', (string)($_GET['pesan'] ?? '')) ? $_GET['pesan'] : 'keluar';
header('Location: login.php?pesan=' . $pesan);
exit;
