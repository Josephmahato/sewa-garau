-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jul 17, 2026 at 06:35 AM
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
-- Database: `sewagarau`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_logs`
--

CREATE TABLE `admin_logs` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) NOT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_logs`
--

INSERT INTO `admin_logs` (`id`, `admin_id`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`, `user_agent`, `created_at`) VALUES
(1, 3, 'login', 'admin', 3, 'Admin logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-16 20:44:28'),
(2, 3, 'delete_booking', 'booking', 14, 'Booking deleted', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-16 20:47:23'),
(3, 3, 'delete_booking', 'booking', 13, 'Booking deleted', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-16 20:47:25'),
(4, 3, 'toggle_worker_available', 'worker', 7, 'Availability changed to unavailable', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-16 20:57:50'),
(5, 3, 'toggle_worker_available', 'worker', 7, 'Availability changed to available', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0', '2026-07-16 20:57:53'),
(6, 3, 'login', 'admin', 3, 'Admin logged in', '::1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/150.0.0.0 Safari/537.36', '2026-07-17 04:32:27');

-- --------------------------------------------------------

--
-- Table structure for table `admin_users`
--

CREATE TABLE `admin_users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('super_admin','admin','moderator') DEFAULT 'admin',
  `avatar` varchar(255) DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin_users`
--

INSERT INTO `admin_users` (`id`, `username`, `email`, `password_hash`, `full_name`, `role`, `avatar`, `last_login`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 'admin', 'admin@sewagarau.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administrator', 'super_admin', NULL, NULL, 1, '2026-07-16 19:32:29', '2026-07-16 19:32:29'),
(3, 'meadmin', 'meadmin@sewagarau.com', '$2y$10$w9sVa8UPk/igEEO0pN0VwuuX5y7UW029u5InufmejRKF.iqvKRi62', 'admin', 'super_admin', NULL, '2026-07-17 10:17:27', 1, '2026-07-16 20:42:55', '2026-07-17 04:32:27');

-- --------------------------------------------------------

--
-- Table structure for table `bookings`
--

CREATE TABLE `bookings` (
  `id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `status` enum('pending','confirmed','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending',
  `service_type` varchar(100) NOT NULL,
  `notes` text DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `booking_date` date DEFAULT NULL,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `bookings`
--

INSERT INTO `bookings` (`id`, `customer_id`, `worker_id`, `status`, `service_type`, `notes`, `address`, `booking_date`, `total_amount`, `created_at`, `updated_at`) VALUES
(1, 3, 4, 'pending', 'Cleaning', '1231', 'ctm', '2026-07-01', 1233.00, '2026-06-29 18:35:30', '2026-06-29 18:35:30'),
(2, 3, 2, 'pending', 'Electrical', 'bill', 'chitwan', '2026-07-01', 200.00, '2026-06-30 05:37:48', '2026-06-30 05:37:48'),
(3, 3, 3, 'pending', 'Cleaning', 'bill', 'chitwan', '2026-07-02', 200.00, '2026-06-30 05:46:22', '2026-06-30 05:46:22'),
(4, 3, 3, 'pending', 'Cleaning', '', 'chitwan', '2026-07-21', 200.00, '2026-07-13 07:12:18', '2026-07-13 07:12:18'),
(5, 3, 3, 'pending', 'Cleaning', '', 'chitwan', '2026-07-21', 200.00, '2026-07-13 07:13:16', '2026-07-13 07:13:16'),
(6, 3, 3, 'pending', 'Cleaning', '', 'chitwan', '2026-07-21', 200.00, '2026-07-13 07:13:29', '2026-07-13 07:13:29'),
(7, 3, 3, 'pending', 'Cleaning', '', 'chitwan', '2026-07-21', 200.00, '2026-07-13 07:13:49', '2026-07-13 07:13:49'),
(8, 13, 4, 'cancelled', 'Cleaning', 'gg', 'chitwan', '2026-07-14', 100.00, '2026-07-13 17:48:33', '2026-07-13 17:51:31'),
(9, 13, 4, 'cancelled', 'Cleaning', '', 'chitwan', '2026-07-14', 100.00, '2026-07-13 17:55:55', '2026-07-13 18:04:33'),
(10, 13, 4, 'pending', 'Cooking', '', 'chitwan', '2026-07-14', 500.00, '2026-07-13 18:04:59', '2026-07-13 18:04:59'),
(11, 13, 2, 'pending', 'Electrical', 'gg', 'iwuabeci', '2026-07-16', 500.00, '2026-07-13 18:21:07', '2026-07-13 18:21:07'),
(12, 13, 2, 'pending', 'Electrical', 'gg', 'iwuabeci', '2026-07-16', 500.00, '2026-07-13 18:21:14', '2026-07-13 18:21:14');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(11) NOT NULL,
  `sender_id` int(11) NOT NULL,
  `receiver_id` int(11) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `sender_id`, `receiver_id`, `message`, `is_read`, `created_at`) VALUES
(1, 3, 1, 'helllooooo', 1, '2026-05-23 18:04:06'),
(2, 3, 4, 'hello i need help iam underwater', 0, '2026-05-25 04:38:24'),
(3, 3, 5, 'help chaiyo', 0, '2026-05-25 04:46:47'),
(4, 3, 8, 'hello i need help', 1, '2026-05-25 05:13:41'),
(5, 9, 4, 'gggg', 0, '2026-05-25 05:54:27'),
(6, 3, 8, 'helloo mero vai l;aio pafaunu', 1, '2026-05-27 12:04:49'),
(7, 3, 8, 'kbfubao', 1, '2026-06-08 05:12:03'),
(8, 10, 1, 'hello', 1, '2026-06-08 06:11:05'),
(9, 1, 8, 'bkaubqefkhfue', 0, '2026-06-15 05:44:18'),
(10, 1, 10, 'hello', 1, '2026-06-15 05:44:29'),
(11, 10, 1, 'nboiubaoeif', 1, '2026-06-15 05:45:21'),
(12, 3, 11, 'i need help from skilled worker', 0, '2026-06-16 06:19:08'),
(13, 13, 8, 'hello', 0, '2026-07-13 17:38:18');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `esewa_ref_id` varchar(100) DEFAULT NULL,
  `transaction_uuid` varchar(100) NOT NULL,
  `status` enum('pending','success','failed','refunded','released') NOT NULL DEFAULT 'pending',
  `paid_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`id`, `booking_id`, `amount`, `esewa_ref_id`, `transaction_uuid`, `status`, `paid_at`, `created_at`) VALUES
(1, 1, 1233.00, NULL, 'sewa_6a42baf2c702e8.29276015_1782758130', 'pending', NULL, '2026-06-29 18:35:30'),
(2, 2, 200.00, NULL, 'sewa_6a43562c878ee1.91376016_1782797868', 'pending', NULL, '2026-06-30 05:37:48'),
(3, 3, 200.00, NULL, 'sewa_6a43582eaab851.96275408_1782798382', 'pending', NULL, '2026-06-30 05:46:22'),
(4, 4, 200.00, NULL, 'sewa_6a548fd28005a0.41396518_1783926738', 'pending', NULL, '2026-07-13 07:12:18'),
(5, 5, 200.00, NULL, 'sewa_6a54900c1b1e19.28438070_1783926796', 'pending', NULL, '2026-07-13 07:13:16'),
(6, 6, 200.00, NULL, 'sewa_6a549019c4e8e7.68394529_1783926809', 'pending', NULL, '2026-07-13 07:13:29'),
(7, 7, 200.00, NULL, 'sewa_6a54902d312086.68581872_1783926829', 'pending', NULL, '2026-07-13 07:13:49'),
(8, 8, 100.00, NULL, 'sewa_6a5524f1282ab9.62184075_1783964913', 'failed', NULL, '2026-07-13 17:48:33'),
(9, 9, 100.00, NULL, 'sewa_6a5526ab7d57d9.30924876_1783965355', 'failed', NULL, '2026-07-13 17:55:55'),
(10, 10, 500.00, NULL, 'sewa_6a5528cb909df7.89881278_1783965899', 'pending', NULL, '2026-07-13 18:04:59'),
(11, 11, 500.00, NULL, 'DEMO1783966867859', 'pending', NULL, '2026-07-13 18:21:07'),
(12, 12, 500.00, NULL, 'DEMO1783966874959', 'pending', NULL, '2026-07-13 18:21:14');

-- --------------------------------------------------------

--
-- Table structure for table `ratings`
--

CREATE TABLE `ratings` (
  `id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `stars` tinyint(1) NOT NULL CHECK (`stars` between 1 and 5),
  `review_text` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `ratings`
--

INSERT INTO `ratings` (`id`, `worker_id`, `customer_id`, `stars`, `review_text`, `created_at`) VALUES
(1, 1, 3, 4, 'lovely hai', '2026-05-23 17:19:25'),
(2, 2, 3, 5, 'bada ramro manxe xa', '2026-05-25 04:37:51'),
(3, 3, 3, 2, 'bakwash', '2026-05-25 04:46:33'),
(4, 1, 6, 4, 'over lovely xa', '2026-05-25 05:03:03'),
(5, 4, 3, 5, 'Ramro kam garxa', '2026-05-25 05:13:17'),
(6, 5, 3, 5, 'uuuuu', '2026-05-25 05:55:30'),
(7, 1, 10, 4, 'mid', '2026-06-08 06:10:34');

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_group` varchar(50) DEFAULT 'general',
  `is_public` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`id`, `setting_key`, `setting_value`, `setting_group`, `is_public`, `created_at`, `updated_at`) VALUES
(1, 'site_name', 'Sewa Garau', 'general', 1, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(2, 'site_tagline', 'Find Workers Near You', 'general', 1, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(3, 'contact_email', 'support@sewagarau.com', 'general', 1, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(4, 'contact_phone', '+977-XXXXXXXXXX', 'general', 1, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(5, 'maintenance_mode', '0', 'system', 0, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(6, 'registration_enabled', '1', 'system', 0, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(7, 'worker_approval_required', '0', 'system', 0, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(8, 'max_booking_days', '30', 'booking', 0, '2026-07-16 19:32:30', '2026-07-16 19:32:30'),
(9, 'commission_percent', '10', 'payment', 0, '2026-07-16 19:32:30', '2026-07-16 19:32:30');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `password_hash` varchar(255) NOT NULL,
  `role` enum('customer','worker') NOT NULL DEFAULT 'customer',
  `profile_photo` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `status`, `password_hash`, `role`, `profile_photo`, `created_at`) VALUES
(1, 'NEW WORKER', 'worker@gmail.com', NULL, 'active', '$2y$10$zciXzF4lnrTSrMN2SDv.4eD/dOpm9zZkoLAsG7RV.9IhhQKhZElNa', 'worker', 'profile_6a30dc6dcf6160.70830736.png', '2026-05-23 14:16:14'),
(2, 'NEW WORKER', 'worker1@gmail.com', NULL, 'active', '$2y$10$QN47nWoYESg.kEcrE1RaU.qeB24eRbLXUuI1doywFLvYDEprueXPO', 'worker', NULL, '2026-05-23 14:28:27'),
(3, 'customer', 'customer@gmail.com', NULL, 'active', '$2y$10$pspuOL9bi08sUIHDlbnUcOxxVXkwQgUHq3nubH5puzNOB1HKuoQdC', 'customer', NULL, '2026-05-23 17:07:41'),
(4, 'Joseph badamanxee', 'joseph@gmail.com', NULL, 'active', '$2y$10$S5.87.iyX1KoegDKkJH7muTpatppPSZGD7OI3hN.etA.iC2/gYzMO', 'worker', NULL, '2026-05-25 04:36:32'),
(5, 'Parash Poudel', 'parash@gmail.com', NULL, 'active', '$2y$10$5mrcSqe1rnN1N6HMj36toOCT1Ps8cfqQIdypx/uAJTxxTNkk4TDZm', 'worker', NULL, '2026-05-25 04:45:43'),
(6, 'Sachin Acharya', 'sachin@gmail.com', NULL, 'active', '$2y$10$b1/UxWi8tuQJgjxT2/7sMuu55wTAliUp7GlB0DQ/zyHyCKrNgkfhy', 'customer', NULL, '2026-05-25 05:02:18'),
(7, 'Apekxya ji', 'apekxya@gmail.com', NULL, 'active', '$2y$10$DWDOjC6An07m1AXNGBQMFOYJK80ovNXnm8NF9diT2w3XTXVdQhknO', 'customer', NULL, '2026-05-25 05:10:35'),
(8, 'Apekxya jii', 'apekxya1@gmail.com', NULL, 'active', '$2y$10$8gCUdjPr0a8Ul1QrwqugP.8M08FdHPUWT80tkvm4/16num9ItQRQi', 'worker', NULL, '2026-05-25 05:11:30'),
(9, 'rahul', 'rahul@gmail.com', NULL, 'active', '$2y$10$xajC4tYY88vdPtDeJusbrObKagos1QlYJ0OYmsupoNSS.8wASB.xK', 'worker', 'profile_6a13e3e4c87019.35671672.png', '2026-05-25 05:52:22'),
(10, 'apekshya', 'apeks@gmail.com', NULL, 'active', '$2y$10$HxFxpkE0eo.pjB.IdaGhTuu1qaUTCGQVqDPCg5PcgZSNno2VuPg9W', 'customer', NULL, '2026-06-08 06:10:08'),
(11, 'Rahul Kumar', 'rahul123@gmail.com', NULL, 'active', '$2y$10$zQzIjh/JuUJ8QyoRWyVGEeJYfCX/0ymlNFO/ltNhGBYV5H6foKUJi', 'worker', 'profile_6a30ea7b21c4e8.02602509.png', '2026-06-16 06:15:31'),
(12, 'awaf', 'aaa@gmail.com', NULL, 'active', '$2y$10$iAt4lUvE2qhUCikxYtQrTuKTaVEYyYh7FaxfDeFfRjlKC.U4WQg5K', 'worker', NULL, '2026-06-26 14:27:24'),
(13, 'Saimon Gurung', 'saimongrg143@gmail.com', NULL, 'active', '$2y$10$cw8igIh6tRs/ehm1RsTYXOTUbvmxag6RdDxghGTfEoxpg9647FzOq', 'customer', NULL, '2026-07-13 17:37:27');

-- --------------------------------------------------------

--
-- Table structure for table `workers`
--

CREATE TABLE `workers` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `location` varchar(150) NOT NULL,
  `bio` text DEFAULT NULL,
  `experience` varchar(255) DEFAULT NULL,
  `avg_rating` decimal(3,2) NOT NULL DEFAULT 0.00,
  `is_available` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `workers`
--

INSERT INTO `workers` (`id`, `user_id`, `location`, `bio`, `experience`, `avg_rating`, `is_available`, `created_at`) VALUES
(1, 1, 'Chitwan', 'hi i am a plumber', '4', 4.00, 1, '2026-05-23 14:16:26'),
(2, 4, 'Pokhara', 'i am electrician', NULL, 5.00, 1, '2026-05-25 04:36:57'),
(3, 5, 'Lalitpur', 'i am parash', NULL, 2.00, 1, '2026-05-25 04:46:00'),
(4, 8, 'Ilam', 'hi i am apekxya', NULL, 5.00, 1, '2026-05-25 05:11:50'),
(5, 9, 'Bharatpur-10', 'this is good', NULL, 5.00, 1, '2026-05-25 05:53:40'),
(6, 11, 'Chitwan', 'Professional skilled cleaner', NULL, 0.00, 1, '2026-06-16 06:17:31'),
(7, 12, 'pokhara', 'aaaa', NULL, 0.00, 1, '2026-06-26 14:27:46');

-- --------------------------------------------------------

--
-- Table structure for table `worker_tags`
--

CREATE TABLE `worker_tags` (
  `id` int(11) NOT NULL,
  `worker_id` int(11) NOT NULL,
  `tag_name` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `worker_tags`
--

INSERT INTO `worker_tags` (`id`, `worker_id`, `tag_name`) VALUES
(2, 2, 'Electrical'),
(3, 3, 'Cleaning'),
(5, 4, 'Cleaning'),
(6, 4, 'Cooking'),
(7, 4, 'Tutoring'),
(8, 5, 'Plumbing'),
(11, 6, 'Cleaning'),
(12, 7, 'Plumbing'),
(13, 7, 'Electrical'),
(14, 1, 'Plumbing');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `admin_users`
--
ALTER TABLE `admin_users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `bookings`
--
ALTER TABLE `bookings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_customer` (`customer_id`),
  ADD KEY `idx_worker` (`worker_id`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_messages_sender` (`sender_id`),
  ADD KEY `fk_messages_receiver` (`receiver_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_transaction_uuid` (`transaction_uuid`),
  ADD KEY `idx_booking` (`booking_id`);

--
-- Indexes for table `ratings`
--
ALTER TABLE `ratings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_one_rating_per_customer` (`worker_id`,`customer_id`),
  ADD KEY `fk_ratings_customer` (`customer_id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email` (`email`);

--
-- Indexes for table `workers`
--
ALTER TABLE `workers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_user_id` (`user_id`);

--
-- Indexes for table `worker_tags`
--
ALTER TABLE `worker_tags`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_wtags_worker` (`worker_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_logs`
--
ALTER TABLE `admin_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `admin_users`
--
ALTER TABLE `admin_users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `bookings`
--
ALTER TABLE `bookings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT for table `ratings`
--
ALTER TABLE `ratings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `site_settings`
--
ALTER TABLE `site_settings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=14;

--
-- AUTO_INCREMENT for table `workers`
--
ALTER TABLE `workers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `worker_tags`
--
ALTER TABLE `worker_tags`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_logs`
--
ALTER TABLE `admin_logs`
  ADD CONSTRAINT `admin_logs_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admin_users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `bookings`
--
ALTER TABLE `bookings`
  ADD CONSTRAINT `fk_bookings_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_bookings_worker` FOREIGN KEY (`worker_id`) REFERENCES `workers` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `fk_messages_receiver` FOREIGN KEY (`receiver_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_messages_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ratings`
--
ALTER TABLE `ratings`
  ADD CONSTRAINT `fk_ratings_customer` FOREIGN KEY (`customer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ratings_worker` FOREIGN KEY (`worker_id`) REFERENCES `workers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `workers`
--
ALTER TABLE `workers`
  ADD CONSTRAINT `fk_workers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `worker_tags`
--
ALTER TABLE `worker_tags`
  ADD CONSTRAINT `fk_wtags_worker` FOREIGN KEY (`worker_id`) REFERENCES `workers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
