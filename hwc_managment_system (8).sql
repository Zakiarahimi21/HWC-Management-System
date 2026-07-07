-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 16, 2026 at 04:25 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `hwc_managment_system`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `GetDoctorStats` (IN `p_doctor_id` INT)   BEGIN 
    SELECT 
        (SELECT COUNT(*) FROM appointment_records WHERE doctor_id = p_doctor_id AND appointment_date = CURDATE() AND status IN ('approved', 'completed')) as today_appointments,
        (SELECT COUNT(*) FROM appointment_records WHERE doctor_id = p_doctor_id AND status = 'pending') as pending_appointments,
        (SELECT COUNT(DISTINCT patient_id) FROM appointment_records WHERE doctor_id = p_doctor_id AND status = 'completed') as total_patients,
        (SELECT COUNT(*) FROM prescription_records WHERE doctor_id = p_doctor_id) as prescriptions_written,
        (SELECT COUNT(*) FROM lab_records WHERE requested_by = p_doctor_id AND status = 'pending') as pending_lab_tests;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `GetPatientMedicalHistory` (IN `p_patient_medical_id` VARCHAR(50))   BEGIN
    DECLARE v_patient_id INT;
    SELECT id INTO v_patient_id FROM patients WHERE patient_id = p_patient_medical_id;
    IF v_patient_id IS NOT NULL THEN
        SELECT 'Clinical Examinations' as record_type, examination_date as date,
               CONCAT('BP: ', blood_pressure, ' | HR: ', heart_rate, ' | Temp: ', temperature, '°C') as details,
               diagnosis as findings, notes as remarks
        FROM clinical_examinations WHERE patient_id = v_patient_id
        UNION ALL
        SELECT 'Prescriptions' as record_type, created_at as date,
               CONCAT(medication, ' - ', dosage) as details, diagnosis as findings, instructions as remarks
        FROM prescription_records WHERE patient_id = v_patient_id
        UNION ALL
        SELECT 'Lab Tests' as record_type, test_date as date,
               test_name as details, result as findings,
               CONCAT('Status: ', status, IF(notes IS NOT NULL, CONCAT(' | Notes: ', notes), '')) as remarks
        FROM lab_records WHERE patient_id = v_patient_id
        ORDER BY date DESC;
    ELSE
        SELECT 'Patient not found' as message;
    END IF;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `admin_records`
--

CREATE TABLE `admin_records` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `record_type` enum('user_management','appointment','inventory','financial','contact') NOT NULL DEFAULT 'user_management',
  `description` text NOT NULL,
  `record_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_records`
--

INSERT INTO `admin_records` (`id`, `admin_id`, `record_type`, `description`, `record_date`, `created_at`) VALUES
(1, 1, 'user_management', 'System initialized with users', '2026-03-28', '2026-03-28 06:22:07'),
(2, 1, 'inventory', 'Initial inventory items added', '2026-03-28', '2026-03-28 06:22:07'),
(3, 1, 'appointment', 'Sample appointments created', '2026-03-28', '2026-03-28 06:22:07'),
(4, 1, 'financial', 'Added financial record: expense - $100', '2026-04-01', '2026-04-01 14:40:29'),
(5, NULL, 'contact', 'Medical Report Request - Patient ID: 1, Type: Medical History, Reason: health', '2026-04-03', '2026-04-03 14:08:47');

-- --------------------------------------------------------

--
-- Table structure for table `appointment_records`
--

CREATE TABLE `appointment_records` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `status` enum('pending','approved','rejected','completed','cancelled') NOT NULL DEFAULT 'pending',
  `reason` text DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `rejection_reason` text DEFAULT NULL,
  `cancellation_reason` text DEFAULT NULL,
  `cancelled_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `appointment_records`
--

INSERT INTO `appointment_records` (`id`, `patient_id`, `patient_identifier`, `doctor_id`, `appointment_date`, `appointment_time`, `status`, `reason`, `approved_by`, `rejection_reason`, `cancellation_reason`, `cancelled_by`, `created_at`, `updated_at`) VALUES
(1, 1, 'PAT20240001', 2, '2026-03-28', '10:00:00', 'cancelled', 'Regular checkup and consultation', NULL, NULL, 'feeling well now', 7, '2026-03-28 06:22:07', '2026-04-05 04:38:23'),
(2, 2, 'PAT20240002', 3, '2026-03-29', '14:30:00', 'approved', 'Fever, cough, and fatigue', 3, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 06:37:43'),
(3, 3, 'PAT20240003', 4, '2026-03-30', '11:00:00', 'approved', 'Follow-up for asthma management', NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 04:38:23'),
(4, 1, 'PAT20240001', 3, '2026-03-21', '09:00:00', 'completed', 'Annual physical examination', NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 04:38:23'),
(5, 1, 'PAT20240001', 2, '2026-04-03', '09:05:00', 'cancelled', 'Asthma', 2, NULL, 'No more needed', 7, '2026-04-03 14:05:46', '2026-04-06 09:39:42'),
(6, 7, 'STU20260013', 4, '2026-04-07', '11:54:00', 'cancelled', '', NULL, NULL, 'feeling well', 13, '2026-04-05 04:54:43', '2026-04-05 04:54:57'),
(7, 6, 'STU20260012', 2, '2026-04-05', '12:12:00', 'completed', 'flue', 2, NULL, NULL, NULL, '2026-04-05 06:13:14', '2026-04-05 06:30:48'),
(8, 6, 'STU20260012', 3, '2026-04-05', '12:36:00', 'cancelled', 'flue', 3, NULL, 'not available', 3, '2026-04-05 06:36:19', '2026-04-05 09:02:29'),
(9, 1, 'PAT20240001', 2, '2026-04-11', '14:30:00', 'pending', 'Sore throat', NULL, NULL, NULL, NULL, '2026-04-10 09:33:20', '2026-04-10 09:33:20'),
(10, 6, 'STU20260012', 2, '2026-04-11', '16:47:00', 'approved', 'flu', 2, NULL, NULL, NULL, '2026-04-10 09:47:42', '2026-04-10 09:48:33');

--
-- Triggers `appointment_records`
--
DELIMITER $$
CREATE TRIGGER `before_appointment_insert` BEFORE INSERT ON `appointment_records` FOR EACH ROW BEGIN
    DECLARE v_patient_identifier VARCHAR(50);
    SELECT patient_id INTO v_patient_identifier FROM patients WHERE id = NEW.patient_id;
    SET NEW.patient_identifier = v_patient_identifier;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `clinical_examinations`
--

CREATE TABLE `clinical_examinations` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `examination_date` date NOT NULL,
  `blood_pressure` varchar(20) DEFAULT NULL,
  `heart_rate` int(11) DEFAULT NULL,
  `temperature` decimal(4,1) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `symptoms` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `clinical_examinations`
--

INSERT INTO `clinical_examinations` (`id`, `patient_id`, `patient_identifier`, `doctor_id`, `examination_date`, `blood_pressure`, `heart_rate`, `temperature`, `weight`, `height`, `symptoms`, `diagnosis`, `notes`, `created_at`) VALUES
(1, 1, NULL, 2, '2026-03-21', '118/76', 72, 36.6, 70.50, 175.00, 'No symptoms reported', 'Healthy, no issues found', 'Routine checkup - all vitals normal', '2026-03-28 06:22:07'),
(2, 2, NULL, 3, '2026-03-25', '122/80', 78, 37.2, 65.00, 165.00, 'Mild headache, slight cough, fatigue, runny nose', 'Upper respiratory infection, mild fever', 'Prescribed rest and paracetamol', '2026-03-28 06:22:07'),
(3, 3, NULL, 4, '2026-03-18', '110/70', 68, 36.8, 68.00, 170.00, 'No active symptoms', 'Asthma - well controlled', 'Patient reports using inhaler as needed', '2026-03-28 06:22:07'),
(4, 6, NULL, 2, '2026-04-05', '', 0, 0.0, 0.00, 0.00, '', 'flue', '', '2026-04-05 06:30:48');

-- --------------------------------------------------------

--
-- Table structure for table `contact_messages`
--

CREATE TABLE `contact_messages` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `subject` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `status` enum('unread','read','replied') NOT NULL DEFAULT 'unread',
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `replied_at` timestamp NULL DEFAULT NULL,
  `replied_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `contact_messages`
--

