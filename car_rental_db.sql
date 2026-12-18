-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 17, 2026 at 10:29 PM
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
-- Database: `car_rental_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `cars`
--

CREATE TABLE `cars` (
  `car_id` int(11) NOT NULL,
  `office_id` int(11) NOT NULL,
  `brand` varchar(60) NOT NULL,
  `model` varchar(80) NOT NULL,
  `year` year(4) NOT NULL,
  `plate_id` varchar(30) NOT NULL,
  `color` varchar(30) NOT NULL,
  `transmission` enum('automatic','manual') NOT NULL DEFAULT 'automatic',
  `fuel_type` enum('petrol','diesel','hybrid','electric') NOT NULL DEFAULT 'petrol',
  `seats` tinyint(3) UNSIGNED NOT NULL DEFAULT 5,
  `daily_rate` decimal(10,2) NOT NULL,
  `status` enum('active','out_of_service','rented') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `cars`
--

INSERT INTO `cars` (`car_id`, `office_id`, `brand`, `model`, `year`, `plate_id`, `color`, `transmission`, `fuel_type`, `seats`, `daily_rate`, `status`, `created_at`) VALUES
(1, 1, 'Toyota', 'Corolla', '2024', 'SUH-4821', 'Silver', 'automatic', 'petrol', 5, 1200.00, 'active', '2026-12-17 19:39:14'),
(2, 1, 'Hyundai', 'Elantra CN7', '2023', 'QSR-9104', 'Black', 'automatic', 'petrol', 5, 1350.00, 'rented', '2026-12-17 19:39:14'),
(3, 1, 'Kia', 'Sportage', '2024', 'DKH-3370', 'White', 'automatic', 'hybrid', 5, 2100.00, 'active', '2026-12-17 19:39:14'),
(4, 2, 'Nissan', 'Sunny', '2022', 'GHB-7741', 'Gray', 'automatic', 'petrol', 5, 950.00, 'out_of_service', '2026-12-17 19:39:14'),
(5, 2, 'Hyundai', 'Tucson', '2024', 'ISN-6190', 'Blue', 'automatic', 'petrol', 5, 2250.00, 'active', '2026-12-17 19:39:14'),
(6, 3, 'Toyota', 'Camry', '2024', 'DXB-5082', 'White', 'automatic', 'hybrid', 5, 2600.00, 'active', '2026-12-17 19:39:14');

-- --------------------------------------------------------

--
-- Table structure for table `customers`
--

CREATE TABLE `customers` (
  `customer_id` int(11) NOT NULL,
  `full_name` varchar(120) NOT NULL,
  `email` varchar(120) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `license_no` varchar(50) NOT NULL,
  `address` varchar(255) NOT NULL,
  `country` varchar(80) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `customers`
--

INSERT INTO `customers` (`customer_id`, `full_name`, `email`, `phone`, `license_no`, `address`, `country`, `password_hash`, `created_at`) VALUES
(1, 'Karim Hassan', 'karim.hassan@example.com', '+201001122334', 'LIC-EG-88412', '22 Fouad St, Alexandria', 'Egypt', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '2026-12-17 19:39:14'),
(2, 'Nadia Mansour', 'nadia.mansour@example.com', '+201112233445', 'LIC-EG-55291', '10 Smouha St, Alexandria', 'Egypt', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '2026-12-17 19:39:14'),
(3, 'Omar Al Suwaidi', 'omar.suwaidi@example.com', '+971504455667', 'LIC-AE-30918', 'Jumeirah Beach Residence, Dubai', 'UAE', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '2026-12-17 19:39:14');

-- --------------------------------------------------------

--
-- Table structure for table `offices`
--

CREATE TABLE `offices` (
  `office_id` int(11) NOT NULL,
  `office_name` varchar(100) NOT NULL,
  `country` varchar(80) NOT NULL,
  `city` varchar(80) NOT NULL,
  `address` varchar(255) NOT NULL,
  `phone` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `offices`
--

INSERT INTO `offices` (`office_id`, `office_name`, `country`, `city`, `address`, `phone`) VALUES
(1, 'Alexandria Downtown Office', 'Egypt', 'Alexandria', '15 Saad Zaghloul St, Raml Station', '+2034801122'),
(2, 'Borg El Arab Airport Office', 'Egypt', 'Alexandria', 'Borg El Arab International Airport Terminal', '+2034513344'),
(3, 'Dubai Marina Office', 'UAE', 'Dubai', 'Marina Walk Tower B, Dubai Marina', '+97145509988');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `payment_id` int(11) NOT NULL,
  `reservation_id` int(11) NOT NULL,
  `payment_date` date NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` enum('cash','card','online') NOT NULL DEFAULT 'card',
  `payment_status` enum('paid','refunded','pending') NOT NULL DEFAULT 'paid'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`payment_id`, `reservation_id`, `payment_date`, `amount`, `payment_method`, `payment_status`) VALUES
