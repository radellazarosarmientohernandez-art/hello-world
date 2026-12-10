<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

function h($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$esAdmin = ($_SESSION['rol'] === 'admin');
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["crear_contenido"])) {
    if (!$esAdmin) {
        http_response_code(403);
        exit("No tienes permiso para realizar esta acción.");
    }

    $titulo = trim($_POST["titulo"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");
    $nombresGuardados = [];
    $archivosValidos = [];

    if ($titulo === "" || mb_strlen($titulo) > 255) {
        $error = "Escribe un título de hasta 255 caracteres.";
    } elseif ($descripcion === "") {
        $error = "Escribe la descripción del contenido.";
    } elseif (!isset($_FILES["imagenes"]) || !is_array($_FILES["imagenes"]["name"])) {
        $error = "Selecciona al menos una imagen.";
    } else {
        $total = count($_FILES["imagenes"]["name"]);

        if ($total < 1 || $total > 15) {
            $error = "Debes seleccionar entre 1 y 15 imágenes.";
        } else {
            $permitidos = [
                "image/jpeg" => "jpg",
                "image/png"  => "png",
                "image/gif"  => "gif",
                "image/webp" => "webp"
            ];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);

            for ($i = 0; $i < $total; $i++) {
                $codigo = $_FILES["imagenes"]["error"][$i];

                if ($codigo !== UPLOAD_ERR_OK) {
                    $error = "No se pudo recibir una de las imágenes. Comprueba su tamaño e inténtalo de nuevo.";
                    break;
                }

                $temporal = $_FILES["imagenes"]["tmp_name"][$i];
                $tamano = (int)$_FILES["imagenes"]["size"][$i];
                $mime = finfo_file($finfo, $temporal);

                if ($tamano <= 0 || $tamano > 8 * 1024 * 1024 || !isset($permitidos[$mime])) {
                    $error = "Cada imagen debe ser JPG, PNG, GIF o WEBP y no superar los 8 MB.";
                    break;
                }

                $nombre = bin2hex(random_bytes(16)) . "." . $permitidos[$mime];
                $archivosValidos[] = [
                    "temporal" => $temporal,
                    "nombre" => $nombre
                ];
            }

            finfo_close($finfo);
        }
    }

    if ($error === "") {
        try {
            foreach ($archivosValidos as $archivo) {
                $destino = __DIR__ . "/uploads/" . $archivo["nombre"];

                if (!move_uploaded_file($archivo["temporal"], $destino)) {
                    throw new RuntimeException("No se pudo guardar una imagen.");
                }

                $nombresGuardados[] = $archivo["nombre"];
            }

            $conexion->beginTransaction();

            $insertar = $conexion->prepare(
                "INSERT INTO contenido (titulo, descripcion) VALUES (?, ?)"
            );
            $insertar->execute([$titulo, $descripcion]);
            $contenidoId = (int)$conexion->lastInsertId();

            $insertarImagen = $conexion->prepare(
                "INSERT INTO contenido_imagenes (contenido_id, imagen) VALUES (?, ?)"
            );

            foreach ($nombresGuardados as $nombre) {
                $insertarImagen->execute([$contenidoId, $nombre]);
            }

            $conexion->commit();

            header("Location: index.php?id=" . $contenidoId);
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

            $error = "No se pudo publicar el contenido. Comprueba que la carpeta uploads tenga permisos de escritura.";
        }
    }
}

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$mostrarFormulario = $esAdmin && isset($_GET["crear"]);

if ($id !== null && $id !== false) {
    $consulta = $conexion->prepare(
        "SELECT id, titulo, descripcion, fecha_actualizacion
         FROM contenido WHERE id = ? LIMIT 1"
    );
    $consulta->execute([$id]);
    $contenido = $consulta->fetch(PDO::FETCH_ASSOC);

    if (!$contenido) {
        http_response_code(404);
    } else {
        $consultaImagenes = $conexion->prepare(
            "SELECT imagen FROM contenido_imagenes
             WHERE contenido_id = ? ORDER BY id ASC"
        );
        $consultaImagenes->execute([$id]);
        $imagenes = $consultaImagenes->fetchAll(PDO::FETCH_COLUMN);
    }
} elseif (!$mostrarFormulario) {
    $consulta = $conexion->query(
        "SELECT c.id, c.titulo, c.descripcion, c.fecha_actualizacion,
                (SELECT ci.imagen FROM contenido_imagenes ci
                 WHERE ci.contenido_id = c.id ORDER BY ci.id ASC LIMIT 1) AS portada,
                (SELECT COUNT(*) FROM contenido_imagenes ci
                 WHERE ci.contenido_id = c.id) AS total_imagenes
         FROM contenido c
         ORDER BY c.id DESC"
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
<body>
<header class="header">
    <h2><a class="marca" href="index.php">Mi sitio web</a></h2>
    <div class="header-usuario">
        Hola, <?= h($_SESSION["usuario"]) ?>
        <span class="rol-usuario"><?= $esAdmin ? "Administrador" : "Invitado" ?></span>
        <a href="cerrar_sesion.php" class="logout">Cerrar sesión</a>
    </div>
</header>

<main class="pagina">
    <?php if ($error !== ""): ?>
        <div class="error"><?= h($error) ?></div>
    <?php endif; ?>

    <?php if (isset($contenido) && $contenido): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span><?= h($contenido["titulo"]) ?></nav>
        <article class="detalle-contenido">
            <div class="detalle-cabecera">
                <div>
                    <span class="etiqueta">Contenido #<?= (int)$contenido["id"] ?></span>
                    <h1><?= h($contenido["titulo"]) ?></h1>
                </div>
                <a class="boton boton-secundario" href="index.php">Volver al catálogo</a>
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

            <div class="descripcion-detalle">
                <?= nl2br(h($contenido["descripcion"])) ?>
            </div>
            <p class="fecha-contenido">Última actualización: <?= h($contenido["fecha_actualizacion"]) ?></p>
        </article>

    <?php elseif ($mostrarFormulario): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span>Crear contenido</nav>
        <section class="panel-formulario">
            <div class="seccion-cabecera">
                <div>
                    <span class="etiqueta">Administración</span>
                    <h1>Crear nuevo contenido</h1>
                    <p>Completa los datos y selecciona una o varias imágenes.</p>
                </div>
            </div>
            <form method="POST" enctype="multipart/form-data" class="form-contenido">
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
        <section class="estado-vacio">
            <h1>Contenido no encontrado</h1>
            <p>El contenido solicitado no existe o ya no está disponible.</p>
            <a class="boton" href="index.php">Volver al catálogo</a>
        </section>

    <?php else: ?>
        <section class="catalogo-cabecera">
            <div>
                <span class="etiqueta">Biblioteca</span>
                <h1>Explorar contenidos</h1>
                <p>Consulta los contenidos publicados y sus galerías de imágenes.</p>
            </div>
            <?php if ($esAdmin): ?>
                <a class="boton" href="index.php?crear=1">+ Crear contenido</a>
            <?php endif; ?>
        </section>

        <?php if (empty($contenidos)): ?>
            <section class="estado-vacio">
                <h2>Aún no hay contenidos publicados</h2>
                <p>Cuando se publique contenido, aparecerá aquí.</p>
                <?php if ($esAdmin): ?>
                    <a class="boton" href="index.php?crear=1">Crear el primer contenido</a>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <div class="rejilla-contenidos">
                <?php foreach ($contenidos as $item): ?>
                    <a class="tarjeta-contenido" href="index.php?id=<?= (int)$item["id"] ?>">
                        <?php if (!empty($item["portada"])): ?>
                            <img class="portada-tarjeta" src="uploads/<?= rawurlencode(basename($item["portada"])) ?>" alt="<?= h($item["titulo"]) ?>">
                        <?php else: ?>
                            <div class="portada-sin-imagen">Sin imagen</div>
                        <?php endif; ?>
                        <div class="tarjeta-cuerpo">
                            <span class="etiqueta">Contenido #<?= (int)$item["id"] ?></span>
                            <h2><?= h($item["titulo"]) ?></h2>
                            <p><?= h(mb_strimwidth($item["descripcion"], 0, 150, "...", "UTF-8")) ?></p>
                            <span class="tarjeta-pie"><?= (int)$item["total_imagenes"] ?> <?= (int)$item["total_imagenes"] === 1 ? "imagen" : "imágenes" ?> <span>Ver contenido →</span></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
