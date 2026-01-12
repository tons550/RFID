-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 07, 2025 at 02:42 PM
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
-- Database: `rfid_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `password_hash`, `created_at`) VALUES
(1, 'tony', '$2y$10$I0JnbPp/FutHX9HUMwH24OuxdPw4ZZsUtDbDMluWgKjPnI9V7S1RS', '2025-08-20 03:34:51'),
(2, 'tonyy', '$2y$10$NV3G5l4XTx.WbaZgLNL4nuAZXYGBh25mznZkkNsorTarKp8JO6KQ6', '2025-10-25 02:57:14');

-- --------------------------------------------------------

--
-- Table structure for table `attendance`
--

CREATE TABLE `attendance` (
  `id` int(11) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `student_name` varchar(100) DEFAULT NULL,
  `date` date NOT NULL,
  `time_in` time NOT NULL,
  `status` varchar(20) DEFAULT 'present',
  `department_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `time_out` time DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `attendance`
--

INSERT INTO `attendance` (`id`, `student_id`, `student_name`, `date`, `time_in`, `status`, `department_id`, `created_at`, `time_out`) VALUES
(1, '200875', 'Reggie Buenavista', '2025-11-07', '18:24:29', 'present', 5, '2025-11-07 10:18:24', '18:18:43'),
(2, '221871', 'Marc Latoja', '2025-11-07', '21:38:21', 'present', 4, '2025-11-07 13:38:21', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `departments`
--

CREATE TABLE `departments` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `departments`
--

INSERT INTO `departments` (`id`, `name`) VALUES
(5, 'College Of Arts & Sciences'),
(2, 'College of Education'),
(1, 'College of Engineering'),
(4, 'College of Industrial Technology'),
(6, 'College of Nursing Health & Sciences');

-- --------------------------------------------------------

--
-- Table structure for table `entry_logs`
--

CREATE TABLE `entry_logs` (
  `id` int(11) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `rfid_uid` varchar(100) NOT NULL,
  `entry_time` datetime NOT NULL,
  `entry_type` enum('entry','exit') DEFAULT 'entry',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `entry_logs`
--

INSERT INTO `entry_logs` (`id`, `student_id`, `first_name`, `last_name`, `rfid_uid`, `entry_time`, `entry_type`, `created_at`) VALUES
(1, '200875', 'Reggie', 'Buenavista', '0036580156', '2025-11-07 18:18:24', 'entry', '2025-11-07 10:18:24'),
(2, '200875', 'Reggie', 'Buenavista', '0036580156', '2025-11-07 18:18:43', 'exit', '2025-11-07 10:18:43'),
(3, '200875', 'Reggie', 'Buenavista', '0036580156', '2025-11-07 18:24:29', 'entry', '2025-11-07 10:24:29'),
(4, '221871', 'Marc', 'Latoja', '0036564365', '2025-11-07 21:38:21', 'entry', '2025-11-07 13:38:21');

-- --------------------------------------------------------

--
-- Stand-in structure for view `monitoring_view`
-- (See below for the actual view)
--
CREATE TABLE `monitoring_view` (
);

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `student_id` varchar(20) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `middle_initial` varchar(5) DEFAULT NULL,
  `department_id` int(11) DEFAULT NULL,
  `rfid_uid` varchar(64) DEFAULT NULL,
  `year_level` varchar(20) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `contact_number` varchar(20) DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `emergency_contact_name` varchar(100) DEFAULT NULL,
  `emergency_contact_number` varchar(20) DEFAULT NULL,
  `is_inside` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`student_id`, `first_name`, `last_name`, `middle_initial`, `department_id`, `rfid_uid`, `year_level`, `photo_path`, `created_at`, `contact_number`, `course`, `emergency_contact_name`, `emergency_contact_number`, `is_inside`) VALUES
('200875', 'Reggie', 'Buenavista', 'V', 5, '0036580156', '4th Year', 'uploads/68f9f7cb5f22f_9b4c1fc3-b201-412c-908d-dfe09b6b4e26.jfif', '2025-10-23 09:39:23', '09494181429', 'BS Information Technology', 'Nelson Gruta', '09124343128', 0),
('221871', 'Marc', 'Latoja', 'D', 4, '0036564365', '2nd Year', 'uploads/690df63c712e1_marc.jpg', '2025-11-07 13:38:04', '09126291787', 'BSIT - Electrical', 'Minerva Basada', '09124343128', 0),
('221875', 'Anthony', 'Ocenar', 'D', 5, '0036547737', '3rd Year', 'uploads/68f84052d5b8f_c1d5886a-b0a2-4192-ad54-bce665fa07e3.jfif', '2025-10-22 02:24:18', '09126291796', 'BS Information Technology', 'Gil Ocenar', '09124343123', 0);

-- --------------------------------------------------------

--
-- Structure for view `monitoring_view`
--
DROP TABLE IF EXISTS `monitoring_view`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `monitoring_view`  AS SELECT `a`.`id` AS `id`, `s`.`student_id` AS `student_id`, concat(`s`.`last_name`,', ',`s`.`first_name`,ifnull(concat(' ',`s`.`middle_initial`),'')) AS `name`, `d`.`name` AS `department`, `s`.`course` AS `course`, `s`.`rfid_uid` AS `rfid_uid`, `a`.`entry_time` AS `entry_time`, `a`.`exit_time` AS `exit_time`, CASE WHEN `a`.`exit_time` is null THEN 'Present' ELSE 'Left' END AS `status` FROM ((`attendance` `a` join `students` `s` on(`s`.`student_id` = `a`.`student_id`)) left join `departments` `d` on(`d`.`id` = `s`.`department_id`)) ORDER BY `a`.`entry_time` DESC ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `attendance`
--
ALTER TABLE `attendance`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `departments`
--
ALTER TABLE `departments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `entry_logs`
--
ALTER TABLE `entry_logs`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`student_id`),
  ADD UNIQUE KEY `rfid_uid` (`rfid_uid`),
  ADD KEY `fk_students_department` (`department_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `attendance`
--
ALTER TABLE `attendance`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `departments`
--
ALTER TABLE `departments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `entry_logs`
--
ALTER TABLE `entry_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `fk_students_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
