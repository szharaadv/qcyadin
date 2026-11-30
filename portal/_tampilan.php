<?php
/** Kerangka tampilan halaman portal (kartu di tengah layar, tema maroon QC). */
function qy_kepala(string $judul): void { ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo qy_e($judul); ?> — QC Yadin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --maroon: #7B1D1D; --maroon-dk: #5a1414; --maroon-lt: #a83232; }
        body { min-height: 100vh; margin: 0; font-family: 'Segoe UI', sans-serif;
               background: linear-gradient(135deg, var(--maroon-dk) 0%, var(--maroon) 55%, var(--maroon-lt) 100%);
               display: flex; align-items: center; justify-content: center; padding: 24px; }
        .qy-kartu { background: #fff; border-radius: 16px; box-shadow: 0 12px 40px rgba(0,0,0,.25); width: 100%; max-width: 420px; padding: 32px; }
        .qy-kartu.lebar { max-width: 760px; }
        .qy-logo { width: 52px; height: 52px; border-radius: 14px; background: var(--maroon); color: #fff;
                   display: flex; align-items: center; justify-content: center; font-size: 22px; margin: 0 auto 12px; }
        .qy-judul { text-align: center; font-weight: 800; letter-spacing: 1px; color: #2b2b2b; margin: 0; }
        .qy-sub { text-align: center; color: #888; font-size: 13px; margin-bottom: 22px; }
        .btn-qy { background: var(--maroon); color: #fff; font-weight: 700; border: none; }
        .btn-qy:hover { background: var(--maroon-dk); color: #fff; }
        .qy-app { display: block; border: 2px solid #eee; border-radius: 14px; padding: 22px; text-decoration: none; color: inherit;
                  transition: all .15s; height: 100%; }
        .qy-app:hover { border-color: var(--maroon); box-shadow: 0 6px 18px rgba(123,29,29,.15); transform: translateY(-2px); color: inherit; }
        .qy-app .ikon { width: 48px; height: 48px; border-radius: 12px; background: #f5e6e6; color: var(--maroon);
                        display: flex; align-items: center; justify-content: center; font-size: 22px; margin-bottom: 12px; }
        .qy-app .nama { font-weight: 800; font-size: 17px; color: #2b2b2b; }
        .qy-app .desc { font-size: 12.5px; color: #777; margin: 4px 0 10px; }
        .qy-app .peran { font-size: 11px; font-weight: 700; color: var(--maroon); background: #f5e6e6; border-radius: 999px; padding: 3px 10px; }
        .qy-kaki { text-align: center; font-size: 11px; color: #aaa; margin-top: 20px; }
    </style>
</head>
<body>
<?php }

function qy_kaki(): void { ?>
</body>
</html>
<?php }

/** Label jabatan/role untuk ditampilkan di kartu aplikasi. */
function qy_label_peran(string $app, string $jabatan): string {
    $qc = ['operator_test' => 'Operator Test Running', 'operator_final_inspection' => 'Operator Final Inspection',
           'operator_packing' => 'Operator Packing', 'foreman' => 'Foreman', 'supervisor' => 'Supervisor',
           'assistant_manager' => 'Assistant Manager', 'manager' => 'Manager', 'admin_sistem' => 'Admin Sistem'];
    $ed = ['admin' => 'Manager', 'foreman' => 'Foreman', 'qc' => 'QC Staff', 'operator' => 'Operator'];
    $map = $app === 'displayqc' ? $ed : $qc;
    return $map[$jabatan] ?? ucwords(str_replace('_', ' ', $jabatan));
}
