<?php
/** Pintu masuk QC Yadin: arahkan ke login portal, atau ke pilihan aplikasi kalau sudah login. */
require __DIR__ . '/shared/akun.php';
qy_sesi_portal();
header('Location: portal/' . (empty($_SESSION['qy_user']) ? 'login.php' : 'pilih.php'));
exit;
