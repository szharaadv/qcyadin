<?php
/**
 * Akun GABUNGAN QC Product + E-Display QC (database `db_qc_user`).
 *
 * Sejak merger, login, password, dan hak akses disimpan di db_qc_user (dipakai bersama
 * QC Product). Tabel `users` LOKAL e-display TETAP ADA dan tetap dipakai oleh semua
 * halaman lain (order, sampling, absensi, overtime, tim foreman) supaya id & riwayat
 * tidak berubah. Isinya (nama, role, status) diselaraskan otomatis dari db_qc_user lewat
 * upSelaraskan(); kolom password lokal tidak dipakai lagi.
 *
 *   db_qc_user.users       : nik, nama_lengkap, email, password (hash), status, wajib_ganti_password
 *   db_qc_user.user_akses  : (id_user, aplikasi='displayqc') -> level_akses, jabatan (= role), aktif
 *
 * Koneksi: isi $DB_USER di config/koneksi.php (lihat config/koneksi.example.php).
 * Kalau tidak diisi: localhost / root / tanpa password / db_qc_user.
 */

const UP_APP     = 'displayqc';
const UP_PW_MIN  = 6;
const UP_ROLES   = ['admin', 'foreman', 'qc', 'operator'];
// Penanda kolom password lokal yang sudah tidak dipakai (password_verify selalu gagal untuk nilai ini)
const UP_PW_LOKAL = '!dikelola-di-db_qc_user';

/** Koneksi ke db_qc_user. */
function upKoneksi(): mysqli {
    static $k = null;
    if ($k === null) {
        $c = $GLOBALS['DB_USER'] ?? [];
        // Di repo QC Yadin: pakai pengaturan bersama shared/config.php kalau $DB_USER tidak diisi
        $bersama = __DIR__ . '/../../shared/config.php';
        if (!$c && is_file($bersama)) $c = (include $bersama)['db_user'] ?? [];
        $k = mysqli_connect($c['host'] ?? 'localhost', $c['user'] ?? 'root', $c['pass'] ?? '', $c['name'] ?? 'db_qc_user');
        if (!$k) die('Koneksi ke database akun (db_qc_user) gagal: ' . mysqli_connect_error());
        mysqli_set_charset($k, 'utf8mb4');
    }
    return $k;
}

/**
 * Akun + akses E-Display berdasarkan NIK.
 * @return array|null [id_user, nik, nama_lengkap, password, status, wajib_ganti_password,
 *                     level_akses|null, role|null, aktif|null, level_tinggi(bool)]
 */
function upCariAkun(string $nik): ?array {
    $ku   = upKoneksi();
    $app  = UP_APP;
    $stmt = mysqli_prepare($ku,
        "SELECT u.id_user, u.nik, u.nama_lengkap, u.password, u.status, u.wajib_ganti_password,
                a.level_akses, a.jabatan AS role, a.aktif,
                (SELECT COUNT(*) FROM user_akses x WHERE x.id_user = u.id_user AND x.level_akses IN ('admin','superadmin')) AS n_tinggi
           FROM users u
           LEFT JOIN user_akses a ON a.id_user = u.id_user AND a.aplikasi = ?
          WHERE u.nik = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ss', $app, $nik);
    mysqli_stmt_execute($stmt);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$r) return null;
    $r['level_tinggi'] = (int)$r['n_tinggi'] > 0;
    return $r;
}

/** true kalau akun boleh masuk E-Display: akun aktif + punya akses E-Display yang aktif. */
function upBolehMasuk(?array $akun): bool {
    return $akun && (int)$akun['status'] === 1 && $akun['role'] !== null && (int)$akun['aktif'] === 1
        && in_array($akun['role'], UP_ROLES, true);
}

/**
 * Selaraskan tabel users LOKAL dari db_qc_user (satu NIK, atau semua kalau $nik null).
 *  - akun dengan akses E-Display  -> dibuat/diperbarui (nama, role, status = akun aktif & akses aktif)
 *  - akun tanpa akses / sudah dihapus -> baris lokal dinonaktifkan (TIDAK dihapus, riwayat tetap utuh)
 *  - foreman yang turun role / nonaktif -> anggota timnya dilepas (sama seperti admin/users_action.php)
 * Mengembalikan id lokal untuk $nik (0 kalau tidak ada).
 */
