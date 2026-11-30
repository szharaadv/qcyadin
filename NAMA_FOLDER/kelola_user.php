<?php
/**
 * Kelola User — satu tempat mengelola akun GABUNGAN (db_qc_user) untuk QC Product & E-Display QC.
 * Hanya untuk level Admin & Superadmin QC Product.
 *
 *   Superadmin : semua akun; identitas, status akun, reset password, hapus akun (kecuali sendiri),
 *                akses QC Product (level + jabatan) dan akses E-Display (role).
 *   Admin      : akun yang levelnya "user" di semua aplikasi + akun sendiri.
 *                Tambah akun, ubah nama/email, reset password, akses QC Product dengan jabatan
 *                Operator/Foreman. Tidak bisa mengubah akses E-Display, status akun, atau menghapus.
 *
 * Tim foreman E-Display diatur di aplikasi E-Display (Users).
 * Password yang di-set orang lain (akun baru / reset) -> pemilik wajib ganti saat login berikutnya.
 * Level akses & status akun sendiri tidak bisa diubah (mencegah terkunci keluar).
 */
session_start();
if (!isset($_SESSION['status']) || $_SESSION['status'] != "login") {
    header("location:login.php");
    exit();
}
include 'koneksi.php';
include_once 'auth.php';

$level_akses   = level_akses_saat_ini();
$is_superadmin = ($level_akses === 'superadmin');
if (!in_array($level_akses, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    die('<div style="font-family:Arial;padding:40px;text-align:center;color:#7B1D1D;">Akses ditolak. Halaman ini hanya untuk Admin dan Superadmin.<br><br><a href="index.php">Kembali ke Dashboard</a></div>');
}
$my_id = (int)$_SESSION['id_user'];
$ku    = koneksi_user();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

/** Akun + semua aksesnya: ['id_user',...,'akses'=>['qcproduct'=>[...], 'displayqc'=>[...]]] */
function ambil_akun($ku, $id) {
    $stmt = mysqli_prepare($ku, "SELECT id_user, nik, nama_lengkap, email, status, wajib_ganti_password FROM users WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $u = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$u) return null;
    $u['akses'] = [];
    $stmt = mysqli_prepare($ku, "SELECT aplikasi, level_akses, jabatan, aktif FROM user_akses WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $q = mysqli_stmt_get_result($stmt);
    while ($a = mysqli_fetch_assoc($q)) $u['akses'][$a['aplikasi']] = $a;
    mysqli_stmt_close($stmt);
    return $u;
}

/** true kalau akun punya level admin/superadmin di aplikasi mana pun. */
function akun_berlevel_tinggi($akun) {
    foreach ($akun['akses'] as $a) {
        if (in_array($a['level_akses'], ['admin', 'superadmin'], true)) return true;
    }
    return false;
}

/** Superadmin: semua akun. Admin: akun sendiri + akun yang levelnya "user" di semua aplikasi. */
function boleh_ubah($is_superadmin, $my_id, $akun) {
    if ($is_superadmin) return true;
    return (int)$akun['id_user'] === $my_id || !akun_berlevel_tinggi($akun);
}

/** Hanya Superadmin, dan tidak bisa menghapus akun sendiri. */
function boleh_hapus($is_superadmin, $my_id, $akun) {
    return $is_superadmin && (int)$akun['id_user'] !== $my_id;
}

function selesai($tipe, $pesan) {
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
    header('location:kelola_user.php');
    exit();
}

/** Simpan / ubah / hapus satu baris akses. $data null = hapus akses aplikasi itu. */
function simpan_akses($ku, $id, $app, $data) {
    if ($data === null) {
        $stmt = mysqli_prepare($ku, "DELETE FROM user_akses WHERE id_user = ? AND aplikasi = ?");
        mysqli_stmt_bind_param($stmt, 'is', $id, $app);
    } else {
        [$level, $jabatan, $aktif] = $data;
        $stmt = mysqli_prepare($ku,
            "INSERT INTO user_akses (id_user, aplikasi, level_akses, jabatan, aktif) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE level_akses = VALUES(level_akses), jabatan = VALUES(jabatan), aktif = VALUES(aktif)");
        mysqli_stmt_bind_param($stmt, 'isssi', $id, $app, $level, $jabatan, $aktif);
    }
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

// =====================================================================
// PROSES FORM (POST)
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        selesai('danger', 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
    }
    $aksi = $_POST['aksi'] ?? '';

    // ---------- TAMBAH / UBAH ----------
    if ($aksi === 'simpan') {
        $id     = (int)($_POST['id_user'] ?? 0);
        $nik    = trim((string)($_POST['nik'] ?? ''));
        $nama   = trim((string)($_POST['nama_lengkap'] ?? ''));
        $email  = trim((string)($_POST['email'] ?? ''));
        $pw     = (string)($_POST['password'] ?? '');
        $status = ($_POST['status'] ?? '1') === '0' ? 0 : 1;

        // Akses QC Product
        $qc_punya   = isset($_POST['qc_punya']);
        $qc_jabatan = (string)($_POST['qc_jabatan'] ?? '');
        $qc_level   = (string)($_POST['qc_level'] ?? 'user');
        $qc_aktif   = isset($_POST['qc_aktif']) ? 1 : 0;
        // Akses E-Display
        $ed_punya   = isset($_POST['ed_punya']);
        $ed_role    = (string)($_POST['ed_role'] ?? '');
        $ed_aktif   = isset($_POST['ed_aktif']) ? 1 : 0;

        $lama = null;
        if ($id > 0) {
            $lama = ambil_akun($ku, $id);
            if (!$lama) selesai('danger', 'Akun tidak ditemukan.');
            if (!boleh_ubah($is_superadmin, $my_id, $lama)) selesai('danger', 'Anda tidak berhak mengubah akun ini.');
        }
        $is_self = $lama && (int)$lama['id_user'] === $my_id;
        $qcLama  = $lama['akses']['qcproduct'] ?? null;
        $edLama  = $lama['akses']['displayqc'] ?? null;

        // ---- Aturan hak ----
        if ($is_self) {
            // Akses & status akun sendiri tidak bisa diubah dari sini
            $status = (int)$lama['status'];
            $qc_punya = true;
            [$qc_level, $qc_jabatan, $qc_aktif] = [$qcLama['level_akses'], $is_superadmin ? $qc_jabatan : $qcLama['jabatan'], 1];
            if (!$is_superadmin) { $ed_punya = (bool)$edLama; if ($edLama) [$ed_role, $ed_aktif] = [$edLama['jabatan'], (int)$edLama['aktif']]; }
        } elseif (!$is_superadmin) {
            // Admin: hanya akses QC Product level user dgn jabatan Operator/Foreman; E-Display & status akun tetap
            $qc_level = 'user';
            if ($qc_punya && !in_array($qc_jabatan, JABATAN_UNTUK_ADMIN, true)) {
                selesai('danger', 'Admin hanya bisa memberi jabatan Operator atau Foreman.');
            }
            if ($id === 0) $qc_punya = true;          // akun baru dari admin otomatis punya akses QC Product
            $status   = $lama ? (int)$lama['status'] : 1;
            $ed_punya = (bool)$edLama;
            if ($edLama) [$ed_role, $ed_aktif] = [$edLama['jabatan'], (int)$edLama['aktif']];
        }

        $err = [];
        if ($nik === '' || mb_strlen($nik) > 50)    $err[] = 'NIK wajib diisi (maks. 50 karakter).';
        if ($nama === '' || mb_strlen($nama) > 100) $err[] = 'Nama lengkap wajib diisi (maks. 100 karakter).';
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100)) $err[] = 'Format email tidak valid.';
        if ($qc_punya && !isset(DAFTAR_JABATAN[$qc_jabatan])) $err[] = 'Jabatan QC Product tidak valid.';
        if ($qc_punya && !isset(LEVEL_AKSES[$qc_level]))      $err[] = 'Level akses QC Product tidak valid.';
        if ($ed_punya && !isset(DAFTAR_ROLE_DISPLAY[$ed_role])) $err[] = 'Role E-Display tidak valid.';
        if (($id === 0 || $pw !== '') && mb_strlen($pw) < PASSWORD_MIN_LENGTH) {
            $err[] = 'Password minimal ' . PASSWORD_MIN_LENGTH . ' karakter.';
        }
        $stmt = mysqli_prepare($ku, "SELECT id_user FROM users WHERE nik = ? AND id_user <> ?");
        mysqli_stmt_bind_param($stmt, 'si', $nik, $id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) > 0) {
            $err[] = $id === 0 ? "NIK $nik sudah terdaftar. Gunakan tombol Ubah pada akun tersebut untuk menambah aksesnya."
                               : "NIK $nik sudah dipakai akun lain.";
        }
        mysqli_stmt_close($stmt);
        if ($err) selesai('danger', implode(' ', $err));

        $email_db = ($email === '') ? null : $email;
        // Password di-set orang lain -> pemilik wajib ganti saat login berikutnya
        $wajib = $is_self ? 0 : 1;

        mysqli_begin_transaction($ku);
        try {
            if ($id === 0) {
                $hash = password_hash($pw, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($ku,
                    "INSERT INTO users (nik, nama_lengkap, email, password, status, wajib_ganti_password) VALUES (?, ?, ?, ?, ?, 1)");
                mysqli_stmt_bind_param($stmt, 'ssssi', $nik, $nama, $email_db, $hash, $status);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $id = mysqli_insert_id($ku);
            } elseif ($pw !== '') {
                $hash = password_hash($pw, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($ku,
                    "UPDATE users SET nik = ?, nama_lengkap = ?, email = ?, status = ?, password = ?, wajib_ganti_password = ? WHERE id_user = ?");
                mysqli_stmt_bind_param($stmt, 'sssisii', $nik, $nama, $email_db, $status, $hash, $wajib, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                $stmt = mysqli_prepare($ku, "UPDATE users SET nik = ?, nama_lengkap = ?, email = ?, status = ? WHERE id_user = ?");
                mysqli_stmt_bind_param($stmt, 'sssii', $nik, $nama, $email_db, $status, $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            simpan_akses($ku, $id, 'qcproduct', $qc_punya ? [$qc_level, $qc_jabatan, $qc_aktif] : null);
            if ($is_superadmin) {
                // Level E-Display mengikuti role: admin -> admin, lainnya -> user
                simpan_akses($ku, $id, 'displayqc', $ed_punya ? [$ed_role === 'admin' ? 'admin' : 'user', $ed_role, $ed_aktif] : null);
            }
            mysqli_commit($ku);
        } catch (mysqli_sql_exception $ex) {
            mysqli_rollback($ku);
            selesai('danger', 'Gagal menyimpan ke database: ' . $ex->getMessage());
        }

        if ($is_self) {
            $_SESSION['nik']          = $nik;
            $_SESSION['nama_lengkap'] = $nama;
            if ($is_superadmin) $_SESSION['role'] = $qc_jabatan;
        }
        $info = $lama ? "Akun $nama ($nik) berhasil diperbarui." : "Akun $nama ($nik) berhasil ditambahkan.";
        if ($pw !== '') $info .= $is_self ? ' Password sudah diganti.' : ' Password sudah di-set; pemilik akun wajib menggantinya saat login berikutnya.';
        selesai('success', $info);
    }

    // ---------- HAPUS ----------
    if ($aksi === 'hapus') {
        $id   = (int)($_POST['id_user'] ?? 0);
        $akun = ambil_akun($ku, $id);
        if (!$akun) selesai('danger', 'Akun tidak ditemukan.');
        if (!boleh_hapus($is_superadmin, $my_id, $akun)) {
            selesai('danger', 'Hanya Superadmin yang bisa menghapus akun, dan akun sendiri tidak bisa dihapus.');
        }
        try {
            $stmt = mysqli_prepare($ku, "DELETE FROM users WHERE id_user = ?");   // akses ikut terhapus (CASCADE)
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } catch (mysqli_sql_exception $ex) {
            selesai('danger', 'Gagal menghapus: ' . $ex->getMessage());
        }
        selesai('success', "Akun {$akun['nama_lengkap']} ({$akun['nik']}) sudah dihapus dari semua aplikasi. Riwayat datanya di masing-masing aplikasi tetap tersimpan.");
    }

    selesai('danger', 'Aksi tidak dikenal.');
}

// =====================================================================
// DATA UNTUK TAMPILAN
// =====================================================================
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$akun = [];
$q = mysqli_query($ku, "SELECT id_user, nik, nama_lengkap, email, status, wajib_ganti_password FROM users");
while ($r = mysqli_fetch_assoc($q)) { $r['akses'] = []; $akun[(int)$r['id_user']] = $r; }
$q = mysqli_query($ku, "SELECT id_user, aplikasi, level_akses, jabatan, aktif FROM user_akses");
while ($a = mysqli_fetch_assoc($q)) if (isset($akun[(int)$a['id_user']])) $akun[(int)$a['id_user']]['akses'][$a['aplikasi']] = $a;

$urutLevel = ['superadmin' => 0, 'admin' => 1, 'user' => 2];
uasort($akun, function ($a, $b) use ($urutLevel) {
    $la = $urutLevel[$a['akses']['qcproduct']['level_akses'] ?? 'user'] + (isset($a['akses']['qcproduct']) ? 0 : 3);
    $lb = $urutLevel[$b['akses']['qcproduct']['level_akses'] ?? 'user'] + (isset($b['akses']['qcproduct']) ? 0 : 3);
    return [$la, $a['nama_lengkap']] <=> [$lb, $b['nama_lengkap']];
});

$jumlah = ['superadmin' => 0, 'admin' => 0, 'user' => 0, 'displayqc' => 0, 'wajib' => 0];
foreach ($akun as $u) {
    if (isset($u['akses']['qcproduct'])) $jumlah[$u['akses']['qcproduct']['level_akses']]++;
    if (isset($u['akses']['displayqc'])) $jumlah['displayqc']++;
    if ((int)$u['wajib_ganti_password'] === 1) $jumlah['wajib']++;
}

$tugas_level = [
    'superadmin' => ['ikon' => 'fa-crown', 'tugas' => [
        'Kelola semua akun QC Product & E-Display',
        'Mengatur level, jabatan & role siapa pun',
        'Aktif/nonaktifkan, reset password & hapus akun',
        'Monitoring approval semua modul, Batch PDF & export',
    ]],
    'admin' => ['ikon' => 'fa-user-shield', 'tugas' => [
        'Tambah & ubah akun Operator / Foreman QC Product',
        'Reset password akun level User',
        'Batch PDF & export data',
        'Approval sesuai jabatan (mis. Supervisor)',
    ]],
    'user' => ['ikon' => 'fa-user', 'tugas' => [
        'Input data sesuai area jabatan (Test Running / Final Inspection / Packing)',
        'Approval sesuai jabatan (Foreman)',
        'Tidak bisa mengelola akun',
    ]],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola User - QC Product</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --maroon: #7B1D1D; --maroon-dk: #5a1414; --maroon-lt: #a83232; --maroon-xlt: #f5e6e6; }
        body { background-color: #ebebeb; font-family: 'Segoe UI', sans-serif; font-size: 13px; }
        .top-navbar {
            background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 60%, var(--maroon-lt) 100%);
            padding: 10px 24px; box-shadow: 0 4px 15px rgba(123,29,29,0.25); margin-bottom: 16px;
            position: sticky; top: 0; z-index: 1000;
        }
        .nav-btn { font-size: 12px; font-weight: 600; border-radius: 6px; padding: 6px 14px;
            border: 1.5px solid rgba(255,255,255,0.4); background: rgba(255,255,255,0.15); color: #fff; }
        .nav-btn:hover { background: #fff; color: var(--maroon); }
        .user-pill { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.25);
            border-radius: 8px; padding: 5px 12px; display: flex; align-items: center; gap: 8px; color: #fff; }
        .user-pill .user-name { font-size: 12px; font-weight: 700; }
        .lvl-badge { font-size: 10px; font-weight: 700; padding: 3px 8px; border-radius: 4px;
            text-transform: uppercase; letter-spacing: .5px; display: inline-block; }
        .lvl-superadmin { background: #f5c518; color: #3d1010; }
        .lvl-admin      { background: var(--maroon); color: #fff; }
        .lvl-user       { background: #e2e3e5; color: #41464b; }
        .app-tag { font-size: 11px; display: block; color: #555; }
        .page-card { border: none; border-radius: 12px; box-shadow: 0 2px 12px rgba(123,29,29,0.1); }
        .page-card > .card-header { background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 60%, var(--maroon-lt) 100%);
            color: #fff; border-radius: 12px 12px 0 0; }
        .level-card { border: none; border-left: 4px solid var(--maroon); border-radius: 10px; height: 100%; }
        .level-card.superadmin { border-left-color: #f5c518; }
        .level-card.user       { border-left-color: #adb5bd; }
        .level-card.displayqc  { border-left-color: #0d6efd; }
        .level-card ul { padding-left: 18px; margin-bottom: 0; font-size: 12px; color: #444; }
        .level-card .jumlah { font-size: 22px; font-weight: 800; color: var(--maroon); line-height: 1; }
        .table-user th { background: var(--maroon-xlt); color: var(--maroon-dk); font-size: 12px; white-space: nowrap; }
        .table-user td { vertical-align: middle; font-size: 12.5px; }
        .btn-maroon { background: var(--maroon); color: #fff; font-weight: 600; }
        .btn-maroon:hover { background: var(--maroon-dk); color: #fff; }
        .row-self { background: #fffbea; }
        .row-off  { opacity: .55; }
        .akses-box { border: 1px solid #e3e3e3; border-radius: 8px; padding: 10px 12px; margin-bottom: 10px; }
        .akses-box .judul { font-weight: 700; font-size: 12px; color: var(--maroon-dk); }
        .akses-box.terkunci { background: #f7f7f7; }
        .filter-tabs .btn { font-size: 12px; }
    </style>
</head>
<body>

<div class="top-navbar d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn nav-btn"><i class="fa-solid fa-arrow-left me-1"></i>Dashboard</a>
        <span class="text-white fw-bold ms-2" style="letter-spacing:1px;"><i class="fa-solid fa-users-gear me-1"></i>KELOLA USER</span>
        <span class="badge bg-light text-dark ms-1" style="font-size:10px;">QC Product + E-Display QC</span>
    </div>
    <div class="d-flex align-items-center gap-2">
        <div class="user-pill">
            <i class="fa-solid fa-user-gear opacity-75"></i>
            <span class="user-name"><?php echo e($_SESSION['nama_lengkap']); ?></span>
            <span class="lvl-badge lvl-<?php echo e($level_akses); ?>"><?php echo e(label_level($level_akses)); ?></span>
        </div>
        <a href="ganti_password.php" class="btn nav-btn" title="Ganti Password"><i class="fa-solid fa-key"></i></a>
        <a href="logout.php" class="btn nav-btn" onclick="return confirm('Yakin ingin keluar?')">
            <i class="fa-solid fa-right-from-bracket me-1"></i>LOG OUT
        </a>
    </div>
</div>

<div class="container-fluid pb-4" style="max-width:1500px;">

    <?php if ($flash): ?>
    <div class="alert alert-<?php echo e($flash['tipe']); ?> alert-dismissible fade show py-2" role="alert">
        <?php echo e($flash['pesan']); ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
    <?php endif; ?>

    <!-- Pembagian hak akses -->
    <div class="row g-3 mb-3">
        <?php foreach ($tugas_level as $lv => $info): ?>
        <div class="col-md-3">
            <div class="card level-card <?php echo e($lv); ?> shadow-sm">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="lvl-badge lvl-<?php echo e($lv); ?>"><i class="fa-solid <?php echo e($info['ikon']); ?> me-1"></i><?php echo e(label_level($lv)); ?> QC Product</span>
                        <div class="text-end"><div class="jumlah"><?php echo (int)$jumlah[$lv]; ?></div><small class="text-muted">akun</small></div>
                    </div>
                    <ul><?php foreach ($info['tugas'] as $t): ?><li><?php echo e($t); ?></li><?php endforeach; ?></ul>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <div class="col-md-3">
            <div class="card level-card displayqc shadow-sm">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="lvl-badge" style="background:#0d6efd;color:#fff;"><i class="fa-solid fa-tv me-1"></i>E-Display QC</span>
                        <div class="text-end"><div class="jumlah" style="color:#0d6efd;"><?php echo (int)$jumlah['displayqc']; ?></div><small class="text-muted">akun</small></div>
                    </div>
                    <ul>
                        <li>Role: Admin (Manager), Foreman, QC Staff, Operator</li>
                        <li>Akses & role diatur Superadmin di sini</li>
                        <li>Tim foreman diatur di E-Display (menu Users)</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <?php if ($jumlah['wajib'] > 0): ?>
    <div class="alert alert-warning py-2" style="font-size:12px;">
        <i class="fa-solid fa-shield-halved me-1"></i>
        <strong><?php echo (int)$jumlah['wajib']; ?> akun wajib ganti password</strong> saat login berikutnya
        (akun baru, password di-reset, atau hasil penggabungan akun).
    </div>
    <?php endif; ?>

    <!-- Daftar akun -->
    <div class="card page-card">
        <div class="card-header py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h6 class="m-0 fw-bold"><i class="fa-solid fa-address-book me-2"></i>DAFTAR AKUN (<?php echo count($akun); ?>)</h6>
            <div class="d-flex gap-2 flex-wrap">
                <div class="btn-group btn-group-sm filter-tabs" role="group">
                    <button type="button" class="btn btn-light active" data-filter="">Semua</button>
                    <button type="button" class="btn btn-light" data-filter="qc">QC Product</button>
                    <button type="button" class="btn btn-light" data-filter="ed">E-Display</button>
                </div>
                <input type="search" id="cariUser" class="form-control form-control-sm" placeholder="Cari NIK / nama / jabatan..." style="min-width:220px;">
                <button type="button" class="btn btn-sm btn-light fw-bold" onclick="bukaForm(null)" style="color:var(--maroon); white-space:nowrap;">
                    <i class="fa-solid fa-user-plus me-1"></i>Tambah User
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
            <table class="table table-hover table-user mb-0">
                <thead>
                    <tr>
                        <th style="width:40px;">No</th>
                        <th>NIK</th>
                        <th>Nama Lengkap</th>
                        <th>Email</th>
                        <th>QC Product</th>
                        <th>E-Display QC</th>
                        <th>Status Akun</th>
                        <th style="width:150px;" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody id="tbodyUser">
                <?php $no = 0; foreach ($akun as $u):
                    $no++;
                    $is_self    = ((int)$u['id_user'] === $my_id);
                    $bisa_ubah  = boleh_ubah($is_superadmin, $my_id, $u);
                    $bisa_hapus = boleh_hapus($is_superadmin, $my_id, $u);
                    $qc = $u['akses']['qcproduct'] ?? null;
                    $ed = $u['akses']['displayqc'] ?? null;
                    $data_js = [
                        'id_user' => (int)$u['id_user'], 'nik' => $u['nik'], 'nama_lengkap' => $u['nama_lengkap'],
                        'email' => $u['email'] ?? '', 'status' => (int)$u['status'], 'self' => $is_self,
                        'qc' => $qc ? ['level' => $qc['level_akses'], 'jabatan' => $qc['jabatan'], 'aktif' => (int)$qc['aktif']] : null,
                        'ed' => $ed ? ['role' => $ed['jabatan'], 'aktif' => (int)$ed['aktif']] : null,
                    ];
                ?>
                    <tr class="<?php echo $is_self ? 'row-self' : ''; ?> <?php echo (int)$u['status'] === 1 ? '' : 'row-off'; ?>"
                        data-qc="<?php echo $qc ? '1' : '0'; ?>" data-ed="<?php echo $ed ? '1' : '0'; ?>">
                        <td class="text-muted"><?php echo $no; ?></td>
                        <td class="fw-bold"><?php echo e($u['nik']); ?></td>
                        <td><?php echo e($u['nama_lengkap']); ?><?php if ($is_self): ?> <span class="badge bg-warning text-dark">Anda</span><?php endif; ?></td>
                        <td><?php echo $u['email'] ? e($u['email']) : '<span class="text-muted">-</span>'; ?></td>
                        <td>
                            <?php if ($qc): ?>
                                <span class="lvl-badge lvl-<?php echo e($qc['level_akses']); ?>"><?php echo e(label_level($qc['level_akses'])); ?></span>
                                <span class="app-tag"><?php echo e(label_jabatan($qc['jabatan'])); ?><?php echo (int)$qc['aktif'] ? '' : ' · <span class="text-danger">nonaktif</span>'; ?></span>
                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ed): ?>
                                <span class="app-tag"><i class="fa-solid fa-tv me-1 text-primary"></i><?php echo e(label_role_display($ed['jabatan'])); ?><?php echo (int)$ed['aktif'] ? '' : ' · <span class="text-danger">nonaktif</span>'; ?></span>
                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                        <td>
                            <?php echo (int)$u['status'] === 1 ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Nonaktif</span>'; ?>
                            <?php if ((int)$u['wajib_ganti_password'] === 1): ?>
                                <span class="badge bg-warning text-dark" title="Harus ganti password saat login berikutnya"><i class="fa-solid fa-key"></i> wajib ganti</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <?php if ($bisa_ubah): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick='bukaForm(<?php echo e(json_encode($data_js)); ?>)'>
                                <i class="fa-solid fa-pen-to-square me-1"></i>Ubah
                            </button>
                            <?php endif; ?>
                            <?php if ($bisa_hapus): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick='hapusUser(<?php echo (int)$u['id_user']; ?>, <?php echo e(json_encode($u['nama_lengkap'] . ' (' . $u['nik'] . ')')); ?>)'>
                                <i class="fa-solid fa-trash"></i>
                            </button>
                            <?php endif; ?>
                            <?php if (!$bisa_ubah && !$bisa_hapus): ?>
                            <span class="text-muted" style="font-size:11px;"><i class="fa-solid fa-lock me-1"></i>Hanya Superadmin</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH / UBAH -->
<div class="modal fade" id="modalUser" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="POST" action="kelola_user.php" autocomplete="off">
            <div class="modal-header py-2" style="background:var(--maroon); color:#fff;">
                <h6 class="modal-title fw-bold" id="judulForm">Tambah User</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_user" id="f_id" value="0">

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">NIK <span class="text-danger">*</span></label>
                        <input type="text" name="nik" id="f_nik" class="form-control form-control-sm" maxlength="50" required>
                        <div class="form-text">Dipakai untuk login di semua aplikasi QC.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Status Akun</label>
                        <select name="status" id="f_status" class="form-select form-select-sm">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif (tidak bisa login ke aplikasi mana pun)</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama_lengkap" id="f_nama" class="form-control form-control-sm" maxlength="100" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold mb-1">Email</label>
                        <input type="email" name="email" id="f_email" class="form-control form-control-sm" maxlength="100" placeholder="nama@yanmar.com">
                    </div>
                </div>

                <hr class="my-3">
                <div class="row g-2">
                    <div class="col-md-6">
                        <div class="akses-box" id="box_qc">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="qc_punya" id="f_qc_punya">
                                <label class="form-check-label judul" for="f_qc_punya"><i class="fa-solid fa-clipboard-check me-1"></i>Akses QC Product</label>
                            </div>
                            <label class="form-label mb-1" style="font-size:12px;">Jabatan</label>
                            <select name="qc_jabatan" id="f_qc_jabatan" class="form-select form-select-sm mb-2">
                                <?php foreach (DAFTAR_JABATAN as $key => $label): ?>
                                <option value="<?php echo e($key); ?>" data-admin-ok="<?php echo in_array($key, JABATAN_UNTUK_ADMIN, true) ? '1' : '0'; ?>"><?php echo e($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label class="form-label mb-1" style="font-size:12px;">Level Akses</label>
                            <select name="qc_level" id="f_qc_level" class="form-select form-select-sm mb-2">
                                <?php foreach (LEVEL_AKSES as $key => $label): ?>
                                <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-check" style="font-size:12px;">
                                <input class="form-check-input" type="checkbox" name="qc_aktif" id="f_qc_aktif" checked>
                                <label class="form-check-label" for="f_qc_aktif">Akses aktif</label>
                            </div>
                            <div class="form-text" id="f_qc_note"></div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="akses-box" id="box_ed">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" name="ed_punya" id="f_ed_punya">
                                <label class="form-check-label judul" for="f_ed_punya"><i class="fa-solid fa-tv me-1"></i>Akses E-Display QC</label>
                            </div>
                            <label class="form-label mb-1" style="font-size:12px;">Role</label>
                            <select name="ed_role" id="f_ed_role" class="form-select form-select-sm mb-2">
                                <?php foreach (DAFTAR_ROLE_DISPLAY as $key => $label): ?>
                                <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-check" style="font-size:12px;">
                                <input class="form-check-input" type="checkbox" name="ed_aktif" id="f_ed_aktif" checked>
                                <label class="form-check-label" for="f_ed_aktif">Akses aktif</label>
                            </div>
                            <div class="form-text" id="f_ed_note">Tim foreman diatur di E-Display (menu Users).</div>
                        </div>
                    </div>
                </div>

                <div class="mb-1">
                    <label class="form-label fw-semibold mb-1" id="f_pw_label">Password <span class="text-danger">*</span></label>
                    <div class="input-group input-group-sm">
                        <input type="password" name="password" id="f_pw" class="form-control" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" autocomplete="new-password">
                        <button type="button" class="btn btn-outline-secondary" onclick="togglePw()" tabindex="-1"><i class="fa-solid fa-eye" id="f_pw_icon"></i></button>
                    </div>
                    <div class="form-text" id="f_pw_note"></div>
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-maroon"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- FORM HAPUS (tersembunyi) -->
<form method="POST" action="kelola_user.php" id="formHapus" class="d-none">
    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
    <input type="hidden" name="aksi" value="hapus">
    <input type="hidden" name="id_user" id="hapus_id" value="0">
</form>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
const IS_SUPERADMIN = <?php echo $is_superadmin ? 'true' : 'false'; ?>;
const PW_MIN = <?php echo PASSWORD_MIN_LENGTH; ?>;
let modalUser = null;
const el = id => document.getElementById(id);

function aturKotak(prefix, terkunci) {
    const box = el('box_' + prefix);
    box.classList.toggle('terkunci', terkunci);
    box.querySelectorAll('input, select').forEach(x => x.disabled = terkunci);
}
function aturIsiQc() {
    const punya = el('f_qc_punya').checked;
    ['f_qc_jabatan', 'f_qc_level', 'f_qc_aktif'].forEach(id => { if (!el(id).dataset.kunci) el(id).disabled = !punya; });
}
function aturIsiEd() {
    const punya = el('f_ed_punya').checked;
    ['f_ed_role', 'f_ed_aktif'].forEach(id => { if (!el('box_ed').classList.contains('terkunci')) el(id).disabled = !punya; });
}

function bukaForm(u) {
    const baru = !u, self = !!(u && u.self);
    el('judulForm').textContent = baru ? 'Tambah User' : 'Ubah User: ' + u.nama_lengkap;
    el('f_id').value    = baru ? 0 : u.id_user;
    el('f_nik').value   = baru ? '' : u.nik;
    el('f_nama').value  = baru ? '' : u.nama_lengkap;
    el('f_email').value = baru ? '' : (u.email || '');
    el('f_status').value = baru ? '1' : String(u.status);
    el('f_status').disabled = !IS_SUPERADMIN || self;

    // ---- QC Product ----
    const qc = baru ? null : u.qc;
    el('f_qc_punya').checked = baru ? true : !!qc;
    el('f_qc_jabatan').value = qc ? qc.jabatan : 'operator_test';
    el('f_qc_level').value   = qc ? qc.level : 'user';
    el('f_qc_aktif').checked = qc ? !!qc.aktif : true;
    aturKotak('qc', false);
    ['f_qc_jabatan', 'f_qc_level', 'f_qc_aktif', 'f_qc_punya'].forEach(id => delete el(id).dataset.kunci);
    [...el('f_qc_jabatan').options].forEach(o => o.disabled = !IS_SUPERADMIN && !self && o.dataset.adminOk !== '1');
    let catatan = '';
    if (self) {
        // Akses sendiri tidak bisa diubah (kecuali jabatan untuk Superadmin)
        ['f_qc_punya', 'f_qc_level', 'f_qc_aktif'].concat(IS_SUPERADMIN ? [] : ['f_qc_jabatan'])
            .forEach(id => { el(id).disabled = true; el(id).dataset.kunci = '1'; });
        catatan = 'Level & akses akun sendiri tidak bisa diubah.';
    } else if (!IS_SUPERADMIN) {
        el('f_qc_level').value = 'user';
        ['f_qc_level'].forEach(id => { el(id).disabled = true; el(id).dataset.kunci = '1'; });
        if (baru) { el('f_qc_punya').disabled = true; el('f_qc_punya').dataset.kunci = '1'; }
        catatan = 'Admin hanya bisa memberi level User dengan jabatan Operator/Foreman.';
    }
    el('f_qc_note').textContent = catatan;
    aturIsiQc();

    // ---- E-Display ----
    const ed = baru ? null : u.ed;
    el('f_ed_punya').checked = !!ed;
    el('f_ed_role').value    = ed ? ed.role : 'qc';
    el('f_ed_aktif').checked = ed ? !!ed.aktif : true;
    aturKotak('ed', !IS_SUPERADMIN);
    el('f_ed_note').textContent = IS_SUPERADMIN
        ? 'Tim foreman diatur di E-Display (menu Users).'
        : 'Akses E-Display hanya bisa diubah Superadmin.';
    aturIsiEd();

    // ---- Password ----
    const pw = el('f_pw');
    pw.value = ''; pw.type = 'password'; pw.required = baru;
    el('f_pw_label').innerHTML = baru ? 'Password <span class="text-danger">*</span>' : (self ? 'Password Baru' : 'Reset Password');
    el('f_pw_note').textContent = baru
        ? 'Minimal ' + PW_MIN + ' karakter. Pemilik akun wajib menggantinya saat login pertama.'
        : (self ? 'Kosongkan jika tidak ingin mengganti password.'
                : 'Kosongkan jika tidak di-reset. Kalau di-reset, pemilik akun wajib menggantinya saat login berikutnya.');

    if (!modalUser) modalUser = new bootstrap.Modal(el('modalUser'));
    modalUser.show();
}

el('f_qc_punya').addEventListener('change', aturIsiQc);
el('f_ed_punya').addEventListener('change', aturIsiEd);

function togglePw() {
    const pw = el('f_pw'), icon = el('f_pw_icon');
    pw.type = pw.type === 'password' ? 'text' : 'password';
    icon.className = pw.type === 'password' ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash';
}

function hapusUser(id, label) {
    if (!confirm('Hapus akun ' + label + ' dari SEMUA aplikasi?\n\nAkun tidak bisa login lagi dan tidak bisa dikembalikan.\nRiwayat data di masing-masing aplikasi tetap tersimpan.')) return;
    el('hapus_id').value = id;
    el('formHapus').submit();
}

// Filter & cari
let filterApp = '';
function terapkanFilter() {
    const kata = el('cariUser').value.toLowerCase().trim();
    document.querySelectorAll('#tbodyUser tr').forEach(tr => {
        const cocokApp = !filterApp || tr.dataset[filterApp] === '1';
        tr.style.display = cocokApp && tr.textContent.toLowerCase().includes(kata) ? '' : 'none';
    });
}
el('cariUser').addEventListener('input', terapkanFilter);
document.querySelectorAll('.filter-tabs .btn').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.filter-tabs .btn').forEach(x => x.classList.remove('active'));
    b.classList.add('active');
    filterApp = b.dataset.filter;
    terapkanFilter();
}));
</script>
</body>
</html>
