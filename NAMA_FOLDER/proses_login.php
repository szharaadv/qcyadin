<?php
// 1. Memulai session
session_start();

// 2. Helper hak akses (akun ada di database gabungan db_qc_user)
include_once 'auth.php';

// 3. Menangkap data yang dikirim dari form login.php
$nik      = trim($_POST['nik'] ?? '');
$password = (string)($_POST['password'] ?? '');

// 4. Cari akun berdasarkan NIK beserta akses QC Product-nya (prepared statement),
//    lalu cocokkan password di PHP.
$data = null;
if ($nik !== '' && $password !== '') {
    $app  = APP_KODE;
    $stmt = mysqli_prepare(koneksi_user(),
        "SELECT u.id_user, u.nik, u.password, u.nama_lengkap, u.status, u.wajib_ganti_password,
                a.level_akses, a.jabatan, a.aktif
           FROM users u
           LEFT JOIN user_akses a ON a.id_user = u.id_user AND a.aplikasi = ?
          WHERE u.nik = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ss', $app, $nik);
    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

if (!$data || (int)$data['status'] !== 1 || !password_cocok($password, $data['password'])) {
    header("location:login.php?pesan=gagal");
    exit();
}

// Password benar, tapi belum/tidak punya akses ke QC Product
if ($data['jabatan'] === null || (int)$data['aktif'] !== 1) {
    header("location:login.php?pesan=tanpa_akses");
    exit();
}

// Ganti session ID setelah login (mencegah session fixation)
session_regenerate_id(true);

// 5. Menyimpan data user ke dalam session
$_SESSION['id_user']      = (int)$data['id_user'];      // id di db_qc_user
$_SESSION['nik']          = $data['nik'];
$_SESSION['nama_lengkap'] = $data['nama_lengkap'];
$_SESSION['role']         = $data['jabatan'];           // jabatan (alur kerja QC)
$_SESSION['level_akses']  = $data['level_akses'];       // hak akses aplikasi

// 6. Wajib ganti password dulu (akun baru / password di-reset admin / hasil migrasi)
if ((int)$data['wajib_ganti_password'] === 1) {
    $_SESSION['status'] = "wajib_ganti";
    header("location:ganti_password.php");
    exit();
}

$_SESSION['status'] = "login";
header("location:index.php");
exit();
