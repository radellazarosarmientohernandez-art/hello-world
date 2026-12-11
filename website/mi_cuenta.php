<?php
ob_start();
session_start();
require_once "conexion.php";
require_once "imagen_utils.php";

if (!isset($_SESSION["usuario_id"], $_SESSION["usuario"])) {
    header("Location: login.php");
    exit;
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
function inicialUsuario($usuario) {
    $usuario = (string)$usuario;
    if ($usuario === "") return "?";
    $inicial = function_exists("mb_substr") ? mb_substr($usuario, 0, 1, "UTF-8") : substr($usuario, 0, 1);
    return function_exists("mb_strtoupper") ? mb_strtoupper($inicial, "UTF-8") : strtoupper($inicial);
}
function longitudTexto($texto) {
    return function_exists("mb_strlen") ? mb_strlen($texto, "UTF-8") : strlen($texto);
}

$usuarioId = (int)$_SESSION["usuario_id"];
$esAdmin = (($_SESSION["rol"] ?? "") === "admin");
$mensajesNoLeidos = 0;
$mensajesVisitantesNoLeidos = 0;
$personasInteresadasCount = 0;
$productosInteresCount = 0;
try {
    $qProductosInteres = $conexion->prepare("SELECT COUNT(*) FROM intereses WHERE usuario_id = ?");
    $qProductosInteres->execute([$usuarioId]);
    $productosInteresCount = (int)$qProductosInteres->fetchColumn();
} catch (Throwable $e) {
    error_log("No se pudo consultar el contador de productos de interés: " . $e->getMessage());
}
try {
    $qPersonasInteresadas = $conexion->prepare("SELECT COUNT(*) FROM intereses WHERE vendedor_id = ?");
    $qPersonasInteresadas->execute([$usuarioId]);
    $personasInteresadasCount = (int)$qPersonasInteresadas->fetchColumn();
} catch (Throwable $e) {
    error_log("No se pudo consultar el contador de personas interesadas: " . $e->getMessage());
}
try {
    $qNoLeidos = $conexion->prepare("SELECT COUNT(*) FROM mensajes WHERE destinatario_id = ? AND leido = 0");
    $qNoLeidos->execute([$usuarioId]);
    $mensajesNoLeidos = (int)$qNoLeidos->fetchColumn();
} catch (Throwable $e) {
    error_log("No se pudo consultar el contador de mensajes: " . $e->getMessage());
}
try {
    $qVisitantesNoLeidos = $conexion->prepare("SELECT COUNT(*) FROM mensajes_visitantes WHERE vendedor_id = ? AND leido = 0 AND contacto IS NOT NULL AND TRIM(contacto) <> ''");
    $qVisitantesNoLeidos->execute([$usuarioId]);
    $mensajesVisitantesNoLeidos = (int)$qVisitantesNoLeidos->fetchColumn();
} catch (Throwable $e) {
    error_log("No se pudo consultar el contador de mensajes de visitantes: " . $e->getMessage());
}
$mensajesNoLeidos += $mensajesVisitantesNoLeidos;
$error = "";
$mensaje = "";
$usuarioConsulta = $conexion->prepare(
    "SELECT id, usuario, rol, telefono, nombre_completo, foto_perfil, correo, direccion
     FROM usuarios WHERE id = ? LIMIT 1"
);
$usuarioConsulta->execute([$usuarioId]);
$perfil = $usuarioConsulta->fetch(PDO::FETCH_ASSOC);
if (!$perfil) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function obtenerArchivosImagen($campo, &$error, $maximo = 15) {
    $resultado = [];
    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo]["name"])) return $resultado;
    $tipos = ["image/jpeg"=>"jpg", "image/png"=>"png", "image/gif"=>"gif", "image/webp"=>"webp"];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $total = count($_FILES[$campo]["name"]);
    for ($i=0; $i<$total; $i++) {
        $codigo = $_FILES[$campo]["error"][$i];
        if ($codigo === UPLOAD_ERR_NO_FILE) continue;
        if ($codigo !== UPLOAD_ERR_OK) { $error = "No se pudo recibir una de las imágenes."; break; }
        $temporal = $_FILES[$campo]["tmp_name"][$i];
        $mime = finfo_file($finfo, $temporal);
        $tamano = (int)$_FILES[$campo]["size"][$i];
        if (!isset($tipos[$mime]) || $tamano <= 0 || $tamano > 8*1024*1024) {
            $error = "Las imágenes deben ser JPG, PNG, GIF o WEBP y no superar 8 MB cada una.";
            break;
        }
        $resultado[] = ["temporal"=>$temporal, "nombre"=>bin2hex(random_bytes(16)).".".$tipos[$mime], "mime"=>$mime];
    }
    finfo_close($finfo);
    if (count($resultado) > $maximo) $error = "Puedes seleccionar como máximo ".$maximo." imágenes nuevas.";
    return $resultado;
}

