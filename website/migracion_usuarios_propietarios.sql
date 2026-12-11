-- Migración de usuarios, perfiles y propiedad de contenidos.
-- Ejecutar una sola vez desde phpMyAdmin sobre la base de datos del sitio.

-- 1. La tabla de contenidos debe tener título.
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contenido' AND COLUMN_NAME = 'titulo');
SET @sql = IF(@existe = 0,
              'ALTER TABLE contenido ADD COLUMN titulo VARCHAR(255) NOT NULL DEFAULT '''' AFTER id',
              'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. Tabla de imágenes múltiples (si ya existe, se conserva).
CREATE TABLE IF NOT EXISTS contenido_imagenes (
    id INT NOT NULL AUTO_INCREMENT,
    contenido_id INT NOT NULL,
    imagen VARCHAR(255) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_contenido_imagenes_contenido (contenido_id),
    CONSTRAINT fk_contenido_imagenes_contenido
      FOREIGN KEY (contenido_id) REFERENCES contenido(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Si aún existe la columna imagen del esquema antiguo, copiar sus archivos
-- a la tabla de galería sin duplicar registros.
SET @existe = (SELECT COUNT(*) FROM information_schema.COLUMNS
               WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contenido' AND COLUMN_NAME = 'imagen');
SET @sql = IF(@existe > 0,
  'INSERT INTO contenido_imagenes (contenido_id, imagen)
   SELECT c.id, c.imagen FROM contenido c
   WHERE c.imagen IS NOT NULL AND c.imagen <> ''''
   AND NOT EXISTS (SELECT 1 FROM contenido_imagenes ci
                   WHERE ci.contenido_id = c.id AND ci.imagen = c.imagen)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- La columna antigua deja de ser obligatoria porque las imágenes se guardan
-- en contenido_imagenes.
SET @sql = IF(@existe > 0, 'ALTER TABLE contenido MODIFY imagen VARCHAR(255) NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Asignar un título legible a registros procedentes del esquema antiguo.
UPDATE contenido SET titulo = CONCAT('Contenido #', id) WHERE titulo = '' OR titulo IS NULL;

-- 4. Datos adicionales del perfil. Son NULL para las cuentas antiguas.
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='telefono');
SET @sql = IF(@col=0, 'ALTER TABLE usuarios ADD telefono VARCHAR(30) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='nombre_completo');
SET @sql = IF(@col=0, 'ALTER TABLE usuarios ADD nombre_completo VARCHAR(150) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='foto_perfil');
SET @sql = IF(@col=0, 'ALTER TABLE usuarios ADD foto_perfil VARCHAR(255) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='correo');
SET @sql = IF(@col=0, 'ALTER TABLE usuarios ADD correo VARCHAR(190) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='direccion');
SET @sql = IF(@col=0, 'ALTER TABLE usuarios ADD direccion VARCHAR(255) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Sustituir el rol invitado por miembro y eliminar la cuenta invitado.
ALTER TABLE usuarios MODIFY rol ENUM('admin','miembro') NOT NULL DEFAULT 'miembro';
DELETE FROM usuarios WHERE usuario = 'invitado';

-- 6. Añadir propietario a cada contenido. Los contenidos existentes quedan
-- asignados al administrador para que no pierdan su responsable.
SET @col = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='contenido' AND COLUMN_NAME='usuario_id');
SET @sql = IF(@col=0, 'ALTER TABLE contenido ADD usuario_id INT NULL AFTER id, ADD KEY idx_contenido_usuario (usuario_id)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

UPDATE contenido
SET usuario_id = (SELECT id FROM usuarios WHERE rol='admin' ORDER BY id LIMIT 1)
WHERE usuario_id IS NULL;

-- No se elimina ni modifica la cuenta administradora existente.
