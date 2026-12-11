<?php
if(session_status()!==PHP_SESSION_ACTIVE)session_start();require_once "conexion.php";
if(!isset($_SESSION["usuario_id"])){header("Location: login.php");exit;}
if(!function_exists("h")){function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,"UTF-8");}}
if(!function_exists("inicialUsuario")){function inicialUsuario($usuario){
 $usuario=(string)$usuario;
 if($usuario==="") return "?";
 $inicial=function_exists("mb_substr")?mb_substr($usuario,0,1,"UTF-8"):substr($usuario,0,1);
 return function_exists("mb_strtoupper")?mb_strtoupper($inicial,"UTF-8"):strtoupper($inicial);
}}
if(!function_exists("longitudTexto")){function longitudTexto($texto){return function_exists("mb_strlen")?mb_strlen($texto,"UTF-8"):strlen($texto);}}
$integrado=isset($integrado)&&$integrado===true;
if(!$integrado){
 $tabRedireccion=$_GET["tab"]??"conversaciones";
 if($tabRedireccion==="mis_intereses")$tabRedireccion="productos_interes";
 if(!in_array($tabRedireccion,["conversaciones","notificaciones","productos_interes"],true))$tabRedireccion="conversaciones";
 $destinoCuenta="mi_cuenta.php?actividad=1&tab=".rawurlencode($tabRedireccion);
 if(isset($_GET["conversacion"])&&filter_var($_GET["conversacion"],FILTER_VALIDATE_INT))$destinoCuenta.="&conversacion=".(int)$_GET["conversacion"];
 if(isset($_GET["para"])&&trim((string)$_GET["para"])!=="")$destinoCuenta.="&para=".rawurlencode(trim((string)$_GET["para"]));
 header("Location: ".$destinoCuenta,true,302);exit;
}
$yo=(int)$_SESSION["usuario_id"];
if(empty($_SESSION["csrf_token"]))$_SESSION["csrf_token"]=bin2hex(random_bytes(32));
$error="";$destino=filter_input(INPUT_GET,"para",FILTER_UNSAFE_RAW);$destino=trim((string)$destino);
if($_SERVER["REQUEST_METHOD"]==="POST"){
 if(!hash_equals($_SESSION["csrf_token"],$_POST["csrf_token"]??"")){http_response_code(403);exit("Formulario caducado.");}
 if(($_POST["accion"]??"")==="marcar_visitante_leido"){
  $mensajeId=filter_var($_POST["mensaje_id"]??null,FILTER_VALIDATE_INT);
  if($mensajeId){$q=$conexion->prepare("UPDATE mensajes_visitantes SET leido=1 WHERE id=? AND vendedor_id=?");$q->execute([$mensajeId,$yo]);}
  header("Location: ".($integrado?"mi_cuenta.php?actividad=1&tab=conversaciones":"mi_cuenta.php?tab=mensajes"));exit;
 }
 if(($_POST["accion"]??"")==="cancelar_interes"){
  $interesId=filter_var($_POST["interes_id"]??null,FILTER_VALIDATE_INT);
  if($interesId){
   $q=$conexion->prepare("DELETE FROM intereses WHERE id=? AND usuario_id=?");
   $q->execute([$interesId,$yo]);
  }
  header("Location: ".($integrado?"mi_cuenta.php?actividad=1&tab=productos_interes":"mi_cuenta.php?tab=productos_interes"));exit;
 }
 if(($_POST["accion"]??"")==="eliminar_conversacion"){
  $otroId=filter_var($_POST["otro_usuario_id"]??null,FILTER_VALIDATE_INT);
  if($otroId&&$otroId!==$yo){
   $q=$conexion->prepare("DELETE FROM mensajes WHERE (remitente_id=? AND destinatario_id=?) OR (remitente_id=? AND destinatario_id=?)");
   $q->execute([$yo,$otroId,$otroId,$yo]);
  }
  header("Location: ".($integrado?"mi_cuenta.php?actividad=1&tab=conversaciones":"mi_cuenta.php?tab=mensajes"));exit;
 }
 $destId=filter_var($_POST["destinatario_id"]??null,FILTER_VALIDATE_INT);$texto=trim($_POST["mensaje"]??"");
 if(!$destId||$destId===$yo||$texto===""||longitudTexto($texto)>5000)$error="Selecciona un destinatario y escribe un mensaje de hasta 5000 caracteres.";
 else{$q=$conexion->prepare("SELECT id FROM usuarios WHERE id=?");$q->execute([$destId]);if(!$q->fetchColumn())$error="El usuario seleccionado no existe.";else{$q=$conexion->prepare("INSERT INTO mensajes(remitente_id,destinatario_id,mensaje) VALUES(?,?,?)");$q->execute([$yo,$destId,$texto]);header("Location: ".($integrado?"mi_cuenta.php?actividad=1&conversacion=".$destId:"mi_cuenta.php?tab=mensajes&conversacion=".$destId));exit;}}
}
$destId=filter_input(INPUT_GET,"conversacion",FILTER_VALIDATE_INT);
if($destino!==""){$q=$conexion->prepare("SELECT id FROM usuarios WHERE usuario=?");$q->execute([$destino]);$destId=(int)$q->fetchColumn();}
$chat=[];$persona=null;
if($destId&&$destId!==$yo){
 $q=$conexion->prepare("SELECT id,usuario FROM usuarios WHERE id=?");$q->execute([$destId]);$persona=$q->fetch(PDO::FETCH_ASSOC);
 if($persona){
  $q=$conexion->prepare("UPDATE mensajes SET leido=1 WHERE remitente_id=? AND destinatario_id=?");$q->execute([$destId,$yo]);
  $q=$conexion->prepare("SELECT m.*,a.usuario AS remitente,b.usuario AS destinatario FROM mensajes m JOIN usuarios a ON a.id=m.remitente_id JOIN usuarios b ON b.id=m.destinatario_id WHERE (m.remitente_id=? AND m.destinatario_id=?) OR (m.remitente_id=? AND m.destinatario_id=?) ORDER BY m.fecha_envio ASC");
  $q->execute([$yo,$destId,$destId,$yo]);$chat=$q->fetchAll(PDO::FETCH_ASSOC);
 }
}
$contactos=$conexion->prepare("SELECT u.id,u.usuario,MAX(m.fecha_envio) AS ultimo,SUM(CASE WHEN m.destinatario_id=? AND m.leido=0 THEN 1 ELSE 0 END) AS no_leidos,COUNT(m.id) AS total_mensajes FROM usuarios u LEFT JOIN mensajes m ON ((m.remitente_id=u.id AND m.destinatario_id=?) OR (m.destinatario_id=u.id AND m.remitente_id=?)) WHERE u.id<>? GROUP BY u.id ORDER BY ultimo DESC,u.usuario");
$contactos->execute([$yo,$yo,$yo,$yo]);$usuarios=$contactos->fetchAll(PDO::FETCH_ASSOC);
$usuariosConChat=[];$usuariosSinChat=[];
foreach($usuarios as $u){if((int)$u["total_mensajes"]>0)$usuariosConChat[]=$u;else $usuariosSinChat[]=$u;}
$qNoLeidos=$conexion->prepare("SELECT COUNT(*) FROM mensajes WHERE destinatario_id=? AND leido=0");$qNoLeidos->execute([$yo]);$mensajesNoLeidos=(int)$qNoLeidos->fetchColumn();
if(($_GET["tab"]??"")==="mis_intereses")$_GET["tab"]="productos_interes";
if(($_GET["tab"]??"")==="notificaciones")$_GET["tab"]="personas_interesadas";
 $tab=$_GET["tab"]??"conversaciones";
