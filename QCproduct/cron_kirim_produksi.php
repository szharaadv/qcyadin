<?php
// Kirim ulang antrian data (test_run, reject, rework) ke sistem produksi (dijalankan terjadwal, mis. tiap 5 menit).
//   Linux (crontab):  */5 * * * *  php /var/www/html/qcyadin/QCproduct/cron_kirim_produksi.php
//   Windows:          Task Scheduler -> php.exe C:\...\QCproduct\cron_kirim_produksi.php
// Hanya bisa dijalankan dari command line (diblokir dari browser).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/koneksi.php';
require __DIR__ . '/kirim_produksi.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$hasil = kp_kirim_antrian($koneksi, 100);
$sisa  = (int)mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM kirim_produksi WHERE status = 'menunggu'"))[0];
$tolak = (int)mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM kirim_produksi WHERE status = 'ditolak'"))[0];
printf("[%s] terkirim: %d | ditolak: %d | masih menunggu: %d (total antrian menunggu: %d, ditolak perlu dicek admin: %d)\n",
    date('Y-m-d H:i:s'), $hasil['terkirim'], $hasil['ditolak'], $hasil['menunggu'], $sisa, $tolak);
