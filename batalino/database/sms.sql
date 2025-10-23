-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Oct 08, 2025 at 10:06 AM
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
-- Database: `sms`
--
CREATE database if not exists `sms` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci; 
Use `sms`;
-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `admin_id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) DEFAULT 'admin',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`admin_id`, `name`, `username`, `password`, `role`, `created_at`, `updated_at`) VALUES
(1, 'System Administrator', 'admin', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '2025-09-29 18:15:19', '2025-09-29 18:15:19');

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `attendance_id` int(11) NOT NULL,
  `attendance_date` date NOT NULL,
  `student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `status` enum('Present','Absent','Late','Excused') DEFAULT 'Present',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `time_in` time DEFAULT NULL,
  `time_out` time DEFAULT NULL,
  `remarks` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `class`
--

CREATE TABLE `class` (
  `class_id` int(11) NOT NULL,
  `class_name` varchar(100) NOT NULL,
  `class_description` text DEFAULT NULL,
  `teacher_id` int(11) DEFAULT NULL,
  `academic_year` varchar(20) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class`
--

INSERT INTO `class` (`class_id`, `class_name`, `class_description`, `teacher_id`, `academic_year`, `created_at`, `updated_at`) VALUES
(7, 'Science', NULL, 4, '2025', '2025-10-07 03:25:10', '2025-10-07 03:25:10'),
(8, 'English', NULL, 6, '2025', '2025-10-07 03:28:42', '2025-10-07 03:28:42'),
(10, 'Math', NULL, 1, '2025', '2025-10-07 03:29:31', '2025-10-07 03:29:31'),
(11, 'Mother Tongue', NULL, 2, '2025', '2025-10-07 03:29:41', '2025-10-07 03:29:41');

-- --------------------------------------------------------

--
-- Table structure for table `class_student`
--

CREATE TABLE `class_student` (
  `class_student_id` int(11) NOT NULL,
  `class_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `enrollment_date` date DEFAULT NULL,
  `status` enum('Active','Inactive','Transferred') DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `class_student`
--

INSERT INTO `class_student` (`class_student_id`, `class_id`, `student_id`, `enrollment_date`, `status`, `created_at`) VALUES
(198, 10, 46, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(199, 11, 14, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(200, 7, 25, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(201, 8, 54, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(202, 10, 18, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(203, 11, 13, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(204, 7, 24, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(205, 8, 52, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(206, 10, 39, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(207, 11, 40, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(208, 7, 3, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(209, 8, 6, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(210, 10, 29, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(211, 11, 50, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(212, 7, 58, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(213, 8, 48, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(214, 10, 27, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(215, 11, 35, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(216, 7, 4, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(217, 8, 33, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(218, 10, 31, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(219, 11, 63, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(220, 7, 43, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(221, 8, 36, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(222, 10, 11, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(223, 11, 28, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(224, 7, 30, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(225, 8, 17, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(226, 10, 8, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(227, 11, 45, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(228, 7, 21, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(229, 8, 37, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(230, 10, 56, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(231, 11, 65, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(232, 7, 32, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(233, 8, 2, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(234, 10, 51, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(235, 11, 38, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(236, 7, 49, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(237, 8, 10, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(238, 10, 47, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(239, 11, 5, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(240, 7, 22, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(241, 8, 34, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(242, 10, 23, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(243, 11, 15, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(244, 7, 57, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(245, 8, 44, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(246, 10, 41, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(247, 11, 7, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(248, 7, 9, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(249, 8, 16, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(250, 10, 20, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(251, 11, 26, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(252, 7, 42, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(253, 8, 19, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(254, 10, 12, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(255, 11, 53, '2025-10-07', 'Active', '2025-10-07 16:49:31'),
(256, 7, 55, '2025-10-07', 'Active', '2025-10-07 16:49:31');

-- --------------------------------------------------------

--
-- Table structure for table `documents`
--

CREATE TABLE `documents` (
  `document_id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `student_id` int(11) NOT NULL,
  `document_type` varchar(100) NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_size` int(11) DEFAULT NULL,
  `status` enum('pending','received','verified','rejected') DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_at` timestamp NULL DEFAULT NULL,
  `verified_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `enrollment_form`
--

CREATE TABLE `enrollment_form` (
  `enrollment_id` int(11) NOT NULL,
  `enrollment_date` date NOT NULL,
  `student_id` int(11) NOT NULL,
  `parent_id` int(11) NOT NULL,
  `status` enum('Pending','Approved','Rejected') DEFAULT 'Pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `enrollment_form`
--

INSERT INTO `enrollment_form` (`enrollment_id`, `enrollment_date`, `student_id`, `parent_id`, `status`, `created_at`) VALUES
(2, '2024-09-01', 2, 1, 'Approved', '2025-09-29 18:15:20'),
(3, '2024-09-01', 3, 2, 'Approved', '2025-09-29 18:15:20'),
(4, '2025-09-29', 4, 3, 'Approved', '2025-09-29 19:13:26'),
(5, '2025-09-30', 5, 5, 'Approved', '2025-09-30 08:01:56'),
(6, '2025-10-01', 6, 6, 'Approved', '2025-10-01 08:20:28'),
(7, '2025-10-01', 7, 7, 'Approved', '2025-10-01 09:19:17'),
(8, '2025-10-01', 8, 8, 'Approved', '2025-10-01 15:04:16'),
(9, '2025-10-02', 9, 9, 'Approved', '2025-10-02 14:35:58'),
(10, '2025-10-03', 10, 10, 'Rejected', '2025-10-03 14:41:16'),
(11, '2025-10-03', 11, 11, 'Approved', '2025-10-03 15:33:10'),
(12, '2025-10-04', 12, 12, 'Approved', '2025-10-03 16:03:26'),
(13, '2025-10-06', 13, 13, 'Approved', '2025-10-06 07:34:50'),
(14, '2025-10-07', 14, 14, 'Approved', '2025-10-06 17:28:46'),
(15, '2025-10-02', 9, 9, 'Approved', '2025-10-06 19:28:47'),
(16, '2025-10-02', 10, 10, 'Approved', '2025-10-06 19:28:47'),
(17, '2025-10-02', 11, 11, 'Approved', '2025-10-06 19:28:47'),
(18, '2025-10-02', 12, 12, 'Approved', '2025-10-06 19:28:47'),
(19, '2025-10-02', 13, 13, 'Approved', '2025-10-06 19:28:47'),
(20, '2025-10-02', 14, 14, 'Approved', '2025-10-06 19:28:47'),
(21, '2025-10-02', 15, 15, 'Approved', '2025-10-06 19:28:47'),
(22, '2025-10-02', 16, 16, 'Approved', '2025-10-06 19:28:47'),
(23, '2025-10-02', 17, 17, 'Approved', '2025-10-06 19:28:47'),
(24, '2025-10-02', 18, 18, 'Approved', '2025-10-06 19:28:47'),
(25, '2025-10-02', 19, 19, 'Approved', '2025-10-06 19:28:47'),
(26, '2025-10-02', 20, 20, 'Approved', '2025-10-06 19:28:47'),
(27, '2025-10-02', 21, 21, 'Approved', '2025-10-06 19:28:47'),
(28, '2025-10-02', 22, 22, 'Approved', '2025-10-06 19:28:47'),
(29, '2025-10-02', 23, 23, 'Approved', '2025-10-06 19:28:47'),
(30, '2025-10-02', 24, 24, 'Approved', '2025-10-06 19:28:47'),
(31, '2025-10-02', 25, 25, 'Approved', '2025-10-06 19:28:47'),
(32, '2025-10-02', 26, 26, 'Approved', '2025-10-06 19:28:47'),
(33, '2025-10-02', 27, 27, 'Approved', '2025-10-06 19:28:47'),
(34, '2025-10-02', 28, 28, 'Approved', '2025-10-06 19:28:47'),
(35, '2025-10-02', 29, 29, 'Approved', '2025-10-06 19:28:47'),
(36, '2025-10-02', 30, 30, 'Approved', '2025-10-06 19:28:47'),
(37, '2025-10-02', 31, 31, 'Approved', '2025-10-06 19:28:47'),
(38, '2025-10-02', 32, 32, 'Approved', '2025-10-06 19:28:47'),
(39, '2025-10-02', 33, 33, 'Approved', '2025-10-06 19:28:47'),
(40, '2025-10-02', 34, 34, 'Approved', '2025-10-06 19:28:47'),
(41, '2025-10-02', 35, 35, 'Approved', '2025-10-06 19:28:47'),
(42, '2025-10-02', 36, 36, 'Approved', '2025-10-06 19:28:47'),
(43, '2025-10-02', 37, 37, 'Approved', '2025-10-06 19:28:47'),
(44, '2025-10-02', 38, 38, 'Approved', '2025-10-06 19:28:47'),
(45, '2025-10-02', 39, 39, 'Approved', '2025-10-06 19:28:47'),
(46, '2025-10-02', 40, 40, 'Approved', '2025-10-06 19:28:47'),
(47, '2025-10-02', 41, 41, 'Approved', '2025-10-06 19:28:47'),
(48, '2025-10-02', 42, 42, 'Approved', '2025-10-06 19:28:47'),
(49, '2025-10-02', 43, 43, 'Approved', '2025-10-06 19:28:47'),
(50, '2025-10-02', 44, 44, 'Approved', '2025-10-06 19:28:47'),
(51, '2025-10-02', 45, 45, 'Approved', '2025-10-06 19:28:47'),
(52, '2025-10-02', 46, 46, 'Approved', '2025-10-06 19:28:47'),
(53, '2025-10-02', 47, 47, 'Approved', '2025-10-06 19:28:47'),
(54, '2025-10-02', 48, 48, 'Approved', '2025-10-06 19:28:47'),
(55, '2025-10-02', 49, 49, 'Approved', '2025-10-06 19:28:47'),
(56, '2025-10-02', 50, 50, 'Approved', '2025-10-06 19:28:47'),
(57, '2025-10-02', 51, 51, 'Approved', '2025-10-06 19:28:47'),
(58, '2025-10-02', 52, 52, 'Approved', '2025-10-06 19:28:47'),
(59, '2025-10-02', 53, 53, 'Approved', '2025-10-06 19:28:47'),
(60, '2025-10-02', 54, 54, 'Approved', '2025-10-06 19:28:47'),
(61, '2025-10-02', 55, 55, 'Approved', '2025-10-06 19:28:47'),
(62, '2025-10-02', 56, 56, 'Approved', '2025-10-06 19:28:47'),
(63, '2025-10-02', 57, 57, 'Approved', '2025-10-06 19:28:47'),
(64, '2025-10-02', 58, 58, 'Approved', '2025-10-06 19:28:47'),
(65, '2025-10-07', 65, 65, 'Approved', '2025-10-06 20:55:48');

-- --------------------------------------------------------

--
-- Table structure for table `inventory_items`
--

CREATE TABLE `inventory_items` (
  `item_id` int(11) NOT NULL,
  `item_name` varchar(100) NOT NULL,
  `item_description` text DEFAULT NULL,
  `category` varchar(50) DEFAULT 'General',
  `quantity_available` int(11) DEFAULT 0,
  `minimum_stock` int(11) DEFAULT 5,
  `location` varchar(100) DEFAULT NULL,
  `status` enum('available','low_stock','out_of_stock') DEFAULT 'available',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inventory_items`
--

INSERT INTO `inventory_items` (`item_id`, `item_name`, `item_description`, `category`, `quantity_available`, `minimum_stock`, `location`, `status`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 'Crayons', '24-piece crayon set', 'Art Supplies', 50, 10, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(2, 'Construction Paper', 'Assorted colors', 'Art Supplies', 0, 50, '', 'out_of_stock', NULL, '2025-10-08 01:22:04', '2025-10-08 04:08:32'),
(3, 'Story Books', 'Children\'s picture books', 'Educational', 15, 5, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 06:44:28'),
(4, 'Building Blocks', 'Plastic interlocking blocks', 'Toys', 100, 20, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(5, 'First Aid Kit', 'Basic medical supplies', 'Medical', 5, 1, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(6, 'Whiteboard Markers', 'Assorted colors', 'Stationery', 40, 10, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(7, 'Glue Sticks', 'Non-toxic adhesive', 'Art Supplies', 60, 15, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(8, 'Scissors', 'Child-safe scissors', 'Art Supplies', 25, 5, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 01:22:04'),
(9, 'Pencils', '#2 pencils with erasers', 'Stationery', 185, 50, NULL, 'available', NULL, '2025-10-08 01:22:04', '2025-10-08 07:32:32'),
(10, 'Notebooks', 'Wide-ruled notebooks', 'Stationery', 0, 20, NULL, 'out_of_stock', NULL, '2025-10-08 01:22:04', '2025-10-08 06:39:33'),
(11, 'Projector', '', 'Electronics', 4, 1, 'Storage', 'available', 1, '2025-10-08 06:49:38', '2025-10-08 06:50:56');

-- --------------------------------------------------------

--
-- Table structure for table `item_requests`
--

CREATE TABLE `item_requests` (
  `request_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `item_id` int(11) NOT NULL,
  `quantity_requested` int(11) NOT NULL,
  `purpose` text NOT NULL,
  `urgency` enum('low','medium','high','critical') DEFAULT 'medium',
  `needed_date` date NOT NULL,
  `status` enum('pending','approved','rejected','fulfilled') DEFAULT 'pending',
  `admin_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `item_requests`
--

INSERT INTO `item_requests` (`request_id`, `teacher_id`, `item_id`, `quantity_requested`, `purpose`, `urgency`, `needed_date`, `status`, `admin_notes`, `created_at`, `updated_at`) VALUES
(1, 3, 10, 10, 'Handout for students who doesn\'t have notebooks in this incoming week.', 'medium', '2025-10-15', 'fulfilled', '', '2025-10-08 05:35:51', '2025-10-08 06:47:55'),
(2, 4, 3, 15, 'For upcoming reading checking this weekend.', 'high', '2025-10-10', 'fulfilled', '', '2025-10-08 06:43:45', '2025-10-08 06:47:44'),
(3, 4, 11, 1, 'For presentation.', 'low', '2025-10-30', 'approved', 'Noted, good luck to your upcoming presentation.', '2025-10-08 06:50:27', '2025-10-08 06:50:56'),
(4, 4, 9, 15, 'For writing class', 'critical', '2025-10-08', 'fulfilled', '', '2025-10-08 07:31:45', '2025-10-08 07:32:40');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_type` enum('admin','teacher','parent') NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','error','system') DEFAULT 'info',
  `priority` enum('low','normal','high','urgent') DEFAULT 'normal',
  `is_read` tinyint(1) DEFAULT 0,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`notification_id`, `user_id`, `user_type`, `title`, `message`, `type`, `priority`, `is_read`, `read_at`, `created_by`, `created_at`) VALUES
(1, 1, 'admin', 'System Maintenance', 'System will be down until 10-09-25.', 'system', 'urgent', 0, NULL, 1, '2025-10-08 08:00:54');

-- --------------------------------------------------------

--
-- Table structure for table `parent`
--

CREATE TABLE `parent` (
  `parent_id` int(11) NOT NULL,
  `parent_firstname` varchar(50) NOT NULL,
  `parent_middlename` varchar(50) DEFAULT NULL,
  `parent_lastname` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `address` text DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) DEFAULT 'parent',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` enum('active','pending','inactive') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `parent`
--

INSERT INTO `parent` (`parent_id`, `parent_firstname`, `parent_middlename`, `parent_lastname`, `email`, `contact`, `address`, `username`, `password`, `role`, `created_at`, `updated_at`, `status`) VALUES
(1, 'Michael', 'David', 'Johnson', 'michael.johnson@email.com', '123-456-7894', '123 Main St, City, State', 'michaelj', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-09-29 18:15:20', '2025-10-02 06:17:03', 'active'),
(2, 'Lisa', 'Ann', 'Garcia', 'lisa.garcia@email.com', '123-456-7895', '456 Oak Ave, City, State', 'lisag', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-09-29 18:15:20', '2025-10-02 05:30:46', 'active'),
(3, 'Santisima', '', 'Trinidad', 'santrinidad@gmail.com', '09935140463', 'Blk 8 Lot 8, Yes Village, Bagumbong, Caloocan City', 'strinidad', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-09-29 19:13:26', '2025-10-02 06:16:57', 'active'),
(5, 'Jeffrey', '', 'Ognayon', 'jickgarcia@gmail.com', '09934210043', 'Blk 8 Lot 8, Recomville 3, Bagumbong, Caloocan City', 'jickgarcia', '$2y$10$ipX5K0KBi222BzMMDqtiIunISeg0HAhBadozk9WsYmlVzbTupW1g6', 'parent', '2025-09-30 08:01:56', '2025-10-02 05:10:07', 'active'),
(6, 'May', '', 'Deflorante', 'maydeflorante@gmail.com', '09985623452', 'Villa Luisa, Caloocan City', 'maydeflorante', '$2y$10$Glw3E.g5kwzrYizCiGj./eqsg3xkUBpaaGnVzc4ZIlKLfEEmbhjVy', 'parent', '2025-10-01 08:20:28', '2025-10-02 06:16:48', 'active'),
(7, 'Milagros', '', 'Dela Cruz', 'milagros@gmail.com', '09213345676', 'Caloocan City', 'milagros', '$2y$10$vrt21y7bVe1En91Nk8MrC.Oto22a.uUfsSGR2HDGuJTG3AvxpF68W', 'parent', '2025-10-01 09:19:17', '2025-10-02 04:21:11', 'active'),
(8, 'Johnny', 'Farenheight', 'Galado', 'johnnydaddy@gmail.com', '09697088976', 'Bagong Silang Phase D5, Caloocan City', 'johnnydaddy', '$2y$10$vP1ZLqiX7mjaIE8d8QgRUuCajjWG7JWJ42dIqUsUo2UdqBje8VrrO', 'parent', '2025-10-01 15:04:16', '2025-10-06 21:42:59', 'active'),
(9, 'Ruby', '', 'Remiendo', 'rubyremiendo@gmail.com', '09567221234', 'North Olympus Homes, Caloocan City', 'rubyremiendo', '$2y$10$Nhjc/Bd.3Cti4gHQ6RKHWu1ZdFjzIX/W73qaYO4HabEmdfqDLDrwW', 'parent', '2025-10-02 14:35:58', '2025-10-03 14:49:51', 'active'),
(10, 'Rolly', '', 'Mandaya', 'rollsmandaya@gmail.com', '09099232312', 'Caloocan City', 'rollsmandaya', '$2y$10$roSDQIzBLSvLVnTbc1yNmONMFw6wsrCKor8e/zRqIVTt0UQ/n5w7S', 'parent', '2025-10-03 14:41:16', '2025-10-06 21:42:59', 'active'),
(11, 'Scarlet', '', 'Dumalingan', 'scarletdumalingan@gmail.com', '09234456768', 'Llano, Deparo, Caloocan City', 'scarletdumalingan', '$2y$10$clcQIGNIw7fUlBTUWhuxnO1JdweIsXdY8h.n4vARgz94g6hE/hj2K', 'parent', '2025-10-03 15:33:10', '2025-10-06 14:38:41', 'active'),
(12, 'Prince Rinzelle', '', 'Suerte', 'prmsuerte@gmail.com', '09983442423', 'Unity Ville, Bagumbong, Caloocan City', 'prmsuerte', '$2y$10$4BxbWrlpOcOzIAXuOicgoeZPfzmtQSA/CrRdLDG/YFYLspHesTUmm', 'parent', '2025-10-03 16:03:26', '2025-10-06 16:53:06', 'active'),
(13, 'Marilyn', 'Rejuso ', 'Tanilon', 'ferdinandtanilon@gmail.com', '09095555554', 'Caloocan city', 'ferdinandtanilon', '$2y$10$1b88KCBUTfTIYG/DN4r.Lu.mfoAiTychIHA0U9CMPN5nAMH5d8EK.', 'parent', '2025-10-06 07:34:50', '2025-10-06 16:01:57', 'active'),
(14, 'Tanya', '', 'Cancino', 'tanyacancino@gmail.com', '09234902349', 'Caloocan City', 'tanyacancino', '$2y$10$7OumHEe6aMXH3/s.khvOeOMx4TQl4fRNmzMGvS23Ti2rosq7feTMO', 'parent', '2025-10-06 17:28:46', '2025-10-06 17:29:13', 'active'),
(15, 'Maria', 'Santos', 'Reyes', 'maria.reyes@email.com', '0917-123-4567', '123 Quezon City, Metro Manila', 'mariareyes', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(16, 'Juan', 'Dela Cruz', 'Gonzales', 'juan.gonzales@email.com', '0922-234-5678', '456 Taguig City, Metro Manila', 'juangonzales', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(17, 'Ana', 'Lim', 'Tan', 'ana.tan@email.com', '0933-345-6789', '789 Makati City, Metro Manila', 'anatan', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(18, 'Carlos', 'Romero', 'Villanueva', 'carlos.villanueva@email.com', '0944-456-7890', '321 Pasig City, Metro Manila', 'carlosv', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(19, 'Elena', 'Mendoza', 'Castillo', 'elena.castillo@email.com', '0955-567-8901', '654 Mandaluyong City, Metro Manila', 'elenac', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(20, 'Ricardo', 'Navarro', 'Aquino', 'ricardo.aquino@email.com', '0966-678-9012', '987 San Juan City, Metro Manila', 'ricardoa', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(21, 'Lourdes', 'Fernandez', 'Ramos', 'lourdes.ramos@email.com', '0977-789-0123', '147 Paranaque City, Metro Manila', 'lourdesr', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(22, 'Antonio', 'Torres', 'Cruz', 'antonio.cruz@email.com', '0988-890-1234', '258 Las Pinas City, Metro Manila', 'antonioc', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(23, 'Isabel', 'Gutierrez', 'Ortega', 'isabel.ortega@email.com', '0999-901-2345', '369 Muntinlupa City, Metro Manila', 'isabelo', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(24, 'Fernando', 'Rivera', 'Diaz', 'fernando.diaz@email.com', '0910-012-3456', '741 Marikina City, Metro Manila', 'fernandod', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(25, 'Carmen', 'Vargas', 'Salazar', 'carmen.salazar@email.com', '0921-123-4567', '852 Valenzuela City, Metro Manila', 'carmens', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(26, 'Eduardo', 'Perez', 'Morales', 'eduardo.morales@email.com', '0932-234-5678', '963 Malabon City, Metro Manila', 'eduardom', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(27, 'Rosa', 'Herrera', 'Jimenez', 'rosa.jimenez@email.com', '0943-345-6789', '159 Navotas City, Metro Manila', 'rosaj', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(28, 'Manuel', 'Lopez', 'Silva', 'manuel.silva@email.com', '0954-456-7890', '753 Caloocan City, Metro Manila', 'manuels', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(29, 'Teresa', 'Martinez', 'Rojas', 'teresa.rojas@email.com', '0965-567-8901', '486 Pasay City, Metro Manila', 'teresar', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(30, 'Roberto', 'Sanchez', 'Vega', 'roberto.vega@email.com', '0976-678-9012', '279 Pateros, Metro Manila', 'robertov', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(31, 'Sofia', 'Ramirez', 'Peralta', 'sofia.peralta@email.com', '0987-789-0123', '624 Cainta, Rizal', 'sofiap', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(32, 'Alberto', 'Flores', 'Molina', 'alberto.molina@email.com', '0998-890-1234', '837 Antipolo, Rizal', 'albertom', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(33, 'Gabriela', 'Castro', 'Rios', 'gabriela.rios@email.com', '0911-901-2345', '492 Taytay, Rizal', 'gabrielar', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:34:39', 'active'),
(34, 'Raul', 'Ortiz', 'Medina', 'raul.medina@email.com', '0923-012-3456', '615 Angono, Rizal', 'raulm', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(35, 'Patricia', 'Chavez', 'Guerrero', 'patricia.guerrero@email.com', '0934-123-4567', '738 Binangonan, Rizal', 'patriciag', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:43:27', 'active'),
(36, 'Jose', 'Reyes', 'Cordero', 'jose.cordero@email.com', '0945-234-5678', '851 Rodriguez, Rizal', 'josec', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(37, 'Margarita', 'Santiago', 'Miranda', 'margarita.miranda@email.com', '0956-345-6789', '964 San Mateo, Rizal', 'margaritam', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(38, 'Francisco', 'Acosta', 'Valdez', 'francisco.valdez@email.com', '0967-456-7890', '177 Baras, Rizal', 'franciscov', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(39, 'Elena', 'Marquez', 'Ponce', 'elena.ponce@email.com', '0978-567-8901', '288 Cardona, Rizal', 'elenap', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:31:23', 'active'),
(40, 'Ramon', 'Del Rosario', 'Cabrera', 'ramon.cabrera@email.com', '0989-678-9012', '399 Morong, Rizal', 'ramonc', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(41, 'Consuelo', 'Bautista', 'Fuentes', 'consuelo.fuentes@email.com', '0990-789-0123', '511 Pililla, Rizal', 'consuelof', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:43:12', 'active'),
(42, 'Arturo', 'Bernal', 'Rangel', 'arturo.rangel@email.com', '0912-890-1234', '622 Tanay, Rizal', 'arturor', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(43, 'Beatriz', 'Maldonado', 'Serrano', 'beatriz.serrano@email.com', '0924-901-2345', '733 Teresa, Rizal', 'beatrizs', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(44, 'Hector', 'Suarez', 'Mejia', 'hector.mejia@email.com', '0935-012-3456', '844 Jala-Jala, Rizal', 'hectorm', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(45, 'Leticia', 'Zamora', 'Aguilar', 'leticia.aguilar@email.com', '0946-123-4567', '955 Montalban, Rizal', 'leticiaa', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(46, 'Oscar', 'Rojas', 'Padilla', 'oscar.padilla@email.com', '0957-234-5678', '166 San Pedro, Laguna', 'oscarp', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(47, 'Adriana', 'Campos', 'Vazquez', 'adriana.vazquez@email.com', '0968-345-6789', '277 Biñan, Laguna', 'adrianav', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(48, 'Felipe', 'Luna', 'Mendez', 'felipe.mendez@email.com', '0979-456-7890', '388 Calamba, Laguna', 'felipem', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(49, 'Claudia', 'Espinoza', 'Carrillo', 'claudia.carrillo@email.com', '0980-567-8901', '499 Santa Rosa, Laguna', 'claudiac', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(50, 'Sergio', 'Valenzuela', 'Montes', 'sergio.montes@email.com', '0991-678-9012', '511 Cabuyao, Laguna', 'sergiom', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(51, 'Victoria', 'Paredes', 'Leon', 'victoria.leon@email.com', '0913-789-0123', '622 San Pablo, Laguna', 'victorial', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(52, 'Enrique', 'Cortes', 'Figueroa', 'enrique.figueroa@email.com', '0925-890-1234', '733 Los Baños, Laguna', 'enriquef', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:41:09', 'active'),
(53, 'Rosario', 'Nunez', 'Rivas', 'rosario.rivas@email.com', '0936-901-2345', '844 Calauan, Laguna', 'rosarior', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(54, 'Guillermo', 'Salas', 'Ochoa', 'guillermo.ochoa@email.com', '0947-012-3456', '955 Bay, Laguna', 'guillermoo', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(55, 'Alicia', 'Vega', 'Cervantes', 'alicia.cervantes@email.com', '0958-123-4567', '166 Victoria, Laguna', 'aliciac', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(56, 'Rodrigo', 'Mora', 'Galvan', 'rodrigo.galvan@email.com', '0969-234-5678', '277 Nagcarlan, Laguna', 'rodrigog', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(57, 'Miriam', 'Solís', 'Velázquez', 'miriam.velazquez@email.com', '0970-345-6789', '388 Rizal, Laguna', 'miriamv', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 20:40:00', 'active'),
(58, 'Humberto', 'Rosales', 'Lozano', 'humberto.lozano@email.com', '0981-456-7890', '499 Liliw, Laguna', 'humbertol', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:36:10', 'active'),
(59, 'Silvia', 'De Leon', 'Escobar', 'silvia.escobar@email.com', '0992-567-8901', '511 Majayjay, Laguna', 'silviae', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(60, 'Rogelio', 'Caballero', 'Corona', 'rogelio.corona@email.com', '0914-678-9012', '622 Pagsanjan, Laguna', 'rogelioc', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(61, 'Olga', 'Trevino', 'Bernabe', 'olga.bernabe@email.com', '0926-789-0123', '733 Paete, Laguna', 'olgab', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(62, 'Julio', 'Rios', 'Beltran', 'julio.beltran@email.com', '0937-890-1234', '844 Pakil, Laguna', 'juliob', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(63, 'Nora', 'Montoya', 'Maldonado', 'nora.maldonado@email.com', '0948-901-2345', '955 Pangil, Laguna', 'noram', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(64, 'Alfonso', 'Santana', 'Cisneros', 'alfonso.cisneros@email.com', '0959-012-3456', '166 Siniloan, Laguna', 'alfonsoc', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'parent', '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(65, 'Heihachi', '', 'Mishima', 'heimishima@gmail.com', '09093242423', 'Caloocan City', 'heimishima', '$2y$10$oqZexOguKte9vaGf2XpyjOLtmVSs4R2eT85op9CSJmvCvL7VP2GDy', 'parent', '2025-10-06 20:55:48', '2025-10-06 21:42:59', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `schedule`
--

CREATE TABLE `schedule` (
  `schedule_id` int(11) NOT NULL,
  `schedule_time` time NOT NULL,
  `day_of_week` enum('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') DEFAULT NULL,
  `class_id` int(11) NOT NULL,
  `teacher_id` int(11) NOT NULL,
  `duration_minutes` int(11) DEFAULT 60,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `staff_id` int(11) NOT NULL,
  `staff_firstname` varchar(50) NOT NULL,
  `staff_middlename` varchar(50) DEFAULT NULL,
  `staff_lastname` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) DEFAULT 'staff',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`staff_id`, `staff_firstname`, `staff_middlename`, `staff_lastname`, `email`, `contact`, `username`, `password`, `role`, `created_at`, `updated_at`) VALUES
(3, 'Jenny', '', 'Bigcas', 'jennybigcas@gmail.com', '09965217008', 'jennybigcas', '$2y$10$oweLNQjLxqkmjoF5k899bewmewJh9ZC6leQ.mAQ4deRN0BItOvwtG', 'staff', '2025-09-29 19:57:36', '2025-09-30 06:09:51'),
(14, 'Glennies', 'Valerie', 'Aquino', 'aquinoglennies31@gmail.com', '09383684124', 'glennies', '$2y$10$RWayotLU2fTuzy62NV4FlOsOvhLVMhcO9MqYqGoqkJqCMns95R1KO', 'staff', '2025-10-01 08:26:36', '2025-10-06 18:47:49'),
(15, 'Lyndon Vic', '', 'Garcia', 'lyndongrca@gmail.com', '09813907347', 'lyndongrca', '$2y$10$ZHTo6on4CDkkRt8NwDzCxOCXAZrtez78cvTpkJ/7xm1Pq8IaaIWo2', 'staff', '2025-10-06 14:40:57', '2025-10-06 14:40:57');

-- --------------------------------------------------------

--
-- Table structure for table `student`
--

CREATE TABLE `student` (
  `student_id` int(11) NOT NULL,
  `student_firstname` varchar(50) NOT NULL,
  `student_middlename` varchar(50) DEFAULT NULL,
  `student_lastname` varchar(50) NOT NULL,
  `birthday` date NOT NULL,
  `gender` enum('Male','Female','Other') NOT NULL,
  `address` text DEFAULT NULL,
  `role` varchar(20) DEFAULT 'student',
  `parent_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `status` enum('active','pending','inactive') DEFAULT 'pending'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `student`
--

INSERT INTO `student` (`student_id`, `student_firstname`, `student_middlename`, `student_lastname`, `birthday`, `gender`, `address`, `role`, `parent_id`, `created_at`, `updated_at`, `status`) VALUES
(2, 'Daniel', 'Michael', 'Johnson', '2021-08-22', 'Male', '123 Main St, City, State', 'student', 1, '2025-09-29 18:15:20', '2025-10-02 06:17:03', 'active'),
(3, 'Sophia', 'Marie', 'Garcia', '2020-12-10', 'Female', '456 Oak Ave, City, State', 'student', 2, '2025-09-29 18:15:20', '2025-10-02 05:30:46', 'active'),
(4, 'Hyacinth', '', 'Valderama', '2020-04-20', 'Female', 'Blk 8 Lot 8, Yes Village, Bagumbong, Caloocan City', 'student', 3, '2025-09-29 19:13:26', '2025-10-02 06:16:57', 'active'),
(5, 'Christopher John', '', 'Ognayon', '2020-05-20', 'Male', 'Blk 8 Lot 8, Recomville 3, Bagumbong, Caloocan City', 'student', 5, '2025-09-30 08:01:56', '2025-10-02 05:10:07', 'active'),
(6, 'Haxor', '', 'Tan', '2023-08-10', 'Male', 'Villa Luisa, Caloocan City', 'student', 6, '2025-10-01 08:20:28', '2025-10-02 06:16:48', 'active'),
(7, 'Billy', '', 'Manlatac', '2021-03-20', 'Male', 'Caloocan City', 'student', 7, '2025-10-01 09:19:17', '2025-10-02 05:30:37', 'active'),
(8, 'Shearwin ', 'Nazareno', 'Galado ', '2020-03-15', 'Male', 'Bagong Silang Phase D5, Caloocan City', 'student', 8, '2025-10-01 15:04:16', '2025-10-06 21:42:59', 'active'),
(9, 'Tristan', '', 'Remiendo', '2019-02-09', 'Male', 'North Olympus Homes, Caloocan City', 'student', 9, '2025-10-02 14:35:58', '2025-10-03 14:49:51', 'active'),
(10, 'Reya', '', 'Handula', '2020-04-29', 'Female', 'Caloocan City', 'student', 10, '2025-10-03 14:41:16', '2025-10-06 21:42:59', 'active'),
(11, 'Charles', '', 'Dumalingan', '2019-09-29', 'Male', 'Llano, Deparo, Caloocan City', 'student', 11, '2025-10-03 15:33:10', '2025-10-06 14:38:41', 'active'),
(12, 'Prince Mark', '', 'Suerte', '2020-05-30', 'Male', 'Unity Ville, Bagumbong, Caloocan City', 'student', 12, '2025-10-03 16:03:26', '2025-10-06 16:53:06', 'active'),
(13, 'Ferdinand ', 'Rejuso', 'Tanilon', '2020-04-01', 'Male', 'Caloocan city', 'student', 13, '2025-10-06 07:34:50', '2025-10-06 16:02:17', 'active'),
(14, 'Skarlet', '', 'Dumaon', '2020-01-04', 'Female', 'Caloocan City', 'student', 14, '2025-10-06 17:28:46', '2025-10-06 17:29:13', 'active'),
(15, 'Miguel', 'Reyes', 'Santos', '2020-03-15', 'Male', '123 Quezon City, Metro Manila', 'student', 9, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(16, 'Sofia', 'Gonzales', 'Dela Cruz', '2020-07-22', 'Female', '456 Taguig City, Metro Manila', 'student', 10, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(17, 'Lucas', 'Tan', 'Lim', '2021-01-10', 'Male', '789 Makati City, Metro Manila', 'student', 11, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(18, 'Isabella', 'Villanueva', 'Romero', '2020-11-05', 'Female', '321 Pasig City, Metro Manila', 'student', 12, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(19, 'Mateo', 'Castillo', 'Mendoza', '2021-04-18', 'Male', '654 Mandaluyong City, Metro Manila', 'student', 13, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(20, 'Valentina', 'Aquino', 'Navarro', '2020-09-30', 'Female', '987 San Juan City, Metro Manila', 'student', 14, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(21, 'Diego', 'Ramos', 'Fernandez', '2021-02-14', 'Male', '147 Paranaque City, Metro Manila', 'student', 15, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(22, 'Camila', 'Cruz', 'Torres', '2020-12-25', 'Female', '258 Las Pinas City, Metro Manila', 'student', 16, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(23, 'Samuel', 'Ortega', 'Gutierrez', '2021-06-08', 'Male', '369 Muntinlupa City, Metro Manila', 'student', 17, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(24, 'Emma', 'Diaz', 'Rivera', '2020-08-12', 'Female', '741 Marikina City, Metro Manila', 'student', 18, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(25, 'Daniel', 'Salazar', 'Vargas', '2021-03-03', 'Male', '852 Valenzuela City, Metro Manila', 'student', 19, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(26, 'Olivia', 'Morales', 'Perez', '2020-05-20', 'Female', '963 Malabon City, Metro Manila', 'student', 20, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(27, 'Alexander', 'Jimenez', 'Herrera', '2021-07-17', 'Male', '159 Navotas City, Metro Manila', 'student', 21, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(28, 'Mia', 'Silva', 'Lopez', '2020-10-11', 'Female', '753 Caloocan City, Metro Manila', 'student', 22, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(29, 'Benjamin', 'Rojas', 'Martinez', '2021-01-29', 'Male', '486 Pasay City, Metro Manila', 'student', 23, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(30, 'Ava', 'Vega', 'Sanchez', '2020-04-07', 'Female', '279 Pateros, Metro Manila', 'student', 24, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(31, 'James', 'Peralta', 'Ramirez', '2021-09-14', 'Male', '624 Cainta, Rizal', 'student', 25, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(32, 'Charlotte', 'Molina', 'Flores', '2020-11-23', 'Female', '837 Antipolo, Rizal', 'student', 26, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(33, 'Elijah', 'Rios', 'Castro', '2021-05-06', 'Male', '492 Taytay, Rizal', 'student', 27, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(34, 'Amelia', 'Medina', 'Ortiz', '2020-02-19', 'Female', '615 Angono, Rizal', 'student', 28, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(35, 'Lucas', 'Guerrero', 'Chavez', '2021-08-02', 'Male', '738 Binangonan, Rizal', 'student', 29, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(36, 'Harper', 'Cordero', 'Reyes', '2020-12-31', 'Female', '851 Rodriguez, Rizal', 'student', 30, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(37, 'Michael', 'Miranda', 'Santiago', '2021-04-13', 'Male', '964 San Mateo, Rizal', 'student', 31, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(38, 'Evelyn', 'Valdez', 'Acosta', '2020-06-26', 'Female', '177 Baras, Rizal', 'student', 32, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(39, 'Logan', 'Ponce', 'Marquez', '2021-10-09', 'Male', '288 Cardona, Rizal', 'student', 33, '2025-10-06 19:28:47', '2025-10-06 19:34:39', 'active'),
(40, 'Abigail', 'Cabrera', 'Del Rosario', '2020-03-22', 'Female', '399 Morong, Rizal', 'student', 34, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(41, 'Ethan', 'Fuentes', 'Bautista', '2021-07-05', 'Male', '511 Pililla, Rizal', 'student', 35, '2025-10-06 19:28:47', '2025-10-06 19:43:27', 'active'),
(42, 'Emily', 'Rangel', 'Bernal', '2020-09-18', 'Female', '622 Tanay, Rizal', 'student', 36, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(43, 'Jacob', 'Serrano', 'Maldonado', '2021-01-01', 'Male', '733 Teresa, Rizal', 'student', 37, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(44, 'Elizabeth', 'Mejia', 'Suarez', '2020-05-14', 'Female', '844 Jala-Jala, Rizal', 'student', 38, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(45, 'David', 'Aguilar', 'Zamora', '2021-08-27', 'Male', '955 Montalban, Rizal', 'student', 39, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(46, 'Sofia', 'Padilla', 'Rojas', '2020-11-10', 'Female', '166 San Pedro, Laguna', 'student', 40, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(47, 'Joseph', 'Vazquez', 'Campos', '2021-02-23', 'Male', '277 Biñan, Laguna', 'student', 41, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(48, 'Avery', 'Mendez', 'Luna', '2020-04-16', 'Female', '388 Calamba, Laguna', 'student', 42, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(49, 'Jackson', 'Carrillo', 'Espinoza', '2021-06-29', 'Male', '499 Santa Rosa, Laguna', 'student', 43, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(50, 'Ella', 'Montes', 'Valenzuela', '2020-10-12', 'Female', '511 Cabuyao, Laguna', 'student', 44, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(51, 'Sebastian', 'Leon', 'Paredes', '2021-12-25', 'Male', '622 San Pablo, Laguna', 'student', 45, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(52, 'Scarlett', 'Figueroa', 'Cortes', '2020-03-08', 'Female', '733 Los Baños, Laguna', 'student', 46, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(53, 'Aiden', 'Rivas', 'Nunez', '2021-05-21', 'Male', '844 Calauan, Laguna', 'student', 47, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(54, 'Grace', 'Ochoa', 'Salas', '2020-08-04', 'Female', '955 Bay, Laguna', 'student', 48, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(55, 'Carter', 'Cervantes', 'Vega', '2021-11-17', 'Male', '166 Victoria, Laguna', 'student', 49, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(56, 'Chloe', 'Galvan', 'Mora', '2020-01-30', 'Female', '277 Nagcarlan, Laguna', 'student', 50, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(57, 'Jayden', 'Velázquez', 'Solís', '2021-04-12', 'Male', '388 Rizal, Laguna', 'student', 51, '2025-10-06 19:28:47', '2025-10-06 21:42:59', 'active'),
(58, 'Victoria', 'Lozano', 'Rosales', '2020-07-25', 'Female', '499 Liliw, Laguna', 'student', 52, '2025-10-06 19:28:47', '2025-10-06 19:41:09', 'active'),
(59, 'Gavin', 'Escobar', 'De Leon', '2021-10-08', 'Male', '511 Majayjay, Laguna', 'student', 53, '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(60, 'Riley', 'Corona', 'Caballero', '2020-12-21', 'Female', '622 Pagsanjan, Laguna', 'student', 54, '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(61, 'Isaac', 'Bernabe', 'Trevino', '2021-03-06', 'Male', '733 Paete, Laguna', 'student', 55, '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(62, 'Lily', 'Beltran', 'Rios', '2020-05-19', 'Female', '844 Pakil, Laguna', 'student', 56, '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(63, 'Luke', 'Maldonado', 'Montoya', '2021-08-01', 'Male', '955 Pangil, Laguna', 'student', 57, '2025-10-06 19:28:47', '2025-10-06 20:40:00', 'active'),
(64, 'Hannah', 'Cisneros', 'Santana', '2020-10-24', 'Female', '166 Siniloan, Laguna', 'student', 58, '2025-10-06 19:28:47', '2025-10-06 19:28:47', 'pending'),
(65, 'Reina', '', 'Mishima', '2020-08-20', 'Female', 'Caloocan City', 'student', 65, '2025-10-06 20:55:48', '2025-10-06 21:42:59', 'active');

-- --------------------------------------------------------

--
-- Table structure for table `teacher`
--

CREATE TABLE `teacher` (
  `teacher_id` int(11) NOT NULL,
  `teacher_firstname` varchar(50) NOT NULL,
  `teacher_middlename` varchar(50) DEFAULT NULL,
  `teacher_lastname` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `contact` varchar(20) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(20) DEFAULT 'teacher',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `teacher`
--

INSERT INTO `teacher` (`teacher_id`, `teacher_firstname`, `teacher_middlename`, `teacher_lastname`, `email`, `contact`, `username`, `password`, `role`, `created_at`, `updated_at`) VALUES
(1, 'Robert', 'James', 'Wilson', 'robert.wilson@school.edu', '09965219060', 'robertw', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher', '2025-09-29 18:15:20', '2025-10-01 02:44:01'),
(2, 'Sarah', 'Elizabeth', 'Brown', 'sarah.brown@school.edu', '09922345678', 'sarahb', '$2b$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher', '2025-09-29 18:15:20', '2025-09-30 08:24:49'),
(3, 'Christopher John', '', 'Tindongan', 'christopherjohn@gmail.com', '09934210043', 'christindongan', '$2y$10$AUU87FE9jor274DZ/YuE8ePzQM49NFWyYt4J8xYkjUVm8t9J2hKq2', 'teacher', '2025-09-30 01:29:32', '2025-10-01 02:48:03'),
(4, 'Christopher John', '', 'Ognayon', 'christopher@gmail.com', '09925218864', 'cjognayon', '$2y$10$ESg29vVGpn/1zP6UAjJHHOFzbhpmvrwTFagP/Fl7F9xSkV9xDY.yO', 'teacher', '2025-10-01 00:31:39', '2025-10-01 00:31:39'),
(6, 'Michael', 'Flores', 'Petras', 'mikaelptrs@gmail.com', '09813907347', 'khelpas', '$2y$10$evmrbjdG6.nRE.GvIi/hBO1/bKUI9squsu5rcUzQVYIvgKdCVGJMC', 'teacher', '2025-10-06 14:45:53', '2025-10-06 14:45:53');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`admin_id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`attendance_id`),
  ADD UNIQUE KEY `unique_attendance` (`attendance_date`,`student_id`,`class_id`,`schedule_id`),
  ADD KEY `idx_attendance_student` (`student_id`),
  ADD KEY `idx_attendance_class` (`class_id`),
  ADD KEY `idx_attendance_schedule` (`schedule_id`),
  ADD KEY `idx_attendance_teacher` (`teacher_id`);

--
-- Indexes for table `class`
--
ALTER TABLE `class`
  ADD PRIMARY KEY (`class_id`),
  ADD UNIQUE KEY `unique_class_year` (`class_name`,`academic_year`),
  ADD KEY `idx_class_teacher` (`teacher_id`);

--
-- Indexes for table `class_student`
--
ALTER TABLE `class_student`
  ADD PRIMARY KEY (`class_student_id`),
  ADD UNIQUE KEY `unique_class_student` (`class_id`,`student_id`),
  ADD KEY `idx_class_student_class` (`class_id`),
  ADD KEY `idx_class_student_student` (`student_id`);

--
-- Indexes for table `documents`
--
ALTER TABLE `documents`
  ADD PRIMARY KEY (`document_id`),
  ADD KEY `parent_id` (`parent_id`),
  ADD KEY `student_id` (`student_id`);

--
-- Indexes for table `enrollment_form`
--
ALTER TABLE `enrollment_form`
  ADD PRIMARY KEY (`enrollment_id`),
  ADD KEY `idx_enrollment_student` (`student_id`),
  ADD KEY `idx_enrollment_parent` (`parent_id`);

--
-- Indexes for table `inventory_items`
--
ALTER TABLE `inventory_items`
  ADD PRIMARY KEY (`item_id`);

--
-- Indexes for table `item_requests`
--
ALTER TABLE `item_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `teacher_id` (`teacher_id`),
  ADD KEY `item_id` (`item_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `idx_notifications_user` (`user_id`,`user_type`),
  ADD KEY `idx_notifications_read` (`is_read`),
  ADD KEY `idx_notifications_created_by` (`created_by`);

--
-- Indexes for table `parent`
--
ALTER TABLE `parent`
  ADD PRIMARY KEY (`parent_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `schedule`
--
ALTER TABLE `schedule`
  ADD PRIMARY KEY (`schedule_id`),
  ADD KEY `idx_schedule_class` (`class_id`),
  ADD KEY `idx_schedule_teacher` (`teacher_id`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`staff_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `unique_staff_name` (`staff_firstname`,`staff_lastname`);

--
-- Indexes for table `student`
--
ALTER TABLE `student`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `unique_student_name_birth` (`student_firstname`,`student_lastname`,`birthday`),
  ADD KEY `idx_student_parent` (`parent_id`);

--
-- Indexes for table `teacher`
--
ALTER TABLE `teacher`
  ADD PRIMARY KEY (`teacher_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `unique_teacher_name` (`teacher_firstname`,`teacher_lastname`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `admin_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `attendance_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `class`
--
ALTER TABLE `class`
  MODIFY `class_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `class_student`
--
ALTER TABLE `class_student`
  MODIFY `class_student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=257;

--
-- AUTO_INCREMENT for table `documents`
--
ALTER TABLE `documents`
  MODIFY `document_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `enrollment_form`
--
ALTER TABLE `enrollment_form`
  MODIFY `enrollment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;

--
-- AUTO_INCREMENT for table `inventory_items`
--
ALTER TABLE `inventory_items`
  MODIFY `item_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `item_requests`
--
ALTER TABLE `item_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `parent`
--
ALTER TABLE `parent`
  MODIFY `parent_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;

--
-- AUTO_INCREMENT for table `schedule`
--
ALTER TABLE `schedule`
  MODIFY `schedule_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `staff_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `student`
--
ALTER TABLE `student`
  MODIFY `student_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=66;

--
-- AUTO_INCREMENT for table `teacher`
--
ALTER TABLE `teacher`
  MODIFY `teacher_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `attendance`
--
ALTER TABLE `attendance`
  ADD CONSTRAINT `attendance_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_2` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_3` FOREIGN KEY (`schedule_id`) REFERENCES `schedule` (`schedule_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `attendance_ibfk_4` FOREIGN KEY (`teacher_id`) REFERENCES `teacher` (`teacher_id`) ON DELETE CASCADE;

--
-- Constraints for table `class`
--
ALTER TABLE `class`
  ADD CONSTRAINT `class_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teacher` (`teacher_id`) ON DELETE SET NULL;

--
-- Constraints for table `class_student`
--
ALTER TABLE `class_student`
  ADD CONSTRAINT `class_student_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `class_student_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE;

--
-- Constraints for table `documents`
--
ALTER TABLE `documents`
  ADD CONSTRAINT `documents_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `parent` (`parent_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `documents_ibfk_2` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE;

--
-- Constraints for table `enrollment_form`
--
ALTER TABLE `enrollment_form`
  ADD CONSTRAINT `enrollment_form_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `student` (`student_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `enrollment_form_ibfk_2` FOREIGN KEY (`parent_id`) REFERENCES `parent` (`parent_id`) ON DELETE CASCADE;

--
-- Constraints for table `item_requests`
--
ALTER TABLE `item_requests`
  ADD CONSTRAINT `item_requests_ibfk_1` FOREIGN KEY (`teacher_id`) REFERENCES `teacher` (`teacher_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `item_requests_ibfk_2` FOREIGN KEY (`item_id`) REFERENCES `inventory_items` (`item_id`) ON DELETE CASCADE;

--
-- Constraints for table `schedule`
--
ALTER TABLE `schedule`
  ADD CONSTRAINT `schedule_ibfk_1` FOREIGN KEY (`class_id`) REFERENCES `class` (`class_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `schedule_ibfk_2` FOREIGN KEY (`teacher_id`) REFERENCES `teacher` (`teacher_id`) ON DELETE CASCADE;

--
-- Constraints for table `student`
--
ALTER TABLE `student`
  ADD CONSTRAINT `student_ibfk_1` FOREIGN KEY (`parent_id`) REFERENCES `parent` (`parent_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
