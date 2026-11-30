-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: db_qc
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `approvals`
--

DROP TABLE IF EXISTS `approvals`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `approvals` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `test_run_id` int(11) DEFAULT NULL,
  `stage` enum('Test_Running','Final_Inspection','Packing') DEFAULT NULL,
  `role` enum('Foreman','Supervisor','Asst_Manager') DEFAULT NULL,
  `approved_by` varchar(50) DEFAULT NULL,
  `status` varchar(20) DEFAULT 'approved',
  `rejection_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `test_run_id` (`test_run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `checklist`
--

DROP TABLE IF EXISTS `checklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `checklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_test_run` int(11) DEFAULT NULL,
  `engine_no` varchar(50) DEFAULT NULL,
  `kategori` varchar(50) DEFAULT NULL,
  `item_name` varchar(100) DEFAULT NULL,
  `jawaban` varchar(10) DEFAULT NULL,
  `repair_note` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `final_inspection_checklist`
--

DROP TABLE IF EXISTS `final_inspection_checklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `final_inspection_checklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `fi_id` int(11) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `parameter` text DEFAULT NULL,
  `foto_group` int(11) DEFAULT NULL,
  `result` varchar(10) DEFAULT 'OK',
  `repair_note` text DEFAULT NULL,
  `foto_path` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fi_id` (`fi_id`),
  CONSTRAINT `final_inspection_checklist_ibfk_1` FOREIGN KEY (`fi_id`) REFERENCES `final_inspection_data` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `final_inspection_data`
--

DROP TABLE IF EXISTS `final_inspection_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `final_inspection_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `engine_no` varchar(50) NOT NULL,
  `engine_model` varchar(50) DEFAULT NULL,
  `operator_name` varchar(100) DEFAULT NULL,
  `inspect_date` date DEFAULT NULL,
  `noted` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_reworked` tinyint(1) NOT NULL DEFAULT 0,
  `reworked_by` varchar(100) DEFAULT NULL,
  `reworked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `master_engine_spec`
--

DROP TABLE IF EXISTS `master_engine_spec`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `master_engine_spec` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `engine_model` varchar(50) NOT NULL,
  `main_data` varchar(100) DEFAULT NULL,
  `standard` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `master_final_inspection`
--

DROP TABLE IF EXISTS `master_final_inspection`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `master_final_inspection` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `engine_model` varchar(50) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `foto_group` int(11) NOT NULL DEFAULT 0,
  `item_name` varchar(255) NOT NULL,
  `parameter` text DEFAULT NULL,
  `lokasi` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `master_packing`
--

DROP TABLE IF EXISTS `master_packing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `master_packing` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_name` varchar(255) NOT NULL,
  `parameter` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `master_visual_checklist`
--

DROP TABLE IF EXISTS `master_visual_checklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `master_visual_checklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `visual_inspection` varchar(100) DEFAULT NULL,
  `item_checking` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `packing_checklist`
--

DROP TABLE IF EXISTS `packing_checklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `packing_checklist` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pack_id` int(11) NOT NULL,
  `item_name` varchar(255) DEFAULT NULL,
  `parameter` text DEFAULT NULL,
  `result` varchar(10) DEFAULT 'OK',
  `repair_note` text DEFAULT NULL,
  `foto_path` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `pack_id` (`pack_id`),
  CONSTRAINT `packing_checklist_ibfk_1` FOREIGN KEY (`pack_id`) REFERENCES `packing_data` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `packing_data`
--

DROP TABLE IF EXISTS `packing_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `packing_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `engine_no` varchar(50) NOT NULL,
  `engine_model` varchar(50) DEFAULT NULL,
  `operator_name` varchar(100) DEFAULT NULL,
  `dicatat_oleh` varchar(100) DEFAULT NULL,
  `pack_date` date DEFAULT NULL,
  `noted` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_reworked` tinyint(1) NOT NULL DEFAULT 0,
  `reworked_by` varchar(100) DEFAULT NULL,
  `reworked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `password_reset`
--