function guardarArchivosImagen($archivos) {
    $guardados = [];
    foreach ($archivos as $archivo) {
        $ruta = __DIR__ . "/uploads/" . $archivo["nombre"];
        if (!optimizarImagen($archivo["temporal"], $ruta, $archivo["mime"])
            && !move_uploaded_file($archivo["temporal"], $ruta)) {
            throw new RuntimeException("No se pudo guardar una imagen en uploads.");
        }
        $guardados[] = $archivo["nombre"];
    }
    return $guardados;
}

function borrarImagenesNoReferenciadas(PDO $db, $nombres) {
    $q = $db->prepare("SELECT COUNT(*) FROM contenido_imagenes WHERE imagen = ?");
    foreach (array_unique($nombres) as $nombre) {
        $q->execute([$nombre]);
        if ((int)$q->fetchColumn() === 0) {
            $ruta = __DIR__ . "/uploads/" . basename($nombre);
            if (is_file($ruta)) unlink($ruta);
        }
    }
}

function buscarContenido(PDO $db, $id, $esAdmin, $usuarioId) {
    if ($esAdmin) {
        $q = $db->prepare("SELECT * FROM contenido WHERE id = ? LIMIT 1");
        $q->execute([$id]);
    } else {
        $q = $db->prepare("SELECT * FROM contenido WHERE id = ? AND usuario_id = ? LIMIT 1");
        $q->execute([$id, $usuarioId]);
    }
    return $q->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        http_response_code(403);
        exit("La sesión del formulario ha caducado. Recarga la página.");
    }

    $accion = $_POST["accion"] ?? "";

    if ($accion === "actualizar_perfil") {
        $telefono = trim($_POST["telefono"] ?? "");
        $nombre = trim($_POST["nombre_completo"] ?? "");
        $correo = trim($_POST["correo"] ?? "");
        $direccion = trim($_POST["direccion"] ?? "");

        if ($telefono === "" || !preg_match('/^[0-9+(). \-]{7,30}$/D', $telefono)) {
            $error = "El número de teléfono es obligatorio y debe ser válido.";
        } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $error = "El correo electrónico no tiene un formato válido.";
        } else {
            $foto = $perfil["foto_perfil"];
            if (isset($_FILES["foto_perfil"]) && $_FILES["foto_perfil"]["error"] !== UPLOAD_ERR_NO_FILE) {
                $f = $_FILES["foto_perfil"];
                $fi = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $f["error"] === UPLOAD_ERR_OK ? finfo_file($fi, $f["tmp_name"]) : "";
                finfo_close($fi);
                $tipos = ["image/jpeg"=>"jpg", "image/png"=>"png", "image/webp"=>"webp"];
                if ($f["error"] !== UPLOAD_ERR_OK || $f["size"] > 3*1024*1024 || !isset($tipos[$mime])) {
                    $error = "La foto debe ser JPG, PNG o WEBP y no superar 3 MB.";
                } else {
                    $dir = __DIR__ . "/uploads/perfiles";
                    if (!is_dir($dir)) mkdir($dir, 0755, true);
                    $nuevo = bin2hex(random_bytes(16)).".".$tipos[$mime];
                    $rutaNueva = $dir."/".$nuevo;
                    if (optimizarImagen($f["tmp_name"], $rutaNueva, $mime) || move_uploaded_file($f["tmp_name"], $rutaNueva)) {
                        if ($foto && is_file($dir."/".basename($foto))) unlink($dir."/".basename($foto));
                        $foto = $nuevo;
                    } else {
                        $error = "No se pudo guardar la foto de perfil.";
                    }
                }
            }
            if ($error === "") {
                $q = $conexion->prepare(
                    "UPDATE usuarios SET telefono=?, nombre_completo=?, correo=?, direccion=?, foto_perfil=? WHERE id=?"
                );
                $q->execute([$telefono, $nombre ?: null, $correo ?: null, $direccion ?: null, $foto, $usuarioId]);
                $mensaje = "Los datos del perfil se actualizaron correctamente.";
                $usuarioConsulta->execute([$usuarioId]);
                $perfil = $usuarioConsulta->fetch(PDO::FETCH_ASSOC);
            }
        }
    }

    if ($accion === "eliminar_contenido") {
        $idBorrar = filter_var($_POST["contenido_id"] ?? null, FILTER_VALIDATE_INT);
        $registro = $idBorrar ? buscarContenido($conexion, $idBorrar, $esAdmin, $usuarioId) : false;
        if (!$registro) {
            http_response_code(403);
            exit("No tienes permiso para eliminar ese producto.");
        }
        $q = $conexion->prepare("SELECT imagen FROM contenido_imagenes WHERE contenido_id=?");
        $q->execute([$idBorrar]);
        $archivos = $q->fetchAll(PDO::FETCH_COLUMN);
        $conexion->beginTransaction();
        $q = $conexion->prepare("DELETE FROM contenido_imagenes WHERE contenido_id=?");
        $q->execute([$idBorrar]);
        $borrar = $conexion->prepare("DELETE FROM contenido WHERE id=?");
        $borrar->execute([$idBorrar]);
        $conexion->commit();
        borrarImagenesNoReferenciadas($conexion, $archivos);
        header("Location: mi_cuenta.php?eliminado=1");
        exit;
    }

    if ($accion === "guardar_contenido") {
        $idEditar = filter_var($_POST["contenido_id"] ?? null, FILTER_VALIDATE_INT);
        $esEdicion = !empty($idEditar);
        $registro = $esEdicion ? buscarContenido($conexion, $idEditar, $esAdmin, $usuarioId) : null;
        if ($esEdicion && !$registro) {
            http_response_code(403);
            exit("No tienes permiso para modificar ese producto.");
        }

        $titulo = trim($_POST["titulo"] ?? "");
        $descripcion = trim($_POST["descripcion"] ?? "");
        $precio = isset($_POST["precio"]) ? (float)$_POST["precio"] : 0;
        $archivos = [];
        if ($titulo === "" || longitudTexto($titulo) > 255) {
            $error = "Escribe un título de hasta 255 caracteres.";
        } elseif ($descripcion === "") {
            $error = "La descripción es obligatoria.";
        } elseif (!isset($_POST["precio"]) || !is_numeric($_POST["precio"]) || (float)$_POST["precio"] < 0 || (float)$_POST["precio"] > 9999999999.99) {
            $error = "Introduce un precio válido, igual o superior a cero.";
        } else {
            $archivos = obtenerArchivosImagen("imagenes", $error);
        }

        $actuales = [];
        if ($error === "" && $esEdicion) {
            $q = $conexion->prepare("SELECT id, imagen FROM contenido_imagenes WHERE contenido_id=? ORDER BY id");
            $q->execute([$idEditar]);
            $actuales = $q->fetchAll(PDO::FETCH_ASSOC);
        }
        $quitar = array_values(array_unique(array_filter(array_map("intval", $_POST["quitar_imagenes"] ?? []))));
        $idsValidos = array_map("intval", array_column($actuales, "id"));
        foreach ($quitar as $qid) {
            if (!in_array($qid, $idsValidos, true)) { $error = "La selección de imágenes no es válida."; break; }
        }
        $restantes = count($actuales) - count($quitar);
        if ($error === "" && $restantes + count($archivos) > 15) $error = "Un producto puede tener como máximo 15 imágenes.";
        if ($error === "" && !$esEdicion && count($archivos) === 0) $error = "Selecciona al menos una imagen.";

        if ($error === "") {
            $guardados = [];
            try {
                $guardados = guardarArchivosImagen($archivos);
                $conexion->beginTransaction();
                $imagenesQuitadas = [];
                if ($esEdicion) {
                    $q = $conexion->prepare("UPDATE contenido SET titulo=?, descripcion=?, precio=? WHERE id=?");
                    $q->execute([$titulo, $descripcion, $precio, $idEditar]);
                    if ($quitar) {
                        $marks = implode(",", array_fill(0, count($quitar), "?"));
                        $q = $conexion->prepare("SELECT imagen FROM contenido_imagenes WHERE contenido_id=? AND id IN ($marks)");
                        $q->execute(array_merge([$idEditar], $quitar));
                        $imagenesQuitadas = $q->fetchAll(PDO::FETCH_COLUMN);
                        $q = $conexion->prepare("DELETE FROM contenido_imagenes WHERE contenido_id=? AND id IN ($marks)");
                        $q->execute(array_merge([$idEditar], $quitar));
                    }
                } else {
                    $q = $conexion->prepare("INSERT INTO contenido (usuario_id, titulo, descripcion, precio) VALUES (?, ?, ?, ?)");
                    $q->execute([$usuarioId, $titulo, $descripcion, $precio]);
                    $idEditar = (int)$conexion->lastInsertId();
                }
                if ($guardados) {
                    $q = $conexion->prepare("INSERT INTO contenido_imagenes (contenido_id, imagen) VALUES (?, ?)");
                    foreach ($guardados as $nombreArchivo) $q->execute([$idEditar, $nombreArchivo]);
                }
                $conexion->commit();
                if ($imagenesQuitadas) borrarImagenesNoReferenciadas($conexion, $imagenesQuitadas);
                header("Location: mi_cuenta.php?guardado=1");
                exit;
            } catch (Throwable $e) {
                if ($conexion->inTransaction()) $conexion->rollBack();
                foreach ($guardados as $nombreArchivo) {
                    $ruta = __DIR__ . "/uploads/" . $nombreArchivo;
                    if (is_file($ruta)) unlink($ruta);
                }
                error_log($e->getMessage());
                $error = "No se pudo guardar el producto. Comprueba los permisos de uploads.";
            }
        }
    }
}

