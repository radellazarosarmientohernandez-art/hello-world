<?php
// Sincronización del sitio: activar un nuevo despliegue sin cambiar su funcionamiento.
session_start();
require_once "conexion.php";
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function inicialUsuario($usuario) {
    $usuario = (string)$usuario;
    if ($usuario === "") return "?";
    $inicial = function_exists("mb_substr") ? mb_substr($usuario, 0, 1, "UTF-8") : substr($usuario, 0, 1);
    return function_exists("mb_strtoupper") ? mb_strtoupper($inicial, "UTF-8") : strtoupper($inicial);
}
$autenticado = isset($_SESSION["usuario_id"], $_SESSION["usuario"]);
$esAdmin = $autenticado && (($_SESSION["rol"] ?? "") === "admin");
$mensajesNoLeidos = 0;
$notificacionesNoLeidas = 0;
$actividadesNoLeidas = 0;
if ($autenticado) {
    try {
        $qNoLeidos = $conexion->prepare("SELECT COUNT(*) FROM mensajes WHERE destinatario_id = ? AND leido = 0");
        $qNoLeidos->execute([(int)$_SESSION["usuario_id"]]);
        $mensajesNoLeidos = (int)$qNoLeidos->fetchColumn();
    } catch (Throwable $e) {
        // El contador no debe impedir que el catálogo se muestre.
        error_log("No se pudo consultar el contador de mensajes: " . $e->getMessage());
    }
    try {
        $qAvisos = $conexion->prepare("SELECT COUNT(*) FROM mensajes_visitantes WHERE vendedor_id = ? AND leido = 0 AND contacto IS NOT NULL AND TRIM(contacto) <> ''");
        $qAvisos->execute([(int)$_SESSION["usuario_id"]]);
        $notificacionesNoLeidas = (int)$qAvisos->fetchColumn();
    } catch (Throwable $e) {
        // La tabla puede no estar disponible hasta aplicar la migración.
        error_log("No se pudo consultar el contador de notificaciones: " . $e->getMessage());
    }
    $actividadesNoLeidas = $mensajesNoLeidos + $notificacionesNoLeidas;
}
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
$producto = null; $imagenes = []; $productos = []; $errorCatalogo = false;
$q = trim($_GET["q"] ?? "");
$vendedor = trim($_GET["vendedor"] ?? "");
$desde = trim($_GET["desde"] ?? "");
$hasta = trim($_GET["hasta"] ?? "");
$precioMin = trim($_GET["precio_min"] ?? "");
$precioMax = trim($_GET["precio_max"] ?? "");
$orden = $_GET["orden"] ?? "recientes";
$ordenes = [
 "recientes"=>"c.fecha_actualizacion DESC, c.id DESC",
 "antiguos"=>"c.fecha_actualizacion ASC, c.id ASC",
 "precio_asc"=>"c.precio ASC, c.id DESC",
 "precio_desc"=>"c.precio DESC, c.id DESC",
 "titulo"=>"c.titulo ASC"
];
if (!isset($ordenes[$orden])) $orden="recientes";
try {
 if ($id) {
  $sql="SELECT c.id,c.usuario_id,c.titulo,c.descripcion,c.precio,c.fecha_actualizacion,u.usuario AS autor
        FROM contenido c LEFT JOIN usuarios u ON u.id=c.usuario_id WHERE c.id=? LIMIT 1";
  $st=$conexion->prepare($sql); $st->execute([$id]); $producto=$st->fetch(PDO::FETCH_ASSOC);
  if ($producto) {
   $st=$conexion->prepare("SELECT imagen FROM contenido_imagenes WHERE contenido_id=? ORDER BY id");
   $st->execute([$id]); $imagenes=$st->fetchAll(PDO::FETCH_COLUMN);
  } else http_response_code(404);
 } else {
  $where=[]; $params=[];
  if ($q!=="") { $where[]="(c.titulo LIKE ? OR c.descripcion LIKE ?)"; $term="%".$q."%"; array_push($params,$term,$term); }
  if ($vendedor!=="") { $where[]="u.usuario LIKE ?"; $params[]="%".$vendedor."%"; }
  if ($desde!=="") { $where[]="DATE(c.fecha_actualizacion)>=?"; $params[]=$desde; }
  if ($hasta!=="") { $where[]="DATE(c.fecha_actualizacion)<=?"; $params[]=$hasta; }
  if ($precioMin!=="" && is_numeric($precioMin)) { $where[]="c.precio>=?"; $params[]=(float)$precioMin; }
  if ($precioMax!=="" && is_numeric($precioMax)) { $where[]="c.precio<=?"; $params[]=(float)$precioMax; }
  $sql="SELECT c.id,c.titulo,c.descripcion,c.precio,c.fecha_actualizacion,u.usuario AS autor,
       (SELECT ci.imagen FROM contenido_imagenes ci WHERE ci.contenido_id=c.id ORDER BY ci.id LIMIT 1) AS portada,
       (SELECT COUNT(*) FROM contenido_imagenes ci WHERE ci.contenido_id=c.id) AS total_imagenes
       FROM contenido c LEFT JOIN usuarios u ON u.id=c.usuario_id".
       ($where ? " WHERE ".implode(" AND ",$where) : "")." ORDER BY ".$ordenes[$orden];
  $st=$conexion->prepare($sql); $st->execute($params); $productos=$st->fetchAll(PDO::FETCH_ASSOC);
 }
} catch(Throwable $e) { error_log("Error al cargar productos: ".$e->getMessage()); $errorCatalogo=true; }

