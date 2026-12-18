-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 18, 2026 at 05:07 PM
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
-- Database: `sakayta_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `api_keys`
--

CREATE TABLE `api_keys` (
  `api_key_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `key_name` varchar(100) NOT NULL,
  `key_hash` char(64) NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `expires_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `destinations`
--

CREATE TABLE `destinations` (
  `destination_id` int(11) NOT NULL,
  `destination_name` varchar(150) NOT NULL,
  `municipality` varchar(100) NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `destinations`
--

INSERT INTO `destinations` (`destination_id`, `destination_name`, `municipality`, `latitude`, `longitude`, `is_active`, `created_at`) VALUES
(1, 'Mati City', 'Mati City', NULL, NULL, 1, '2026-12-07 13:19:32'),
(2, 'Banaybanay', 'Banaybanay', NULL, NULL, 1, '2026-12-07 13:19:32'),
(3, 'Lupon', 'Lupon', NULL, NULL, 1, '2026-12-07 13:19:32'),
(4, 'San Isidro', 'San Isidro', NULL, NULL, 1, '2026-12-07 13:19:32'),
(5, 'Governor Generoso', 'Governor Generoso', NULL, NULL, 1, '2026-12-07 13:19:32'),
(6, 'Tarragona', 'Tarragona', NULL, NULL, 1, '2026-12-07 13:19:32'),
(7, 'Manay', 'Manay', NULL, NULL, 1, '2026-12-07 13:19:32'),
(8, 'Caraga', 'Caraga', NULL, NULL, 1, '2026-12-07 13:19:32'),
(9, 'Baganga', 'Baganga', NULL, NULL, 1, '2026-12-07 13:19:32'),
(10, 'Cateel', 'Cateel', NULL, NULL, 1, '2026-12-07 13:19:32'),
(11, 'Boston', 'Boston', NULL, NULL, 1, '2026-12-07 13:19:32');

-- --------------------------------------------------------

--
-- Table structure for table `drivers`
--

CREATE TABLE `drivers` (
  `driver_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `license_number` varchar(50) DEFAULT NULL,
  `license_expiry` date DEFAULT NULL,
  `availability_status` enum('available','unavailable') DEFAULT 'unavailable',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `driver_vehicle_verifications`
--

