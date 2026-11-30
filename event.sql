-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 28, 2026 at 05:44 AM
-- Server version: 10.11.16-MariaDB
-- PHP Version: 8.3.36
-- PHP Version: 8.3.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;

SET time_zone = "+00:00";



/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `event`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `AdminID` int(11) NOT NULL,
  `AdminName` varchar(255) NOT NULL,
  `Email` varchar(255) NOT NULL,
  `PasswordHash` varchar(255) NOT NULL,
  `IsActive` tinyint(1) NOT NULL DEFAULT 1,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`AdminID`, `AdminName`, `Email`, `PasswordHash`, `IsActive`, `CreatedAt`) VALUES
(1, 'Super Admin', 'admin@eventhub.local', '$2b$12$2bbE6.Fm26tXdeHDNd3qROJXLomB5frmrJj84rra4OCH.9JocYZU.', 1, '2026-10-03 10:00:50'),
(2, 'System Admin', 'admin-register-1791022631158@eventhub.local', '$2b$10$/Ot02bRw0nKaHTZuyuonCuSAhGQ0GXbo//sZ1FlaMWDJ2vJtiAjqO', 1, '2026-10-03 10:17:11');

-- --------------------------------------------------------

--
-- Table structure for table `auditlogs`
--

CREATE TABLE `auditlogs` (
  `AuditLogID` bigint(20) UNSIGNED NOT NULL,
  `ActorRole` varchar(32) DEFAULT NULL,
  `ActorID` int(11) DEFAULT NULL,
  `ActorName` varchar(255) DEFAULT NULL,
  `ActorEmail` varchar(255) DEFAULT NULL,
  `Action` varchar(255) NOT NULL,
  `HttpMethod` varchar(10) NOT NULL,
  `Route` varchar(255) NOT NULL,
  `StatusCode` smallint(5) UNSIGNED NOT NULL,
  `IpAddress` varchar(45) DEFAULT NULL,
  `UserAgent` varchar(512) DEFAULT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `auditlogs`
--

INSERT INTO `auditlogs` (`AuditLogID`, `ActorRole`, `ActorID`, `ActorName`, `ActorEmail`, `Action`, `HttpMethod`, `Route`, `StatusCode`, `IpAddress`, `UserAgent`, `CreatedAt`) VALUES
(1, 'admin', 1, 'Super Admin', 'admin@eventhub.local', 'AUTH.LOGIN', 'POST', '/api/auth/login', 200, '127.0.0.1', 'node', '2026-10-03 10:04:29'),
(2, 'admin', 1, 'Super Admin', 'admin@eventhub.local', 'AUTH.LOGIN', 'POST', '/api/auth/login', 200, '127.0.0.1', 'node', '2026-10-03 10:04:34'),
(3, 'admin', 2, 'System Admin', 'admin-register-1791022631158@eventhub.local', 'AUTH.REGISTER', 'POST', '/api/auth/register', 201, '127.0.0.1', 'node', '2026-10-03 10:17:11');

-- --------------------------------------------------------

--
-- Table structure for table `eventcategories`
--

CREATE TABLE `eventcategories` (
  `CategoryID` int(11) NOT NULL,
  `CategoryName` varchar(100) NOT NULL,
  `Description` text DEFAULT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eventcategories`
--

INSERT INTO `eventcategories` (`CategoryID`, `CategoryName`, `Description`, `CreatedAt`) VALUES
(1, 'Dance', 'Cultural dance', '2026-09-11 06:03:56'),
(2, 'Jazzing', 'Communicating with the new fellow freshers', '2026-09-14 07:33:05');

-- --------------------------------------------------------

--
-- Table structure for table `eventcategorymapping`
--

CREATE TABLE `eventcategorymapping` (
  `MappingID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `CategoryID` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eventcategorymapping`
--

INSERT INTO `eventcategorymapping` (`MappingID`, `EventID`, `CategoryID`) VALUES
(4, 1, 1),
(2, 2, 1),
(3, 3, 1),
(5, 4, 2),
(6, 6, 1);

-- --------------------------------------------------------

--
-- Table structure for table `eventfeedback`
--

CREATE TABLE `eventfeedback` (
  `FeedbackID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `ParticipantID` int(11) NOT NULL,
  `Rating` int(11) DEFAULT NULL CHECK (`Rating` between 1 and 5),
  `FeedbackText` text DEFAULT NULL,
  `FeedbackDate` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eventfeedback`
--

INSERT INTO `eventfeedback` (`FeedbackID`, `EventID`, `ParticipantID`, `Rating`, `FeedbackText`, `FeedbackDate`) VALUES
(1, 1, 1, 2, 'You brought Boring artists', '2026-09-14 07:30:04'),
(2, 1, 1, 2, 'You brought Boring artists', '2026-09-14 07:30:09');

-- --------------------------------------------------------

--
-- Table structure for table `eventorganizers`
--

CREATE TABLE `eventorganizers` (
  `EventOrganizerID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `OrganizerID` int(11) NOT NULL,
  `AssignedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eventorganizers`
--

INSERT INTO `eventorganizers` (`EventOrganizerID`, `EventID`, `OrganizerID`, `AssignedAt`) VALUES
(1, 1, 1, '2026-09-11 06:04:05'),
(2, 2, 1, '2026-09-11 06:04:09'),
(3, 3, 1, '2026-09-12 03:11:10'),
(4, 4, 1, '2026-09-14 07:33:14'),
(5, 5, 3, '2026-09-24 14:42:29'),
(6, 6, 4, '2026-09-28 20:00:36'),
(7, 7, 4, '2026-10-01 04:56:38');

-- --------------------------------------------------------

--
-- Table structure for table `eventparticipants`
--

CREATE TABLE `eventparticipants` (
  `EventParticipantID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `ParticipantID` int(11) NOT NULL,
  `RegisteredAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `eventparticipants`
--

INSERT INTO `eventparticipants` (`EventParticipantID`, `EventID`, `ParticipantID`, `RegisteredAt`) VALUES
(1, 3, 1, '2026-09-12 03:15:23'),
(3, 1, 1, '2026-09-12 04:06:09'),
(4, 4, 1, '2026-09-14 07:37:48'),
(7, 6, 6, '2026-09-30 11:47:29'),
(8, 3, 6, '2026-09-30 17:21:38'),
(9, 1, 6, '2026-09-30 17:21:58');

-- --------------------------------------------------------

--
-- Table structure for table `eventresources`
--

CREATE TABLE `eventresources` (
  `ResourceID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `ResourceName` varchar(255) NOT NULL,
  `Description` text DEFAULT NULL,
  `ResourceFile` varchar(500) DEFAULT NULL,
  `UploadedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `events`
--

CREATE TABLE `events` (
  `EventID` int(11) NOT NULL,
  `EventName` varchar(255) NOT NULL,
  `Description` text DEFAULT NULL,
  `EventDate` date NOT NULL,
  `StartTime` time NOT NULL,
  `EndTime` time NOT NULL,
  `Location` varchar(255) NOT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `UpdatedAt` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `events`
--

INSERT INTO `events` (`EventID`, `EventName`, `Description`, `EventDate`, `StartTime`, `EndTime`, `Location`, `CreatedAt`, `UpdatedAt`) VALUES
(1, 'Cultural Gala', 'Cultural activities', '2026-09-13', '09:20:00', '22:04:00', 'Main Hall', '2026-09-11 06:04:05', '2026-09-12 04:04:56'),
(2, 'Cultural Gala', 'Cultural activities', '2026-09-11', '09:20:00', '22:04:00', 'Main Hall', '2026-09-11 06:04:09', '2026-09-11 06:04:09'),
(3, 'Freshers Ball', 'For freshers', '2026-09-12', '06:12:00', '18:10:00', 'Uni Pitch', '2026-09-12 03:11:10', '2026-09-12 03:11:10'),
(4, 'Orientation Jazz', 'For all freshers', '2026-09-17', '10:00:00', '22:00:00', 'D-plus', '2026-09-14 07:33:14', '2026-09-14 07:33:14'),
(5, 'Shamira', 'Nail show', '2026-09-24', '10:10:00', '10:10:00', 'Regina', '2026-09-24 14:42:29', '2026-09-24 14:45:14'),
(6, 'September to remember', 'Prayers', '2026-09-29', '07:10:00', '07:10:00', 'UKI', '2026-09-28 20:00:36', '2026-09-28 20:00:36'),
(7, 'Report presentation', 'All Students', '2023-02-12', '15:30:00', '23:00:00', 'Lab III - faculty of Science', '2026-10-01 04:56:38', '2026-10-01 04:56:38');

-- --------------------------------------------------------

--
-- Table structure for table `eventstickers`
--

CREATE TABLE `eventstickers` (
  `EventStickerID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `StickerID` int(11) NOT NULL,
  `AttachedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `NotificationID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `Message` text NOT NULL,
  `Timestamp` timestamp NOT NULL DEFAULT current_timestamp(),
  `IsRead` tinyint(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`NotificationID`, `EventID`, `Message`, `Timestamp`, `IsRead`) VALUES
(1, 1, 'Friendly reminder: Please bring your ticket (printed or digital) for entry.', '2026-09-12 04:43:46', 1);

-- --------------------------------------------------------

--
-- Table structure for table `organizers`
--

CREATE TABLE `organizers` (
  `OrganizerID` int(11) NOT NULL,
  `OrganizerName` varchar(255) NOT NULL,
  `ContactNumber` varchar(20) DEFAULT NULL,
  `Email` varchar(255) DEFAULT NULL,
  `ProfileImage` varchar(500) DEFAULT NULL,
  `PasswordHash` varchar(255) NOT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `organizers`
--

INSERT INTO `organizers` (`OrganizerID`, `OrganizerName`, `ContactNumber`, `Email`, `ProfileImage`, `PasswordHash`, `CreatedAt`) VALUES
(1, 'Kaltech', '0781092108', 'jammimelison@gmail.com', NULL, '$2y$10$vTuWOsVO4H/UqFh/OQyHVuwMi/fc/6uyCbU6x50U2V7fCMZJ8zYqa', '2026-09-11 05:18:15'),
(2, 'Relixs', '0781092108', 'elison@gmail.com', NULL, '$2y$10$ALbot5Dq8UnJa3HJZQWCKuW/VILazVyOnfriHWNyGB4YpfPPuZCNG', '2026-09-11 05:26:08'),
(3, 'Elyson', '0781234843', 'eli@gmail.com', NULL, '$2b$10$7MthOQb5MtVf2dZYbicrnOnfMfvQHMVhC565Vd3VtXCk5WtJiyIii', '2026-09-24 14:39:51'),
(4, 'Ian', '0742782927', 'jamim@gmail.com', NULL, '$2b$10$airsqINgOCHrzPNWrFbZreB9DI4zinRo1cFzehIlWwkDXQRWcBQxa', '2026-09-28 19:57:27'),
(5, 'GU', '0760078738', 'kiizatrevour@gmail.com', NULL, '$2y$10$AdJDfhCNO2ebyJ/HlaoRkuVvFkXm164rIwSn5f7g2GwK7ee9jnD8W', '2026-09-30 17:13:46');

-- --------------------------------------------------------

--
-- Table structure for table `participants`
--

CREATE TABLE `participants` (
  `ParticipantID` int(11) NOT NULL,
  `FirstName` varchar(100) NOT NULL,
  `LastName` varchar(100) NOT NULL,
  `ContactNumber` varchar(20) DEFAULT NULL,
  `Email` varchar(255) DEFAULT NULL,
  `ProfileImage` varchar(500) DEFAULT NULL,
  `PasswordHash` varchar(255) NOT NULL,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `participants`
--

INSERT INTO `participants` (`ParticipantID`, `FirstName`, `LastName`, `ContactNumber`, `Email`, `ProfileImage`, `PasswordHash`, `CreatedAt`) VALUES
(1, 'Elison', 'Akweteiroho', '0781092108', 'elison@gmail.com', NULL, '$2y$10$lUyol0nwtJU804i0GmfAIeP7AGjqbMx2onGRnRWL0miL9bCVtFcXy', '2026-09-12 03:08:31'),
(2, 'Jammim', 'Elison', '0706445806', 'jammimeli@gmail.com', NULL, '$2b$12$9zREuRXdJBS/asvIfCHoMuh3N3BxO4hqprPsBFCOsXmJ7qc6Bqv/S', '2026-09-18 15:33:40'),
(4, 'Tindyebwa', 'Ian', '078665438', 'iantindyebwa2@gmail.com', NULL, '$2b$10$7bdOIiKhVZnnPW.fB4BFVeQwecF0IVckRY4D1puWgTgqvNYfULOJW', '2026-09-25 11:44:09'),
(5, 'Ian', 'Ian', '0776272819', 'jammim@gmail.com', NULL, '$2b$10$bdg75gatjoL/sxrvrHIoEe3Zq.UjSZk/vfD/AT/fzXrbZ9xeJhSCS', '2026-09-28 17:58:32'),
(6, 'Jammim', 'Elison', '074617381', 'son@gmail.com', NULL, '$2y$10$rWPWUUZ6X.4moL3Ww2ytyOXCFOnHZ5NxEUrjLok0Z9eltALA.Ohoa', '2026-09-30 11:06:16'),
(7, 'Kalt', 'Kalt', '0781092108', 'jammimelison@gmail.com', NULL, '1234567890', '2026-11-16 13:09:20'),
(8, 'Elly', 'Elly', '0745336522', 'eli@gmail.com', NULL, '$2b$12$94SdEbpa3hb5S4nFEzoTrexwq//vRqaUEMl.0zlr80fDQRjX89wYm', '2026-11-18 12:21:25');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `PaymentID` int(11) NOT NULL,
  `TicketID` int(11) NOT NULL,
  `Amount` decimal(10,2) NOT NULL,
  `Method` enum('cash','card','gcash','paymaya','bank','other') DEFAULT 'cash',
  `ReferenceNo` varchar(100) DEFAULT NULL,
  `Status` enum('pending','completed','refunded','failed') DEFAULT 'pending',
  `PaidAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `payments`
--

INSERT INTO `payments` (`PaymentID`, `TicketID`, `Amount`, `Method`, `ReferenceNo`, `Status`, `PaidAt`) VALUES
(1, 1, 100.00, 'cash', '', 'completed', '2026-09-12 03:15:23'),
(2, 2, 500.00, 'cash', '', 'completed', '2026-09-12 03:18:41'),
(3, 2, -500.00, 'other', NULL, 'refunded', '2026-09-12 03:48:38'),
(4, 3, 100.00, 'bank', '', 'completed', '2026-09-12 04:06:09'),
(5, 4, 1000.00, 'card', '', 'completed', '2026-09-14 07:37:48'),
(6, 5, 2500.00, 'cash', '', 'completed', '2026-09-14 07:49:04'),
(7, 6, 5000.00, 'cash', '', 'completed', '2026-09-14 07:50:59'),
(8, 6, -5000.00, 'other', NULL, 'refunded', '2026-09-14 07:51:55'),
(9, 5, -2500.00, 'other', NULL, 'refunded', '2026-09-14 07:52:00'),
(10, 4, -1000.00, 'other', NULL, 'refunded', '2026-09-14 07:52:04');

-- --------------------------------------------------------

--
-- Table structure for table `stickers`
--

CREATE TABLE `stickers` (
  `StickerID` int(11) NOT NULL,
  `StickerName` varchar(50) NOT NULL,
  `IconEmoji` varchar(10) DEFAULT NULL,
  `ColorHex` varchar(7) DEFAULT '#6366f1',
  `Description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `tickets`
--

CREATE TABLE `tickets` (
  `TicketID` int(11) NOT NULL,
  `TicketCode` varchar(50) NOT NULL,
  `TicketTypeID` int(11) NOT NULL,
  `ParticipantID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `Quantity` int(11) NOT NULL DEFAULT 1,
  `TotalPrice` decimal(10,2) NOT NULL DEFAULT 0.00,
  `Status` enum('reserved','paid','cancelled','used') DEFAULT 'reserved',
  `IssuedAt` timestamp NOT NULL DEFAULT current_timestamp(),
  `PaidAt` datetime DEFAULT NULL,
  `UsedAt` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tickets`
--

INSERT INTO `tickets` (`TicketID`, `TicketCode`, `TicketTypeID`, `ParticipantID`, `EventID`, `Quantity`, `TotalPrice`, `Status`, `IssuedAt`, `PaidAt`, `UsedAt`) VALUES
(1, 'TKT-9390174006', 2, 1, 3, 1, 100.00, 'paid', '2026-09-12 03:15:23', '2026-09-12 06:15:23', NULL),
(2, 'TKT-8EE525A609', 2, 1, 3, 5, 500.00, 'cancelled', '2026-09-12 03:18:41', '2026-09-12 06:18:41', NULL),
(3, 'TKT-59F4DE23F8', 1, 1, 1, 1, 100.00, 'paid', '2026-09-12 04:06:09', '2026-09-12 07:06:09', NULL),
(4, 'TKT-6238C2BF6A', 3, 1, 4, 1, 1000.00, 'cancelled', '2026-09-14 07:37:48', '2026-09-14 10:37:48', NULL),
(5, 'TKT-027D0ABDFB', 5, 1, 4, 10, 2500.00, 'cancelled', '2026-09-14 07:49:04', '2026-09-14 10:49:04', NULL),
(6, 'TKT-FD4BD17EB4', 4, 1, 4, 10, 5000.00, 'cancelled', '2026-09-14 07:50:59', '2026-09-14 10:50:59', NULL),
(7, 'TKT-MUO1JBAV', 6, 6, 6, 1, 199.00, 'reserved', '2026-09-30 11:47:29', NULL, NULL),
(8, 'TKT-MUODH1KV', 2, 6, 3, 1, 100.00, 'reserved', '2026-09-30 17:21:38', NULL, NULL),
(9, 'TKT-MUODHH2S', 1, 6, 1, 1, 100.00, 'reserved', '2026-09-30 17:21:58', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `tickettypes`
--

CREATE TABLE `tickettypes` (
  `TicketTypeID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `TicketName` varchar(100) NOT NULL,
  `Price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `QuantityTotal` int(11) NOT NULL DEFAULT 0,
  `QuantitySold` int(11) NOT NULL DEFAULT 0,
  `Description` text DEFAULT NULL,
  `SaleStart` datetime DEFAULT NULL,
  `SaleEnd` datetime DEFAULT NULL,
  `IsActive` tinyint(1) DEFAULT 1,
  `CreatedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `tickettypes`
--

INSERT INTO `tickettypes` (`TicketTypeID`, `EventID`, `TicketName`, `Price`, `QuantityTotal`, `QuantitySold`, `Description`, `SaleStart`, `SaleEnd`, `IsActive`, `CreatedAt`) VALUES
(1, 1, 'VIP', 100.00, 2, 2, 'Nsava', NULL, NULL, 1, '2026-09-11 06:10:02'),
(2, 3, 'Early Bird', 100.00, 10, 2, 'First Come', NULL, NULL, 1, '2026-09-12 03:14:25'),
(3, 4, 'VIP', 1000.00, 100, 0, 'Very Spot for personal Jazz', NULL, NULL, 1, '2026-09-14 07:34:01'),
(4, 4, 'Ordinary', 500.00, 10, 0, 'Normal treats', NULL, NULL, 1, '2026-09-14 07:34:34'),
(5, 4, 'Early Bird', 250.00, 50, 0, 'For those coming early', NULL, NULL, 1, '2026-09-14 07:35:12'),
(6, 6, 'Prayer', 199.00, 1000000, 1, NULL, NULL, NULL, 1, '2026-09-28 20:04:14'),
(7, 7, 'EVerybody', 12.00, 50, 0, NULL, NULL, NULL, 1, '2026-10-01 04:57:57');

-- --------------------------------------------------------

--
-- Table structure for table `wishlist`
--

CREATE TABLE `wishlist` (
  `WishlistID` int(11) NOT NULL,
  `ParticipantID` int(11) NOT NULL,
  `EventID` int(11) NOT NULL,
  `AddedAt` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `wishlist`
--

INSERT INTO `wishlist` (`WishlistID`, `ParticipantID`, `EventID`, `AddedAt`) VALUES
(4, 1, 3, '2026-09-12 03:39:33'),
(7, 1, 4, '2026-09-14 07:37:14'),
(8, 5, 4, '2026-09-28 17:59:00'),
(9, 5, 6, '2026-09-28 20:02:30'),
(10, 6, 6, '2026-09-30 11:47:21'),
(12, 6, 2, '2026-09-30 11:54:14'),
(13, 6, 1, '2026-09-30 17:21:51');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`AdminID`),
  ADD UNIQUE KEY `uq_admins_email` (`Email`);

--
-- Indexes for table `auditlogs`
--
ALTER TABLE `auditlogs`
  ADD PRIMARY KEY (`AuditLogID`),
  ADD KEY `idx_auditlogs_created` (`CreatedAt`),
  ADD KEY `idx_auditlogs_actor` (`ActorRole`,`ActorID`),
  ADD KEY `idx_auditlogs_action` (`Action`);

--
-- Indexes for table `eventcategories`
--
ALTER TABLE `eventcategories`
  ADD PRIMARY KEY (`CategoryID`),
  ADD UNIQUE KEY `CategoryName` (`CategoryName`),
  ADD KEY `idx_category_name` (`CategoryName`);

--
-- Indexes for table `eventcategorymapping`
--
ALTER TABLE `eventcategorymapping`
  ADD PRIMARY KEY (`MappingID`),
  ADD UNIQUE KEY `uq_event_category` (`EventID`,`CategoryID`),
  ADD KEY `idx_ecm_event` (`EventID`),
  ADD KEY `idx_ecm_category` (`CategoryID`);

--
-- Indexes for table `eventfeedback`
--
ALTER TABLE `eventfeedback`
  ADD PRIMARY KEY (`FeedbackID`),
  ADD KEY `idx_fb_event` (`EventID`),
  ADD KEY `idx_fb_participant` (`ParticipantID`),
  ADD KEY `idx_fb_rating` (`Rating`);

--
-- Indexes for table `eventorganizers`
--
ALTER TABLE `eventorganizers`
  ADD PRIMARY KEY (`EventOrganizerID`),
  ADD UNIQUE KEY `uq_event_organizer` (`EventID`,`OrganizerID`),
  ADD KEY `idx_eo_event` (`EventID`),
  ADD KEY `idx_eo_organizer` (`OrganizerID`);

--
-- Indexes for table `eventparticipants`
--
ALTER TABLE `eventparticipants`
  ADD PRIMARY KEY (`EventParticipantID`),
  ADD UNIQUE KEY `uq_event_participant` (`EventID`,`ParticipantID`),
  ADD KEY `idx_ep_event` (`EventID`),
  ADD KEY `idx_ep_participant` (`ParticipantID`);

--
-- Indexes for table `eventresources`
--
ALTER TABLE `eventresources`
  ADD PRIMARY KEY (`ResourceID`),
  ADD KEY `idx_er_event` (`EventID`),
  ADD KEY `idx_er_name` (`ResourceName`);

--
-- Indexes for table `events`
--
ALTER TABLE `events`
  ADD PRIMARY KEY (`EventID`),
  ADD KEY `idx_event_date` (`EventDate`),
  ADD KEY `idx_event_name` (`EventName`);

--
-- Indexes for table `eventstickers`
--
ALTER TABLE `eventstickers`
  ADD PRIMARY KEY (`EventStickerID`),
  ADD UNIQUE KEY `uq_event_sticker` (`EventID`,`StickerID`),
  ADD KEY `fk_es_sticker` (`StickerID`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`NotificationID`),
  ADD KEY `idx_notif_event` (`EventID`),
  ADD KEY `idx_notif_timestamp` (`Timestamp`),
  ADD KEY `idx_notif_isread` (`IsRead`);

--
-- Indexes for table `organizers`
--
ALTER TABLE `organizers`
  ADD PRIMARY KEY (`OrganizerID`),
  ADD UNIQUE KEY `Email` (`Email`),
  ADD KEY `idx_organizer_name` (`OrganizerName`),
  ADD KEY `idx_organizer_email` (`Email`);

--
-- Indexes for table `participants`
--
ALTER TABLE `participants`
  ADD PRIMARY KEY (`ParticipantID`),
  ADD UNIQUE KEY `Email` (`Email`),
  ADD KEY `idx_participant_name` (`FirstName`,`LastName`),
  ADD KEY `idx_participant_email` (`Email`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`PaymentID`),
  ADD KEY `idx_pay_ticket` (`TicketID`),
  ADD KEY `idx_pay_paidat` (`PaidAt`);

--
-- Indexes for table `stickers`
--
ALTER TABLE `stickers`
  ADD PRIMARY KEY (`StickerID`),
  ADD UNIQUE KEY `StickerName` (`StickerName`);

--
-- Indexes for table `tickets`
--
ALTER TABLE `tickets`
  ADD PRIMARY KEY (`TicketID`),
  ADD UNIQUE KEY `TicketCode` (`TicketCode`),
  ADD KEY `fk_tk_type` (`TicketTypeID`),
  ADD KEY `idx_tk_code` (`TicketCode`),
  ADD KEY `idx_tk_event` (`EventID`),
  ADD KEY `idx_tk_participant` (`ParticipantID`),
  ADD KEY `idx_tk_status` (`Status`);

--
-- Indexes for table `tickettypes`
--
ALTER TABLE `tickettypes`
  ADD PRIMARY KEY (`TicketTypeID`),
  ADD KEY `idx_tt_event` (`EventID`),
  ADD KEY `idx_tt_active` (`IsActive`);

--
-- Indexes for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD PRIMARY KEY (`WishlistID`),
  ADD UNIQUE KEY `uq_wishlist` (`ParticipantID`,`EventID`),
  ADD KEY `fk_wl_event` (`EventID`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `AdminID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `auditlogs`
--
ALTER TABLE `auditlogs`
  MODIFY `AuditLogID` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `eventcategories`
--
ALTER TABLE `eventcategories`
  MODIFY `CategoryID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `eventcategorymapping`
--
ALTER TABLE `eventcategorymapping`
  MODIFY `MappingID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `eventfeedback`
--
ALTER TABLE `eventfeedback`
  MODIFY `FeedbackID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `eventorganizers`
--
ALTER TABLE `eventorganizers`
  MODIFY `EventOrganizerID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `eventparticipants`
--
ALTER TABLE `eventparticipants`
  MODIFY `EventParticipantID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `eventresources`
--
ALTER TABLE `eventresources`
  MODIFY `ResourceID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `events`
--
ALTER TABLE `events`
  MODIFY `EventID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `eventstickers`
--
ALTER TABLE `eventstickers`
  MODIFY `EventStickerID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `NotificationID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `organizers`
--
ALTER TABLE `organizers`
  MODIFY `OrganizerID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `participants`
--
ALTER TABLE `participants`
  MODIFY `ParticipantID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `PaymentID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `stickers`
--
ALTER TABLE `stickers`
  MODIFY `StickerID` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `tickets`
--
ALTER TABLE `tickets`
  MODIFY `TicketID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `tickettypes`
--
ALTER TABLE `tickettypes`
  MODIFY `TicketTypeID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `wishlist`
--
ALTER TABLE `wishlist`
  MODIFY `WishlistID` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `eventcategorymapping`
--
ALTER TABLE `eventcategorymapping`
  ADD CONSTRAINT `fk_ecm_category` FOREIGN KEY (`CategoryID`) REFERENCES `eventcategories` (`CategoryID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ecm_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `eventfeedback`
--
ALTER TABLE `eventfeedback`
  ADD CONSTRAINT `fk_fb_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_fb_participant` FOREIGN KEY (`ParticipantID`) REFERENCES `participants` (`ParticipantID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `eventorganizers`
--
ALTER TABLE `eventorganizers`
  ADD CONSTRAINT `fk_eo_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_eo_organizer` FOREIGN KEY (`OrganizerID`) REFERENCES `organizers` (`OrganizerID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `eventparticipants`
--
ALTER TABLE `eventparticipants`
  ADD CONSTRAINT `fk_ep_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ep_participant` FOREIGN KEY (`ParticipantID`) REFERENCES `participants` (`ParticipantID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `eventresources`
--
ALTER TABLE `eventresources`
  ADD CONSTRAINT `fk_er_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `eventstickers`
--
ALTER TABLE `eventstickers`
  ADD CONSTRAINT `fk_es_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_es_sticker` FOREIGN KEY (`StickerID`) REFERENCES `stickers` (`StickerID`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_pay_ticket` FOREIGN KEY (`TicketID`) REFERENCES `tickets` (`TicketID`) ON DELETE CASCADE;

--
-- Constraints for table `tickets`
--
ALTER TABLE `tickets`
  ADD CONSTRAINT `fk_tk_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_tk_participant` FOREIGN KEY (`ParticipantID`) REFERENCES `participants` (`ParticipantID`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_tk_type` FOREIGN KEY (`TicketTypeID`) REFERENCES `tickettypes` (`TicketTypeID`) ON DELETE CASCADE;

--
-- Constraints for table `tickettypes`
--
ALTER TABLE `tickettypes`
  ADD CONSTRAINT `fk_tt_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE;

--
-- Constraints for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD CONSTRAINT `fk_wl_event` FOREIGN KEY (`EventID`) REFERENCES `events` (`EventID`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_wl_participant` FOREIGN KEY (`ParticipantID`) REFERENCES `participants` (`ParticipantID`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
