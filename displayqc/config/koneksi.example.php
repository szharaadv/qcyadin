<?php
// Contoh config/koneksi.php E-Display QC.
// Salin menjadi config/koneksi.php lalu isi nilainya di server. JANGAN commit koneksi.php ke Git.

// Database E-Display (order, sampling, absensi, overtime, master data, users lokal)
$conn = mysqli_connect("localhost", "root", "", "displayqc");
if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Database akun GABUNGAN QC Product + E-Display (login, password, hak akses).
// Lihat config/user_pusat.php. Kalau baris ini dihapus, dipakai localhost / root / tanpa password.
$DB_USER = [
    'host' => 'localhost',
    'user' => 'root',
    'pass' => '',
    'name' => 'db_qc_user',
];
