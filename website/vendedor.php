<?php
session_start();
require_once "conexion.php";
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function inicialUsuario($usuario) {
    $usuario = (string)$usuario;
    if ($usuario === "") return "?";
    $inicial = function_exists("mb_substr") ? mb_substr($usuario, 0, 1, "UTF-8") : substr($usuario, 0, 1);
    return function_exists("mb_strtoupper") ? mb_strtoupper($inicial, "UTF-8") : strtoupper($inicial);
}
$vendedorId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if (!$vendedorId) { http_response_code(404); }
$vendedor = null;
$productos = [];
if ($vendedorId) {
    $q = $conexion->prepare("SELECT id, usuario, nombre_completo, telefono, foto_perfil FROM usuarios WHERE id=? LIMIT 1");
    $q->execute([$vendedorId]);
    $vendedor = $q->fetch(PDO::FETCH_ASSOC);
    if ($vendedor) {
        $q = $conexion->prepare(
            "SELECT c.id,c.titulo,c.precio,
                    (SELECT ci.imagen FROM contenido_imagenes ci WHERE ci.contenido_id=c.id ORDER BY ci.id LIMIT 1) AS portada
             FROM contenido c WHERE c.usuario_id=? ORDER BY c.fecha_actualizacion DESC,c.id DESC"
        );
        $q->execute([$vendedorId]);
        $productos = $q->fetchAll(PDO::FETCH_ASSOC);
    } else { http_response_code(404); }
}
$autenticado = isset($_SESSION["usuario_id"]);
$mensajesNoLeidos = 0;
if ($autenticado) {
    try {
        $q = $conexion->prepare("SELECT COUNT(*) FROM mensajes WHERE destinatario_id=? AND leido=0");
        $q->execute([(int)$_SESSION["usuario_id"]]);
        $mensajesNoLeidos = (int)$q->fetchColumn();
    } catch (Throwable $e) { error_log("No se pudo consultar el contador de mensajes: ".$e->getMessage()); }
}
?>
<!DOCTYPE html>
<html lang="es"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $vendedor ? "Vendedor: ".h($vendedor["usuario"]) : "Vendedor no encontrado" ?> - Galantis Shop</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head><body class="catalogo-body">
<header class="header"><div class="header-principal">
<h2><a class="marca" href="index.php"><span class="marca-texto"><span>Galantis Shop</span></span></a></h2>
<nav class="header-usuario">
<?php if($autenticado): ?>
<a class="boton boton-cabecera boton-cabecera-secundario" href="mi_cuenta.php">Mi cuenta</a>
<a class="boton boton-cabecera boton-cabecera-secundario boton-mensajes" href="mensajes.php">Mensajes<?php if($mensajesNoLeidos>0): ?><span class="contador-notificaciones"><?=$mensajesNoLeidos>99?"99+":$mensajesNoLeidos?></span><?php endif; ?></a>
<a class="logout" href="cerrar_sesion.php">Cerrar sesión</a>
<?php else: ?>
<a class="boton boton-cabecera boton-cabecera-secundario" href="login.php">Iniciar sesión</a>
<a class="boton boton-cabecera" href="registro.php">Registrarse</a>
<?php endif; ?>
</nav></div>
<span class="etiqueta">Comunidad Galantis</span>
<h1 class="catalogo-titulo">Información del vendedor</h1>
<p class="catalogo-descripcion">Conoce al vendedor y explora sus productos publicados.</p>
</header>
<main class="pagina">
<?php if(!$vendedor): ?>
<section class="estado-vacio"><h2>Vendedor no encontrado</h2><p>La información de este vendedor no está disponible.</p><a class="boton" href="index.php">Volver al catálogo</a></section>
<?php else: ?>
<nav class="migas"><a href="index.php">Todos los productos</a><span>/</span>Información del vendedor</nav>
<section class="panel-formulario vendedor-panel">
<?php if(!empty($vendedor["foto_perfil"])): ?>
<img class="vendedor-foto" src="uploads/perfiles/<?=rawurlencode(basename($vendedor["foto_perfil"]))?>" alt="Foto de <?=h($vendedor["usuario"])?>">
<?php else: ?><div class="vendedor-foto vendedor-foto-vacia"><?=h(inicialUsuario($vendedor["usuario"]))?></div><?php endif; ?>
<div class="vendedor-datos">
<span class="etiqueta">Perfil del vendedor</span>
<h1><?=h($vendedor["nombre_completo"] ?: $vendedor["usuario"])?></h1>
<p>@<?=h($vendedor["usuario"])?></p>
<?php if(!empty($vendedor["telefono"])): ?><a class="vendedor-telefono" href="tel:<?=h(preg_replace('/[^0-9+]/','',$vendedor["telefono"]))?>">Teléfono: <?=h($vendedor["telefono"])?></a><?php endif; ?>
<?php if($autenticado && (int)$_SESSION["usuario_id"] !== (int)$vendedor["id"]): ?>
<p><a class="boton" href="mensajes.php?para=<?=urlencode($vendedor["usuario"])?>">Enviar mensaje</a></p>
<?php endif; ?>
</div>
</section>
<h2 class="vendedor-productos-titulo">Productos de este vendedor</h2>
<?php if(!$productos): ?><section class="estado-vacio"><p>Este vendedor todavía no tiene productos publicados.</p></section>
<?php else: ?><div class="rejilla-contenidos"><?php foreach($productos as $item): ?>
<div class="contenedor-tarjeta"><a class="tarjeta-contenido" href="index.php?id=<?=(int)$item["id"]?>">
<?php if($item["portada"]): ?><img class="portada-tarjeta" src="uploads/<?=rawurlencode(basename($item["portada"]))?>" alt="<?=h($item["titulo"])?>">
<?php else: ?><div class="portada-sin-imagen">Sin imagen</div><?php endif; ?>
<div class="tarjeta-cuerpo tarjeta-producto"><h2><?=h($item["titulo"])?></h2><strong class="precio-producto"><?=number_format((float)$item["precio"],2,",",".")?></strong></div>
</a></div>
<?php endforeach; ?></div><?php endif; ?>
<?php endif; ?>
</main>
<footer class="site-footer"><span>&copy; <?=date("Y")?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer>
</body></html>