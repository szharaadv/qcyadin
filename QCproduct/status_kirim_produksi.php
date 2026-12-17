<?php
/**
 * Status Pengiriman ke Produksi — untuk Admin & Superadmin QC Product.
 * Menampilkan antrian kirim_produksi: terkirim / menunggu (akan dikirim ulang otomatis) /
 * ditolak produksi (perlu dicek), plus tombol Kirim Ulang.
 */
session_start();
if (!isset($_SESSION['status']) || $_SESSION['status'] != "login") {
    header("location:login.php");
    exit();
}
include 'koneksi.php';
include_once 'auth.php';
include_once 'kirim_produksi.php';

$level_akses = level_akses_saat_ini();
if (!in_array($level_akses, ['superadmin', 'admin'], true)) {
    http_response_code(403);
    die('<div style="font-family:Arial;padding:40px;text-align:center;color:#7B1D1D;">Akses ditolak. Halaman ini hanya untuk Admin dan Superadmin.<br><br><a href="index.php">Kembali ke Dashboard</a></div>');
}
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

function e($s) { return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8'); }
function balik($tipe, $pesan) {
    $_SESSION['flash'] = [$tipe, $pesan];
    header('location:status_kirim_produksi.php' . (isset($_GET['status']) ? '?status=' . urlencode($_GET['status']) : ''));
    exit();
}

// ---------------- Aksi ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], (string)($_POST['csrf_token'] ?? ''))) balik('danger', 'Sesi formulir kedaluwarsa. Silakan coba lagi.');
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'kirim_ulang') {
        $id = (int)($_POST['id'] ?? 0);
        $s = mysqli_prepare($koneksi, "UPDATE kirim_produksi SET status = 'menunggu', coba_lagi_at = NULL WHERE id = ? AND status IN ('menunggu','ditolak')");
        mysqli_stmt_bind_param($s, 'i', $id);
        mysqli_stmt_execute($s);
        mysqli_stmt_close($s);
        $row = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM kirim_produksi WHERE id = $id"));
        if (!$row || $row['status'] !== 'menunggu') balik('warning', 'Data tidak ditemukan atau sudah terkirim.');
        $r = kp_kirim_satu($koneksi, $row);
        balik($r['status'] === 'terkirim' ? 'success' : ($r['status'] === 'ditolak' ? 'danger' : 'warning'), "{$row['id_kirim']}: {$r['pesan']}");
    }

    if ($aksi === 'kirim_semua') {
        mysqli_query($koneksi, "UPDATE kirim_produksi SET coba_lagi_at = NULL WHERE status = 'menunggu'");
        $h = kp_kirim_antrian($koneksi, 100);
        balik($h['menunggu'] || $h['ditolak'] ? 'warning' : 'success',
            "Terkirim: {$h['terkirim']}, ditolak: {$h['ditolak']}, masih menunggu: {$h['menunggu']}.");
    }
    balik('danger', 'Aksi tidak dikenal.');
}

// ---------------- Data ----------------
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$cfg    = kp_config();
$filter = in_array($_GET['status'] ?? '', ['menunggu', 'terkirim', 'ditolak'], true) ? $_GET['status'] : '';
$jumlah = ['menunggu' => 0, 'terkirim' => 0, 'ditolak' => 0];
$q = mysqli_query($koneksi, "SELECT status, COUNT(*) n FROM kirim_produksi GROUP BY status");
while ($r = mysqli_fetch_assoc($q)) $jumlah[$r['status']] = (int)$r['n'];

$where = $filter ? "WHERE status = '$filter'" : '';
$rows  = mysqli_fetch_all(mysqli_query($koneksi, "SELECT * FROM kirim_produksi $where ORDER BY id DESC LIMIT 200"), MYSQLI_ASSOC);

