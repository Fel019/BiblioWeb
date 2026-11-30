-- Aplicar primero en pruebas. No modifica préstamos existentes.
CREATE TABLE IF NOT EXISTS solicitudes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 libro_id INT UNSIGNED NOT NULL,
 cantidad INT UNSIGNED NOT NULL,
 dias_prestamo INT UNSIGNED NOT NULL,
 estado ENUM('pendiente','aprobada','rechazada','entregada','vencida') NOT NULL DEFAULT 'pendiente',
 motivo VARCHAR(1000) NOT NULL DEFAULT '',
 creada DATETIME NOT NULL,
 revisada DATETIME NULL,
 recoger_antes DATETIME NULL,
 revisor_id INT UNSIGNED NULL,
 prestamo_id INT UNSIGNED NULL,
 UNIQUE KEY prestamo_unico (prestamo_id),
 KEY solicitudes_usuario_estado (usuario_id,estado),
 KEY solicitudes_vencimiento (estado,recoger_antes),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (libro_id) REFERENCES libros(id),
 FOREIGN KEY (revisor_id) REFERENCES usuarios(id),
 FOREIGN KEY (prestamo_id) REFERENCES prestamos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notificaciones (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 solicitud_id INT UNSIGNED NOT NULL,
 evento VARCHAR(30) NOT NULL,
 mensaje TEXT NOT NULL,
 creada DATETIME NOT NULL,
 leida DATETIME NULL,
 correo_estado ENUM('pendiente','aceptado','fallido') NOT NULL DEFAULT 'pendiente',
 intentos INT UNSIGNED NOT NULL DEFAULT 0,
 proximo_intento DATETIME NULL,
 correo_error VARCHAR(255) NULL,
 UNIQUE KEY aviso_unico (usuario_id,solicitud_id,evento),
 KEY avisos_usuario (usuario_id,leida),
 KEY cola_correo (correo_estado,proximo_intento),
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id),
 FOREIGN KEY (solicitud_id) REFERENCES solicitudes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
