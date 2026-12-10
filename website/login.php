
<?php
session_start();

require_once "conexion.php";

if (isset($_SESSION['usuario'])) {
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $usuario = trim($_POST["usuario"] ?? "");
    $password = $_POST["password"] ?? "";

    $sql = "SELECT * FROM usuarios WHERE usuario = ? LIMIT 1";

    $consulta = $conexion->prepare($sql);
    $consulta->execute([$usuario]);

    $datos = $consulta->fetch();

    if ($datos && password_verify($password, $datos['password'])) {

        session_regenerate_id(true);

        $_SESSION['usuario'] = $datos['usuario'];
        $_SESSION['rol'] = $datos['rol'];

        header("Location: index.php");
        exit;

    } else {

        $error = "Usuario o contraseña incorrectos.";

    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Iniciar sesión</title>
<link rel="stylesheet" href="styles/estilos.css">
</head>

<body class="login-body">

<div class="login-container">

    <h1>Mi sitio web</h1>
    <p>Ingresa tus credenciales</p>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Usuario</label>
        <input type="text" name="usuario" required maxlength="50"
               autocomplete="username">

        <label>Contraseña</label>
        <input type="password" name="password" required
               autocomplete="current-password">

        <button type="submit">Ingresar</button>

    </form>

</div>

</body>
</html>
