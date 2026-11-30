<?php
/**
 * Enkripsi semua password lama (teks polos) di tabel users menjadi hash bcrypt.
 *
 * - User tetap login dengan password yang sama; yang berubah hanya cara penyimpanannya.
 * - Password yang sudah terenkripsi dilewati, jadi aman dijalankan berulang kali.
 * - Hanya bisa dijalankan dari command line, tidak bisa dibuka lewat browser.
 * - Tidak pernah mencetak isi password.
 *
 * Cara pakai (dari folder proyek):
 *   C:\xampp\php\php.exe database\enkripsi_password_lama.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../koneksi.php';
require_once __DIR__ . '/../auth.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
mysqli_begin_transaction($koneksi);

try {
    $rows = mysqli_query($koneksi, "SELECT id_user, NIK, password FROM users FOR UPDATE");
    $upd  = mysqli_prepare($koneksi, "UPDATE users SET password = ? WHERE id_user = ?");

    $diubah = 0;
    $dilewati = 0;
    while ($r = mysqli_fetch_assoc($rows)) {
        if (password_terenkripsi($r['password'])) {
            $dilewati++;
            continue;
        }
        $hash = password_hash($r['password'], PASSWORD_DEFAULT);
        if (!password_verify($r['password'], $hash)) {
            throw new RuntimeException("Verifikasi hash gagal untuk NIK {$r['NIK']}");
        }
        $id = (int)$r['id_user'];
        mysqli_stmt_bind_param($upd, 'si', $hash, $id);
        mysqli_stmt_execute($upd);
        $diubah++;
    }

    mysqli_commit($koneksi);
    echo "Selesai. Dienkripsi: $diubah akun, sudah terenkripsi sebelumnya: $dilewati akun.\n";
} catch (Throwable $ex) {
    mysqli_rollback($koneksi);
    fwrite(STDERR, "DIBATALKAN, tidak ada perubahan: " . $ex->getMessage() . "\n");
    exit(1);
}