DROP TABLE IF EXISTS `password_reset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_user` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `ip` varchar(45) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_token_hash` (`token_hash`),
  KEY `idx_user_created` (`id_user`,`created_at`),
  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `result_test_run`
--

DROP TABLE IF EXISTS `result_test_run`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_test_run` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `engine_no` varchar(50) NOT NULL,
  `cont_power` varchar(50) DEFAULT NULL,
  `max_power` varchar(50) DEFAULT NULL,
  `hi_idle_std` varchar(50) DEFAULT NULL,
  `test_name` varchar(50) DEFAULT NULL,
  `engine_model` varchar(50) DEFAULT NULL,
  `bench_test` varchar(50) DEFAULT NULL,
  `test_date` date DEFAULT NULL,
  `operator_name` varchar(100) DEFAULT NULL,
  `lube_oil` varchar(100) DEFAULT NULL,
  `fuel_type` varchar(20) DEFAULT 'B0',
  `fuel_sp_gravity` decimal(5,3) DEFAULT NULL,
  `dry_temp` decimal(4,1) DEFAULT NULL,
  `wet_temp` decimal(4,1) DEFAULT NULL,
  `atmosphere_press` decimal(5,1) DEFAULT NULL,
  `limiter_actual` varchar(20) DEFAULT NULL,
  `limiter_after_set` varchar(20) DEFAULT NULL,
  `hi_idle_actual` int(11) DEFAULT NULL,
  `eng_speed_max` int(11) DEFAULT NULL,
  `eng_speed_min` int(11) DEFAULT NULL,
  `r1_actual_nm` decimal(5,2) DEFAULT NULL,
  `r1_corrected_kw` decimal(4,2) DEFAULT NULL,
  `r1_torque_nm` decimal(4,2) DEFAULT NULL,
  `r1_load_kgm` decimal(4,2) DEFAULT NULL,
  `r1_fuel_cc_30sec` decimal(4,1) DEFAULT NULL,
  `r1_fuel_mm3_st` decimal(4,1) DEFAULT NULL,
  `r1_fuel_g_kwh` decimal(5,1) DEFAULT NULL,
  `r1_sd_bsu` decimal(3,1) DEFAULT NULL,
  `r1_temp_exhaust` int(11) DEFAULT NULL,
  `r1_temp_oil` int(11) DEFAULT NULL,
  `r1_lo_press` decimal(4,3) DEFAULT NULL,
  `r1_intake_press` decimal(4,2) DEFAULT NULL,
  `r1_exhaust_press` decimal(4,2) DEFAULT NULL,
  `r1_nox` int(11) DEFAULT NULL,
  `r1_co` int(11) DEFAULT NULL,
  `r1_co2` decimal(4,2) DEFAULT NULL,
  `r1_o2` decimal(4,2) DEFAULT NULL,
  `r2_actual_nm` decimal(5,2) DEFAULT NULL,
  `r2_corrected_kw` decimal(4,2) DEFAULT NULL,
  `r2_temp_exhaust` int(11) DEFAULT NULL,
  `r2_lo_press` decimal(4,3) DEFAULT NULL,
  `r2_intake_press` decimal(4,2) DEFAULT NULL,
  `r2_exhaust_press` decimal(4,2) DEFAULT NULL,
  `r2_nox` int(11) DEFAULT NULL,
  `r2_co` int(11) DEFAULT NULL,
  `r2_co2` decimal(4,2) DEFAULT NULL,
  `r2_o2` decimal(4,2) DEFAULT NULL,
  `r2_correct_co` int(11) DEFAULT NULL,
  `r3_torque_nm` decimal(4,2) DEFAULT NULL,
  `r3_coolant_temp` int(11) DEFAULT NULL,
  `r3_current_glow` decimal(4,2) DEFAULT NULL,
  `r3_current_wire` decimal(4,2) DEFAULT NULL,
  `r3_torque_switch_lo` int(11) DEFAULT NULL,
  `r3_torque_pipe_air` int(11) DEFAULT NULL,
  `r3_torque_bolt_cw` int(11) DEFAULT NULL,
  `r3_torque_injection_injector` decimal(10,2) DEFAULT 0.00,
  `r3_torque_injection_fop` decimal(10,2) DEFAULT 0.00,
  `r3_torque_nut_joint` int(11) DEFAULT NULL,
  `correction_alpha` decimal(5,3) DEFAULT NULL,
  `correction_beta` decimal(5,3) DEFAULT NULL,
  `blow_by` decimal(4,2) DEFAULT NULL,
  `min_eng_speed_lo` int(11) DEFAULT NULL,
  `pulley_distance` int(11) DEFAULT NULL,
  `fic_standard` varchar(30) DEFAULT NULL,
  `fic_actual_left` decimal(5,2) DEFAULT NULL,
  `fic_actual_right` decimal(5,2) DEFAULT NULL,
  `fic_before_test_left` decimal(5,2) DEFAULT NULL,
  `fic_before_test_right` decimal(5,2) DEFAULT NULL,
  `fic_after_test_left` decimal(5,2) DEFAULT NULL,
  `fic_after_test_right` decimal(5,2) DEFAULT NULL,
  `belt_tension_left` int(11) DEFAULT NULL,
  `belt_tension_right` int(11) DEFAULT NULL,
  `noted` text DEFAULT NULL,
  `foto_engine_1` varchar(255) DEFAULT NULL,
  `foto_engine_2` varchar(255) DEFAULT NULL,
  `foto_engine_3` varchar(255) DEFAULT NULL,
  `operator_test` varchar(100) DEFAULT NULL,
  `foreman_name` varchar(100) DEFAULT NULL,
  `judgement_status` varchar(10) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `is_reworked` tinyint(1) NOT NULL DEFAULT 0,
  `reworked_by` varchar(100) DEFAULT NULL,
  `reworked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `engine_no` (`engine_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id_user` int(11) NOT NULL AUTO_INCREMENT,
  `NIK` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `role` enum('operator_test','operator_final_inspection','operator_packing','foreman','supervisor','assistant_manager','manager','admin_sistem') NOT NULL,
  `level_akses` enum('superadmin','admin','user') NOT NULL DEFAULT 'user',
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `NIK` (`NIK`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'db_qc'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed
