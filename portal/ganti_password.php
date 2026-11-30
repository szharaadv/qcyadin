<?php
/**
 * Ganti password di portal. Wajib dilalui akun yang ditandai wajib_ganti_password
 * (akun baru / password di-set admin / hasil merger) sebelum boleh membuka modul.
 * Password berlaku untuk semua modul QC.
 */
require __DIR__ . '/../shared/akun.php';
require __DIR__ . '/_tampilan.php';
qy_sesi_portal();

if (empty($_SESSION['qy_user'])) {
    header('Location: login.php');
    exit;
}
$id   = (int)$_SESSION['qy_user']['id'];
$akun = qy_akun_id($id);
if (!$akun || (int)$akun['status'] !== 1) {
    header('Location: logout.php?pesan=nonaktif');
    exit;
}
$wajib = (int)$akun['wajib_ganti_password'] === 1;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lama   = (string)($_POST['lama'] ?? '');
    $baru   = (string)($_POST['baru'] ?? '');
    $ulangi = (string)($_POST['ulangi'] ?? '');
    if (!qy_csrf_cek())                           $error = 'Sesi formulir kedaluwarsa. Silakan coba lagi.';
    elseif (!password_verify($lama, $akun['password'])) $error = 'Password lama salah.';
    elseif (mb_strlen($baru) < QY_PW_MIN)         $error = 'Password baru minimal ' . QY_PW_MIN . ' karakter.';
    elseif ($baru !== $ulangi)                    $error = 'Ulangi password baru tidak sama.';
    elseif (hash_equals($lama, $baru))            $error = 'Password baru harus berbeda dari password lama.';
    else {
        $hash = password_hash($baru, PASSWORD_DEFAULT);
        $s = mysqli_prepare(qy_db(), "UPDATE users SET password = ?, wajib_ganti_password = 0 WHERE id_user = ?");
        mysqli_stmt_bind_param($s, 'si', $hash, $id);
        mysqli_stmt_execute($s);
        mysqli_stmt_close($s);
        header('Location: pilih.php?pw=1');
        exit;
    }
}

qy_kepala('Ganti Password');
?>
<div class="qy-kartu">
    <div class="qy-logo"><i class="fa-solid fa-key"></i></div>
    <h4 class="qy-judul">GANTI PASSWORD</h4>
    <div class="qy-sub"><?php echo qy_e($akun['nama_lengkap']); ?> · NIK <?php echo qy_e($akun['nik']); ?></div>

    <?php if ($wajib && !$error): ?>
        <div class="alert alert-warning py-2 small"><i class="fa-solid fa-shield-halved me-1"></i>
            <strong>Wajib ganti password.</strong> Password Anda baru dibuat atau di-reset. Buat password pribadi
            sebelum melanjutkan. Berlaku untuk QC Product &amp; E-Display QC.</div>
    <?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2 small text-center"><?php echo qy_e($error); ?></div><?php endif; ?>

    <form method="POST" action="ganti_password.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo qy_e(qy_csrf()); ?>">
        <div class="mb-2"><label class="form-label small fw-bold text-secondary">Password Lama</label>
            <input type="password" name="lama" class="form-control pw" required autocomplete="current-password"></div>
        <div class="mb-2"><label class="form-label small fw-bold text-secondary">Password Baru</label>
            <input type="password" name="baru" class="form-control pw" minlength="<?php echo QY_PW_MIN; ?>" required autocomplete="new-password">
            <div class="form-text">Minimal <?php echo QY_PW_MIN; ?> karakter. Jangan pakai NIK atau 123456.</div></div>
        <div class="mb-3"><label class="form-label small fw-bold text-secondary">Ulangi Password Baru</label>
            <input type="password" name="ulangi" class="form-control pw" minlength="<?php echo QY_PW_MIN; ?>" required autocomplete="new-password"></div>
        <div class="form-check small mb-3">
            <input type="checkbox" class="form-check-input" id="lihat" onclick="document.querySelectorAll('.pw').forEach(i => i.type = this.checked ? 'text' : 'password')">
            <label class="form-check-label" for="lihat">Tampilkan password</label>
        </div>
        <button type="submit" class="btn btn-qy w-100 py-2"><i class="fa-solid fa-floppy-disk me-1"></i> SIMPAN</button>
    </form>
    <div class="d-flex justify-content-between mt-3 small">
        <?php if (!$wajib): ?><a href="pilih.php?lihat=1" class="text-decoration-none" style="color:var(--maroon)">← Kembali</a><?php else: ?><span></span><?php endif; ?>
        <a href="logout.php" class="text-decoration-none text-danger">Keluar</a>
    </div>
</div>
<?php qy_kaki();
