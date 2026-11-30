<?php
/** Buat tiket masuk sekali pakai lalu antar ke modul yang dipilih. */
require __DIR__ . '/../shared/akun.php';
qy_sesi_portal();

if (empty($_SESSION['qy_user'])) {
    header('Location: login.php');
    exit;
}
$id  = (int)$_SESSION['qy_user']['id'];
$app = (string)($_GET['app'] ?? '');

// Wajib ganti password dulu sebelum boleh membuka modul mana pun
$akun = qy_akun_id($id);
if (!$akun || (int)$akun['status'] !== 1) {
    header('Location: logout.php?pesan=nonaktif');
    exit;
}
if ((int)$akun['wajib_ganti_password'] === 1) {
    header('Location: ganti_password.php');
    exit;
}

// Bukan haknya -> kembali ke pilihan (yang punya 1 akses otomatis diteruskan ke modulnya)
$akses = qy_akses_aktif($id);
if (!isset(QY_APLIKASI[$app]) || !isset($akses[$app])) {
    header('Location: pilih.php');
    exit;
}

$token = qy_buat_tiket($id, $app);
header('Location: ../' . QY_APLIKASI[$app]['masuk'] . '?tiket=' . $token);
exit;
