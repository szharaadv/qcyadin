<?php
/**
 * Pengiriman data QC Product ke sistem produksi (lewat API, database tetap terpisah).
 *
 * Tiga jenis data (format lengkap: dokumen "Spesifikasi Pengiriman Data QC Product ke Sistem Produksi"):
 *   test_run - Foreman meng-approve Test Running: semua hasil ukur, 23 checklist, riwayat rework.
 *   reject   - Foreman/Supervisor menekan Reject (3 tahap): alasan + (Test Running) nilai saat di-reject.
 *   rework   - operator menyimpan perbaikan: alasan reject yang diperbaiki, catatan repair,
 *              + (Test Running) nilai setelah diperbaiki.
 *
 * Alur: data disimpan dulu di tabel antrian `kirim_produksi` (db_qc), lalu dikirim
 * sebagai POST JSON ke PRODUKSI_API_URL dengan header X-API-Key: PRODUKSI_API_KEY (.env).
 *   - HTTP 2xx            -> terkirim
 *   - HTTP 4xx (kecuali 408/429) -> ditolak  (tidak dikirim ulang otomatis; admin melihat
 *                            pesannya di status_kirim_produksi.php lalu bisa Kirim Ulang)
 *   - gagal sambung / 5xx -> tetap menunggu, dicoba lagi setelah 5 menit, 15 menit, 1 jam,
 *                            lalu tiap jam (oleh cron_kirim_produksi.php atau kiriman berikutnya)
 * Data satu engine dikirim berurutan: data berikutnya menunggu sampai data sebelumnya terkirim.
 * Setiap data punya id_kirim unik, jadi produksi bisa mengabaikan kiriman ganda.
 *
 * PENTING: saat operator menyimpan rework, QC menimpa nilai lama dan menghapus catatan reject
 * (tabel approvals). Antrian ini satu-satunya tempat alasan reject & nilai sebelum perbaikan
 * tetap tersimpan, jadi riwayat rework untuk produksi dibangun dari sini.
 */
include_once __DIR__ . '/auth.php';   // baca_env()

const KP_TAHAP_LABEL = [
    'Test_Running'     => 'Test Running',
    'Final_Inspection' => 'Final Inspection',
    'Packing'          => 'Packing',
];
const KP_TABEL_TAHAP = [
    'Test_Running'     => 'result_test_run',
    'Final_Inspection' => 'final_inspection_data',
    'Packing'          => 'packing_data',
];
const KP_CHECKLIST_SQL = [
    'Test_Running'     => "SELECT kategori, item_name AS item, jawaban AS hasil, repair_note AS catatan
                             FROM checklist WHERE id_test_run = ? ORDER BY id",
    'Final_Inspection' => "SELECT item_name AS item, parameter, result AS hasil, repair_note AS catatan
                             FROM final_inspection_checklist WHERE fi_id = ? ORDER BY id",
    'Packing'          => "SELECT item_name AS item, parameter, result AS hasil, repair_note AS catatan
                             FROM packing_checklist WHERE pack_id = ? ORDER BY id",
];
// Kolom result_test_run yang ditaruh di bagian identitas (bukan di "hasil").
const KP_TR_IDENTITAS = [
    'test_name' => 'test_name', 'test_date' => 'test_date', 'bench_test' => 'bench_test',
    'operator_name' => 'operator', 'operator_test' => 'operator_test', 'foreman_name' => 'foreman_name',
    'judgement_status' => 'judgement',
];
const KP_TR_BUKAN_HASIL = ['id', 'engine_no', 'engine_model', 'created_at', 'is_reworked', 'reworked_by',
                           'reworked_at', 'foto_engine_1', 'foto_engine_2', 'foto_engine_3'];
const KP_JEDA_MENIT        = [5, 15, 60];  // jeda kirim ulang; setelah itu tiap 60 menit
const KP_TIMEOUT_DETIK     = 10;           // batas tunggu jawaban produksi (cron / tombol admin)
const KP_TIMEOUT_LANGSUNG  = 4;            // saat tombol ditekan: jangan bikin approval / simpan lambat

/** Pengaturan API produksi dari .env. */
function kp_config(): array {
    $e = baca_env();
    return [
        'url' => trim((string)($e['PRODUKSI_API_URL'] ?? '')),
        'key' => trim((string)($e['PRODUKSI_API_KEY'] ?? '')),
    ];
}

