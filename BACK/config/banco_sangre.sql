-- ========================================================
-- ESTRUCTURA ACTUALIZADA DE BASE DE DATOS (HIPAA COMPLIANT): banco_sangre
-- Servidor: MariaDB / MySQL
-- ========================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

CREATE DATABASE IF NOT EXISTS `banco_sangre` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `banco_sangre`;

-- --------------------------------------------------------
-- 1. Tabla: tipos_sangre
-- --------------------------------------------------------
DROP TABLE IF EXISTS `tipos_sangre`;
CREATE TABLE `tipos_sangre` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo` varchar(15) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tipo_sangre` (`tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `tipos_sangre` (`id`, `tipo`) VALUES
(1, 'A+'), (2, 'A-'), (3, 'B+'), (4, 'B-'),
(5, 'AB+'), (6, 'AB-'), (7, 'O+'), (8, 'O-');

-- --------------------------------------------------------
-- 2. Tabla: users (Campos PII/PHI cifrados con AES y NIP Sanitario)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `correo` varchar(100) NOT NULL,
  `curp` BLOB DEFAULT NULL,                -- CIFRADO AES (PII)
  `telefono` BLOB DEFAULT NULL,            -- CIFRADO AES (PII)
  `password` varchar(255) NOT NULL,
  `nip_firma` varchar(10) DEFAULT NULL,     -- NIP DE FIRMA SANITARIA (NOM-035/NOM-253)
  `nip_configurado` tinyint(1) NOT NULL DEFAULT 0, -- BANDERA DE NIP DEFINITIVO (0=Temp, 1=Configurado)
  `rol` enum('admin','usuario') DEFAULT 'usuario',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `tipo_sanguineo` BLOB DEFAULT NULL,       -- CIFRADO AES (PHI)
  `estado` varchar(100) DEFAULT NULL,
  `municipio` varchar(100) DEFAULT NULL,
  `direccion` BLOB DEFAULT NULL,           -- CIFRADO AES (PII)
  `imagen` varchar(255) DEFAULT NULL,
  `permiso` varchar(50) DEFAULT 'usuario',
  PRIMARY KEY (`id`),
  UNIQUE KEY `correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 3. Tabla: donantes (Campos PHI/PII cifrados con AES)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `donantes`;
CREATE TABLE `donantes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `curp` BLOB DEFAULT NULL,                -- CIFRADO AES (PII)
  `nombre` varchar(255) DEFAULT NULL,
  `edad` int(11) DEFAULT NULL,
  `telefono` BLOB DEFAULT NULL,            -- CIFRADO AES (PII)
  `estado` varchar(100) DEFAULT NULL,
  `municipio` varchar(100) DEFAULT NULL,
  `direccion` BLOB DEFAULT NULL,           -- CIFRADO AES (PII)
  `tipo_sangre_id` int(11) DEFAULT NULL,
  `fecha_registro` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `tipo_sangre_id` (`tipo_sangre_id`),
  CONSTRAINT `fk_donantes_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_donantes_tipos_sangre` FOREIGN KEY (`tipo_sangre_id`) REFERENCES `tipos_sangre` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 4. Tabla: citas (Campos PHI/Ficha Médica cifrados con AES)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `citas`;
CREATE TABLE `citas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `fecha` date DEFAULT NULL,
  `hora` time DEFAULT NULL,
  `estado` enum('pendiente','confirmada','cancelada') DEFAULT 'pendiente',
  `tipo_donacion` varchar(255) DEFAULT NULL,
  `sede` varchar(255) DEFAULT NULL,
  `peso` BLOB DEFAULT NULL,                -- CIFRADO AES (PHI)
  `donado_antes` varchar(10) DEFAULT NULL,
  `medicamentos` BLOB DEFAULT NULL,        -- CIFRADO AES (PHI)
  `cirugia` varchar(10) DEFAULT NULL,
  `tipo_donante` varchar(100) DEFAULT NULL,
  `nombre_paciente` BLOB DEFAULT NULL,     -- CIFRADO AES (PII Paciente)
  `cama_piso` varchar(100) DEFAULT NULL,
  `expediente_paciente` BLOB DEFAULT NULL, -- CIFRADO AES (PHI Paciente)
  `triaje_aprobado` enum('si','no') DEFAULT 'si',
  `diferido_hasta` date DEFAULT NULL,
  `creada_en` datetime DEFAULT current_timestamp(),
  `confirmada_en` datetime DEFAULT NULL,
  `asistencia` tinyint(1) NOT NULL DEFAULT 0,
  `asistencia_en` datetime DEFAULT NULL,
  `cancelada_en` datetime DEFAULT NULL,
  `motivo_cancelacion` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_citas_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 5. Tabla: donadores
-- --------------------------------------------------------
DROP TABLE IF EXISTS `donadores`;
CREATE TABLE `donadores` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `tipo_sangre` BLOB DEFAULT NULL,         -- CIFRADO AES (PHI)
  `es_altruista` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_donadores_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 6. Tabla: inventario
-- --------------------------------------------------------
DROP TABLE IF EXISTS `inventario`;
CREATE TABLE `inventario` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tipo_sangre_id` int(11) DEFAULT NULL,
  `cantidad_disponible` int(11) DEFAULT 0,
  `fecha_actualizacion` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `tipo_sangre_id` (`tipo_sangre_id`),
  CONSTRAINT `fk_inventario_tipos_sangre` FOREIGN KEY (`tipo_sangre_id`) REFERENCES `tipos_sangre` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `inventario` (`tipo_sangre_id`, `cantidad_disponible`) VALUES
(1, 15), (2, 5), (3, 8), (4, 2), (5, 4), (6, 1), (7, 25), (8, 10);

-- --------------------------------------------------------
-- 7. Tabla: pacientes (Cifrado PII/PHI Pacientes)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `pacientes`;
CREATE TABLE `pacientes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` BLOB DEFAULT NULL,              -- CIFRADO AES (PII)
  `hospital` varchar(255) DEFAULT NULL,
  `tipo_sangre_id` int(11) DEFAULT NULL,
  `cantidad_requerida` int(11) DEFAULT NULL,
  `fecha_solicitud` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `tipo_sangre_id` (`tipo_sangre_id`),
  CONSTRAINT `fk_pacientes_tipos_sangre` FOREIGN KEY (`tipo_sangre_id`) REFERENCES `tipos_sangre` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 8. Tabla: evaluaciones_citas (Datos Clínicos Cifrados)
-- --------------------------------------------------------
DROP TABLE IF EXISTS `evaluaciones_citas`;
CREATE TABLE `evaluaciones_citas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `cita_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `evaluador_nombre` varchar(150) NOT NULL,
  `etapa_numero` int(11) NOT NULL DEFAULT 1,
  `dictamen` enum('apto','diferido_temporal','rechazado_definitivo') NOT NULL,
  `motivo_categoria` varchar(100) DEFAULT NULL,
  `observaciones` BLOB DEFAULT NULL,       -- CIFRADO AES (PHI)
  `hemoglobina` BLOB DEFAULT NULL,         -- CIFRADO AES (PHI)
  `presion_arterial` BLOB DEFAULT NULL,    -- CIFRADO AES (PHI)
  `pulso_fc` BLOB DEFAULT NULL,            -- CIFRADO AES (PHI)
  `temperatura` BLOB DEFAULT NULL,         -- CIFRADO AES (PHI)
  `horas_sueno` int(11) DEFAULT NULL,
  `peso_kg` decimal(5,2) DEFAULT NULL,
  `fecha_reevaluacion` date DEFAULT NULL,
  `hora_reevaluacion` time DEFAULT NULL,
  `creado_en` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `cita_id` (`cita_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_evaluaciones_citas` FOREIGN KEY (`cita_id`) REFERENCES `citas` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_evaluaciones_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- 9. Tabla: diferimientos_donante
-- --------------------------------------------------------
DROP TABLE IF EXISTS `diferimientos_donante`;
CREATE TABLE `diferimientos_donante` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `tipo_diferimiento` enum('temporal','definitivo') NOT NULL,
  `motivo` varchar(255) NOT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_desbloqueo` date DEFAULT NULL,
  `creado_en` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `fk_diferimientos_users` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;