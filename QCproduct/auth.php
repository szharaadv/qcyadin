<?php
/**
 * Helper hak akses aplikasi QC Product.
 *
 * Sejak merger dengan E-Display QC, akun disimpan di database GABUNGAN `db_qc_user`
 * (lihat database/merger/01_db_qc_user.sql), bukan lagi di db_qc.users:
 *   - users      : satu baris per orang (NIK, nama, email, password, aktif/nonaktif)
 *   - user_akses : hak akses PER aplikasi
 *       level_akses = superadmin / admin / user  (siapa boleh kelola akun)
 *       jabatan     = role di alur kerja aplikasi itu
 *                     (QC Product: operator_test, foreman, supervisor, ...)
 *
 * Pembagian hak akses di QC Product:
 *   superadmin : kelola SEMUA akun & akses semua aplikasi, hapus akun,
 *                monitoring semua modul, Batch PDF & export.
 *   admin      : kelola akun level "user" (tambah, ubah, reset password) untuk QC Product,
 *                Batch PDF & export, approval sesuai jabatannya.
 *   user       : input data & approval sesuai jabatannya saja.
 *
 * Koneksi ke db_qc_user: pengaturan DB_USER_HOST / DB_USER_USER / DB_USER_PASS / DB_USER_NAME
 * di .env; kalau kosong memakai host/user/password yang sama dengan koneksi.php.
 */

const APP_KODE = 'qcproduct';

const NAMA_APLIKASI = [
    'qcproduct' => 'QC Product',
    'displayqc' => 'E-Display QC',
];

const LEVEL_AKSES = [
    'superadmin' => 'Superadmin',
    'admin'      => 'Admin',
    'user'       => 'User',
];

const DAFTAR_JABATAN = [
    'operator_test'             => 'Operator Test Running',
    'operator_final_inspection' => 'Operator Final Inspection',
    'operator_packing'          => 'Operator Packing',
    'foreman'                   => 'Foreman',
    'supervisor'                => 'Supervisor',
    'assistant_manager'         => 'Assistant Manager',
    'manager'                   => 'Manager',
    'admin_sistem'              => 'Admin Sistem',
];

// Role di E-Display QC (diatur Superadmin dari Kelola User, tim foreman diatur di E-Display)
const DAFTAR_ROLE_DISPLAY = [
    'admin'    => 'Admin (Manager)',
    'foreman'  => 'Foreman',
    'qc'       => 'QC Staff',
    'operator' => 'Operator',
];

// Jabatan yang boleh diberikan oleh Admin (bukan Superadmin) ke akun level "user".
const JABATAN_UNTUK_ADMIN = [
    'operator_test',
    'operator_final_inspection',
    'operator_packing',
    'foreman',
];

const PASSWORD_MIN_LENGTH = 6;

// Reset password lewat email ("Lupa password?" di halaman login).
// Level lain (admin/user) di-reset oleh atasannya lewat Kelola User.
const LEVEL_RESET_VIA_EMAIL   = ['superadmin'];
const RESET_TOKEN_MENIT       = 30;  // link reset berlaku 30 menit
const RESET_MAKS_PER_15_MENIT = 3;   // batas permintaan link per akun

/** Isi file .env (kosong kalau tidak ada). */
function baca_env() {
    static $env = null;
    if ($env === null) {
        $file = __DIR__ . '/.env';
        $env  = is_file($file) ? (parse_ini_file($file) ?: []) : [];
    }
    return $env;
}

/** host/user/password dari koneksi.php, dibaca terpisah supaya tidak tertimpa variabel halaman. */
function kredensial_koneksi_php() {
    static $kr = null;
    if ($kr === null) {
        $kr = (static function () {
            $host = 'localhost'; $user = 'root'; $pass = '';
            $file = __DIR__ . '/koneksi.php';
            if (is_file($file)) {
                ob_start();
                include $file;
                ob_end_clean();
                if (isset($koneksi) && $koneksi instanceof mysqli) mysqli_close($koneksi);
            }
            return [$host, $user, $pass];
        })();
    }
    return $kr;
}

/** Koneksi ke database akun gabungan (db_qc_user). */
function koneksi_user() {
    static $k = null;
    if ($k === null) {
        $env = baca_env();
        // Di repo QC Yadin: pakai pengaturan bersama shared/config.php kalau .env tidak mengisinya
        $bersama = __DIR__ . '/../shared/config.php';
        $shared  = is_file($bersama) ? ((include $bersama)['db_user'] ?? []) : [];
        if ($shared && !isset($env['DB_USER_HOST'])) {
            $env += ['DB_USER_HOST' => $shared['host'] ?? 'localhost', 'DB_USER_USER' => $shared['user'] ?? 'root',
                     'DB_USER_PASS' => $shared['pass'] ?? '', 'DB_USER_NAME' => $shared['name'] ?? 'db_qc_user'];
        }
        $lengkap = isset($env['DB_USER_HOST'], $env['DB_USER_USER'], $env['DB_USER_PASS']);
        [$h, $u, $p] = $lengkap ? ['', '', ''] : kredensial_koneksi_php();
        $k = mysqli_connect(
            $env['DB_USER_HOST'] ?? $h,
            $env['DB_USER_USER'] ?? $u,
            $env['DB_USER_PASS'] ?? $p,
            $env['DB_USER_NAME'] ?? 'db_qc_user'
        );
        if (!$k) die('Koneksi ke database akun (db_qc_user) gagal: ' . mysqli_connect_error());
        mysqli_set_charset($k, 'utf8mb4');
    }
    return $k;
}

