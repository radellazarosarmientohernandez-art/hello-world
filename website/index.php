<?php
session_start();
require_once "conexion.php";

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

$autenticado = isset($_SESSION["usuario_id"], $_SESSION["usuario"]);
$esAdmin = $autenticado && (($_SESSION["rol"] ?? "") === "admin");
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

$contenido = null;
$imagenes = [];
if ($id !== null && $id !== false) {
    $consulta = $conexion->prepare(
        "SELECT c.id, c.titulo, c.descripcion, c.fecha_actualizacion, u.usuario AS autor
         FROM contenido c LEFT JOIN usuarios u ON u.id = c.usuario_id
         WHERE c.id = ? LIMIT 1"
    );
    $consulta->execute([$id]);
    $contenido = $consulta->fetch(PDO::FETCH_ASSOC);
    if ($contenido) {
        $consultaImagenes = $conexion->prepare(
            "SELECT imagen FROM contenido_imagenes WHERE contenido_id = ? ORDER BY id ASC"
        );
        $consultaImagenes->execute([$id]);
        $imagenes = $consultaImagenes->fetchAll(PDO::FETCH_COLUMN);
    } else {
        http_response_code(404);
    }
} else {
    $consulta = $conexion->query(
        "SELECT c.id, c.titulo, c.descripcion, c.fecha_actualizacion,
                u.usuario AS autor,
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
<title><?= $contenido ? h($contenido["titulo"]) : "Catálogo de contenidos" ?> - Mi sitio web</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body style="background-image: url('uploads/fondo.jpg'); background-position: center center; background-repeat: no-repeat; background-size: cover; background-attachment: fixed;">
<header class="header">
    <div class="header-principal">
        <h2><a class="marca" href="index.php">Mi sitio web</a></h2>
        <nav class="header-usuario" aria-label="Navegación de usuario">
            <?php if ($autenticado): ?>
                <span>Hola, <?= h($_SESSION["usuario"]) ?></span>
                <span class="rol-usuario"><?= $esAdmin ? "Administrador" : "Miembro" ?></span>
                <a class="boton boton-cabecera" href="mi_cuenta.php">Mi cuenta</a>
                <a href="cerrar_sesion.php" class="logout">Cerrar sesión</a>
            <?php else: ?>
                <a class="boton boton-cabecera boton-cabecera-secundario" href="login.php">Iniciar sesión</a>
                <a class="boton boton-cabecera" href="registro.php">Registrarse</a>
            <?php endif; ?>
        </nav>
    </div>
    <?php if (!$contenido): ?>
        <span class="etiqueta">Biblioteca</span>
        <h1 class="catalogo-titulo">Explorar contenidos</h1>
        <p class="catalogo-descripcion">Consulta los contenidos publicados y sus galerías de imágenes.</p>
    <?php endif; ?>
</header>

<main class="pagina">
    <?php if ($contenido): ?>
        <nav class="migas"><a href="index.php">Todos los contenidos</a><span>/</span><?= h($contenido["titulo"]) ?></nav>
        <article class="detalle-contenido">
            <div class="detalle-cabecera">
                <div>
                    <span class="etiqueta">Contenido #<?= (int)$contenido["id"] ?></span>
                    <h1><?= h($contenido["titulo"]) ?></h1>
                    <?php if (!empty($contenido["autor"])): ?><p class="autor-contenido">Publicado por <?= h($contenido["autor"]) ?></p><?php endif; ?>
                </div>
                <div class="acciones-contenido">
                    <?php if ($autenticado): ?><a class="boton" href="mi_cuenta.php">Gestionar contenidos</a><?php endif; ?>
                    <a class="boton boton-secundario" href="index.php">Volver al catálogo</a>
                </div>
            </div>
            <?php if ($imagenes): ?>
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
    <?php elseif ($id !== null && $id !== false): ?>
        <section class="estado-vacio">
            <h1>Contenido no encontrado</h1>
            <p>El contenido solicitado no existe o ya no está disponible.</p>
            <a class="boton" href="index.php">Volver al catálogo</a>
        </section>
    <?php elseif (empty($contenidos)): ?>
        <section class="estado-vacio">
            <h2>Aún no hay contenidos publicados</h2>
            <p>Cuando se publique contenido, aparecerá aquí.</p>
            <?php if ($autenticado): ?><a class="boton" href="mi_cuenta.php?crear=1">Publicar el primer contenido</a><?php else: ?><a class="boton" href="registro.php">Regístrate para publicar</a><?php endif; ?>
        </section>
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
                            <span class="tarjeta-pie">
                                <?= (int)$item["total_imagenes"] ?> <?= (int)$item["total_imagenes"] === 1 ? "imagen" : "imágenes" ?>
                                <span>Ver contenido →</span>
                            </span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>