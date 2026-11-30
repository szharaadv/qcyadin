<?php
/**
 * Lupa Password — kirim link reset ke email terdaftar.
 *
 * Hanya untuk level di LEVEL_RESET_VIA_EMAIL (default: superadmin).
 * Pesan yang tampil SELALU sama, apa pun NIK yang diisi, supaya halaman ini
 * tidak bisa dipakai untuk menebak NIK mana yang terdaftar.
 *
 * Mode uji: isi EMAIL_MODE=log di .env -> link reset ditulis ke log error PHP
 * (tidak dikirim). Default: dikirim lewat Brevo (kirim_notif_email.php).
 */
session_start();
include 'koneksi.php';
include_once 'auth.php';
include_once 'kirim_notif_email.php';

$ku = koneksi_user();   // akun & token reset ada di database gabungan db_qc_user

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }

$terkirim = false;
$error    = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    } else {
        $nik = trim((string)($_POST['nik'] ?? ''));
        $terkirim = true; // pesan selalu sama, apa pun hasilnya

        $user = null;
        if ($nik !== '') {
            // Level yang menentukan boleh/tidaknya reset lewat email = level akses QC Product
            $app  = APP_KODE;
            $stmt = mysqli_prepare($ku,
                "SELECT u.id_user, u.nik AS NIK, u.nama_lengkap, u.email, a.level_akses
                   FROM users u
                   JOIN user_akses a ON a.id_user = u.id_user AND a.aplikasi = ? AND a.aktif = 1
                  WHERE u.nik = ? AND u.status = 1 LIMIT 1");
            mysqli_stmt_bind_param($stmt, 'ss', $app, $nik);
            mysqli_stmt_execute($stmt);
            $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
        }

        $boleh = $user
            && in_array($user['level_akses'], LEVEL_RESET_VIA_EMAIL, true)
            && filter_var((string)$user['email'], FILTER_VALIDATE_EMAIL);

        if ($boleh) {
            $id = (int)$user['id_user'];

            // Batasi jumlah permintaan supaya email tidak dibanjiri
            $stmt = mysqli_prepare($ku,
                "SELECT COUNT(*) FROM password_reset WHERE id_user = ? AND created_at > NOW() - INTERVAL 15 MINUTE");
            mysqli_stmt_bind_param($stmt, 'i', $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_bind_result($stmt, $jumlah);
            mysqli_stmt_fetch($stmt);
            mysqli_stmt_close($stmt);

            if ($jumlah >= RESET_MAKS_PER_15_MENIT) {
                error_log("[QC reset password] Batas permintaan tercapai untuk NIK {$user['NIK']}");
            } else {
                $token = bin2hex(random_bytes(32));
                $hash  = hash_token_reset($token);
                $ip    = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
                $menit = RESET_TOKEN_MENIT;

                // Link lama yang belum dipakai jadi tidak berlaku; hanya link terbaru yang aktif
                $stmt = mysqli_prepare($ku,
                    "UPDATE password_reset SET used_at = NOW() WHERE id_user = ? AND used_at IS NULL");
                mysqli_stmt_bind_param($stmt, 'i', $id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $stmt = mysqli_prepare($ku,
                    "INSERT INTO password_reset (id_user, token_hash, expires_at, ip)
                     VALUES (?, ?, NOW() + INTERVAL ? MINUTE, ?)");
                mysqli_stmt_bind_param($stmt, 'isis', $id, $hash, $menit, $ip);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                $link = app_url() . '/reset_password.php?token=' . $token;
                $nama = e($user['nama_lengkap']);
                $body = "
                    <p>Halo <strong>$nama</strong>,</p>
                    <p>Ada permintaan untuk mengatur ulang password akun QC System Anda
                       (NIK <strong>" . e($user['NIK']) . "</strong>).</p>
                    <p><a href='" . e($link) . "' class='btn'>Atur Ulang Password</a></p>
                    <div class='info-box'>
                        <table>
                            <tr><td>Berlaku</td><td>$menit menit, hanya sekali pakai</td></tr>
                            <tr><td>Diminta pada</td><td>" . date('d/m/Y H:i') . "</td></tr>
                            <tr><td>Dari alamat IP</td><td>" . e($ip) . "</td></tr>
                        </table>
                    </div>
                    <p>Kalau Anda <strong>tidak</strong> meminta reset password, abaikan email ini.
                       Password Anda tidak akan berubah.</p>
                ";

                if ((baca_env()['EMAIL_MODE'] ?? '') === 'log') {
                    error_log("[QC reset password] MODE LOG (tidak dikirim) ke {$user['email']}: $link");
                } elseif (!kirimEmail($user['email'], 'Reset Password - QC System', $body)) {
                    error_log("[QC reset password] Gagal mengirim email ke {$user['email']}");
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password - QC Management System</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        body { background-color: #f4f6f9; height: 100vh; display: flex; align-items: center; justify-content: center; }
    </style>
</head>
<body>

<div class="login-card">
    <div class="text-center mb-4">
        <h4 class="fw-bold text-dark m-0">LUPA PASSWORD</h4>
        <small class="text-muted">Link reset dikirim ke email terdaftar</small>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger text-center p-2 small fw-semibold" role="alert"><?php echo e($error); ?></div>
    <?php endif; ?>

    <?php if ($terkirim): ?>
        <div class="alert alert-success p-2 small" role="alert">
            <i class="fa-solid fa-envelope-circle-check me-1"></i>
            Jika NIK tersebut terdaftar sebagai <strong>Superadmin</strong> dan punya email,
            link reset sudah dikirim ke email itu. Link berlaku <?php echo RESET_TOKEN_MENIT; ?> menit.
            Cek juga folder Spam.
        </div>
    <?php else: ?>
        <form action="lupa_password.php" method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
            <div class="mb-3">
                <label class="form-label small fw-bold text-secondary">NIK (Nomor Induk Karyawan)</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text"><i class="fa-solid fa-id-card"></i></span>
                    <input type="text" name="nik" class="form-control text-center fw-bold" required autocomplete="off">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold shadow-sm py-2">
                <i class="fa-solid fa-paper-plane me-1"></i> KIRIM LINK RESET
            </button>
        </form>
    <?php endif; ?>

    <div class="alert alert-light border small mt-3 mb-2 p-2">
        <i class="fa-solid fa-circle-info me-1 text-secondary"></i>
        Reset lewat email hanya untuk <strong>Superadmin</strong>.
        <strong>User</strong> dan <strong>Admin</strong>: minta reset password ke Admin atau Superadmin.
    </div>
    <div class="text-center">
        <a href="login.php" class="small"><i class="fa-solid fa-arrow-left me-1"></i>Kembali ke Login</a>
    </div>
</div>

</body>
</html>
