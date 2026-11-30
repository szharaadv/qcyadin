<?php
date_default_timezone_set('Asia/Jakarta');
session_start();
include '../config/koneksi.php';
include '../config/csrf.php';
include '../config/foreman.php';
include '../config/user_pusat.php';
/** @var mysqli $conn */

if (!isset($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: users.php");
    exit;
}
csrfVerify();

function balik(string $jenis, string $pesan): void {
    header("Location: users.php?$jenis=" . urlencode($pesan));
    exit;
}

/*
 * Akun & password ada di database GABUNGAN db_qc_user (dipakai bersama QC Product).
 * Halaman ini mengatur akses E-Display (role, aktif/nonaktif) dan tim foreman (lokal).
 * Nama/NIK/password akun yang berlevel admin/superadmin di aplikasi lain hanya bisa
 * diubah dari Kelola User QC Product (kecuali akun sendiri).
 */
$ku  = upKoneksi();
$app = UP_APP;

/** Simpan akses E-Display di db_qc_user. Level mengikuti role: admin -> admin, lainnya -> user. */
function simpanAksesDisplay(mysqli $ku, int $idAkun, string $role, int $aktif): void {
    $app   = UP_APP;
    $level = $role === 'admin' ? 'admin' : 'user';
    $stmt  = mysqli_prepare($ku,
        "INSERT INTO user_akses (id_user, aplikasi, level_akses, jabatan, aktif) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE level_akses = VALUES(level_akses), jabatan = VALUES(jabatan), aktif = VALUES(aktif)");
    mysqli_stmt_bind_param($stmt, 'isssi', $idAkun, $app, $level, $role, $aktif);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

// ── Hapus permanen: hanya user tanpa riwayat, dan bukan diri sendiri ─────
if (($_POST['aksi'] ?? '') === 'hapus') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id === (int)$_SESSION['id']) balik('err', 'You cannot delete your own account.');
    $u = mysqli_fetch_assoc(mysqli_query($conn, "SELECT nik, nama, role FROM users WHERE id = $id"));
    if (!$u) balik('err', 'User not found.');
    $ref = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM (" . USER_REF_SQL . ") r WHERE uid = $id"));
    if ((int)$ref[0]) balik('err', "{$u['nama']} has history — cannot be deleted, deactivate instead.");
    if ($u['role'] === 'foreman') mysqli_query($conn, "UPDATE users SET foreman_id = NULL WHERE foreman_id = $id");
    mysqli_query($conn, "DELETE FROM users WHERE id = $id");

    // Cabut akses E-Display di akun gabungan; akun dihapus kalau tidak punya akses aplikasi lain
    $akun = $u['nik'] ? upCariAkun($u['nik']) : null;
    if ($akun) {
        $idAkun = (int)$akun['id_user'];
        $stmt = mysqli_prepare($ku, "DELETE FROM user_akses WHERE id_user = ? AND aplikasi = ?");
        mysqli_stmt_bind_param($stmt, 'is', $idAkun, $app);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $sisa = (int)mysqli_fetch_row(mysqli_query($ku, "SELECT COUNT(*) FROM user_akses WHERE id_user = $idAkun"))[0];
        if ($sisa === 0) mysqli_query($ku, "DELETE FROM users WHERE id_user = $idAkun");
        balik('ok', "User {$u['nama']} deleted from E-Display." . ($sisa ? ' The account still exists for other QC applications.' : ''));
    }
    balik('ok', "User {$u['nama']} deleted.");
}

$id        = (int)($_POST['id'] ?? 0);
$nik       = trim($_POST['nik'] ?? '');
$nama      = trim($_POST['nama'] ?? '');
$role      = $_POST['role'] ?? '';
$foremanId = (int)($_POST['foreman_id'] ?? 0);
$status    = ($_POST['status'] ?? '1') === '0' ? 0 : 1;
$password  = (string)($_POST['password'] ?? '');

// Admin yang sedang login: field role/status di-disable di form (tidak terkirim),
// jadi paksa tetap admin & aktif supaya tidak mengunci diri sendiri.
$isSelf = ($id !== 0 && $id === (int)$_SESSION['id']);
if ($isSelf) {
    $role   = 'admin';
    $status = 1;
}

if ($nik === '' || $nama === '') balik('err', 'NIK and name are required.');
if (!preg_match('/^[A-Za-z0-9._-]{1,20}$/', $nik)) balik('err', 'NIK may only contain letters/numbers (max 20 characters).');
if (!in_array($role, UP_ROLES, true)) balik('err', 'Invalid role.');
if ($password !== '' && mb_strlen($password) < UP_PW_MIN) balik('err', 'Password must be at least ' . UP_PW_MIN . ' characters.');
$nama = mb_substr($nama, 0, 100);