if (isset($_GET["eliminado"])) $mensaje = "El producto se eliminó correctamente.";
if (isset($_GET["guardado"])) $mensaje = "El producto se guardó correctamente.";
if (isset($_GET["bienvenida"])) $mensaje = "Tu cuenta se creó correctamente. ¡Bienvenido!";

$idEditarGet = filter_input(INPUT_GET, "editar", FILTER_VALIDATE_INT);
$contenidoEditar = null;
$imagenesEditar = [];
if ($idEditarGet) {
    $contenidoEditar = buscarContenido($conexion, $idEditarGet, $esAdmin, $usuarioId);
    if (!$contenidoEditar) {
        http_response_code(403);
        exit("No tienes permiso para modificar ese contenido.");
    }
    $q = $conexion->prepare("SELECT id, imagen FROM contenido_imagenes WHERE contenido_id=? ORDER BY id");
    $q->execute([$idEditarGet]);
    $imagenesEditar = $q->fetchAll(PDO::FETCH_ASSOC);
}

if ($esAdmin) {
    $q = $conexion->query(
        "SELECT c.id,c.titulo,c.descripcion,c.precio,c.fecha_actualizacion,u.usuario AS autor,
                (SELECT imagen FROM contenido_imagenes WHERE contenido_id=c.id ORDER BY id LIMIT 1) AS portada
         FROM contenido c LEFT JOIN usuarios u ON u.id=c.usuario_id ORDER BY c.id DESC"
    );
} else {
    $q = $conexion->prepare(
        "SELECT c.id,c.titulo,c.descripcion,c.precio,c.fecha_actualizacion,u.usuario AS autor,
                (SELECT imagen FROM contenido_imagenes WHERE contenido_id=c.id ORDER BY id LIMIT 1) AS portada
         FROM contenido c LEFT JOIN usuarios u ON u.id=c.usuario_id
         WHERE c.usuario_id=? ORDER BY c.id DESC"
    );
    $q->execute([$usuarioId]);
}
$contenidos = $q->fetchAll(PDO::FETCH_ASSOC);

