<?php
/**
 * Pengiriman data QC Product ke sistem produksi (lewat API, database tetap terpisah).
 *
 * Alur: data disimpan dulu di tabel antrian `kirim_produksi` (db_qc), lalu dikirim
 * sebagai POST JSON ke PRODUKSI_API_URL dengan header X-API-Key: PRODUKSI_API_KEY (.env).
 *   - HTTP 2xx            -> terkirim
 *   - HTTP 4xx (kecuali 408/429) -> ditolak  (tidak dikirim ulang otomatis; admin melihat
 *                            pesannya di status_kirim_produksi.php lalu bisa Kirim Ulang)
 *   - gagal sambung / 5xx -> tetap menunggu, dicoba lagi setelah 5 menit, 15 menit, 1 jam,
 *                            lalu tiap jam (oleh cron_kirim_produksi.php atau kiriman berikutnya)
 * Setiap data punya id_kirim unik, jadi produksi bisa mengabaikan kiriman ganda.
 *
 * Saat ini jenis yang dikirim: reject. (test_run & rework menyusul dengan pola yang sama.)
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
const KP_JEDA_MENIT        = [5, 15, 60];  // jeda kirim ulang; setelah itu tiap 60 menit
const KP_TIMEOUT_DETIK     = 10;           // batas tunggu jawaban produksi (cron / tombol admin)
const KP_TIMEOUT_LANGSUNG  = 4;            // saat tombol Reject ditekan: jangan bikin approval lambat

/** Pengaturan API produksi dari .env. */
function kp_config(): array {
    $e = baca_env();
    return [
        'url' => trim((string)($e['PRODUKSI_API_URL'] ?? '')),
        'key' => trim((string)($e['PRODUKSI_API_KEY'] ?? '')),
    ];
}

/**
 * Masukkan satu reject (baris approvals berstatus rejected) ke antrian.
 * Aman dipanggil berulang: id_kirim yang sama tidak masuk dua kali.
 * @return string|null id_kirim, atau null kalau approval tidak ditemukan / bukan reject.
 */
function kp_antrikan_reject(mysqli $k, int $approvalId): ?string {
    $s = mysqli_prepare($k, "SELECT id, test_run_id, stage, role, approved_by, rejection_note, created_at
                               FROM approvals WHERE id = ? AND status = 'rejected'");
    mysqli_stmt_bind_param($s, 'i', $approvalId);
    mysqli_stmt_execute($s);
    $a = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    mysqli_stmt_close($s);
    if (!$a || !isset(KP_TABEL_TAHAP[$a['stage']])) return null;

    $tabel = KP_TABEL_TAHAP[$a['stage']];
    $s = mysqli_prepare($k, "SELECT engine_no, engine_model FROM `$tabel` WHERE id = ?");
    $rid = (int)$a['test_run_id'];
    mysqli_stmt_bind_param($s, 'i', $rid);
    mysqli_stmt_execute($s);
    $rec = mysqli_fetch_assoc(mysqli_stmt_get_result($s)) ?: ['engine_no' => null, 'engine_model' => null];
    mysqli_stmt_close($s);

    $idKirim = sprintf('QC-REJ-%06d', (int)$a['id']);
    $tahap   = KP_TAHAP_LABEL[$a['stage']];
    $payload = json_encode([
        'jenis'         => 'reject',
        'id_kirim'      => $idKirim,
        'engine_no'     => $rec['engine_no'],
        'engine_model'  => $rec['engine_model'],
        'tahap'         => $tahap,
        'alasan'        => $a['rejection_note'],
        'direject_oleh' => $a['approved_by'],
        'peran'         => $a['role'],
        'waktu'         => $a['created_at'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $jenis = 'reject';
    $s = mysqli_prepare($k, "INSERT IGNORE INTO kirim_produksi (id_kirim, jenis, engine_no, tahap, sumber_id, payload)
                             VALUES (?, ?, ?, ?, ?, ?)");
    $sid = (int)$a['id'];
    mysqli_stmt_bind_param($s, 'ssssis', $idKirim, $jenis, $rec['engine_no'], $tahap, $sid, $payload);
    mysqli_stmt_execute($s);
    mysqli_stmt_close($s);
    return $idKirim;
}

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
    $cfg = kp_config();
    $id  = (int)$row['id'];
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
 * Berhenti di kegagalan sambung pertama supaya tidak membebani server yang sedang mati.
 * @return array{terkirim:int,ditolak:int,menunggu:int}
 */
function kp_kirim_antrian(mysqli $k, int $batas = 20, int $timeout = KP_TIMEOUT_DETIK): array {
    $hasil = ['terkirim' => 0, 'ditolak' => 0, 'menunggu' => 0];
    $batas = max(1, min(500, $batas));
    $q = mysqli_query($k, "SELECT * FROM kirim_produksi
                            WHERE status = 'menunggu' AND (coba_lagi_at IS NULL OR coba_lagi_at <= NOW())
                            ORDER BY id LIMIT $batas");
    while ($row = mysqli_fetch_assoc($q)) {
        $r = kp_kirim_satu($k, $row, $timeout);
        $hasil[$r['status']]++;
        if (!$r['sambung']) break;
    }
    return $hasil;
}