/**
 * Alamat dasar aplikasi untuk link di email.
 * Diambil dari APP_URL di .env; TIDAK dari header Host request, supaya link reset
 * tidak bisa dibelokkan ke situs lain (password reset poisoning).
 */
function app_url() {
    $url = trim((string)(baca_env()['APP_URL'] ?? ''));
    return rtrim($url !== '' ? $url : 'http://localhost/QCproduct', '/');
}

/** Yang disimpan di DB hanya hash token, bukan token aslinya. */
function hash_token_reset($token) {
    return hash('sha256', (string)$token);
}

/**
 * Cari token reset yang masih berlaku. Mengembalikan baris user (id_user, NIK, nama_lengkap)
 * plus reset_id, atau null kalau token salah / kedaluwarsa / sudah dipakai.
 * Parameter $koneksi dibiarkan demi kompatibilitas; data dibaca dari db_qc_user.
 */
function cari_token_reset($koneksi, $token) {
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $hash = hash_token_reset($token);
    $stmt = mysqli_prepare(koneksi_user(),
        "SELECT r.id AS reset_id, u.id_user, u.nik AS NIK, u.nama_lengkap
           FROM password_reset r
           JOIN users u ON u.id_user = r.id_user
          WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW() AND u.status = 1
          LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $hash);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

/**
 * Akun + akses QC Product milik user yang sedang login, dibaca ulang dari db_qc_user
 * setiap request supaya perubahan dari Kelola User langsung berlaku tanpa logout:
 *   - akun dinonaktifkan / akses QC Product dicabut  -> langsung dikeluarkan,
 *   - password di-reset admin (wajib ganti)          -> diarahkan ke Ganti Password,
 *   - jabatan / level berubah                         -> session ikut diperbarui.
 */
function akses_saya() {
    static $cache = null;
    if ($cache !== null) return $cache;

    $row = null;
    $id  = (int)($_SESSION['id_user'] ?? 0);
    if ($id > 0) {
        $app  = APP_KODE;
        $stmt = mysqli_prepare(koneksi_user(),
            "SELECT u.id_user, u.nik, u.nama_lengkap, u.status, u.wajib_ganti_password,
                    a.level_akses, a.jabatan, a.aktif
               FROM users u
               JOIN user_akses a ON a.id_user = u.id_user AND a.aplikasi = ?
              WHERE u.id_user = ?");
        mysqli_stmt_bind_param($stmt, 'si', $app, $id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
        mysqli_stmt_close($stmt);
    }

    if (!$row || (int)$row['status'] !== 1 || (int)$row['aktif'] !== 1) {
        keluar_paksa('nonaktif');
    }

    $_SESSION['nik']          = $row['nik'];
    $_SESSION['nama_lengkap'] = $row['nama_lengkap'];
    $_SESSION['role']         = $row['jabatan'];
    $_SESSION['level_akses']  = $row['level_akses'];

    if ((int)$row['wajib_ganti_password'] === 1) {
        $_SESSION['status'] = 'wajib_ganti';
        if (basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'ganti_password.php') {
            header('location:ganti_password.php');
            exit();
        }
    }
    return $cache = $row;
}

/**
 * Hapus sesi QC Product lalu kembali ke portal QC Yadin. Portal menentukan sendiri:
 * akun nonaktif -> keluar; akses QC dicabut tapi masih punya akses lain -> pilihan aplikasi.
 */
function keluar_paksa($pesan) {
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    header('location:../portal/pilih.php?pesan=' . urlencode($pesan));
    exit();
}

/** Level akses QC Product user yang sedang login (superadmin / admin / user). */
function level_akses_saat_ini($koneksi = null) {
    return akses_saya()['level_akses'];
}

function is_superadmin($koneksi = null) {
    return level_akses_saat_ini() === 'superadmin';
}

/** Superadmin atau Admin. */
function is_admin_ke_atas($koneksi = null) {
    return in_array(level_akses_saat_ini(), ['superadmin', 'admin'], true);
}

/**
 * Cek password. Mendukung password ter-enkripsi (password_hash) maupun
 * password lama yang masih tersimpan polos.
 */
function password_cocok($input, $tersimpan) {
    $tersimpan = (string)$tersimpan;
    if ($tersimpan === '') return false;
    if (password_terenkripsi($tersimpan)) {
        return password_verify((string)$input, $tersimpan);
    }
    return hash_equals($tersimpan, (string)$input);
}

/** true kalau password tersimpan sebagai hash (bukan teks polos). */
function password_terenkripsi($tersimpan) {
    $algo = password_get_info((string)$tersimpan)['algo'];
    return $algo !== null && $algo !== 0;
}

function label_jabatan($role) {
    return DAFTAR_JABATAN[$role] ?? ucwords(str_replace('_', ' ', (string)$role));
}

function label_role_display($role) {
    return DAFTAR_ROLE_DISPLAY[$role] ?? ucfirst((string)$role);
}

function label_level($level) {
    return LEVEL_AKSES[$level] ?? ucfirst((string)$level);
}
