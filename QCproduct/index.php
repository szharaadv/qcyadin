<?php 
session_start();

if(!isset($_SESSION['status']) || $_SESSION['status'] != "login"){
    header("location:login.php");
    exit();
}
include 'koneksi.php';
include_once 'auth.php';

// Ambil role, lowercase & trim untuk konsistensi perbandingan
$role = strtolower(trim($_SESSION['role']));

// Level akses aplikasi (superadmin / admin / user) — terpisah dari jabatan ($role)
$level_akses   = level_akses_saat_ini($koneksi);
$is_superadmin = ($level_akses === 'superadmin');
$is_admin_up   = in_array($level_akses, ['superadmin', 'admin'], true);

// is_operator: role apapun yang MENGANDUNG kata "operator"
$is_operator = (strpos($role, 'operator') !== false || strpos($role, 'foreman') !== false);

// Area operator berdasarkan role
// operator_test / operator_test_*       -> hanya Test Running
// operator_final_inspection / operator_fi -> hanya Final Inspection  
// operator_packing                       -> hanya Packing
// operator (tanpa spesifik)              -> semua area (backward compatible)
$op_area_tr = (strpos($role, 'operator') !== false && (
    strpos($role, 'final') === false &&
    strpos($role, 'packing') === false
)); // test running: operator_test, operator, operator_*

$op_area_fi = (strpos($role, 'final') !== false || 
               strpos($role, 'fi') !== false && strpos($role, 'operator') !== false);

$op_area_pk = (strpos($role, 'packing') !== false || strpos($role, 'foreman') !== false);

// Kalau role operator generic (tidak spesifik), bisa semua area
if ($is_operator && !$op_area_fi && !$op_area_pk) {
    $op_area_tr = true; // default ke test running
}

// is_approver: role yang MENGANDUNG salah satu kata kunci approver
// Menangkap semua varian: foreman, supervisor, assistant_manager, asisten_manager, manager
$is_approver = (
    strpos($role, 'foreman')    !== false ||
    strpos($role, 'supervisor') !== false ||
    strpos($role, 'manager')    !== false   // menangkap: manager, assistant_manager, asisten_manager
);

// Mode monitoring: Superadmin/Admin yang jabatannya tidak ikut alur input/approval
// (mis. admin_sistem) tetap bisa melihat dashboard approval ketiga modul, baca saja.
// Tombol Approve/Reject tidak muncul karena jabatannya tidak punya level approval.
$is_monitor = ($is_admin_up && !$is_operator && !$is_approver);
if ($is_monitor) $is_approver = true;

