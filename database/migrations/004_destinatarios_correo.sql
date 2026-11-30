-- Conserva todos los avisos de la campana y los estados de envío existentes.
-- Aplicar antes de configurar MAIL_REQUEST_RECIPIENTS; se puede ejecutar de nuevo.
ALTER TABLE notificaciones
 MODIFY COLUMN correo_estado ENUM('pendiente','aceptado','fallido','omitido') NOT NULL DEFAULT 'pendiente';
