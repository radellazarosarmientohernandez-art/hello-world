-- Migración Galantis Shop: comentarios, intereses y mensajes de visitantes
-- Ejecutar una sola vez desde phpMyAdmin, seleccionando la base de datos del sitio.

CREATE TABLE IF NOT EXISTS comentarios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    producto_id INT NOT NULL,
    usuario_id INT NULL,
    nombre VARCHAR(80) NOT NULL DEFAULT 'Anónimo',
    comentario TEXT NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_comentarios_producto_fecha (producto_id, fecha),
    KEY idx_comentarios_usuario (usuario_id),
    CONSTRAINT fk_comentarios_producto FOREIGN KEY (producto_id)
        REFERENCES contenido(id) ON DELETE CASCADE,
    CONSTRAINT fk_comentarios_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intereses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    producto_id INT NOT NULL,
    usuario_id INT NOT NULL,
    vendedor_id INT NOT NULL,
    fecha TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_interes_producto_usuario (producto_id, usuario_id),
    KEY idx_intereses_vendedor_fecha (vendedor_id, fecha),
    CONSTRAINT fk_intereses_producto FOREIGN KEY (producto_id)
        REFERENCES contenido(id) ON DELETE CASCADE,
    CONSTRAINT fk_intereses_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_intereses_vendedor FOREIGN KEY (vendedor_id)
        REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mensajes_visitantes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    producto_id INT NOT NULL,
    vendedor_id INT NOT NULL,
    nombre VARCHAR(80) NOT NULL DEFAULT 'Anónimo',
    contacto VARCHAR(190) NULL,
    mensaje TEXT NOT NULL,
    fecha_envio TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    leido TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_mensajes_visitantes_vendedor (vendedor_id, leido, fecha_envio),
    KEY idx_mensajes_visitantes_producto (producto_id),
    CONSTRAINT fk_mensajes_visitantes_producto FOREIGN KEY (producto_id)
        REFERENCES contenido(id) ON DELETE CASCADE,
    CONSTRAINT fk_mensajes_visitantes_vendedor FOREIGN KEY (vendedor_id)
        REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
