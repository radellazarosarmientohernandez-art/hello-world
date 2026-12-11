-- Migración del catálogo a productos y mensajería entre usuarios.
-- Ejecutar UNA SOLA VEZ desde phpMyAdmin seleccionando la base de datos del sitio.
ALTER TABLE contenido
  ADD COLUMN precio DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER descripcion;
CREATE TABLE IF NOT EXISTS mensajes (
  id INT NOT NULL AUTO_INCREMENT,
  remitente_id INT NOT NULL,
  destinatario_id INT NOT NULL,
  mensaje TEXT NOT NULL,
  fecha_envio TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  leido TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_mensajes_remitente (remitente_id),
  KEY idx_mensajes_destinatario (destinatario_id),
  KEY idx_mensajes_fecha (fecha_envio),
  CONSTRAINT fk_mensajes_remitente FOREIGN KEY (remitente_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_mensajes_destinatario FOREIGN KEY (destinatario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
