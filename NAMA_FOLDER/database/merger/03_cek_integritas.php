<?php
/**
 * Merger user — cek integritas data (HANYA MEMBACA).
 *
 * Dipakai SEBELUM dan SESUDAH merger untuk membuktikan tidak ada data yang hilang:
 *   - jumlah baris semua tabel di db_qc dan displayqc,
 *   - setiap riwayat e-display (order, sampling, absensi, overtime) masih menunjuk ke user yang ada,
 *   - (sesudah merger) setiap user lama punya akun di db_qc_user.
 *
 * Cara pakai (dari folder proyek QCproduct):
 *   php database/merger/03_cek_integritas.php --simpan=sebelum.json
 *   php database/merger/03_cek_integritas.php --banding=sebelum.json
 *
 * Opsi nama database (default): --db-qc=db_qc --db-display=displayqc --db-user=db_qc_user
 * Kredensial MySQL diambil dari koneksi.php ($host, $user, $pass).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$opt = getopt('', ['simpan:', 'banding:', 'db-qc:', 'db-display:', 'db-user:']);
$DB_QC   = $opt['db-qc']      ?? 'db_qc';
$DB_ED   = $opt['db-display'] ?? 'displayqc';
$DB_USER = $opt['db-user']    ?? 'db_qc_user';

require __DIR__ . '/../../koneksi.php';           // menyediakan $host, $user, $pass
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$k = mysqli_connect($host, $user, $pass);
mysqli_set_charset($k, 'utf8mb4');

function ada_db($k, $db) {
    $s = mysqli_prepare($k, "SELECT 1 FROM information_schema.schemata WHERE schema_name = ?");
    mysqli_stmt_bind_param($s, 's', $db); mysqli_stmt_execute($s); mysqli_stmt_store_result($s);
    return mysqli_stmt_num_rows($s) > 0;
}
function hitung_tabel($k, $db) {
    $out = [];
    $q = mysqli_query($k, "SELECT table_name FROM information_schema.tables
                           WHERE table_schema = '" . mysqli_real_escape_string($k, $db) . "' AND table_type = 'BASE TABLE'
                           ORDER BY table_name");
    while ([$t] = mysqli_fetch_row($q)) {
        $out[$t] = (int)mysqli_fetch_row(mysqli_query($k, "SELECT COUNT(*) FROM `$db`.`$t`"))[0];
    }
    return $out;
}

$hasil = ['waktu' => date('Y-m-d H:i:s'), 'jumlah' => [], 'masalah' => []];

foreach ([$DB_QC, $DB_ED] as $db) {
    if (!ada_db($k, $db)) { $hasil['masalah'][] = "Database $db tidak ditemukan"; continue; }
    foreach (hitung_tabel($k, $db) as $t => $n) $hasil['jumlah']["$db.$t"] = $n;
}

// Riwayat e-display yang menunjuk users.id (sama dengan USER_REF_SQL di config/foreman.php e-display)
if (ada_db($k, $DB_ED)) {
    $ref = [
        ['sampling_orders', 'created_by'], ['sampling_process_steps', 'qc_user_id'],
        ['sampling_progress', 'qc_user_id'], ['attendance', 'user_id'], ['attendance', 'dicatat_oleh'],
        ['overtime', 'user_id'], ['overtime', 'dibuat_oleh'], ['users', 'foreman_id'],
    ];
    foreach ($ref as [$t, $c]) {
        $cek = mysqli_query($k, "SHOW COLUMNS FROM `$DB_ED`.`$t` LIKE '$c'");
        if (!mysqli_num_rows($cek)) continue;
        $yatim = (int)mysqli_fetch_row(mysqli_query($k,
            "SELECT COUNT(*) FROM `$DB_ED`.`$t` x LEFT JOIN `$DB_ED`.users u ON u.id = x.`$c`
             WHERE x.`$c` IS NOT NULL AND x.`$c` <> 0 AND u.id IS NULL"))[0];
        $hasil['jumlah']["ref:{$t}.{$c} -> users (yatim)"] = $yatim;
        if ($yatim) $hasil['masalah'][] = "$yatim baris $t.$c menunjuk user yang tidak ada";
    }
}

// Sesudah merger: semua user lama harus punya akun + akses di db_qc_user
if (ada_db($k, $DB_USER)) {
    foreach ([[$DB_QC, 'NIK', 'qcproduct'], [$DB_ED, 'nik', 'displayqc']] as [$db, $kolom, $app]) {
        if (!ada_db($k, $db)) continue;
        $tanpa = (int)mysqli_fetch_row(mysqli_query($k,
            "SELECT COUNT(*) FROM `$db`.users x
             LEFT JOIN `$DB_USER`.users p ON p.nik = x.`$kolom`
             LEFT JOIN `$DB_USER`.user_akses a ON a.id_user = p.id_user AND a.aplikasi = '$app'
             WHERE a.id_user IS NULL"))[0];
        $hasil['jumlah']["gabungan:$db.users tanpa akses $app"] = $tanpa;
        if ($tanpa) $hasil['masalah'][] = "$tanpa user di $db belum punya akses $app di $DB_USER";
    }
    $hasil['jumlah']["$DB_USER.users"]      = (int)mysqli_fetch_row(mysqli_query($k, "SELECT COUNT(*) FROM `$DB_USER`.users"))[0];
    $hasil['jumlah']["$DB_USER.user_akses"] = (int)mysqli_fetch_row(mysqli_query($k, "SELECT COUNT(*) FROM `$DB_USER`.user_akses"))[0];
}

if (isset($opt['simpan'])) {
    file_put_contents($opt['simpan'], json_encode($hasil, JSON_PRETTY_PRINT));
    echo "Disimpan ke {$opt['simpan']}\n";
}

if (isset($opt['banding'])) {
    $lama = json_decode((string)file_get_contents($opt['banding']), true);
    if (!$lama) { fwrite(STDERR, "File pembanding tidak terbaca\n"); exit(1); }
    printf("%-58s %10s %10s  %s\n", 'TABEL', 'SEBELUM', 'SESUDAH', 'HASIL');
    $beda = 0;
    foreach ($lama['jumlah'] as $nama => $n) {
        $baru = $hasil['jumlah'][$nama] ?? null;
        $ok   = $baru === $n;
        if (!$ok) $beda++;
        printf("%-58s %10s %10s  %s\n", $nama, $n, $baru ?? '(hilang)', $ok ? 'sama' : '<< BERUBAH');
    }
    foreach ($hasil['jumlah'] as $nama => $n) {
        if (!array_key_exists($nama, $lama['jumlah'])) printf("%-58s %10s %10s  %s\n", $nama, '-', $n, 'baru');
    }
    echo "\nTabel yang jumlahnya berubah: $beda\n";
} else {
    foreach ($hasil['jumlah'] as $nama => $n) printf("%-58s %10s\n", $nama, $n);
}

echo "Masalah ditemukan: " . count($hasil['masalah']) . "\n";
foreach ($hasil['masalah'] as $m) echo "  - $m\n";
exit(count($hasil['masalah']) ? 2 : 0);
