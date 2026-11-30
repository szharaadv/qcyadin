<?php
/**
 * Ganti Password — untuk semua user yang sedang login (superadmin, admin, user).
 * Password lama wajib diisi; password baru disimpan terenkripsi (bcrypt) di db_qc_user,
 * jadi berlaku juga untuk aplikasi lain yang memakai akun gabungan (E-Display QC).
 *
 * Juga dipakai untuk WAJIB GANTI PASSWORD (akun baru / password di-reset admin /
 * hasil migrasi): selama belum diganti, halaman lain tidak bisa dibuka.
 */
session_start();
if (!isset($_SESSION['status']) || !in_array($_SESSION['status'], ['login', 'wajib_ganti'], true)) {
    header("location:login.php");
    exit();
}
include 'koneksi.php';
include_once 'auth.php';

$akun        = akses_saya();
$level_akses = $akun['level_akses'];
$my_id       = (int)$_SESSION['id_user'];
$wajib       = (int)$akun['wajib_ganti_password'] === 1;
$ku          = koneksi_user();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

$pesan = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lama    = (string)($_POST['password_lama'] ?? '');
    $baru    = (string)($_POST['password_baru'] ?? '');
    $ulangi  = (string)($_POST['password_ulangi'] ?? '');

    $stmt = mysqli_prepare($ku, "SELECT password FROM users WHERE id_user = ?");
    mysqli_stmt_bind_param($stmt, 'i', $my_id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $tersimpan);
    $ada = mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);

    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $pesan = ['danger', 'Sesi formulir kedaluwarsa. Silakan coba lagi.'];
    } elseif (!$ada) {
        $pesan = ['danger', 'Akun tidak ditemukan. Silakan login ulang.'];
    } elseif (!password_cocok($lama, $tersimpan)) {
        $pesan = ['danger', 'Password lama salah.'];
    } elseif (mb_strlen($baru) < PASSWORD_MIN_LENGTH) {
        $pesan = ['danger', 'Password baru minimal ' . PASSWORD_MIN_LENGTH . ' karakter.'];
    } elseif ($baru !== $ulangi) {
        $pesan = ['danger', 'Ulangi password baru tidak sama.'];
    } elseif (hash_equals($lama, $baru)) {
        $pesan = ['danger', 'Password baru harus berbeda dari password lama.'];
    } else {
        $hash = password_hash($baru, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($ku, "UPDATE users SET password = ?, wajib_ganti_password = 0 WHERE id_user = ?");
        mysqli_stmt_bind_param($stmt, 'si', $hash, $my_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if ($wajib) {
            // Selesai wajib ganti password -> boleh masuk dashboard
            $_SESSION['status'] = 'login';
            header('location:index.php');
            exit();
        }
        $pesan = ['success', 'Password berhasil diganti. Gunakan password baru saat login berikutnya.'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ganti Password - QC Product</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --maroon: #7B1D1D; --maroon-dk: #5a1414; --maroon-lt: #a83232; }
        body { background-color: #ebebeb; font-family: 'Segoe UI', sans-serif; font-size: 13px; }
        .top-navbar {
            background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 60%, var(--maroon-lt) 100%);
            padding: 10px 24px; box-shadow: 0 4px 15px rgba(123,29,29,0.25); margin-bottom: 24px;
        }
        .nav-btn {
            font-size: 12px; font-weight: 600; border-radius: 6px; padding: 6px 14px;
            border: 1.5px solid rgba(255,255,255,0.4); background: rgba(255,255,255,0.15); color: #fff;
        }
        .nav-btn:hover { background: #fff; color: var(--maroon); }
        .pw-card { max-width: 420px; margin: 0 auto; border: none; border-radius: 12px; box-shadow: 0 2px 12px rgba(123,29,29,0.12); }
        .pw-card .card-header { background: var(--maroon); color: #fff; border-radius: 12px 12px 0 0; }
        .btn-maroon { background: var(--maroon); color: #fff; font-weight: 600; }
        .btn-maroon:hover { background: var(--maroon-dk); color: #fff; }
    </style>
</head>
<body>

<div class="top-navbar d-flex justify-content-between align-items-center">
    <?php if ($wajib): ?>
    <span></span>
    <?php else: ?>
    <a href="index.php" class="btn nav-btn"><i class="fa-solid fa-arrow-left me-1"></i>Dashboard</a>
    <?php endif; ?>
    <span class="text-white fw-bold" style="letter-spacing:1px;"><i class="fa-solid fa-key me-1"></i>GANTI PASSWORD</span>
    <a href="logout.php" class="btn nav-btn" onclick="return confirm('Yakin ingin keluar?')"><i class="fa-solid fa-right-from-bracket me-1"></i>LOG OUT</a>
</div>

<div class="container">
    <div class="card pw-card">
        <div class="card-header py-2">
            <div class="fw-bold"><?php echo e($_SESSION['nama_lengkap']); ?></div>
            <small class="opacity-75">NIK <?php echo e($_SESSION['nik'] ?? ''); ?> · <?php echo e(label_level($level_akses)); ?></small>
        </div>
        <div class="card-body">
            <?php if ($wajib && !$pesan): ?>
            <div class="alert alert-warning py-2" role="alert" style="font-size:12px;">
                <i class="fa-solid fa-shield-halved me-1"></i>
                <strong>Wajib ganti password.</strong> Password Anda baru dibuat atau di-reset, jadi harus diganti
                dengan password pribadi sebelum melanjutkan. Password ini juga berlaku untuk E-Display QC.
            </div>
            <?php endif; ?>
            <?php if ($pesan): ?>
            <div class="alert alert-<?php echo e($pesan[0]); ?> py-2" role="alert"><?php echo e($pesan[1]); ?></div>
            <?php endif; ?>

            <form method="POST" action="ganti_password.php" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <div class="mb-2">
                    <label class="form-label fw-semibold mb-1">Password Lama</label>
                    <input type="password" name="password_lama" class="form-control form-control-sm pw" required autocomplete="current-password">
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold mb-1">Password Baru</label>
                    <input type="password" name="password_baru" class="form-control form-control-sm pw" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                    <div class="form-text">Minimal <?php echo PASSWORD_MIN_LENGTH; ?> karakter. Jangan pakai NIK atau password yang sama dengan orang lain.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold mb-1">Ulangi Password Baru</label>
                    <input type="password" name="password_ulangi" class="form-control form-control-sm pw" minlength="<?php echo PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <label class="form-check-label" style="font-size:12px;">
                        <input type="checkbox" class="form-check-input me-1" onclick="document.querySelectorAll('.pw').forEach(i => i.type = this.checked ? 'text' : 'password')">
                        Tampilkan password
                    </label>
                    <button type="submit" class="btn btn-sm btn-maroon"><i class="fa-solid fa-floppy-disk me-1"></i>Simpan Password</button>
                </div>
            </form>
        </div>
    </div>
    <p class="text-center text-muted mt-3" style="font-size:11px;">
        <i class="fa-solid fa-lock me-1"></i>Password disimpan terenkripsi. Admin pun tidak bisa melihat password Anda, hanya bisa me-reset.
    </p>
</div>

</body>
</html>