CREATE TABLE `driver_vehicle_verifications` (
  `verification_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `submitted_vehicle_type` enum('Bus','Van') NOT NULL,
  `submitted_plate_number` varchar(30) NOT NULL,
  `submitted_unit_number` varchar(50) DEFAULT NULL,
  `submitted_operator` varchar(150) NOT NULL,
  `license_document` varchar(255) NOT NULL,
  `authorization_document` varchar(255) NOT NULL,
  `verification_status` enum('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending',
  `admin_remarks` text DEFAULT NULL,
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `submitted_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `notification_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `notification_type` enum('trip','pickup','account','system') DEFAULT 'system',
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `passengers`
--

CREATE TABLE `passengers` (
  `passenger_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `address` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pickup_requests`
--

CREATE TABLE `pickup_requests` (
  `request_id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `pickup_stop_id` int(11) DEFAULT NULL,
  `dropoff_stop_id` int(11) DEFAULT NULL,
  `passenger_id` int(11) NOT NULL,
  `pickup_address` varchar(255) NOT NULL,
  `pickup_latitude` decimal(10,7) NOT NULL,
  `pickup_longitude` decimal(10,7) NOT NULL,
  `number_of_seats` int(11) NOT NULL DEFAULT 1,
  `passenger_notes` text DEFAULT NULL,
  `driver_notes` text DEFAULT NULL,
  `request_status` enum('pending','confirmed','rejected','picked_up','completed','cancelled') DEFAULT 'pending',
  `requested_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `confirmed_at` datetime DEFAULT NULL,
  `picked_up_at` datetime DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `remember_tokens`
--

CREATE TABLE `remember_tokens` (
  `token_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `selector` varchar(64) NOT NULL,
  `token_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `routes`
--

CREATE TABLE `routes` (
  `route_id` int(11) NOT NULL,
  `origin_id` int(11) NOT NULL,
  `destination_id` int(11) NOT NULL,
  `route_name` varchar(150) NOT NULL,
  `distance_km` decimal(8,2) DEFAULT NULL,
  `estimated_duration_minutes` int(11) DEFAULT NULL,
  `route_status` enum('active','inactive') DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `routes`
--

INSERT INTO `routes` (`route_id`, `origin_id`, `destination_id`, `route_name`, `distance_km`, `estimated_duration_minutes`, `route_status`, `created_at`) VALUES
(1, 1, 2, 'Mati City - Banaybanay', 40.00, 60, 'active', '2026-12-09 17:02:59'),
(2, 2, 1, 'Banaybanay - Mati', 40.00, 60, 'active', '2026-12-15 08:51:03'),
(3, 5, 1, 'Governor Generoso - Mati', 40.00, 90, 'active', '2026-12-15 08:51:03'),
(4, 11, 1, 'Boston - Mati', 150.00, 360, 'active', '2026-12-15 08:51:03'),
(5, 1, 5, 'Mati - Governor Generoso', 40.00, 90, 'active', '2026-12-15 08:58:25'),
(6, 1, 11, 'Mati - Boston', 150.00, 360, 'active', '2026-12-15 08:58:25');

-- --------------------------------------------------------

--
-- Table structure for table `route_schedule_templates`
--

CREATE TABLE `route_schedule_templates` (
  `template_id` int(11) NOT NULL,
  `route_id` int(11) NOT NULL,
  `vehicle_category` enum('bus','van') NOT NULL,
  `departure_time` time NOT NULL,
  `travel_duration_minutes` int(11) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `route_stops`
--

CREATE TABLE `route_stops` (
  `stop_id` int(11) NOT NULL,
  `route_id` int(11) NOT NULL,
  `terminal_id` int(11) DEFAULT NULL,
  `stop_name` varchar(150) NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `stop_order` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `route_stops`
--

INSERT INTO `route_stops` (`stop_id`, `route_id`, `terminal_id`, `stop_name`, `latitude`, `longitude`, `stop_order`, `created_at`) VALUES
(1, 1, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 1, '2026-12-15 06:02:03'),
(2, 1, 3, 'Banaybanay Transport Terminal', 6.9700175, 126.0124186, 4, '2026-12-15 06:02:03'),
(3, 1, 4, 'Lupon Transport Terminal', 6.8970837, 126.0120935, 3, '2026-12-15 06:02:03'),
(4, 1, 11, 'San Isidro Transport Terminal', 6.8345368, 126.0869840, 2, '2026-12-15 06:02:03'),
(8, 2, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 4, '2026-12-15 09:00:14'),
(9, 2, 3, 'Banaybanay Transport Terminal', 6.9700175, 126.0124186, 1, '2026-12-15 09:00:14'),
(10, 2, 4, 'Lupon Transport Terminal', 6.8970837, 126.0120935, 2, '2026-12-15 09:00:14'),
(11, 2, 11, 'San Isidro Transport Terminal', 6.8345368, 126.0869840, 3, '2026-12-15 09:00:14'),
(15, 6, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 1, '2026-12-15 09:13:37'),
(16, 6, 5, 'Tarragona Transport Terminal', 7.0442389, 126.4495651, 2, '2026-12-15 09:13:37'),
(17, 6, 6, 'Manay Transport Terminal', 7.2110185, 126.5327554, 3, '2026-12-15 09:13:37'),
(18, 6, 7, 'Caraga Transport Terminal', 7.3305669, 126.5627489, 4, '2026-12-15 09:13:37'),
(19, 6, 9, 'Baganga Transport Terminal', 7.5936530, 126.5613350, 5, '2026-12-15 09:13:37'),
(20, 6, 8, 'Cateel Transport Terminal', 7.7970320, 126.4517124, 6, '2026-12-15 09:13:37'),
(21, 6, 10, 'Boston Transport Terminal', 7.8698570, 126.3755377, 7, '2026-12-15 09:13:37'),
(22, 4, 10, 'Boston Transport Terminal', 7.8698570, 126.3755377, 1, '2026-12-15 09:13:47'),
(23, 4, 8, 'Cateel Transport Terminal', 7.7970320, 126.4517124, 2, '2026-12-15 09:13:47'),
(24, 4, 9, 'Baganga Transport Terminal', 7.5936530, 126.5613350, 3, '2026-12-15 09:13:47'),
(25, 4, 7, 'Caraga Transport Terminal', 7.3305669, 126.5627489, 4, '2026-12-15 09:13:47'),
(26, 4, 6, 'Manay Transport Terminal', 7.2110185, 126.5327554, 5, '2026-12-15 09:13:47'),
(27, 4, 5, 'Tarragona Transport Terminal', 7.0442389, 126.4495651, 6, '2026-12-15 09:13:47'),
(28, 4, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 7, '2026-12-15 09:13:47'),
(29, 5, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 1, '2026-12-15 09:14:56'),
(30, 5, 12, 'Governor Generoso Transport Terminal 1', 6.6389460, 126.0747880, 2, '2026-12-15 09:14:56'),
(31, 5, 13, 'Governor Generoso Transport Terminal 2', 6.6275220, 126.0792510, 3, '2026-12-15 09:14:56'),
(32, 3, 13, 'Governor Generoso Transport Terminal 2', 6.6275220, 126.0792510, 1, '2026-12-15 09:14:56'),
(33, 3, 12, 'Governor Generoso Transport Terminal 1', 6.6389460, 126.0747880, 2, '2026-12-15 09:14:56'),
(34, 3, 1, 'Mati City Transport Terminal', 6.9574090, 126.2077264, 3, '2026-12-15 09:14:56');

-- --------------------------------------------------------

--
-- Table structure for table `terminals`
--

CREATE TABLE `terminals` (
  `terminal_id` int(11) NOT NULL,
  `destination_id` int(11) NOT NULL,
  `terminal_name` varchar(150) NOT NULL,
  `terminal_address` varchar(255) NOT NULL,
  `latitude` decimal(10,7) NOT NULL,
  `longitude` decimal(10,7) NOT NULL,
  `terminal_type` enum('bus','van','both') NOT NULL DEFAULT 'both',
  `terminal_description` text DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `terminals`
--

INSERT INTO `terminals` (`terminal_id`, `destination_id`, `terminal_name`, `terminal_address`, `latitude`, `longitude`, `terminal_type`, `terminal_description`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 1, 'Mati City Transport Terminal', 'Mati City, Davao Oriental', 6.9574090, 126.2077264, 'both', 'Designated boarding and departure area for bus and van passengers. Walk-in passengers may board subject to available seats.', 1, '2026-12-13 14:28:10', '2026-12-13 14:30:31'),
(3, 2, 'Banaybanay Transport Terminal', 'Banaybanay, Davao Oriental', 6.9700175, 126.0124186, 'both', NULL, 1, '2026-12-14 15:14:59', '2026-12-14 15:14:59'),
(4, 3, 'Lupon Transport Terminal', 'Lupon, Davao Oriental', 6.8970837, 126.0120935, 'both', NULL, 1, '2026-12-14 15:15:47', '2026-12-14 15:15:47'),
(5, 6, 'Tarragona Transport Terminal', 'Tarragona, Davao Oriental', 7.0442389, 126.4495651, 'both', NULL, 1, '2026-12-14 15:26:25', '2026-12-14 15:26:25'),
(6, 7, 'Manay Transport Terminal', 'Manay, Davao Oriental', 7.2110185, 126.5327554, 'both', NULL, 1, '2026-12-14 15:28:52', '2026-12-14 15:28:52'),
(7, 8, 'Caraga Transport Terminal', 'Caraga, Davao Oriental', 7.3305669, 126.5627489, 'both', NULL, 1, '2026-12-14 15:30:34', '2026-12-14 15:30:34'),
(8, 10, 'Cateel Transport Terminal', 'Cateel, Davao Oriental', 7.7970320, 126.4517124, 'both', NULL, 1, '2026-12-14 15:33:02', '2026-12-14 15:33:02'),
(9, 9, 'Baganga Transport Terminal', 'Baganga, Davao Oriental', 7.5936530, 126.5613350, 'both', NULL, 1, '2026-12-14 15:45:36', '2026-12-14 15:45:36'),
(10, 11, 'Boston Transport Terminal', 'Boston, Davao Oriental', 7.8698570, 126.3755377, 'both', NULL, 1, '2026-12-14 15:57:10', '2026-12-14 15:57:10'),
(11, 4, 'San Isidro Transport Terminal', 'San Isidro, Davao Oriental', 6.8345368, 126.0869840, 'both', NULL, 1, '2026-12-14 16:01:05', '2026-12-14 16:01:05'),
(12, 5, 'Governor Generoso Transport Terminal 1', 'Governor Generoso, Davao Oriental', 6.6389460, 126.0747880, 'both', NULL, 1, '2026-12-14 16:04:39', '2026-12-14 16:04:39'),
(13, 5, 'Governor Generoso Transport Terminal 2', 'Governor Generoso, Davao Oriental', 6.6275220, 126.0792510, 'both', NULL, 1, '2026-12-14 16:06:29', '2026-12-14 16:06:29');

-- --------------------------------------------------------

--
-- Table structure for table `trips`
--

CREATE TABLE `trips` (
  `trip_id` int(11) NOT NULL,
  `route_id` int(11) NOT NULL,
  `departure_terminal_id` int(11) DEFAULT NULL,
  `destination_terminal_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) NOT NULL,
  `driver_id` int(11) NOT NULL,
  `departure_date` date NOT NULL,
  `departure_time` time NOT NULL,
  `estimated_arrival` datetime DEFAULT NULL,
  `fare` decimal(10,2) NOT NULL,
  `total_seats` int(11) NOT NULL,
  `walk_in_passengers` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `trip_status` enum('scheduled','boarding','departed','completed','cancelled') DEFAULT 'scheduled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `trip_seat_availability`
