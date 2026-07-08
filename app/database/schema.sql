-- Esquema de Base de Datos Inicial para Trasiego
-- Plataforma de Control de Horas y Presencia Laboral
-- Diseñado para MySQL 5.7+ / MariaDB con motor InnoDB

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `absences`;
DROP TABLE IF EXISTS `monthly_signatures`;
DROP TABLE IF EXISTS `user_credentials`;
DROP TABLE IF EXISTS `password_requests`;
DROP TABLE IF EXISTS `logs`;
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `requests`;
DROP TABLE IF EXISTS `clocks`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `shifts`;
DROP TABLE IF EXISTS `areas`;
DROP TABLE IF EXISTS `centers`;

SET FOREIGN_KEY_CHECKS = 1;

-- 1. Tabla de Centros de Trabajo
CREATE TABLE `centers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `latitude` DECIMAL(10, 8) NULL DEFAULT NULL,
  `longitude` DECIMAL(11, 8) NULL DEFAULT NULL,
  `geofence_radius` INT NULL DEFAULT 100 COMMENT 'Radio de geocerca en metros',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabla de Áreas / Departamentos
CREATE TABLE `areas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabla de Turnos Horarios
CREATE TABLE `shifts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `grace_minutes` INT NOT NULL DEFAULT 15 COMMENT 'Minutos de cortesía',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabla de Usuarios / Trabajadores
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `dni` VARCHAR(20) NOT NULL UNIQUE,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `role` VARCHAR(50) NOT NULL DEFAULT 'WORKER' COMMENT 'SUPER_MANAGER, MANAGER, WORKER',
  `center_id` INT NULL,
  `area_id` INT NULL,
  `mandatory_entry_time` TIME NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'ACTIVE' COMMENT 'ACTIVE, INACTIVE',
  `remember_token` VARCHAR(255) NULL,
  `avatar` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`center_id`) REFERENCES `centers` (`id`) ON DELETE SET NULL,
  FOREIGN KEY (`area_id`) REFERENCES `areas` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabla de Fichajes (Clocks)
CREATE TABLE `clocks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `date` DATE NOT NULL,
  `real_time` TIME NOT NULL,
  `registered_time` TIME NOT NULL,
  `type` VARCHAR(10) NOT NULL COMMENT 'IN, OUT',
  `shift_id` INT NULL,
  `is_auto_adjusted` TINYINT(1) DEFAULT 0 COMMENT '1 si fue autoajustada por cortesía',
  `is_incident` TINYINT(1) DEFAULT 0 COMMENT '1 si es una incidencia',
  `incident_type` VARCHAR(50) DEFAULT 'NONE' COMMENT 'LATE, NONE',
  `incident_status` VARCHAR(50) NULL COMMENT 'PENDING, JUSTIFIED, UNJUSTIFIED',
  `incident_comment` TEXT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, VALIDATED',
  `latitude` DECIMAL(10, 8) NULL DEFAULT NULL,
  `longitude` DECIMAL(11, 8) NULL DEFAULT NULL,
  `is_out_of_range` TINYINT(1) DEFAULT 0 COMMENT '1 si fichó fuera del radio de geocerca',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`shift_id`) REFERENCES `shifts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabla de Solicitudes de Corrección
CREATE TABLE `requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `date` DATE NOT NULL,
  `start_time` TIME NULL,
  `end_time` TIME NULL,
  `type` VARCHAR(10) NOT NULL COMMENT 'IN, OUT, BOTH',
  `reason` TEXT NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, APPROVED, REJECTED',
  `admin_comment` TEXT NULL,
  `processed_by` INT NULL,
  `processed_at` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabla de Notificaciones
CREATE TABLE `notifications` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `message` TEXT NOT NULL,
  `type` VARCHAR(20) NOT NULL DEFAULT 'WARNING' COMMENT 'WARNING, SUCCESS, DANGER',
  `action_page` VARCHAR(50) NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabla de Auditoría (Logs)
CREATE TABLE `logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `action` TEXT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabla de Solicitudes de Recuperación de Contraseña
CREATE TABLE `password_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `worker_name` VARCHAR(150) NOT NULL,
  `status` VARCHAR(20) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, RESOLVED',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabla de Credenciales WebAuthn (Biometría)
CREATE TABLE `user_credentials` (
  `id` VARCHAR(255) NOT NULL,
  `user_id` INT NOT NULL,
  `public_key` TEXT NOT NULL,
  `sign_count` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Tabla de Firmas Mensuales Digitales (Canvas)
CREATE TABLE `monthly_signatures` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `year` INT NOT NULL,
  `month` INT NOT NULL,
  `signature_data` MEDIUMTEXT NOT NULL COMMENT 'Imagen PNG codificada en Base64',
  `signed_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `user_month_year` (`user_id`, `year`, `month`),
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Tabla de Vacaciones, Bajas y Ausencias Justificadas
CREATE TABLE `absences` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `type` VARCHAR(50) NOT NULL COMMENT 'VACATION, SICK_LEAVE, PERSONAL_DAYS',
  `status` VARCHAR(20) NOT NULL DEFAULT 'PENDING' COMMENT 'PENDING, APPROVED, REJECTED',
  `reason` TEXT NULL,
  `processed_by` INT NULL,
  `processed_at` DATETIME NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