if(!in_array($tab,["conversaciones","personas_interesadas","productos_interes"],true))$tab="conversaciones";
$mensajesVisitantes=[];$intereses=[];$misIntereses=[];
try{
 $q=$conexion->prepare("SELECT mv.*,c.titulo FROM mensajes_visitantes mv JOIN contenido c ON c.id=mv.producto_id WHERE mv.vendedor_id=? ORDER BY mv.fecha_envio DESC");
 $q->execute([$yo]);$mensajesVisitantes=$q->fetchAll(PDO::FETCH_ASSOC);
 $q=$conexion->prepare("SELECT i.id,i.fecha,u.usuario,c.titulo,c.id AS producto_id FROM intereses i JOIN usuarios u ON u.id=i.usuario_id JOIN contenido c ON c.id=i.producto_id WHERE i.vendedor_id=? ORDER BY i.fecha DESC");
 $q->execute([$yo]);$intereses=$q->fetchAll(PDO::FETCH_ASSOC);
 $q=$conexion->prepare("SELECT i.id,i.fecha,c.id AS producto_id,c.titulo,c.precio,(SELECT ci.imagen FROM contenido_imagenes ci WHERE ci.contenido_id=c.id ORDER BY ci.id LIMIT 1) AS portada,u.usuario AS vendedor FROM intereses i JOIN contenido c ON c.id=i.producto_id LEFT JOIN usuarios u ON u.id=i.vendedor_id WHERE i.usuario_id=? ORDER BY i.fecha DESC");
 $q->execute([$yo]);$misIntereses=$q->fetchAll(PDO::FETCH_ASSOC);
}catch(Throwable $e){error_log("No se pudieron cargar las notificaciones: ".$e->getMessage());$errorNotificaciones="No se pudieron cargar las notificaciones. Comprueba que ejecutaste la migración SQL.";}
$notificacionesNoLeidas=count(array_filter($mensajesVisitantes,fn($m)=>(int)$m["leido"]===0));
$totalAvisos=$mensajesNoLeidos+$notificacionesNoLeidas;
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Actividad - Galantis Shop</title><link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>"></head><?php if(!$integrado): ?><body class="cuenta-body"><?php endif; ?>
<?php if(!$integrado): ?><header class="header"><div class="header-principal"><h2><a class="marca" href="index.php"><span class="marca-texto"><span>Galantis Shop</span></span></a></h2><nav class="header-usuario"><span class="sesion-identidad"><span class="usuario-sesion"><span class="usuario-avatar"><?=h(inicialUsuario($_SESSION["usuario"]))?></span><span><strong><?=h($_SESSION["usuario"])?></strong><small><?=($_SESSION["rol"]??"")==="admin"?"Administrador":"Miembro"?></small></span></span></span><a class="boton boton-cabecera boton-cabecera-secundario" href="mi_cuenta.php">Mi cuenta</a><a class="boton boton-cabecera boton-cabecera-secundario boton-mensajes" href="mi_cuenta.php?tab=mensajes"><span class="icono-mensajes" aria-hidden="true">✉</span> Notificaciones<?php if($totalAvisos>0):?><span class="contador-notificaciones"><?=$totalAvisos>99?"99+":$totalAvisos?></span><?php endif;?></a><a class="logout" href="cerrar_sesion.php">Cerrar sesión</a></nav></div><span class="etiqueta">Tu actividad</span><h1 class="catalogo-titulo">Notificaciones</h1><p class="catalogo-descripcion">Consulta tus conversaciones, mensajes de visitantes y usuarios interesados en tus productos.</p></header><?php endif; ?>
<?php if(!$integrado): ?><main class="pagina"><?php else: ?><section class="actividad-cuenta"><?php endif; ?>
<?php if(!$integrado): ?>
<nav class="pestanas-mensajes" aria-label="Secciones de actividad">
<a class="pestana-mensajes <?=$tab==="conversaciones"?"activa":""?>" href="mi_cuenta.php?tab=mensajes">Mensajes</a>
<a class="pestana-mensajes <?=$tab==="personas_interesadas"?"activa":""?>" href="mi_cuenta.php?tab=personas_interesadas">Personas Interesadas<?php if(count($intereses)>0):?><span><?=count($intereses)?></span><?php endif;?></a>
<a class="pestana-mensajes <?=$tab==="productos_interes"?"activa":""?>" href="mi_cuenta.php?tab=productos_interes">Productos de Interés<?php if(count($misIntereses)>0):?><span><?=count($misIntereses)?></span><?php endif;?></a>
</nav>
<?php endif; ?>
<?php if($tab==="productos_interes"): ?>
<section class="panel-formulario panel-notificaciones">
<h2>Productos que te interesan</h2>
<p class="ayuda-formulario">Aquí puedes consultar los productos en los que has indicado interés y retirarlo cuando quieras.</p>
<?php if(!$misIntereses): ?>
<p class="ayuda-formulario">Todavía no has indicado interés en ningún producto.</p>
<?php else: ?>
<div class="lista-notificaciones"><?php foreach($misIntereses as $i): ?>
<article class="notificacion-item notificacion-mi-interes">
<div class="notificacion-meta"><strong><?=h($i["titulo"])?></strong><time>Te interesa desde <?=h($i["fecha"])?></time></div>
<p><b>Vendedor:</b> <?=h($i["vendedor"]??"Usuario")?></p>
<p><b>Precio:</b> <?=number_format((float)$i["precio"],2,",",".")?></p>
<div class="acciones-mi-interes">
<a class="boton boton-secundario" href="index.php?id=<?=(int)$i["producto_id"]?>">Ver producto</a>
<form method="post" onsubmit="return confirm('¿Quieres retirar tu interés de este producto?');">
<input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>">
<input type="hidden" name="accion" value="cancelar_interes">
<input type="hidden" name="interes_id" value="<?=(int)$i["id"]?>">
<button class="boton boton-peligro" type="submit">Ya no me interesa</button>
</form>
</div>
</article>
<?php endforeach; ?></div>
<?php endif; ?>
</section>
<?php elseif($tab==="personas_interesadas"): ?>
<?php if(!empty($errorNotificaciones)): ?><div class="error"><?=h($errorNotificaciones)?></div><?php else: ?>
<section class="panel-formulario panel-notificaciones"><h2>Personas interesadas en tus productos</h2><p class="ayuda-formulario">Esta información solo está disponible para ti como vendedor de los productos.</p>
<?php if(!$intereses): ?><p class="ayuda-formulario">Todavía no hay personas interesadas en tus productos.</p><?php else: ?><div class="lista-notificaciones"><?php foreach($intereses as $i): ?><article class="notificacion-item"><div class="notificacion-meta"><strong><?=h($i["usuario"])?></strong><time><?=h($i["fecha"])?></time></div><p>Está interesado en <a href="index.php?id=<?=(int)$i["producto_id"]?>"><?=h($i["titulo"])?></a>.</p></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<?php else: ?>
<section class="panel-formulario panel-notificaciones"><h2>Mensajes de visitantes</h2><p class="ayuda-formulario"><?=$notificacionesNoLeidas?> mensaje(s) sin leer.</p>
<?php if(!$mensajesVisitantes): ?><p class="ayuda-formulario">Todavía no has recibido mensajes de visitantes.</p><?php else: ?>
<div class="lista-notificaciones"><?php foreach($mensajesVisitantes as $m): ?><article class="notificacion-item">
<div class="notificacion-meta"><strong><?=h($m["contacto"]?$m["nombre"]:"Anónimo")?></strong><time><?=h($m["fecha_envio"])?></time><?php if(!(int)$m["leido"]): ?><span class="estado-interes">Nuevo</span><?php endif; ?></div>
<p><b>Producto:</b> <a href="index.php?id=<?=(int)$m["producto_id"]?>"><?=h($m["titulo"])?></a></p><p><?=nl2br(h($m["mensaje"]))?></p>
<?php if($m["contacto"]): ?><p><b>Contacto para responder:</b> <?php if(filter_var($m["contacto"],FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?=h($m["contacto"])?>"><?=h($m["contacto"])?></a><?php else: ?><a href="tel:<?=h(preg_replace('/[^0-9+]/','',$m["contacto"]))?>"><?=h($m["contacto"])?></a><?php endif; ?></p><?php else: ?><p class="texto-anonimo">Este visitante no dejó datos de contacto. El mensaje es anónimo y no admite respuesta directa.</p><?php endif; ?>
<?php if(!(int)$m["leido"]): ?><form method="post"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="marcar_visitante_leido"><input type="hidden" name="mensaje_id" value="<?=(int)$m["id"]?>"><button class="boton boton-secundario" type="submit">Marcar como leído</button></form><?php endif; ?>
</article><?php endforeach; ?></div><?php endif; ?></section>
<section class="panel-formulario panel-notificaciones"><h2>Usuarios interesados</h2><p class="ayuda-formulario">Personas registradas que han indicado interés en tus productos.</p>
<?php if(!$intereses): ?><p class="ayuda-formulario">Todavía no hay usuarios interesados.</p><?php else: ?><div class="lista-notificaciones"><?php foreach($intereses as $i): ?><article class="notificacion-item"><div class="notificacion-meta"><strong><?=h($i["usuario"])?></strong><time><?=h($i["fecha"])?></time></div><p>Está interesado en <a href="index.php?id=<?=(int)$i["producto_id"]?>"><?=h($i["titulo"])?></a>.</p></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<?php else: ?>
<?php if($error):?><div class="error"><?=h($error)?></div><?php endif;?>
<?php if(!empty($errorNotificaciones)): ?><div class="error"><?=h($errorNotificaciones)?></div><?php else: ?>
<section class="panel-formulario panel-notificaciones"><h2>Mensajes de visitantes</h2><p class="ayuda-formulario"><?=$notificacionesNoLeidas?> mensaje(s) sin leer.</p>
<?php if(!$mensajesVisitantes): ?><p class="ayuda-formulario">Todavía no has recibido mensajes de visitantes.</p><?php else: ?>
<div class="lista-notificaciones"><?php foreach($mensajesVisitantes as $m): ?><article class="notificacion-item">
<div class="notificacion-meta"><strong><?=h($m["contacto"]?$m["nombre"]:"Anónimo")?></strong><time><?=h($m["fecha_envio"])?></time><?php if(!(int)$m["leido"]): ?><span class="estado-interes">Nuevo</span><?php endif; ?></div>
<p><b>Producto:</b> <a href="index.php?id=<?=(int)$m["producto_id"]?>"><?=h($m["titulo"])?></a></p><p><?=nl2br(h($m["mensaje"]))?></p>
<?php if($m["contacto"]): ?><p><b>Contacto para responder:</b> <?php if(filter_var($m["contacto"],FILTER_VALIDATE_EMAIL)): ?><a href="mailto:<?=h($m["contacto"])?>"><?=h($m["contacto"])?></a><?php else: ?><a href="tel:<?=h(preg_replace('/[^0-9+]/','',$m["contacto"]))?>"><?=h($m["contacto"])?></a><?php endif; ?></p><?php else: ?><p class="texto-anonimo">Este visitante no dejó datos de contacto. El mensaje es anónimo y no admite respuesta directa.</p><?php endif; ?>
<?php if(!(int)$m["leido"]): ?><form method="post"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="marcar_visitante_leido"><input type="hidden" name="mensaje_id" value="<?=(int)$m["id"]?>"><button class="boton boton-secundario" type="submit">Marcar como leído</button></form><?php endif; ?>
</article><?php endforeach; ?></div><?php endif; ?></section><?php endif; ?>

<div class="panel-formulario mensajes-layout"><aside><h2>Conversaciones</h2>
<?php if(!$usuariosConChat):?><p class="ayuda-formulario">Todavía no tienes conversaciones.</p><?php endif;?>
<?php foreach($usuariosConChat as $u):?><a class="contacto-mensaje <?=$destId===(int)$u["id"]?"activo":""?>" href="<?= $integrado ? 'mi_cuenta.php?actividad=1&conversacion=' : 'mi_cuenta.php?tab=mensajes&conversacion=' ?><?=(int)$u["id"]?>"><?=h($u["usuario"])?><?php if((int)$u["no_leidos"]>0):?><span class="contador-contacto" aria-label="<?= (int)$u["no_leidos"] ?> mensajes sin leer"><?= (int)$u["no_leidos"]>99?"99+":(int)$u["no_leidos"] ?></span><?php endif;?></a><?php endforeach;?>
<h3 class="subtitulo-contactos">Otros usuarios</h3>
<?php if(!$usuariosSinChat):?><p class="ayuda-formulario">No hay otros usuarios disponibles.</p><?php endif;?>
<?php foreach($usuariosSinChat as $u):?><a class="contacto-mensaje contacto-sin-chat <?=$destId===(int)$u["id"]?"activo":""?>" href="<?= $integrado ? 'mi_cuenta.php?actividad=1&conversacion=' : 'mi_cuenta.php?tab=mensajes&conversacion=' ?><?=(int)$u["id"]?>"><?=h($u["usuario"])?></a><?php endforeach;?></aside>
<section class="conversacion"><?php if($persona):?><div class="cabecera-conversacion"><h2>Conversación con <?=h($persona["usuario"])?></h2><?php if($chat):?><form method="post" onsubmit="return confirm('¿Eliminar todos los mensajes de esta conversación? Esta acción no se puede deshacer.');"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="accion" value="eliminar_conversacion"><input type="hidden" name="otro_usuario_id" value="<?=(int)$persona["id"]?>"><button class="boton boton-peligro boton-eliminar-chat" type="submit">Eliminar conversación</button></form><?php endif;?></div><div class="lista-mensajes"><?php foreach($chat as $m):?><article class="burbuja-mensaje <?=(int)$m["remitente_id"]===$yo?"propio":""?>"><strong><?=h($m["remitente"])?></strong><p><?=nl2br(h($m["mensaje"]))?></p><small><?=h($m["fecha_envio"])?></small></article><?php endforeach;?></div>
<form method="post" class="form-enviar-mensaje"><input type="hidden" name="csrf_token" value="<?=h($_SESSION["csrf_token"])?>"><input type="hidden" name="destinatario_id" value="<?=(int)$persona["id"]?>"><label for="mensaje">Escribe un mensaje</label><textarea id="mensaje" name="mensaje" rows="4" maxlength="5000" required></textarea><button class="boton" type="submit">Enviar mensaje</button></form>
<?php else:?><div class="estado-vacio"><h2>Selecciona un usuario</h2><p>Elige un contacto para ver tu conversación o vuelve al catálogo para explorar productos.</p></div><?php endif;?></section></div><?php endif; ?><?php if($integrado): ?></section><?php else: ?></main><footer class="site-footer"><span>&copy; <?= date("Y") ?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer></body></html><?php endif; ?>