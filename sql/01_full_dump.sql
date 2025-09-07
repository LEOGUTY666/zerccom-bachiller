-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Servidor: zerccom_db
-- Tiempo de generación: 07-09-2025 a las 23:45:09
-- Versión del servidor: 8.0.43
-- Versión de PHP: 8.2.27

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `zerccom`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `activities`
--

CREATE TABLE `activities` (
  `id` bigint UNSIGNED NOT NULL,
  `project_id` bigint UNSIGNED NOT NULL,
  `title` varchar(150) NOT NULL,
  `assigned_to` bigint UNSIGNED NOT NULL,
  `weight` int NOT NULL DEFAULT '1',
  `status` enum('Pendiente','En Progreso','Completada') NOT NULL DEFAULT 'Pendiente',
  `completed` tinyint(1) NOT NULL DEFAULT '0',
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `activities`
--

INSERT INTO `activities` (`id`, `project_id`, `title`, `assigned_to`, `weight`, `status`, `completed`, `completed_at`, `created_at`, `updated_at`) VALUES
(1, 2, 'Frontend', 5, 1, 'Pendiente', 0, NULL, '2025-08-31 19:05:33', '2025-08-31 19:18:35'),
(2, 1, 'instalación de transformador', 4, 1, 'Pendiente', 0, NULL, '2025-08-31 19:06:37', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `attachments`
--

CREATE TABLE `attachments` (
  `id` bigint UNSIGNED NOT NULL,
  `entity` varchar(40) NOT NULL,
  `entity_id` bigint UNSIGNED NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime_type` varchar(80) NOT NULL,
  `size_bytes` int NOT NULL,
  `uploaded_by` bigint UNSIGNED DEFAULT NULL,
  `uploaded_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `attachments`
--

INSERT INTO `attachments` (`id`, `entity`, `entity_id`, `file_path`, `mime_type`, `size_bytes`, `uploaded_by`, `uploaded_at`) VALUES
(1, 'user', 2, '/uploads/users/2025/08/31fcb2314b8a4f84.png', 'image/png', 882629, 1, '2025-08-31 09:50:35'),
(2, 'project', 1, '/uploads/projects/2025/08/ab87b8a795cf04eb.png', 'image/png', 32734, 3, '2025-08-31 11:00:58');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `entity` varchar(60) NOT NULL,
  `entity_id` bigint UNSIGNED DEFAULT NULL,
  `action` enum('CREATE','UPDATE','DELETE','LOGIN','UPLOAD') NOT NULL,
  `diff` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `audit_logs`
--

INSERT INTO `audit_logs` (`id`, `user_id`, `entity`, `entity_id`, `action`, `diff`, `created_at`) VALUES
(1, 1, 'users', 1, 'UPDATE', '{\"doc\": \"DNI-00000000\", \"role_id\": 2, \"first_name\": \"Admin\", \"last_name_m\": \"ZERCCOM\", \"last_name_p\": \"Sistema\", \"email_system\": \"admin@zerccom.com\"}', '2025-08-31 09:46:52'),
(2, 1, 'users', 2, 'CREATE', '{\"doc\": \"DNI-72017431\", \"role_id\": 2, \"first_name\": \"Leonardo\", \"last_name_m\": \"Huarcaya\", \"last_name_p\": \"Gutierrez\", \"email_system\": \"guty@zerccom.com\"}', '2025-08-31 09:50:35'),
(3, 1, 'users', 2, 'UPLOAD', '{\"file\": \"/uploads/users/2025/08/31fcb2314b8a4f84.png\"}', '2025-08-31 09:50:35'),
(4, 1, 'users', 3, 'CREATE', '{\"doc\": \"DNI-00000007\", \"role_id\": 1, \"first_name\": \"pepe\", \"last_name_m\": \"huamani\", \"last_name_p\": \"Gutierrez\", \"email_system\": \"pepe@zerccom.com\"}', '2025-08-31 09:54:57'),
(5, 3, 'users', 4, 'CREATE', '{\"doc\": \"DNI-15948762\", \"role_id\": 2, \"job_title\": \"\", \"first_name\": \"jose\", \"last_name_m\": \"anao\", \"last_name_p\": \"gutierrez\", \"email_system\": \"jose@zerccom.com\"}', '2025-08-31 10:25:50'),
(6, 3, 'users', 4, 'UPDATE', '{\"doc\": \"DNI-15948762\", \"role_id\": 3, \"job_title\": \"ingeniero civil\", \"first_name\": \"jose\", \"last_name_m\": \"anao\", \"last_name_p\": \"gutierrez\", \"email_system\": \"jose@zerccom.com\"}', '2025-08-31 10:26:43'),
(7, 3, 'projects', 1, 'CREATE', '{\"end\": \"2025-09-06\", \"name\": \"Montaje de Transformador Principal\", \"start\": \"2025-08-31\", \"status\": \"En Proceso\", \"client_id\": 4, \"responsible_id\": 4}', '2025-08-31 11:00:58'),
(8, 3, 'projects', 1, 'UPDATE', '{\"end\": \"2025-09-06\", \"name\": \"Montaje de Transformador Principal\", \"start\": \"2025-08-31\", \"status\": \"Activo\", \"client_id\": 4, \"responsible_id\": 4}', '2025-08-31 11:01:37'),
(9, 1, 'projects', 2, 'CREATE', '{\"end\": \"2025-10-31\", \"name\": \"Desarrollo de sitio web para E-commerce\", \"start\": \"2025-09-01\", \"status\": \"En Proceso\", \"client_id\": 5, \"responsible_id\": 2}', '2025-08-31 18:52:19'),
(10, 1, 'projects', 3, 'CREATE', '{\"end\": \"2026-01-15\", \"name\": \"Implementación de sistema de gestión\", \"start\": \"2025-09-15\", \"status\": \"En Proceso\", \"client_id\": 6, \"responsible_id\": 3}', '2025-08-31 18:53:38'),
(11, 2, 'activities', 1, 'CREATE', '{\"title\": \"Frontend\", \"status\": \"Pendiente\", \"weight\": 1, \"project_id\": 2, \"assigned_to\": 2}', '2025-08-31 19:05:33'),
(12, 3, 'activities', 2, 'CREATE', '{\"title\": \"instalación de transformador\", \"status\": \"Pendiente\", \"weight\": 1, \"project_id\": 1, \"assigned_to\": 4}', '2025-08-31 19:06:37'),
(13, 2, 'users', 5, 'CREATE', '{\"doc\": \"DNI-00000011\", \"role_id\": 3, \"job_title\": \"Operario\", \"first_name\": \"flavio\", \"last_name_m\": \"tupatic\", \"last_name_p\": \"Gutierrez\", \"email_system\": \"flavio@zerccom.com\"}', '2025-08-31 19:10:05'),
(14, 3, 'activities', 1, 'UPDATE', '{\"title\": \"Frontend\", \"status\": \"Pendiente\", \"weight\": 1, \"project_id\": 2, \"assigned_to\": 2}', '2025-08-31 19:18:27'),
(15, 3, 'activities', 1, 'UPDATE', '{\"title\": \"Frontend\", \"status\": \"Pendiente\", \"weight\": 1, \"project_id\": 2, \"assigned_to\": 5}', '2025-08-31 19:18:35'),
(16, 2, 'purchases', 1, 'CREATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 20:04:39'),
(17, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 1, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 20:17:14'),
(18, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 20:17:18'),
(19, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 20:52:01'),
(20, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 21:01:44'),
(21, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 21:04:07'),
(22, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 21:14:35'),
(23, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 21:14:53'),
(24, 2, 'purchases', 2, 'CREATE', '{\"item_id\": 4, \"quantity\": 50, \"available\": 0, \"unit_cost\": 15, \"supplier_id\": 2, \"purchase_date\": \"2025-08-21\"}', '2025-08-31 21:17:30'),
(25, 2, 'purchases', 2, 'UPDATE', '{\"item_id\": 4, \"quantity\": 50, \"available\": 0, \"unit_cost\": 15, \"supplier_id\": 2, \"purchase_date\": \"2025-08-21\"}', '2025-08-31 21:31:44'),
(26, 2, 'purchases', 1, 'UPDATE', '{\"item_id\": 1, \"quantity\": 100, \"available\": 0, \"unit_cost\": 2.5, \"supplier_id\": 1, \"purchase_date\": \"2025-08-31\"}', '2025-08-31 21:31:56'),
(27, 2, 'purchases', 3, 'CREATE', '{\"item_id\": 7, \"quantity\": 10, \"available\": 0, \"unit_cost\": 45, \"supplier_id\": 3, \"purchase_date\": \"2025-08-12\"}', '2025-08-31 21:34:01'),
(28, 2, 'purchases', 4, 'CREATE', '{\"item_id\": 8, \"quantity\": 15, \"available\": 0, \"unit_cost\": 60, \"supplier_id\": 4, \"purchase_date\": \"2025-09-09\"}', '2025-08-31 21:38:20'),
(29, 2, 'projects', 3, 'UPDATE', '{\"end\": \"2026-01-15\", \"name\": \"Implementación de sistema de gestión\", \"start\": \"2025-09-15\", \"status\": \"En Proceso\", \"client_id\": 6, \"responsible_id\": 5}', '2025-08-31 21:45:23'),
(30, 2, 'projects', 2, 'UPDATE', '{\"end\": \"2025-10-31\", \"name\": \"Desarrollo de sitio web para E-commerce\", \"start\": \"2025-09-01\", \"status\": \"En Proceso\", \"client_id\": 5, \"responsible_id\": 4}', '2025-08-31 21:45:30'),
(31, 2, 'projects', 3, 'UPDATE', '{\"end\": \"2026-01-15\", \"name\": \"Implementación de sistema de gestión\", \"start\": \"2025-09-15\", \"status\": \"Activo\", \"client_id\": 6, \"responsible_id\": 5}', '2025-09-01 03:47:54');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `clients`
--

CREATE TABLE `clients` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `ruc` varchar(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `clients`
--

INSERT INTO `clients` (`id`, `name`, `ruc`) VALUES
(4, 'Servicios Generales del Sur S.A.C.', '12345678910'),
(5, 'Mundo Mascotas', '10457891234'),
(6, 'Distribuidora del Norte S.A.C.', '20541236987');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inventory`
--

CREATE TABLE `inventory` (
  `item_id` bigint UNSIGNED NOT NULL,
  `quantity` int NOT NULL DEFAULT '0',
  `last_updated` datetime DEFAULT NULL,
  `status` enum('Disponible','No disponible') NOT NULL DEFAULT 'Disponible'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `inventory`
--

INSERT INTO `inventory` (`item_id`, `quantity`, `last_updated`, `status`) VALUES
(1, 100, '2025-08-31 15:04:39', 'Disponible'),
(4, 50, '2025-08-31 16:17:30', 'Disponible'),
(7, 10, '2025-08-31 16:34:01', 'Disponible'),
(8, 15, '2025-08-31 16:38:20', 'Disponible');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inventory_movements`
--

CREATE TABLE `inventory_movements` (
  `id` bigint UNSIGNED NOT NULL,
  `item_id` bigint UNSIGNED NOT NULL,
  `type` enum('Ingreso','Salida') NOT NULL,
  `quantity` int NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL DEFAULT '0.00',
  `movement_date` date NOT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `activity_id` int DEFAULT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `inventory_movements`
--

INSERT INTO `inventory_movements` (`id`, `item_id`, `type`, `quantity`, `unit_cost`, `movement_date`, `project_id`, `activity_id`, `created_by`, `created_at`) VALUES
(1, 1, 'Ingreso', 100, 0.00, '2025-08-31', NULL, NULL, 2, '2025-08-31 20:04:39'),
(2, 4, 'Ingreso', 50, 0.00, '2025-08-21', NULL, NULL, 2, '2025-08-31 21:17:30'),
(3, 7, 'Ingreso', 10, 0.00, '2025-08-12', NULL, NULL, 2, '2025-08-31 21:34:01'),
(4, 8, 'Ingreso', 15, 0.00, '2025-09-09', NULL, NULL, 2, '2025-08-31 21:38:20');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `items`
--

CREATE TABLE `items` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `unit` varchar(30) NOT NULL DEFAULT 'und'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `items`
--

INSERT INTO `items` (`id`, `name`, `unit`) VALUES
(1, 'Cable eléctrico 1.5mm²', 'metros'),
(4, 'Tubería de cobre 1/2', 'metros'),
(7, 'Interruptor termomagnético 2x32A', 'Unidades'),
(8, 'Gas Refrigerante R-410A', 'Kilogramos');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `notifications`
--

CREATE TABLE `notifications` (
  `id` bigint UNSIGNED NOT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `from_user` bigint UNSIGNED NOT NULL,
  `to_user` bigint UNSIGNED DEFAULT NULL,
  `message` text NOT NULL,
  `status` enum('Enviado','LeÃ­do') NOT NULL DEFAULT 'Enviado',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `token_hash` char(64) NOT NULL,
  `channel` enum('email','sms') NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `persons`
--

CREATE TABLE `persons` (
  `id` int NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name_p` varchar(100) NOT NULL,
  `last_name_m` varchar(100) DEFAULT NULL,
  `doc_type` enum('DNI','CE','PAS') NOT NULL,
  `doc_number` varchar(20) NOT NULL,
  `birthdate` date DEFAULT NULL,
  `address` varchar(200) DEFAULT NULL,
  `personal_email` varchar(120) DEFAULT NULL,
  `phone` varchar(30) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `persons`
--

INSERT INTO `persons` (`id`, `first_name`, `last_name_p`, `last_name_m`, `doc_type`, `doc_number`, `birthdate`, `address`, `personal_email`, `phone`, `created_at`) VALUES
(1, 'Admin', 'Sistema', 'ZERCCOM', 'DNI', '00000000', NULL, NULL, NULL, NULL, '2025-09-07 19:26:21'),
(2, 'Leonardo', 'Gutierrez', 'Huarcaya', 'DNI', '72017431', NULL, NULL, 'gutierrezleonardo795@gmail.com', NULL, '2025-09-07 19:26:21'),
(3, 'pepe', 'Gutierrez', 'huamani', 'DNI', '00000007', NULL, NULL, NULL, NULL, '2025-09-07 19:26:21'),
(4, 'jose', 'gutierrez', 'anao', 'DNI', '15948762', NULL, NULL, NULL, NULL, '2025-09-07 19:26:21'),
(5, 'flavio', 'Gutierrez', 'tupatic', 'DNI', '00000011', NULL, NULL, NULL, NULL, '2025-09-07 19:26:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `projects`
--

CREATE TABLE `projects` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `client_id` bigint UNSIGNED DEFAULT NULL,
  `manager` varchar(120) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` enum('Activo','En Proceso','Cerrado') NOT NULL DEFAULT 'Activo',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `updated_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `projects`
--

INSERT INTO `projects` (`id`, `name`, `client_id`, `manager`, `start_date`, `end_date`, `status`, `created_by`, `updated_by`, `created_at`, `updated_at`) VALUES
(1, 'Montaje de Transformador Principal', 4, NULL, '2025-08-31', '2025-09-06', 'Activo', 3, 3, '2025-08-31 11:00:58', '2025-08-31 11:01:37'),
(2, 'Desarrollo de sitio web para E-commerce', 5, NULL, '2025-09-01', '2025-10-31', 'En Proceso', 1, 2, '2025-08-31 18:52:19', '2025-08-31 21:45:30'),
(3, 'Implementación de sistema de gestión', 6, NULL, '2025-09-15', '2026-01-15', 'Activo', 1, 2, '2025-08-31 18:53:38', '2025-09-01 03:47:54');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `project_leaders`
--

CREATE TABLE `project_leaders` (
  `project_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `project_leaders`
--

INSERT INTO `project_leaders` (`project_id`, `user_id`) VALUES
(1, 4),
(2, 4),
(3, 5);

-- --------------------------------------------------------

--
-- Estructura Stand-in para la vista `project_progress`
-- (Véase abajo para la vista actual)
--
CREATE TABLE `project_progress` (
`project_id` bigint unsigned
,`progress_pct` decimal(39,0)
);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `purchases`
--

CREATE TABLE `purchases` (
  `id` bigint UNSIGNED NOT NULL,
  `item_id` bigint UNSIGNED NOT NULL,
  `supplier_id` bigint UNSIGNED DEFAULT NULL,
  `quantity` int NOT NULL,
  `unit_cost` decimal(12,2) NOT NULL,
  `purchase_date` date NOT NULL,
  `available` tinyint(1) NOT NULL DEFAULT '1',
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `purchases`
--

INSERT INTO `purchases` (`id`, `item_id`, `supplier_id`, `quantity`, `unit_cost`, `purchase_date`, `available`, `created_by`, `created_at`) VALUES
(1, 1, 1, 100, 2.50, '2025-08-31', 0, 2, '2025-08-31 20:04:39'),
(2, 4, 2, 50, 15.00, '2025-08-21', 0, 2, '2025-08-31 21:17:30'),
(3, 7, 3, 10, 45.00, '2025-08-12', 0, 2, '2025-08-31 21:34:01'),
(4, 8, 4, 15, 60.00, '2025-09-09', 0, 2, '2025-08-31 21:38:20');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `roles`
--

CREATE TABLE `roles` (
  `id` bigint UNSIGNED NOT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `roles`
--

INSERT INTO `roles` (`id`, `code`, `name`) VALUES
(1, 'GERENTE', 'Gerente'),
(2, 'ADMIN', 'Administrador'),
(3, 'TRABAJADOR', 'Trabajador');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `sales`
--

CREATE TABLE `sales` (
  `id` bigint UNSIGNED NOT NULL,
  `project_id` bigint UNSIGNED DEFAULT NULL,
  `contract_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cost_materials` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cost_labor` decimal(12,2) NOT NULL DEFAULT '0.00',
  `cost_other` decimal(12,2) NOT NULL DEFAULT '0.00',
  `status` enum('Pendiente','Facturado','Cobrado','Anulado') NOT NULL DEFAULT 'Pendiente',
  `invoice_no` varchar(400) DEFAULT NULL,
  `invoice_date` date DEFAULT NULL,
  `paid_date` date DEFAULT NULL,
  `client_id` bigint UNSIGNED DEFAULT NULL,
  `service` varchar(150) NOT NULL,
  `price` decimal(12,2) NOT NULL,
  `sale_date` date NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `sales`
--

INSERT INTO `sales` (`id`, `project_id`, `contract_amount`, `cost_materials`, `cost_labor`, `cost_other`, `status`, `invoice_no`, `invoice_date`, `paid_date`, `client_id`, `service`, `price`, `sale_date`, `created_by`, `created_at`, `updated_at`) VALUES
(1, 3, 15500.00, 0.00, 5000.00, 500.00, 'Cobrado', 'F001-0025689', '2025-10-15', '2025-10-30', 6, 'Implementación de sistema de gestión', 15500.00, '2025-10-15', 2, '2025-09-01 04:39:57', '2025-09-01 12:20:13');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `suppliers`
--

CREATE TABLE `suppliers` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(150) NOT NULL,
  `ruc` varchar(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `suppliers`
--

INSERT INTO `suppliers` (`id`, `name`, `ruc`) VALUES
(1, 'Distribuidora Eléctrica SAC', '20123456789'),
(2, 'Materiales Industriales EIRL', '10543210987'),
(3, 'Suministros Eléctricos del Perú', '20678901234'),
(4, 'Gasfrío Distribuciones', '20345678901');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `users`
--

CREATE TABLE `users` (
  `id` bigint UNSIGNED NOT NULL,
  `person_id` int DEFAULT NULL,
  `first_name` varchar(60) NOT NULL,
  `last_name_p` varchar(60) NOT NULL,
  `last_name_m` varchar(60) NOT NULL,
  `doc_type` enum('DNI','CE') NOT NULL DEFAULT 'DNI',
  `doc_number` varchar(9) NOT NULL,
  `email_personal` varchar(120) DEFAULT NULL,
  `email_system` varchar(120) NOT NULL,
  `username` varchar(80) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `must_change_pwd` tinyint(1) NOT NULL DEFAULT '1',
  `role_id` bigint UNSIGNED NOT NULL,
  `job_title` varchar(80) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `last_login` datetime DEFAULT NULL,
  `password_changed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `users`
--

INSERT INTO `users` (`id`, `person_id`, `first_name`, `last_name_p`, `last_name_m`, `doc_type`, `doc_number`, `email_personal`, `email_system`, `username`, `password_hash`, `must_change_pwd`, `role_id`, `job_title`, `active`, `last_login`, `password_changed_at`, `created_at`, `updated_at`) VALUES
(1, 1, 'Admin', 'Sistema', 'ZERCCOM', 'DNI', '00000000', NULL, 'admin@zerccom.com', 'admin.sistema000', '$2y$10$f9GBsTogzOYxEh229VE2qeOaXrZffYa2J9rqeCvI/EpdUrwz64E4S', 1, 2, NULL, 1, NULL, NULL, '2025-08-31 09:46:15', '2025-08-31 09:46:52'),
(2, 2, 'Leonardo', 'Gutierrez', 'Huarcaya', 'DNI', '720852963', 'gutierrezleonardo795@gmail.com', 'guty@zerccom.com', 'leonardo.gutierrez431', '$2y$10$hWs7Z1aPJ3vSMy/8mvGTHuggdDOdIUtT7quPp1weUG0uQwiUZHcVS', 1, 2, NULL, 1, NULL, NULL, '2025-08-31 09:50:35', NULL),
(3, 3, 'pepe', 'Gutierrez', 'huamani', 'DNI', '00000007', NULL, 'pepe@zerccom.com', 'pepe.gutierrez007', '$2y$10$RdRvsTgbNCvfRbeRT7SpuevBJj/ZgHhss9..QCaF1lMp7kXYHgP86', 1, 1, NULL, 1, NULL, NULL, '2025-08-31 09:54:57', NULL),
(4, 4, 'jose', 'gutierrez', 'anao', 'DNI', '15948762', NULL, 'jose@zerccom.com', 'jose.gutierrez762', '$2y$10$oY7sbVM1Wm2wyaAn8zaNI..RWu1Jr/sF7lE3KQ9c.vS5BMu5bNrLe', 1, 3, 'ingeniero civil', 1, NULL, NULL, '2025-08-31 10:25:50', '2025-08-31 10:26:43'),
(5, 5, 'flavio', 'Gutierrez', 'tupatic', 'DNI', '00000011', NULL, 'flavio@zerccom.com', 'flavio.gutierrez011', '$2y$10$CRzGLHXajzaopTnpuYeJ/uJLsXnSwG6GgIjwguit6HZkohsIgWPPq', 0, 3, 'Operario', 1, NULL, '2025-09-07 17:05:56', '2025-08-31 19:10:05', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `user_events`
--

CREATE TABLE `user_events` (
  `id` int UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `event_type` enum('CREDENTIALS_SENT','PASSWORD_CHANGED') NOT NULL,
  `meta` json DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Volcado de datos para la tabla `user_events`
--

INSERT INTO `user_events` (`id`, `user_id`, `event_type`, `meta`, `created_at`) VALUES
(1, 5, 'PASSWORD_CHANGED', NULL, '2025-09-07 22:05:56');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `work_logs`
--

CREATE TABLE `work_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `project_id` int NOT NULL,
  `activity_id` int DEFAULT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `hours` decimal(6,2) NOT NULL,
  `rate` decimal(12,2) NOT NULL,
  `date_work` date NOT NULL,
  `created_by` bigint UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `activities`
--
ALTER TABLE `activities`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_act_proj` (`project_id`),
  ADD KEY `fk_act_user` (`assigned_to`);

--
-- Indices de la tabla `attachments`
--
ALTER TABLE `attachments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_att_user` (`uploaded_by`);

--
-- Indices de la tabla `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_audit_user` (`user_id`);

--
-- Indices de la tabla `clients`
--
ALTER TABLE `clients`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `inventory`
--
ALTER TABLE `inventory`
  ADD PRIMARY KEY (`item_id`);

--
-- Indices de la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_mov_user` (`created_by`),
  ADD KEY `ix_mv_proj` (`project_id`),
  ADD KEY `ix_mv_act` (`activity_id`),
  ADD KEY `ix_mv_item` (`item_id`),
  ADD KEY `ix_mv_date` (`movement_date`);

--
-- Indices de la tabla `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ux_item_name` (`name`);

--
-- Indices de la tabla `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_notif_proj` (`project_id`),
  ADD KEY `fk_notif_from` (`from_user`),
  ADD KEY `fk_notif_to` (`to_user`);

--
-- Indices de la tabla `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_exp` (`user_id`,`expires_at`);

--
-- Indices de la tabla `persons`
--
ALTER TABLE `persons`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_doc` (`doc_type`,`doc_number`);

--
-- Indices de la tabla `projects`
--
ALTER TABLE `projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_proj_client` (`client_id`),
  ADD KEY `fk_proj_cby` (`created_by`),
  ADD KEY `fk_proj_uby` (`updated_by`);

--
-- Indices de la tabla `project_leaders`
--
ALTER TABLE `project_leaders`
  ADD PRIMARY KEY (`project_id`,`user_id`),
  ADD KEY `fk_pl_user` (`user_id`);

--
-- Indices de la tabla `purchases`
--
ALTER TABLE `purchases`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_buy_item` (`item_id`),
  ADD KEY `fk_buy_sup` (`supplier_id`),
  ADD KEY `fk_buy_user` (`created_by`);

--
-- Indices de la tabla `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indices de la tabla `sales`
--
ALTER TABLE `sales`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ux_sales_project` (`project_id`),
  ADD KEY `fk_sale_client` (`client_id`),
  ADD KEY `fk_sale_user` (`created_by`),
  ADD KEY `ix_sales_invoice_date` (`invoice_date`),
  ADD KEY `ix_sales_status` (`status`),
  ADD KEY `ix_sales_project` (`project_id`),
  ADD KEY `ix_sales_created_at` (`created_at`);

--
-- Indices de la tabla `suppliers`
--
ALTER TABLE `suppliers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `ux_suppliers_ruc` (`ruc`);

--
-- Indices de la tabla `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email_system` (`email_system`),
  ADD UNIQUE KEY `ux_user_doc` (`doc_type`,`doc_number`),
  ADD UNIQUE KEY `uq_username` (`username`),
  ADD UNIQUE KEY `uq_person` (`person_id`),
  ADD KEY `fk_users_role` (`role_id`);

--
-- Indices de la tabla `user_events`
--
ALTER TABLE `user_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_event_user` (`user_id`);

--
-- Indices de la tabla `work_logs`
--
ALTER TABLE `work_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_wl_proj` (`project_id`),
  ADD KEY `ix_wl_act` (`activity_id`),
  ADD KEY `ix_wl_user` (`user_id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `activities`
--
ALTER TABLE `activities`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `attachments`
--
ALTER TABLE `attachments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=32;

--
-- AUTO_INCREMENT de la tabla `clients`
--
ALTER TABLE `clients`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `items`
--
ALTER TABLE `items`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT de la tabla `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `persons`
--
ALTER TABLE `persons`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `projects`
--
ALTER TABLE `projects`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `purchases`
--
ALTER TABLE `purchases`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `roles`
--
ALTER TABLE `roles`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT de la tabla `sales`
--
ALTER TABLE `sales`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `suppliers`
--
ALTER TABLE `suppliers`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT de la tabla `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT de la tabla `user_events`
--
ALTER TABLE `user_events`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT de la tabla `work_logs`
--
ALTER TABLE `work_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

-- --------------------------------------------------------

--
-- Estructura para la vista `project_progress`
--
DROP TABLE IF EXISTS `project_progress`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `project_progress`  AS SELECT `p`.`id` AS `project_id`, round(((sum((`a`.`weight` * `a`.`completed`)) / nullif(sum(`a`.`weight`),0)) * 100),0) AS `progress_pct` FROM (`projects` `p` left join `activities` `a` on((`a`.`project_id` = `p`.`id`))) GROUP BY `p`.`id` ;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `activities`
--
ALTER TABLE `activities`
  ADD CONSTRAINT `fk_act_proj` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`),
  ADD CONSTRAINT `fk_act_user` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `attachments`
--
ALTER TABLE `attachments`
  ADD CONSTRAINT `fk_att_user` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `inventory`
--
ALTER TABLE `inventory`
  ADD CONSTRAINT `fk_inv_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`);

--
-- Filtros para la tabla `inventory_movements`
--
ALTER TABLE `inventory_movements`
  ADD CONSTRAINT `fk_mov_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `fk_mov_proj` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`),
  ADD CONSTRAINT `fk_mov_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notif_from` FOREIGN KEY (`from_user`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_notif_proj` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`),
  ADD CONSTRAINT `fk_notif_to` FOREIGN KEY (`to_user`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `fk_pw_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `projects`
--
ALTER TABLE `projects`
  ADD CONSTRAINT `fk_proj_cby` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `fk_proj_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `fk_proj_uby` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `project_leaders`
--
ALTER TABLE `project_leaders`
  ADD CONSTRAINT `fk_pl_proj` FOREIGN KEY (`project_id`) REFERENCES `projects` (`id`),
  ADD CONSTRAINT `fk_pl_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `purchases`
--
ALTER TABLE `purchases`
  ADD CONSTRAINT `fk_buy_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`),
  ADD CONSTRAINT `fk_buy_sup` FOREIGN KEY (`supplier_id`) REFERENCES `suppliers` (`id`),
  ADD CONSTRAINT `fk_buy_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `sales`
--
ALTER TABLE `sales`
  ADD CONSTRAINT `fk_sale_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`),
  ADD CONSTRAINT `fk_sale_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Filtros para la tabla `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_person` FOREIGN KEY (`person_id`) REFERENCES `persons` (`id`),
  ADD CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`);

--
-- Filtros para la tabla `user_events`
--
ALTER TABLE `user_events`
  ADD CONSTRAINT `fk_evt_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
