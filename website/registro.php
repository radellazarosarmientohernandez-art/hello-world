<?php
session_start();
require_once "conexion.php";
require_once "imagen_utils.php";

if (isset($_SESSION["usuario_id"], $_SESSION["usuario"])) {
    header("Location: mi_cuenta.php");
    exit;
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

$error = "";
$usuario = "";
$telefono = "";
$nombre = "";
$correo = "";
$direccion = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        http_response_code(403);
        exit("Formulario caducado. Recarga la página.");
    }

    $usuario = strtolower(trim($_POST["usuario"] ?? ""));
    $password = $_POST["password"] ?? "";
    $telefono = trim($_POST["telefono"] ?? "");
    $nombre = trim($_POST["nombre_completo"] ?? "");
    $correo = trim($_POST["correo"] ?? "");
    $direccion = trim($_POST["direccion"] ?? "");

    if (!preg_match('/^[a-z0-9._-]{3,50}$/D', $usuario)) {
        $error = "El usuario debe tener entre 3 y 50 caracteres: solo letras minúsculas sin acentos, números, punto, guion o guion bajo.";
    } elseif (strlen($password) < 8) {
        $error = "La contraseña debe tener al menos 8 caracteres.";
    } elseif ($telefono === "" || !preg_match('/^[0-9+(). \-]{7,30}$/D', $telefono)) {
        $error = "Introduce un número de teléfono válido.";
    } elseif ($correo !== "" && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = "El correo electrónico no tiene un formato válido.";
    } else {
        $foto = null;
        if (isset($_FILES["foto_perfil"]) && $_FILES["foto_perfil"]["error"] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES["foto_perfil"];
            $mime = "";
            if ($f["error"] !== UPLOAD_ERR_OK || $f["size"] > 3 * 1024 * 1024) {
                $error = "La foto de perfil no debe superar los 3 MB.";
            } else {
                $fi = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($fi, $f["tmp_name"]);
                finfo_close($fi);
                $extensiones = ["image/jpeg"=>"jpg", "image/png"=>"png", "image/webp"=>"webp"];
                if (!isset($extensiones[$mime])) {
                    $error = "La foto de perfil debe ser JPG, PNG o WEBP.";
                } else {
                    $directorio = __DIR__ . "/uploads/perfiles";
                    if (!is_dir($directorio)) {
                        mkdir($directorio, 0755, true);
                    }
                    $foto = bin2hex(random_bytes(16)) . "." . $extensiones[$mime];
                    $rutaFoto = $directorio . "/" . $foto;
                    if (!optimizarImagen($f["tmp_name"], $rutaFoto, $mime) && !move_uploaded_file($f["tmp_name"], $rutaFoto)) {
                        $foto = null;
                        $error = "No se pudo guardar la foto de perfil.";
                    }
                }
            }
        }

        if ($error === "") {
            try {
                $consulta = $conexion->prepare("SELECT id FROM usuarios WHERE usuario = ? LIMIT 1");
                $consulta->execute([$usuario]);
                if ($consulta->fetchColumn()) {
                    $error = "Ese nombre de usuario ya está registrado.";
                } else {
                    $insertar = $conexion->prepare(
                        "INSERT INTO usuarios (usuario, password, rol, telefono, nombre_completo, foto_perfil, correo, direccion)
                         VALUES (?, ?, 'miembro', ?, ?, ?, ?, ?)"
                    );
                    $insertar->execute([
                        $usuario,
                        password_hash($password, PASSWORD_DEFAULT),
                        $telefono,
                        $nombre !== "" ? $nombre : null,
                        $foto,
                        $correo !== "" ? $correo : null,
                        $direccion !== "" ? $direccion : null
                    ]);
                    session_regenerate_id(true);
                    $_SESSION["usuario_id"] = (int)$conexion->lastInsertId();
                    $_SESSION["usuario"] = $usuario;
                    $_SESSION["rol"] = "miembro";
                    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
                    header("Location: mi_cuenta.php?bienvenida=1");
                    exit;
                }
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $error = "No se pudo completar el registro. Comprueba los datos e inténtalo de nuevo.";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Crear cuenta - Galantis Shop</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body class="login-body">
<section class="login-container registro-container">
    <a class="enlace-volver" href="index.php">← Volver al catálogo</a>
    <h1>Crear una cuenta</h1>
    <p>Regístrate para publicar y administrar tus propios productos.</p>
    <?php if ($error !== ""): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <form method="POST" enctype="multipart/form-data" class="form-cuenta">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">

        <div class="campo-registro">
            <label for="usuario">Nombre de usuario <span class="campo-obligatorio">Obligatorio</span></label>
            <input id="usuario" name="usuario" type="text" maxlength="50" pattern="[a-z0-9._-]{3,50}" autocomplete="username" required value="<?= h($usuario) ?>" placeholder="Ej. usuario123">
            <small>En minúsculas, sin acentos ni espacios. Se permiten números, punto, guion y guion bajo.</small>
        </div>

        <div class="campo-registro">
            <label for="password">Contraseña <span class="campo-obligatorio">Obligatoria</span></label>
            <input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required placeholder="Mínimo 8 caracteres">
            <small>Utiliza al menos 8 caracteres.</small>
        </div>

        <div class="campo-registro">
            <label for="telefono">Número de teléfono <span class="campo-obligatorio">Obligatorio</span></label>
            <input id="telefono" name="telefono" type="tel" maxlength="30" autocomplete="tel" required value="<?= h($telefono) ?>" placeholder="Tu número de contacto">
        </div>

        <div class="separador-formulario">Información adicional <span>Opcional</span></div>

        <div class="campo-registro">
            <label for="nombre_completo">Nombre completo</label>
            <input id="nombre_completo" name="nombre_completo" type="text" maxlength="150" autocomplete="name" value="<?= h($nombre) ?>" placeholder="Nombre y apellidos">
        </div>

        <div class="campo-registro">
            <label for="correo">Correo electrónico</label>
            <input id="correo" name="correo" type="email" maxlength="190" autocomplete="email" value="<?= h($correo) ?>" placeholder="correo@ejemplo.com">
        </div>

        <div class="campo-registro campo-registro-ancho">
            <label for="direccion">Dirección particular</label>
            <input id="direccion" name="direccion" type="text" maxlength="255" autocomplete="street-address" value="<?= h($direccion) ?>" placeholder="Dirección (opcional)">
        </div>

        <div class="campo-registro campo-registro-ancho">
            <label for="foto_perfil">Foto de perfil</label>
            <input id="foto_perfil" class="input-archivo" name="foto_perfil" type="file" accept="image/jpeg,image/png,image/webp">
            <small>Formatos admitidos: JPG, PNG o WEBP. Tamaño máximo: 3 MB.</small>
        </div>

        <div class="campo-registro campo-registro-ancho">
            <button type="submit">Crear mi cuenta</button>
        </div>
    </form>
    <p class="texto-alternativo">¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a>.</p>
</section>
<footer class="site-footer"><span>&copy; <?= date("Y") ?> Galantis Shop</span><span>Autor: Radel Lázaro Sarmiento Hernández</span></footer>
</body>
</html>