<?php
/**
 * QC Yadin — kode bersama portal & modul.
 *
 * Akun ada di database gabungan `db_qc_user` (lihat database/):
 *   users       : nik, nama_lengkap, email, password (hash), status, wajib_ganti_password
 *   user_akses  : (id_user, aplikasi) -> level_akses, jabatan/role, aktif
 *   tiket_masuk : tiket sekali pakai dari portal ke modul (hanya hash yang disimpan)
 *
 * Alur: login sekali di portal/ -> portal membuat TIKET untuk modul yang dipilih ->
 * modul (QCproduct/masuk.php, displayqc/auth/masuk.php) menukar tiket itu dengan sesi
 * modulnya sendiri. Tiket berlaku 60 detik, hanya untuk satu modul, dan hanya sekali.
 *
 * Nanti hub One Yadin (IT) cukup menggantikan langkah login di portal; modul tidak berubah.
 */

const QY_APLIKASI = [
    'qcproduct' => [
        'nama'  => 'QC Product',
        'desc'  => 'Checksheet Test Running, Final Inspection, Packing & approval',
        'ikon'  => 'fa-clipboard-check',
        'masuk' => 'QCproduct/masuk.php',        // relatif dari root qcyadin
    ],
    'displayqc' => [
        'nama'  => 'E-Display QC',
        'desc'  => 'Display, order sampling, absensi & overtime',
        'ikon'  => 'fa-tv',
        'masuk' => 'displayqc/auth/masuk.php',
    ],
];

const QY_TIKET_DETIK   = 60;
const QY_PW_MIN        = 6;
const QY_SESI_PORTAL   = 'QCYADINSESSID';
// Nama cookie sesi tiap modul (lihat .htaccess / .user.ini di modul) -> dihapus saat logout portal
const QY_SESI_MODUL    = ['QCPRODUCTSESSID', 'DISPLAYQCSESSID'];

/** Pengaturan koneksi db_qc_user dari shared/config.php (lihat config.example.php). */
function qy_config(): array {
    static $c = null;
    if ($c === null) {
        $f = __DIR__ . '/config.php';
        $c = is_file($f) ? (include $f) : [];
        if (!is_array($c)) $c = [];
    }
    return $c;
}

/** Koneksi ke db_qc_user. */
function qy_db(): mysqli {
    static $k = null;
    if ($k === null) {
        $d = qy_config()['db_user'] ?? [];
        $k = mysqli_connect($d['host'] ?? 'localhost', $d['user'] ?? 'root', $d['pass'] ?? '', $d['name'] ?? 'db_qc_user');
        if (!$k) die('Koneksi ke database akun (db_qc_user) gagal: ' . mysqli_connect_error());
        mysqli_set_charset($k, 'utf8mb4');
    }
    return $k;
}

/** Akun berdasarkan NIK (atau null). */
function qy_akun_nik(string $nik): ?array {
    $s = mysqli_prepare(qy_db(), "SELECT id_user, nik, nama_lengkap, email, password, status, wajib_ganti_password FROM users WHERE nik = ? LIMIT 1");
    mysqli_stmt_bind_param($s, 's', $nik);
    mysqli_stmt_execute($s);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    mysqli_stmt_close($s);
    return $r ?: null;
}

/** Akun berdasarkan id (atau null). */
function qy_akun_id(int $id): ?array {
    $s = mysqli_prepare(qy_db(), "SELECT id_user, nik, nama_lengkap, email, password, status, wajib_ganti_password FROM users WHERE id_user = ? LIMIT 1");
    mysqli_stmt_bind_param($s, 'i', $id);
    mysqli_stmt_execute($s);
    $r = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    mysqli_stmt_close($s);
    return $r ?: null;
}

/**
 * Aplikasi yang AKTIF untuk akun ini (urut sesuai QY_APLIKASI).
 * @return array<string,array{level_akses:string,jabatan:string}>
 */