// ---------------------------------------------------------------- bantuan query

function kp_semua(mysqli $k, string $sql, string $types = '', ...$params): array {
    $s = mysqli_prepare($k, $sql);
    if ($types !== '') mysqli_stmt_bind_param($s, $types, ...$params);
    mysqli_stmt_execute($s);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC);
    mysqli_stmt_close($s);
    return $rows;
}
function kp_satu(mysqli $k, string $sql, string $types = '', ...$params): ?array {
    return kp_semua($k, $sql, $types, ...$params)[0] ?? null;
}
/** Angka dari database dikirim sebagai angka JSON (bukan teks). */
function kp_angka($v) {
    return (is_string($v) && is_numeric($v) && !preg_match('/^[+-]?0\d/', $v)) ? $v + 0 : $v;
}

/** Simpan satu data ke antrian. Aman dipanggil berulang: id_kirim yang sama tidak masuk dua kali. */
function kp_simpan(mysqli $k, string $idKirim, string $jenis, ?string $engine, string $tahap, int $sumberId, int $recordId, array $payload): string {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    $s = mysqli_prepare($k, "INSERT IGNORE INTO kirim_produksi (id_kirim, jenis, engine_no, tahap, sumber_id, record_id, payload)
                             VALUES (?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($s, 'ssssiis', $idKirim, $jenis, $engine, $tahap, $sumberId, $recordId, $json);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
    return $idKirim;
}

// ---------------------------------------------------------------- isi data

/**
 * Semua data Test Running satu engine: identitas, semua hasil ukur, foto (nama file), 23 checklist.
 * @return array|null
 */
function kp_data_test_run(mysqli $k, int $id): ?array {
    $r = kp_satu($k, "SELECT * FROM result_test_run WHERE id = ?", 'i', $id);
    if (!$r) return null;
    $d = ['engine_no' => $r['engine_no'], 'engine_model' => $r['engine_model']];
    foreach (KP_TR_IDENTITAS as $kolom => $nama) $d[$nama] = $r[$kolom];
    $hasil = [];
    foreach ($r as $kolom => $v) {
        if (!isset(KP_TR_IDENTITAS[$kolom]) && !in_array($kolom, KP_TR_BUKAN_HASIL, true)) $hasil[$kolom] = kp_angka($v);
    }
    $d['hasil']     = $hasil;
    $d['checklist'] = kp_semua($k, KP_CHECKLIST_SQL['Test_Running'], 'i', $id);
    $d['foto']      = array_values(array_filter(array_map(
        fn($n) => $r["foto_engine_$n"] ? basename($r["foto_engine_$n"]) : null, [1, 2, 3])));
    return $d;
}
/** Sama seperti kp_data_test_run, tanpa engine_no/engine_model (dipakai di dalam reject & rework). */
function kp_data_test_run_isi(mysqli $k, int $id): ?array {
    $d = kp_data_test_run($k, $id);
    if ($d) unset($d['engine_no'], $d['engine_model']);
    return $d;
}

/** Baris approval + baris data tahapnya. */
function kp_approval(mysqli $k, int $approvalId, string $status): ?array {
    $a = kp_satu($k, "SELECT id, test_run_id, stage, role, approved_by, status, rejection_note, created_at
                        FROM approvals WHERE id = ? AND status = ?", 'is', $approvalId, $status);
    if (!$a || !isset(KP_TABEL_TAHAP[$a['stage']])) return null;
    $tabel = KP_TABEL_TAHAP[$a['stage']];
    $a['rec'] = kp_satu($k, "SELECT * FROM `$tabel` WHERE id = ?", 'i', (int)$a['test_run_id'])
             ?: ['engine_no' => null, 'engine_model' => null];
    return $a;
}

// ---------------------------------------------------------------- tiga jenis kiriman

/**
 * reject: Foreman/Supervisor menekan Reject. Untuk Test Running ikut disertakan semua nilai
 * SAAT di-reject (nilai ini akan ditimpa ketika operator menyimpan rework).
 * @return string|null id_kirim
 */
function kp_antrikan_reject(mysqli $k, int $approvalId): ?string {
    $a = kp_approval($k, $approvalId, 'rejected');
    if (!$a) return null;
    $idKirim = sprintf('QC-REJ-%06d', $a['id']);
    $tahap   = KP_TAHAP_LABEL[$a['stage']];
    $payload = [
        'jenis'         => 'reject',
        'id_kirim'      => $idKirim,
        'engine_no'     => $a['rec']['engine_no'],
        'engine_model'  => $a['rec']['engine_model'],
        'tahap'         => $tahap,
        'alasan'        => $a['rejection_note'],
        'direject_oleh' => $a['approved_by'],
        'peran'         => $a['role'],
        'waktu'         => $a['created_at'],
    ];
    if ($a['stage'] === 'Test_Running') $payload['data_test_run'] = kp_data_test_run_isi($k, (int)$a['test_run_id']);
    return kp_simpan($k, $idKirim, 'reject', $a['rec']['engine_no'], $tahap, (int)$a['id'], (int)$a['test_run_id'], $payload);
}

/**
 * rework: operator menyimpan perbaikan data yang di-reject. HARUS dipanggil sebelum
 * simpan_*.php menghapus baris approvals (catatan reject).
 * @return string|null id_kirim
 */
function kp_antrikan_rework(mysqli $k, int $rejectApprovalId): ?string {
    $a = kp_approval($k, $rejectApprovalId, 'rejected');
    if (!$a) return null;
    kp_antrikan_reject($k, $rejectApprovalId);   // pastikan reject-nya ada di antrian lebih dulu
    $idKirim = sprintf('QC-RWK-%06d', $a['id']);
    $tahap   = KP_TAHAP_LABEL[$a['stage']];
    $recId   = (int)$a['test_run_id'];
    $catatan = array_values(array_filter(kp_semua($k, KP_CHECKLIST_SQL[$a['stage']], 'i', $recId),
                                         fn($c) => trim((string)$c['catatan']) !== ''));
    $payload = [
        'jenis'           => 'rework',
        'id_kirim'        => $idKirim,
        'engine_no'       => $a['rec']['engine_no'],
        'engine_model'    => $a['rec']['engine_model'],
        'tahap'           => $tahap,
        'reject_terkait'  => sprintf('QC-REJ-%06d', $a['id']),
        'alasan_reject'   => $a['rejection_note'],
        'direject_oleh'   => $a['approved_by'],
        'peran_reject'    => $a['role'],
        'waktu_reject'    => $a['created_at'],
        'dikerjakan_oleh' => $a['rec']['reworked_by'] ?? null,
        'waktu'           => $a['rec']['reworked_at'] ?? date('Y-m-d H:i:s'),
        'catatan_repair'  => $catatan,
    ];
    if ($a['stage'] === 'Test_Running') $payload['data_test_run'] = kp_data_test_run_isi($k, $recId);
    return kp_simpan($k, $idKirim, 'rework', $a['rec']['engine_no'], $tahap, (int)$a['id'], $recId, $payload);
}

/** Riwayat reject + rework Test Running satu engine, disusun dari antrian (lihat catatan di atas). */
function kp_riwayat_rework(mysqli $k, int $recordId): array {
    $rework = [];
    foreach (kp_semua($k, "SELECT payload FROM kirim_produksi WHERE jenis = 'rework' AND tahap = 'Test Running' AND record_id = ?", 'i', $recordId) as $r) {
        $p = json_decode($r['payload'], true);
        $rework[$p['reject_terkait']] = $p;
    }
    $riwayat = [];
    foreach (kp_semua($k, "SELECT payload FROM kirim_produksi WHERE jenis = 'reject' AND tahap = 'Test Running' AND record_id = ? ORDER BY id", 'i', $recordId) as $r) {
        $p  = json_decode($r['payload'], true);
        $rw = $rework[$p['id_kirim']] ?? null;
        $riwayat[] = [
            'reject'          => $p['id_kirim'],
            'alasan'          => $p['alasan'],
            'direject_oleh'   => $p['direject_oleh'],
            'peran'           => $p['peran'],
            'waktu_reject'    => $p['waktu'],
            'rework'          => $rw['id_kirim'] ?? null,
            'diperbaiki_oleh' => $rw['dikerjakan_oleh'] ?? null,
            'waktu_perbaikan' => $rw['waktu'] ?? null,
            'catatan_repair'  => $rw['catatan_repair'] ?? [],
        ];
    }
    return $riwayat;
}

/**
 * test_run: Foreman meng-approve Test Running. Kalau engine pernah di-rework lalu di-approve
 * lagi, dikirim versi baru (versi naik) berisi data terbaru.
 * @return string|null id_kirim
 */
function kp_antrikan_test_run(mysqli $k, int $approvalId): ?string {
    $a = kp_approval($k, $approvalId, 'approved');
    if (!$a || $a['stage'] !== 'Test_Running' || $a['role'] !== 'Foreman') return null;
    $ada = kp_satu($k, "SELECT id_kirim FROM kirim_produksi WHERE jenis = 'test_run' AND sumber_id = ?", 'i', $approvalId);
    if ($ada) return $ada['id_kirim'];

    $recId = (int)$a['test_run_id'];
    $data  = kp_data_test_run($k, $recId);
    if (!$data) return null;
    $versi = 1 + (int)kp_satu($k, "SELECT COUNT(*) n FROM kirim_produksi WHERE jenis = 'test_run' AND record_id = ?", 'i', $recId)['n'];
    $idKirim = sprintf('QC-TR-%06d-v%d', $recId, $versi);
    $riwayat = kp_riwayat_rework($k, $recId);
    $r = $a['rec'];

    $payload = ['jenis' => 'test_run', 'id_kirim' => $idKirim, 'versi' => $versi]
        + array_diff_key($data, array_flip(['hasil', 'checklist', 'foto']))
        + ['foreman' => $a['approved_by'], 'approved_at' => $a['created_at']]
        + ['hasil' => $data['hasil'], 'checklist' => $data['checklist'], 'foto' => $data['foto']]
        + ['rework' => [
              'pernah'        => (bool)$r['is_reworked'] || $riwayat !== [],
              'jumlah_reject' => count($riwayat),
              'terakhir_oleh' => $r['reworked_by'],
              'terakhir_pada' => $r['reworked_at'],
              'riwayat'       => $riwayat,
          ]];
    return kp_simpan($k, $idKirim, 'test_run', $data['engine_no'], 'Test Running', (int)$a['id'], $recId, $payload);
}

// ---------------------------------------------------------------- pengiriman

/** Jeda sebelum percobaan berikutnya, dalam menit. */
function kp_jeda_menit(int $percobaan): int {
    return KP_JEDA_MENIT[min($percobaan, count(KP_JEDA_MENIT)) - 1] ?? 60;
}

/** Simpan hasil satu percobaan kirim. */
function kp_catat(mysqli $k, int $id, string $status, ?int $http, string $pesan, bool $tambahPercobaan, ?int $jedaMenit): void {
    $pesan = mb_substr($pesan, 0, 500);
    $sql = "UPDATE kirim_produksi SET status = ?, http_code = ?, pesan_terakhir = ?"
         . ($tambahPercobaan ? ", percobaan = percobaan + 1" : '')
         . ($status === 'terkirim' ? ", terkirim_at = NOW(), coba_lagi_at = NULL" : '')
         . ($jedaMenit !== null ? ", coba_lagi_at = NOW() + INTERVAL " . (int)$jedaMenit . " MINUTE" : '')
         . " WHERE id = ?";
    $s = mysqli_prepare($k, $sql);
    mysqli_stmt_bind_param($s, 'sisi', $status, $http, $pesan, $id);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
}

/**
 * Kirim satu baris antrian ke API produksi dan catat hasilnya.
 * @return array{status:string,http:?int,pesan:string,sambung:bool} sambung=false kalau server tak terjangkau
 */
function kp_kirim_satu(mysqli $k, array $row, int $timeout = KP_TIMEOUT_DETIK): array {
    $id = (int)$row['id'];

    // Urutan per engine: jangan mendahului data engine yang sama yang belum terkirim.
    if ((string)$row['engine_no'] !== '') {
        $dulu = kp_satu($k, "SELECT id_kirim FROM kirim_produksi WHERE engine_no = ? AND id < ? AND status <> 'terkirim' ORDER BY id LIMIT 1",
                        'si', $row['engine_no'], $id);
        if ($dulu) {
            $p = "Menunggu {$dulu['id_kirim']} terkirim lebih dulu (data satu engine dikirim berurutan).";
            kp_catat($k, $id, 'menunggu', null, $p, false, null);
            return ['status' => 'menunggu', 'http' => null, 'pesan' => $p, 'sambung' => true];
        }
    }

    $cfg = kp_config();
    if ($cfg['url'] === '') {
        $p = 'Alamat API produksi belum diatur (PRODUKSI_API_URL di .env). Data menunggu di antrian.';
        kp_catat($k, $id, 'menunggu', null, $p, false, 60);
        return ['status' => 'menunggu', 'http' => null, 'pesan' => $p, 'sambung' => false];
    }

    $c = curl_init($cfg['url']);
    curl_setopt_array($c, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $row['payload'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json; charset=utf-8',
            'Accept: application/json',
            'X-API-Key: ' . $cfg['key'],
        ],
    ]);
    $body = curl_exec($c);
    $http = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $err  = curl_error($c);
    curl_close($c);

    $jawab = is_string($body) ? json_decode($body, true) : null;
    $pesanProd = is_array($jawab) ? (string)($jawab['pesan'] ?? $jawab['message'] ?? '') : '';

    if ($http >= 200 && $http < 300) {
        kp_catat($k, $id, 'terkirim', $http, $pesanProd !== '' ? $pesanProd : 'Diterima produksi', true, null);
        return ['status' => 'terkirim', 'http' => $http, 'pesan' => 'Diterima produksi', 'sambung' => true];
    }
    if ($http >= 400 && $http < 500 && !in_array($http, [408, 429], true)) {
        $p = "Ditolak produksi (HTTP $http)" . ($pesanProd !== '' ? ": $pesanProd" : '');
        kp_catat($k, $id, 'ditolak', $http, $p, true, null);
        return ['status' => 'ditolak', 'http' => $http, 'pesan' => $p, 'sambung' => true];
    }

    $percobaan = (int)$row['percobaan'] + 1;
    $jeda = kp_jeda_menit($percobaan);
    $p = ($http === 0 ? 'Server produksi tidak terjangkau' . ($err !== '' ? " ($err)" : '') : "Gangguan di server produksi (HTTP $http)")
       . ". Dicoba lagi $jeda menit lagi.";
    kp_catat($k, $id, 'menunggu', $http ?: null, $p, true, $jeda);
    return ['status' => 'menunggu', 'http' => $http ?: null, 'pesan' => $p, 'sambung' => $http !== 0];
}

/**
 * Kirim antrian yang sudah waktunya (urut dari yang paling lama).
 * $engineNo diisi = hanya antrian engine itu (dipakai saat tombol ditekan, supaya data barunya
 * langsung terkirim). Berhenti di kegagalan sambung pertama supaya tidak membebani server yang mati.
 * @return array{terkirim:int,ditolak:int,menunggu:int}
 */
function kp_kirim_antrian(mysqli $k, int $batas = 20, int $timeout = KP_TIMEOUT_DETIK, ?string $engineNo = null): array {
    $hasil = ['terkirim' => 0, 'ditolak' => 0, 'menunggu' => 0];
    $batas = max(1, min(500, $batas));
    $sql = "SELECT * FROM kirim_produksi
             WHERE status = 'menunggu' AND (coba_lagi_at IS NULL OR coba_lagi_at <= NOW())"
         . ($engineNo !== null ? " AND engine_no = ?" : '') . " ORDER BY id LIMIT $batas";
    $rows = $engineNo !== null ? kp_semua($k, $sql, 's', $engineNo) : kp_semua($k, $sql);
    foreach ($rows as $row) {
        $r = kp_kirim_satu($k, $row, $timeout);
        $hasil[$r['status']]++;
        if (!$r['sambung']) break;
    }
    return $hasil;
}

/**
 * Dipanggil dari tombol (approve/reject/simpan rework): antrikan lalu coba kirim langsung.
 * Tidak pernah melempar error, supaya proses utama QC tidak pernah gagal karena pengiriman.
 */
function kp_antrikan_dan_kirim(mysqli $k, string $jenis, int $approvalId): void {
    try {
        $fn = ['reject' => 'kp_antrikan_reject', 'rework' => 'kp_antrikan_rework', 'test_run' => 'kp_antrikan_test_run'][$jenis];
        $idKirim = $fn($k, $approvalId);
        if ($idKirim) {
            $row = kp_satu($k, "SELECT engine_no FROM kirim_produksi WHERE id_kirim = ?", 's', $idKirim);
            kp_kirim_antrian($k, 10, KP_TIMEOUT_LANGSUNG, $row['engine_no'] ?? null);
        }
    } catch (Throwable $e) {
        error_log("Kirim produksi ($jenis, approval #$approvalId): " . $e->getMessage());
    }
}
