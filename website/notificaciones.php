<?php
session_start();
require_once "conexion.php";
if (!isset($_SESSION["usuario_id"])) { header("Location: login.php"); exit; }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
$yo = (int)$_SESSION["usuario_id"];
if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
$csrf = $_SESSION["csrf_token"];
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($csrf, $_POST["csrf_token"] ?? "")) { http_response_code(403); exit("Formulario caducado."); }
    $id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);
    if ($id) {
        $st = $conexion->prepare("UPDATE mensajes_visitantes SET leido=1 WHERE id=? AND vendedor_id=?");
        $st->execute([$id, $yo]);
    }
    header("Location: notificaciones.php"); exit;
}
try {
    $st = $conexion->prepare("SELECT mv.*, c.titulo FROM mensajes_visitantes mv JOIN contenido c ON c.id=mv.producto_id WHERE mv.vendedor_id=? ORDER BY mv.fecha_envio DESC");
    $st->execute([$yo]); $mensajes = $st->fetchAll(PDO::FETCH_ASSOC);
    $st = $conexion->prepare("SELECT i.id,i.fecha,u.usuario,c.titulo,c.id AS producto_id FROM intereses i JOIN usuarios u ON u.id=i.usuario_id JOIN contenido c ON c.id=i.producto_id WHERE i.vendedor_id=? ORDER BY i.fecha DESC");
    $st->execute([$yo]); $intereses = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log("Error al cargar notificaciones: ".$e->getMessage());
    $error = "No se pudieron cargar las notificaciones. Comprueba que hayas ejecutado la migración SQL.";
    $mensajes = []; $intereses = [];
}
$noLeidos = count(array_filter($mensajes, fn($m) => !(int)$m["leido"]));
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Notificaciones - Galantis Shop</title><link rel="stylesheet" href="styles/estilos.css?v=<?=filemtime(__DIR__."/styles/estilos.css")?>"></head>
<body class="catalogo-body"><header class="header"><div class="header-principal"><h2><a class="marca" href="index.php"><span class="marca-texto"><span>Galantis Shop</span></span></a></h2><nav class="header-usuario"><a class="boton boton-cabecera boton-cabecera-secundario" href="mi_cuenta.php">Mi cuenta</a><a class="boton boton-cabecera boton-cabecera-secundario" href="notificaciones.php">Notificaciones</a><a class="boton boton-cabecera boton-cabecera-secundario" href="mensajes.php">Mensajes</a><a class="logout" href="cerrar_sesion.php">Cerrar sesión</a></nav></div><span class="etiqueta">Tu actividad</span><h1 class="catalogo-titulo">Notificaciones</h1><p class="catalogo-descripcion">Personas interesadas en tus productos y consultas de visitantes.</p></header>
<main class="pagina">
<nav class="migas"><a href="index.php">Catálogo</a><span>/</span>Notificaciones</nav>
<?php if($error): ?><p class="aviso-error"><?=h($error)?></p><?php else: ?>
<section class="panel-interaccion"><h2>Mensajes de visitantes</h2><p><?=$noLeidos?> mensaje(s) sin leer.</p>
<?php if(!$mensajes): ?><p class="comentarios-vacios">Todavía no has recibido mensajes de visitantes.</p><?php else: ?>
<div class="lista-notificaciones"><?php foreach($mensajes as $m): ?><article class="notificacion-item">
<div class="notificacion-meta"><strong><?=h($m["contacto"] ? $m["nombre"] : "Anónimo")?></strong><time><?=h($m["fecha_envio"])?></time><?php if(!(int)$m["leido"]): ?><span class="estado-interes">Nuevo</span><?php endif; ?></div>
<p><b>Producto:</b> <a href="index.php?id=<?=(int)$m["producto_id"]?>"><?=h($m["titulo"])?></a></p><p><?=nl2br(h($m["mensaje"]))?></p>
<?php if($m["contacto"]): ?><p><b>Contacto para responder:</b> <?php if(filter_var($m["contacto"],FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?=h($m["contacto"])?>"><?=h($m["contacto"])?></a><?php else: ?><a href="tel:<?=h(preg_replace('/[^0-9+]/','',$m["contacto"]))?>"><?=h($m["contacto"])?></a><?php endif; ?></p><?php else: ?><p class="texto-anonimo">Este visitante no dejó datos de contacto. El mensaje es anónimo y no admite respuesta directa.</p><?php endif; ?>
<?php if(!(int)$m["leido"]): ?><form method="post"><input type="hidden" name="csrf_token" value="<?=h($csrf)?>"><input type="hidden" name="id" value="<?=(int)$m["id"]?>"><button class="boton boton-secundario" type="submit">Marcar como leído</button></form><?php endif; ?>
</article><?php endforeach; ?></div><?php endif; ?></section>
<section class="panel-interaccion"><h2>Usuarios interesados</h2><p>Personas registradas que han indicado interés en tus productos.</p>
<?php if(!$intereses): ?><p class="comentarios-vacios">Todavía no hay usuarios interesados.</p><?php else: ?><div class="lista-notificaciones"><?php foreach($intereses as $i): ?><article class="notificacion-item"><div class="notificacion-meta"><strong><?=h($i["usuario"])?></strong><time><?=h($i["fecha"])?></time></div><p>Está interesado en <a href="index.php?id=<?=(int)$i["producto_id"]?>"><?=h($i["titulo"])?></a>.</p></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
</main><footer class="site-footer"><span>&copy; <?=date("Y")?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer></body></html>