$mostrarFormulario = isset($_GET["crear"]) || $contenidoEditar;

$tabCuenta = $_GET["tab"] ?? (isset($_GET["actividad"]) ? ($_GET["tab"] ?? "mensajes") : ((isset($_GET["crear"]) || $contenidoEditar) ? "productos" : "perfil"));
if ($tabCuenta === "conversaciones") $tabCuenta = "mensajes";
if ($tabCuenta === "mis_intereses") $tabCuenta = "productos_interes";
if ($tabCuenta === "notificaciones") $tabCuenta = "personas_interesadas";
if (!in_array($tabCuenta, ["perfil", "productos", "mensajes", "productos_interes", "personas_interesadas"], true)) $tabCuenta = "perfil";
$tabActividad = $tabCuenta === "mensajes" ? "conversaciones" : $tabCuenta;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mi cuenta - Galantis Shop</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body class="cuenta-body">
<header class="header">
    <div class="header-principal">
        <h2><a class="marca" href="index.php"><span class="marca-texto"><span>Galantis Shop</span></span></a></h2>
        <nav class="header-usuario">
            <span class="sesion-identidad"><span class="usuario-sesion"><span class="usuario-avatar"><?= h(inicialUsuario($_SESSION["usuario"])) ?></span><span><strong><?= h($_SESSION["usuario"]) ?></strong><small><?= $esAdmin ? "Administrador" : "Miembro" ?></small></span></span></span>
            <a class="boton boton-cabecera boton-cabecera-secundario" href="index.php">Ver catálogo</a>
            <?php if ($esAdmin): ?><a class="boton boton-cabecera boton-cabecera-secundario" href="admin_usuarios.php">Usuarios</a><?php endif; ?>
            <a href="cerrar_sesion.php" class="logout">Cerrar sesión</a>
        </nav>
    </div>
    <span class="etiqueta">Área personal</span>
    <h1 class="catalogo-titulo"><?= $esAdmin ? "Panel de administración" : "Mi cuenta" ?></h1>
    <p class="catalogo-descripcion"><?= $esAdmin ? "Gestiona productos, usuarios y tu perfil." : "Administra tus productos y tus datos personales." ?></p>
