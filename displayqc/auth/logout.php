<?php
// Keluar dari E-Display lalu dari portal QC Yadin (semua modul ikut keluar)
session_start();
session_destroy();
header("Location: ../../portal/logout.php");
exit;