// Foreman & admin tidak punya foreman. Foreman yang dipilih harus foreman aktif.
if ($role === 'admin' || $role === 'foreman' || $foremanId === $id) $foremanId = 0;
if ($foremanId > 0) {
    $cek = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE id = $foremanId AND role = 'foreman' AND status = 1"));
    if (!(int)$cek[0]) balik('err', 'The selected foreman is not valid.');
}

$nikE = mysqli_real_escape_string($conn, $nik);
$dup  = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE nik = '$nikE' AND id <> $id"));
if ((int)$dup[0]) balik('err', "NIK $nik is already used by another user.");

$fmSql = $foremanId > 0 ? $foremanId : 'NULL';

// ── Tambah ───────────────────────────────────────────────────────────────
if ($id === 0) {
    $akun = upCariAkun($nik);
    if ($akun) {
        // NIK sudah punya akun gabungan (mis. dari QC Product): cukup tambahkan akses E-Display
        if ($akun['role'] !== null) balik('err', "NIK $nik already has E-Display access.");
        simpanAksesDisplay($ku, (int)$akun['id_user'], $role, $status);
        $pesan = "Existing account {$akun['nama_lengkap']} (NIK $nik) was given E-Display access. Its name and password stay the same as in QC Product.";
    } else {
        if ($password === '') balik('err', 'Password is required for new users.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($ku,
            "INSERT INTO users (nik, nama_lengkap, password, status, wajib_ganti_password) VALUES (?, ?, ?, 1, 1)");
        mysqli_stmt_bind_param($stmt, 'sss', $nik, $nama, $hash);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        simpanAksesDisplay($ku, (int)mysqli_insert_id($ku), $role, $status);
        $pesan = "User $nama added. They must change the password at first sign-in.";
    }
    $idLokal = upSelaraskan($conn, $nik);
    if ($idLokal > 0) mysqli_query($conn, "UPDATE users SET foreman_id = $fmSql WHERE id = $idLokal");
    balik('ok', $pesan);
}

// ── Ubah ─────────────────────────────────────────────────────────────────
$lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT nik, nama, role FROM users WHERE id = $id"));
if (!$lama) balik('err', 'User not found.');
$akun = upCariAkun((string)$lama['nik']);
if (!$akun) balik('err', 'This user has no account in the shared QC user database (db_qc_user). Ask the QC Product superadmin.');

$idAkun     = (int)$akun['id_user'];
$ubahIdent  = ($nik !== $akun['nik'] || $nama !== $akun['nama_lengkap'] || $password !== '');
if ($ubahIdent && $akun['level_tinggi'] && !$isSelf) {
    balik('err', "{$akun['nama_lengkap']} is an admin in a QC application — name, NIK and password can only be changed by the QC Product superadmin.");
}
if ($nik !== $akun['nik']) {
    $stmt = mysqli_prepare($ku, "SELECT COUNT(*) FROM users WHERE nik = ? AND id_user <> ?");
    mysqli_stmt_bind_param($stmt, 'si', $nik, $idAkun);
    mysqli_stmt_execute($stmt);
    $n = (int)mysqli_fetch_row(mysqli_stmt_get_result($stmt))[0];
    mysqli_stmt_close($stmt);
    if ($n) balik('err', "NIK $nik is already used by another QC account.");
}

mysqli_begin_transaction($ku);
if ($password !== '') {
    // Password di-set orang lain -> pemilik wajib ganti saat login berikutnya
    $hash  = password_hash($password, PASSWORD_DEFAULT);
    $wajib = $isSelf ? 0 : 1;
    $stmt  = mysqli_prepare($ku, "UPDATE users SET nik = ?, nama_lengkap = ?, password = ?, wajib_ganti_password = ? WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, 'sssii', $nik, $nama, $hash, $wajib, $idAkun);
} else {
    $stmt = mysqli_prepare($ku, "UPDATE users SET nik = ?, nama_lengkap = ? WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, 'ssi', $nik, $nama, $idAkun);
}
mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);
simpanAksesDisplay($ku, $idAkun, $role, $status);
mysqli_commit($ku);

// Baris lokal: NIK ikut diganti dulu supaya penyelarasan menemukan baris yang sama (id & riwayat tetap)
$anggotaSebelum = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE foreman_id = $id"))[0];
mysqli_query($conn, "UPDATE users SET nik = '$nikE' WHERE id = $id");
upSelaraskan($conn, $nik);
mysqli_query($conn, "UPDATE users SET foreman_id = $fmSql WHERE id = $id");
$anggotaSesudah = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM users WHERE foreman_id = $id"))[0];
$lepas = max(0, $anggotaSebelum - $anggotaSesudah);

if ($isSelf) $_SESSION['nama'] = $nama;
balik('ok', "User $nama updated."
    . ($password !== '' && !$isSelf ? ' They must change the new password at next sign-in.' : '')
    . ($lepas ? " $lepas team members were released from this foreman." : ''));
