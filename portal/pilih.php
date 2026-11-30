<?php
/**
 * Pilih aplikasi — hanya tampil untuk akun yang punya akses ke LEBIH DARI SATU modul
 * (mis. Manager). Akun dengan satu akses langsung diteruskan ke modulnya.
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
if ((int)$akun['wajib_ganti_password'] === 1) {
    header('Location: ganti_password.php');
    exit;
}

$akses = qy_akses_aktif($id);
if (!$akses) {
    header('Location: logout.php?pesan=tanpa_akses');
    exit;
}
// Satu akses -> langsung masuk (kecuali sengaja membuka halaman ini lewat ?lihat=1)
if (count($akses) === 1 && empty($_GET['lihat'])) {
    header('Location: masuk.php?app=' . urlencode(array_key_first($akses)));
    exit;
}

qy_kepala('Pilih Aplikasi');
?>
<div class="qy-kartu lebar">
    <div class="qy-logo"><i class="fa-solid fa-industry"></i></div>
    <h4 class="qy-judul">Halo, <?php echo qy_e($akun['nama_lengkap']); ?></h4>
    <div class="qy-sub">NIK <?php echo qy_e($akun['nik']); ?> · Pilih aplikasi yang ingin dibuka</div>

    <?php if (isset($_GET['pw'])): ?>
        <div class="alert alert-success py-2 small text-center">Password berhasil diganti.</div>
    <?php endif; ?>

    <div class="row g-3">
        <?php foreach ($akses as $app => $a): $info = QY_APLIKASI[$app]; ?>
        <div class="col-md-<?php echo 12 / min(count($akses), 2); ?>">
            <a class="qy-app" href="masuk.php?app=<?php echo qy_e($app); ?>">
                <div class="ikon"><i class="fa-solid <?php echo qy_e($info['ikon']); ?>"></i></div>
                <div class="nama"><?php echo qy_e($info['nama']); ?></div>
                <div class="desc"><?php echo qy_e($info['desc']); ?></div>
                <span class="peran"><?php echo qy_e(qy_label_peran($app, $a['jabatan'])); ?></span>
            </a>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="d-flex justify-content-between mt-4">
        <a href="ganti_password.php" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-key me-1"></i>Ganti Password</a>
        <a href="logout.php" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-right-from-bracket me-1"></i>Keluar</a>
    </div>
</div>
<?php qy_kaki();
