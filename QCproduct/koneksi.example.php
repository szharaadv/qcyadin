<?php
// Contoh koneksi.php QC Product.
// Salin menjadi koneksi.php lalu isi nilainya di server. JANGAN commit koneksi.php ke Git.
$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_qc";

$koneksi = mysqli_connect($host, $user, $pass, $db);

if (!$koneksi) {
    die("Koneksi ke database gagal: " . mysqli_connect_error());
}
