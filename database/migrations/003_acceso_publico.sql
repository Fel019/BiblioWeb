-- Registro público y enlaces de un solo uso. No modifica cuentas existentes.
CREATE TABLE IF NOT EXISTS acceso_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 token_hash CHAR(64) NOT NULL UNIQUE,
 tipo ENUM('registro','recuperacion') NOT NULL,
 correo VARCHAR(150) NOT NULL,
 nombre VARCHAR(150) NOT NULL DEFAULT '',
 rol VARCHAR(30) NOT NULL DEFAULT '',
 usuario_id INT UNSIGNED NULL,
 password_fingerprint CHAR(64) NULL,
 creada DATETIME NOT NULL,
 vence DATETIME NOT NULL,
 usada DATETIME NULL,
 KEY acceso_correo (correo,tipo),
 KEY acceso_vencimiento (vence)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
CREATE TABLE IF NOT EXISTS acceso_limites (
 clave CHAR(64) PRIMARY KEY,
 ventana BIGINT NOT NULL,
 intentos INT UNSIGNED NOT NULL,
 actualizada DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