function upSelaraskan(mysqli $conn, ?string $nik = null): int {
    $ku  = upKoneksi();
    $app = UP_APP;

    // Data pusat
    $sql = "SELECT u.nik, u.nama_lengkap, u.status, a.jabatan AS role, a.aktif
              FROM users u JOIN user_akses a ON a.id_user = u.id_user AND a.aplikasi = ?"
         . ($nik !== null ? " WHERE u.nik = ?" : '');
    $stmt = mysqli_prepare($ku, $sql);
    $nik !== null ? mysqli_stmt_bind_param($stmt, 'ss', $app, $nik) : mysqli_stmt_bind_param($stmt, 's', $app);
    mysqli_stmt_execute($stmt);
    $q = mysqli_stmt_get_result($stmt);
    $pusat = [];
    while ($r = mysqli_fetch_assoc($q)) {
        if (!in_array($r['role'], UP_ROLES, true)) continue;
        $pusat[strtoupper(trim($r['nik']))] = $r;
    }
    mysqli_stmt_close($stmt);

    // Data lokal
    $lokal = [];
    $sqlL = "SELECT id, nik, nama, role, status, password FROM users" . ($nik !== null ? " WHERE nik = ?" : '');
    $stmt = mysqli_prepare($conn, $sqlL);
    if ($nik !== null) mysqli_stmt_bind_param($stmt, 's', $nik);
    mysqli_stmt_execute($stmt);
    $q = mysqli_stmt_get_result($stmt);
    while ($r = mysqli_fetch_assoc($q)) $lokal[strtoupper(trim((string)$r['nik']))] = $r;
    mysqli_stmt_close($stmt);

    $upd = mysqli_prepare($conn, "UPDATE users SET nama = ?, role = ?, status = ?, password = ? WHERE id = ?");
    $ins = mysqli_prepare($conn, "INSERT INTO users (nik, nama, password, role, status) VALUES (?, ?, ?, ?, ?)");
    $pw  = UP_PW_LOKAL;

    foreach ($pusat as $key => $p) {
        $nama   = mb_substr($p['nama_lengkap'], 0, 100);
        $status = ((int)$p['status'] === 1 && (int)$p['aktif'] === 1) ? 1 : 0;
        if (isset($lokal[$key])) {
            $l  = $lokal[$key];
            $id = (int)$l['id'];
            if ($l['nama'] !== $nama || $l['role'] !== $p['role'] || (int)$l['status'] !== $status || $l['password'] !== $pw) {
                mysqli_stmt_bind_param($upd, 'ssisi', $nama, $p['role'], $status, $pw, $id);
                mysqli_stmt_execute($upd);
                upLepasTim($conn, $id, $l['role'], $p['role'], $status);
            }
        } else {
            $nikAsli = trim($p['nik']);
            mysqli_stmt_bind_param($ins, 'ssssi', $nikAsli, $nama, $pw, $p['role'], $status);
            mysqli_stmt_execute($ins);
        }
    }
    // Lokal yang tidak punya akses E-Display lagi -> nonaktif (baris & riwayat tetap ada)
    foreach ($lokal as $key => $l) {
        if ($key === '' || isset($pusat[$key]) || (int)$l['status'] === 0) continue;
        $id = (int)$l['id'];
        mysqli_query($conn, "UPDATE users SET status = 0 WHERE id = $id");
        upLepasTim($conn, $id, $l['role'], $l['role'], 0);
    }

    if ($nik === null) return 0;
    $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE nik = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 's', $nik);
    mysqli_stmt_execute($stmt);
    $r = mysqli_fetch_row(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    return $r ? (int)$r[0] : 0;
}

/** Foreman yang turun role / nonaktif melepas anggota timnya; admin/foreman tidak punya foreman. */
function upLepasTim(mysqli $conn, int $id, string $roleLama, string $roleBaru, int $status): void {
    if ($roleLama === 'foreman' && ($roleBaru !== 'foreman' || $status === 0)) {
        mysqli_query($conn, "UPDATE users SET foreman_id = NULL WHERE foreman_id = $id");
    }
    if ($roleBaru === 'admin' || $roleBaru === 'foreman') {
        mysqli_query($conn, "UPDATE users SET foreman_id = NULL WHERE id = $id");
    }
}