(1, 1, '2026-12-12', 3600.00, 'card', 'paid'),
(2, 2, '2026-12-16', 2700.00, 'cash', 'paid'),
(3, 2, '2026-12-17', 2700.00, 'online', 'paid'),
(4, 3, '2026-12-17', 7800.00, 'card', 'paid');

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `reservation_id` int(11) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `car_id` int(11) NOT NULL,
  `pickup_office_id` int(11) NOT NULL,
  `return_office_id` int(11) NOT NULL,
  `reservation_date` datetime NOT NULL DEFAULT current_timestamp(),
  `pickup_date` date NOT NULL,
  `expected_return_date` date NOT NULL,
  `actual_return_date` date DEFAULT NULL,
  `status` enum('reserved','picked_up','returned','cancelled') NOT NULL DEFAULT 'reserved',
  `total_amount` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`reservation_id`, `customer_id`, `car_id`, `pickup_office_id`, `return_office_id`, `reservation_date`, `pickup_date`, `expected_return_date`, `actual_return_date`, `status`, `total_amount`) VALUES
(1, 1, 1, 1, 1, '2026-12-10 10:30:00', '2026-12-12', '2026-12-15', '2026-12-15', 'returned', 3600.00),
(2, 2, 2, 1, 2, '2026-12-15 14:00:00', '2026-12-16', '2026-12-20', NULL, 'picked_up', 5400.00),
(3, 3, 6, 3, 3, '2026-12-17 09:15:00', '2026-12-18', '2026-12-21', NULL, 'reserved', 7800.00);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `cars`
--
ALTER TABLE `cars`
  ADD PRIMARY KEY (`car_id`),
  ADD UNIQUE KEY `plate_id` (`plate_id`),
  ADD KEY `office_id` (`office_id`);

--
-- Indexes for table `customers`
--
ALTER TABLE `customers`
  ADD PRIMARY KEY (`customer_id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `license_no` (`license_no`);

--
-- Indexes for table `offices`
--
ALTER TABLE `offices`
  ADD PRIMARY KEY (`office_id`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `reservation_id` (`reservation_id`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`reservation_id`),
  ADD KEY `customer_id` (`customer_id`),
  ADD KEY `car_id` (`car_id`),
  ADD KEY `pickup_office_id` (`pickup_office_id`),
  ADD KEY `return_office_id` (`return_office_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `cars`
--
ALTER TABLE `cars`
  MODIFY `car_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `customers`
--
ALTER TABLE `customers`
  MODIFY `customer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `offices`
--
ALTER TABLE `offices`
  MODIFY `office_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `reservation_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `cars`
--
ALTER TABLE `cars`
  ADD CONSTRAINT `cars_ibfk_1` FOREIGN KEY (`office_id`) REFERENCES `offices` (`office_id`) ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`reservation_id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`car_id`) REFERENCES `cars` (`car_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_3` FOREIGN KEY (`pickup_office_id`) REFERENCES `offices` (`office_id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_4` FOREIGN KEY (`return_office_id`) REFERENCES `offices` (`office_id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