$BADGE = ['terkirim' => ['success', 'Terkirim'], 'menunggu' => ['warning text-dark', 'Menunggu'], 'ditolak' => ['danger', 'Ditolak produksi']];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pengiriman ke Produksi - QC Product</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --maroon: #7B1D1D; --maroon-dk: #5a1414; --maroon-lt: #a83232; --maroon-xlt: #f5e6e6; }
        body { background-color: #ebebeb; font-family: 'Segoe UI', sans-serif; font-size: 13px; }
        .top-navbar { background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 60%, var(--maroon-lt) 100%);
            padding: 10px 24px; box-shadow: 0 4px 15px rgba(123,29,29,0.25); margin-bottom: 16px; }
        .nav-btn { font-size: 12px; font-weight: 600; border-radius: 6px; padding: 6px 14px;
            border: 1.5px solid rgba(255,255,255,0.4); background: rgba(255,255,255,0.15); color: #fff; }
        .nav-btn:hover { background: #fff; color: var(--maroon); }
        .kartu { border: none; border-radius: 12px; box-shadow: 0 2px 12px rgba(123,29,29,0.1); }
        .angka { font-size: 26px; font-weight: 800; line-height: 1; }
        .tbl th { background: var(--maroon-xlt); color: var(--maroon-dk); font-size: 12px; white-space: nowrap; }
        .tbl td { vertical-align: top; font-size: 12.5px; }
        pre.payload { font-size: 11px; background: #f7f7f7; border-radius: 6px; padding: 8px; margin: 6px 0 0; max-width: 460px; white-space: pre-wrap; }
        .btn-maroon { background: var(--maroon); color: #fff; font-weight: 600; }
        .btn-maroon:hover { background: var(--maroon-dk); color: #fff; }
    </style>
</head>
<body>
<div class="top-navbar d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
        <a href="index.php" class="btn nav-btn"><i class="fa-solid fa-arrow-left me-1"></i>Dashboard</a>
        <span class="text-white fw-bold ms-2" style="letter-spacing:1px;"><i class="fa-solid fa-paper-plane me-1"></i>STATUS PENGIRIMAN KE PRODUKSI</span>
    </div>
    <a href="logout.php" class="btn nav-btn" onclick="return confirm('Yakin ingin keluar?')"><i class="fa-solid fa-right-from-bracket me-1"></i>LOG OUT</a>
</div>

<div class="container-fluid pb-4" style="max-width:1500px;">
    <?php if ($flash): ?>
    <div class="alert alert-<?php echo e($flash[0]); ?> py-2"><?php echo e($flash[1]); ?></div>
    <?php endif; ?>

    <div class="card kartu mb-3"><div class="card-body py-2 small">
        <i class="fa-solid fa-plug me-1"></i><strong>API produksi:</strong>
        <?php if ($cfg['url'] === ''): ?>
            <span class="text-danger">belum diatur</span> — isi <code>PRODUKSI_API_URL</code> dan <code>PRODUKSI_API_KEY</code> di file <code>.env</code>. Data tetap tersimpan di antrian.
        <?php else: ?>
            <code><?php echo e($cfg['url']); ?></code> · kunci API: <?php echo $cfg['key'] !== '' ? '<span class="text-success">terisi</span>' : '<span class="text-danger">kosong</span>'; ?>
        <?php endif; ?>
        <span class="text-muted ms-2">· Yang dikirim: <strong>test_run</strong> (Foreman approve Test Running), <strong>reject</strong> (Reject ditekan), <strong>rework</strong> (operator simpan perbaikan). Data satu engine dikirim berurutan.</span>
    </div></div>

    <div class="row g-3 mb-3">
        <?php foreach ([['', 'Semua', array_sum($jumlah), 'secondary'], ['terkirim', 'Terkirim', $jumlah['terkirim'], 'success'],
                        ['menunggu', 'Menunggu / dikirim ulang', $jumlah['menunggu'], 'warning'], ['ditolak', 'Ditolak produksi', $jumlah['ditolak'], 'danger']] as [$k, $label, $n, $warna]): ?>
        <div class="col-6 col-md-3">
            <a href="?status=<?php echo e($k); ?>" class="text-decoration-none">
                <div class="card kartu <?php echo $filter === $k ? 'border border-2 border-' . $warna : ''; ?>"><div class="card-body py-3">
                    <div class="angka text-<?php echo $warna; ?>"><?php echo $n; ?></div>
                    <div class="text-muted small"><?php echo e($label); ?></div>
                </div></div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card kartu">
        <div class="card-header py-2 d-flex justify-content-between align-items-center" style="background:var(--maroon);color:#fff;border-radius:12px 12px 0 0;">
            <span class="fw-bold"><i class="fa-solid fa-list me-2"></i>Antrian pengiriman (200 terbaru)</span>
            <?php if ($jumlah['menunggu'] > 0): ?>
            <form method="POST" class="m-0">
                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="aksi" value="kirim_semua">
                <button class="btn btn-sm btn-light fw-bold" style="color:var(--maroon)"><i class="fa-solid fa-rotate me-1"></i>Kirim semua yang menunggu</button>
            </form>
            <?php endif; ?>
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover tbl mb-0">
                <thead><tr><th>Masuk antrian</th><th>ID kirim</th><th>Jenis</th><th>Engine</th><th>Tahap</th><th>Status</th><th>Percobaan</th><th>Jawaban terakhir</th><th>Terkirim</th><th></th></tr></thead>
                <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">Belum ada data<?php echo $filter ? ' dengan status ini' : ''; ?>.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): [$bw, $bl] = $BADGE[$r['status']]; ?>
                    <tr>
                        <td class="text-nowrap"><?php echo e($r['created_at']); ?></td>
                        <td class="text-nowrap fw-bold"><?php echo e($r['id_kirim']); ?></td>
                        <td><?php echo e($r['jenis']); ?></td>
                        <td class="text-nowrap"><?php echo e($r['engine_no']); ?></td>
                        <td class="text-nowrap"><?php echo e($r['tahap']); ?></td>
                        <td><span class="badge bg-<?php echo $bw; ?>"><?php echo $bl; ?></span>
                            <?php if ($r['status'] === 'menunggu' && $r['coba_lagi_at']): ?><div class="text-muted" style="font-size:11px;">coba lagi <?php echo e($r['coba_lagi_at']); ?></div><?php endif; ?></td>
                        <td class="text-center"><?php echo (int)$r['percobaan']; ?></td>
                        <td style="max-width:320px;"><?php echo $r['http_code'] ? '<code>HTTP ' . (int)$r['http_code'] . '</code> ' : ''; ?><?php echo e($r['pesan_terakhir']); ?>
                            <details><summary class="text-muted" style="font-size:11px;cursor:pointer;">Lihat data yang dikirim</summary>
                                <pre class="payload"><?php echo e(json_encode(json_decode($r['payload']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?></pre></details></td>
                        <td class="text-nowrap"><?php echo e($r['terkirim_at'] ?? '-'); ?></td>
                        <td class="text-nowrap">
                            <?php if ($r['status'] !== 'terkirim'): ?>
                            <form method="POST" class="m-0">
                                <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                <input type="hidden" name="aksi" value="kirim_ulang">
                                <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                <button class="btn btn-sm btn-maroon"><i class="fa-solid fa-paper-plane me-1"></i>Kirim Ulang</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
    </div>
    <p class="text-muted small mt-2"><i class="fa-solid fa-circle-info me-1"></i>
        Data <strong>Menunggu</strong> dikirim ulang otomatis (5 menit, 15 menit, 1 jam, lalu tiap jam).
        Data <strong>Ditolak produksi</strong> tidak dikirim ulang otomatis: baca pesannya, perbaiki penyebabnya, lalu tekan Kirim Ulang.</p>
</div>
</body>
</html>
