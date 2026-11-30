<?php
// Contoh shared/config.php QC Yadin.
// Salin menjadi shared/config.php lalu isi di server. JANGAN commit config.php ke Git.
return [
    // Database akun gabungan (dipakai portal login + kedua modul)
    'db_user' => [
        'host' => 'localhost',
        'user' => 'root',
        'pass' => '',
        'name' => 'db_qc_user',
    ],
];