-- (See below for the actual view)
--
CREATE TABLE `trip_seat_availability` (
`trip_id` int(11)
,`total_seats` int(11)
,`reserved_seats` decimal(32,0)
,`available_seats` decimal(33,0)
,`walk_in_passengers` int(10) unsigned
);

-- --------------------------------------------------------

--
-- Table structure for table `trip_stop_times`
--

CREATE TABLE `trip_stop_times` (
  `trip_stop_time_id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `stop_id` int(11) NOT NULL,
  `stop_order` int(11) NOT NULL,
  `arrival_datetime` datetime DEFAULT NULL,
  `departure_datetime` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `phone_number` varchar(20) DEFAULT NULL,
  `role` enum('admin','passenger','driver') NOT NULL DEFAULT 'passenger',
  `account_status` enum('active','pending','inactive') NOT NULL DEFAULT 'active',
  `profile_image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicles`
--

CREATE TABLE `vehicles` (
  `vehicle_id` int(11) NOT NULL,
  `type_id` int(11) NOT NULL,
  `plate_number` varchar(20) NOT NULL,
  `unit_number` varchar(50) DEFAULT NULL,
  `vehicle_name` varchar(100) NOT NULL,
  `operator_name` varchar(150) DEFAULT NULL,
  `seating_capacity` int(11) NOT NULL,
  `vehicle_status` enum('available','unavailable','maintenance') DEFAULT 'available',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `vehicle_types`
--

CREATE TABLE `vehicle_types` (
  `type_id` int(11) NOT NULL,
  `type_name` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `vehicle_types`
--

INSERT INTO `vehicle_types` (`type_id`, `type_name`, `description`) VALUES
(1, 'Bus', 'Public passenger bus'),
(2, 'Van', 'Public passenger van');

-- --------------------------------------------------------

--
-- Table structure for table `walk_in_manifest`
--

CREATE TABLE `walk_in_manifest` (
  `walk_in_id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `boarding_stop_id` int(11) NOT NULL,
  `dropoff_stop_id` int(11) NOT NULL,
  `number_of_seats` int(11) NOT NULL DEFAULT 1,
  `passenger_details` varchar(255) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `recorded_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Structure for view `trip_seat_availability`
--
DROP TABLE IF EXISTS `trip_seat_availability`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `trip_seat_availability`  AS SELECT `t`.`trip_id` AS `trip_id`, `t`.`total_seats` AS `total_seats`, coalesce(sum(case when `pr`.`request_status` in ('confirmed','picked_up','completed') then `pr`.`number_of_seats` else 0 end),0) AS `reserved_seats`, greatest(cast(`t`.`total_seats` as signed) - `t`.`walk_in_passengers` - coalesce(sum(case when `pr`.`request_status` in ('confirmed','picked_up','completed') then `pr`.`number_of_seats` else 0 end),0),0) AS `available_seats`, `t`.`walk_in_passengers` AS `walk_in_passengers` FROM (`trips` `t` left join `pickup_requests` `pr` on(`t`.`trip_id` = `pr`.`trip_id`)) GROUP BY `t`.`trip_id`, `t`.`total_seats`, `t`.`walk_in_passengers` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `api_keys`
--
ALTER TABLE `api_keys`
  ADD PRIMARY KEY (`api_key_id`),
  ADD UNIQUE KEY `key_hash` (`key_hash`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `destinations`
--
ALTER TABLE `destinations`
  ADD PRIMARY KEY (`destination_id`),
  ADD UNIQUE KEY `destination_name` (`destination_name`);

--
-- Indexes for table `drivers`
--
ALTER TABLE `drivers`
  ADD PRIMARY KEY (`driver_id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `license_number` (`license_number`);

--
-- Indexes for table `driver_vehicle_verifications`
--
ALTER TABLE `driver_vehicle_verifications`
  ADD PRIMARY KEY (`verification_id`),
  ADD KEY `fk_verification_vehicle` (`vehicle_id`),
  ADD KEY `fk_verification_admin` (`reviewed_by`),
  ADD KEY `idx_verification_status` (`verification_status`),
  ADD KEY `idx_verification_plate` (`submitted_plate_number`),
  ADD KEY `idx_verification_driver_vehicle` (`driver_id`,`vehicle_id`,`verification_status`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `passengers`
--
ALTER TABLE `passengers`
  ADD PRIMARY KEY (`passenger_id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `pickup_requests`
--
ALTER TABLE `pickup_requests`
  ADD PRIMARY KEY (`request_id`),
  ADD KEY `idx_pickup_status` (`trip_id`,`request_status`),
  ADD KEY `passenger_id` (`passenger_id`);

--
-- Indexes for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD PRIMARY KEY (`token_id`),
  ADD UNIQUE KEY `selector` (`selector`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `routes`
--
ALTER TABLE `routes`
  ADD PRIMARY KEY (`route_id`),
  ADD KEY `origin_id` (`origin_id`),
  ADD KEY `destination_id` (`destination_id`);

--
-- Indexes for table `route_schedule_templates`
--
ALTER TABLE `route_schedule_templates`
  ADD PRIMARY KEY (`template_id`),
  ADD UNIQUE KEY `uq_route_vehicle_time` (`route_id`,`vehicle_category`,`departure_time`);

--
-- Indexes for table `route_stops`
--
ALTER TABLE `route_stops`
  ADD PRIMARY KEY (`stop_id`),
  ADD UNIQUE KEY `route_id` (`route_id`,`stop_order`),
  ADD UNIQUE KEY `uq_route_terminal` (`route_id`,`terminal_id`);

--
-- Indexes for table `terminals`
--
ALTER TABLE `terminals`
  ADD PRIMARY KEY (`terminal_id`),
  ADD KEY `fk_terminal_destination` (`destination_id`);

--
-- Indexes for table `trips`
--
ALTER TABLE `trips`
  ADD PRIMARY KEY (`trip_id`),
  ADD KEY `idx_trip_search` (`route_id`,`departure_date`,`trip_status`),
  ADD KEY `vehicle_id` (`vehicle_id`),
  ADD KEY `driver_id` (`driver_id`),
  ADD KEY `fk_trip_departure_terminal` (`departure_terminal_id`);

--
-- Indexes for table `trip_stop_times`
--
ALTER TABLE `trip_stop_times`
  ADD PRIMARY KEY (`trip_stop_time_id`),
  ADD UNIQUE KEY `uq_trip_stop` (`trip_id`,`stop_id`),
  ADD KEY `idx_trip_stop_order` (`trip_id`,`stop_order`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `vehicles`
--
ALTER TABLE `vehicles`
  ADD PRIMARY KEY (`vehicle_id`),
  ADD UNIQUE KEY `plate_number` (`plate_number`),
  ADD KEY `type_id` (`type_id`);

--
-- Indexes for table `vehicle_types`
--
ALTER TABLE `vehicle_types`
  ADD PRIMARY KEY (`type_id`),
  ADD UNIQUE KEY `type_name` (`type_name`);

--
-- Indexes for table `walk_in_manifest`
--
ALTER TABLE `walk_in_manifest`
  ADD PRIMARY KEY (`walk_in_id`),
  ADD KEY `idx_walkin_trip` (`trip_id`),
  ADD KEY `idx_walkin_segment` (`trip_id`,`boarding_stop_id`,`dropoff_stop_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `api_keys`
--
ALTER TABLE `api_keys`
  MODIFY `api_key_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `destinations`
--
ALTER TABLE `destinations`
  MODIFY `destination_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `drivers`
--
ALTER TABLE `drivers`
  MODIFY `driver_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `driver_vehicle_verifications`
--
ALTER TABLE `driver_vehicle_verifications`
  MODIFY `verification_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `notification_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `passengers`
--
ALTER TABLE `passengers`
  MODIFY `passenger_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pickup_requests`
--
ALTER TABLE `pickup_requests`
  MODIFY `request_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  MODIFY `token_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `routes`
--
ALTER TABLE `routes`
  MODIFY `route_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `route_schedule_templates`
--
ALTER TABLE `route_schedule_templates`
  MODIFY `template_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `route_stops`
--
ALTER TABLE `route_stops`
  MODIFY `stop_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `terminals`
--
ALTER TABLE `terminals`
  MODIFY `terminal_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `trips`
--
ALTER TABLE `trips`
  MODIFY `trip_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `trip_stop_times`
--
ALTER TABLE `trip_stop_times`
  MODIFY `trip_stop_time_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicles`
--
ALTER TABLE `vehicles`
  MODIFY `vehicle_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `vehicle_types`
--
ALTER TABLE `vehicle_types`
  MODIFY `type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `walk_in_manifest`
--
ALTER TABLE `walk_in_manifest`
  MODIFY `walk_in_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `api_keys`
--
ALTER TABLE `api_keys`
  ADD CONSTRAINT `api_keys_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `drivers`
--
ALTER TABLE `drivers`
  ADD CONSTRAINT `drivers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `driver_vehicle_verifications`
--
ALTER TABLE `driver_vehicle_verifications`
  ADD CONSTRAINT `fk_verification_admin` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_verification_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`driver_id`),
  ADD CONSTRAINT `fk_verification_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`);

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `passengers`
--
ALTER TABLE `passengers`
  ADD CONSTRAINT `passengers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `pickup_requests`
--
ALTER TABLE `pickup_requests`
  ADD CONSTRAINT `pickup_requests_ibfk_1` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`trip_id`),
  ADD CONSTRAINT `pickup_requests_ibfk_2` FOREIGN KEY (`passenger_id`) REFERENCES `passengers` (`passenger_id`);

--
-- Constraints for table `remember_tokens`
--
ALTER TABLE `remember_tokens`
  ADD CONSTRAINT `remember_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `routes`
--
ALTER TABLE `routes`
  ADD CONSTRAINT `routes_ibfk_1` FOREIGN KEY (`origin_id`) REFERENCES `destinations` (`destination_id`),
  ADD CONSTRAINT `routes_ibfk_2` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`destination_id`);

--
-- Constraints for table `route_schedule_templates`
--
ALTER TABLE `route_schedule_templates`
  ADD CONSTRAINT `fk_template_route` FOREIGN KEY (`route_id`) REFERENCES `routes` (`route_id`) ON DELETE CASCADE;

--
-- Constraints for table `route_stops`
--
ALTER TABLE `route_stops`
  ADD CONSTRAINT `route_stops_ibfk_1` FOREIGN KEY (`route_id`) REFERENCES `routes` (`route_id`) ON DELETE CASCADE;

--
-- Constraints for table `terminals`
--
ALTER TABLE `terminals`
  ADD CONSTRAINT `fk_terminal_destination` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`destination_id`) ON UPDATE CASCADE;

--
-- Constraints for table `trips`
--
ALTER TABLE `trips`
  ADD CONSTRAINT `fk_trip_departure_terminal` FOREIGN KEY (`departure_terminal_id`) REFERENCES `terminals` (`terminal_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `trips_ibfk_1` FOREIGN KEY (`route_id`) REFERENCES `routes` (`route_id`),
  ADD CONSTRAINT `trips_ibfk_2` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`vehicle_id`),
  ADD CONSTRAINT `trips_ibfk_3` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`driver_id`);

--
-- Constraints for table `vehicles`
--
ALTER TABLE `vehicles`
  ADD CONSTRAINT `vehicles_ibfk_1` FOREIGN KEY (`type_id`) REFERENCES `vehicle_types` (`type_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