if (empty($_SESSION["csrf_token"])) $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
$csrf = $_SESSION["csrf_token"];
$mensajeAccion = "";
$errorAccion = "";
$comentarios = [];
$yaInteresado = false;
$personasInteresadas = [];

if ($producto && $_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($csrf, $_POST["csrf_token"] ?? "")) {
        http_response_code(403);
        exit("Formulario caducado. Recarga la página e inténtalo de nuevo.");
    }
    $accion = $_POST["accion"] ?? "";
    if ($accion === "eliminar_comentario") {
        if (!$esAdmin) {
            http_response_code(403);
            exit("No tienes permiso para eliminar comentarios.");
        }
        $comentarioId = filter_var($_POST["comentario_id"] ?? null, FILTER_VALIDATE_INT);
        if ($comentarioId) {
            $st = $conexion->prepare("DELETE FROM comentarios WHERE id = ? AND producto_id = ?");
            $st->execute([$comentarioId, (int)$producto["id"]]);
        }
        header("Location: index.php?id=".(int)$producto["id"]."#comentarios");
        exit;
    } elseif ($accion === "comentar") {
        $texto = trim((string)($_POST["comentario"] ?? ""));
        $longitud = function_exists("mb_strlen") ? mb_strlen($texto, "UTF-8") : strlen($texto);
        if ($texto === "" || $longitud > 2000) {
            $errorAccion = "Escribe un comentario de hasta 2000 caracteres.";
        } else {
            $uid = $autenticado ? (int)$_SESSION["usuario_id"] : null;
            $nombre = $autenticado ? (string)$_SESSION["usuario"] : "Anónimo";
            $st = $conexion->prepare("INSERT INTO comentarios (producto_id, usuario_id, nombre, comentario) VALUES (?, ?, ?, ?)");
            $st->execute([(int)$producto["id"], $uid, $nombre, $texto]);
            header("Location: index.php?id=".(int)$producto["id"]."#comentarios");
            exit;
        }
    } elseif ($accion === "mensaje_vendedor") {
        $texto = trim((string)($_POST["mensaje"] ?? ""));
        $contacto = trim((string)($_POST["contacto"] ?? ""));
        $nombre = trim((string)($_POST["nombre"] ?? ""));
        $longitud = function_exists("mb_strlen") ? mb_strlen($texto, "UTF-8") : strlen($texto);
        if ($texto === "" || $longitud > 3000) {
            $errorAccion = "Escribe un mensaje de hasta 3000 caracteres.";
        } elseif ($contacto !== "" && (strlen($contacto) > 190 || !preg_match('/^[^\\s@]+@[^\\s@]+\\.[^\\s@]+$|^[0-9+() .-]{7,25}$/', $contacto))) {
            $errorAccion = "Introduce un correo electrónico o teléfono válido.";
        } elseif ((int)$producto["usuario_id"] === 0) {
            $errorAccion = "Este producto no tiene un vendedor disponible para contactar.";
        } else {
            $nombreGuardado = $contacto === "" ? "Anónimo" : ($nombre !== "" ? substr($nombre, 0, 80) : "Visitante");
            $st = $conexion->prepare("INSERT INTO mensajes_visitantes (producto_id, vendedor_id, nombre, contacto, mensaje) VALUES (?, ?, ?, ?, ?)");
            $st->execute([(int)$producto["id"], (int)$producto["usuario_id"], $nombreGuardado, $contacto !== "" ? $contacto : null, $texto]);
            header("Location: index.php?id=".(int)$producto["id"]."&enviado=1#contactar");
            exit;
        }
    } elseif ($accion === "interes") {
        if (!$autenticado) {
            $destino = "index.php?id=".(int)$producto["id"]."#interes";
            header("Location: login.php?return=".rawurlencode($destino));
            exit;
        }
        if ((int)$producto["usuario_id"] === (int)$_SESSION["usuario_id"]) {
            $errorAccion = "No puedes indicar interés en tu propio producto.";
        } else {
            $st = $conexion->prepare("INSERT IGNORE INTO intereses (producto_id, usuario_id, vendedor_id) VALUES (?, ?, ?)");
            $st->execute([(int)$producto["id"], (int)$_SESSION["usuario_id"], (int)$producto["usuario_id"]]);
            header("Location: index.php?id=".(int)$producto["id"]."#interes");
            exit;
        }
    } elseif ($accion === "quitar_interes") {
        if (!$autenticado) {
            $destino = "index.php?id=".(int)$producto["id"]."#interes";
            header("Location: login.php?return=".rawurlencode($destino));
            exit;
        }
        $st = $conexion->prepare("DELETE FROM intereses WHERE producto_id = ? AND usuario_id = ?");
        $st->execute([(int)$producto["id"], (int)$_SESSION["usuario_id"]]);
        header("Location: index.php?id=".(int)$producto["id"]."&interes_cancelado=1#interes");
        exit;
    }
}
if ($producto) {
    try {
        $st = $conexion->prepare("SELECT c.*, u.usuario FROM comentarios c LEFT JOIN usuarios u ON u.id=c.usuario_id WHERE c.producto_id=? ORDER BY c.fecha DESC, c.id DESC");
        $st->execute([(int)$producto["id"]]);
        $comentarios = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $conexion->prepare("SELECT COUNT(*) FROM intereses WHERE producto_id=?");
        $st->execute([(int)$producto["id"]]);
        $totalInteresados = (int)$st->fetchColumn();
        if ($autenticado) {
            $st = $conexion->prepare("SELECT id FROM intereses WHERE producto_id=? AND usuario_id=? LIMIT 1");
            $st->execute([(int)$producto["id"], (int)$_SESSION["usuario_id"]]);
            $yaInteresado = (bool)$st->fetchColumn();
        }
        if ($autenticado && (int)$producto["usuario_id"] === (int)$_SESSION["usuario_id"]) {
            $st = $conexion->prepare("SELECT u.id AS usuario_id, u.usuario, i.fecha FROM intereses i JOIN usuarios u ON u.id=i.usuario_id WHERE i.producto_id=? AND i.vendedor_id=? ORDER BY i.fecha DESC");
            $st->execute([(int)$producto["id"], (int)$_SESSION["usuario_id"]]);
            $personasInteresadas = $st->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (Throwable $e) {
        error_log("Error al cargar comentarios/intereses: ".$e->getMessage());
        $errorAccion = "Algunas funciones todavía no están disponibles. Comprueba que hayas ejecutado la migración de la base de datos.";
    }
}
?>
<!DOCTYPE html>
<html lang="es"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $producto ? h($producto["titulo"]) : "Catálogo de productos" ?> - Galantis Shop</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head><body class="catalogo-body">
<header class="header"><div class="header-principal">
 <h2><a class="marca" href="index.php"><span class="marca-texto"><span>Galantis Shop</span></span></a></h2>
 <nav class="header-usuario" aria-label="Navegación de usuario">
 <?php if($autenticado): ?>
  <span class="sesion-identidad"><span class="usuario-sesion"><span class="usuario-avatar"><?=h(inicialUsuario($_SESSION["usuario"]))?></span><span><strong><?=h($_SESSION["usuario"])?></strong><small><?= $esAdmin?"Administrador":"Miembro" ?></small></span></span></span>
  <a class="boton boton-cabecera boton-cuenta-actividad" href="mi_cuenta.php">Mi cuenta<?php if($actividadesNoLeidas>0): ?><span class="contador-notificaciones" aria-label="<?= $actividadesNoLeidas ?> actividades sin leer"><?= $actividadesNoLeidas>99?"99+":$actividadesNoLeidas ?></span><?php endif; ?></a>
  <a href="cerrar_sesion.php" class="logout">Cerrar sesión</a>
 <?php else: ?>
  <a class="boton boton-cabecera boton-cabecera-secundario" href="login.php">Iniciar sesión</a>
  <a class="boton boton-cabecera" href="registro.php">Registrarse</a>
 <?php endif; ?>
 </nav></div>
 <?php if(!$producto): ?><span class="etiqueta">Marketplace</span><h1 class="catalogo-titulo">Explorar productos</h1>
 <p class="catalogo-descripcion">Encuentra productos publicados por nuestra comunidad.</p><?php endif; ?>
</header>
<main class="pagina">
<?php if($errorCatalogo): ?>
 <section class="estado-vacio"><h2>No se pudo cargar el catálogo</h2><p>Comprueba que hayas aplicado la migración de la base de datos y vuelve a intentarlo.</p></section>
<?php elseif($producto): ?>
 <nav class="migas"><a href="index.php">Todos los productos</a><span>/</span><?=h($producto["titulo"])?></nav>
 <article class="detalle-contenido">
  <div class="detalle-cabecera"><div><span class="etiqueta">Producto #<?= (int)$producto["id"] ?></span>
   <h1><?=h($producto["titulo"])?></h1><p class="precio-detalle">Precio: <?=number_format((float)$producto["precio"],2,",",".")?></p>
   <p class="autor-contenido">Publicado por <?php if(!empty($producto["usuario_id"])): ?><a href="vendedor.php?id=<?=(int)$producto["usuario_id"]?>"><?=h($producto["autor"] ?: "Ver vendedor")?></a><?php else: ?><?=h($producto["autor"] ?: "Usuario")?><?php endif; ?></p>
   <p class="contador-interes-producto"><?= $totalInteresados === 1 ? "Interesa a 1 persona" : "Interesa a ".number_format($totalInteresados,0,",",".")." personas" ?></p></div>
   <div class="acciones-contenido"><a class="boton boton-secundario" href="vendedor.php?id=<?=(int)$producto["usuario_id"]?>">Ver información del vendedor</a>
   <a class="boton boton-secundario" href="index.php">Volver al catálogo</a></div></div>
  <?php if($imagenes): ?><div class="galeria"><?php foreach($imagenes as $imagen): ?>
   <a class="imagen-galeria" href="uploads/<?=rawurlencode(basename($imagen))?>" target="_blank" rel="noopener"><img src="uploads/<?=rawurlencode(basename($imagen))?>" alt="<?=h($producto["titulo"])?>"></a>
  <?php endforeach; ?></div><?php else: ?><div class="sin-imagen">Este producto todavía no tiene imágenes.</div><?php endif; ?>
  <div class="descripcion-detalle"><?=nl2br(h($producto["descripcion"]))?></div>
  <p class="fecha-contenido">Publicado / actualizado: <?=h($producto["fecha_actualizacion"])?></p>
 </article>
 <?php if(isset($_GET["enviado"])): ?><p class="aviso-exito">Tu mensaje se ha enviado al vendedor.</p><?php endif; ?>
 <?php if(isset($_GET["interes_cancelado"])): ?><p class="aviso-exito">Has quitado tu interés de este producto.</p><?php endif; ?>
 <?php if($errorAccion!==""): ?><p class="aviso-error"><?=h($errorAccion)?></p><?php endif; ?>
 <section class="panel-interaccion" id="interes">
  <div class="interes-cabecera"><div><h2>¿Te interesa este producto?</h2><p>Hazle saber al vendedor que estás interesado.</p></div>
  <?php if($autenticado && (int)$producto["usuario_id"] !== (int)$_SESSION["usuario_id"]): ?>
   <?php if($yaInteresado): ?>
    <div class="estado-interes"><span>✓ Actualmente te interesa este producto.</span>
     <form method="post" onsubmit="return confirm('¿Quieres quitar tu interés de este producto?');">
      <input type="hidden" name="csrf_token" value="<?=h($csrf)?>">
      <input type="hidden" name="accion" value="quitar_interes">
      <button class="boton boton-secundario" type="submit">Ya no me interesa</button>
     </form>
    </div>
   <?php else: ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?=h($csrf)?>"><input type="hidden" name="accion" value="interes"><button class="boton" type="submit">Me interesa</button></form>
   <?php endif; ?>
  <?php elseif(!$autenticado): ?><a class="boton" href="login.php?return=<?=rawurlencode("index.php?id=".(int)$producto["id"]."#interes")?>">Inicia sesión para indicar interés</a><?php else: ?><span class="estado-interes">Este es tu producto</span><?php endif; ?>
  </div>
 </section>
 <?php if($autenticado && (int)$producto["usuario_id"] === (int)$_SESSION["usuario_id"]): ?>
 <section class="panel-interaccion panel-personas-interesadas" id="personas-interesadas">
  <h2>Personas interesadas en tu producto</h2>
  <p>Esta lista solo es visible para ti, como vendedor de este producto.</p>
  <?php if(!$personasInteresadas): ?><p class="comentarios-vacios">Todavía no hay personas interesadas en este producto.</p>
  <?php else: ?><div class="lista-notificaciones"><?php foreach($personasInteresadas as $personaInteresada): ?>
   <article class="notificacion-item"><div class="notificacion-meta"><strong><a href="vendedor.php?id=<?=(int)$personaInteresada["usuario_id"]?>"><?=h($personaInteresada["usuario"])?></a></strong><time><?=h($personaInteresada["fecha"])?></time></div></article>
  <?php endforeach; ?></div><?php endif; ?>
 </section>
 <?php endif; ?>
 <section class="panel-interaccion" id="contactar">
  <h2>Contactar con el vendedor</h2>
  <p>Envíale una consulta sobre este producto. Puedes dejar un dato de contacto si deseas recibir una respuesta.</p>
  <form class="form-interaccion" method="post">
   <input type="hidden" name="csrf_token" value="<?=h($csrf)?>"><input type="hidden" name="accion" value="mensaje_vendedor">
   <label>Nombre (opcional)<input type="text" name="nombre" maxlength="80" placeholder="Cómo podemos llamarte"></label>
   <label>Correo electrónico o teléfono (opcional)<input type="text" name="contacto" maxlength="190" placeholder="Para que el vendedor pueda responderte"></label>
   <small>Si no facilitas un contacto, el mensaje se enviará como anónimo y el vendedor no podrá responderte.</small>
   <label>Mensaje<textarea name="mensaje" rows="4" maxlength="3000" required placeholder="Escribe tu consulta..."></textarea></label>
   <button class="boton" type="submit">Enviar mensaje</button>
  </form>
 </section>
 <section class="panel-interaccion" id="comentarios">
  <h2>Comentarios</h2>
  <form class="form-interaccion" method="post">
   <input type="hidden" name="csrf_token" value="<?=h($csrf)?>"><input type="hidden" name="accion" value="comentar">
   <label>Escribe un comentario<textarea name="comentario" rows="3" maxlength="2000" required placeholder="Comparte tu opinión sobre este producto..."></textarea></label>
   <button class="boton" type="submit">Publicar comentario</button>
  </form>
  <?php if(!$comentarios): ?><p class="comentarios-vacios">Todavía no hay comentarios. Sé el primero en comentar.</p>
  <?php else: ?><div class="lista-comentarios"><?php foreach($comentarios as $comentario): ?>
   <article class="comentario"><div class="comentario-meta"><strong><?=h($comentario["nombre"] ?: "Anónimo")?></strong><time><?=h($comentario["fecha"])?></time></div><p><?=nl2br(h($comentario["comentario"]))?></p><?php if($esAdmin): ?><form method="post" class="acciones-comentario" onsubmit="return confirm('¿Eliminar este comentario? Esta acción no se puede deshacer.');"><input type="hidden" name="csrf_token" value="<?=h($csrf)?>"><input type="hidden" name="accion" value="eliminar_comentario"><input type="hidden" name="comentario_id" value="<?=(int)$comentario["id"]?>"><button class="boton boton-peligro" type="submit">Eliminar comentario</button></form><?php endif; ?></article>
  <?php endforeach; ?></div><?php endif; ?>
 </section>
<?php elseif(!$errorCatalogo && !$producto): ?>
 <div class="catalogo-herramientas">
  <details class="busqueda-lateral">
   <summary aria-label="Abrir opciones de búsqueda y filtros">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"></circle><path d="m16 16 5 5"></path></svg>
    <span>Buscar y filtrar</span>
   </summary>
   <form class="filtros-catalogo panel-filtros" method="GET" action="index.php">
    <div class="filtros-bloque filtros-busqueda">
     <label class="filtro-campo"><span>Producto</span><input type="search" name="q" placeholder="Título o descripción" value="<?=h($q)?>"></label>
     <label class="filtro-campo"><span>Vendedor</span><input type="search" name="vendedor" placeholder="Nombre del vendedor" value="<?=h($vendedor)?>"></label>
    </div>
    <div class="filtros-bloque filtros-opciones">
     <label class="filtro-campo"><span>Desde</span><input type="date" name="desde" aria-label="Fecha desde" value="<?=h($desde)?>"></label>
     <label class="filtro-campo"><span>Hasta</span><input type="date" name="hasta" aria-label="Fecha hasta" value="<?=h($hasta)?>"></label>
     <label class="filtro-campo"><span>Precio mínimo</span><input type="number" name="precio_min" min="0" step="0.01" placeholder="Sin mínimo" value="<?=h($precioMin)?>"></label>
     <label class="filtro-campo"><span>Precio máximo</span><input type="number" name="precio_max" min="0" step="0.01" placeholder="Sin máximo" value="<?=h($precioMax)?>"></label>
    </div>
    <div class="filtros-acciones">
     <label class="filtro-campo filtro-orden"><span>Ordenar por</span><select name="orden"><option value="recientes" <?=$orden==="recientes"?"selected":""?>>Más recientes</option><option value="antiguos" <?=$orden==="antiguos"?"selected":""?>>Más antiguos</option><option value="precio_asc" <?=$orden==="precio_asc"?"selected":""?>>Precio: menor a mayor</option><option value="precio_desc" <?=$orden==="precio_desc"?"selected":""?>>Precio: mayor a menor</option><option value="titulo" <?=$orden==="titulo"?"selected":""?>>Título</option></select></label>
     <div class="filtros-botones"><button class="boton" type="submit">Aplicar filtros</button><a class="boton boton-secundario" href="index.php">Limpiar</a></div>
    </div>
   </form>
  </details>
 </div>
 <?php if(!$productos): ?>
  <section class="estado-vacio"><h2>No hay productos que coincidan</h2><p>Prueba con otros términos o modifica los filtros.</p></section>
 <?php else: ?>
  <div class="rejilla-contenidos"><?php foreach($productos as $item): ?>
   <div class="contenedor-tarjeta"><a class="tarjeta-contenido" href="index.php?id=<?=(int)$item["id"]?>">
    <?php if($item["portada"]): ?><img class="portada-tarjeta" src="uploads/<?=rawurlencode(basename($item["portada"]))?>" alt="<?=h($item["titulo"])?>">
    <?php else: ?><div class="portada-sin-imagen">Sin imagen</div><?php endif; ?>
    <div class="tarjeta-cuerpo tarjeta-producto"><h2><?=h($item["titulo"])?></h2><strong class="precio-producto"><?=number_format((float)$item["precio"],2,",",".")?></strong></div>
   </a></div>
  <?php endforeach; ?></div>
 <?php endif; ?>
<?php endif; ?>
</main>
<footer class="site-footer"><span>&copy; <?= date("Y") ?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer>
</body></html>