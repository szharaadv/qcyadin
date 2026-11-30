<?php
/**
 * Merger user — Langkah 2: isi db_qc_user dari user QCproduct (db_qc) + E-Display (displayqc).
 *
 * - Bawaan: PRATINJAU saja (tidak menulis apa pun). Tambah --jalankan untuk benar-benar menyimpan.
 * - Hanya MENULIS ke db_qc_user. db_qc dan displayqc hanya DIBACA, tidak diubah.
 * - Kunci penggabungan: NIK. Satu NIK = satu akun.
 * - Aman dijalankan ulang: akun/akses yang sudah ada di db_qc_user tidak ditimpa.
 * - Bawaan semua akun hasil migrasi WAJIB GANTI PASSWORD saat login pertama
 *   (password lama QCproduct masih default bersama & password lama e-display pernah bocor).
 *   Matikan dengan --tanpa-wajib-ganti.
 *
 * Urutan: jalankan 01_db_qc_user.sql dulu, BACKUP semua database, lalu:
 *   php database/merger/02_gabung_user.php              (pratinjau)
 *   php database/merger/02_gabung_user.php --jalankan   (simpan)
 *
 * Opsi nama database (default): --db-qc=db_qc --db-display=displayqc --db-user=db_qc_user
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$opt       = getopt('', ['jalankan', 'tanpa-wajib-ganti', 'db-qc:', 'db-display:', 'db-user:']);
$JALANKAN  = isset($opt['jalankan']);
$WAJIB     = isset($opt['tanpa-wajib-ganti']) ? 0 : 1;
$DB_QC     = $opt['db-qc']      ?? 'db_qc';
$DB_ED     = $opt['db-display'] ?? 'displayqc';
$DB_USER   = $opt['db-user']    ?? 'db_qc_user';

require __DIR__ . '/../../koneksi.php';           // menyediakan $host, $user, $pass
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$k = mysqli_connect($host, $user, $pass);
mysqli_set_charset($k, 'utf8mb4');

foreach ([$DB_QC, $DB_ED, $DB_USER] as $db) {
    $ada = mysqli_num_rows(mysqli_query($k, "SHOW DATABASES LIKE '" . mysqli_real_escape_string($k, $db) . "'"));
    if (!$ada) { fwrite(STDERR, "Database $db tidak ditemukan." . ($db === $DB_USER ? " Jalankan 01_db_qc_user.sql dulu." : '') . "\n"); exit(1); }
}

// ---------- Kumpulkan rencana (tanpa menulis) ----------
$rencana = [];   // nik => ['nama','email','password','asal','akses'=>[app=>[level,jabatan,aktif]]]

$q = mysqli_query($k, "SELECT NIK, nama_lengkap, email, password, role, level_akses FROM `$DB_QC`.users ORDER BY id_user");
while ($r = mysqli_fetch_assoc($q)) {
    $nik = trim((string)$r['NIK']);
    if ($nik === '') continue;
    $rencana[$nik] = [
        'nama' => trim($r['nama_lengkap']), 'email' => $r['email'] ?: null, 'password' => $r['password'], 'asal' => 'QCproduct',
        'akses' => ['qcproduct' => [$r['level_akses'] ?: 'user', $r['role'], 1]],
    ];
}

$q = mysqli_query($k, "SELECT nik, nama, password, role, status FROM `$DB_ED`.users ORDER BY id");
while ($r = mysqli_fetch_assoc($q)) {
    $nik = trim((string)$r['nik']);
    if ($nik === '') { echo "  ! Dilewati: user e-display tanpa NIK ({$r['nama']})\n"; continue; }
    $akses = [$r['role'] === 'admin' ? 'admin' : 'user', $r['role'], (int)$r['status'] === 1 ? 1 : 0];
    if (isset($rencana[$nik])) {
        $rencana[$nik]['akses']['displayqc'] = $akses;
        $rencana[$nik]['asal'] = 'keduanya';
        // Pakai nama terlengkap
        if (mb_strlen(trim($r['nama'])) > mb_strlen($rencana[$nik]['nama'])) $rencana[$nik]['nama'] = trim($r['nama']);
    } else {
        $rencana[$nik] = [
            'nama' => trim($r['nama']), 'email' => null, 'password' => $r['password'], 'asal' => 'E-Display',
            'akses' => ['displayqc' => $akses],
        ];
    }
}

// ---------- Bandingkan dengan isi db_qc_user sekarang ----------
$ada = [];
$q = mysqli_query($k, "SELECT u.id_user, u.nik, a.aplikasi FROM `$DB_USER`.users u LEFT JOIN `$DB_USER`.user_akses a ON a.id_user = u.id_user");
while ($r = mysqli_fetch_assoc($q)) {
    $ada[$r['nik']]['id'] = (int)$r['id_user'];
    if ($r['aplikasi']) $ada[$r['nik']]['akses'][$r['aplikasi']] = true;
}

$akunBaru = $aksesBaru = $lewati = 0;
printf("\n%-10s %-26s %-10s %-34s %-30s %s\n", 'NIK', 'NAMA', 'ASAL', 'QCPRODUCT (level/jabatan)', 'E-DISPLAY (level/role/aktif)', 'TINDAKAN');
foreach ($rencana as $nik => $p) {
    $tindakan = [];
    if (!isset($ada[$nik])) { $tindakan[] = 'akun baru'; $akunBaru++; }
    foreach ($p['akses'] as $app => $a) {
        if (empty($ada[$nik]['akses'][$app])) { $tindakan[] = "+akses $app"; $aksesBaru++; }
    }
    if (!$tindakan) { $tindakan[] = 'sudah ada (dilewati)'; $lewati++; }
    $qc = isset($p['akses']['qcproduct']) ? implode('/', array_slice($p['akses']['qcproduct'], 0, 2)) : '-';
    $ed = isset($p['akses']['displayqc']) ? $p['akses']['displayqc'][0] . '/' . $p['akses']['displayqc'][1] . '/' . ($p['akses']['displayqc'][2] ? 'aktif' : 'NONAKTIF') : '-';
    printf("%-10s %-26s %-10s %-34s %-30s %s\n", $nik, mb_strimwidth($p['nama'], 0, 26), $p['asal'], $qc, $ed, implode(', ', $tindakan));
}
echo "\nRingkasan: " . count($rencana) . " orang | akun baru: $akunBaru | akses baru: $aksesBaru | sudah ada: $lewati"
   . " | wajib ganti password: " . ($WAJIB ? 'YA' : 'tidak') . "\n";

if (!$JALANKAN) {
    echo "\nPRATINJAU saja — belum ada yang disimpan. Jalankan ulang dengan --jalankan untuk menyimpan.\n";
    exit(0);
}

// ---------- Simpan (satu transaksi: semua berhasil atau tidak sama sekali) ----------
mysqli_begin_transaction($k);
try {
    $insUser  = mysqli_prepare($k, "INSERT INTO `$DB_USER`.users (nik, nama_lengkap, email, password, status, wajib_ganti_password) VALUES (?, ?, ?, ?, 1, ?)");
    $insAkses = mysqli_prepare($k, "INSERT IGNORE INTO `$DB_USER`.user_akses (id_user, aplikasi, level_akses, jabatan, aktif) VALUES (?, ?, ?, ?, ?)");
    foreach ($rencana as $nik => $p) {
        if (!password_get_info($p['password'])['algo']) {
            throw new RuntimeException("Password NIK $nik belum terenkripsi. Jalankan database/enkripsi_password_lama.php dulu.");
        }
        if (isset($ada[$nik])) {
            $id = $ada[$nik]['id'];
        } else {
            mysqli_stmt_bind_param($insUser, 'ssssi', $nik, $p['nama'], $p['email'], $p['password'], $WAJIB);
            mysqli_stmt_execute($insUser);
            $id = mysqli_insert_id($k);
        }
        foreach ($p['akses'] as $app => [$level, $jabatan, $aktif]) {
            mysqli_stmt_bind_param($insAkses, 'isssi', $id, $app, $level, $jabatan, $aktif);
            mysqli_stmt_execute($insAkses);
        }
    }
    mysqli_commit($k);
    echo "\nTERSIMPAN. Cek hasilnya dengan: php database/merger/03_cek_integritas.php --banding=<file sebelum>\n";
} catch (Throwable $e) {
    mysqli_rollback($k);
    fwrite(STDERR, "\nDIBATALKAN, tidak ada yang tersimpan: " . $e->getMessage() . "\n");
    exit(1);
}
