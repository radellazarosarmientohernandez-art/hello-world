-- Migración para contenidos con título y múltiples imágenes.
-- Ejecutar una sola vez sobre la base de datos del sitio.

ALTER TABLE contenido
    ADD COLUMN titulo VARCHAR(255) NOT NULL DEFAULT 'Contenido sin título' AFTER id;

UPDATE contenido
SET titulo = CONCAT('Contenido ', id)
WHERE titulo = 'Contenido sin título';

CREATE TABLE IF NOT EXISTS contenido_imagenes (
    id INT(11) NOT NULL AUTO_INCREMENT,
    contenido_id INT(11) NOT NULL,
    imagen VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_contenido_imagenes_contenido (contenido_id),
    CONSTRAINT fk_contenido_imagenes_contenido
        FOREIGN KEY (contenido_id) REFERENCES contenido (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- La columna antigua deja de ser obligatoria porque las imágenes ahora se guardan aparte.
ALTER TABLE contenido MODIFY COLUMN imagen VARCHAR(255) NULL;

-- Traslada la imagen que ya tiene cada contenido a la nueva tabla.
INSERT INTO contenido_imagenes (contenido_id, imagen)
SELECT c.id, c.imagen
FROM contenido c
WHERE c.imagen IS NOT NULL
  AND c.imagen <> ''
  AND NOT EXISTS (
      SELECT 1
      FROM contenido_imagenes ci
      WHERE ci.contenido_id = c.id
        AND ci.imagen = c.imagen
  );
