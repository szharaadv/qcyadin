<?php
/**
 * QC Yadin — satu pintu login untuk semua modul QC.
 * Login sekali dengan NIK + password (akun gabungan db_qc_user), lalu:
 *   1 aplikasi  -> langsung masuk dashboard modulnya
 *   >1 aplikasi -> halaman pilih aplikasi (pilih.php)
 *   0 aplikasi  -> ditolak
 */
require __DIR__ . '/../shared/akun.php';
require __DIR__ . '/_tampilan.php';
qy_sesi_portal();

if (!empty($_SESSION['qy_user'])) {
    header('Location: pilih.php');
    exit;
}

$PESAN = [
    'gagal'       => ['danger',  'NIK atau password salah.'],
    'tanpa_akses' => ['warning', 'Akun Anda belum punya akses ke aplikasi QC. Hubungi Admin.'],
    'nonaktif'    => ['warning', 'Sesi berakhir: akun atau akses Anda dinonaktifkan. Hubungi Admin.'],
    'reset_ok'    => ['success', 'Password berhasil diatur ulang. Silakan login.'],
    'keluar'      => ['secondary', 'Anda sudah keluar.'],
    'sesi'        => ['warning', 'Sesi berakhir. Silakan login lagi.'],
];
$pesan = $PESAN[$_GET['pesan'] ?? ''] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nik = trim((string)($_POST['nik'] ?? ''));
    $pw  = (string)($_POST['password'] ?? '');
    $akun = ($nik !== '' && $pw !== '' && qy_csrf_cek()) ? qy_akun_nik($nik) : null;

    if (!$akun || (int)$akun['status'] !== 1 || !password_verify($pw, $akun['password'])) {
        $pesan = $PESAN['gagal'];
    } elseif (!qy_akses_aktif((int)$akun['id_user'])) {
        $pesan = $PESAN['tanpa_akses'];
    } else {
        session_regenerate_id(true);
        $_SESSION['qy_user'] = [
            'id'   => (int)$akun['id_user'],
            'nik'  => $akun['nik'],
            'nama' => $akun['nama_lengkap'],
        ];
        header('Location: ' . ((int)$akun['wajib_ganti_password'] === 1 ? 'ganti_password.php' : 'pilih.php'));
        exit;
    }
}

qy_kepala('Login');
?>
<div class="qy-kartu">
    <div class="qy-logo"><i class="fa-solid fa-industry"></i></div>
    <h4 class="qy-judul">QC YADIN</h4>
    <div class="qy-sub">Login sekali untuk QC Product &amp; E-Display QC</div>

    <?php if ($pesan): ?>
        <div class="alert alert-<?php echo qy_e($pesan[0]); ?> py-2 small text-center" role="alert"><?php echo qy_e($pesan[1]); ?></div>
    <?php endif; ?>

    <form method="POST" action="login.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?php echo qy_e(qy_csrf()); ?>">
        <div class="mb-3">
            <label class="form-label small fw-bold text-secondary">NIK</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-id-card"></i></span>
                <input type="text" name="nik" class="form-control fw-bold" required autofocus
                       value="<?php echo qy_e($_POST['nik'] ?? ''); ?>">
            </div>
        </div>
        <div class="mb-4">
            <label class="form-label small fw-bold text-secondary">Password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                <input type="password" name="password" class="form-control" required autocomplete="current-password">
            </div>
        </div>
        <button type="submit" class="btn btn-qy w-100 py-2"><i class="fa-solid fa-right-to-bracket me-1"></i> MASUK</button>
    </form>

    <div class="text-center mt-3">
        <a href="../QCproduct/lupa_password.php" class="small text-decoration-none" style="color:var(--maroon)">
            <i class="fa-solid fa-key me-1"></i>Lupa password?
        </a>
    </div>
    <div class="qy-kaki">PT Yanmar Diesel Indonesia · Quality Control</div>
</div>
<?php qy_kaki();