function qy_akses_aktif(int $idUser): array {
    $s = mysqli_prepare(qy_db(),
        "SELECT a.aplikasi, a.level_akses, a.jabatan
           FROM user_akses a JOIN users u ON u.id_user = a.id_user
          WHERE a.id_user = ? AND a.aktif = 1 AND u.status = 1");
    mysqli_stmt_bind_param($s, 'i', $idUser);
    mysqli_stmt_execute($s);
    $q = mysqli_stmt_get_result($s);
    $ada = [];
    while ($r = mysqli_fetch_assoc($q)) $ada[$r['aplikasi']] = $r;
    mysqli_stmt_close($s);
    $urut = [];
    foreach (array_keys(QY_APLIKASI) as $app) if (isset($ada[$app])) $urut[$app] = $ada[$app];
    return $urut;
}

/** Buat tiket masuk sekali pakai untuk satu modul. Mengembalikan token (hanya hash-nya yang disimpan). */
function qy_buat_tiket(int $idUser, string $app): string {
    $token = bin2hex(random_bytes(32));
    $hash  = hash('sha256', $token);
    $ip    = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    $detik = QY_TIKET_DETIK;
    $s = mysqli_prepare(qy_db(),
        "INSERT INTO tiket_masuk (token_hash, id_user, aplikasi, expires_at, ip) VALUES (?, ?, ?, NOW() + INTERVAL ? SECOND, ?)");
    mysqli_stmt_bind_param($s, 'sisis', $hash, $idUser, $app, $detik, $ip);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
    // Bersihkan tiket lama supaya tabel tidak menumpuk
    mysqli_query(qy_db(), "DELETE FROM tiket_masuk WHERE expires_at < NOW() - INTERVAL 1 DAY");
    return $token;
}

/**
 * Tukar tiket dengan data akun untuk modul $app. Tiket langsung hangus (sekali pakai).
 * @return array|null akun + ['level_akses','jabatan','jumlah_aplikasi'] atau null kalau tiket tidak sah.
 */
function qy_pakai_tiket(string $token, string $app): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $hash = hash('sha256', $token);
    $db   = qy_db();
    $s = mysqli_prepare($db,
        "UPDATE tiket_masuk SET used_at = NOW()
          WHERE token_hash = ? AND aplikasi = ? AND used_at IS NULL AND expires_at > NOW()");
    mysqli_stmt_bind_param($s, 'ss', $hash, $app);
    mysqli_stmt_execute($s);
    $ok = mysqli_stmt_affected_rows($s) === 1;
    mysqli_stmt_close($s);
    if (!$ok) return null;

    $s = mysqli_prepare($db, "SELECT id_user FROM tiket_masuk WHERE token_hash = ?");
    mysqli_stmt_bind_param($s, 's', $hash);
    mysqli_stmt_execute($s);
    $id = (int)(mysqli_fetch_row(mysqli_stmt_get_result($s))[0] ?? 0);
    mysqli_stmt_close($s);

    $akun  = qy_akun_id($id);
    $akses = $akun ? qy_akses_aktif($id) : [];
    if (!$akun || !isset($akses[$app])) return null;   // akses dicabut sejak tiket dibuat
    unset($akun['password']);
    return $akun + [
        'level_akses'     => $akses[$app]['level_akses'],
        'jabatan'         => $akses[$app]['jabatan'],
        'jumlah_aplikasi' => count($akses),
    ];
}

/** Mulai sesi PORTAL (nama cookie sendiri, terpisah dari sesi modul). */
function qy_sesi_portal(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(QY_SESI_PORTAL);
        session_start();
    }
}

function qy_e($s): string { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

function qy_csrf(): string {
    if (empty($_SESSION['qy_csrf'])) $_SESSION['qy_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['qy_csrf'];
}
function qy_csrf_cek(): bool {
    return !empty($_SESSION['qy_csrf']) && hash_equals($_SESSION['qy_csrf'], (string)($_POST['csrf'] ?? ''));
}
