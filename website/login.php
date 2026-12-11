<?php
session_start();
require_once "conexion.php";

function destinoSeguro($destino) {
    $destino = (string)$destino;
    // Solo se permite volver al detalle de un producto del catálogo.
    if (preg_match('/^index\.php\?id=[1-9][0-9]*(?:#interes)?$/', $destino)) {
        return $destino;
    }
    return "mi_cuenta.php";
}

$destinoRetorno = destinoSeguro($_POST["return"] ?? $_GET["return"] ?? "");

if (isset($_SESSION["usuario_id"], $_SESSION["usuario"])) {
    header("Location: " . $destinoRetorno);
    exit;
}

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }

$error = "";
$usuario = "";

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

    $consulta = $conexion->prepare(
        "SELECT id, usuario, password, rol FROM usuarios WHERE usuario = ? LIMIT 1"
    );
    $consulta->execute([$usuario]);
    $datos = $consulta->fetch(PDO::FETCH_ASSOC);

    if ($datos && password_verify($password, $datos["password"])) {
        session_regenerate_id(true);
        $_SESSION["usuario_id"] = (int)$datos["id"];
        $_SESSION["usuario"] = $datos["usuario"];
        $_SESSION["rol"] = $datos["rol"];
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        header("Location: " . $destinoRetorno);
        exit;
    }

    $error = "Usuario o contraseña incorrectos.";
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesión - Galantis Shop</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body class="login-body">
<section class="login-container">
    <a class="enlace-volver" href="index.php">← Volver al catálogo</a>
    <h1>Galantis Shop</h1>
    <p>Inicia sesión para gestionar tus productos.</p>
    <?php if ($error !== ""): ?><div class="error"><?= h($error) ?></div><?php endif; ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
        <input type="hidden" name="return" value="<?= h($destinoRetorno) ?>">
        <label for="usuario">Usuario</label>
        <input id="usuario" type="text" name="usuario" required maxlength="50" autocomplete="username" value="<?= h($usuario) ?>">
        <label for="password">Contraseña</label>
        <input id="password" type="password" name="password" required autocomplete="current-password">
        <button type="submit">Iniciar sesión</button>
    </form>
    <p class="texto-alternativo">¿Todavía no tienes cuenta? <a href="registro.php">Regístrate</a>.</p>
</section>
<footer class="site-footer"><span>&copy; <?= date("Y") ?> Galantis Shop</span></footer>
</body>
</html>