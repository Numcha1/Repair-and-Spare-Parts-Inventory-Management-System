-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 12, 2026 at 12:49 PM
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
-- Database: `fusion_stock`
--

-- --------------------------------------------------------

--
-- Table structure for table `borrow_logs`
-- --------------------------------------------------------

CREATE TABLE `borrow_logs` (
  `id` int(11) NOT NULL,
  `machine_id` int(11) DEFAULT NULL,
  `borrower_name` varchar(100) DEFAULT NULL,
  `department` varchar(100) DEFAULT NULL,
  `borrow_date` date DEFAULT NULL,
  `due_date` date DEFAULT NULL,
  `return_date` date DEFAULT NULL,
  `status` enum('borrowing','returned') DEFAULT 'borrowing',
  `note` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `borrow_logs`
--

INSERT INTO `borrow_logs` (`id`, `machine_id`, `borrower_name`, `department`, `borrow_date`, `due_date`, `return_date`, `status`, `note`) VALUES
(1, 7, '123', '123', '2026-03-03', '2026-03-02', '2026-03-04', 'returned', '123'),
(2, 6, 'aa', 'aaaa', '2026-03-12', '2026-03-20', '2026-03-12', 'returned', '');

-- --------------------------------------------------------

--
-- Table structure for table `customer_devices`
--

CREATE TABLE `customer_devices` (
  `id` int(11) NOT NULL,
  `customer_name` varchar(100) DEFAULT NULL,
  `brand` varchar(50) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `issue_description` text DEFAULT NULL,
  `received_date` date DEFAULT NULL,
  `customer_return_date` date DEFAULT NULL,
  `status` enum('received','sent_to_service','repaired','returned_to_admin','closed') DEFAULT 'received',
  `admin_note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `images_before` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`images_before`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `customer_devices`
--

INSERT INTO `customer_devices` (`id`, `customer_name`, `brand`, `model`, `serial_number`, `issue_description`, `received_date`, `customer_return_date`, `status`, `admin_note`, `created_at`, `images_before`) VALUES
(1, 'aaaa', '9999999999', '999', '999999999999999', '', '2026-03-12', NULL, 'sent_to_service', '', '2026-03-12 05:13:14', '[]'),
(2, 'หยวน', '1', 'A3', '12425057064', 'จอแตก', '2026-03-12', NULL, 'sent_to_service', '', '2026-03-12 07:44:41', '[]'),
(3, 'หยวน', '1', 'aaaaa', '12312312312', 'ss', '2026-03-12', NULL, 'sent_to_service', '', '2026-03-12 10:01:58', '[\"uploads\\/device_1773309718_0_69b28f16a25f2.jpg\",\"uploads\\/device_1773309718_1_69b28f16a28f8.jpg\",\"uploads\\/device_1773309718_2_69b28f16a2b96.jpg\",\"uploads\\/device_1773309718_3_69b28f16a2e70.jpg\",\"uploads\\/device_1773309718_4_69b28f16a3105.jpg\",\"uploads\\/device_1773309718_5_69b28f16a33ee.jpg\",\"uploads\\/device_1773309718_6_69b28f16a37d0.jpg\"]'),
(4, 'นาย', '2', '18H', '123123123122', '-', '2026-03-12', 'received', '', '2026-03-12 11:45:12', '[]');

-- --------------------------------------------------------

--
-- Table structure for table `device_brands`
--

CREATE TABLE `device_brands` (
  `id` int(11) NOT NULL,
  `brand_name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `device_brands`
--

INSERT INTO `device_brands` (`id`, `brand_name`, `created_at`) VALUES
(1, 'inno', '2026-03-12 04:50:59'),
(2, 'tumtec', '2026-03-12 06:42:13'),
(3, 'EXFO', '2026-03-12 08:51:16');

-- --------------------------------------------------------

--
-- Table structure for table `device_images`
--

CREATE TABLE `device_images` (
  `id` int(11) NOT NULL,
  `device_id` int(11) NOT NULL,
  `image_path` varchar(255) NOT NULL,
  `upload_order` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `device_images`
--

INSERT INTO `device_images` (`id`, `device_id`, `image_path`, `upload_order`, `created_at`) VALUES
(1, 2, 'uploads/device_2_1773301481_0_69b26ee983f32.jpg', 0, '2026-03-12 07:44:41'),
(2, 2, 'uploads/device_2_1773301481_1_69b26ee984a55.jpg', 1, '2026-03-12 07:44:41'),
(3, 2, 'uploads/device_2_1773301481_2_69b26ee9852f4.jpg', 2, '2026-03-12 07:44:41'),
(4, 2, 'uploads/device_2_1773301481_3_69b26ee986390.jpg', 3, '2026-03-12 07:44:41'),
(5, 2, 'uploads/device_2_1773301481_4_69b26ee986b27.jpg', 4, '2026-03-12 07:44:41'),
(6, 2, 'uploads/device_2_1773301481_5_69b26ee98729f.jpg', 5, '2026-03-12 07:44:41');

-- --------------------------------------------------------

--
-- Table structure for table `parts`
--

CREATE TABLE `parts` (
  `id` int(11) NOT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `part_name` varchar(100) DEFAULT NULL,
  `part_code` varchar(50) DEFAULT NULL,
  `quantity` int(11) DEFAULT 0,
  `unit` varchar(20) DEFAULT NULL,
  `location` varchar(100) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `parts`
--

INSERT INTO `parts` (`id`, `brand_id`, `part_name`, `part_code`, `quantity`, `unit`, `location`, `note`, `created_at`) VALUES
(2, 2, 'Hall sensor switch', 'Hall sensor switch', 83, '', 'Stock', '', '2026-03-13 10:00:00'),
(3, 2, 'Heating furnace module', 'Heating furnace module', 57, '', 'Stock', '', '2026-03-13 10:00:00'),
(4, 2, 'Fiber Fixture Base', 'Fiber Fixture Base', 41, '', 'Stock', '', '2026-03-13 10:00:00'),
(5, 2, 'Buttons ปุ่มกด (Keypad) (L)', 'Buttons ปุ่มกด (Keypad) (L)', 92, '', 'Stock', '', '2026-03-13 10:00:00'),
(6, 2, 'Buttons ปุ่มกด (Keypad) (R)', 'Buttons ปุ่มกด (Keypad) (R)', 88, '', 'Stock', '', '2026-03-13 10:00:00'),
(7, 2, 'สายแพร Keypad (L)', 'สายแพร Keypad (L)', 36, '', 'Stock', '', '2026-03-13 10:00:00'),
(8, 2, 'สายแพร Keypad (R)', 'สายแพร Keypad (R)', 47, '', 'Stock', '', '2026-03-13 10:00:00'),
(9, 2, 'Display Driver Board', 'Display Driver Board', 64, '', 'Stock', '', '2026-03-13 10:00:00'),
(10, 2, 'LCD Screen', 'LCD Screen', 29, '', 'Stock', '', '2026-03-13 10:00:00'),
(11, 2, 'Touch Screen', 'Touch Screen', 53, '', 'Stock', '', '2026-03-13 10:00:00'),
(12, 2, 'CMOS Board', 'CMOS Board', 18, '', 'Stock', '', '2026-03-13 10:00:00'),
(13, 2, 'CMOS Cable (FPC Film)', 'CMOS Cable (FPC Film)', 71, '', 'Stock', '', '2026-03-13 10:00:00'),
(14, 2, 'Red Light', 'Red Light', 95, '', 'Stock', '', '2026-03-13 10:00:00'),
(15, 2, 'Mainboard with SD card', 'Mainboard with SD card', 22, '', 'Stock', '', '2026-03-13 10:00:00'),
(16, 2, 'White Light', 'White Light', 61, '', 'Stock', '', '2026-03-13 10:00:00'),
(17, 2, 'AB Board of Battery (LED Board)', 'AB Board of Battery (LED Board)', 44, '', 'Stock', '', '2026-03-13 10:00:00'),
(18, 2, 'LCD Cable', 'LCD Cable', 77, '', 'Stock', '', '2026-03-13 10:00:00'),
(19, 2, 'Monitor Backboard', 'Monitor Backboard', 33, '', 'Stock', '', '2026-03-13 10:00:00'),
(20, 2, 'Outside Frame of Monitor (Monitor Frame)', 'Outside Frame of Monitor (Monitor Frame)', 58, '', 'Stock', '', '2026-03-13 10:00:00'),
(21, 2, 'Fiber Holder (Drop Cable Flat type) for FST-18H (L&R)', 'Fiber Holder (Drop Cable Flat type) for FST-18H (L&R)', 26, '', 'Stock', '', '2026-03-13 10:00:00'),
(22, 2, 'Fiber Holder (Drop Cable Round type) for FST-18H (L&R)', 'Fiber Holder (Drop Cable Round type) for FST-18H (L&R)', 69, '', 'Stock', '', '2026-03-13 10:00:00'),
(23, 2, 'Cover Red LED (R)', 'Cover Red LED (R)', 52, '', 'Stock', '', '2026-03-13 10:00:00'),
(24, 2, 'Cover Red LED (L)', 'Cover Red LED (L)', 54, '', 'Stock', '', '2026-03-13 10:00:00'),
(25, 2, 'Chip U13', 'Chip U13', 109, '', 'Stock', '', '2026-03-13 10:00:00'),
(26, 2, 'Small pressure package + Discharge control upper board (ARC Board)', 'Small pressure package + Discharge control upper board (ARC Board)', 17, '', 'Stock', '', '2026-03-13 10:00:00'),
(27, 2, 'Adapter + Power cord', 'Adapter + Power cord', 38, '', 'Stock', '', '2026-03-13 10:00:00'),
(28, 2, 'Align the Motor + Optocoupler board', 'Align the Motor + Optocoupler board', 81, '', 'Stock', '', '2026-03-13 10:00:00'),
(29, 2, 'Drive Motor + Optocoupler board', 'Drive Motor + Optocoupler board', 67, '', 'Stock', '', '2026-03-13 10:00:00'),
(30, 2, 'Heating furnace core', 'Heating furnace core', 49, '', 'Stock', '', '2026-03-13 10:00:00'),
(31, 2, 'Holder connector (Linkage lever Lock)', 'Holder connector (Linkage lever Lock)', 23, '', 'Stock', '', '2026-03-13 10:00:00'),
(32, 2, 'Spring Fiber Fixture Base', 'Spring Fiber Fixture Base', 116, '', 'Stock', '', '2026-03-13 10:00:00'),
(33, 2, 'Wind-proof Cover', 'Wind-proof Cover', 74, '', 'Stock', '', '2026-03-13 10:00:00'),
(34, 2, 'Lens Main Frame', 'Lens Main Frame', 31, '', 'Stock', '', '2026-03-13 10:00:00'),
(35, 2, 'BMS Battery', 'BMS Battery', 27, '', 'Stock', '', '2026-03-13 10:00:00'),
(36, 2, 'Electrodes', 'Electrodes', 123, '', 'Stock', '', '2026-03-13 10:00:00'),
(37, 2, 'Battery', 'Battery', 39, '', 'Stock', '', '2026-03-13 10:00:00'),
(38, 2, 'Red Light Seat', 'Red Light Seat', 62, '', 'Stock', '', '2026-03-13 10:00:00'),
(39, 2, 'Linkage lever (Left & Right)', 'Linkage lever (Left & Right)', 43, '', 'Stock', '', '2026-03-13 10:00:00'),
(40, 2, 'Clamp Small Module', 'Clamp Small Module', 12, '', 'Stock', '', '2026-03-13 10:00:00'),
(41, 2, 'Lens (กระจกกล้อง)', 'Lens (กระจกกล้อง)', 56, '', 'Stock', '', '2026-03-13 10:00:00'),
(42, 2, 'Ceramic Clamp', 'Ceramic Clamp', 91, '', 'Stock', '', '2026-03-13 10:00:00'),
(43, 2, 'น็อตยึดเคสเครื่อง', 'น็อตยึดเคสเครื่อง', 105, '', 'Stock', '', '2026-03-13 10:00:00'),
(44, 2, 'น็อตยึดสายคล้อง', 'น็อตยึดสายคล้อง', 28, '', 'Stock', '', '2026-03-13 10:00:00'),
(45, 2, 'Some screws for Monitor Backboard (น็อตฝาหลัง LCD)', 'Some screws for Monitor Backboard (น็อตฝาหลัง LCD)', 72, '', 'Stock', '', '2026-03-13 10:00:00'),
(46, 2, 'น็อต Holder', 'น็อต Holder', 34, '', 'Stock', '', '2026-03-13 10:00:00');

-- --------------------------------------------------------

--
-- Table structure for table `part_requests`
--

CREATE TABLE `part_requests` (
  `id` int(11) NOT NULL,
  `repair_id` int(11) DEFAULT NULL,
  `part_id` int(11) DEFAULT NULL,
  `quantity` int(11) DEFAULT NULL,
  `request_date` date DEFAULT NULL,
  `requested_by` int(11) DEFAULT NULL,
  `approved_by` int(11) DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `note` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `part_transactions`
--

CREATE TABLE `part_transactions` (
  `id` int(11) NOT NULL,
  `part_id` int(11) DEFAULT NULL,
  `transaction_type` enum('in','out') NOT NULL,
  `quantity` int(11) NOT NULL,
  `reference_type` varchar(50) DEFAULT NULL,
  `reference_id` int(11) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `part_transactions`
--

INSERT INTO `part_transactions` (`id`, `part_id`, `transaction_type`, `quantity`, `reference_type`, `reference_id`, `note`, `created_by`, `created_at`) VALUES
(4, 2, 'in', 7, 'initial', 2, 'เพิ่มอะไหล่ใหม่', 1, '2026-03-12 08:51:16');

-- --------------------------------------------------------

--
-- Table structure for table `repairs`
--

CREATE TABLE `repairs` (
  `id` int(11) NOT NULL,
  `customer_device_id` int(11) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `service_id` int(11) DEFAULT NULL,
  `sent_date` date DEFAULT NULL,
  `repair_status` enum('pending','in_progress','waiting_parts','completed','returned_to_admin') DEFAULT 'pending',
  `service_note` text DEFAULT NULL,
  `repair_summary` text DEFAULT NULL,
  `completed_date` date DEFAULT NULL,
  `returned_to_admin_date` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `repairs`
--

INSERT INTO `repairs` (`id`, `customer_device_id`, `admin_id`, `service_id`, `sent_date`, `repair_status`, `service_note`, `repair_summary`, `completed_date`, `returned_to_admin_date`) VALUES
(1, 1, 1, 2, '2026-03-12', 'waiting_parts', '', NULL, NULL, NULL),
(2, 2, 1, 5, '2026-03-12', 'waiting_parts', '', NULL, NULL, NULL),
(3, 3, 1, 2, '2026-03-12', 'pending', NULL, NULL, NULL, NULL);

-- --------------------------------------------------------
--
-- Table structure for table `Fix_item`
--

CREATE TABLE `Fix_item` (
  `id` int(11) NOT NULL,
  `repair_id` int(11) NOT NULL,
  `device_id` int(11) DEFAULT NULL,
  `image_after` varchar(255) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `stock_devices`
--

CREATE TABLE `stock_devices` (
  `id` int(11) NOT NULL,
  `brand_id` int(11) DEFAULT NULL,
  `model` varchar(100) DEFAULT NULL,
  `serial_number` varchar(100) DEFAULT NULL,
  `status` enum('Available','Borrowed','Maintenance','Broken','Fixed') DEFAULT 'Available',
  `location` varchar(100) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stock_devices`
--

INSERT INTO `stock_devices` (`id`, `brand_id`, `model`, `serial_number`, `status`, `location`, `note`, `created_at`) VALUES
(1, 1, '320D', 'CAT12345', 'Available', 'Site A', 'เครื่องจักรใหม่ เพิ่งรับมอบ', '2026-03-12 03:29:28'),
(2, 2, 'PC200', 'KOM98765', 'Borrowed', 'Site B', NULL, '2026-03-12 03:29:28'),
(3, 1, '3CX', 'JCB55667', 'Maintenance', 'Workshop', 'รอเปลี่ยนสายไฮดรอลิก', '2026-03-12 03:29:28'),
(4, 1, 'EC210', 'VOL44332', 'Available', 'Site A', NULL, '2026-03-12 03:29:28'),
(5, 1, 'ZX200', 'HIT99887', 'Borrowed', 'Site C', 'ผู้ควบคุมเครื่อง: สมชาย', '2026-03-12 03:29:28'),
(6, 1, '140K', 'CAT77665', 'Available', 'HQ Yard', 'พร้อมใช้งาน', '2026-03-12 03:29:28'),
(7, 1, 'S450', 'BOB11223', 'Available', 'Workshop', 'เครื่องยนต์มีปัญหา รออะไหล่', '2026-03-12 03:29:28'),
(8, 1, 'KX040', 'KUB33445', 'Available', 'Site D', NULL, '2026-03-12 03:29:28'),
(9, 1, 'DX225', 'DOO55443', 'Available', 'Site B', 'ตรวจเช็คระยะแล้วเมื่อสัปดาห์ก่อน', '2026-03-12 03:29:28'),
(10, 1, '315SL', 'JD77889', 'Available', 'Site A', 'เช่าใช้งานถึงสิ้นเดือนนี้', '2026-03-12 03:29:28');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','stock','service') DEFAULT 'service',
  `full_name` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `username`, `password`, `role`, `full_name`, `created_at`) VALUES
(1, 'admin', '0192023a7bbd73250516f069df18b500', 'admin', 'ผู้ดูแลระบบ', '2026-03-12 02:04:50'),
(2, 'service', '3df2c034f564ae53106c928b7278d1ca', 'service', 'ช่างซ่อม', '2026-03-12 02:04:50'),
(4, 'stock', 'dd7d940e5e6641cd61bc79a127c35412', 'stock', 'stock', '2026-03-12 06:20:44'),
(5, 'service2', '3df2c034f564ae53106c928b7278d1ca', 'service', 'ช่างซ่อม', '2026-03-12 07:47:41');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `borrow_logs`
--
ALTER TABLE `borrow_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `machine_id` (`machine_id`);

--
-- Indexes for table `customer_devices`
--
ALTER TABLE `customer_devices`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `device_brands`
--
ALTER TABLE `device_brands`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `brand_name` (`brand_name`);

--
-- Indexes for table `device_images`
--
ALTER TABLE `device_images`
  ADD PRIMARY KEY (`id`),
  ADD KEY `device_id` (`device_id`);

--
-- Indexes for table `parts`
--
ALTER TABLE `parts`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `part_requests`
--
ALTER TABLE `part_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `repair_id` (`repair_id`),
  ADD KEY `part_id` (`part_id`),
  ADD KEY `requested_by` (`requested_by`),
  ADD KEY `approved_by` (`approved_by`);

--
-- Indexes for table `part_transactions`
--
ALTER TABLE `part_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `part_id` (`part_id`),
  ADD KEY `created_by` (`created_by`);

--
-- Indexes for table `repairs`
--
ALTER TABLE `repairs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `customer_device_id` (`customer_device_id`),
  ADD KEY `admin_id` (`admin_id`),
  ADD KEY `service_id` (`service_id`);

--
-- Indexes for table `Fix_item`
--
ALTER TABLE `Fix_item`
  ADD PRIMARY KEY (`id`),
  ADD KEY `repair_id` (`repair_id`),
  ADD KEY `device_id` (`device_id`);

--
-- Indexes for table `stock_devices`
--
ALTER TABLE `stock_devices`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `borrow_logs`
--
ALTER TABLE `borrow_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `customer_devices`
--
ALTER TABLE `customer_devices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `device_brands`
--
ALTER TABLE `device_brands`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `device_images`
--
ALTER TABLE `device_images`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `parts`
--
ALTER TABLE `parts`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `part_requests`
--
ALTER TABLE `part_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `part_transactions`
--
ALTER TABLE `part_transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `repairs`
--
ALTER TABLE `repairs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `Fix_item`
--
ALTER TABLE `Fix_item`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `stock_devices`
--
ALTER TABLE `stock_devices`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Performance indexes for high-volume pages
--
ALTER TABLE `repairs`
  ADD KEY `idx_repairs_sent_date` (`sent_date`);

ALTER TABLE `customer_devices`
  ADD KEY `idx_customer_devices_received_date` (`received_date`);

ALTER TABLE `device_images`
  ADD KEY `idx_device_images_device_order` (`device_id`,`upload_order`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `borrow_logs`
--
ALTER TABLE `borrow_logs`
  ADD CONSTRAINT `borrow_logs_ibfk_1` FOREIGN KEY (`machine_id`) REFERENCES `stock_devices` (`id`);

--
-- Constraints for table `device_images`
--
ALTER TABLE `device_images`
  ADD CONSTRAINT `device_images_ibfk_1` FOREIGN KEY (`device_id`) REFERENCES `customer_devices` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `part_requests`
--
ALTER TABLE `part_requests`
  ADD CONSTRAINT `part_requests_ibfk_1` FOREIGN KEY (`repair_id`) REFERENCES `repairs` (`id`),
  ADD CONSTRAINT `part_requests_ibfk_2` FOREIGN KEY (`part_id`) REFERENCES `parts` (`id`),
  ADD CONSTRAINT `part_requests_ibfk_3` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `part_requests_ibfk_4` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `part_transactions`
--
ALTER TABLE `part_transactions`
  ADD CONSTRAINT `part_transactions_ibfk_1` FOREIGN KEY (`part_id`) REFERENCES `parts` (`id`),
  ADD CONSTRAINT `part_transactions_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `repairs`
--
ALTER TABLE `repairs`
  ADD CONSTRAINT `repairs_ibfk_1` FOREIGN KEY (`customer_device_id`) REFERENCES `customer_devices` (`id`),
  ADD CONSTRAINT `repairs_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `repairs_ibfk_3` FOREIGN KEY (`service_id`) REFERENCES `users` (`id`);
--
-- Constraints for table `Fix_item`
--
ALTER TABLE `Fix_item`
  ADD CONSTRAINT `Fix_item_ibfk_1` FOREIGN KEY (`repair_id`) REFERENCES `repairs` (`id`),
  ADD CONSTRAINT `Fix_item_ibfk_2` FOREIGN KEY (`device_id`) REFERENCES `customer_devices` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
