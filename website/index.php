<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Conserva una copia independiente de la primera imagen que tiene el contenido 1.
$fondoPaginaUrl = null;
try {
    $copiasFondo = glob(__DIR__ . "/uploads/fondo-pagina.*");
    if ($copiasFondo) {
        // Si ya existe, no se reemplaza aunque cambien las imágenes del contenido 1.
        $fondoPaginaUrl = "uploads/" . basename($copiasFondo[0]);
    } else {
        $consultaFondo = $conexion->query(
            "SELECT imagen FROM contenido_imagenes
             WHERE contenido_id = 1
             ORDER BY id ASC LIMIT 1"
        );
        $imagenOriginal = $consultaFondo->fetchColumn();

        if ($imagenOriginal) {
            $rutaOriginal = __DIR__ . "/uploads/" . basename($imagenOriginal);
            if (is_file($rutaOriginal)) {
                $finfoFondo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeFondo = finfo_file($finfoFondo, $rutaOriginal);
                finfo_close($finfoFondo);

                $extensionesFondo = [
                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/gif" => "gif",
                    "image/webp" => "webp"
                ];

                if (isset($extensionesFondo[$mimeFondo])) {
                    $nombreFondo = "fondo-pagina." . $extensionesFondo[$mimeFondo];
                    $rutaCopia = __DIR__ . "/uploads/" . $nombreFondo;

                    if (copy($rutaOriginal, $rutaCopia)) {
                        $fondoPaginaUrl = "uploads/" . $nombreFondo;
                    }
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log($e->getMessage());
}

function h($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

function validarImagenesSubidas($campo, &$error) {
    $resultado = [];
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo]['name'])) {
        return $resultado;
    }

    $permitidos = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/gif"  => "gif",
        "image/webp" => "webp"
    ];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $total = count($_FILES[$campo]['name']);

    for ($i = 0; $i < $total; $i++) {
        $codigo = $_FILES[$campo]['error'][$i];
        if ($codigo === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($codigo !== UPLOAD_ERR_OK) {
            $error = "No se pudo recibir una de las imágenes.";
            break;
        }

        $temporal = $_FILES[$campo]['tmp_name'][$i];
        $tamano = (int)$_FILES[$campo]['size'][$i];
        $mime = finfo_file($finfo, $temporal);

        if ($tamano <= 0 || $tamano > 8 * 1024 * 1024 || !isset($permitidos[$mime])) {
            $error = "Cada imagen debe ser JPG, PNG, GIF o WEBP y no superar los 8 MB.";
            break;
        }

        $resultado[] = [
            "temporal" => $temporal,
            "nombre" => bin2hex(random_bytes(16)) . "." . $permitidos[$mime]
        ];
    }

    finfo_close($finfo);
    return $resultado;
}

function guardarImagenes($archivos) {
    $guardados = [];
    foreach ($archivos as $archivo) {
        $destino = __DIR__ . "/uploads/" . $archivo["nombre"];
        if (!move_uploaded_file($archivo["temporal"], $destino)) {
            throw new RuntimeException("No se pudo guardar una imagen. Comprueba los permisos de uploads.");
        }
        $guardados[] = $archivo["nombre"];
    }
    return $guardados;
}

function eliminarArchivosSinReferencia(PDO $conexion, $nombres) {
    $comprobar = $conexion->prepare("SELECT COUNT(*) FROM contenido_imagenes WHERE imagen = ?");
    foreach (array_unique($nombres) as $nombre) {
        $comprobar->execute([$nombre]);
        if ((int)$comprobar->fetchColumn() === 0) {
            $ruta = __DIR__ . "/uploads/" . basename($nombre);
            if (is_file($ruta)) {
                unlink($ruta);
            }
        }
    }
}

$esAdmin = (($_SESSION['rol'] ?? '') === 'admin');
$error = "";
$mensaje = "";

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!$esAdmin) {
        http_response_code(403);
        exit("No tienes permiso para realizar esta acción.");
    }

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit("La sesión del formulario ha caducado. Recarga la página e inténtalo de nuevo.");
    }

    // Eliminar un contenido completo.
    if (isset($_POST["eliminar_contenido"])) {
        $contenidoId = filter_var($_POST["contenido_id"] ?? null, FILTER_VALIDATE_INT);
        if (!$contenidoId) {
            $error = "El contenido seleccionado no es válido.";
        } else {
            $consulta = $conexion->prepare("SELECT imagen FROM contenido_imagenes WHERE contenido_id = ?");
            $consulta->execute([$contenidoId]);
            $imagenesEliminar = $consulta->fetchAll(PDO::FETCH_COLUMN);

            $borrar = $conexion->prepare("DELETE FROM contenido WHERE id = ?");
            $borrar->execute([$contenidoId]);

            eliminarArchivosSinReferencia($conexion, $imagenesEliminar);
            header("Location: index.php?eliminado=1");
            exit;
        }
    }

    // Crear o actualizar contenido.
    if (isset($_POST["crear_contenido"]) || isset($_POST["actualizar_contenido"])) {
        $esEdicion = isset($_POST["actualizar_contenido"]);
        $contenidoId = $esEdicion ? filter_var($_POST["contenido_id"] ?? null, FILTER_VALIDATE_INT) : null;
        $titulo = trim($_POST["titulo"] ?? "");
        $descripcion = trim($_POST["descripcion"] ?? "");
        $archivosValidos = [];
        $nombresGuardados = [];

        if ($esEdicion && !$contenidoId) {
            $error = "El contenido seleccionado no es válido.";
        } elseif ($titulo === "" || mb_strlen($titulo) > 255) {
            $error = "Escribe un título de hasta 255 caracteres.";
        } elseif ($descripcion === "") {
            $error = "Escribe la descripción del contenido.";
        } else {
            $archivosValidos = validarImagenesSubidas("imagenes", $error);
        }

        $actuales = [];
        $quitarIds = array_values(array_unique(array_filter(array_map('intval', $_POST['quitar_imagenes'] ?? []))));

        if ($error === "" && $esEdicion) {
            $consulta = $conexion->prepare("SELECT id, imagen FROM contenido_imagenes WHERE contenido_id = ?");
            $consulta->execute([$contenidoId]);
            $actuales = $consulta->fetchAll(PDO::FETCH_ASSOC);
            if (!$actuales) {
                // Un contenido sin imágenes también se puede editar.
                $existe = $conexion->prepare("SELECT id FROM contenido WHERE id = ?");
                $existe->execute([$contenidoId]);
                if (!$existe->fetchColumn()) {
                    $error = "El contenido que intentas editar no existe.";
                }
            }
        }

        $idsValidos = array_map('intval', array_column($actuales, 'id'));
        foreach ($quitarIds as $quitarId) {
            if (!in_array($quitarId, $idsValidos, true)) {
                $error = "La selección de imágenes no es válida.";
                break;
            }
        }

        $restantes = count($actuales) - count($quitarIds);
        if ($error === "" && count($archivosValidos) > 15) {
            $error = "Puedes seleccionar como máximo 15 imágenes nuevas.";
        }
        if ($error === "" && ($restantes + count($archivosValidos) > 15)) {
            $error = "Un contenido puede tener como máximo 15 imágenes.";
        }
        if ($error === "" && !$esEdicion && count($archivosValidos) < 1) {
            $error = "Selecciona al menos una imagen.";
        }

        if ($error === "") {
            try {
                $nombresGuardados = guardarImagenes($archivosValidos);
                $conexion->beginTransaction();

                if ($esEdicion) {
                    $actualizar = $conexion->prepare(
                        "UPDATE contenido SET titulo = ?, descripcion = ? WHERE id = ?"
                    );
                    $actualizar->execute([$titulo, $descripcion, $contenidoId]);

                    $imagenesQuitadas = [];
                    if ($quitarIds) {
                        $marcas = implode(',', array_fill(0, count($quitarIds), '?'));
                        $consultaQuitar = $conexion->prepare(
                            "SELECT imagen FROM contenido_imagenes WHERE contenido_id = ? AND id IN ($marcas)"
                        );
                        $consultaQuitar->execute(array_merge([$contenidoId], $quitarIds));
                        $imagenesQuitadas = $consultaQuitar->fetchAll(PDO::FETCH_COLUMN);

                        $borrarImagenes = $conexion->prepare(
                            "DELETE FROM contenido_imagenes WHERE contenido_id = ? AND id IN ($marcas)"
                        );
                        $borrarImagenes->execute(array_merge([$contenidoId], $quitarIds));
                    }
                } else {
                    $insertar = $conexion->prepare(
                        "INSERT INTO contenido (titulo, descripcion) VALUES (?, ?)"
                    );
                    $insertar->execute([$titulo, $descripcion]);
                    $contenidoId = (int)$conexion->lastInsertId();
                    $imagenesQuitadas = [];
                }

                if ($nombresGuardados) {
                    $insertarImagen = $conexion->prepare(
                        "INSERT INTO contenido_imagenes (contenido_id, imagen) VALUES (?, ?)"
                    );
                    foreach ($nombresGuardados as $nombre) {
                        $insertarImagen->execute([$contenidoId, $nombre]);
                    }
                }

                $conexion->commit();
                if ($imagenesQuitadas) {
                    eliminarArchivosSinReferencia($conexion, $imagenesQuitadas);
                }

                header("Location: index.php?id=" . $contenidoId . ($esEdicion ? "&actualizado=1" : ""));
                exit;
            } catch (Throwable $e) {
                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }
                foreach ($nombresGuardados as $nombre) {
                    $ruta = __DIR__ . "/uploads/" . $nombre;
                    if (is_file($ruta)) {
                        unlink($ruta);
                    }
                }
                error_log($e->getMessage());
                $error = "No se pudo guardar el contenido. Comprueba los permisos de la carpeta uploads e inténtalo de nuevo.";
            }
        }
    }
}

