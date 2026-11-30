<?php
// Keluar dari QC Product lalu dari portal QC Yadin (semua modul ikut keluar)
session_start();
session_destroy();
header("location:../portal/logout.php");
exit();