</header>

<main class="pagina cuenta-pagina">
    <nav class="pestanas-mensajes pestanas-cuenta" aria-label="Secciones de Mi cuenta">
        <a class="pestana-mensajes <?= $tabCuenta === "perfil" ? "activa" : "" ?>" href="mi_cuenta.php?tab=perfil">Perfil</a>
        <a class="pestana-mensajes <?= $tabCuenta === "productos" ? "activa" : "" ?>" href="mi_cuenta.php?tab=productos">Productos Publicados<?php if (count($contenidos) > 0): ?><span aria-label="<?= count($contenidos) ?> productos publicados"><?= count($contenidos) > 99 ? "99+" : count($contenidos) ?></span><?php endif; ?></a>
        <a class="pestana-mensajes <?= $tabCuenta === "productos_interes" ? "activa" : "" ?>" href="mi_cuenta.php?tab=productos_interes">Productos de Interés<?php if ($productosInteresCount > 0): ?><span aria-label="<?= $productosInteresCount ?> productos de interés"><?= $productosInteresCount > 99 ? "99+" : $productosInteresCount ?></span><?php endif; ?></a>
        <a class="pestana-mensajes <?= $tabCuenta === "personas_interesadas" ? "activa" : "" ?>" href="mi_cuenta.php?tab=personas_interesadas">Personas Interesadas<?php if ($personasInteresadasCount > 0): ?><span aria-label="<?= $personasInteresadasCount ?> personas interesadas"><?= $personasInteresadasCount > 99 ? "99+" : $personasInteresadasCount ?></span><?php endif; ?></a>
        <a class="pestana-mensajes <?= $tabCuenta === "mensajes" ? "activa" : "" ?>" href="mi_cuenta.php?tab=mensajes">Mensajes<?php if ($mensajesNoLeidos > 0): ?><span><?= $mensajesNoLeidos > 99 ? "99+" : $mensajesNoLeidos ?></span><?php endif; ?></a>
    </nav>
    <?php if ($error !== ""): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <?php if ($mensaje !== ""): ?><div class="mensaje-exito"><?= h($mensaje) ?></div><?php endif; ?>

    <?php if ($tabCuenta === "perfil"): ?>
    <section class="panel-formulario perfil-panel">
        <div class="perfil-cabecera">
            <?php if (!empty($perfil["foto_perfil"])): ?>
                <img class="foto-perfil" src="uploads/perfiles/<?= rawurlencode(basename($perfil["foto_perfil"])) ?>" alt="Foto de perfil">
            <?php else: ?><div class="foto-perfil foto-perfil-vacia"><?= h(inicialUsuario($perfil["usuario"])) ?></div><?php endif; ?>
            <div><span class="etiqueta">Perfil de usuario</span><h2><?= h($perfil["nombre_completo"] ?: $perfil["usuario"]) ?></h2><p>@<?= h($perfil["usuario"]) ?></p><a class="boton boton-secundario" href="vendedor.php?id=<?= (int)$usuarioId ?>">Ver mi perfil público</a></div>
        </div>
        <details class="perfil-detalles">
            <summary>Modificar información del perfil</summary>
            <form method="POST" enctype="multipart/form-data" class="form-contenido form-perfil">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                <input type="hidden" name="accion" value="actualizar_perfil">
                <label for="telefono">Número de teléfono *</label>
                <input id="telefono" name="telefono" type="tel" maxlength="30" required value="<?= h($perfil["telefono"]) ?>">
                <label for="nombre_completo">Nombre completo</label>
                <input id="nombre_completo" name="nombre_completo" maxlength="150" value="<?= h($perfil["nombre_completo"]) ?>">
                <label for="foto_perfil">Cambiar foto de perfil</label>
                <input id="foto_perfil" class="input-archivo" name="foto_perfil" type="file" accept="image/jpeg,image/png,image/webp">
                <small>JPG, PNG o WEBP. Máximo 3 MB.</small>
                <label for="correo">Correo electrónico</label>
                <input id="correo" name="correo" type="email" maxlength="190" value="<?= h($perfil["correo"]) ?>">
                <label for="direccion">Dirección particular</label>
                <input id="direccion" name="direccion" maxlength="255" value="<?= h($perfil["direccion"]) ?>">
                <div class="acciones-formulario"><button class="boton" type="submit">Guardar perfil</button></div>
            </form>
        </details>
        <?php if ($esAdmin): ?>
            <form method="POST" action="optimizar_imagenes.php" onsubmit="return confirm('Se optimizarán las imágenes de todos los productos. Los nombres y las referencias se conservarán. ¿Continuar?');" class="acciones-formulario">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                <button class="boton boton-secundario" type="submit">Optimizar imágenes existentes</button>
                <small>Reduce el peso de las imágenes grandes sin cambiar sus nombres.</small>
            </form>
        <?php endif; ?>
    </section>
    <?php elseif ($tabCuenta === "productos"): ?>

    <div class="cuenta-lista-cabecera">
        <div><span class="etiqueta"><?= $esAdmin ? "Todos los vendedores" : "Tus productos" ?></span><h2><?= $esAdmin ? "Gestión de productos" : "Mis productos" ?></h2></div>
        <a class="boton" href="mi_cuenta.php?tab=productos&crear=1">+ Publicar producto</a>
    </div>

    <?php if ($mostrarFormulario): ?>
        <section class="panel-formulario">
            <div class="seccion-cabecera"><div><span class="etiqueta"><?= $contenidoEditar ? "Edición" : "Nuevo producto" ?></span><h2><?= $contenidoEditar ? "Modificar producto" : "Crear contenido" ?></h2><p>Los contenidos que publiques serán visibles en el catálogo público.</p></div></div>
            <form method="POST" enctype="multipart/form-data" class="form-contenido">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                <input type="hidden" name="accion" value="guardar_contenido">
                <?php if ($contenidoEditar): ?><input type="hidden" name="contenido_id" value="<?= (int)$contenidoEditar["id"] ?>"><?php endif; ?>
                <label for="titulo">Título del producto</label>
                <input id="titulo" name="titulo" maxlength="255" required value="<?= h($contenidoEditar["titulo"] ?? "") ?>">
                <label for="precio">Precio</label>
                <input id="precio" name="precio" type="number" min="0" max="9999999999.99" step="0.01" required value="<?= h($contenidoEditar["precio"] ?? "0.00") ?>">
                <?php if ($contenidoEditar): ?>
                    <label>Imágenes actuales</label>
                    <?php if ($imagenesEditar): ?>
                        <div class="imagenes-edicion">
                            <?php foreach ($imagenesEditar as $imagen): ?>
                                <label class="imagen-edicion" for="quitar-<?= (int)$imagen["id"] ?>">
                                    <img src="uploads/<?= rawurlencode(basename($imagen["imagen"])) ?>" alt="">
                                    <span><input id="quitar-<?= (int)$imagen["id"] ?>" type="checkbox" name="quitar_imagenes[]" value="<?= (int)$imagen["id"] ?>"> Quitar imagen</span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?><p class="ayuda-formulario">Este producto no tiene imágenes actualmente.</p><?php endif; ?>
                <?php endif; ?>
                <label for="imagenes"><?= $contenidoEditar ? "Agregar imágenes" : "Imágenes" ?></label>
                <input id="imagenes" class="input-archivo" type="file" name="imagenes[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple <?= $contenidoEditar ? "" : "required" ?>>
                <small>Hasta 15 imágenes en total. JPG, PNG, GIF o WEBP; máximo 8 MB por archivo.</small>
                <label for="descripcion">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="8" required><?= h($contenidoEditar["descripcion"] ?? "") ?></textarea>
                <div class="acciones-formulario">
                    <a class="boton boton-secundario" href="mi_cuenta.php?tab=productos">Cancelar</a>
                    <button class="boton" type="submit">Guardar producto</button>
                </div>
            </form>
        </section>
    <?php else: ?>
        <?php if (!$contenidos): ?>
            <section class="estado-vacio"><div class="vacio-icono" aria-hidden="true">＋</div><h2><?= $esAdmin ? "Todavía no hay productos" : "Todavía no has publicado contenidos" ?></h2><p>Cuando publiques tu primer producto, aparecerá aquí para que puedas editarlo o eliminarlo.</p></section>
        <?php else: ?>
            <div class="rejilla-contenidos">
                <?php foreach ($contenidos as $item): ?>
                    <div class="contenedor-tarjeta">
                        <a class="tarjeta-contenido" href="index.php?id=<?= (int)$item["id"] ?>">
                            <?php if ($item["portada"]): ?><img class="portada-tarjeta" src="uploads/<?= rawurlencode(basename($item["portada"])) ?>" alt="<?= h($item["titulo"]) ?>"><?php else: ?><div class="portada-sin-imagen">Sin imagen</div><?php endif; ?>
                            <div class="tarjeta-cuerpo"><h2><?= h($item["titulo"]) ?></h2><strong class="precio-producto"><?= number_format((float)$item["precio"],2,",",".") ?></strong><?php if ($esAdmin): ?><span class="tarjeta-pie">Vendedor: <?= h($item["autor"] ?? "Sin vendedor") ?></span><?php endif; ?></div>
                        </a>
                        <div class="acciones-tarjeta">
                            <a class="boton boton-secundario" href="mi_cuenta.php?tab=productos&editar=<?= (int)$item["id"] ?>">Editar</a>
                            <form method="POST" onsubmit="return confirm('¿Eliminar este contenido y sus imágenes? Esta acción no se puede deshacer.');">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                                <input type="hidden" name="accion" value="eliminar_contenido">
                                <input type="hidden" name="contenido_id" value="<?= (int)$item["id"] ?>">
                                <button class="boton boton-peligro" type="submit">Eliminar</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    <?php else: $integrado = true; $_GET["tab"] = $tabActividad; require __DIR__ . "/cuenta_actividad.php"; endif; ?>
</main>
<footer class="site-footer"><span>&copy; <?= date("Y") ?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer>
</body>
</html>