if (isset($_GET["eliminado"])) {
    $mensaje = "El contenido se eliminó correctamente.";
} elseif (isset($_GET["actualizado"])) {
    $mensaje = "Los cambios se guardaron correctamente.";
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$idEditar = filter_input(INPUT_GET, "editar", FILTER_VALIDATE_INT);
$mostrarFormulario = $esAdmin && isset($_GET["crear"]);
$modoEdicion = $esAdmin && $idEditar !== null && $idEditar !== false;

if ($modoEdicion) {
    $consulta = $conexion->prepare(
        "SELECT id, titulo, descripcion, fecha_actualizacion FROM contenido WHERE id = ? LIMIT 1"
    );
    $consulta->execute([$idEditar]);
    $contenidoEditar = $consulta->fetch(PDO::FETCH_ASSOC);
    if ($contenidoEditar) {
        $consultaImagenes = $conexion->prepare(
            "SELECT id, imagen FROM contenido_imagenes WHERE contenido_id = ? ORDER BY id ASC"
        );
        $consultaImagenes->execute([$idEditar]);
        $imagenesEditar = $consultaImagenes->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $modoEdicion = false;
        $error = "El contenido que intentas editar no existe.";
    }
}

if ($id !== null && $id !== false) {
    $consulta = $conexion->prepare(
        "SELECT id, titulo, descripcion, fecha_actualizacion FROM contenido WHERE id = ? LIMIT 1"
    );
    $consulta->execute([$id]);
    $contenido = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$contenido) {
        http_response_code(404);
    } else {
        $consultaImagenes = $conexion->prepare(
            "SELECT imagen FROM contenido_imagenes WHERE contenido_id = ? ORDER BY id ASC"
        );
        $consultaImagenes->execute([$id]);
        $imagenes = $consultaImagenes->fetchAll(PDO::FETCH_COLUMN);
    }
} elseif (!$mostrarFormulario && !$modoEdicion) {
    $consulta = $conexion->query(
        "SELECT c.id, c.titulo, c.descripcion, c.fecha_actualizacion,
                (SELECT ci.imagen FROM contenido_imagenes ci
                 WHERE ci.contenido_id = c.id ORDER BY ci.id ASC LIMIT 1) AS portada,
                (SELECT COUNT(*) FROM contenido_imagenes ci
                 WHERE ci.contenido_id = c.id) AS total_imagenes
         FROM contenido c ORDER BY c.id DESC"
    );
    $contenidos = $consulta->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= isset($contenido) ? h($contenido["titulo"]) : "Catálogo de contenidos" ?> - Mi sitio web</title>
<link rel="stylesheet" href="styles/estilos.css">
</head>
<body<?= $fondoPaginaUrl ? ' style="--imagen-fondo: url(\'' . h($fondoPaginaUrl) . '\')"' : '' ?>>
<header class="header">
    <h2><a class="marca" href="index.php">Mi sitio web</a></h2>
    <div class="header-usuario">
        Hola, <?= h($_SESSION["usuario"]) ?>
        <span class="rol-usuario"><?= $esAdmin ? "Administrador" : "Invitado" ?></span>
        <a href="cerrar_sesion.php" class="logout">Cerrar sesión</a>
    </div>
</header>

<main class="pagina">
    <?php if ($error !== ""): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($mensaje !== ""): ?><div class="mensaje-exito"><?= h($mensaje) ?></div><?php endif; ?>

    <?php if (isset($contenido) && $contenido): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span><?= h($contenido["titulo"]) ?></nav>
        <article class="detalle-contenido">
            <div class="detalle-cabecera">
                <div>
                    <span class="etiqueta">Contenido #<?= (int)$contenido["id"] ?></span>
                    <h1><?= h($contenido["titulo"]) ?></h1>
                </div>
                <div class="acciones-contenido">
                    <?php if ($esAdmin): ?>
                        <a class="boton" href="index.php?editar=<?= (int)$contenido["id"] ?>">Editar</a>
                        <form method="POST" onsubmit="return confirm('¿Seguro que deseas eliminar este contenido y todas sus imágenes? Esta acción no se puede deshacer.');">
                            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                            <input type="hidden" name="contenido_id" value="<?= (int)$contenido["id"] ?>">
                            <button class="boton boton-peligro" type="submit" name="eliminar_contenido" value="1">Eliminar</button>
                        </form>
                    <?php endif; ?>
                    <a class="boton boton-secundario" href="index.php">Volver al catálogo</a>
                </div>
            </div>

            <?php if (!empty($imagenes)): ?>
                <div class="galeria">
                    <?php foreach ($imagenes as $imagen): ?>
                        <a class="imagen-galeria" href="uploads/<?= rawurlencode(basename($imagen)) ?>" target="_blank" rel="noopener">
                            <img src="uploads/<?= rawurlencode(basename($imagen)) ?>" alt="<?= h($contenido["titulo"]) ?>">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="sin-imagen">Este contenido todavía no tiene imágenes.</div>
            <?php endif; ?>

            <div class="descripcion-detalle"><?= nl2br(h($contenido["descripcion"])) ?></div>
            <p class="fecha-contenido">Última actualización: <?= h($contenido["fecha_actualizacion"]) ?></p>
        </article>

    <?php elseif ($modoEdicion && $contenidoEditar): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span><a href="index.php?id=<?= (int)$contenidoEditar["id"] ?>"><?= h($contenidoEditar["titulo"]) ?></a><span>/</span>Editar</nav>
        <section class="panel-formulario">
            <div class="seccion-cabecera">
                <div><span class="etiqueta">Administración</span><h1>Editar contenido</h1><p>Modifica el título, la descripción y administra las imágenes.</p></div>
            </div>
            <form method="POST" enctype="multipart/form-data" class="form-contenido">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="contenido_id" value="<?= (int)$contenidoEditar["id"] ?>">
                <input type="hidden" name="actualizar_contenido" value="1">

                <label for="titulo">Título</label>
                <input id="titulo" type="text" name="titulo" maxlength="255" required value="<?= h($_POST["titulo"] ?? $contenidoEditar["titulo"]) ?>">

                <label>Imágenes actuales</label>
                <?php if ($imagenesEditar): ?>
                    <div class="imagenes-edicion">
                        <?php foreach ($imagenesEditar as $imagen): ?>
                            <label class="imagen-edicion" for="quitar-<?= (int)$imagen["id"] ?>">
                                <img src="uploads/<?= rawurlencode(basename($imagen["imagen"])) ?>" alt="">
                                <span><input id="quitar-<?= (int)$imagen["id"] ?>" type="checkbox" name="quitar_imagenes[]" value="<?= (int)$imagen["id"] ?>"> Quitar esta imagen</span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <small>Marca las imágenes que deseas eliminar.</small>
                <?php else: ?>
                    <p class="ayuda-formulario">Este contenido no tiene imágenes actualmente.</p>
                <?php endif; ?>

                <label for="imagenes">Agregar imágenes</label>
                <input id="imagenes" class="input-archivo" type="file" name="imagenes[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
                <small>Se permiten hasta 15 imágenes en total. JPG, PNG, GIF o WEBP de máximo 8 MB cada una.</small>

                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="8" required><?= h($_POST["descripcion"] ?? $contenidoEditar["descripcion"]) ?></textarea>

                <div class="acciones-formulario">
                    <a class="boton boton-secundario" href="index.php?id=<?= (int)$contenidoEditar["id"] ?>">Cancelar</a>
                    <button class="boton" type="submit">Guardar cambios</button>
                </div>
            </form>
        </section>

    <?php elseif ($mostrarFormulario): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span>Crear contenido</nav>
        <section class="panel-formulario">
            <div class="seccion-cabecera">
                <div><span class="etiqueta">Administración</span><h1>Crear nuevo contenido</h1><p>Completa los datos y selecciona una o varias imágenes.</p></div>
            </div>
            <form method="POST" enctype="multipart/form-data" class="form-contenido">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="crear_contenido" value="1">
                <label for="titulo">Título</label>
                <input id="titulo" type="text" name="titulo" maxlength="255" required value="<?= h($_POST["titulo"] ?? "") ?>" placeholder="Título del contenido">
                <label for="imagenes">Imágenes</label>
                <input id="imagenes" class="input-archivo" type="file" name="imagenes[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple required>
                <small>Puedes seleccionar hasta 15 imágenes JPG, PNG, GIF o WEBP de un máximo de 8 MB cada una.</small>
                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="8" required placeholder="Escribe la descripción..."><?= h($_POST["descripcion"] ?? "") ?></textarea>
                <div class="acciones-formulario">
                    <a class="boton boton-secundario" href="index.php">Cancelar</a>
                    <button class="boton" type="submit">Publicar contenido</button>
                </div>
            </form>
        </section>

    <?php elseif ($id !== null && $id !== false): ?>
        <section class="estado-vacio"><h1>Contenido no encontrado</h1><p>El contenido solicitado no existe o ya no está disponible.</p><a class="boton" href="index.php">Volver al catálogo</a></section>

    <?php else: ?>
        <section class="catalogo-cabecera">
            <div><span class="etiqueta">Biblioteca</span><h1>Explorar contenidos</h1><p>Consulta los contenidos publicados y sus galerías de imágenes.</p></div>
            <?php if ($esAdmin): ?><a class="boton" href="index.php?crear=1">+ Crear contenido</a><?php endif; ?>
        </section>

        <?php if (empty($contenidos)): ?>
            <section class="estado-vacio"><h2>Aún no hay contenidos publicados</h2><p>Cuando se publique contenido, aparecerá aquí.</p><?php if ($esAdmin): ?><a class="boton" href="index.php?crear=1">Crear el primer contenido</a><?php endif; ?></section>
        <?php else: ?>
            <div class="rejilla-contenidos">
                <?php foreach ($contenidos as $item): ?>
                    <div class="contenedor-tarjeta">
                        <a class="tarjeta-contenido" href="index.php?id=<?= (int)$item["id"] ?>">
                            <?php if (!empty($item["portada"])): ?>
                                <img class="portada-tarjeta" src="uploads/<?= rawurlencode(basename($item["portada"])) ?>" alt="<?= h($item["titulo"]) ?>">
                            <?php else: ?><div class="portada-sin-imagen">Sin imagen</div><?php endif; ?>
                            <div class="tarjeta-cuerpo">
                                <span class="etiqueta">Contenido #<?= (int)$item["id"] ?></span>
                                <h2><?= h($item["titulo"]) ?></h2>
                                <p><?= h(mb_strimwidth($item["descripcion"], 0, 150, "...", "UTF-8")) ?></p>
                                <span class="tarjeta-pie"><?= (int)$item["total_imagenes"] ?> <?= (int)$item["total_imagenes"] === 1 ? "imagen" : "imágenes" ?> <span>Ver contenido →</span></span>
                            </div>
                        </a>
                        <?php if ($esAdmin): ?>
                            <div class="acciones-tarjeta">
                                <a class="boton boton-secundario" href="index.php?editar=<?= (int)$item["id"] ?>">Editar</a>
                                <form method="POST" onsubmit="return confirm('¿Eliminar este contenido y todas sus imágenes? Esta acción no se puede deshacer.');">
                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                    <input type="hidden" name="contenido_id" value="<?= (int)$item["id"] ?>">
                                    <button class="boton boton-peligro" type="submit" name="eliminar_contenido" value="1">Eliminar</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