// Batch PDF: Supervisor ke atas, atau level Admin/Superadmin
$can_batch_pdf = (strpos($role, 'supervisor') !== false || strpos($role, 'manager') !== false || $is_admin_up);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QC Product - Quality Management Dashboard</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="style.css">
    <style>
        /* =============================================
           GLOBAL
        ============================================= */
        :root {
            --maroon:     #7B1D1D;
            --maroon-dk:  #5a1414;
            --maroon-lt:  #a83232;
            --maroon-xlt: #f5e6e6;
            --gray-dk:    #3d3d3d;
            --gray-md:    #6c757d;
            --gray-lt:    #f0f0f0;
            --gray-bd:    #d0d0d0;
            --white:      #ffffff;
        }

        /* Hilangkan panah atas/bawah (spinner) di semua input angka */
        input[type=number]::-webkit-inner-spin-button,
        input[type=number]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        input[type=number] {
            -moz-appearance: textfield;
        }

        body { background-color: #ebebeb; font-family: 'Segoe UI', sans-serif; }

        .module-section      { display: none; }
        .module-section.active-module { display: block !important; }

        /* =============================================
           TOP NAVBAR
        ============================================= */
        .top-navbar {
            background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 60%, var(--maroon-lt) 100%);
            padding: 10px 24px;
            box-shadow: 0 4px 15px rgba(123,29,29,0.25);
            margin: 0 0 12px 0;
            width: 100%;
            position: sticky;
            top: 0;
            z-index: 1030;
        }

        /* Nav buttons operator */
        .qc-nav-btn {
            font-size: 12px; font-weight: 600; border-radius: 6px;
            padding: 6px 16px; border: 1.5px solid rgba(255,255,255,0.3);
            background: rgba(255,255,255,0.12); color: rgba(255,255,255,0.85);
            transition: all 0.2s ease; letter-spacing: 0.3px;
        }
        .qc-nav-btn:hover { background: rgba(255,255,255,0.22); color: #fff; border-color: rgba(255,255,255,0.5); }
        .qc-nav-btn.active {
            background: #fff; color: var(--maroon); border-color: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        /* Nav buttons approver */
        .approval-nav-btn {
            font-size: 12px; font-weight: 600; border-radius: 6px;
            padding: 6px 16px; border: 1.5px solid rgba(255,255,255,0.3);
            background: rgba(255,255,255,0.12); color: rgba(255,255,255,0.85);
            transition: all 0.2s ease;
        }
        .approval-nav-btn:hover { background: rgba(255,255,255,0.22); color: #fff; }
        .approval-nav-btn.active { background: #fff; color: var(--maroon); border-color: #fff; box-shadow: 0 2px 8px rgba(0,0,0,0.15); }

        /* User info pill */
        .user-pill {
            background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.25);
            border-radius: 8px; padding: 5px 12px;
            display: flex; align-items: center; gap: 8px;
        }
        .user-pill .user-name { font-size: 12px; font-weight: 700; color: #fff; }
        .user-pill .role-badge {
            background: rgba(0,0,0,0.25); color: #fff; font-size: 9px;
            font-weight: 700; padding: 2px 7px; border-radius: 4px;
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .user-pill .role-badge.level-superadmin { background: #f5c518; color: #3d1010; }
        .user-pill .role-badge.level-admin      { background: #fff; color: var(--maroon); }
        .btn-logout {
            background: rgba(255,255,255,0.15); border: 1.5px solid rgba(255,255,255,0.4);
            color: #fff; font-size: 11px; font-weight: 700; border-radius: 6px;
            padding: 6px 14px; transition: all 0.2s;
        }
        .btn-logout:hover { background: #fff; color: var(--maroon); }

        /* =============================================
           TEST RUNNING FORM
        ============================================= */
        .tr-header-card {
            background: linear-gradient(135deg, #fff 0%, #fdf5f5 100%);
            border: none; border-radius: 12px;
            box-shadow: 0 2px 12px rgba(123,29,29,0.1);
            border-left: 4px solid var(--maroon);
        }
        .tr-section-title {
            font-size: 11px; font-weight: 800; letter-spacing: 1.2px;
            text-transform: uppercase; color: var(--maroon);
            border-bottom: 2px solid var(--maroon-xlt);
            padding-bottom: 5px; margin-bottom: 10px;
        }
        .tr-label {
            font-size: 11px; font-weight: 600; color: var(--gray-dk);
            display: flex; align-items: center;
        }
        .tr-input {
            font-size: 12px; border-radius: 6px;
            border: 1.5px solid var(--gray-bd);
            transition: border-color 0.2s, box-shadow 0.2s;
            padding: 5px 10px; height: 32px;
        }
        .tr-input:focus {
            border-color: var(--maroon); box-shadow: 0 0 0 3px rgba(123,29,29,0.1);
            outline: none;
        }
        .tr-input.readonly-field {
            background: var(--gray-lt); color: var(--gray-md);
            font-weight: 600; cursor: default;
        }
        .tr-select {
            font-size: 12px; border-radius: 6px; height: 32px;
            border: 1.5px solid var(--maroon); font-weight: 700;
            color: var(--gray-dk); padding: 0 8px;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        .tr-select:focus { border-color: var(--maroon-dk); box-shadow: 0 0 0 3px rgba(123,29,29,0.1); }

        /* Visual checklist section */
        .checklist-card {
            border: none; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
            background: #fff;
        }
        .checklist-header {
            background: linear-gradient(90deg, var(--maroon) 0%, var(--maroon-lt) 100%);
            color: #fff; font-size: 11px; font-weight: 700;
            letter-spacing: 1px; text-transform: uppercase;
            padding: 8px 14px; border-radius: 8px 8px 0 0;
            text-align: center;
        }
        .checklist-item {
            display: flex; justify-content: space-between; align-items: center;
            padding: 6px 10px; border-bottom: 1px solid #f5f5f5;
            transition: background 0.15s;
        }
        .checklist-item:hover { background: #fdf5f5; }
        .checklist-item:last-child { border-bottom: none; }
        .checklist-item-name { font-size: 11px; font-weight: 600; color: var(--gray-dk); max-width: 70%; }
        .checklist-select {
            font-size: 11px; font-weight: 700; border-radius: 5px;
            border: 1.5px solid var(--gray-bd); padding: 2px 6px;
            min-width: 75px; text-align: center; cursor: pointer;
        }

        /* Performance table */
        .perf-card {
            border: none; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
            overflow: hidden;
        }
        .perf-card-header {
            background: linear-gradient(90deg, var(--maroon-dk) 0%, var(--maroon) 100%);
            color: #fff; font-size: 12px; font-weight: 700;
            letter-spacing: 0.8px; padding: 10px 16px;
        }
        .perf-table { font-size: 11px; }
        .perf-table thead tr th {
            background-color: var(--gray-dk) !important; color: #fff !important;
            font-size: 10px; font-weight: 700; vertical-align: middle;
            text-align: center; padding: 6px 4px; border-color: #555;
        }
        .perf-table thead tr th.th-data1 { background-color: var(--maroon) !important; }
        .perf-table thead tr th.th-data2 { background-color: #7B1D1D !important; }
        .perf-table tbody td { vertical-align: middle; padding: 3px; }
        .perf-table .form-control {
            font-size: 11px; padding: 2px 4px; height: 28px;
            border-radius: 4px; border: 1px solid #ccc; text-align: center;
        }
        .perf-table .form-control:focus { border-color: var(--maroon); box-shadow: 0 0 0 2px rgba(123,29,29,0.1); }
        .std-label {
            display: block; font-size: 9px; font-weight: 700;
            color: #ffc107; margin-top: 2px;
        }
        .std-label-badge {
            display: block; font-size: 10px; font-weight: 700;
            color: #7B1D1D; background: #fdf3d0; margin-top: 3px;
            padding: 1px 4px; border-radius: 3px;
        }

        /* Bottom cards */
        .bottom-card {
            border: none; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
            overflow: hidden;
        }
        .bottom-card-header {
            background: linear-gradient(90deg, var(--maroon) 0%, var(--maroon-lt) 100%);
            color: #fff; font-size: 11px; font-weight: 700;
            text-align: center; padding: 8px;
        }
        .bottom-table { font-size: 11px; }
        .bottom-table td, .bottom-table th {
            padding: 6px 8px; vertical-align: middle;
        }
        .bottom-table th {
            background-color: #f0f0f0; color: var(--gray-dk);
            font-weight: 700; font-size: 10px;
        }
        .bottom-table .form-control {
            font-size: 11px; height: 28px; padding: 2px 6px;
            border-radius: 5px; border: 1.5px solid #ccc; text-align: center;
        }
        .bottom-table .input-group-text {
            font-size: 10px; font-weight: 700; background: #e8e8e8;
            color: var(--gray-dk); border-color: #ccc;
        }

        /* Submit button */
        .btn-submit-tr {
            background: linear-gradient(135deg, var(--maroon) 0%, var(--maroon-lt) 100%);
            color: #fff; font-weight: 700; font-size: 14px;
            border: none; border-radius: 10px; padding: 14px 0;
            width: 100%; letter-spacing: 0.5px;
            box-shadow: 0 4px 15px rgba(123,29,29,0.3);
            transition: all 0.2s; cursor: pointer;
        }
        .btn-submit-tr:hover {
            background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 100%);
            box-shadow: 0 6px 20px rgba(123,29,29,0.4);
            transform: translateY(-1px);
        }

        /* =============================================
           APPROVAL DASHBOARD
        ============================================= */
        .pipeline-step { display:inline-flex; align-items:center; gap:4px; font-size:10px; font-weight:600; padding:3px 8px; border-radius:20px; border:1px solid #dee2e6; background:#f8f9fa; color:#6c757d; white-space:nowrap; }
        .pipeline-step.done   { background:#d1e7dd; color:#0a3622; border-color:#a3cfbb; }
        .pipeline-step.active { background:#fff3cd; color:#664d03; border-color:#ffc107; }
        .pipeline-step.reject { background:#f8d7da; color:#58151c; border-color:#f1aeb5; }
        .pipeline-arrow { color:#adb5bd; font-size:9px; margin:0 2px; }
        .approval-table th { font-size:11px; vertical-align:middle; background:linear-gradient(90deg,#5a1414,#7B1D1D); color:#fff; }
        .excel-filter-btn { cursor:pointer; margin-left:4px; padding:2px 4px; }
        .excel-filter-btn:hover { opacity:0.8; }
        .excel-filter-panel {
            position:absolute; top:100%; left:0; z-index:2000;
            background:#fff; border:1px solid #d0d0d0; border-radius:6px;
            box-shadow:0 6px 18px rgba(0,0,0,0.2); padding:10px;
            min-width:200px; max-width:260px; margin-top:4px;
            color:#333; font-weight:normal; text-transform:none; letter-spacing:normal;
        }
        .excel-filter-list { max-height:180px; overflow-y:auto; border:1px solid #eee; border-radius:4px; padding:4px 6px; }
        .excel-filter-list label { display:block; font-size:12px; font-weight:normal; padding:2px 0; cursor:pointer; }
        .excel-filter-actions { font-size:11px; }
        .excel-filter-actions a { color:#7B1D1D; text-decoration:none; cursor:pointer; }
        .excel-filter-actions a:hover { text-decoration:underline; }
        .excel-filter-footer { display:flex; gap:6px; margin-top:8px; }
        .excel-filter-footer .btn { flex:1; font-size:11px; padding:4px 8px; }
        .approval-table td { font-size:12px; vertical-align:middle; }
        .approval-table tr:hover td { background-color:#fdf5f5; transition: background 0.15s; }
        .badge-pending  { background-color:#ffc107; color:#212529; }
        .badge-approved { background-color:#198754; color:#fff; }
        .badge-rejected { background-color:#dc3545; color:#fff; }
        .badge-waiting  { background-color:#6c757d; color:#fff; }
        #modalRejectReason .modal-header { background: linear-gradient(90deg, var(--maroon-dk), var(--maroon)); color:#fff; }
    </style>
</head>
<body>

<!-- ===================================================
     TOP NAVBAR (shared semua role)
=================================================== -->
<div class="top-navbar d-flex justify-content-between align-items-center flex-nowrap">

    <div class="d-flex gap-2 align-items-center flex-wrap">
        <?php
/**
 * Render tabel approval.
 * Membaca data dari tabel utama (result_test_run / final_inspection_data / packing_data)
 * dan membaca status approval dari tabel `approvals` (tabel terpisah).
 *
 * @param string $dataTable  Tabel data utama: 'result_test_run', 'final_inspection_data', 'packing_data'
 * @param string $stage      Nilai stage di tabel approvals: 'Test_Running', 'Final_Inspection', 'Packing'
 * @param array  $levels     Urutan role approver beserta label DB-nya:
 *                           [ ['role_key'=>'Foreman','label'=>'Foreman'], ... ]
 * @param string $role       Role user login (sudah strtolower)
 * @param mysqli $koneksi    Koneksi DB
 */
function renderApprovalTable($dataTable, $stage, $levels, $role, $koneksi) {

    // Mapping role session (lowercase) ke nilai role di tabel approvals
    $roleMap = [
        'foreman'           => 'Foreman',
        'supervisor'        => 'Supervisor',
        'assistant_manager' => 'Asst_Manager',
        'asisten_manager'   => 'Asst_Manager',
        'manager'           => 'Asst_Manager',
    ];
    // Cari role_key DB dari role session yang aktif
    $myRoleDB = null;
    foreach ($roleMap as $sessionKey => $dbVal) {
        if (strpos($role, $sessionKey) !== false) {
            $myRoleDB = $dbVal;
            break;
        }
    }
    // Apakah role ini punya hak approve di modul ini?
    $canApprove = false;
    $myIdx      = -1;
    foreach ($levels as $i => $lvl) {
        if ($lvl['role_key'] === $myRoleDB) {
            $canApprove = true;
            $myIdx      = $i;
            break;
        }
    }

    // Cek tabel data utama ada
    $tblCheck = mysqli_query($koneksi, "SHOW TABLES LIKE '$dataTable'");
    if (!$tblCheck || mysqli_num_rows($tblCheck) === 0) {
        echo '<div class="alert alert-info mb-0">
                <i class="fa-solid fa-circle-info me-2"></i>
                Tabel data <strong>'.$dataTable.'</strong> belum ada di database.
              </div>';
        return;
    }

    // Filter kolom ala Excel: Engine Model & Operator bisa pilih BANYAK nilai sekaligus
    // (checkbox), Tgl Submit pakai rentang dari-sampai. Engine No pakai search teks
    // (bukan checkbox, soalnya variasi nomornya kebanyakan). Nama parameter unik per stage.
    $filterPfx    = strtolower($stage);
    $fltEngineNo  = trim($_GET['flt_engineno_' . $filterPfx] ?? '');
    $fltModels    = array_filter((array) ($_GET['flt_model_' . $filterPfx] ?? []));
    $fltOperators = array_filter((array) ($_GET['flt_operator_' . $filterPfx] ?? []));
    $fltDateFrom  = trim($_GET['flt_datefrom_' . $filterPfx] ?? '');
    $fltDateTo    = trim($_GET['flt_dateto_' . $filterPfx] ?? '');

    $dateCol = ($stage === 'Test_Running') ? 'test_date' : 'created_at';

    $whereParts = [];
    if ($fltEngineNo !== '') {
        $whereParts[] = "engine_no LIKE '%" . mysqli_real_escape_string($koneksi, $fltEngineNo) . "%'";
    }
    if (count($fltModels) > 0) {
        $esc = array_map(function($v) use ($koneksi) { return "'" . mysqli_real_escape_string($koneksi, $v) . "'"; }, $fltModels);
        $whereParts[] = "engine_model IN (" . implode(',', $esc) . ")";
    }
    if (count($fltOperators) > 0) {
        $esc = array_map(function($v) use ($koneksi) { return "'" . mysqli_real_escape_string($koneksi, $v) . "'"; }, $fltOperators);
        $whereParts[] = "operator_name IN (" . implode(',', $esc) . ")";
    }
    if ($fltDateFrom !== '') {
        $whereParts[] = "DATE(`$dateCol`) >= '" . mysqli_real_escape_string($koneksi, $fltDateFrom) . "'";
    }
    if ($fltDateTo !== '') {
        $whereParts[] = "DATE(`$dateCol`) <= '" . mysqli_real_escape_string($koneksi, $fltDateTo) . "'";
    }
    $whereSql = count($whereParts) > 0 ? ('WHERE ' . implode(' AND ', $whereParts)) : '';
    $anyFilterActive = ($fltEngineNo !== '' || count($fltModels) > 0 || count($fltOperators) > 0 || $fltDateFrom !== '' || $fltDateTo !== '');

    // Ambil daftar pilihan unik buat checklist filter (dari SEMUA data, bukan yang sudah
    // difilter, supaya pilihan lain tetap terlihat & bisa dicentang meski sedang memfilter).
    $modelOptions = [];
    $mq = mysqli_query($koneksi, "SELECT DISTINCT engine_model FROM `$dataTable` WHERE engine_model IS NOT NULL AND engine_model != '' ORDER BY engine_model ASC");
    if ($mq) while ($mr = mysqli_fetch_assoc($mq)) $modelOptions[] = $mr['engine_model'];

    $operatorOptions = [];
    $oq = mysqli_query($koneksi, "SELECT DISTINCT operator_name FROM `$dataTable` WHERE operator_name IS NOT NULL AND operator_name != '' ORDER BY operator_name ASC");
    if ($oq) while ($or_ = mysqli_fetch_assoc($oq)) $operatorOptions[] = $or_['operator_name'];

    // Paginasi: 50 data per halaman. Nama parameter GET unik per stage,
    // supaya kalau ada 2+ tabel approval di halaman yang sama, halamannya independen.
    $pageKey  = 'pg_' . strtolower($stage);
    $perPage  = 50;
    $curPage  = max(1, intval($_GET[$pageKey] ?? 1));
    $offset   = ($curPage - 1) * $perPage;

    $totalRes   = mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM `$dataTable` $whereSql");
    $totalRows  = $totalRes ? (int) mysqli_fetch_assoc($totalRes)['c'] : 0;
    $totalPages = max(1, ceil($totalRows / $perPage));
    if ($curPage > $totalPages) $curPage = $totalPages;
    $offset = ($curPage - 1) * $perPage;

    // Ambil data submit operator (difilter + dibatasi per halaman)
    $rows = mysqli_query($koneksi,
        "SELECT * FROM `$dataTable` $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset"
    );
    if (!$rows) {
        echo '<div class="alert alert-warning mb-0">Query gagal: '.mysqli_error($koneksi).'</div>';
        return;
    }

    // Ambil semua approval record untuk stage ini sekaligus (biar tidak N+1 query)
    $stage_esc    = mysqli_real_escape_string($koneksi, $stage);
    $allApprovals = [];
    $apvQuery = mysqli_query($koneksi,
        "SELECT * FROM approvals WHERE stage = '$stage_esc' ORDER BY id ASC"
    );
    if ($apvQuery) {
        while ($apvRow = mysqli_fetch_assoc($apvQuery)) {
            // Index: [test_run_id][role] = row
            $allApprovals[$apvRow['test_run_id']][$apvRow['role']] = $apvRow;
        }
    }

    // Deteksi record mana yang PERNAH di-rework, pakai kolom is_reworked langsung
    // (lebih pasti daripada nebak dari checklist - soalnya rework bisa aja cuma
    // ngedit angka doang, nggak nyentuh checklist sama sekali).
    $reworkedIds = [];
    $rq = mysqli_query($koneksi, "SELECT id FROM `$dataTable` WHERE is_reworked = 1");
    if ($rq) while ($rr = mysqli_fetch_assoc($rq)) $reworkedIds[(int)$rr['id']] = true;
?>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <?php if ($anyFilterActive): ?>
        <a href="<?php
            $keepParams = $_GET;
            foreach (['flt_engineno_', 'flt_model_', 'flt_operator_', 'flt_datefrom_', 'flt_dateto_', 'pg_'] as $pfx) unset($keepParams[$pfx . $filterPfx]);
            echo htmlspecialchars('index.php?' . http_build_query($keepParams));
        ?>" onclick="saveApprovalTabState();" class="btn btn-sm btn-outline-secondary fw-bold">
            <i class="fa-solid fa-xmark me-1"></i>Reset Semua Filter
        </a>
        <?php else: ?>
        <span></span>
        <?php endif; ?>
        <?php
            $exportParams = $_GET;
            $exportParams['stage'] = $stage;
            $exportBase = 'export_approval_csv.php?' . http_build_query($exportParams);
        ?>
        <div class="dropdown">
            <button class="btn btn-sm fw-bold dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="background:#198754;color:#fff;">
                <i class="fa-solid fa-file-export me-1"></i>Export<?php echo $anyFilterActive ? ' (sesuai filter)' : ''; ?>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="<?php echo htmlspecialchars($exportBase . '&format=csv'); ?>"><i class="fa-solid fa-file-csv me-2 text-success"></i>Export CSV (.csv)</a></li>
                <li><a class="dropdown-item" href="<?php echo htmlspecialchars($exportBase . '&format=xlsx'); ?>"><i class="fa-solid fa-file-excel me-2 text-success"></i>Export Excel (.xlsx)</a></li>
            </ul>
        </div>
    </div>
    <div class="table-responsive">
    <table class="table table-bordered table-hover approval-table mb-0">
        <thead>
            <tr>
                <th style="width:40px;">#</th>
                <th style="position:relative;">
                    Engine No.
                    <span class="excel-filter-btn" onclick="toggleFilterPanel('fp_engineno_<?php echo $filterPfx; ?>')">
                        <i class="fa-solid fa-magnifying-glass" style="font-size:10px; color:<?php echo $fltEngineNo !== '' ? '#ffc107' : 'rgba(255,255,255,0.6)'; ?>;"></i>
                    </span>
                    <div id="fp_engineno_<?php echo $filterPfx; ?>" class="excel-filter-panel" style="display:none; min-width:200px;">
                        <label class="d-block mb-1" style="font-size:11px;font-weight:600;">Cari Engine No.</label>
                        <input type="text" id="engineno_<?php echo $filterPfx; ?>" class="form-control form-control-sm mb-2"
                               placeholder="Ketik nomor engine..." value="<?php echo htmlspecialchars($fltEngineNo); ?>"
                               onkeydown="if(event.key==='Enter'){applyExcelSearch('<?php echo $filterPfx; ?>');}">
                        <div class="excel-filter-footer">
                            <button type="button" class="btn btn-sm fw-bold" style="background:#7B1D1D;color:#fff;" onclick="applyExcelSearch('<?php echo $filterPfx; ?>')">Cari</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeFilterPanel(this)">Batal</button>
                        </div>
                    </div>
                </th>
                <th style="position:relative;">
                    Engine Model
                    <span class="excel-filter-btn" onclick="toggleFilterPanel('fp_model_<?php echo $filterPfx; ?>')">
                        <i class="fa-solid fa-filter" style="font-size:10px; color:<?php echo count($fltModels) > 0 ? '#ffc107' : 'rgba(255,255,255,0.6)'; ?>;"></i>
                    </span>
                    <div id="fp_model_<?php echo $filterPfx; ?>" class="excel-filter-panel" style="display:none;">
                        <input type="text" class="excel-filter-search form-control form-control-sm mb-1" placeholder="Cari model..." oninput="filterPanelSearch(this)">
                        <div class="excel-filter-actions mb-1">
                            <a href="#" onclick="checkAllInPanel(this);return false;">Pilih Semua</a> &middot;
                            <a href="#" onclick="uncheckAllInPanel(this);return false;">Kosongkan</a>
                        </div>
                        <div class="excel-filter-list">
                            <?php foreach ($modelOptions as $mo): ?>
                            <label><input type="checkbox" value="<?php echo htmlspecialchars($mo); ?>" <?php echo in_array($mo, $fltModels) ? 'checked' : ''; ?>> <?php echo htmlspecialchars($mo); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="excel-filter-footer">
                            <button type="button" class="btn btn-sm fw-bold" style="background:#7B1D1D;color:#fff;" onclick="applyExcelFilter('<?php echo $filterPfx; ?>', 'flt_model_<?php echo $filterPfx; ?>', this)">Terapkan</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeFilterPanel(this)">Batal</button>
                        </div>
                    </div>
                </th>
                <th style="position:relative;">
                    Operator
                    <span class="excel-filter-btn" onclick="toggleFilterPanel('fp_operator_<?php echo $filterPfx; ?>')">
                        <i class="fa-solid fa-filter" style="font-size:10px; color:<?php echo count($fltOperators) > 0 ? '#ffc107' : 'rgba(255,255,255,0.6)'; ?>;"></i>
                    </span>
                    <div id="fp_operator_<?php echo $filterPfx; ?>" class="excel-filter-panel" style="display:none;">
                        <input type="text" class="excel-filter-search form-control form-control-sm mb-1" placeholder="Cari operator..." oninput="filterPanelSearch(this)">
                        <div class="excel-filter-actions mb-1">
                            <a href="#" onclick="checkAllInPanel(this);return false;">Pilih Semua</a> &middot;
                            <a href="#" onclick="uncheckAllInPanel(this);return false;">Kosongkan</a>
                        </div>
                        <div class="excel-filter-list">
                            <?php foreach ($operatorOptions as $oo): ?>
                            <label><input type="checkbox" value="<?php echo htmlspecialchars($oo); ?>" <?php echo in_array($oo, $fltOperators) ? 'checked' : ''; ?>> <?php echo htmlspecialchars($oo); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <div class="excel-filter-footer">
                            <button type="button" class="btn btn-sm fw-bold" style="background:#7B1D1D;color:#fff;" onclick="applyExcelFilter('<?php echo $filterPfx; ?>', 'flt_operator_<?php echo $filterPfx; ?>', this)">Terapkan</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeFilterPanel(this)">Batal</button>
                        </div>
                    </div>
                </th>
                <th style="position:relative;">
                    Tgl Submit
                    <span class="excel-filter-btn" onclick="toggleFilterPanel('fp_date_<?php echo $filterPfx; ?>')">
                        <i class="fa-solid fa-filter" style="font-size:10px; color:<?php echo ($fltDateFrom !== '' || $fltDateTo !== '') ? '#ffc107' : 'rgba(255,255,255,0.6)'; ?>;"></i>
                    </span>
                    <div id="fp_date_<?php echo $filterPfx; ?>" class="excel-filter-panel" style="display:none; min-width:220px;">
                        <label class="d-block mb-1" style="font-size:11px;font-weight:600;">Dari tanggal</label>
                        <input type="date" id="datefrom_<?php echo $filterPfx; ?>" class="form-control form-control-sm mb-2" value="<?php echo htmlspecialchars($fltDateFrom); ?>">
                        <label class="d-block mb-1" style="font-size:11px;font-weight:600;">Sampai tanggal</label>
                        <input type="date" id="dateto_<?php echo $filterPfx; ?>" class="form-control form-control-sm mb-2" value="<?php echo htmlspecialchars($fltDateTo); ?>">
                        <div class="excel-filter-footer">
                            <button type="button" class="btn btn-sm fw-bold" style="background:#7B1D1D;color:#fff;" onclick="applyExcelDateFilter('<?php echo $filterPfx; ?>')">Terapkan</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="closeFilterPanel(this)">Batal</button>
                        </div>
                    </div>
                </th>
                <th>Pipeline Approval</th>
                <th>Status</th>
                <?php if($myRoleDB): ?><th style="width:190px;">Aksi</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php
        $no = 1; $found = false;
        while ($row = mysqli_fetch_assoc($rows)):
            $found     = true;
            $recordId  = $row['id'];
            $apvRecord = $allApprovals[$recordId] ?? [];

            // Hitung status tiap level & status akhir
            $levelStatus  = [];  // ['Foreman' => 'approved'/'rejected'/'pending', ...]
            $finalStatus  = 'Pending';
            $allApproved  = true;
            $anyRejected  = false;
            $rejectNote   = '';

            foreach ($levels as $lvl) {
                $rk  = $lvl['role_key'];
                $apv = $apvRecord[$rk] ?? null;
                if ($apv) {
                    $levelStatus[$rk] = $apv['status']; // 'approved' or 'rejected'
                    if ($apv['status'] === 'rejected') {
                        $anyRejected = true;
                        $rejectNote  = $apv['rejection_note'] ?? '';
                        $allApproved = false;
                    }
                } else {
                    $levelStatus[$rk] = 'pending';
                    $allApproved      = false;
                }
            }
            if ($anyRejected)  $finalStatus = 'Rejected';
            elseif ($allApproved) $finalStatus = 'Approved';

            // Status role saya sendiri
            $myStatus   = $myRoleDB ? ($levelStatus[$myRoleDB] ?? 'pending') : 'pending';

            // Cek prerequisite (level sebelumnya harus approved)
            $prereqOk      = true;
            $anyPrevReject = false;
            for ($pi = 0; $pi < $myIdx; $pi++) {
                $prevKey = $levels[$pi]['role_key'];
                $prevSt  = $levelStatus[$prevKey] ?? 'pending';
                if ($prevSt === 'rejected') { $anyPrevReject = true; break; }
                if ($prevSt !== 'approved') { $prereqOk = false; }
            }

            $badgeClass = ($finalStatus==='Approved') ? 'badge-approved'
                        : (($finalStatus==='Rejected') ? 'badge-rejected' : 'badge-pending');
            $badgeIcon  = ($finalStatus==='Approved') ? 'fa-circle-check'
                        : (($finalStatus==='Rejected') ? 'fa-circle-xmark' : 'fa-clock');
        ?>
            <tr>
                <td class="text-center"><?php echo $no++; ?></td>
                <td class="fw-bold"><?php echo htmlspecialchars($row['engine_no'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars($row['engine_model'] ?? '-'); ?></td>
                <td><?php echo htmlspecialchars($row['operator_name'] ?? '-'); ?></td>
                <td><?php
                    $tgl = $row['test_date'] ?? $row['created_at'] ?? null;
                    echo $tgl ? date('d/m/Y', strtotime($tgl)) : '-';
                ?></td>

                <!-- Pipeline -->
                <td>
                    <div class="d-flex align-items-start flex-wrap gap-1">
                    <?php foreach ($levels as $i => $lvl):
                        $st  = $levelStatus[$lvl['role_key']] ?? 'pending';
                        $lbl = $lvl['label'];
                        $cls = ($st==='approved') ? 'done' : (($st==='rejected') ? 'reject' : 'active');
                        $ico = ($st==='approved') ? 'fa-check' : (($st==='rejected') ? 'fa-xmark' : 'fa-hourglass-half');
                        $apvRow = $apvRecord[$lvl['role_key']] ?? null;
                        echo '<div class="d-flex flex-column align-items-center">';
                        echo '<span class="pipeline-step '.$cls.'"><i class="fa-solid '.$ico.' me-1"></i>'.$lbl.'</span>';
                        if ($apvRow && !empty($apvRow['created_at'])) {
                            echo '<span class="text-muted" style="font-size:9px;margin-top:2px;">' . date('d/m/y H:i', strtotime($apvRow['created_at'])) . '</span>';
                        }
                        echo '</div>';
                        if ($i < count($levels)-1) echo '<span class="pipeline-arrow" style="margin-top:6px;"><i class="fa-solid fa-chevron-right"></i></span>';
                    endforeach; ?>
                    </div>
                    <?php if ($rejectNote): ?>
                        <div class="mt-1 text-danger" style="font-size:10px;">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo htmlspecialchars($rejectNote); ?>
                        </div>
                    <?php endif; ?>
                </td>

                <td class="text-center">
                    <span class="badge <?php echo $badgeClass; ?> px-2 py-1" style="font-size:11px;">
                        <i class="fa-solid <?php echo $badgeIcon; ?> me-1"></i><?php echo $finalStatus; ?>
                    </span>
                    <?php if (isset($reworkedIds[$recordId])): ?>
                    <div class="mt-1">
                        <span class="badge px-2 py-1" style="font-size:9px; background:#997404; color:#fff;">
                            <i class="fa-solid fa-rotate me-1"></i>Rework
                        </span>
                        <?php if (!empty($row['reworked_by'])): ?>
                        <div class="text-muted" style="font-size:9px; margin-top:2px;">
                            oleh <?php echo htmlspecialchars($row['reworked_by']); ?><?php echo !empty($row['reworked_at']) ? ' · ' . date('d/m/y H:i', strtotime($row['reworked_at'])) : ''; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </td>

                <!-- Tombol aksi -->
                <?php if ($myRoleDB): ?>
                <td class="text-center">
                    <?php $modul_detail = $stage === 'Test_Running' ? 'test_running' : ($stage === 'Final_Inspection' ? 'final_inspection' : 'packing'); ?>
                    <?php if (!$canApprove): ?>
                        <!-- Role ini bukan approver di stage ini (mis. Supervisor lihat Test Running) -
                             tetap boleh Review data-nya, tapi tidak bisa Approve/Reject. -->
                        <div class="d-flex flex-column align-items-center gap-1">
                            <span class="badge <?php echo $badgeClass; ?> px-2 py-1" style="font-size:10px;">
                                <i class="fa-solid <?php echo $badgeIcon; ?> me-1"></i><?php echo $finalStatus; ?>
                            </span>
                            <button class="btn btn-sm" style="background:#e9ecef;color:#333;font-size:10px;padding:2px 8px;"
                                    onclick="lihatDetail(<?php echo $recordId; ?>, '<?php echo $modul_detail; ?>', <?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>', true)">
                                <i class="fa-solid fa-eye me-1"></i>Review
                            </button>
                        </div>
                    <?php elseif ($myStatus === 'approved'): ?>
                        <div class="d-flex flex-column align-items-center gap-1">
                            <span class="badge badge-approved px-2 py-1" style="font-size:10px;">
                                <i class="fa-solid fa-check me-1"></i>Sudah Approved
                            </span>
                            <button class="btn btn-sm" style="background:#e9ecef;color:#333;font-size:10px;padding:2px 8px;"
                                    onclick="lihatDetail(<?php echo $recordId; ?>, '<?php echo $modul_detail; ?>', <?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>', true)">
                                <i class="fa-solid fa-eye me-1"></i>Review
                            </button>
                        </div>
                    <?php elseif ($myStatus === 'rejected'): ?>
                        <div class="d-flex flex-column align-items-center gap-1">
                            <span class="badge badge-rejected px-2 py-1" style="font-size:10px;">
                                <i class="fa-solid fa-xmark me-1"></i>Sudah Rejected
                            </span>
                            <button class="btn btn-sm" style="background:#e9ecef;color:#333;font-size:10px;padding:2px 8px;"
                                    onclick="lihatDetail(<?php echo $recordId; ?>, '<?php echo $modul_detail; ?>', <?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>', true)">
                                <i class="fa-solid fa-eye me-1"></i>Review
                            </button>
                        </div>
                    <?php elseif ($anyPrevReject): ?>
                        <div class="d-flex flex-column align-items-center gap-1">
                            <span class="badge badge-waiting px-2 py-1" style="font-size:10px;">
                                <i class="fa-solid fa-ban me-1"></i>Ada yang Direject
                            </span>
                            <button class="btn btn-sm" style="background:#e9ecef;color:#333;font-size:10px;padding:2px 8px;"
                                    onclick="lihatDetail(<?php echo $recordId; ?>, '<?php echo $modul_detail; ?>', <?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>', true)">
                                <i class="fa-solid fa-eye me-1"></i>Review
                            </button>
                        </div>
                    <?php elseif (!$prereqOk): ?>
                        <span class="badge badge-waiting px-2 py-1" style="font-size:10px;">
                            <i class="fa-solid fa-lock me-1"></i>Tunggu Level Sebelumnya
                        </span>
                    <?php else: ?>
                        <div class="d-flex gap-1 justify-content-center">
                            <button class="btn btn-sm fw-bold"
                                    style="background:#5a1414;color:#fff;border:none;"
                                    onclick="lihatDetail(<?php echo $recordId; ?>, '<?php echo $modul_detail; ?>', <?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>')">
                                <i class="fa-solid fa-magnifying-glass me-1"></i>Detail
                            </button>
                            <button class="btn btn-success btn-sm fw-bold"
                                    onclick="doApprove(<?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>')">
                                <i class="fa-solid fa-check me-1"></i>Approve
                            </button>
                            <button class="btn btn-danger btn-sm fw-bold"
                                    onclick="openRejectModal(<?php echo $recordId; ?>, '<?php echo $stage; ?>', '<?php echo $myRoleDB; ?>')">
                                <i class="fa-solid fa-xmark me-1"></i>Reject
                            </button>
                        </div>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endwhile; ?>
        <?php if (!$found): ?>
            <tr>
                <td colspan="<?php echo $myRoleDB ? 8 : 7; ?>" class="text-center text-muted py-5">
                    <i class="fa-solid fa-inbox fa-2x mb-2 d-block"></i>
                    Belum ada data yang disubmit operator.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
    <?php if ($totalRows > 0): ?>
    <div class="d-flex justify-content-between align-items-center mt-2 px-1" style="font-size:12px;">
        <span class="text-muted">
            Menampilkan <?php echo $offset + 1; ?>–<?php echo min($offset + $perPage, $totalRows); ?> dari <?php echo $totalRows; ?> data
            (Halaman <?php echo $curPage; ?> / <?php echo $totalPages; ?>)
        </span>
        <div class="d-flex gap-2">
            <?php
            $qsParams = $_GET;
            $qsParams[$pageKey] = max(1, $curPage - 1);
            $prevUrl = 'index.php?' . http_build_query($qsParams);
            $qsParams[$pageKey] = min($totalPages, $curPage + 1);
            $nextUrl = 'index.php?' . http_build_query($qsParams);
            ?>
            <a href="<?php echo htmlspecialchars($prevUrl); ?>"
               onclick="saveApprovalTabState();"
               class="btn btn-sm <?php echo $curPage <= 1 ? 'btn-secondary disabled' : 'btn-outline-secondary'; ?> fw-bold">
                <i class="fa-solid fa-chevron-left me-1"></i>Previous
            </a>
            <a href="<?php echo htmlspecialchars($nextUrl); ?>"
               onclick="saveApprovalTabState();"
               class="btn btn-sm <?php echo $curPage >= $totalPages ? 'btn-secondary disabled' : 'btn-outline-secondary'; ?> fw-bold">
                Next<i class="fa-solid fa-chevron-right ms-1"></i>
            </a>
        </div>
    </div>
    <?php endif; ?>
<?php
} // end renderApprovalTable
?>


<?php if($is_operator): ?>
            <i class="fa-solid fa-industry text-white opacity-75 me-1" style="font-size:16px;"></i>
            <button type="button" class="btn qc-nav-btn active" id="btn-test-running" onclick="switchModule('test-running')">
                <i class="fa-solid fa-gauge-high me-1"></i>Test Running
            </button>
            <button type="button" class="btn qc-nav-btn" id="btn-final-inspection" onclick="switchModule('final-inspection')">
                <i class="fa-solid fa-clipboard-list me-1"></i>Final Inspection
            </button>
            <button type="button" class="btn qc-nav-btn" id="btn-packing" onclick="switchModule('packing')">
                <i class="fa-solid fa-box me-1"></i>Packing
            </button>
            <?php if($is_approver): ?>
            <div style="width:1px; background:rgba(255,255,255,0.3); height:24px; margin:0 4px; align-self:center;"></div>
            <button type="button" class="btn qc-nav-btn" id="btn-approval-mode" onclick="switchToApprovalMode()"
                    style="background:rgba(255,255,255,0.15); border-color:rgba(255,255,255,0.5);">
                <i class="fa-solid fa-clipboard-check me-1"></i>Approval
            </button>
            <?php endif; ?>
        <?php elseif($is_approver): ?>
            <i class="fa-solid fa-check-double text-white opacity-75 me-1" style="font-size:16px;"></i>
            <button type="button" class="btn approval-nav-btn active" id="btn-test-running" onclick="switchModule('test-running')">
                <i class="fa-solid fa-gauge-high me-1"></i>Test Running
            </button>
            <button type="button" class="btn approval-nav-btn" id="btn-final-inspection" onclick="switchModule('final-inspection')">
                <i class="fa-solid fa-clipboard-list me-1"></i>Final Inspection
            </button>
            <button type="button" class="btn approval-nav-btn" id="btn-packing" onclick="switchModule('packing')">
                <i class="fa-solid fa-box me-1"></i>Packing
            </button>
            <?php if($can_batch_pdf): ?>
            <div style="width:1px; background:rgba(255,255,255,0.3); height:24px; margin:0 4px;"></div>
            <a href="batch_pdf.php" class="btn qc-nav-btn" style="background:rgba(255,255,255,0.15); border-color:rgba(255,255,255,0.5);">
                <i class="fa-solid fa-file-pdf me-1"></i>Batch PDF
            </a>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="d-flex align-items-center gap-2">
        <?php if(!empty($_SESSION['qy_multi'])): ?>
        <a href="../portal/pilih.php?lihat=1" class="btn qc-nav-btn" title="Pindah ke aplikasi QC lain (E-Display QC)"
           style="background:rgba(255,255,255,0.15); border-color:rgba(255,255,255,0.5);">
            <i class="fa-solid fa-shuffle me-1"></i>Pindah Aplikasi
        </a>
        <?php endif; ?>
        <?php if($is_admin_up): ?>
        <a href="kelola_user.php" class="btn qc-nav-btn" style="background:rgba(255,255,255,0.15); border-color:rgba(255,255,255,0.5);">
            <i class="fa-solid fa-users-gear me-1"></i>Kelola User
        </a>
        <a href="status_kirim_produksi.php" class="btn qc-nav-btn" title="Status pengiriman data ke sistem produksi" style="background:rgba(255,255,255,0.15); border-color:rgba(255,255,255,0.5);">
            <i class="fa-solid fa-paper-plane me-1"></i>Kirim Produksi
        </a>
        <?php endif; ?>
        <div class="user-pill">
            <i class="fa-solid fa-user-gear text-white opacity-75" style="font-size:13px;"></i>
            <span class="user-name"><?php echo htmlspecialchars($_SESSION['nama_lengkap']); ?></span>
            <span class="role-badge"><?php echo htmlspecialchars(str_replace('_', ' ', $_SESSION['role'])); ?></span>
            <span class="role-badge level-<?php echo htmlspecialchars($level_akses); ?>"><?php echo htmlspecialchars(label_level($level_akses)); ?></span>
        </div>
        <a href="ganti_password.php" class="btn btn-logout" title="Ganti Password">
            <i class="fa-solid fa-key"></i>
        </a>
        <a href="logout.php" class="btn btn-logout"
           onclick="return confirm('Yakin ingin keluar?')">
            <i class="fa-solid fa-right-from-bracket me-1"></i>LOG OUT
        </a>
    </div>

</div>


<?php if($is_operator): ?>
<!-- ===================================================
     OPERATOR VIEW — FORM INPUT
=================================================== -->

<!-- ---- TAB: TEST RUNNING ---- -->
<div id="sec-test-running" class="module-section active-module">
    <div class="container-fluid pb-3">

        <!-- PANEL: DATA PERLU REWORK -->
        <div class="card mb-3 shadow-sm" id="tr_rework_panel" style="display:none;">
            <div class="card-header py-2 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background:linear-gradient(90deg,#664d03,#997404);">
                <h6 class="m-0 fw-bold text-white"><i class="fa-solid fa-triangle-exclamation me-2"></i>DATA PERLU REWORK (Test Running)</h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm rework-search-box" data-target="tr_rework_list" placeholder="Cari Engine No..." style="max-width:180px; font-size:12px;">
                    <button type="button" class="btn btn-sm fw-bold rework-search-btn" data-target="tr_rework_list" style="background:#fff;color:#664d03;">Cari</button>
                </div>
            </div>
            <div class="card-body p-2" id="tr_rework_list" style="max-height:280px; overflow-y:auto;"></div>
        </div>

        <form action="simpan_test_run.php" method="POST" enctype="multipart/form-data" onsubmit="return validateTRForm(this)" id="form-tr" autocomplete="off">
            <input type="hidden" name="edit_id" id="tr_edit_id" value="">

            <div class="card mb-3 tr-header-card">
                <div class="card-header py-0 border-0" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%); border-radius:12px 12px 0 0;">
                    <div class="d-flex align-items-center gap-2 py-2 px-1">
                        <i class="fa-solid fa-gauge-high text-white" style="font-size:18px;"></i>
                        <h5 class="card-title m-0 fw-bold text-white" style="letter-spacing:1px;">TEST RUNNING</h5>
                        <span class="ms-auto badge" style="background:rgba(255,255,255,0.2); color:#fff; font-size:10px;">Full Load</span>
                    </div>
                </div>
                <div class="card-body p-3" style="background:linear-gradient(135deg,#fff 0%,#fdf5f5 100%);">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Test Name</label>
                                <div class="col-sm-7">
                                    <input type="text" name="test_name" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="Full load" readonly>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Engine Model</label>
                                <div class="col-sm-7">
                                    <select name="engine_model" id="engine_model" class="form-select form-select-sm" style="font-size:12px;" style="font-size:12px; font-weight:500; border-color:#7B1D1D;" required>
                                        <option value="">- Pilih Model -</option>
                                        <?php 
                                        $q_model = mysqli_query($koneksi, "SELECT DISTINCT engine_model FROM master_engine_spec ORDER BY CAST(REPLACE(REPLACE(REPLACE(engine_model,'TF',''),'V',''),'-','') AS UNSIGNED) ASC, engine_model ASC");
                                        while($m = mysqli_fetch_array($q_model)) {
                                            echo "<option value='".$m['engine_model']."'>".$m['engine_model']."</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Engine No.</label>
                                <div class="col-sm-7">
                                    <input type="text" name="engine_no" class="form-control form-control-sm" style="font-size:12px;" required placeholder="Ketik No. Mesin...">
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Cont. Power</label>
                                <div class="col-sm-7">
                                    <input type="text" name="cont_power" id="cont_power" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" readonly placeholder="Menunggu model...">
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Max Power</label>
                                <div class="col-sm-7">
                                    <input type="text" name="max_power" id="max_power" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" readonly placeholder="Menunggu model...">
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Test Date</label>
                                <div class="col-sm-7">
                                    <input type="date" name="test_date" class="form-control form-control-sm" style="font-size:12px;" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Bench Test</label>
                                <div class="col-sm-7">
                                    <select name="bench_test" class="form-select form-select-sm" style="font-size:12px;">
                                        <option value="No.1 ED 22">No.1 ED 22</option>
                                        <option value="No.2 ED 22">No.2 ED 22</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Operator Name</label>
                                <div class="col-sm-7">
                                    <input type="text" class="form-control" style="font-size:12px; background:#f7f7f7; color:#666;" name="operator_name"
                                        value="<?php echo $op_area_tr ? $_SESSION['nama_lengkap'] : ''; ?>"
                                        readonly>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Lube Oil</label>
                                <div class="col-sm-7">
                                    <input type="text" name="lube_oil" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="Meditran SAE-40" readonly>
                                </div>
                            </div>

                        </div>

                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Fuel</label>
                                <div class="col-sm-7">
                                    <input type="text" name="fuel_type" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="B0" readonly>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Fuel sp. Grafity</label>
                                <div class="col-sm-7"><input type="number" name="fuel_sp_gravity" step="any" class="form-control form-control-sm" style="font-size:12px;"></div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Dry temp (°C)</label>
                                <div class="col-sm-7"><input type="number" name="dry_temp" step="any" class="form-control form-control-sm" style="font-size:12px;"></div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Wet temp (°C)</label>
                                <div class="col-sm-7"><input type="number" name="wet_temp" step="any" class="form-control form-control-sm" style="font-size:12px;"></div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Atmosphere press</label>
                                <div class="col-sm-7"><input type="number" name="atmosphere_press" step="any" class="form-control form-control-sm" style="font-size:12px;"></div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="row mb-1 align-items-center">
                                <label class="col-sm-4 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Limiter Act.</label>
                                <div class="col-sm-8">
                                    <input type="text" name="limiter_actual" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="-" readonly>
                                </div>
                            </div>
                            <div class="row mb-1 align-items-center">
                                <label class="col-sm-4 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Limiter After Set</label>
                                <div class="col-sm-8">
                                    <input type="text" name="limiter_after_set" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="-" readonly>
                                </div>
                            </div>
                            <div class="row mb-1 align-items-center">
                                <label class="col-sm-4 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Hi Idle</label>
                                <div class="col-sm-4">
                                    <input type="text" name="hi_idle_std" id="lbl_hi_idle" class="form-control form-control-sm bg-light text-secondary text-center fw-bold" readonly placeholder="-">
                                </div>
                                <div class="col-sm-4">
                                    <input type="number" name="hi_idle_actual" class="form-control form-control-sm bg-white text-center">
                                </div>
                            </div>
                            <div class="row mb-1 align-items-center">
                                <label class="col-sm-4 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Eng. Speed Max</label>
                                <div class="col-sm-8">
                                    <input type="number" name="eng_speed_max" class="form-control form-control-sm" style="font-size:12px;">
                                </div>
                            </div>
                            <div class="row mb-1 align-items-center">
                                <label class="col-sm-4 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Eng. Speed Min</label>
                                <div class="col-sm-8">
                                    <input type="number" name="eng_speed_min" class="form-control form-control-sm" style="font-size:12px;">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3 shadow-sm">
                <div class="card-body p-3">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="checklist-header">Leakage Check</div>
                            <div class="px-2" style="max-height: 200px; overflow-y: auto;">
                                <?php 
                                $q_leak = mysqli_query($koneksi, "SELECT * FROM master_visual_checklist WHERE visual_inspection='Leakage Check'");
                                while($l = mysqli_fetch_array($q_leak)) { ?>
                                    <div class="mb-2 border-bottom pb-2 chk-item-wrap">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span style="font-size:12px; max-width:70%;" class="fw-semibold"><?php echo $l['item_checking']; ?></span>
                                            <input type="hidden" name="chk_item[]" value="<?php echo $l['item_checking']; ?>">
                                            <input type="hidden" name="chk_type[]" value="Leakage Check">
                                            <select name="chk_val[]" class="form-select form-select-sm text-center fw-bold border-secondary chk-val-sel" style="min-width: 90px; max-width: 100px;">
                                                <option value="" selected>Pilih</option>
                                                <option value="Yes">Yes</option>
                                                <option value="No">No</option>
                                            </select>
                                        </div>
                                        <textarea name="chk_repair_note[]" class="form-control form-control-sm mt-1 chk-repair-note" style="font-size:11px; display:none;" rows="2" placeholder="Catatan masalah / apa yang diperbaiki..."></textarea>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>

                        <div class="col-md-4 border-start border-end">
                            <div class="checklist-header">Assembly Check</div>
                            <div class="px-2" style="max-height: 200px; overflow-y: auto;">
                                <?php 
                                $q_ass = mysqli_query($koneksi, "SELECT * FROM master_visual_checklist WHERE visual_inspection='Assembly Check'");
                                while($a = mysqli_fetch_array($q_ass)) { ?>
                                    <div class="mb-2 border-bottom pb-2 chk-item-wrap">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span style="font-size:12px; max-width:70%;" class="fw-semibold"><?php echo $a['item_checking']; ?></span>
                                            <input type="hidden" name="chk_item[]" value="<?php echo $a['item_checking']; ?>">
                                            <input type="hidden" name="chk_type[]" value="Assembly Check">
                                            <select name="chk_val[]" class="form-select form-select-sm text-center fw-bold border-secondary assembly-check-sel chk-val-sel" style="min-width: 90px; max-width: 100px;">
                                                <option value="" selected>Pilih</option>
                                                <option value="OK">OK</option>
                                                <option value="NG">NG</option>
                                            </select>
                                        </div>
                                        <textarea name="chk_repair_note[]" class="form-control form-control-sm mt-1 chk-repair-note" style="font-size:11px; display:none;" rows="2" placeholder="Catatan masalah / apa yang diperbaiki..."></textarea>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="checklist-header">Function of Component</div>
                            <div class="px-2" style="max-height: 200px; overflow-y: auto;">
                                <?php 
                                $q_fun = mysqli_query($koneksi, "SELECT * FROM master_visual_checklist WHERE visual_inspection='Function of Component'");
                                while($f = mysqli_fetch_array($q_fun)) { ?>
                                    <div class="mb-2 border-bottom pb-2 chk-item-wrap">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span style="font-size:12px; max-width:70%;" class="fw-semibold"><?php echo $f['item_checking']; ?></span>
                                            <input type="hidden" name="chk_item[]" value="<?php echo $f['item_checking']; ?>">
                                            <input type="hidden" name="chk_type[]" value="Function of Component">
                                            <select name="chk_val[]" class="form-select form-select-sm text-center fw-bold border-secondary function-comp-sel chk-val-sel" style="min-width: 90px; max-width: 100px;">
                                                <option value="" selected>Pilih</option>
                                                <option value="OK">OK</option>
                                                <option value="NG">NG</option>
                                            </select>
                                        </div>
                                        <textarea name="chk_repair_note[]" class="form-control form-control-sm mt-1 chk-repair-note" style="font-size:11px; display:none;" rows="2" placeholder="Catatan masalah / apa yang diperbaiki..."></textarea>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3 perf-card">
                <div class="perf-card-header"><i class="fa-solid fa-chart-line me-2"></i>MAIN DATA PERFORMANCE TEST (DATA 1 & DATA 2 INTEGRATED)</div>
                <div class="card-body p-2">
                    <div class="scrollable-table">
                        <table class="table table-sm table-bordered m-0 text-center align-middle">
                            <thead>
                                <tr>
                                    <th rowspan="3" style="width: 40px;">No</th>
                                    <th rowspan="3" style="min-width: 130px;">Eng. Speed min-1</th>
                                    <th colspan="8" class="th-data1">OUTPUT, TORQUE & FUEL (DATA 1)</th>
                                    <th colspan="10" class="th-data2">TEMPERATURE, PRESSURE & EMISSION (DATA 2)</th>
                                </tr>
                                <tr>
                                    <th colspan="2">Output</th>
                                    <th rowspan="2">Torque<br>(Nm)<span id="std_torque_lbl" class="std-label">-</span></th>
                                    <th rowspan="2">Load<br>(kgm)<span id="std_load_lbl" class="std-label">-</span></th>
                                    <th colspan="3">Fuel Cons</th>
                                    <th rowspan="2">Sd<br>(BSU)<span id="std_sd_lbl" class="std-label">-</span></th>
                                    <th rowspan="2">Exhaust<br>(°C)<span id="lbl_ex_r1" class="std-label">-</span></th>
                                    <th rowspan="2">Oil Temp<br>(°C)<span id="lbl_oil_r1" class="std-label">-</span></th>
                                    <th rowspan="2">LO<br>(Mpa)<span id="lbl_lo_r1" class="std-label">-</span></th>
                                    <th rowspan="2">Intake (kPa)</th>
                                    <th rowspan="2">Exhaust (kPa)</th>
                                    <th rowspan="2">NOx (ppm)</th>
                                    <th rowspan="2">CO (ppm)</th>
                                    <th rowspan="2">CO2 (%)</th>
                                    <th rowspan="2">O2 (%)</th>
                                    <th rowspan="2">Correct CO<span id="std_correct_co_lbl" class="std-label">-</span></th>
                                </tr>
                                <tr>
                                    <th>Actual (Nm)</th>
                                    <th>Corrected (kW)<span id="std_output_lbl" class="std-label">-</span></th>
                                    <th>cc/30 sec</th>
                                    <th>mm³/st<span id="std_fuel_mm3_lbl" class="std-label">-</span></th> 
                                    <th>g/kWh<span id="std_fuel_gkwh_lbl" class="std-label">-</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>1</td>
                                    <td class="text-start fw-bold" id="lbl_speed1">-</td>
                                    <td><input type="number" name="r1_actual_nm" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_corrected_kw" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_torque_nm" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_load_kgm" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_fuel_cc_30sec" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_fuel_mm3_st" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_fuel_g_kwh" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_sd_bsu" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_temp_exhaust" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_temp_oil" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_lo_press" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_intake_press" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_exhaust_press" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_nox" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_co" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_co2" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td><input type="number" name="r1_o2" step="any" class="form-control form-control-sm tr-sec-row1"></td>
                                    <td class="bg-secondary"></td>
                                </tr>
                                <tr>
                                    <td>2</td>
                                    <td class="text-start fw-bold" id="lbl_speed2">-</td>
                                    <td><input type="number" name="r2_actual_nm" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_corrected_kw" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td class="bg-secondary" colspan="6"></td>
                                    <td><input type="number" name="r2_temp_exhaust" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td class="bg-secondary"></td>
                                    <td><input type="number" name="r2_lo_press" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_intake_press" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_exhaust_press" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_nox" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_co" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_co2" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_o2" step="any" class="form-control form-control-sm tr-sec-row2"></td>
                                    <td><input type="number" name="r2_correct_co" class="form-control form-control-sm tr-sec-row2"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered m-0 text-center align-middle" style="font-size: 11px; border: 1px solid #808080;">
                            <thead>
                                <tr style="background-color: #f5e6e6; color: var(--maroon); font-weight: bold; text-align: center; vertical-align: middle;">
                                    <th rowspan="2" style="border: 1px solid #000000;">Eng. Speed</th>
                                    <th rowspan="2" style="border: 1px solid #000000;">Torque (Nm)</th>
                                    <th rowspan="2" style="border: 1px solid #000000;">Coolant (°C)<span class="std-label-badge">≤110</span></th>
                                    <th colspan="2" style="border: 1px solid #000000;">Current (A)</th> 
                                    <th rowspan="2" style="border: 1px solid #000000;">Torque Box LO<span class="std-label-badge">10-12</span></th>
                                    <th rowspan="2" style="border: 1px solid #000000;">Torque Air Intake<span class="std-label-badge">24-28</span></th>
                                    <th rowspan="2" style="border: 1px solid #000000;">Torque Bolt CW<span class="std-label-badge">25-29</span></th>
                                    <th colspan="2" style="border: 1px solid #000000;">Torque Injection pipe<span class="std-label-badge">27-37 Nm</span></th> 
                                    <th rowspan="2" style="border: 1px solid #000000;">Torque Nut Joint<span class="std-label-badge">27-37</span></th>
                                </tr>
                                <tr style="background-color: #f5e6e6; color: var(--maroon); text-align: center; vertical-align: middle; font-size: 11px;">
                                    <th style="border: 1px solid #000000; font-weight: normal;">at glow plug a</th>
                                    <th style="border: 1px solid #000000; font-weight: normal;">wire battery</th>
                                    <th style="border: 1px solid #000000; font-weight: normal;">at injector</th>
                                    <th style="border: 1px solid #000000; font-weight: normal;">at FOP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td class="fw-bold" id="lbl_speed3">-</td>
                                    <td><input type="number" name="r3_torque_nm" step="any" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_coolant_temp" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_current_glow" step="any" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_current_wire" step="any" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_switch_lo" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_pipe_air" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_bolt_cw" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_injection_injector" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_injection_fop" class="form-control form-control-sm tr-sec-row3"></td>
                                    <td><input type="number" name="r3_torque_nut_joint" class="form-control form-control-sm tr-sec-row3"></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="row g-2">
                <div class="col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="bottom-card-header">Correction Factor & Blow By</div>
                        <div style="display:none">
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-bordered m-0 text-center align-middle" style="border: 1px solid #808080; font-size: 12px; height: 100%;">
                                <tbody>
                                    <tr style="background-color: #f5e6e6; color: var(--maroon);">
                                        <td colspan="2" class="fw-bold py-2" style="width: 50%;">Correction Factor</td>
                                        <td rowspan="2" class="fw-bold py-2" style="width: 50%; vertical-align: middle;">Blow by (std &lt;0.8%)</td>
                                    </tr>
                                    <tr style="background-color: #f5e6e6; color: var(--maroon);">
                                        <td class="fw-bold py-1" style="width: 25%;">α</td>
                                        <td class="fw-bold py-1" style="width: 25%;">β</td>
                                    </tr>
                                    <tr>
                                        <td class="p-2"><input type="number" step="any" name="correction_alpha" class="form-control text-center tr-sec-correction" style="border-radius: 4px;"></td>
                                        <td class="p-2"><input type="number" step="any" name="correction_beta" class="form-control text-center tr-sec-correction" style="border-radius: 4px;"></td>
                                        <td class="p-2"><input type="number" step="any" name="blow_by" class="form-control text-center tr-sec-correction" style="border-radius: 4px;"></td>
                                    </tr>
                                    <tr style="background-color: #f5e6e6; color: var(--maroon);">
                                        <td colspan="2" class="fw-bold py-2" style="line-height: 1.3; font-size: 11px; height: 40px; vertical-align: middle;">
                                            Min eng. Speed when LO switch<br>ON &le;500 rpm
                                        </td>
                                        <td class="fw-bold py-2" style="line-height: 1.3; font-size: 11px; height: 40px; vertical-align: middle;">
                                            Distance of Pulley Crank Shaft to Ring<br>Gear (std 92-93 mm/96-97 mm)
                                        </td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" class="p-2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="min_eng_speed_lo" class="form-control text-center tr-sec-correction" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 55px; background-color: #f5e6e6; border-left: 0; font-size: 11px; color: var(--maroon);">Rpm</span>
                                            </div>
                                        </td>
                                        <td class="p-2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="pulley_distance" class="form-control text-center tr-sec-correction" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 55px; background-color: #f5e6e6; border-left: 0; font-size: 11px; color: var(--maroon);">mm</span>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm h-100">
                        <div class="bottom-card-header">Fuel Injection Timing (FIC)</div>
                        <div style="display:none">
                        </div>
                        <div class="card-body p-0">
                            <table class="table table-bordered m-0 align-middle" style="border: 1px solid #808080; font-size: 12px; height: 100%;">
                                <tbody>
                                    <tr>
                                        <td class="fw-bold table-light" style="width: 35%; padding-left: 10px; color: var(--gray-dk);">FIC standard</td>
                                        <td colspan="2" class="p-1">
                                            <input type="text" name="fic_standard" id="fic_standard" class="form-control form-control-sm fw-bold text-primary text-center bg-transparent border-0" readonly placeholder="-">
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold table-light" style="padding-left: 10px; color: var(--gray-dk);">FIC actual</td>
                                        <td class="p-1" colspan="2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="fic_actual_left" class="form-control text-center tr-sec-fic" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 50px; background: transparent; border-left: 0; border-right: 0; color: var(--gray-md);">°/</span>
                                                <input type="number" step="any" name="fic_actual_right" class="form-control text-center tr-sec-fic" style="border-radius: 0 4px 4px 0;">
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold table-light" style="padding-left: 10px; color: var(--gray-dk);">FIC before test</td>
                                        <td class="p-1" colspan="2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="fic_before_test_left" class="form-control text-center tr-sec-fic" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 50px; background: transparent; border-left: 0; border-right: 0; color: var(--gray-md);">°/</span>
                                                <input type="number" step="any" name="fic_before_test_right" class="form-control text-center tr-sec-fic" style="border-radius: 0 4px 4px 0;">
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold table-light" style="padding-left: 10px; color: var(--gray-dk);">FIC after test</td>
                                        <td class="p-1" colspan="2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="fic_after_test_left" class="form-control text-center tr-sec-fic" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 50px; background: transparent; border-left: 0; border-right: 0; color: var(--gray-md);">°/</span>
                                                <input type="number" step="any" name="fic_after_test_right" class="form-control text-center tr-sec-fic" style="border-radius: 0 4px 4px 0;">
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="fw-bold table-light" style="padding-left: 10px; color: var(--gray-dk);">Belt tension 15-20 mm</td>
                                        <td class="p-1" colspan="2">
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="any" name="belt_tension_left" class="form-control text-center tr-sec-fic" style="border-radius: 4px 0 0 4px;">
                                                <span class="input-group-text justify-content-center text-dark fw-bold" style="width: 50px; background: transparent; border-left: 0; color: var(--gray-md); border-radius: 0 4px 4px 0;">mm</span>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card shadow-sm h-100 bg-light border-secondary">
                        <div class="card-body d-flex flex-column justify-content-center align-items-center p-3">
                            <!-- Foto Engine 1, 2, 3 -->
                            <?php for($f=1; $f<=3; $f++): ?>
                            <div class="w-100 mb-2">
                                <label class="fw-bold mb-1 d-block" style="font-size:12px; color:#555;">
                                    <i class="fa-solid fa-camera me-1" style="color:#7B1D1D;"></i>Foto Engine <?php echo $f; ?>
                                </label>
                                <input type="file" name="foto_engine_<?php echo $f; ?>" id="foto_engine_<?php echo $f; ?>"
                                       accept="image/*" capture="environment"
                                       class="form-control form-control-sm foto-engine-input" style="font-size:11px; padding:3px 6px;"
                                       data-preview="preview_foto_engine_<?php echo $f; ?>">
                                <div id="preview_foto_engine_<?php echo $f; ?>" style="display:none; margin-top:4px; text-align:center;">
                                    <img src="" style="max-width:100%; max-height:80px; border-radius:6px; border:1px solid #ddd; object-fit:cover;">
                                </div>
                            </div>
                            <?php endfor; ?>
                            <?php if($op_area_tr): ?>
                            <button type="submit" class="btn-submit-tr">
                                <i class="fa-solid fa-paper-plane me-2"></i>SIMPAN DATA TEST RUN
                            </button>
                            <?php else: ?>
                            <button type="button" class="btn btn-secondary w-100 py-3 fw-bold shadow-sm" disabled>
                                <i class="fa-solid fa-lock me-2"></i>BUKAN AREA ANDA
                            </button>
                            <small class="text-muted mt-2 d-block text-center" style="font-size:11px;">
                                Anda adalah Operator <?php echo strtoupper(str_replace('_',' ',$_SESSION['role'])); ?>
                            </small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </form>

        <!-- SEARCH TEST RUNNING RESULT -->
        <div class="card mb-3 shadow-sm">
            <div class="card-header py-2 d-flex align-items-center gap-2" style="background:linear-gradient(135deg,#1a3a5c,#2563a8); border-radius:10px 10px 0 0;">
                <i class="fa-solid fa-magnifying-glass text-white" style="font-size:14px;"></i>
                <h6 class="m-0 fw-bold text-white" style="letter-spacing:0.5px;">CEK HASIL TEST RUNNING</h6>
                <span class="ms-auto" style="font-size:11px; color:rgba(255,255,255,0.7);">Masukkan Engine No. untuk melihat hasil test</span>
            </div>
            <div class="card-body p-3">
                <div class="d-flex gap-2 mb-3">
                    <input type="text" id="search_tr_engine_no" class="form-control" placeholder="Ketik Engine No..." style="max-width:250px; font-size:13px;">
                    <button type="button" class="btn fw-bold" onclick="searchTRResult()" style="background:#1a3a5c;color:#fff;font-size:13px;">
                        <i class="fa-solid fa-search me-1"></i>Cek
                    </button>
                    <button type="button" class="btn btn-outline-secondary fw-bold" onclick="clearTRSearch()" style="font-size:13px;">
                        <i class="fa-solid fa-xmark me-1"></i>Reset
                    </button>
                </div>
                <div id="tr_search_result" style="display:none;"></div>
            </div>
        </div>

    </div>
</div>



<!-- ---- TAB: FINAL INSPECTION (placeholder) ---- -->
<div id="sec-final-inspection" class="module-section">
    <div class="container-fluid pb-3">

        <!-- PANEL: DATA PERLU REWORK -->
        <div class="card mb-3 shadow-sm" id="fi_rework_panel" style="display:none;">
            <div class="card-header py-2 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background:linear-gradient(90deg,#664d03,#997404);">
                <h6 class="m-0 fw-bold text-white"><i class="fa-solid fa-triangle-exclamation me-2"></i>DATA PERLU REWORK (Final Inspection)</h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm rework-search-box" data-target="fi_rework_list" placeholder="Cari Engine No..." style="max-width:180px; font-size:12px;">
                    <button type="button" class="btn btn-sm fw-bold rework-search-btn" data-target="fi_rework_list" style="background:#fff;color:#664d03;">Cari</button>
                </div>
            </div>
            <div class="card-body p-2" id="fi_rework_list" style="max-height:280px; overflow-y:auto;"></div>
        </div>

        <form action="simpan_final_inspection.php" method="POST" enctype="multipart/form-data" id="form-fi" autocomplete="off" onsubmit="return validateFIForm(this)">
            <input type="hidden" name="edit_id" id="fi_edit_id" value="">

            <!-- HEADER CARD -->
            <div class="card mb-3 shadow-sm">
                <div class="card-header py-0 border-0" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%); border-radius:12px 12px 0 0;">
                    <div class="d-flex align-items-center gap-2 py-2 px-2">
                        <i class="fa-solid fa-clipboard-list text-white" style="font-size:16px;"></i>
                        <h5 class="card-title m-0 fw-bold text-white" style="letter-spacing:0.8px;">FINAL INSPECTION</h5>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Inspect Date</label>
                                <div class="col-sm-7">
                                    <input type="text" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;"
                                           value="<?php echo date('d/m/Y'); ?>" readonly>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Engine No.</label>
                                <div class="col-sm-7">
                                    <div class="position-relative">
                                        <input type="text" id="fi_engine_search" class="form-control form-control-sm fw-bold text-dark border-success shadow-sm"
                                               placeholder="Ketik Engine No. untuk cari..." autocomplete="off">
                                        <div id="fi_engine_dropdown" class="list-group shadow-sm" style="position:absolute; z-index:1000; width:100%; max-height:260px; overflow-y:auto; display:none;"></div>
                                        <select name="engine_no" id="fi_engine_select" class="d-none" required>
                                            <option value="">- Pilih Engine (sudah Test Running, belum Final Inspection) -</option>
                                            <?php
                                            // Engine boleh muncul lagi di dropdown kalau: belum pernah ada FI sama
                                            // sekali, ATAU FI TERAKHIRNYA statusnya Rejected (operator perlu input ulang).
                                            $q_fi_eng = mysqli_query($koneksi, "
                                                SELECT tr.engine_no, tr.engine_model, tr.test_date
                                                FROM result_test_run tr
                                                INNER JOIN approvals a ON a.test_run_id = tr.id AND a.stage='Test_Running' AND a.role='Foreman' AND a.status='approved'
                                                WHERE tr.engine_no NOT IN (
                                                    SELECT fi.engine_no FROM final_inspection_data fi
                                                    WHERE fi.id = (SELECT MAX(fi2.id) FROM final_inspection_data fi2 WHERE fi2.engine_no = fi.engine_no)
                                                    AND NOT EXISTS (
                                                        SELECT 1 FROM approvals ap
                                                        WHERE ap.test_run_id = fi.id AND ap.stage = 'Final_Inspection' AND ap.status = 'rejected'
                                                    )
                                                )
                                                ORDER BY tr.created_at DESC
                                            ");
                                            while ($fe = mysqli_fetch_assoc($q_fi_eng)) {
                                                $fe_no    = htmlspecialchars($fe['engine_no']);
                                                $fe_model = htmlspecialchars($fe['engine_model']);
                                                $fe_date  = $fe['test_date'] ? date('d/m/Y', strtotime($fe['test_date'])) : '-';
                                                echo "<option value=\"$fe_no\" data-model=\"$fe_model\" data-date=\"$fe_date\">$fe_no &mdash; $fe_model &middot; $fe_date</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Engine Model</label>
                                <div class="col-sm-7">
                                    <input type="text" id="fi_engine_model_display" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" readonly placeholder="Otomatis mengikuti Engine No.">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;" style="font-size:12px; font-weight:500; color:#555;">Operator</label>
                                <div class="col-sm-7">
                                    <input type="text" id="fi_operator_display" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;"
                                           value="<?php echo $op_area_fi ? htmlspecialchars($_SESSION['nama_lengkap']) : ''; ?>"
                                           autocomplete="off" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="row mb-1">
                                <label class="col-sm-2 col-form-label col-form-label-sm">Noted</label>
                                <div class="col-sm-10">
                                    <textarea name="noted" class="form-control form-control-sm" rows="3"
                                              placeholder="Catatan tambahan (opsional)..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- CHECKLIST TABLE -->
            <div class="card mb-3 shadow-sm">
                <div class="card-body p-2">
                    <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                        <span class="fw-bold text-success" style="font-size:13px;">
                            <i class="fa-solid fa-list-check me-1"></i>CHECKLIST FINAL INSPECTION
                        </span>
                        <span class="text-muted" style="font-size:11px;" id="fi_item_count">
                            Pilih Engine Model untuk memuat checklist
                        </span>
                    </div>

                    <div id="fi_checklist_container">
                        <!-- Diisi via AJAX setelah model dipilih -->
                        <div class="text-center text-muted py-5" id="fi_empty_msg">
                            <i class="fa-solid fa-magnifying-glass fa-2x mb-2 d-block text-success opacity-50"></i>
                            Pilih Engine Model terlebih dahulu untuk memuat daftar checklist.
                        </div>
                    </div>
                </div>
            </div>

            <!-- STANDARD LIMIT SAMPLE FOR REFERENCES -->
            <div class="card mb-3 shadow-sm">
                <div class="card-header py-2" style="background:linear-gradient(90deg,#5a1414,#7B1D1D);">
                    <h6 class="m-0 fw-bold text-white" style="letter-spacing:0.5px;">
                        <i class="fa-solid fa-image me-2"></i>STANDARD LIMIT SAMPLE FOR REFERENCES
                    </h6>
                </div>
                <div class="card-body p-3">
                    <div class="row g-2">
                        <?php
                        $ref_dir = 'reference_photos/';
                        $ref_any_missing = false;
                        for ($rf = 1; $rf <= 4; $rf++):
                            $ref_found = null;
                            foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                                $candidate = $ref_dir . 'foto' . $rf . '.' . $ext;
                                if (file_exists($candidate)) { $ref_found = $candidate; break; }
                            }
                            if (!$ref_found) $ref_any_missing = true;
                        ?>
                        <div class="col-6 col-md-3">
                            <?php if ($ref_found): ?>
                            <a href="<?php echo htmlspecialchars($ref_found); ?>" target="_blank">
                                <img src="<?php echo htmlspecialchars($ref_found); ?>" alt="Contoh Foto <?php echo $rf; ?>"
                                     class="w-100 rounded border" style="aspect-ratio:1/1; object-fit:cover;">
                            </a>
                            <div class="text-center text-muted mt-1" style="font-size:10px;">Contoh Foto <?php echo $rf; ?></div>
                            <?php else: ?>
                            <div class="border rounded d-flex flex-column align-items-center justify-content-center text-muted"
                                 style="aspect-ratio:1/1; background:#f5f5f5;">
                                <i class="fa-solid fa-camera fa-lg mb-1" style="opacity:0.4;"></i>
                                <span style="font-size:10px;">Contoh Foto <?php echo $rf; ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endfor; ?>
                    </div>
                    <?php if ($ref_any_missing): ?>
                    <div class="text-muted mt-2" style="font-size:11px;">
                        <i class="fa-solid fa-circle-info me-1"></i>Placeholder sementara — foto contoh asli akan dipasang setelah tersedia.
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- SUBMIT -->
            <div class="row g-2">
                <div class="col-md-12">
                    <div class="card shadow-sm bg-light">
                        <div class="card-body d-flex justify-content-end align-items-center p-3 gap-3">
                            <button type="button" class="btn btn-outline-danger btn-sm fw-bold"
                                    onclick="resetFIForm()">
                                <i class="fa-solid fa-rotate-left me-1"></i>Reset Form
                            </button>
                            <?php if($op_area_fi): ?>
                            <button type="submit" class="btn-submit-tr px-4 py-2"
                                    id="btn_fi_submit" disabled style="width:auto; font-size:13px;">
                                <i class="fa-solid fa-paper-plane me-2"></i>SIMPAN FINAL INSPECTION
                            </button>
                            <?php else: ?>
                            <button type="button" class="btn fw-bold px-4 py-2" disabled style="background:#ccc;color:#888;border-radius:8px;">
                                <i class="fa-solid fa-lock me-2"></i>BUKAN AREA ANDA
                            </button>
                            <small class="text-muted" style="font-size:11px;">
                                Anda adalah Operator <?php echo strtoupper(str_replace('_',' ',$_SESSION['role'])); ?>
                            </small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

        </form>
    </div>
</div>

<!-- Template tabel checklist (diisi AJAX) -->
<template id="tpl_fi_table">
<div class="table-responsive">
<table class="table table-sm table-bordered m-0 text-center align-middle" style="font-size:12px;">
    <thead>
        <tr style="background:linear-gradient(90deg,#5a1414,#7B1D1D); color:#fff;">
            <th style="width:35px;">#</th>
            <th class="text-start" style="min-width:200px;">Inspection Item</th>
            <th class="text-start" style="min-width:200px;">Parameter / Standard</th>
            <th style="width:100px;">Hasil</th>
        </tr>
    </thead>
    <tbody id="fi_tbody"></tbody>
</table>
</div>
</template>




<!-- ---- TAB: PACKING (placeholder) ---- -->
<div id="sec-packing" class="module-section">
    <div class="container-fluid pb-3">

        <!-- PANEL: DATA PERLU REWORK -->
        <div class="card mb-3 shadow-sm" id="pk_rework_panel" style="display:none;">
            <div class="card-header py-2 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background:linear-gradient(90deg,#664d03,#997404);">
                <h6 class="m-0 fw-bold text-white"><i class="fa-solid fa-triangle-exclamation me-2"></i>DATA PERLU REWORK (Packing)</h6>
                <div class="d-flex gap-2">
                    <input type="text" class="form-control form-control-sm rework-search-box" data-target="pk_rework_list" placeholder="Cari Engine No..." style="max-width:180px; font-size:12px;">
                    <button type="button" class="btn btn-sm fw-bold rework-search-btn" data-target="pk_rework_list" style="background:#fff;color:#664d03;">Cari</button>
                </div>
            </div>
            <div class="card-body p-2" id="pk_rework_list" style="max-height:280px; overflow-y:auto;"></div>
        </div>

        <form action="simpan_packing.php" method="POST" enctype="multipart/form-data" id="form-pk" autocomplete="off" onsubmit="return validatePKForm(this)">
            <input type="hidden" name="edit_id" id="pk_edit_id" value="">
            <div class="card mb-3 shadow-sm">
                <div class="card-header py-0 border-0" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%); border-radius:12px 12px 0 0;">
                    <div class="d-flex align-items-center gap-2 py-2 px-2">
                        <i class="fa-solid fa-box text-white" style="font-size:16px;"></i>
                        <h5 class="card-title m-0 fw-bold text-white" style="letter-spacing:0.8px;">PACKING</h5>
                    </div>
                </div>
                <div class="card-body p-3" style="background:linear-gradient(135deg,#fff 0%,#fdf5f5 100%);">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Pack Date</label>
                                <div class="col-sm-7">
                                    <input type="text" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" value="<?php echo date('d/m/Y'); ?>" readonly>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Engine No.</label>
                                <div class="col-sm-7">
                                    <div class="position-relative">
                                        <input type="text" id="pk_engine_search" class="form-control form-control-sm" style="font-size:12px; font-weight:500; border-color:#7B1D1D;"
                                               placeholder="Ketik Engine No. untuk cari..." autocomplete="off">
                                        <div id="pk_engine_dropdown" class="list-group shadow-sm" style="position:absolute; z-index:1000; width:100%; max-height:260px; overflow-y:auto; display:none;"></div>
                                        <select name="engine_no" id="pk_engine_select" class="d-none" required>
                                            <option value="">- Pilih Engine (sudah Final Inspection, belum Packing) -</option>
                                            <?php
                                            // Engine boleh muncul lagi kalau: belum pernah ada Packing sama sekali,
                                            // ATAU Packing terakhirnya di-reject di level manapun (Foreman/Supervisor/Asst.Manager).
                                            $q_pk_eng = mysqli_query($koneksi, "
                                                SELECT fi.engine_no, fi.engine_model, fi.inspect_date
                                                FROM final_inspection_data fi
                                                INNER JOIN approvals a ON a.test_run_id = fi.id AND a.stage='Final_Inspection' AND a.role='Supervisor' AND a.status='approved'
                                                WHERE fi.engine_no NOT IN (
                                                    SELECT pk.engine_no FROM packing_data pk
                                                    WHERE pk.id = (SELECT MAX(pk2.id) FROM packing_data pk2 WHERE pk2.engine_no = pk.engine_no)
                                                    AND NOT EXISTS (
                                                        SELECT 1 FROM approvals ap
                                                        WHERE ap.test_run_id = pk.id AND ap.stage = 'Packing' AND ap.status = 'rejected'
                                                    )
                                                )
                                                ORDER BY fi.created_at DESC
                                            ");
                                            while ($pe = mysqli_fetch_assoc($q_pk_eng)) {
                                                $pe_no    = htmlspecialchars($pe['engine_no']);
                                                $pe_model = htmlspecialchars($pe['engine_model']);
                                                $pe_date  = $pe['inspect_date'] ? date('d/m/Y', strtotime($pe['inspect_date'])) : '-';
                                                echo "<option value=\"$pe_no\" data-model=\"$pe_model\" data-date=\"$pe_date\">$pe_no &mdash; $pe_model &middot; $pe_date</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Engine Model</label>
                                <div class="col-sm-7">
                                    <input type="text" id="pk_engine_model_display" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;" readonly placeholder="Otomatis mengikuti Engine No.">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Operator Packing</label>
                                <div class="col-sm-7">
                                    <?php if(strpos($role, 'foreman') !== false): ?>
                                    <input type="text" name="operator_name" class="form-control form-control-sm" style="font-size:12px;" placeholder="Nama operator packing...">
                                    <?php else: ?>
                                    <input type="text" name="operator_name" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;"
                                           value="<?php echo $op_area_pk ? htmlspecialchars($_SESSION['nama_lengkap']) : ''; ?>" readonly>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="row mb-1">
                                <label class="col-sm-5 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Dicatat oleh</label>
                                <div class="col-sm-7">
                                    <input type="text" class="form-control form-control-sm" style="font-size:12px; background:#f7f7f7; color:#666;"
                                           value="<?php echo $op_area_pk ? htmlspecialchars($_SESSION['nama_lengkap']) : ''; ?>"
                                           readonly>

                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="row mb-1">
                                <label class="col-sm-2 col-form-label col-form-label-sm" style="font-size:12px; font-weight:500; color:#555;">Noted</label>
                                <div class="col-sm-10">
                                    <textarea name="noted" class="form-control form-control-sm" rows="3" style="font-size:12px;" placeholder="Catatan tambahan (opsional)..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card mb-3 shadow-sm">
                <div class="card-body p-2">
                    <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                        <span class="fw-bold" style="font-size:13px; color:#7B1D1D;"><i class="fa-solid fa-list-check me-1"></i>PACKING CHECKLIST</span>
                        <span class="text-muted" id="pk_item_count" style="font-size:11px;">Memuat checklist...</span>
                    </div>
                    <div id="pk_checklist_container">
                        <div class="text-center text-muted py-4">
                            <div class="spinner-border" role="status" style="color:#7B1D1D;"></div>
                            <div class="mt-2" style="font-size:12px;">Memuat checklist...</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-md-12">
                    <div class="card shadow-sm bg-light">
                        <div class="card-body d-flex justify-content-end align-items-center p-3 gap-3">
                            <?php if($op_area_pk): ?>
                            <button type="submit" class="btn-submit-tr px-4 py-2" id="btn_pk_submit" style="width:auto; font-size:13px;">
                                <i class="fa-solid fa-paper-plane me-2"></i>SIMPAN PACKING
                            </button>
                            <?php else: ?>
                            <button type="button" class="btn fw-bold px-4 py-2" disabled style="background:#ccc;color:#888;border-radius:8px;">
                                <i class="fa-solid fa-lock me-2"></i>BUKAN AREA ANDA
                            </button>
                            <small class="text-muted" style="font-size:11px;">Anda adalah Operator <?php echo strtoupper(str_replace('_',' ',$_SESSION['role'])); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>




<?php if($is_approver): ?>
<!-- FOREMAN: APPROVAL DASHBOARD -->
<div id="sec-approval-mode" class="module-section" style="display:none;">
    <div class="container-fluid pb-3">
        <div class="d-flex gap-2 mb-3 flex-wrap align-items-center" style="background:linear-gradient(135deg,#5a1414,#7B1D1D); padding:10px 14px; border-radius:10px;">
            <button class="btn qc-nav-btn active" id="abtn-test-running" onclick="switchApprovalTab('test-running')">
                <i class="fa-solid fa-gauge-high me-1"></i>Test Running
            </button>
            <button class="btn qc-nav-btn" id="abtn-final-inspection" onclick="switchApprovalTab('final-inspection')">
                <i class="fa-solid fa-clipboard-list me-1"></i>Final Inspection
            </button>
            <button class="btn qc-nav-btn" id="abtn-packing" onclick="switchApprovalTab('packing')">
                <i class="fa-solid fa-box me-1"></i>Packing
            </button>

        </div>
        <div id="asec-test-running" class="approval-sub-section">
            <div class="card shadow-sm">
                <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%);">
                    <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-clipboard-check me-2"></i>APPROVAL – TEST RUNNING</h5>
                    <span class="badge" style="font-size:11px; background:rgba(255,255,255,0.2); color:#fff;">Level: <strong>Foreman</strong></span>
                </div>
                <div class="card-body p-3">
                    <?php renderApprovalTable('result_test_run', 'Test_Running', [['role_key'=>'Foreman','label'=>'Foreman']], $role, $koneksi); ?>
                </div>
            </div>
        </div>
        <div id="asec-final-inspection" class="approval-sub-section" style="display:none;">
            <div class="card shadow-sm">
                <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%);">
                    <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-magnifying-glass-chart me-2"></i>APPROVAL – FINAL INSPECTION</h5>
                    <span class="badge" style="font-size:11px; background:rgba(255,255,255,0.2); color:#fff;">Level: <strong>Foreman → Supervisor</strong></span>
                </div>
                <div class="card-body p-3">
                    <?php renderApprovalTable('final_inspection_data', 'Final_Inspection', [['role_key'=>'Foreman','label'=>'Foreman'],['role_key'=>'Supervisor','label'=>'Supervisor']], $role, $koneksi); ?>
                </div>
            </div>
        </div>
        <div id="asec-packing" class="approval-sub-section" style="display:none;">
            <div class="card shadow-sm">
                <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%);">
                    <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-box-archive me-2"></i>APPROVAL – PACKING</h5>
                    <span class="badge" style="font-size:11px; background:rgba(255,255,255,0.2); color:#fff;">Level: <strong>Foreman → Supervisor</strong></span>
                </div>
                <div class="card-body p-3">
                    <?php renderApprovalTable('packing_data', 'Packing', [['role_key'=>'Foreman','label'=>'Foreman'],['role_key'=>'Supervisor','label'=>'Supervisor']], $role, $koneksi); ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php elseif($is_approver): ?>
<!-- ===================================================
     APPROVER VIEW — DASHBOARD APPROVAL
=================================================== -->
<?php if($is_monitor): ?>
<div class="container-fluid">
    <div class="alert alert-secondary py-2 mb-3" style="font-size:12px;">
        <i class="fa-solid fa-eye me-1"></i>
        <strong>Mode Monitoring (<?php echo htmlspecialchars(label_level($level_akses)); ?>)</strong> —
        Anda melihat data approval semua modul. Tombol Approve/Reject hanya muncul untuk jabatan approver (Foreman / Supervisor).
    </div>
</div>
<?php endif; ?>


<!-- ---- TAB: TEST RUNNING APPROVAL (Foreman only) ---- -->
<div id="sec-test-running" class="module-section active-module">
    <div class="container-fluid pb-3">
        <div class="card shadow-sm">
            <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#5a1414 0%,#7B1D1D 60%,#a83232 100%);">
                <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-clipboard-check me-2"></i>APPROVAL – TEST RUNNING</h5>
                <span class="badge" style="font-size:11px; background:rgba(255,255,255,0.2); color:#fff;">Level: <strong>Foreman</strong></span>
            </div>
            <div class="card-body p-3">
                <?php renderApprovalTable('result_test_run', 'Test_Running', [['role_key'=>'Foreman','label'=>'Foreman']], $role, $koneksi); ?>
            </div>
        </div>
    </div>
</div>

<!-- ---- TAB: FINAL INSPECTION APPROVAL (Foreman → Supervisor) ---- -->
<div id="sec-final-inspection" class="module-section">
    <div class="container-fluid pb-3">
        <div class="card shadow-sm">
            <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#5a1414,#7B1D1D);">
                <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-magnifying-glass-chart me-2"></i>APPROVAL – FINAL INSPECTION</h5>
                <span class="badge" style="font-size:11px; background:rgba(255,255,255,0.2); color:#fff;">Level: <strong>Foreman → Supervisor</strong></span>
            </div>
            <div class="card-body p-3">
                <?php renderApprovalTable('final_inspection_data', 'Final_Inspection', [['role_key'=>'Foreman','label'=>'Foreman'],['role_key'=>'Supervisor','label'=>'Supervisor']], $role, $koneksi); ?>
            </div>
        </div>
    </div>
</div>

<!-- ---- TAB: PACKING APPROVAL (Foreman → Supervisor) ---- -->
<div id="sec-packing" class="module-section">
    <div class="container-fluid pb-3">
        <div class="card shadow-sm">
            <div class="card-header py-2 d-flex align-items-center justify-content-between" style="background:linear-gradient(135deg,#3d1010,#5a1414);">
                <h5 class="card-title m-0 fw-bold text-white"><i class="fa-solid fa-box-archive me-2"></i>APPROVAL – PACKING</h5>
                <span class="badge bg-light text-dark" style="font-size:11px;">Level: <strong>Foreman → Supervisor</strong></span>
            </div>
            <div class="card-body p-3">
                <?php renderApprovalTable('packing_data', 'Packing', [['role_key'=>'Foreman','label'=>'Foreman'],['role_key'=>'Supervisor','label'=>'Supervisor']], $role, $koneksi); ?>
            </div>
        </div>
    </div>
</div>



<?php else: ?>
<!-- Role tidak dikenali -->
<div class="container-fluid pt-3">
    <div class="alert alert-danger">
        Role <strong><?php echo htmlspecialchars($_SESSION['role']); ?></strong> tidak dikenali. Hubungi administrator.
    </div>
</div>
<?php endif; ?>


<!-- MODAL DETAIL DATA -->
<div class="modal fade" id="modalDetailData" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2" style="background:linear-gradient(135deg,#5a1414,#7B1D1D);">
                <h5 class="modal-title fw-bold text-white">
                    <i class="fa-solid fa-magnifying-glass me-2"></i><span id="modalDetailTitleText">Detail Data</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3" id="modalDetailBody">
                <div class="text-center py-4">
                    <div class="spinner-border" style="color:#7B1D1D;"></div>
                    <div class="mt-2 text-muted">Memuat data...</div>
                </div>
            </div>
            <div class="modal-footer" id="modalDetailFooter">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL REJECT -->
<div class="modal fade" id="modalRejectReason" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>Alasan Penolakan</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-2" style="font-size:13px;">Isi alasan penolakan. Catatan ini akan terlihat oleh operator.</p>
                <textarea id="rejectReasonText" class="form-control" style="font-size:12px;" rows="4" placeholder="Contoh: Output melebihi toleransi, perlu pengecekan ulang..."></textarea>
                <div id="rejectReasonError" class="text-danger mt-1" style="font-size:12px; display:none;">
                    <i class="fa-solid fa-circle-exclamation me-1"></i>Alasan tidak boleh kosong.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger fw-bold" onclick="submitReject()">
                    <i class="fa-solid fa-xmark me-1"></i>Konfirmasi Reject
                </button>
            </div>
        </div>
    </div>
</div>
<!-- ===================================================
     SCRIPTS
=================================================== -->
<!-- Modal Validasi -->
<div class="modal fade" id="validasiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background:linear-gradient(135deg,#5a1414,#7B1D1D);">
                <h5 class="modal-title fw-bold text-white">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>Data Belum Lengkap
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="validasiModalBody" style="font-size:13px;"></div>
            <div class="modal-footer">
                <button type="button" class="btn fw-bold" data-bs-dismiss="modal"
                        style="background:#7B1D1D; color:#fff; border:none;">
                    <i class="fa-solid fa-pen me-1"></i>Lengkapi Data
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// --- Safety-net: pastikan field Operator FI kosong kalau user bukan area FI ---
// (jaga-jaga terhadap autofill browser yang bisa nimpa value="" bawaan server)
<?php if (!$op_area_fi): ?>
(function() {
    var clearFiOperator = function() {
        var el = document.getElementById('fi_operator_display');
        if (el) el.value = '';
    };
    clearFiOperator();
    document.addEventListener('DOMContentLoaded', clearFiOperator);
    window.addEventListener('load', clearFiOperator);
    setTimeout(clearFiOperator, 300); // jaga-jaga autofill browser yang telat jalan
})();
<?php endif; ?>

// --- Auto-ping session, biar nggak expired selama halaman kebuka ---
// (misal operator lagi lama ngisi form sambil ngukur di lapangan, session
// jangan sampai keburu abis pas mau submit).
(function() {
    var pingInterval = 5 * 60 * 1000; // tiap 5 menit
    function pingSession() {
        $.get('ping_session.php', function(res) {
            if (res && res.status === 'expired') {
                showToast('danger', 'Sesi login sudah habis, silakan login ulang untuk melanjutkan.');
            }
        }).fail(function() {
            // Koneksi gagal (mis. internet putus sebentar) - abaikan, coba lagi di ping berikutnya.
        });
    }
    setInterval(pingSession, pingInterval);
})();

// --- Auto-switch tab dari URL hash atau query param ---
$(document).ready(function(){
    // Restore mode approval Foreman setelah reload
    var foremanMode = sessionStorage.getItem('foremanApprovalMode');
    if (foremanMode === '1') {
        sessionStorage.removeItem('foremanApprovalMode');
        switchToApprovalMode();
        var foremanTab = sessionStorage.getItem('foremanApprovalTab');
        if (foremanTab) {
            sessionStorage.removeItem('foremanApprovalTab');
            switchApprovalTab(foremanTab);
        }
    }

    // Restore tab approval biasa setelah reload (approve/reject)
    var savedTab = sessionStorage.getItem('activeApprovalTab');
    if (savedTab && document.getElementById('btn-' + savedTab)) {
        switchModule(savedTab);
        sessionStorage.removeItem('activeApprovalTab');
    }

    // Cek hash URL e.g. #final-inspection
    var hash = window.location.hash.replace('#','');
    if (hash && document.getElementById('btn-' + hash)) {
        switchModule(hash);
    }
    // Cek query param sukses
    var urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('fi_success') === '1') {
        showToast('success', 'Data Final Inspection berhasil disimpan!');
        // Bersihkan URL tanpa reload
        history.replaceState(null, '', window.location.pathname);
    }
    if (urlParams.get('tr_success') === '1') {
        showToast('success', 'Data Test Running berhasil disimpan!');
        history.replaceState(null, '', window.location.pathname);
    }
    if (urlParams.get('pk_success') === '1') {
        showToast('success', 'Data Packing berhasil disimpan!');
        history.replaceState(null, '', window.location.pathname);
    }
    if (urlParams.get('tr_rework_success') === '1') {
        showToast('success', 'Rework Test Running berhasil disimpan! Menunggu approval ulang.');
        history.replaceState(null, '', window.location.pathname + '#test-running');
        switchModule('test-running');
    }
    if (urlParams.get('fi_rework_success') === '1') {
        showToast('success', 'Rework Final Inspection berhasil disimpan! Menunggu approval ulang.');
        history.replaceState(null, '', window.location.pathname + '#final-inspection');
        switchModule('final-inspection');
    }
    if (urlParams.get('pk_rework_success') === '1') {
        showToast('success', 'Rework Packing berhasil disimpan! Menunggu approval ulang.');
        history.replaceState(null, '', window.location.pathname + '#packing');
        switchModule('packing');
    }
});

// --- Switch ke mode approval (khusus Foreman yang juga operator packing) ---
function switchToApprovalMode() {
    document.querySelectorAll('.module-section').forEach(s => {
        s.classList.remove('active-module');
        s.style.display = 'none';
    });
    document.querySelectorAll('.qc-nav-btn, .approval-nav-btn').forEach(b => b.classList.remove('active'));
    var el = document.getElementById('sec-approval-mode');
    if (el) { el.classList.add('active-module'); el.style.display = 'block'; }
    var btn = document.getElementById('btn-approval-mode');
    if (btn) btn.classList.add('active');
    // Default aktifkan tab Test Running di dalam approval mode
    switchApprovalTab('test-running');
}

function switchBackToForm() {
    document.querySelectorAll('.module-section').forEach(s => {
        s.classList.remove('active-module');
        s.style.display = 'none';
    });
    document.querySelectorAll('.qc-nav-btn').forEach(b => b.classList.remove('active'));
    var tr = document.getElementById('sec-test-running');
    if (tr) { tr.classList.add('active-module'); tr.style.display = 'block'; }
    var btn = document.getElementById('btn-test-running');
    if (btn) btn.classList.add('active');
    var abtn = document.getElementById('btn-approval-mode');
    if (abtn) abtn.classList.remove('active');
}

function switchApprovalTab(name) {
    document.querySelectorAll('.approval-sub-section').forEach(s => s.style.display = 'none');
    document.querySelectorAll('[id^="abtn-"]').forEach(b => b.classList.remove('active'));
    var sec = document.getElementById('asec-' + name);
    if (sec) sec.style.display = 'block';
    var btn = document.getElementById('abtn-' + name);
    if (btn) btn.classList.add('active');
}

// --- Tab switching (sama untuk operator & approver) ---
function switchModule(name) {
    document.querySelectorAll('.qc-nav-btn, .approval-nav-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.module-section').forEach(s => {
        s.classList.remove('active-module');
        s.style.display = 'none';
    });
    var btn = document.getElementById('btn-' + name);
    if (btn) btn.classList.add('active');
    var sec = document.getElementById('sec-' + name);
    if (sec) { sec.classList.add('active-module'); sec.style.display = 'block'; }
}

<?php if($is_approver || (strpos($role,"foreman") !== false)): ?>
// --- Approve: parameter (id, stage, role) -> POST ke proses_approve.php ---
function doApprove(recordId, stage, role) {
    console.log('doApprove called:', recordId, stage, role);
    if (!confirm('Yakin ingin APPROVE data ini?')) return;
    $.post('proses_approve.php',
        { action:'approve', id:recordId, stage:stage, role:role },
        function(res) {
            if (res.status === 'ok') {
                showToast('success','Data berhasil di-approve!');
                setTimeout(()=>reloadKeepTab(), 1200);
            } else showToast('danger','Gagal: '+(res.message||'error'));
        }, 'json'
    ).fail(function(xhr, status, error) {
        showToast('danger', 'Koneksi gagal: ' + xhr.status + ' ' + xhr.responseText.substring(0,100));
    });
}

// --- Reject modal ---
var _ri=0, _rs='', _rr='', _modal=null;
function openRejectModal(recordId, stage, role) {
    _ri=recordId; _rs=stage; _rr=role;
    document.getElementById('rejectReasonText').value='';
    document.getElementById('rejectReasonError').style.display='none';
    if(!_modal) _modal=new bootstrap.Modal(document.getElementById('modalRejectReason'));
    _modal.show();
}
function submitReject() {
    var reason = document.getElementById('rejectReasonText').value.trim();
    if (!reason) { document.getElementById('rejectReasonError').style.display='block'; return; }
    document.getElementById('rejectReasonError').style.display='none';
    $.post('proses_approve.php',
        { action:'reject', id:_ri, stage:_rs, role:_rr, reason:reason },
        function(res) {
            _modal.hide();
            if (res.status==='ok') {
                showToast('warning','Data berhasil di-reject.');
                setTimeout(()=>reloadKeepTab(), 1200);
            } else showToast('danger','Gagal: '+(res.message||'error'));
        }, 'json'
    ).fail(()=>{ _modal.hide(); showToast('danger','Koneksi gagal.'); });
}

// --- Reload tapi tetap di tab yang sama ---
// -------------------------------------------------------
// Filter ala Excel (kolom Engine Model / Operator / Tgl Submit di dashboard Approval)
// -------------------------------------------------------
function toggleFilterPanel(id) {
    document.querySelectorAll('.excel-filter-panel').forEach(function(p) {
        if (p.id !== id) p.style.display = 'none';
    });
    var panel = document.getElementById(id);
    if (!panel) return;
    panel.style.display = (panel.style.display === 'none' || !panel.style.display) ? 'block' : 'none';
}
function closeFilterPanel(btn) {
    btn.closest('.excel-filter-panel').style.display = 'none';
}
function filterPanelSearch(input) {
    var q = input.value.toLowerCase();
    var list = input.closest('.excel-filter-panel').querySelector('.excel-filter-list');
    list.querySelectorAll('label').forEach(function(lbl) {
        lbl.style.display = lbl.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
    });
}
function checkAllInPanel(link) {
    var panel = link.closest('.excel-filter-panel');
    panel.querySelectorAll('.excel-filter-list label').forEach(function(lbl) {
        if (lbl.style.display !== 'none') lbl.querySelector('input[type=checkbox]').checked = true;
    });
}
function uncheckAllInPanel(link) {
    var panel = link.closest('.excel-filter-panel');
    panel.querySelectorAll('.excel-filter-list input[type=checkbox]').forEach(function(cb) { cb.checked = false; });
}
// Tutup panel filter kalau klik di luar panel/tombol corongnya
document.addEventListener('click', function(e) {
    if (!e.target.closest('.excel-filter-panel') && !e.target.closest('.excel-filter-btn')) {
        document.querySelectorAll('.excel-filter-panel').forEach(function(p) { p.style.display = 'none'; });
    }
});

// Bangun URL baru: ganti param filter tertentu, reset paginasi stage itu ke halaman 1,
// param lain (tabel/stage lain) tetap dipertahankan.
function navigateWithFilter(filterPfx, updates) {
    saveApprovalTabState();
    var params = new URLSearchParams(window.location.search);
    Object.keys(updates).forEach(function(key) {
        var toDelete = [];
        params.forEach(function(v, k) { if (k === key || k === key + '[]') toDelete.push(k); });
        toDelete.forEach(function(k) { params.delete(k); });
    });
    params.delete('pg_' + filterPfx);
    Object.keys(updates).forEach(function(key) {
        var val = updates[key];
        if (Array.isArray(val)) {
            val.forEach(function(v) { params.append(key + '[]', v); });
        } else if (val !== '' && val !== null && val !== undefined) {
            params.set(key, val);
        }
    });
    var qs = params.toString();
    window.location.href = 'index.php' + (qs ? '?' + qs : '');
}
function applyExcelFilter(filterPfx, paramName, btn) {
    var panel = btn.closest('.excel-filter-panel');
    var checked = [];
    panel.querySelectorAll('.excel-filter-list input[type=checkbox]:checked').forEach(function(cb) { checked.push(cb.value); });
    var updates = {};
    updates[paramName] = checked;
    navigateWithFilter(filterPfx, updates);
}
function applyExcelDateFilter(filterPfx) {
    var from = document.getElementById('datefrom_' + filterPfx).value;
    var to   = document.getElementById('dateto_' + filterPfx).value;
    var updates = {};
    updates['flt_datefrom_' + filterPfx] = from;
    updates['flt_dateto_' + filterPfx]   = to;
    navigateWithFilter(filterPfx, updates);
}
function applyExcelSearch(filterPfx) {
    var val = document.getElementById('engineno_' + filterPfx).value.trim();
    var updates = {};
    updates['flt_engineno_' + filterPfx] = val;
    navigateWithFilter(filterPfx, updates);
}

function saveApprovalTabState() {
    // Cek apakah sedang di mode approval foreman (sec-approval-mode aktif)
    var approvalMode = document.getElementById('sec-approval-mode');
    if (approvalMode && approvalMode.style.display === 'block') {
        // Simpan tab approval yang aktif di dalam sec-approval-mode
        var activeAbtn = document.querySelector('[id^="abtn-"].active');
        if (activeAbtn) {
            var tabName = activeAbtn.id.replace('abtn-', '');
            sessionStorage.setItem('foremanApprovalTab', tabName);
        }
        sessionStorage.setItem('foremanApprovalMode', '1');
    } else {
        // Mode approval biasa (supervisor/asst manager)
        var activeBtn = document.querySelector('.approval-nav-btn.active');
        if (activeBtn) {
            sessionStorage.setItem('activeApprovalTab', activeBtn.id.replace('btn-', ''));
        }
    }
}

function reloadKeepTab() {
    saveApprovalTabState();
    location.reload();
}

// --- Lihat Detail Data sebelum Approve/Reject ---
var _detail_id = 0, _detail_stage = '', _detail_role = '';
var _detailModal = null;

function lihatDetail(recordId, modul, approveId, stage, role, readOnly) {
    _detail_id    = approveId;
    _detail_stage = stage;
    _detail_role  = role;

    if (!_detailModal) _detailModal = new bootstrap.Modal(document.getElementById('modalDetailData'));
    document.getElementById('modalDetailTitleText').textContent = readOnly ? 'Review Data (Read Only)' : 'Detail Data';

    // Reset modal
    document.getElementById('modalDetailBody').innerHTML = '<div class="text-center py-4"><div class="spinner-border" style="color:#7B1D1D;"></div><div class="mt-2 text-muted">Memuat data...</div></div>';
    document.getElementById('modalDetailFooter').innerHTML = '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>';
    _detailModal.show();

    // Load detail via AJAX
    // Pengaman: kalau 25 detik masih loading / ada error JS di dalam proses render,
    // tampilkan pesan yang jelas (bukan spinner terus-terusan).
    var _detailGuard = setTimeout(function() {
        var el = document.getElementById('modalDetailBody');
        if (el && el.querySelector('.spinner-border')) {
            el.innerHTML = '<div class="alert alert-warning">Data belum juga termuat (server lambat / tidak merespon). Tutup lalu coba lagi, atau cek tab Network di browser (F12).</div>';
        }
    }, 25000);
    $.get('get_detail_approval.php', { id: recordId, modul: modul }, function(res) {
      clearTimeout(_detailGuard);
      try {
        if (!res || res.status !== 'ok') {
            document.getElementById('modalDetailBody').innerHTML = '<div class="alert alert-danger">Gagal memuat data: ' + (res && res.message ? res.message : 'respon tidak valid') + '</div>';
            return;
        }

        var row = res.row;
        var checklist = res.checklist;
        var foto = res.foto;
        var html = '';

        // ---- INFO UMUM ----
        html += '<div class="row g-2 mb-3">';
        if (modul === 'test_running') {
            html += infoItem('Engine Model', row.engine_model);
            html += infoItem('Engine No.', row.engine_no);
            html += infoItem('Operator', row.operator_name);
            html += infoItem('Test Date', row.test_date);
            html += infoItem('Bench Test', row.bench_test);
            html += infoItem('Test Name', row.test_name);
            html += infoItem('Lube Oil', row.lube_oil);
            html += infoItem('Fuel', row.fuel_type);
            html += infoItem('Cont. Power', row.cont_power);
            html += infoItem('Max Power', row.max_power);
            html += infoItem('Fuel sp. Gravity', row.fuel_sp_gravity);
            html += infoItem('Dry Temp (°C)', row.dry_temp);
            html += infoItem('Wet Temp (°C)', row.wet_temp);
            html += infoItem('Atm. Press', row.atmosphere_press);
            html += infoItem('Limiter Actual', row.limiter_actual);
            html += infoItem('Limiter After Set', row.limiter_after_set);
            html += infoItem('Hi Idle (std)', row.hi_idle_std);
            html += infoItem('Hi Idle Actual', row.hi_idle_actual);
            html += infoItem('Eng. Speed Max', row.eng_speed_max);
            html += infoItem('Eng. Speed Min', row.eng_speed_min);
            if (row.reworked_by) html += infoItem('Dirework oleh', row.reworked_by + (row.reworked_at ? ' (' + row.reworked_at + ')' : ''));
        } else if (modul === 'final_inspection') {
            html += infoItem('Engine Model', row.engine_model);
            html += infoItem('Engine No.', row.engine_no);
            html += infoItem('Operator', row.operator_name);
            html += infoItem('Inspect Date', row.inspect_date);
            if (row.noted) html += infoItem('Noted', row.noted);
            if (row.reworked_by) html += infoItem('Dirework oleh', row.reworked_by + (row.reworked_at ? ' (' + row.reworked_at + ')' : ''));
        } else if (modul === 'packing') {
            html += infoItem('Engine Model', row.engine_model);
            html += infoItem('Engine No.', row.engine_no);
            html += infoItem('Operator Packing', row.operator_name);
            html += infoItem('Dicatat Oleh', row.dicatat_oleh);
            html += infoItem('Pack Date', row.pack_date);
            if (row.noted) html += infoItem('Noted', row.noted);
            if (row.reworked_by) html += infoItem('Dirework oleh', row.reworked_by + (row.reworked_at ? ' (' + row.reworked_at + ')' : ''));
        }
        html += '</div>';

        // ---- CHECKLIST (muncul setelah header, sebelum performance) ----
        if (checklist && checklist.length > 0) {
            var hasInlineFoto = (modul === 'final_inspection' || modul === 'packing');
            html += '<div class="fw-bold mb-2" style="font-size:12px;color:#7B1D1D;"><i class="fa-solid fa-list-check me-1"></i>Visual Inspection Checklist</div>';
            html += '<div class="table-responsive mb-3"><table class="table table-sm table-bordered mb-0" style="font-size:11px;">';
            html += '<thead><tr style="background:linear-gradient(90deg,#5a1414,#7B1D1D);color:#fff;">';
            html += '<th style="width:30px;">#</th><th>Item</th>';
            if (modul === 'test_running') html += '<th style="width:130px;">Kategori</th>';
            if (modul !== 'test_running') html += '<th>Parameter</th>';
            html += '<th style="width:70px;">Hasil</th>';
            if (hasInlineFoto) html += '<th style="width:70px;">Foto</th>';
            html += '</tr></thead><tbody>';
            var lastGroupDetail = null, subCounterDetail = 0;
            checklist.forEach(function(c, i) {
                var result = c.jawaban || c.result || '-';
                var kategori = c.kategori || '';
                var resultColor;
                if (result === 'Rework') {
                    // Cek "Rework" DULUAN, sebelum logic per-kategori - biar konsisten
                    // warnanya kuning di semua kategori (termasuk Leakage Check).
                    resultColor = '#e0a800';
                } else if (kategori === 'Leakage Check') {
                    // Khusus Leakage Check: "No" = tidak ada kebocoran = bagus (hijau),
                    // "Yes" = ada kebocoran = masalah (merah) - kebalikan dari kategori lain.
                    resultColor = (result === 'No') ? '#198754' : (result === 'Yes') ? '#dc3545' : '#666';
                } else {
                    resultColor = (result==='OK'||result==='Yes'||result==='Check') ? '#198754' : (result==='NG'||result==='No') ? '#dc3545' : '#666';
                }
                var displayNo = (i+1);
                if (modul === 'final_inspection') {
                    var grp = c.foto_group || 0;
                    if (grp !== lastGroupDetail) { lastGroupDetail = grp; subCounterDetail = 0; }
                    subCounterDetail++;
                    displayNo = grp + '.' + subCounterDetail;
                }
                html += '<tr><td class="text-center">' + displayNo + '</td>';
                html += '<td>' + (c.item_name || c.item || '-');
                if (c.repair_note) {
                    html += '<div class="mt-1" style="font-size:10px;color:#997404;background:#fff8e1;padding:3px 6px;border-radius:4px;border-left:2px solid #e0a800;"><i class="fa-solid fa-wrench me-1"></i>' + escHtml(c.repair_note) + '</div>';
                }
                html += '</td>';
                if (modul === 'test_running') html += '<td>' + (c.kategori || '-') + '</td>';
                if (modul !== 'test_running') html += '<td style="font-size:10px;color:#666;">' + (c.parameter || '') + '</td>';
                html += '<td class="text-center fw-bold" style="color:' + resultColor + ';">' + result + '</td>';
                if (hasInlineFoto) {
                    html += '<td class="text-center">';
                    if (c.foto_base64) {
                        html += '<img src="' + c.foto_base64 + '" style="width:50px;height:50px;object-fit:cover;border-radius:4px;border:1px solid #ddd;cursor:pointer;" onclick="window.open(this.src)">';
                    } else {
                        html += '<span style="color:#ccc;">-</span>';
                    }
                    html += '</td>';
                }
                html += '</tr>';
            });
            html += '</tbody></table></div>';
        }

        // ---- FOTO ENGINE (khusus test_running, gallery terpisah karena bukan per-item) ----
        if (modul === 'test_running' && foto && foto.length > 0) {
            html += '<div class="mb-3"><div class="fw-bold mb-2" style="font-size:12px;color:#7B1D1D;"><i class="fa-solid fa-camera me-1"></i>Foto Engine</div>';
            html += '<div class="d-flex gap-2 flex-wrap">';
            foto.forEach(function(src, i) {
                html += '<div class="text-center"><img src="' + src + '" style="max-width:150px;max-height:120px;border-radius:6px;border:1px solid #ddd;object-fit:cover;"><div style="font-size:10px;color:#aaa;margin-top:2px;">Foto ' + (i+1) + '</div></div>';
            });
            html += '</div></div>';
        }

        // ---- PERFORMANCE DATA (Test Running only) ----
        // Kolom yang punya Standard di-cek NG-nya (warna merah) sama persis kayak di form input,
        // makanya perlu ambil dulu spec model-nya (Standard-nya beda-beda per model).
        function renderTRPerformanceAndFinish(dynamicStd) {
            dynamicStd = dynamicStd || {};

            // Cek 1 nilai keluar dari rentang standard atau nggak (gabungan standard dinamis
            // per-model + standard statis yang sama buat semua model)
            function cellNG(fieldName, rawVal) {
                var val = cleanNum(rawVal);
                var display = (val === null || val === undefined || val === '') ? '-' : val;
                var stdText = dynamicStd[fieldName] || TR_FIELD_STD_STATIC[fieldName] || '';
                var range = parseStandardRange(stdText);
                var isNG = false;
                if (range && val !== null && val !== undefined && val !== '') {
                    var num = parseFloat(val);
                    if (!isNaN(num)) isNG = (num < range.min || num > range.max);
                }
                return isNG ? ('<td class="fw-bold" style="color:#dc3545;background:#fff5f5;">' + display + '</td>') : ('<td>' + display + '</td>');
            }

            html += '<div class="fw-bold my-2" style="font-size:12px;color:#7B1D1D;"><i class="fa-solid fa-chart-line me-1"></i>Data Performance (Data 1 & Data 2)</div>';
            html += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:10px;">';
            html += '<thead>';
            html += '<tr style="background:#5a1414;color:#fff;">';
            html += '<th rowspan="2">No</th><th rowspan="2">Eng.Speed</th>';
            html += '<th colspan="8" style="background:#7B1D1D;">OUTPUT, TORQUE & FUEL (DATA 1)</th>';
            html += '<th colspan="10" style="background:#7B1D1D;">TEMPERATURE, PRESSURE & EMISSION (DATA 2)</th>';
            html += '</tr>';
            html += '<tr style="background:#5a1414;color:#fff;">';
            html += '<th>Actual Nm</th><th>Corrected kW</th><th>Torque Nm</th><th>Load kgm</th><th>cc/30sec</th><th>mm³/st</th><th>g/kWh</th><th>Sd BSU</th>';
            html += '<th>Exhaust°C</th><th>Oil°C</th><th>LO Mpa</th><th>Intake kPa</th><th>Exhaust kPa</th><th>NOx</th><th>CO</th><th>CO2%</th><th>O2%</th><th>Correct CO</th>';
            html += '</tr></thead><tbody>';
            html += '<tr><td>1</td><td>' + (cleanNum(row.r1_eng_speed)||cleanNum(row.eng_speed_max)||'-') + '</td>';
            html += cellNG('r1_actual_nm', row.r1_actual_nm) + cellNG('r1_corrected_kw', row.r1_corrected_kw);
            html += cellNG('r1_torque_nm', row.r1_torque_nm) + cellNG('r1_load_kgm', row.r1_load_kgm);
            html += '<td>' + (cleanNum(row.r1_fuel_cc_30sec)||'-') + '</td>' + cellNG('r1_fuel_mm3_st', row.r1_fuel_mm3_st);
            html += cellNG('r1_fuel_g_kwh', row.r1_fuel_g_kwh) + cellNG('r1_sd_bsu', row.r1_sd_bsu);
            html += cellNG('r1_temp_exhaust', row.r1_temp_exhaust) + cellNG('r1_temp_oil', row.r1_temp_oil);
            html += cellNG('r1_lo_press', row.r1_lo_press) + '<td>' + (cleanNum(row.r1_intake_press)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r1_exhaust_press)||'-') + '</td><td>' + (cleanNum(row.r1_nox)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r1_co)||'-') + '</td><td>' + (cleanNum(row.r1_co2)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r1_o2)||'-') + '</td><td>-</td></tr>';
            html += '<tr><td>2</td><td>' + (cleanNum(row.eng_speed_min)||'-') + '</td>';
            html += cellNG('r2_actual_nm', row.r2_actual_nm) + cellNG('r2_corrected_kw', row.r2_corrected_kw);
            html += '<td colspan="6" style="background:#eee;"></td>';
            html += cellNG('r2_temp_exhaust', row.r2_temp_exhaust) + '<td>-</td>';
            html += cellNG('r2_lo_press', row.r2_lo_press) + '<td>' + (cleanNum(row.r2_intake_press)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r2_exhaust_press)||'-') + '</td><td>' + (cleanNum(row.r2_nox)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r2_co)||'-') + '</td><td>' + (cleanNum(row.r2_co2)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r2_o2)||'-') + '</td>' + cellNG('r2_correct_co', row.r2_correct_co) + '</tr>';
            html += '</tbody></table></div>';

            // Additional Data
            html += '<div class="fw-bold my-2" style="font-size:12px;color:#7B1D1D;">Additional Data</div>';
            html += '<div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:10px;">';
            html += '<thead><tr style="background:#5a1414;color:#fff;"><th>Eng.Speed</th><th>Torque Nm</th><th>Coolant°C</th><th>Curr.Glow</th><th>Curr.Wire</th><th>Box LO</th><th>Air Intake</th><th>Bolt CW</th><th>Inj.Injector</th><th>Inj.FOP</th><th>Nut Joint</th></tr></thead>';
            html += '<tbody><tr>';
            html += '<td>' + (cleanNum(row.eng_speed_max)||'-') + '</td><td>' + (cleanNum(row.r3_torque_nm)||'-') + '</td>';
            html += cellNG('r3_coolant_temp', row.r3_coolant_temp) + '<td>' + (cleanNum(row.r3_current_glow)||'-') + '</td>';
            html += '<td>' + (cleanNum(row.r3_current_wire)||'-') + '</td>' + cellNG('r3_torque_switch_lo', row.r3_torque_switch_lo);
            html += cellNG('r3_torque_pipe_air', row.r3_torque_pipe_air) + cellNG('r3_torque_bolt_cw', row.r3_torque_bolt_cw);
            html += cellNG('r3_torque_injection_injector', row.r3_torque_injection_injector) + cellNG('r3_torque_injection_fop', row.r3_torque_injection_fop);
            html += cellNG('r3_torque_nut_joint', row.r3_torque_nut_joint);
            html += '</tr></tbody></table></div>';

            // Helper buat infoItem yang perlu tanda NG (dipakai di FIC/Correction di bawah)
            function infoItemNG(label, fieldName, rawVal, suffix) {
                var val = cleanNum(rawVal);
                var display = (val === null || val === undefined || val === '') ? '-' : (val + (suffix||''));
                var stdText = TR_FIELD_STD_STATIC[fieldName] || '';
                var range = parseStandardRange(stdText);
                var isNG = false;
                if (range && val !== null && val !== undefined && val !== '') {
                    var num = parseFloat(val);
                    if (!isNaN(num)) isNG = (num < range.min || num > range.max);
                }
                var color = isNG ? 'color:#dc3545;font-weight:bold;' : 'color:#333;';
                return '<div class="col-md-3 col-6"><div style="font-size:10px;color:#7B1D1D;font-weight:600;">' + label + '</div><div style="font-size:12px;' + color + '">' + display + '</div></div>';
            }

            // Correction & FIC
            html += '<div class="row g-2 mt-2">';
            html += infoItem('FIC Standard', row.fic_standard);
            html += infoItem('FIC Actual', (cleanNum(row.fic_actual_left)||'-') + ' / ' + (cleanNum(row.fic_actual_right)||'-'));
            html += infoItem('FIC Before Test', (cleanNum(row.fic_before_test_left)||'-') + ' / ' + (cleanNum(row.fic_before_test_right)||'-'));
            html += infoItem('FIC After Test', (cleanNum(row.fic_after_test_left)||'-') + ' / ' + (cleanNum(row.fic_after_test_right)||'-'));
            html += infoItemNG('Belt Tension', 'belt_tension_left', row.belt_tension_left, ' mm');
            html += infoItem('Correction α', row.correction_alpha);
            html += infoItem('Correction β', row.correction_beta);
            html += infoItemNG('Blow By', 'blow_by', row.blow_by, '');
            html += infoItemNG('Min eng. Speed when LO switch ON ≤500 rpm', 'min_eng_speed_lo', row.min_eng_speed_lo, ' rpm');
            html += infoItemNG('Distance of Pulley Crank Shaft to Ring Gear (std 92-93 mm)', 'pulley_distance', row.pulley_distance, ' mm');
            html += '</div>';

            finalizeDetailModal();
        }

        function finalizeDetailModal() {
            document.getElementById('modalDetailBody').innerHTML = html;

            // Footer: mode Review (readOnly) cuma tombol Tutup, mode normal ada Approve/Reject
            var footer = '<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>';
            if (!readOnly) {
                footer += '<button class="btn btn-success fw-bold ms-2" onclick="_detailModal.hide(); doApprove(_detail_id, _detail_stage, _detail_role);">';
                footer += '<i class="fa-solid fa-check me-1"></i>Approve</button>';
                footer += '<button class="btn btn-danger fw-bold ms-2" onclick="_detailModal.hide(); openRejectModal(_detail_id, _detail_stage, _detail_role);">';
                footer += '<i class="fa-solid fa-xmark me-1"></i>Reject</button>';
            }
            document.getElementById('modalDetailFooter').innerHTML = footer;
        }

        if (modul === 'test_running' && row.engine_model) {
            // Ambil Standard dinamis sesuai model dulu, BARU bangun tabel performance-nya
            // (biar bisa kasih warna merah ke yang di luar rentang)
            $.ajax({
                url: 'ambil_master_spec.php', type: 'POST', data: { engine_model: row.engine_model }, dataType: 'json',
                success: function(spec) {
                    var dynamicStd = {
                        'r1_corrected_kw': spec.output || '',
                        'r1_torque_nm':    spec.torque || '',
                        'r1_load_kgm':     spec.load || '',
                        'r1_fuel_mm3_st':  spec.fuel_mm3 || '',
                        'r1_fuel_g_kwh':   spec.fuel_gkwh || '',
                        'r1_sd_bsu':       spec.sd_bsu || '',
                        'r1_temp_exhaust': spec.exhaust || '',
                        'r2_temp_exhaust': spec.exhaust || '',
                        'r1_temp_oil':     spec.oil_temp || '',
                        'r1_lo_press':     spec.lo || '',
                        'r2_lo_press':     spec.lo || '',
                        'r2_correct_co':   spec.correct_co || '',
                    };
                    renderTRPerformanceAndFinish(dynamicStd);
                },
                error: function() { renderTRPerformanceAndFinish({}); }
            });
        } else if (modul === 'test_running') {
            renderTRPerformanceAndFinish({});
        } else {
            finalizeDetailModal();
        }
      } catch (err) {
        console.error('lihatDetail error:', err);
        document.getElementById('modalDetailBody').innerHTML = '<div class="alert alert-danger">Gagal menampilkan data: ' + (err && err.message ? err.message : err) + '</div>';
      }
    }, 'json').fail(function(xhr, status, error) {
        clearTimeout(_detailGuard);
        console.error('get_detail_approval gagal:', status, error, xhr && xhr.responseText ? xhr.responseText.substring(0, 500) : '');
        document.getElementById('modalDetailBody').innerHTML = '<div class="alert alert-danger">Gagal memuat data (' + (status || 'error') + '). Buka F12 > Console untuk detailnya.</div>';
    });
}


function cleanNum(val) {
    if (val === null || val === undefined || val === '') return val;
    var s = String(val).trim();
    if (/^-?\d+(\.\d+)?$/.test(s)) {
        var n = parseFloat(s);
        return isNaN(n) ? s : String(n);
    }
    return s;
}

function infoItem(label, value) {
    return '<div class="col-md-3 col-6"><div style="font-size:10px;color:#7B1D1D;font-weight:600;">' + label + '</div><div style="font-size:12px;color:#333;">' + (cleanNum(value)||'-') + '</div></div>';
}

// --- Toast ---
function showToast(type, msg) {
    var bg = type==='success'?'#198754':type==='warning'?'#ffc107':'#dc3545';
    var tc = type==='warning'?'#212529':'#fff';
    var d  = document.createElement('div');
    d.style.cssText='position:fixed;top:20px;right:20px;z-index:9999;padding:12px 20px;border-radius:6px;font-weight:600;font-size:13px;box-shadow:0 4px 12px rgba(0,0,0,.2);';
    d.style.backgroundColor=bg; d.style.color=tc;
    d.innerHTML='<i class="fa-solid fa-'+(type==='success'?'circle-check':type==='warning'?'triangle-exclamation':'circle-xmark')+' me-2"></i>'+msg;
    document.body.appendChild(d);
    setTimeout(()=>{ d.style.opacity='0'; setTimeout(()=>d.remove(),300); },2500);
}
<?php endif; ?>

<?php if($is_operator): ?>
// Opsi "Not Use" cuma muncul buat kombinasi model + item tertentu:
// - Assembly Check "Connection of wiring harnesses are correct?" -> cuma model EJ & LE
// - Assembly Check "Is CW thermo switch using red threebond?"     -> cuma model 120
// - Function of Component "Headlamp"                              -> cuma model 120
// Fungsi ini GLOBAL (bukan di dalam $(document).ready) biar bisa dipanggil juga dari
// loadTRForRework() waktu mode rework meng-load ulang engine_model tanpa trigger('change').
// =========================================================
// DETEKSI NG OTOMATIS buat Test Running: baca teks "Standard" yang sudah
// tertampil di form (misal "5.35 - 5.80", "≤26.5", "Std 10-12"), parse jadi
// rentang angka, lalu bandingin ke nilai yang diinput operator. Kalau di
// luar rentang, field itu otomatis ditandai NG (border merah) - operator
// TIDAK PERLU checklist manual sama sekali. Field yang standard-nya nggak
// bisa dibaca/nggak ada (misal FIC, Correction Factor) dianggap selalu OK,
// bebas diisi berapapun.
// =========================================================

// Pemetaan nama field -> id elemen span yang isinya teks standard (dinamis per model)
var TR_FIELD_STD_LABEL = {
    'r1_corrected_kw':  'std_output_lbl',
    'r1_torque_nm':     'std_torque_lbl',
    'r1_load_kgm':      'std_load_lbl',
    'r1_fuel_mm3_st':   'std_fuel_mm3_lbl',
    'r1_fuel_g_kwh':    'std_fuel_gkwh_lbl',
    'r1_sd_bsu':        'std_sd_lbl',
    'r1_temp_exhaust':  'lbl_ex_r1',
    'r2_temp_exhaust':  'lbl_ex_r1',
    'r1_temp_oil':      'lbl_oil_r1',
    'r1_lo_press':      'lbl_lo_r1',
    'r2_lo_press':      'lbl_lo_r1',
    'r2_correct_co':    'std_correct_co_lbl',
};
// Field yang standard-nya statis (bukan dari label dinamis per model), dibaca dari
// atribut placeholder atau teks label yang sudah ada di HTML sejak awal.
// Nilai-nilai ini dicek ulang manual terhadap checksheet asli (TF70V/90V/120V) -
// semuanya universal (sama persis di ketiga model), makanya aman di-hardcode di sini.
var TR_FIELD_STD_STATIC = {
    'r3_coolant_temp':              '≤110',
    'r3_torque_switch_lo':          'Std 10-12',
    'r3_torque_pipe_air':           'Std 24-28',
    'r3_torque_bolt_cw':            'Std 25-29',
    'r3_torque_injection_injector': '27-37',
    'r3_torque_injection_fop':      '27-37',
    'r3_torque_nut_joint':          'Std 27-37',
    'min_eng_speed_lo':             '≤500',
    'pulley_distance':              '92-93',
    'blow_by':                      '<0.8',
    'belt_tension_left':            '15-20',
};

// Semua nama field data Test Running yang ikut dikunci/dibuka pas mode Rework.
// Field yang nggak ada di TR_FIELD_STD_LABEL/STATIC otomatis TETAP TERKUNCI selamanya
// (nggak ada cara otomatis nentuin NG-nya), field yang ada standard-nya dibuka HANYA
// kalau kedeteksi keluar dari rentang.
var ALL_TR_DATA_FIELDS = [
    // Header measurement fields
    'fuel_sp_gravity','dry_temp','wet_temp','atmosphere_press',
    'limiter_actual','limiter_after_set','hi_idle_actual','eng_speed_max','eng_speed_min',
    // Row 1
    'r1_actual_nm','r1_corrected_kw','r1_torque_nm','r1_load_kgm','r1_fuel_cc_30sec',
    'r1_fuel_mm3_st','r1_fuel_g_kwh','r1_sd_bsu','r1_temp_exhaust','r1_temp_oil','r1_lo_press',
    'r1_intake_press','r1_exhaust_press','r1_nox','r1_co','r1_co2','r1_o2',
    // Row 2
    'r2_actual_nm','r2_corrected_kw','r2_temp_exhaust','r2_lo_press','r2_intake_press',
    'r2_exhaust_press','r2_nox','r2_co','r2_co2','r2_o2','r2_correct_co',
    // Row 3
    'r3_torque_nm','r3_coolant_temp','r3_current_glow','r3_current_wire','r3_torque_switch_lo',
    'r3_torque_pipe_air','r3_torque_bolt_cw','r3_torque_injection_injector','r3_torque_injection_fop',
    'r3_torque_nut_joint',
    // Correction & FIC
    'correction_alpha','correction_beta','blow_by','min_eng_speed_lo','pulley_distance',
    'fic_actual_left','fic_actual_right','fic_before_test_left','fic_before_test_right',
    'fic_after_test_left','fic_after_test_right','belt_tension_left','belt_tension_right',
];

// Parse teks standard jadi {min, max}. Return null kalau formatnya nggak dikenali
// (field itu dianggap tidak punya standard, jadi selalu OK berapapun diisi).
function parseStandardRange(text) {
    if (!text) return null;
    text = String(text).trim();
    var m = text.match(/(-?\d+\.?\d*)\s*-\s*(-?\d+\.?\d*)/);
    if (m) return { min: parseFloat(m[1]), max: parseFloat(m[2]) };
    m = text.match(/(?:≤|<=|<)\s*(-?\d+\.?\d*)/);
    if (m) return { min: -Infinity, max: parseFloat(m[1]) };
    m = text.match(/(?:≥|>=|>)\s*(-?\d+\.?\d*)/);
    if (m) return { min: parseFloat(m[1]), max: Infinity };
    m = text.match(/(-?\d+\.?\d*)\s*±\s*(-?\d+\.?\d*)/);
    if (m) { var c = parseFloat(m[1]), t = parseFloat(m[2]); return { min: c - t, max: c + t }; }
    return null;
}

// Ambil teks standard buat 1 field tertentu (dari label dinamis ATAU dari daftar statis)
function getTRFieldStandardText(fieldName) {
    if (TR_FIELD_STD_LABEL[fieldName]) {
        var el = document.getElementById(TR_FIELD_STD_LABEL[fieldName]);
        return el ? el.textContent : '';
    }
    if (TR_FIELD_STD_STATIC[fieldName]) return TR_FIELD_STD_STATIC[fieldName];
    return '';
}

// Cek 1 field: keluar dari rentang standard atau nggak. Field kosong / standard
// nggak kebaca -> selalu dianggap OK (nggak ditandai NG).
function isTRFieldOutOfRange(fieldName, value) {
    if (value === '' || value === null || value === undefined) return false;
    var range = parseStandardRange(getTRFieldStandardText(fieldName));
    if (!range) return false;
    var num = parseFloat(value);
    if (isNaN(num)) return false;
    return (num < range.min || num > range.max);
}

// Jalanin validasi ke SEMUA field yang punya standard, kasih border merah kalau NG.
// Dipanggil real-time waktu operator ngetik, dan waktu label standard baru di-update.
function validateAllTRFields($form) {
    var allFieldNames = Object.keys(TR_FIELD_STD_LABEL).concat(Object.keys(TR_FIELD_STD_STATIC));
    allFieldNames.forEach(function(name) {
        var $field = $form.find('[name="' + name + '"]');
        if ($field.length === 0) return;
        var isNG = isTRFieldOutOfRange(name, $field.val());
        $field.toggleClass('tr-field-ng', isNG);
        if (isNG) {
            $field.css({ 'border-color': '#dc3545', 'background': '#fff5f5' });
        } else {
            $field.css({ 'border-color': '', 'background': '' });
        }
    });
}


function updateAssemblyNotUseOptions(model) {
    model = (model || '').toUpperCase();
    var isEJorLE = model.indexOf('EJ') !== -1 || model.indexOf('LE') !== -1;
    var is120    = model.indexOf('120') !== -1;

    function applyRule($sel, needsNotUse) {
        var hasNotUse = $sel.find('option[value="Not Use"]').length > 0;
        if (needsNotUse && !hasNotUse) {
            $sel.append('<option value="Not Use">Not Use</option>');
        } else if (!needsNotUse && hasNotUse) {
            if ($sel.val() === 'Not Use') $sel.val('');
            $sel.find('option[value="Not Use"]').remove();
        }
    }

    $('.assembly-check-sel').each(function() {
        var $sel = $(this);
        var itemName = $sel.closest('div').find('input[name="chk_item[]"]').val() || '';
        var needsNotUse = false;
        if (itemName.indexOf('Connection of wiring harnesses are correct') !== -1 && isEJorLE) needsNotUse = true;
        if (itemName.indexOf('Is CW thermo switch using red threebond') !== -1 && is120) needsNotUse = true;
        applyRule($sel, needsNotUse);
    });

    $('.function-comp-sel').each(function() {
        var $sel = $(this);
        var itemName = $sel.closest('div').find('input[name="chk_item[]"]').val() || '';
        var isLE = model.indexOf('LE') !== -1;
        var needsNotUse = (itemName.indexOf('Headlamp') !== -1 && model !== '' && !isLE);
        applyRule($sel, needsNotUse);
    });
}

// --- AJAX load spec engine model ---
$(document).ready(function(){
    // Jalankan sekali pas load, jaga-jaga browser masih nyimpen pilihan model sebelumnya
    updateAssemblyNotUseOptions($('#engine_model').val());

    $('#engine_model').change(function(){
        var model = $(this).val();
        updateAssemblyNotUseOptions(model);
        if(model){
            $.ajax({
                url:'ambil_master_spec.php', type:'POST', data:{engine_model:model}, dataType:'json',
                success:function(r){
                    $('#cont_power').val(r.cont_power||'');
                    $('#max_power').val(r.max_power||'');
                    $('#lbl_hi_idle').val(r.hi_idle||'');
                    $('#std_output_lbl').text(r.output||'-');
                    $('#std_torque_lbl').text(r.torque||'-');
                    $('#std_load_lbl').text(r.load||'-');
                    $('#std_fuel_mm3_lbl').text(r.fuel_mm3||'-');
                    $('#std_fuel_gkwh_lbl').text(r.fuel_gkwh||'-');
                    $('#std_sd_lbl').text(r.sd_bsu||'-');
                    $('#lbl_ex_r1').text(r.exhaust||'-');
                    $('#lbl_oil_r1').text(r.oil_temp||'-');
                    $('#lbl_lo_r1').text(r.lo||'-');
                    $('#std_correct_co_lbl').text(r.correct_co||'-');
                    $('#fic_standard').val(r.fic||'');
                    $('#lbl_speed1').text(r.speed1||'-');
                    $('#lbl_speed2').text(r.speed2||'-');
                    $('#lbl_speed3').text(r.speed3||'-');
                    // Standard baru kepasang - cek ulang field yang udah keisi (kalau ada), siapa tau
                    // jadi NG/OK gara-gara standard-nya beda dari model sebelumnya.
                    validateAllTRFields($('#form-tr'));
                },
                error:function(){ console.log('Gagal memuat spesifikasi.'); }
            });
        } else {
            $('#cont_power,#max_power,#lbl_hi_idle,#fic_standard').val('');
            $('#std_output_lbl,#std_torque_lbl,#std_load_lbl,#std_fuel_mm3_lbl,#std_fuel_gkwh_lbl,#std_sd_lbl,#lbl_ex_r1,#lbl_oil_r1,#lbl_lo_r1,#std_correct_co_lbl,#lbl_speed1,#lbl_speed2,#lbl_speed3').text('-');
        }
    });

    // Validasi real-time: setiap kali operator ngetik di salah satu field yang punya
    // standard (lihat TR_FIELD_STD_LABEL & TR_FIELD_STD_STATIC), langsung dicek NG atau nggak.
    $(document).on('input', '#form-tr input[type="number"], #form-tr input[type="text"]', function(){
        var name = $(this).attr('name');
        if (!name) return;
        if (TR_FIELD_STD_LABEL[name] || TR_FIELD_STD_STATIC[name]) {
            var isNG = isTRFieldOutOfRange(name, $(this).val());
            $(this).css(isNG ? { 'border-color': '#dc3545', 'background': '#fff5f5' } : { 'border-color': '', 'background': '' });
        }
    });

    // Color coding Assembly Check: OK hijau, NG merah, Rework kuning, Not Use abu-abu
    $(document).on('change', '.assembly-check-sel', function(){
        var v = $(this).val();
        var color = v === 'NG' ? '#dc3545' : (v === 'OK' ? '#198754' : (v === 'Rework' ? '#e0a800' : (v === 'Not Use' ? '#6c757d' : '#333')));
        this.style.setProperty('color', color, 'important');
    });

    // Color coding Function of Component: sama polanya
    $(document).on('change', '.function-comp-sel', function(){
        var v = $(this).val();
        var color = v === 'NG' ? '#dc3545' : (v === 'OK' ? '#198754' : (v === 'Rework' ? '#e0a800' : (v === 'Not Use' ? '#6c757d' : '#333')));
        this.style.setProperty('color', color, 'important');
    });

    // Kotak "Catatan Masalah/Repair": muncul & BISA DIEDIT pas item ditandai bermasalah
    // (NG buat Assembly/Function, "Yes" buat Leakage Check karena logicnya kebalik),
    // lalu jadi READ ONLY begitu diganti ke "Rework" (proses perbaikan sudah selesai).
    // Sekalian pasang color coding khusus Leakage Check di sini (Assembly/Function of
    // Component sudah punya handler warna sendiri-sendiri di tempat lain).
    $(document).on('change', '.chk-val-sel', function(){
        var $wrap = $(this).closest('.chk-item-wrap');
        var $note = $wrap.find('.chk-repair-note');
        var type  = $wrap.find('input[name="chk_type[]"]').val();
        var v     = $(this).val();
        var isProblem = (type === 'Leakage Check') ? (v === 'Yes') : (v === 'NG');

        if (type === 'Leakage Check') {
            // Kebalik dari kategori lain: "No" (tidak bocor) = bagus = hijau, "Yes" (bocor) = masalah = merah
            var leakColor = v === 'No' ? '#198754' : (v === 'Yes' ? '#dc3545' : (v === 'Rework' ? '#e0a800' : '#333'));
            this.style.setProperty('color', leakColor, 'important');
        }

        if (isProblem) {
            $note.prop('readonly', false).css('background', '').slideDown(150);
        } else if (v === 'Rework') {
            $note.prop('readonly', true).css('background', '#f7f7f7').slideDown(150);
        } else {
            $note.slideUp(150, function(){ $note.val(''); });
        }
    });
});
<?php endif; ?>

<?php if($is_operator): ?>
// -------------------------------------------------------
// AJAX: Load checklist Final Inspection sesuai model
// -------------------------------------------------------
$('#fi_engine_select').change(function(){
    var model = $(this).find('option:selected').data('model') || '';
    $('#fi_engine_model_display').val(model);
    var container = $('#fi_checklist_container');
    var emptyMsg  = $('#fi_empty_msg');
    var submitBtn = $('#btn_fi_submit');
    var counter   = $('#fi_item_count');

    if (!model) {
        container.html('<div class="text-center text-muted py-5" id="fi_empty_msg"><i class="fa-solid fa-magnifying-glass fa-2x mb-2 d-block text-success opacity-50"></i>Pilih Engine terlebih dahulu.</div>');
        submitBtn.prop('disabled', true);
        counter.text('Pilih Engine Model untuk memuat checklist');
        return;
    }

    container.html('<div class="text-center py-5"><div class="spinner-border" role="status" style="color:#7B1D1D;"></div><div class="mt-2 text-muted" style="font-size:12px;">Memuat checklist...</div></div>');
    submitBtn.prop('disabled', true);

    $.ajax({
        url: 'ambil_checklist_fi.php',
        type: 'POST',
        data: { engine_model: model },
        dataType: 'json',
        success: function(items) {
            if (!items || items.length === 0) {
                container.html('<div class="alert alert-warning m-2">Tidak ada checklist untuk model ini.</div>');
                counter.text('0 item');
                return;
            }

            // Clone template tabel
            var tpl   = document.getElementById('tpl_fi_table');
            var clone = tpl.content.cloneNode(true);
            var tbody = clone.querySelector('#fi_tbody');

            var lastGroup = null;
            var subCounter = 0;
            items.forEach(function(item, i) {
                var param = item.parameter || '';
                var group = item.foto_group || 0;

                if (group !== lastGroup) {
                    lastGroup = group;
                    subCounter = 0;
                }
                subCounter++;
                var displayNo = group + '.' + subCounter;

                var row = document.createElement('tr');
                row.innerHTML =
                    '<td class="text-center fw-bold text-muted">' + displayNo + '</td>' +
                    '<td class="text-start fw-semibold">' +
                        '<input type="hidden" name="item_name[]" value="' + escHtml(item.item_name) + '">' +
                        '<input type="hidden" name="parameter[]" value="' + escHtml(param) + '">' +
                        '<input type="hidden" name="foto_group_of_item[]" value="' + group + '">' +
                        escHtml(item.item_name) +
                    '</td>' +
                    '<td class="text-start text-muted" style="font-size:11px; white-space:pre-line;">' + escHtml(param) + '</td>' +
                    '<td>' +
                        '<select name="result[]" class="form-select form-select-sm text-center fw-bold fi-result-sel" style="min-width:70px;">' +
                            '<option value="" selected>Pilih</option>' +
                            '<option value="OK" style="color:green;">OK</option>' +
                            '<option value="NG" style="color:red;">NG</option>' +
                        '</select>' +
                        '<textarea name="repair_note[]" class="form-control form-control-sm mt-1 fi-repair-note" style="font-size:10px; display:none;" rows="2" placeholder="Catatan repair..."></textarea>' +
                    '</td>';
                tbody.appendChild(row);

                // Kalau ini item terakhir dalam grup foto ini (item berikutnya beda grup,
                // atau ini item paling akhir), render baris foto SETELAH item-item grup ini.
                var nextGroup = (i + 1 < items.length) ? (items[i+1].foto_group || 0) : null;
                if (nextGroup !== group) {
                    var groupRow = document.createElement('tr');
                    groupRow.style.background = '#fdf5f5';
                    groupRow.style.borderBottom = '2px solid #7B1D1D';
                    groupRow.innerHTML =
                        '<td colspan="3" class="align-middle py-2">' +
                            '<div class="d-flex align-items-center gap-2" style="color:#7B1D1D;font-size:12px;">' +
                                '<i class="fa-solid fa-camera"></i>' +
                                '<span class="fw-bold">Foto ' + group + '</span>' +
                                (item.lokasi ? '<span class="text-muted fw-normal">&mdash; ' + escHtml(item.lokasi) + '</span>' : '') +
                            '</div>' +
                        '</td>' +
                        '<td class="align-middle py-2">' +
                            '<input type="file" name="foto_group[' + group + ']" accept="image/*" capture="environment" ' +
                            'class="form-control form-control-sm fi-foto-group" style="font-size:10px; padding:3px 6px;">' +
                            '<div class="fi-preview-group mt-1" style="display:none;">' +
                                '<img src="" style="max-width:60px; max-height:45px; border-radius:4px; border:1px solid #dee2e6; object-fit:cover;">' +
                            '</div>' +
                        '</td>';
                    tbody.appendChild(groupRow);
                }
            });

            container.empty().append(clone);
            counter.text(items.length + ' item checklist');
            submitBtn.prop('disabled', false);

            // Color coding hasil OK/NG/Rework
            $(document).on('change', '.fi-result-sel', function(){
                var v = $(this).val();
                var color = v === 'NG' ? '#dc3545' : (v === 'OK' ? '#198754' : (v === 'Rework' ? '#e0a800' : '#333'));
                this.style.setProperty('color', color, 'important');
                var $note = $(this).siblings('.fi-repair-note');
                if (v === 'NG') {
                    $note.prop('readonly', false).css('background', '').slideDown(150);
                } else if (v === 'Rework') {
                    $note.prop('readonly', true).css('background', '#f7f7f7').slideDown(150);
                } else {
                    $note.slideUp(150, function(){ $note.val(''); });
                }
            });

            // Preview foto (per grup, bukan per item)
            $(document).on('change', '.fi-foto-group', function(){
                var file = this.files[0];
                var preview = $(this).closest('td').find('.fi-preview-group');
                if (file) {
                    var reader = new FileReader();
                    reader.onload = function(e) {
                        preview.find('img').attr('src', e.target.result);
                        preview.show();
                    };
                    reader.readAsDataURL(file);
                } else {
                    preview.hide();
                }
            });
        },
        error: function() {
            container.html('<div class="alert alert-danger m-2">Gagal memuat checklist.</div>');
        }
    });
});

function escHtml(str) {
    return String(str)
        .replace(/&/g,'&amp;')
        .replace(/</g,'&lt;')
        .replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;');
}

// -------------------------------------------------------
// VALIDASI FORM TEST RUNNING - semua field wajib
// -------------------------------------------------------
// -------------------------------------------------------
// Validasi form Final Inspection - semua grup foto wajib diisi + semua hasil wajib dipilih
// -------------------------------------------------------
function validateFIForm(form) {
    var missing = [];
    var missingResult = [];

    $(form).find('.fi-foto-group').each(function() {
        var $foto = $(this);
        var hasFile = this.files && this.files.length > 0;
        var hasExistingPreview = $foto.closest('td').find('.fi-preview-group img').attr('src') ? true : false;
        if (!hasFile && !hasExistingPreview) {
            var label = $foto.closest('tr').find('span.fw-bold').text().trim() || $foto.attr('name');
            missing.push(label);
            $foto.css('border-color', '#dc3545');
        } else {
            $foto.css('border-color', '');
        }
    });

    $(form).find('.fi-result-sel').each(function() {
        var $sel = $(this);
        if ($sel.val() === '') {
            var itemName = $sel.closest('tr').find('td').eq(1).clone().children().remove().end().text().trim();
            missingResult.push(itemName || 'Item checklist');
            $sel.css('border-color', '#dc3545');
        } else {
            $sel.css('border-color', '');
        }
    });

    if (missing.length > 0 || missingResult.length > 0) {
        var html = '';
        if (missingResult.length > 0) {
            var listResult = missingResult.slice(0, 15).map(m => '<li>' + m + '</li>').join('');
            if (missingResult.length > 15) listResult += '<li>... dan ' + (missingResult.length - 15) + ' item lainnya</li>';
            html += '<p class="mb-2">Hasil checklist wajib dipilih (OK/NG) untuk semua item. Item berikut belum dipilih:</p><ul class="mb-3" style="padding-left:18px;">' + listResult + '</ul>';
        }
        if (missing.length > 0) {
            var listHtml = missing.map(m => '<li>' + m + '</li>').join('');
            html += '<p class="mb-2">Foto wajib diisi untuk semua grup. Grup berikut belum ada fotonya:</p><ul class="mb-0" style="padding-left:18px;">' + listHtml + '</ul>';
        }
        document.getElementById('validasiModalBody').innerHTML = html;
        var vm = new bootstrap.Modal(document.getElementById('validasiModal'));
        vm.show();
        var $firstBad = $(form).find('.fi-result-sel, .fi-foto-group').filter(function(){ return $(this).css('border-color') !== ''; }).first();
        if ($firstBad.length) $firstBad[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        return false;
    }
    return true;
}

// -------------------------------------------------------
// Validasi form Packing - semua item checklist wajib ada fotonya
// -------------------------------------------------------
function validatePKForm(form) {
    var missing = [];
    $(form).find('.pk-foto').each(function(i) {
        var $foto = $(this);
        var hasFile = this.files && this.files.length > 0;
        // Cek apakah item ini punya foto lama (mode edit/lookup) - kalau ada preview yang udah keisi, anggap valid
        var hasExistingPreview = $foto.closest('td').find('.pk-preview img').attr('src') ? true : false;
        if (!hasFile && !hasExistingPreview) {
            var itemName = $foto.closest('tr').find('td').eq(1).text().trim() || ('Item ke-' + (i+1));
            missing.push(itemName);
            $foto.css('border-color', '#dc3545');
        } else {
            $foto.css('border-color', '');
        }
    });

    if (missing.length > 0) {
        var listHtml = missing.slice(0, 15).map(m => '<li>' + m + '</li>').join('');
        if (missing.length > 15) listHtml += '<li>... dan ' + (missing.length - 15) + ' item lainnya</li>';
        document.getElementById('validasiModalBody').innerHTML =
            '<p class="mb-2">Foto wajib diisi untuk semua item checklist. Item berikut belum ada fotonya:</p><ul class="mb-0" style="padding-left:18px;">' + listHtml + '</ul>';
        var vm = new bootstrap.Modal(document.getElementById('validasiModal'));
        vm.show();
        $(form).find('.pk-foto').filter(function(){ return $(this).css('border-color') !== ''; }).first()[0]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return false;
    }
    return true;
}

function validateTRForm(form) {
    var errors = [];

    // Leakage Check: default sekarang kosong ("Pilih"), wajib dipilih Yes/No/Rework
    $(form).find('input[name="chk_type[]"]').each(function() {
        if ($(this).val() !== 'Leakage Check') return;
        var $row = $(this).closest('div');
        var $sel = $row.find('select[name="chk_val[]"]');
        var itemName = $row.find('input[name="chk_item[]"]').val();
        if ($sel.val() === '') {
            errors.push('Leakage Check - ' + itemName);
            $sel.css('border-color', '#dc3545');
        } else {
            $sel.css('border-color', '');
        }
    });

    // Assembly Check: sama, default kosong ("Pilih"), wajib dipilih OK/NG/Not Use/Rework
    $(form).find('input[name="chk_type[]"]').each(function() {
        if ($(this).val() !== 'Assembly Check') return;
        var $row = $(this).closest('div');
        var $sel = $row.find('select[name="chk_val[]"]');
        var itemName = $row.find('input[name="chk_item[]"]').val();
        if ($sel.val() === '') {
            errors.push('Assembly Check - ' + itemName);
            $sel.css('border-color', '#dc3545');
        } else {
            $sel.css('border-color', '');
        }
    });

    // Function of Component: sama, default kosong ("Pilih"), wajib dipilih OK/NG/Not Use/Rework
    $(form).find('input[name="chk_type[]"]').each(function() {
        if ($(this).val() !== 'Function of Component') return;
        var $row = $(this).closest('div');
        var $sel = $row.find('select[name="chk_val[]"]');
        var itemName = $row.find('input[name="chk_item[]"]').val();
        if ($sel.val() === '') {
            errors.push('Function of Component - ' + itemName);
            $sel.css('border-color', '#dc3545');
        } else {
            $sel.css('border-color', '');
        }
    });

    // Field teks/number wajib
    var requiredFields = [
        { name: 'test_date',          label: 'Test Date' },
        { name: 'engine_model',      label: 'Engine Model' },
        { name: 'engine_no',         label: 'Engine No.' },
        { name: 'fuel_sp_gravity',   label: 'Fuel sp. Gravity' },
        { name: 'dry_temp',          label: 'Dry Temp' },
        { name: 'wet_temp',          label: 'Wet Temp' },
        { name: 'atmosphere_press',  label: 'Atmosphere Press' },
        { name: 'limiter_actual',    label: 'Limiter Actual' },
        { name: 'limiter_after_set', label: 'Limiter After Set' },
        { name: 'hi_idle_actual',    label: 'Hi Idle Actual' },
        { name: 'eng_speed_max',     label: 'Eng. Speed Max' },
        { name: 'eng_speed_min',     label: 'Eng. Speed Min' },
        // Data 1
        { name: 'r1_actual_nm',      label: 'Row 1 - Actual (Nm)' },
        { name: 'r1_corrected_kw',   label: 'Row 1 - Corrected (kW)' },
        { name: 'r1_torque_nm',      label: 'Row 1 - Torque (Nm)' },
        { name: 'r1_load_kgm',       label: 'Row 1 - Load (kgm)' },
        { name: 'r1_fuel_cc_30sec',  label: 'Row 1 - Fuel cc/30sec' },
        { name: 'r1_fuel_mm3_st',    label: 'Row 1 - Fuel mm³/st' },
        { name: 'r1_fuel_g_kwh',     label: 'Row 1 - Fuel g/kWh' },
        { name: 'r1_sd_bsu',         label: 'Row 1 - Sd (BSU)' },
        // Data 2
        { name: 'r1_temp_exhaust',   label: 'Row 1 - Exhaust Temp' },
        { name: 'r1_temp_oil',       label: 'Row 1 - Oil Temp' },
        { name: 'r1_lo_press',       label: 'Row 1 - LO Press' },
        { name: 'r1_intake_press',   label: 'Row 1 - Intake Press' },
        { name: 'r1_exhaust_press',  label: 'Row 1 - Exhaust Press' },
        { name: 'r1_nox',            label: 'Row 1 - NOx' },
        { name: 'r1_co',             label: 'Row 1 - CO' },
        { name: 'r1_co2',            label: 'Row 1 - CO2' },
        { name: 'r1_o2',             label: 'Row 1 - O2' },
        // Row 2
        { name: 'r2_actual_nm',      label: 'Row 2 - Actual (Nm)' },
        { name: 'r2_corrected_kw',   label: 'Row 2 - Corrected (kW)' },
        { name: 'r2_temp_exhaust',   label: 'Row 2 - Exhaust Temp' },
        { name: 'r2_lo_press',       label: 'Row 2 - LO Press' },
        { name: 'r2_intake_press',   label: 'Row 2 - Intake Press' },
        { name: 'r2_exhaust_press',  label: 'Row 2 - Exhaust Press' },
        { name: 'r2_nox',            label: 'Row 2 - NOx' },
        { name: 'r2_co',             label: 'Row 2 - CO' },
        { name: 'r2_co2',            label: 'Row 2 - CO2' },
        { name: 'r2_o2',             label: 'Row 2 - O2' },
        { name: 'r2_correct_co',     label: 'Row 2 - Correct CO' },
        // Row 3
        { name: 'r3_torque_nm',      label: 'Row 3 - Torque (Nm)' },
        { name: 'r3_coolant_temp',   label: 'Row 3 - Coolant Temp' },
        { name: 'r3_current_glow',   label: 'Row 3 - Current Glow' },
        { name: 'r3_current_wire',   label: 'Row 3 - Current Wire' },
        { name: 'r3_torque_switch_lo',          label: 'Torque Box LO' },
        { name: 'r3_torque_pipe_air',           label: 'Torque Air Intake' },
        { name: 'r3_torque_bolt_cw',            label: 'Torque Bolt CW' },
        { name: 'r3_torque_injection_injector', label: 'Torque Injection at Injector' },
        { name: 'r3_torque_injection_fop',      label: 'Torque Injection at FOP' },
        { name: 'r3_torque_nut_joint',          label: 'Torque Nut Joint' },
        // Bottom
        { name: 'correction_alpha',  label: 'Correction Factor α' },
        { name: 'correction_beta',   label: 'Correction Factor β' },
        { name: 'blow_by',           label: 'Blow By' },
        { name: 'min_eng_speed_lo',  label: 'Min Eng. Speed LO' },
        { name: 'pulley_distance',   label: 'Pulley Distance' },
        // FIC
        { name: 'fic_actual_left',      label: 'FIC Actual (kiri)' },
        { name: 'fic_actual_right',     label: 'FIC Actual (kanan)' },
        { name: 'fic_before_test_left', label: 'FIC Before Test (kiri)' },
        { name: 'fic_before_test_right',label: 'FIC Before Test (kanan)' },
        { name: 'fic_after_test_left',  label: 'FIC After Test (kiri)' },
        { name: 'fic_after_test_right', label: 'FIC After Test (kanan)' },
        { name: 'belt_tension_left',    label: 'Belt Tension' },
    ];

    requiredFields.forEach(function(f) {
        var el = form.elements[f.name];
        if (el && el.value.trim() === '') {
            errors.push(f.label);
            $(el).css('border-color', '#dc3545');
        } else if (el) {
            $(el).css('border-color', '');
        }
    });

    // Foto Engine 1/2/3 sementara dibuat OPSIONAL (tidak wajib diisi buat submit)

    if (errors.length > 0) {
        var listHtml = errors.slice(0, 10).map(e => '<li>' + e + '</li>').join('');
        if (errors.length > 10) listHtml += '<li>... dan ' + (errors.length - 10) + ' field lainnya</li>';
        document.getElementById('validasiModalBody').innerHTML =
            '<p class="mb-2">Harap lengkapi field berikut sebelum submit:</p><ul class="mb-0" style="padding-left:18px;">' + listHtml + '</ul>';
        var vm = new bootstrap.Modal(document.getElementById('validasiModal'));
        vm.show();
        var firstErrName = requiredFields.find(function(f) {
            var el = form.elements[f.name];
            return el && el.value.trim() === '';
        });
        if (firstErrName) {
            var el = form.elements[firstErrName.name];
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return false;
    }
    return true;
}

// Reset border merah saat field diisi
$(document).on('input change', '#sec-test-running input, #sec-test-running select', function(){
    if ($(this).val() !== '') $(this).css('border-color', '');
});

// Preview foto engine 1, 2, 3 (handled by .foto-engine-input listener below)

function resetFIForm() {
    if (!confirm('Reset form Final Inspection?')) return;
    resetFiEngineSearch();
    $('#fi_engine_model_display').val('');
    $('textarea[name="noted"]', '#form-fi').val('');
    $('#fi_engine_search').prop('readonly', false).css({ background: '', color: '' });
    $('#fi_edit_id').val('');
    $('#btn_fi_submit').css('background', '').html('<i class="fa-solid fa-paper-plane me-2"></i>SIMPAN FINAL INSPECTION');
}

// -------------------------------------------------------
// Search + dropdown buat pilih Engine (dipakai di FI & Packing),
// supaya nggak perlu scroll <select> panjang kalau datanya banyak.
// -------------------------------------------------------
function initSearchableEngineSelect(searchId, dropdownId, selectId) {
    var $search   = $('#' + searchId);
    var $dropdown = $('#' + dropdownId);
    var $select   = $('#' + selectId);

    // Tombol "x" buat clear cepat (biar nggak perlu hapus manual huruf satu-satu
    // kalau salah pilih engine dan mau ganti).
    $search.css('padding-right', '28px');
    var $clearBtn = $('<button type="button" tabindex="-1" style="position:absolute; right:6px; top:50%; transform:translateY(-50%); border:none; background:none; color:#999; font-size:16px; line-height:1; padding:2px 6px; display:none; z-index:5;">&times;</button>');
    $search.parent().css('position', 'relative').append($clearBtn);

    function toggleClearBtn() {
        $clearBtn.toggle($search.val().trim() !== '');
    }
    toggleClearBtn();

    $clearBtn.on('mousedown', function(e) {
        e.preventDefault(); // supaya blur nggak duluan nutup dropdown / kehilangan fokus
        $search.val('');
        $select.val('').trigger('change');
        toggleClearBtn();
        $search.trigger('focus').trigger('click');
    });

    // Ambil semua opsi (kecuali placeholder kosong) jadi array data
    var options = [];
    $select.find('option').each(function() {
        var val = $(this).val();
        if (val === '') return;
        options.push({
            value: val,
            model: $(this).data('model') || '',
            date:  $(this).data('date') || '',
            text:  $(this).text()
        });
    });

    function renderList(list) {
        $dropdown.empty();
        if (list.length === 0) {
            $dropdown.append('<div class="list-group-item text-muted" style="font-size:12px;">Tidak ada engine yang cocok.</div>');
        } else {
            list.slice(0, 100).forEach(function(item) {
                var $row = $('<button type="button" class="list-group-item list-group-item-action" style="font-size:12px;"></button>');
                $row.html('<strong>' + item.value + '</strong> &mdash; ' + item.model + ' &middot; ' + item.date);
                $row.on('mousedown', function(e) {
                    e.preventDefault(); // supaya blur nggak nutup dropdown sebelum klik kepilih
                    $select.val(item.value).trigger('change');
                    $search.val(item.value + ' — ' + item.model + ' · ' + item.date);
                    $dropdown.hide();
                    toggleClearBtn();
                });
                $dropdown.append($row);
            });
            if (list.length > 100) {
                $dropdown.append('<div class="list-group-item text-muted" style="font-size:11px;">... dan ' + (list.length - 100) + ' engine lainnya, perkecil pencarian.</div>');
            }
        }
        $dropdown.show();
    }

    $search.on('focus click', function() {
        // Pilih semua teksnya sekalian, biar kalau mau ganti tinggal ngetik langsung timpa
        // (nggak perlu hapus manual huruf satu-satu).
        this.select();
        var q = $(this).val().toLowerCase();
        var filtered = q ? options.filter(function(o) { return (o.value + ' ' + o.model).toLowerCase().includes(q); }) : options;
        renderList(filtered);
    });
    $search.on('input', function() {
        toggleClearBtn();
        var q = $(this).val().toLowerCase();
        var filtered = q ? options.filter(function(o) { return (o.value + ' ' + o.model).toLowerCase().includes(q); }) : options;
        renderList(filtered);
        // Kalau teks di search box nggak persis cocok lagi sama pilihan sebelumnya, kosongkan select-nya
        if ($select.val() && $search.val() !== ($select.val() + ' — ' + ($select.find('option:selected').data('model') || '') + ' · ' + ($select.find('option:selected').data('date') || ''))) {
            $select.val('').trigger('change');
        }
    });
    $search.on('blur', function() {
        setTimeout(function() { $dropdown.hide(); }, 150);
    });

    // Dipanggil pas reset form, biar search box ikut kekosongin
    return function resetSearch() {
        $search.val('');
        $select.val('').trigger('change');
        $dropdown.hide();
        toggleClearBtn();
    };
}

var resetFiEngineSearch = initSearchableEngineSelect('fi_engine_search', 'fi_engine_dropdown', 'fi_engine_select');
var resetPkEngineSearch = initSearchableEngineSelect('pk_engine_search', 'pk_engine_dropdown', 'pk_engine_select');

// -------------------------------------------------------
// Load checklist Packing otomatis saat tab packing dibuka
// -------------------------------------------------------
$(document).on('change', '#pk_engine_select', function(){
    $('#pk_engine_model_display').val($(this).find('option:selected').data('model') || '');
});

function loadPackingChecklist() {
    $.ajax({
        url: 'ambil_checklist_packing.php', type: 'GET', dataType: 'json',
        success: function(items) {
            if (!items || items.length === 0) {
                $('#pk_checklist_container').html('<div class="alert alert-warning m-2">Tidak ada checklist.</div>');
                return;
            }
            var html = '<div class="table-responsive"><table class="table table-sm table-bordered m-0 text-center align-middle" style="font-size:12px;">';
            html += '<thead><tr style="background:linear-gradient(90deg,#5a1414,#7B1D1D); color:#fff;">';
            html += '<th style="width:35px;">#</th><th class="text-start" style="min-width:200px;">Item</th>';
            html += '<th class="text-start" style="min-width:200px;">Parameter / Standard</th>';
            html += '<th style="width:100px;">Hasil</th><th style="width:160px;">Foto</th>';
            html += '</tr></thead><tbody>';
            items.forEach(function(item, i) {
                html += '<tr><td class="text-center fw-bold text-muted">' + (i+1) + '</td>';
                html += '<td class="text-start fw-semibold"><input type="hidden" name="item_name[]" value="' + escHtml(item.item_name) + '">';
                html += '<input type="hidden" name="parameter[]" value="' + escHtml(item.parameter || '') + '">' + escHtml(item.item_name) + '</td>';
                html += '<td class="text-start text-muted" style="font-size:11px;">' + escHtml(item.parameter || '') + '</td>';
                html += '<td><select name="result[]" class="form-select form-select-sm text-center fw-bold pk-result-sel" style="min-width:70px;">';
                html += '<option value="Check">Check</option><option value="NG">NG</option><option value="-">-</option></select>';
                html += '<textarea name="repair_note[]" class="form-control form-control-sm mt-1 pk-repair-note" style="font-size:10px; display:none;" rows="2" placeholder="Catatan repair..."></textarea></td>';
                html += '<td><input type="file" name="foto[' + i + ']" accept="image/*" capture="environment" class="form-control form-control-sm pk-foto" style="font-size:10px; padding:2px 4px;">';
                html += '<div class="pk-preview mt-1" style="display:none;"><img src="" style="max-width:80px; max-height:60px; border-radius:4px; border:1px solid #dee2e6;"></div></td></tr>';
            });
            html += '</tbody></table></div>';
            $('#pk_checklist_container').html(html);
            $('#pk_item_count').text(items.length + ' item checklist');
            $(document).on('change', '.pk-result-sel', function(){
                var v = $(this).val();
                this.style.setProperty('color', v === 'NG' ? '#dc3545' : (v === 'Check' ? '#198754' : (v === 'Rework' ? '#e0a800' : '#333')), 'important');
                var $note = $(this).siblings('.pk-repair-note');
                if (v === 'NG') {
                    $note.prop('readonly', false).css('background', '').slideDown(150);
                } else if (v === 'Rework') {
                    $note.prop('readonly', true).css('background', '#f7f7f7').slideDown(150);
                } else {
                    $note.slideUp(150, function(){ $note.val(''); });
                }
            });
            $(document).on('change', '.pk-foto', function(){
                var file = this.files[0]; var preview = $(this).siblings('.pk-preview');
                if (file) { var reader = new FileReader(); reader.onload = function(e) { preview.find('img').attr('src', e.target.result); preview.show(); }; reader.readAsDataURL(file); } else { preview.hide(); }
            });
        },
        error: function() { $('#pk_checklist_container').html('<div class="alert alert-danger m-2">Gagal memuat checklist.</div>'); }
    });
}

$(document).on('click', '#btn-packing', function(){ setTimeout(loadPackingChecklist, 100); });
if (window.location.hash === '#packing') { $(document).ready(function(){ loadPackingChecklist(); }); }

// Cek hasil test running (untuk operator FI)
// =========================================================
// FITUR REWORK: load daftar "Perlu Rework" per modul + render
// =========================================================
function loadReworkList(modul, panelId, listId) {
    $.get('ambil_rework_list.php', { modul: modul }, function(res) {
        if (res.status !== 'ok' || !res.list || res.list.length === 0) {
            $('#' + panelId).hide();
            return;
        }
        var html = '<div class="table-responsive"><table class="table table-sm table-bordered mb-0" style="font-size:12px;">';
        html += '<thead style="position:sticky; top:0; z-index:1;"><tr style="background:#f8f9fa;"><th>Engine No.</th><th>Model</th><th>Direject oleh</th><th>Alasan</th><th style="width:110px;">Aksi</th></tr></thead><tbody>';
        res.list.forEach(function(item) {
            html += '<tr data-engine-no="' + escHtml(item.engine_no).toLowerCase() + '">';
            html += '<td class="fw-bold">' + escHtml(item.engine_no) + '</td>';
            html += '<td>' + escHtml(item.engine_model) + '</td>';
            html += '<td>' + escHtml(item.rejected_by) + '</td>';
            html += '<td class="text-danger">' + escHtml(item.rejection_note || '-') + '</td>';
            html += '<td><button type="button" class="btn btn-sm fw-bold" style="background:#997404;color:#fff;" ' +
                    'onclick="loadForRework(\'' + modul + '\', ' + item.id + ')"><i class="fa-solid fa-pen me-1"></i>Edit & Rework</button></td>';
            html += '</tr>';
        });
        html += '</tbody></table></div>';
        $('#' + listId).html(html);
        $('#' + panelId).show();
    }, 'json').fail(function() {
        $('#' + panelId).hide();
    });
}

// Filter baris di panel "Perlu Rework" berdasarkan Engine No. - dipicu klik tombol
// "Cari" atau tekan Enter (bukan otomatis pas ngetik). Berlaku buat ketiga modul
// lewat handler generic ini.
function filterReworkList(targetId) {
    var $box = $('.rework-search-box[data-target="' + targetId + '"]');
    var q = $box.val().trim().toLowerCase();
    var $rows = $('#' + targetId + ' tbody tr');
    if (!q) { $rows.show(); return; }
    $rows.each(function(){
        var eno = $(this).attr('data-engine-no') || '';
        $(this).toggle(eno.indexOf(q) !== -1);
    });
}
$(document).on('click', '.rework-search-btn', function(){
    filterReworkList($(this).data('target'));
});
$(document).on('keypress', '.rework-search-box', function(e){
    if (e.which === 13) filterReworkList($(this).data('target'));
});

function loadFIForRework(id) {
    switchModule('final-inspection');
    $.get('get_detail_approval.php', { id: id, modul: 'final_inspection' }, function(res) {
        if (res.status !== 'ok') { alert('Gagal memuat data: ' + res.message); return; }
        var row = res.row;
        var checklist = res.checklist || [];

        // Pilih engine di dropdown search (kalau ada di daftar - engine yang FI terakhirnya
        // rejected memang otomatis muncul lagi di dropdown ini). PENTING: set value TANPA
        // trigger('change') - soalnya handler normal fi_engine_select bakal fetch checklist
        // KOSONG dari master lewat AJAX, dan karena async, itu bisa nimpa balik checklist
        // yang kita render pakai data lama di bawah ini (race condition / keliatan "reset").
        $('#fi_engine_select').val(row.engine_no);
        $('#fi_engine_search').val(row.engine_no + ' — ' + row.engine_model);
        $('#fi_engine_model_display').val(row.engine_model);
        $('textarea[name="noted"]', '#form-fi').val(row.noted || '');

        // Engine No. DIKUNCI pas mode rework - nggak boleh diganti/dihapus
        $('#fi_engine_search').prop('readonly', true).css({ background: '#f7f7f7', color: '#666' });
        $('#fi_engine_search').siblings('.excel-filter-btn, button').hide(); // sembunyikan tombol "x" clear kalau ada

        // Render tabel checklist pakai DATA TERSIMPAN (hasil NG/OK/Rework & foto lama),
        // bukan checklist kosong dari master.
        var tpl   = document.getElementById('tpl_fi_table');
        var clone = tpl.content.cloneNode(true);
        var tbody = clone.querySelector('#fi_tbody');

        // Cek dulu grup foto mana aja yang ADA item NG-nya - cuma grup itu yang perlu
        // upload ulang, grup lain (semua item-nya OK/Rework) fotonya dipertahankan otomatis.
        var groupsWithNG = {};
        checklist.forEach(function(item) {
            if (item.result === 'NG') groupsWithNG[item.foto_group || 0] = true;
        });

        var lastGroup = null, subCounter = 0;
        checklist.forEach(function(item, i) {
            var param = item.parameter || '';
            var group = item.foto_group || 0;
            if (group !== lastGroup) { lastGroup = group; subCounter = 0; }
            subCounter++;
            var displayNo = group + '.' + subCounter;
            var savedResult = item.result || '';
            var isProblem = (savedResult === 'NG');

            var tr = document.createElement('tr');
            var savedNote = item.repair_note || '';
            var noteReadonly = !isProblem; // udah Rework atau OK dari awal -> readonly/terkunci
            tr.innerHTML =
                '<td class="text-center fw-bold text-muted">' + displayNo + '</td>' +
                '<td class="text-start fw-semibold">' +
                    '<input type="hidden" name="item_name[]" value="' + escHtml(item.item_name) + '">' +
                    '<input type="hidden" name="parameter[]" value="' + escHtml(param) + '">' +
                    '<input type="hidden" name="foto_group_of_item[]" value="' + group + '">' +
                    escHtml(item.item_name) +
                '</td>' +
                '<td class="text-start text-muted" style="font-size:11px; white-space:pre-line;">' + escHtml(param) + '</td>' +
                '<td>' +
                    '<select name="result[]" class="form-select form-select-sm text-center fw-bold fi-result-sel" style="min-width:70px;' + (isProblem ? '' : ' pointer-events:none; background:#f0f0f0; opacity:0.7;') + '"' + (isProblem ? '' : ' tabindex="-1"') + '>' +
                        '<option value="">Pilih</option>' +
                        '<option value="OK"' + (savedResult==='OK'?' selected':'') + ' style="color:green;">OK</option>' +
                        '<option value="NG"' + (savedResult==='NG'?' selected':'') + ' style="color:red;">NG</option>' +
                        '<option value="Rework"' + (savedResult==='Rework'?' selected':'') + ' style="color:#e0a800;">Rework</option>' +
                    '</select>' +
                    '<textarea name="repair_note[]" class="form-control form-control-sm mt-1 fi-repair-note" style="font-size:10px;' + (savedNote || isProblem ? '' : ' display:none;') + (noteReadonly ? ' background:#f7f7f7;' : '') + '" rows="2" placeholder="Catatan masalah / apa yang diperbaiki..."' + (noteReadonly ? ' readonly' : '') + '>' + escHtml(savedNote) + '</textarea>' +
                '</td>';
            tbody.appendChild(tr);

            var nextGroup = (i + 1 < checklist.length) ? (checklist[i+1].foto_group || 0) : null;
            if (nextGroup !== group) {
                var gtr = document.createElement('tr');
                var groupNeedsUpload = !!groupsWithNG[group];
                gtr.style.background = groupNeedsUpload ? '#fff8e1' : '#fdf5f5';
                gtr.style.borderBottom = groupNeedsUpload ? '2px solid #e0a800' : '2px solid #7B1D1D';
                var imgSize = groupNeedsUpload ? 'max-width:60px;max-height:45px;' : 'max-width:110px;max-height:85px;';
                var existingFotoImg = item.foto_base64 ? ('<img src="' + item.foto_base64 + '" style="' + imgSize + 'border-radius:4px;border:1px solid #dee2e6;object-fit:cover;cursor:pointer;" onclick="window.open(this.src)">') : '';
                var fotoInputHtml = groupNeedsUpload
                    ? '<input type="file" name="foto_group[' + group + ']" accept="image/*" capture="environment" ' +
                      'class="form-control form-control-sm fi-foto-group" style="font-size:10px; padding:3px 6px; border-color:#e0a800;">' +
                      '<div class="text-warning fw-bold" style="font-size:9px;"><i class="fa-solid fa-triangle-exclamation me-1"></i>Ada item NG, upload foto baru</div>'
                    : '';
                gtr.innerHTML =
                    '<td colspan="3" class="align-middle py-2">' +
                        '<div class="d-flex align-items-center gap-2" style="color:' + (groupNeedsUpload ? '#997404' : '#7B1D1D') + ';font-size:12px;">' +
                            '<i class="fa-solid fa-camera"></i><span class="fw-bold">Foto ' + group + '</span>' +
                        '</div>' +
                    '</td>' +
                    '<td class="align-middle py-2">' +
                        fotoInputHtml +
                        '<div class="fi-preview-group mt-1" style="' + (existingFotoImg ? '' : 'display:none;') + '">' + existingFotoImg + '</div>' +
                    '</td>';
                tbody.appendChild(gtr);
            }
        });

        $('#fi_checklist_container').empty().append(clone);
        $('#fi_item_count').text(checklist.length + ' item checklist (mode rework)');
        $('#btn_fi_submit').prop('disabled', false);

        $(document).off('change', '.fi-result-sel').on('change', '.fi-result-sel', function(){
            var v = $(this).val();
            this.style.setProperty('color', v === 'NG' ? '#dc3545' : (v === 'OK' ? '#198754' : (v === 'Rework' ? '#e0a800' : '#333')), 'important');
            var $note = $(this).siblings('.fi-repair-note');
            if (v === 'NG') {
                $note.prop('readonly', false).css('background', '').slideDown(150);
            } else if (v === 'Rework') {
                $note.prop('readonly', true).css('background', '#f7f7f7').slideDown(150);
            } else {
                $note.slideUp(150, function(){ $note.val(''); });
            }
        });
        $(document).off('change', '.fi-foto-group').on('change', '.fi-foto-group', function(){
            var file = this.files[0];
            var preview = $(this).closest('td').find('.fi-preview-group');
            if (file) {
                var reader = new FileReader();
                reader.onload = function(e) { preview.find('img').remove(); preview.append('<img style="max-width:60px;max-height:45px;border-radius:4px;border:1px solid #dee2e6;object-fit:cover;">'); preview.find('img').attr('src', e.target.result); preview.show(); };
                reader.readAsDataURL(file);
            }
        });

        $('#fi_edit_id').val(id);
        $('#btn_fi_submit').html('<i class="fa-solid fa-rotate me-2"></i>UPDATE (REWORK)').css('background', '#997404');
        showToast('warning', 'Mode Rework: item NG bisa diedit, item lain terkunci. Ganti ke Rework setelah diperbaiki.');
        $('html, body').animate({ scrollTop: $('#form-fi').offset().top - 80 }, 300);
    }, 'json').fail(function() {
        alert('Gagal menghubungi server.');
    });
}

function loadForRework(modul, id) {
    if (modul === 'test_running') loadTRForRework(id);
    else if (modul === 'final_inspection') loadFIForRework(id);
    else if (modul === 'packing') loadPKForRework(id);
}

$(document).ready(function(){
    loadReworkList('test_running', 'tr_rework_panel', 'tr_rework_list');
    loadReworkList('final_inspection', 'fi_rework_panel', 'fi_rework_list');
    loadReworkList('packing', 'pk_rework_panel', 'pk_rework_list');
});

function loadPKForRework(id) {
    switchModule('packing');
    $.get('get_detail_approval.php', { id: id, modul: 'packing' }, function(res) {
        if (res.status !== 'ok') { alert('Gagal memuat data: ' + res.message); return; }
        var row = res.row;
        var checklist = res.checklist || [];

        $('#pk_engine_select').val(row.engine_no).trigger('change');
        $('#pk_engine_search').val(row.engine_no + ' — ' + row.engine_model);
        $('#pk_engine_model_display').val(row.engine_model);
        $('textarea[name="noted"]', '#form-pk').val(row.noted || '');
        var $opInput = $('input[name="operator_name"]', '#form-pk');
        if (!$opInput.prop('readonly')) $opInput.val(row.operator_name || '');

        // Engine No. DIKUNCI pas mode rework - nggak boleh diganti/dihapus
        $('#pk_engine_search').prop('readonly', true).css({ background: '#f7f7f7', color: '#666' });

        var html = '<div class="table-responsive"><table class="table table-sm table-bordered m-0 text-center align-middle" style="font-size:12px;">';
        html += '<thead><tr style="background:linear-gradient(90deg,#5a1414,#7B1D1D); color:#fff;">';
        html += '<th style="width:35px;">#</th><th class="text-start" style="min-width:200px;">Item</th>';
        html += '<th class="text-start" style="min-width:200px;">Parameter / Standard</th>';
        html += '<th style="width:100px;">Hasil</th><th style="width:160px;">Foto</th>';
        html += '</tr></thead><tbody>';
        checklist.forEach(function(item, i) {
            var savedResult = item.result || 'Check';
            var savedNote = item.repair_note || '';
            var isProblem = (savedResult === 'NG');
            var noteReadonly = !isProblem;
            html += '<tr><td class="text-center fw-bold text-muted">' + (i+1) + '</td>';
            html += '<td class="text-start fw-semibold"><input type="hidden" name="item_name[]" value="' + escHtml(item.item_name) + '">';
            html += '<input type="hidden" name="parameter[]" value="' + escHtml(item.parameter || '') + '">' + escHtml(item.item_name) + '</td>';
            html += '<td class="text-start text-muted" style="font-size:11px;">' + escHtml(item.parameter || '') + '</td>';
            html += '<td><select name="result[]" class="form-select form-select-sm text-center fw-bold pk-result-sel" style="min-width:70px;' + (isProblem ? '' : ' pointer-events:none; background:#f0f0f0; opacity:0.7;') + '"' + (isProblem ? '' : ' tabindex="-1"') + '>';
            ['Check','NG','Rework','-'].forEach(function(opt) {
                html += '<option value="' + opt + '"' + (savedResult === opt ? ' selected' : '') + '>' + opt + '</option>';
            });
            html += '</select>';
            html += '<textarea name="repair_note[]" class="form-control form-control-sm mt-1 pk-repair-note" style="font-size:10px;' + (savedNote || isProblem ? '' : ' display:none;') + (noteReadonly ? ' background:#f7f7f7;' : '') + '" rows="2" placeholder="Catatan masalah / apa yang diperbaiki..."' + (noteReadonly ? ' readonly' : '') + '>' + escHtml(savedNote) + '</textarea></td>';
            var existingImg = item.foto_base64 ? ('<img src="' + item.foto_base64 + '" style="max-width:80px;max-height:60px;border-radius:4px;border:1px solid #dee2e6;">') : '';
            html += '<td><input type="file" name="foto[' + i + ']" accept="image/*" capture="environment" class="form-control form-control-sm pk-foto" style="font-size:10px; padding:2px 4px;">';
            html += '<div class="pk-preview mt-1" style="' + (existingImg ? '' : 'display:none;') + '">' + existingImg + '</div></td></tr>';
        });
        html += '</tbody></table></div>';
        $('#pk_checklist_container').html(html);
        $('#pk_item_count').text(checklist.length + ' item checklist (mode rework)');

        $(document).off('change', '.pk-result-sel').on('change', '.pk-result-sel', function(){
            var v = $(this).val();
            this.style.setProperty('color', v === 'NG' ? '#dc3545' : (v === 'Check' ? '#198754' : (v === 'Rework' ? '#e0a800' : '#333')), 'important');
            var $note = $(this).siblings('.pk-repair-note');
            if (v === 'NG') {
                $note.prop('readonly', false).css('background', '').slideDown(150);
            } else if (v === 'Rework') {
                $note.prop('readonly', true).css('background', '#f7f7f7').slideDown(150);
            } else {
                $note.slideUp(150, function(){ $note.val(''); });
            }
        });
        $(document).off('change', '.pk-foto').on('change', '.pk-foto', function(){
            var file = this.files[0]; var preview = $(this).siblings('.pk-preview');
            if (file) {
                var reader = new FileReader();
                reader.onload = function(e) { preview.find('img').remove(); preview.append('<img style="max-width:80px;max-height:60px;border-radius:4px;border:1px solid #dee2e6;">'); preview.find('img').attr('src', e.target.result); preview.show(); };
                reader.readAsDataURL(file);
            }
        });

        $('#pk_edit_id').val(id);
        $('#btn_pk_submit').html('<i class="fa-solid fa-rotate me-2"></i>UPDATE (REWORK)').css('background', '#997404');
        showToast('warning', 'Mode Rework: item NG bisa diedit, item lain terkunci. Ganti ke Rework setelah diperbaiki.');
        $('html, body').animate({ scrollTop: $('#form-pk').offset().top - 80 }, 300);
    }, 'json').fail(function() {
        alert('Gagal menghubungi server.');
    });
}

function loadTRForRework(id) {
    switchModule('test-running');
    $.get('get_detail_approval.php', { id: id, modul: 'test_running' }, function(res) {
        if (res.status !== 'ok') { alert('Gagal memuat data: ' + res.message); return; }
        var r = res.row;
        var $form = $('#form-tr');

        function cleanNum(val) {
            if (val === null || val === undefined || val === '') return '';
            var s = String(val).trim();
            if (/^-?\d+(\.\d+)?$/.test(s)) {
                var n = parseFloat(s);
                return isNaN(n) ? s : String(n);
            }
            return s;
        }

        // Isi semua field TAPI JANGAN dikunci - operator boleh edit ulang item yang NG jadi Rework
        $.each(r, function(key, val) {
            var $field = $form.find('[name="' + key + '"]');
            if ($field.length === 0) return;
            var type = ($field.attr('type') || '').toLowerCase();
            if (type === 'file') return;
            // Field yang memang default-nya selalu readonly (bukan hasil edit) dibiarkan apa adanya
            if ($field.prop('readonly') && $field.hasClass && $field.attr('id') && ['cont_power','max_power','lbl_hi_idle','fic_standard'].indexOf($field.attr('id')) !== -1) {
                $field.val(cleanNum(val));
                return;
            }
            $field.val(cleanNum(val));
        });

        // Engine No. DIKUNCI - nggak boleh diubah/dihapus pas mode rework, soalnya update-nya
        // nempel ke record yang SAMA berdasarkan id + engine_no.
        $form.find('input[name="engine_no"]').prop('readonly', true).css({ background: '#f7f7f7', color: '#666' });

        // Engine Model & Bench Test juga DIKUNCI pas mode rework (bukan data ukur, tapi
        // tetap nggak boleh diubah - ganti model di tengah rework bisa bikin standard-nya
        // salah baca). Pakai lock visual doang (pointer-events:none), BUKAN attribute
        // disabled, biar value-nya tetap ikut kekirim pas submit.
        $form.find('select[name="engine_model"], select[name="bench_test"]')
             .css({ 'pointer-events': 'none', background: '#f0f0f0', opacity: '0.75' })
             .attr('tabindex', '-1');

        // PENTING: field engine_model di atas diisi TANPA trigger('change'), jadi opsi "Not Use"
        // (khusus model EJ/LE/120) nggak otomatis nambah ke dropdown Assembly/Function of Component.
        // Panggil manual di sini, SEBELUM checklist di bawah ini nyoba nge-set value dropdownnya.
        if (typeof updateAssemblyNotUseOptions === 'function') {
            updateAssemblyNotUseOptions(r.engine_model);
        }

        // Kunci SEMUA field data (angka/teks) secara default (readonly) pas mode rework.
        // Buka HANYA yang otomatis kedeteksi NG (di luar rentang Standard). Field yang
        // nggak punya Standard sama sekali (misal Intake/Exhaust Pressure, NOx, CO, dst)
        // TETAP TERKUNCI selamanya di mode rework - nggak ada cara otomatis nentuin NG
        // buat field itu, jadi aman dikunci daripada nggak sengaja keubah.
        function applyTRReworkLocks() {
            ALL_TR_DATA_FIELDS.forEach(function(name) {
                var $field = $form.find('[name="' + name + '"]');
                if ($field.length === 0) return;
                // Field yang nggak ada di TR_FIELD_STD_LABEL/STATIC otomatis nggak pernah NG
                // (isTRFieldOutOfRange return false kalau standard-nya nggak kebaca) - jadi tetap terkunci.
                var isNG = isTRFieldOutOfRange(name, $field.val());
                if (isNG) {
                    $field.prop('readonly', false).css({ background: '#fff5f5', color: '', 'pointer-events': '', opacity: '', 'border-color': '#dc3545' });
                } else {
                    $field.prop('readonly', true).css({ background: '#f0f0f0', color: '#666', 'pointer-events': 'none', opacity: '0.75', 'border-color': '' });
                }
            });
        }

        // Isi dropdown checklist dengan jawaban TERSIMPAN. Item yang UDAH OK/lolos dikunci
        // (dipertahankan apa adanya, nggak boleh diutak-atik), cuma item yang BERMASALAH
        // (NG, atau "Yes" khusus Leakage Check) yang boleh diedit jadi "Rework".
        if (res.checklist && res.checklist.length > 0) {
            $form.find('select[name="chk_val[]"]').each(function() {
                var $sel = $(this);
                var $wrap = $sel.closest('.chk-item-wrap');
                var itemName = $wrap.find('input[name="chk_item[]"]').val();
                var type     = $wrap.find('input[name="chk_type[]"]').val();
                var match = res.checklist.find(function(c) { return c.item_name === itemName; });
                if (!match) return;

                $sel.val(match.jawaban);
                var $note = $wrap.find('.chk-repair-note');
                if (match.repair_note) $note.val(match.repair_note);

                var isProblem = (type === 'Leakage Check') ? (match.jawaban === 'Yes') : (match.jawaban === 'NG');
                if (isProblem) {
                    // Item bermasalah - opsi "Rework" cuma ditambahin di sini (mode rework),
                    // nggak ada di dropdown submit normal, biar operator fokus ke yang emang perlu.
                    if ($sel.find('option[value="Rework"]').length === 0) {
                        $sel.append('<option value="Rework" style="color:#e0a800;">Rework</option>');
                    }
                    $sel.val(match.jawaban);
                    // Item bermasalah - boleh diedit, tinggal ganti ke Rework setelah diperbaiki
                    $note.prop('readonly', false).css('background', '').show();
                } else {
                    // Item udah OK/lolos dari awal - dikunci, operator fokus ke yang NG aja
                    $sel.css({ 'pointer-events': 'none', background: '#f0f0f0', opacity: '0.7' }).attr('tabindex', '-1');
                    if (match.repair_note) $note.prop('readonly', true).css('background', '#f7f7f7').show();
                }
            });
        }

        // Preview foto lama (kalau operator nggak upload ulang, foto lama otomatis dipertahankan di server)
        if (res.foto && res.foto.length > 0) {
            for (var fi = 0; fi < 3; fi++) {
                var src = res.foto[fi];
                var $preview = $('#preview_foto_engine_' + (fi + 1));
                if (src) { $preview.find('img').attr('src', src); $preview.show(); }
                else { $preview.hide().find('img').attr('src', ''); }
            }
        }

        // Muat label standar sesuai model, BARU setelah itu jalanin deteksi NG otomatis
        // (soalnya deteksinya butuh baca teks Standard yang baru di-load ini).
        if (r.engine_model) {
            $.ajax({
                url: 'ambil_master_spec.php', type: 'POST', data: { engine_model: r.engine_model }, dataType: 'json',
                success: function(spec) {
                    $('#std_output_lbl').text(spec.output || '-');
                    $('#std_torque_lbl').text(spec.torque || '-');
                    $('#std_load_lbl').text(spec.load || '-');
                    $('#std_fuel_mm3_lbl').text(spec.fuel_mm3 || '-');
                    $('#std_fuel_gkwh_lbl').text(spec.fuel_gkwh || '-');
                    $('#std_sd_lbl').text(spec.sd_bsu || '-');
                    $('#lbl_ex_r1').text(spec.exhaust || '-');
                    $('#lbl_oil_r1').text(spec.oil_temp || '-');
                    $('#lbl_lo_r1').text(spec.lo || '-');
                    $('#std_correct_co_lbl').text(spec.correct_co || '-');
                    $('#lbl_speed1').text(spec.speed1 || '-');
                    $('#lbl_speed2').text(spec.speed2 || '-');
                    $('#lbl_speed3').text(spec.speed3 || '-');
                    applyTRReworkLocks();
                }
            });
        } else {
            applyTRReworkLocks();
        }

        $('#tr_edit_id').val(id);
        $form.find('.btn-submit-tr').html('<i class="fa-solid fa-rotate me-2"></i>UPDATE DATA (REWORK)').css('background', '#997404');
        showToast('warning', 'Mode Rework: edit item yang NG jadi Rework, lalu Update.');
        $('html, body').animate({ scrollTop: $form.offset().top - 80 }, 300);
    }, 'json').fail(function() {
        alert('Gagal menghubungi server.');
    });
}

function searchTRResult() {
    var engine_no = $('#search_tr_engine_no').val().trim();
    if (!engine_no) { alert('Ketik Engine No. terlebih dahulu!'); return; }
    var resultDiv = $('#tr_search_result');
    resultDiv.html('<div class="text-center py-3"><div class="spinner-border spinner-border-sm" style="color:#1a3a5c;"></div> Mencari...</div>').show();
    $.ajax({
        url: 'get_detail_approval.php',
        type: 'POST',
        data: { engine_no: engine_no },
        dataType: 'json',
        success: function(res) {
            if (res.status !== 'ok') {
                resultDiv.html('<div class="alert alert-warning mb-0"><i class="fa-solid fa-circle-info me-2"></i>' + (res.message || 'Data tidak ditemukan.') + '</div>');
                return;
            }
            var r = res.row;
            var $form = $('#form-tr');

            // Kolom DECIMAL di MySQL selalu balik dengan nol di belakang koma sesuai scale-nya
            // (mis. decimal(4,2) -> "1.00"). Fungsi ini membersihkannya jadi angka bersih tanpa
            // mengubah field yang isinya teks campuran (mis. "4.8 kW/2600 rpm", "17.7°±0.7").
            function cleanNum(val) {
                if (val === null || val === undefined || val === '') return '';
                var s = String(val).trim();
                if (/^-?\d+(\.\d+)?$/.test(s)) {
                    var n = parseFloat(s);
                    return isNaN(n) ? s : String(n);
                }
                return s;
            }

            // Isi field form TR asli satu-satu berdasarkan attribute name, lalu kunci jadi readonly
            $.each(r, function(key, val) {
                var $field = $form.find('[name="' + key + '"]');
                if ($field.length === 0) return; // field ini tidak ada di form (mis. id, created_at)
                var tag = $field.prop('tagName');
                var type = ($field.attr('type') || '').toLowerCase();
                if (type === 'file') return; // foto tidak bisa diisi ulang lewat JS

                $field.val(cleanNum(val));
                if (tag === 'SELECT') {
                    $field.prop('disabled', true);
                    $field.addClass('tr-lookup-locked').css({ background: '#f7f7f7', color: '#666', opacity: '1', pointerEvents: 'none' });
                } else {
                    $field.prop('readonly', true);
                    $field.addClass('tr-lookup-locked').css({ background: '#f7f7f7', color: '#666' });
                }
            });

            // Isi + kunci dropdown checklist (Leakage/Assembly/Function of Component)
            // dengan mencocokkan hidden chk_item[] ke item_name di data checklist hasil lookup
            if (res.checklist && res.checklist.length > 0) {
                $form.find('select[name="chk_val[]"]').each(function() {
                    var $sel = $(this);
                    var $wrap = $sel.closest('.chk-item-wrap');
                    var itemName = $wrap.find('input[name="chk_item[]"]').val();
                    var match = res.checklist.find(function(c) { return c.item_name === itemName; });
                    if (match) {
                        $sel.val(match.jawaban);
                        var $note = $wrap.find('.chk-repair-note');
                        if (match.repair_note) { $note.val(match.repair_note).prop('readonly', true).show(); }
                    }
                    $sel.prop('disabled', true).addClass('tr-lookup-locked').css({ background: '#f7f7f7', color: '#666', opacity: '1', pointerEvents: 'none' });
                });
            }

            // Tampilkan foto engine (base64) di preview, tanpa mengisi input file asli (dibatasi browser demi keamanan)
            if (res.foto && res.foto.length > 0) {
                for (var fi = 0; fi < 3; fi++) {
                    var src = res.foto[fi];
                    var $preview = $('#preview_foto_engine_' + (fi + 1));
                    if (src) {
                        $preview.find('img').attr('src', src);
                        $preview.show();
                    } else {
                        $preview.hide().find('img').attr('src', '');
                    }
                    // Tandai input file sebagai bagian dari mode lookup (visual saja, file input tidak bisa di-lock isinya)
                    $form.find('#foto_engine_' + (fi + 1)).prop('disabled', true).addClass('tr-lookup-locked').css({ opacity: '0.6' });
                }
            }

            // Isi label standar dari master spec (Output/Torque/Load/Fuel/Sd/Exhaust/Oil Temp/LO/Correct CO/Speed)
            // sesuai engine_model hasil lookup. TIDAK menimpa cont_power/max_power/hi_idle_std/fic_standard
            // karena nilai-nilai itu sudah benar dari data TR yang tersimpan (ground truth saat test dilakukan).
            if (r.engine_model) {
                $.ajax({
                    url: 'ambil_master_spec.php',
                    type: 'POST',
                    data: { engine_model: r.engine_model },
                    dataType: 'json',
                    success: function(spec) {
                        $('#std_output_lbl').text(spec.output || '-');
                        $('#std_torque_lbl').text(spec.torque || '-');
                        $('#std_load_lbl').text(spec.load || '-');
                        $('#std_fuel_mm3_lbl').text(spec.fuel_mm3 || '-');
                        $('#std_fuel_gkwh_lbl').text(spec.fuel_gkwh || '-');
                        $('#std_sd_lbl').text(spec.sd_bsu || '-');
                        $('#lbl_ex_r1').text(spec.exhaust || '-');
                        $('#lbl_oil_r1').text(spec.oil_temp || '-');
                        $('#lbl_lo_r1').text(spec.lo || '-');
                        $('#std_correct_co_lbl').text(spec.correct_co || '-');
                        $('#lbl_speed1').text(spec.speed1 || '-');
                        $('#lbl_speed2').text(spec.speed2 || '-');
                        $('#lbl_speed3').text(spec.speed3 || '-');
                    }
                });
            }

            // Tandai form dalam mode lookup + kunci tombol submit
            $form.addClass('tr-lookup-mode');
            $form.find('.btn-submit-tr').prop('disabled', true).html('<i class="fa-solid fa-lock me-2"></i>MODE LIHAT - DATA SUDAH TERSIMPAN');

            // Scroll ke form biar user langsung lihat hasilnya
            $('html, body').animate({ scrollTop: $form.offset().top - 80 }, 300);

            // Status approval + checklist tetap ditampilkan di bawah kolom pencarian
            var statusColor = res.approved ? '#198754' : '#ffc107';
            var statusText = res.approved ? '✓ Sudah Approved Foreman' : '⏳ Belum Approved';
            var html = '<div class="alert alert-success mb-2 py-2"><i class="fa-solid fa-circle-check me-2"></i>Data Test Running untuk Engine No. <b>' + r.engine_no + '</b> sudah diisikan ke form di atas (mode lihat, tidak bisa diedit).</div>';
            html += '<div class="mb-2 p-2 rounded" style="background:#f8f9fa;font-size:12px;">';
            html += '<span class="fw-bold" style="color:' + statusColor + ';">' + statusText + '</span>';
            html += '</div>';
            resultDiv.html(html);
        },
        error: function() {
            resultDiv.html('<div class="alert alert-danger mb-0">Gagal menghubungi server.</div>');
        }
    });
}

function clearTRSearch() {
    $('#search_tr_engine_no').val('');
    $('#tr_search_result').hide().html('');

    // Kembalikan form TR ke kondisi form baru (kosong, bisa diisi lagi)
    var $form = $('#form-tr');
    $form.removeClass('tr-lookup-mode');
    $form[0].reset();

    // Buka kunci SEMUA field yang ditandai locked pas mode lookup (pakai class marker, bukan cocokin teks CSS,
    // supaya nggak gagal kalau browser menormalkan warna hex jadi rgb()).
    $form.find('.tr-lookup-locked').each(function() {
        var $f = $(this);
        $f.prop('readonly', false).prop('disabled', false)
          .removeClass('tr-lookup-locked')
          .css({ background: '', color: '', opacity: '', pointerEvents: '' });
    });

    // Jaga-jaga: pastikan semua input/select lain (di luar yang locked) juga nggak ada sisa readonly/disabled
    $form.find('input, select').each(function() {
        var $f = $(this);
        var type = ($f.attr('type') || '').toLowerCase();
        if (type === 'file') return;
        $f.prop('readonly', false).prop('disabled', false);
    });

    // Buka kunci visual checklist item yang dikunci pas mode rework (item yang udah OK)
    $form.find('select[name="chk_val[]"]').css({ 'pointer-events': '', background: '', opacity: '' }).removeAttr('tabindex');
    $form.find('.chk-repair-note').prop('readonly', false).css('background', '').hide().val('');

    // Buka kunci visual field data yang sempat dikunci pas mode rework, bersihin
    // juga tanda border merah NG (kalau ada dari deteksi otomatis)
    ALL_TR_DATA_FIELDS.forEach(function(name) {
        $form.find('[name="' + name + '"]')
             .prop('readonly', false)
             .css({ background: '', color: '', 'pointer-events': '', opacity: '', 'border-color': '' });
    });
    $form.find('select[name="engine_model"], select[name="bench_test"]')
         .css({ 'pointer-events': '', background: '', opacity: '' }).removeAttr('tabindex');

    // Sembunyikan & kosongkan preview foto (bukan form field, tidak ikut ter-reset otomatis)
    for (var fi = 1; fi <= 3; fi++) {
        $('#preview_foto_engine_' + fi).hide().find('img').attr('src', '');
    }

    // Kembalikan label standar master spec ke placeholder '-' (bukan form field, tidak ikut ter-reset otomatis)
    $('#std_output_lbl, #std_torque_lbl, #std_load_lbl, #std_fuel_mm3_lbl, #std_fuel_gkwh_lbl, #std_sd_lbl, #lbl_ex_r1, #lbl_oil_r1, #lbl_lo_r1, #std_correct_co_lbl, #lbl_speed1, #lbl_speed2, #lbl_speed3').text('-');

    // Field yang memang defaultnya readonly-by-design (bukan hasil lookup) dikunci lagi sesuai desain form aslinya
    $form.find('input[name="test_name"], input[name="operator_name"], input[name="lube_oil"], input[name="fuel_type"], input#cont_power, input#max_power, input#lbl_hi_idle, input#fic_standard')
         .prop('readonly', true).css({ background: '#f7f7f7', color: '#666' });
    // operator_name diisi ulang otomatis sesuai user yang sedang login (bukan dikosongkan)
    <?php if ($op_area_tr): ?>
    $form.find('input[name="operator_name"]').val(<?php echo json_encode($_SESSION['nama_lengkap']); ?>);
    <?php endif; ?>
    $('#tr_edit_id').val('');
    $form.find('.btn-submit-tr').prop('disabled', false).css('background', '').html('<i class="fa-solid fa-paper-plane me-2"></i>SIMPAN DATA TEST RUN');
}

// Enter key untuk search
$(document).on('keypress', '#search_tr_engine_no', function(e) {
    if (e.which === 13) searchTRResult();
});

// Preview foto engine 1, 2, 3
$(document).on('change', '.foto-engine-input', function(){
    var file = this.files[0]; var prevId = '#' + $(this).data('preview');
    if (file) { var reader = new FileReader(); reader.onload = function(e) { $(prevId).find('img').attr('src', e.target.result); $(prevId).show(); }; reader.readAsDataURL(file); } else { $(prevId).hide(); }
});

<?php endif; ?>
</script>
</body>
</html>