INSERT INTO `contact_messages` (`id`, `name`, `email`, `subject`, `message`, `status`, `admin_notes`, `created_at`, `updated_at`, `replied_at`, `replied_by`) VALUES
(1, 'Zakia Rahimi', 'zakia.rahimi@auw.edu.bd', '111', '...', 'unread', NULL, '2026-04-01 07:48:01', '2026-04-01 07:48:01', NULL, NULL),
(2, 'Zakia Rahimi', 'zakia.rahimi@auw.edu.bd', '111', '...', 'unread', NULL, '2026-04-01 07:52:45', '2026-04-01 07:52:45', NULL, NULL),
(3, 'Zakia Rahimi', 'zakia.rahimi@auw.edu.bd', 'health', '111', 'unread', NULL, '2026-04-03 14:02:32', '2026-04-03 14:02:32', NULL, NULL),
(4, 'fatima', 'fatima.ibrahimi@auw.edu.bd', 'Health', 'health', 'unread', NULL, '2026-04-05 08:51:08', '2026-04-05 08:51:08', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `doctor_availability`
--

CREATE TABLE `doctor_availability` (
  `id` int(11) NOT NULL,
  `doctor_id` int(11) NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
  `start_time` time NOT NULL DEFAULT '08:00:00',
  `end_time` time NOT NULL DEFAULT '17:00:00',
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `max_appointments` int(11) DEFAULT 10
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `doctor_availability`
--

INSERT INTO `doctor_availability` (`id`, `doctor_id`, `day_of_week`, `start_time`, `end_time`, `is_available`, `max_appointments`) VALUES
(1, 2, 'Monday', '08:00:00', '17:00:00', 1, 10),
(2, 2, 'Tuesday', '08:00:00', '17:00:00', 1, 10),
(3, 2, 'Wednesday', '08:00:00', '17:00:00', 1, 10),
(4, 2, 'Thursday', '08:00:00', '17:00:00', 1, 10),
(5, 2, 'Friday', '08:00:00', '17:00:00', 1, 10),
(6, 3, 'Monday', '08:00:00', '17:00:00', 1, 10),
(7, 3, 'Tuesday', '08:00:00', '17:00:00', 1, 10),
(8, 3, 'Wednesday', '08:00:00', '17:00:00', 1, 10),
(9, 3, 'Thursday', '08:00:00', '17:00:00', 1, 10),
(10, 3, 'Friday', '08:00:00', '17:00:00', 1, 10),
(11, 4, 'Monday', '08:00:00', '17:00:00', 1, 10),
(12, 4, 'Tuesday', '08:00:00', '17:00:00', 1, 10),
(13, 4, 'Wednesday', '08:00:00', '17:00:00', 1, 10),
(14, 4, 'Thursday', '08:00:00', '17:00:00', 1, 10),
(15, 4, 'Friday', '08:00:00', '17:00:00', 1, 10);

-- --------------------------------------------------------

--
-- Table structure for table `financial_records`
--

CREATE TABLE `financial_records` (
  `id` int(11) NOT NULL,
  `record_type` enum('income','expense','donation','procurement','salary') NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `description` text NOT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `transaction_date` date NOT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `financial_records`
--

INSERT INTO `financial_records` (`id`, `record_type`, `amount`, `description`, `reference_id`, `reference_type`, `transaction_date`, `created_by`, `created_at`) VALUES
(1, 'income', 5000.00, 'Student Health Fee Collection', NULL, NULL, '2026-03-28', 1, '2026-03-28 06:22:07'),
(2, 'expense', 2500.00, 'Medicine Procurement', NULL, NULL, '2026-03-28', 1, '2026-03-28 06:22:07'),
(3, 'donation', 1000.00, 'Anonymous Donation', NULL, NULL, '2026-03-28', 1, '2026-03-28 06:22:07'),
(4, 'expense', 100.00, 'medicine', NULL, NULL, '2026-04-01', 1, '2026-04-01 14:40:29');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_records`
--

CREATE TABLE `inventory_records` (
  `id` int(11) NOT NULL,
  `item_name` varchar(100) NOT NULL,
  `item_type` enum('medicine','supplies','equipment') NOT NULL DEFAULT 'medicine',
  `description` text DEFAULT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `unit_price` decimal(10,2) DEFAULT NULL,
  `reorder_level` int(11) NOT NULL DEFAULT 10,
  `expiry_date` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `inventory_records`
--

INSERT INTO `inventory_records` (`id`, `item_name`, `item_type`, `description`, `quantity`, `unit_price`, `reorder_level`, `expiry_date`, `created_at`, `updated_at`) VALUES
(1, 'Paracetamol 500mg', 'medicine', 'Pain reliever and fever reducer', 500, 5.00, 50, '2028-03-28', '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(2, 'Amoxicillin 250mg', 'medicine', 'Antibiotic for bacterial infections', 300, 15.00, 30, '2027-03-28', '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(3, 'Vitamin C 1000mg', 'medicine', 'Immune support supplement', 400, 8.00, 40, '2029-03-28', '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(4, 'Ibuprofen 200mg', 'medicine', 'Anti-inflammatory medication', 250, 10.00, 30, '2028-03-28', '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(5, 'Bandages', 'supplies', 'Medical bandages assortment', 100, 2.00, 50, NULL, '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(6, 'Sanitary Pads', 'supplies', 'Feminine hygiene products', 997, 3.00, 100, NULL, '2026-03-28 06:22:07', '2026-04-05 13:26:01'),
(7, 'Face Masks', 'supplies', 'Disposable face masks', 2000, 0.50, 200, NULL, '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(8, 'Hand Sanitizer', 'supplies', 'Alcohol-based sanitizer', 150, 4.00, 30, '2026-09-28', '2026-03-28 06:22:07', '2026-03-28 06:22:07'),
(9, 'Inhaler', 'medicine', 'Asthma inhaler', 49, 25.00, 20, '2027-03-28', '2026-03-28 06:22:07', '2026-04-03 14:14:29'),
(10, 'Blood Pressure Monitor', 'equipment', 'Digital BP monitor', 10, 50.00, 3, NULL, '2026-03-28 06:22:07', '2026-03-28 06:22:07');

-- --------------------------------------------------------

--
-- Table structure for table `lab_records`
--

CREATE TABLE `lab_records` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `examination_id` int(11) DEFAULT NULL,
  `test_name` varchar(100) NOT NULL,
  `test_date` date NOT NULL,
  `result` text DEFAULT NULL,
  `normal_range` varchar(100) DEFAULT NULL,
  `status` enum('pending','completed','cancelled') NOT NULL DEFAULT 'pending',
  `requested_by` int(11) DEFAULT NULL,
  `performed_by` int(11) DEFAULT NULL,
  `result_notes` text DEFAULT NULL,
  `outside_lab` tinyint(1) NOT NULL DEFAULT 0,
  `lab_name` varchar(100) DEFAULT NULL,
  `result_file` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `lab_records`
--

INSERT INTO `lab_records` (`id`, `patient_id`, `patient_identifier`, `examination_id`, `test_name`, `test_date`, `result`, `normal_range`, `status`, `requested_by`, `performed_by`, `result_notes`, `outside_lab`, `lab_name`, `result_file`, `notes`, `created_at`, `updated_at`) VALUES
(1, 1, 'PAT20240001', NULL, 'Complete Blood Count', '2026-03-23', 'All values within normal range. WBC: 7.2, RBC: 5.1, Hemoglobin: 14.5', 'WBC: 4.5-11.0, RBC: 4.5-5.9, Hgb: 13.5-17.5', 'completed', 2, NULL, NULL, 0, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 04:38:23'),
(2, 2, 'PAT20240002', NULL, 'COVID-19 Test', '2026-03-26', '123', 'Negative/Positive', 'completed', 3, 5, '222', 0, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 04:38:23'),
(3, 3, 'PAT20240003', NULL, 'Allergy Test', '2026-03-31', '2', NULL, 'completed', 4, 1, NULL, 0, NULL, NULL, NULL, '2026-03-28 06:22:07', '2026-04-05 04:38:23');

--
-- Triggers `lab_records`
--
DELIMITER $$
CREATE TRIGGER `before_lab_insert` BEFORE INSERT ON `lab_records` FOR EACH ROW BEGIN
    DECLARE v_patient_identifier VARCHAR(50);
    SELECT patient_id INTO v_patient_identifier FROM patients WHERE id = NEW.patient_id;
    SET NEW.patient_identifier = v_patient_identifier;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `medicine_requests`
--

CREATE TABLE `medicine_requests` (
  `id` int(11) NOT NULL,
  `prescription_id` int(11) DEFAULT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `medicine_id` int(11) DEFAULT NULL,
  `medicine_name` varchar(100) NOT NULL,
  `quantity_requested` int(11) NOT NULL,
  `quantity_given` int(11) DEFAULT NULL,
  `status` enum('pending','dispensed','cancelled') NOT NULL DEFAULT 'pending',
  `request_date` date NOT NULL,
  `dispensed_date` date DEFAULT NULL,
  `dispensed_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `medicine_requests`
--

INSERT INTO `medicine_requests` (`id`, `prescription_id`, `patient_id`, `patient_identifier`, `medicine_id`, `medicine_name`, `quantity_requested`, `quantity_given`, `status`, `request_date`, `dispensed_date`, `dispensed_by`, `notes`, `created_at`) VALUES
(1, 1, 1, 'PAT20240001', 3, 'Vitamin C 1000mg', 30, 30, 'dispensed', '2026-03-28', '2026-03-28', 5, NULL, '2026-03-28 06:22:07'),
(2, 2, 2, 'PAT20240002', 1, 'Paracetamol 500mg', 10, 10, 'dispensed', '2026-03-28', '2026-03-28', 5, NULL, '2026-03-28 06:22:07'),
(3, 3, 3, 'PAT20240003', 9, 'Inhaler', 1, 1, 'dispensed', '2026-03-28', '2026-04-03', 5, NULL, '2026-03-28 06:22:07');

-- --------------------------------------------------------

--
-- Table structure for table `nurse_notes`
--

CREATE TABLE `nurse_notes` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `nurse_id` int(11) DEFAULT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `blood_pressure` varchar(20) DEFAULT NULL,
  `heart_rate` int(11) DEFAULT NULL,
  `temperature` decimal(4,1) DEFAULT NULL,
  `oxygen_saturation` int(11) DEFAULT NULL,
  `weight` decimal(5,2) DEFAULT NULL,
  `height` decimal(5,2) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `medication_given` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `nurse_notes`
--

INSERT INTO `nurse_notes` (`id`, `patient_id`, `patient_identifier`, `nurse_id`, `appointment_id`, `blood_pressure`, `heart_rate`, `temperature`, `oxygen_saturation`, `weight`, `height`, `notes`, `medication_given`, `created_at`) VALUES
(1, 1, NULL, 5, 4, '120', 78, 30.0, 99, 55.00, 165.00, '', '', '2026-04-03 14:17:54');

-- --------------------------------------------------------

--
-- Table structure for table `pad_distribution_records`
--

CREATE TABLE `pad_distribution_records` (
  `id` int(11) NOT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `month` varchar(20) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 0,
  `distribution_date` date NOT NULL,
  `distributed_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pad_distribution_records`
--

INSERT INTO `pad_distribution_records` (`id`, `patient_id`, `patient_identifier`, `month`, `quantity`, `distribution_date`, `distributed_by`, `notes`, `created_at`) VALUES
(1, 2, 'PAT20240002', 'March 2026', 2, '2026-03-28', NULL, 'Regular monthly distribution', '2026-03-28 06:22:07'),
(2, 1, 'PAT20240001', 'February 2026', 2, '2026-02-15', NULL, 'Monthly distribution', '2026-03-28 06:22:07'),
(3, 1, 'PAT20240001', 'April 2026', 1, '2026-04-03', NULL, '', '2026-04-03 14:08:19'),
(4, 5, NULL, 'April 2026', 2, '2026-04-05', 5, '', '2026-04-05 13:26:01');

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `patient_id` varchar(50) NOT NULL COMMENT 'Unique Patient ID for medical records',
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `address` text DEFAULT NULL,
  `blood_group` varchar(5) DEFAULT NULL,
  `emergency_contact` varchar(20) DEFAULT NULL,
  `emergency_contact_name` varchar(100) DEFAULT NULL,
  `medical_history` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `patients`
--

INSERT INTO `patients` (`id`, `user_id`, `patient_id`, `date_of_birth`, `gender`, `address`, `blood_group`, `emergency_contact`, `emergency_contact_name`, `medical_history`, `allergies`, `created_at`) VALUES
(1, 7, 'PAT20240001', '2000-01-15', 'Female', '123 University Dorm, Room 101', 'O+', '+1234567890', 'Jennifer Smith Sr.', 'No known medical conditions', 'None', '2026-03-28 06:22:07'),
(2, 8, 'PAT20240002', '2001-05-20', 'Female', '456 College Avenue, Apt 202', 'A+', '+1234567891', 'Maria Garcia Sr.', 'Seasonal allergies, mild asthma', 'Pollen, dust mites', '2026-03-28 06:22:07'),
(3, 9, 'PAT20240003', '2002-03-10', 'Female', '789 Campus Road, House 15', 'B+', '+1234567892', 'Lisa Anderson Sr.', 'Asthma (mild), controlled with medication', 'None', '2026-03-28 06:22:07'),
(4, 10, 'STU20260010', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-01 07:53:50'),
(5, 11, 'STU20260011', NULL, NULL, NULL, '', NULL, NULL, '', '', '2026-04-03 14:45:35'),
(6, 12, 'STU20260012', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-05 04:41:53'),
(7, 13, 'STU20260013', NULL, NULL, NULL, '', NULL, NULL, '', '', '2026-04-05 04:52:20');

-- --------------------------------------------------------

--
-- Table structure for table `prescription_items`
--

CREATE TABLE `prescription_items` (
  `id` int(11) NOT NULL,
  `prescription_id` int(11) NOT NULL,
  `medicine_name` varchar(200) NOT NULL,
  `dosage` varchar(100) DEFAULT NULL,
  `frequency` varchar(100) DEFAULT NULL,
  `duration` varchar(100) DEFAULT NULL,
  `instructions` text DEFAULT NULL,
  `quantity` int(11) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `prescription_records`
--

CREATE TABLE `prescription_records` (
  `id` int(11) NOT NULL,
  `doctor_id` int(11) DEFAULT NULL,
  `patient_id` int(11) DEFAULT NULL,
  `patient_identifier` varchar(50) DEFAULT NULL,
  `examination_id` int(11) DEFAULT NULL,
  `medication` varchar(200) NOT NULL,
  `dosage` varchar(100) DEFAULT NULL,
  `duration` varchar(100) DEFAULT NULL,
  `instructions` text DEFAULT NULL,
  `diagnosis` text DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `status` enum('active','completed','cancelled') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `prescription_records`
--

INSERT INTO `prescription_records` (`id`, `doctor_id`, `patient_id`, `patient_identifier`, `examination_id`, `medication`, `dosage`, `duration`, `instructions`, `diagnosis`, `notes`, `status`, `created_at`) VALUES
(1, 2, 1, 'PAT20240001', NULL, 'Vitamin C', '1000mg', '30 days', 'Take once daily with food', 'General wellness', NULL, 'active', '2026-03-28 06:22:07'),
(2, 3, 2, 'PAT20240002', NULL, 'Paracetamol', '500mg', '5 days', 'Take every 6 hours as needed for fever or pain', 'Fever and headache', NULL, 'active', '2026-03-28 06:22:07'),
(3, 4, 3, 'PAT20240003', NULL, 'Inhaler (Salbutamol)', '2 puffs', 'As needed', 'Use when experiencing asthma symptoms', 'Mild asthma', NULL, 'active', '2026-03-28 06:22:07');

--
-- Triggers `prescription_records`
--
DELIMITER $$
CREATE TRIGGER `before_prescription_insert` BEFORE INSERT ON `prescription_records` FOR EACH ROW BEGIN
    DECLARE v_patient_identifier VARCHAR(50);
    SELECT patient_id INTO v_patient_identifier FROM patients WHERE id = NEW.patient_id;
    SET NEW.patient_identifier = v_patient_identifier;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `student_id` varchar(50) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` enum('Male','Female','Other') DEFAULT NULL,
  `address` text DEFAULT NULL,
  `blood_group` varchar(5) DEFAULT NULL,
  `emergency_contact` varchar(20) DEFAULT NULL,
  `emergency_contact_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `department` varchar(100) DEFAULT NULL,
  `year_level` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`id`, `user_id`, `student_id`, `date_of_birth`, `gender`, `address`, `blood_group`, `emergency_contact`, `emergency_contact_name`, `created_at`, `department`, `year_level`) VALUES
(1, 7, 'STU2024001', '2000-01-15', 'Female', NULL, 'O+', NULL, NULL, '2026-03-28 06:22:07', NULL, NULL),
(2, 8, 'STU2024002', '2001-05-20', 'Female', NULL, 'A+', NULL, NULL, '2026-03-28 06:22:07', NULL, NULL),
(3, 9, 'STU2024003', '2002-03-10', 'Female', NULL, 'B+', NULL, NULL, '2026-03-28 06:22:07', NULL, NULL),
(4, 10, 'STU20260010', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-01 07:53:50', NULL, NULL),
(5, 11, 'STU20260011', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-03 14:45:35', NULL, NULL),
(7, 12, 'STU20260012', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-05 04:41:53', NULL, NULL),
(8, 13, 'STU20260013', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-05 04:52:35', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `campus` enum('M.M. Ali','KEPZ','SV') DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('student','doctor','nurse','admin') NOT NULL DEFAULT 'student',
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `failed_login_attempts` int(11) NOT NULL DEFAULT 0,
  `last_failed_login` datetime DEFAULT NULL,
  `account_locked_until` datetime DEFAULT NULL,
  `reset_token` varchar(255) DEFAULT NULL,
  `reset_token_expiry` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `availability_days` varchar(100) DEFAULT 'Monday,Tuesday,Wednesday,Thursday,Friday' COMMENT 'Comma-separated days',
  `availability_start` time DEFAULT '08:00:00',
  `availability_end` time DEFAULT '17:00:00',
  `specialization` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `campus`, `phone`, `password`, `role`, `status`, `failed_login_attempts`, `last_failed_login`, `account_locked_until`, `reset_token`, `reset_token_expiry`, `created_at`, `availability_days`, `availability_start`, `availability_end`, `specialization`) VALUES
(1, 'Admin Sarah', 'admin@gmail.com', NULL, '1234567890', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(2, 'Dr. Emily Johnson', 'doctor@gmail.com', NULL, '1234567891', '$2y$10$jBidvr9MTc6rwbIak6tw4uNIHSrOWhiH1PoPJuRbqTV.r5L7f6LEu', 'doctor', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', 'General Physician'),
(3, 'Dr. Sarah Williams', 'sarah.williams@hwc.edu', NULL, '1234567892', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'doctor', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', 'General Physician'),
(4, 'Dr. Jessica Davis', 'jessica.davis@hwc.edu', NULL, '1234567893', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'doctor', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', 'General Physician'),
(5, 'Nurse Emma Brown', 'nurse@gmail.com', NULL, '1234567894', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'nurse', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(6, 'Nurse Olivia Wilson', 'olivia.wilson@hwc.edu', NULL, '1234567895', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'nurse', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(7, 'Student Jennifer Smith', 'student@gmail.com', 'M.M. Ali', '1234567896', '$2y$10$U6k1x72uLsLIwWmXD8lTr./Q3K125/3xsc6U0NJktfd5mOLLy0Bba', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(8, 'Student Maria Garcia', 'maria.garcia@university.edu', 'M.M. Ali', '1234567897', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(9, 'Student Lisa Anderson', 'lisa.anderson@university.edu', 'M.M. Ali', '1234567898', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-03-28 06:22:07', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(10, 'Zakia Rahimi', 'zakia@gmail.com', 'M.M. Ali', '', '$2y$10$S2yFoq/lKrep9TqSFdBNMOvsATiXhpmywTS4gnrTsUycmLBEhggva', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-04-01 07:53:50', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(11, 'fatima', 'fatima@gmail.com', 'M.M. Ali', '', '$2y$10$MBRDesqf0nBj.0vgm2U07u8VH6bYnOxPFIaJkKrPsqZR6IIkVQjn2', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-04-03 14:45:35', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(12, 'Zakia Rahimi', 'zakia.rahimi@auw.edu.bd', 'M.M. Ali', NULL, '$2y$10$5tT6EHD6sIxgA6JKzVhyCe.SYvMXtl8RAr6NBU8EbeLX5L64bq51u', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-04-05 04:41:53', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL),
(13, 'lina', 'lina@gmail.com', 'M.M. Ali', '', '$2y$10$OBtymMGfjC9fBdUi78rONec2AsNWe2nBrWwwBWDbsTwSeKxqTOj0m', 'student', 'active', 0, NULL, NULL, NULL, NULL, '2026-04-05 04:52:20', 'Monday,Tuesday,Wednesday,Thursday,Friday', '08:00:00', '17:00:00', NULL);

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_appointment_summary`
-- (See below for the actual view)
--
CREATE TABLE `view_appointment_summary` (
`id` int(11)
,`appointment_date` date
,`appointment_time` time
,`status` enum('pending','approved','rejected','completed','cancelled')
,`reason` text
,`patient_medical_id` varchar(50)
,`patient_name` varchar(100)
,`doctor_name` varchar(100)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_low_stock_items`
-- (See below for the actual view)
--
CREATE TABLE `view_low_stock_items` (
`id` int(11)
,`item_name` varchar(100)
,`item_type` enum('medicine','supplies','equipment')
,`quantity` int(11)
,`reorder_level` int(11)
);

-- --------------------------------------------------------

--
-- Structure for view `view_appointment_summary`
--
DROP TABLE IF EXISTS `view_appointment_summary`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_appointment_summary`  AS SELECT `a`.`id` AS `id`, `a`.`appointment_date` AS `appointment_date`, `a`.`appointment_time` AS `appointment_time`, `a`.`status` AS `status`, `a`.`reason` AS `reason`, `p`.`patient_id` AS `patient_medical_id`, `u1`.`name` AS `patient_name`, `u2`.`name` AS `doctor_name` FROM (((`appointment_records` `a` join `patients` `p` on(`a`.`patient_id` = `p`.`id`)) join `users` `u1` on(`p`.`user_id` = `u1`.`id`)) left join `users` `u2` on(`a`.`doctor_id` = `u2`.`id`)) ;

-- --------------------------------------------------------

--
-- Structure for view `view_low_stock_items`
--
DROP TABLE IF EXISTS `view_low_stock_items`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_low_stock_items`  AS SELECT `inventory_records`.`id` AS `id`, `inventory_records`.`item_name` AS `item_name`, `inventory_records`.`item_type` AS `item_type`, `inventory_records`.`quantity` AS `quantity`, `inventory_records`.`reorder_level` AS `reorder_level` FROM `inventory_records` WHERE `inventory_records`.`quantity` <= `inventory_records`.`reorder_level` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_records`
--
ALTER TABLE `admin_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `appointment_records`
--
ALTER TABLE `appointment_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `doctor_id` (`doctor_id`),
  ADD KEY `approved_by` (`approved_by`),
  ADD KEY `cancelled_by` (`cancelled_by`);

--
-- Indexes for table `clinical_examinations`
--
ALTER TABLE `clinical_examinations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `doctor_id` (`doctor_id`);

--
-- Indexes for table `contact_messages`
--
ALTER TABLE `contact_messages`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `doctor_availability`
--
ALTER TABLE `doctor_availability`
  ADD PRIMARY KEY (`id`),
  ADD KEY `doctor_id` (`doctor_id`);

--
-- Indexes for table `financial_records`
--
ALTER TABLE `financial_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `inventory_records`
--
ALTER TABLE `inventory_records`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `lab_records`
--
ALTER TABLE `lab_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `performed_by` (`performed_by`);

--
-- Indexes for table `medicine_requests`
--
ALTER TABLE `medicine_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `prescription_id` (`prescription_id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `medicine_id` (`medicine_id`),
  ADD KEY `dispensed_by` (`dispensed_by`);

--
-- Indexes for table `nurse_notes`
--
ALTER TABLE `nurse_notes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `nurse_id` (`nurse_id`),
  ADD KEY `appointment_id` (`appointment_id`);

--
-- Indexes for table `pad_distribution_records`
--
ALTER TABLE `pad_distribution_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `patient_id` (`patient_id`),
  ADD KEY `distributed_by` (`distributed_by`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `patient_id` (`patient_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `prescription_items`
--
ALTER TABLE `prescription_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `prescription_id` (`prescription_id`);

--
-- Indexes for table `prescription_records`
--
ALTER TABLE `prescription_records`
  ADD PRIMARY KEY (`id`),
  ADD KEY `doctor_id` (`doctor_id`),
  ADD KEY `patient_id` (`patient_id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_id` (`student_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_records`
--
ALTER TABLE `admin_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `appointment_records`
--
ALTER TABLE `appointment_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `clinical_examinations`
--
ALTER TABLE `clinical_examinations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `contact_messages`
--
ALTER TABLE `contact_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `doctor_availability`
--
ALTER TABLE `doctor_availability`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `financial_records`
--
ALTER TABLE `financial_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `inventory_records`
--
ALTER TABLE `inventory_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `lab_records`
--
ALTER TABLE `lab_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `medicine_requests`
--
ALTER TABLE `medicine_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `nurse_notes`
--
ALTER TABLE `nurse_notes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `pad_distribution_records`
--
ALTER TABLE `pad_distribution_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `prescription_items`
--
ALTER TABLE `prescription_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `prescription_records`
--
ALTER TABLE `prescription_records`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `students`
--
ALTER TABLE `students`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_records`
--
ALTER TABLE `admin_records`
  ADD CONSTRAINT `admin_records_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `appointment_records`
--
ALTER TABLE `appointment_records`
  ADD CONSTRAINT `appointment_records_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `appointment_records_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `appointment_records_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `appointment_records_ibfk_4` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `clinical_examinations`
--
ALTER TABLE `clinical_examinations`
  ADD CONSTRAINT `clinical_examinations_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `clinical_examinations_ibfk_2` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `financial_records`
--
ALTER TABLE `financial_records`
  ADD CONSTRAINT `financial_records_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `lab_records`
--
ALTER TABLE `lab_records`
  ADD CONSTRAINT `lab_records_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `lab_records_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `lab_records_ibfk_3` FOREIGN KEY (`performed_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `medicine_requests`
--
ALTER TABLE `medicine_requests`
  ADD CONSTRAINT `medicine_requests_ibfk_1` FOREIGN KEY (`prescription_id`) REFERENCES `prescription_records` (`id`),
  ADD CONSTRAINT `medicine_requests_ibfk_2` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `medicine_requests_ibfk_3` FOREIGN KEY (`medicine_id`) REFERENCES `inventory_records` (`id`),
  ADD CONSTRAINT `medicine_requests_ibfk_4` FOREIGN KEY (`dispensed_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `nurse_notes`
--
ALTER TABLE `nurse_notes`
  ADD CONSTRAINT `nurse_notes_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `nurse_notes_ibfk_2` FOREIGN KEY (`nurse_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `nurse_notes_ibfk_3` FOREIGN KEY (`appointment_id`) REFERENCES `appointment_records` (`id`);

--
-- Constraints for table `pad_distribution_records`
--
ALTER TABLE `pad_distribution_records`
  ADD CONSTRAINT `pad_distribution_records_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`),
  ADD CONSTRAINT `pad_distribution_records_ibfk_2` FOREIGN KEY (`distributed_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `patients`
--
ALTER TABLE `patients`
  ADD CONSTRAINT `patients_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `prescription_records`
--
ALTER TABLE `prescription_records`
  ADD CONSTRAINT `prescription_records_ibfk_1` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `prescription_records_ibfk_2` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`);

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
