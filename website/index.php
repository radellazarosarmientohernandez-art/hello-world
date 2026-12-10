
<?php
session_start();

if (!isset($_SESSION['usuario'])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

$sql = "SELECT * FROM contenido ORDER BY id ASC LIMIT 1";
$consulta = $conexion->query($sql);
$contenido = $consulta->fetch();

if (!$contenido) {
    exit("No existe contenido publicado.");
}

$esAdmin = ($_SESSION['rol'] === 'admin');
?>

<!DOCTYPE html>
<html lang="es">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mi sitio web</title>
<link rel="stylesheet" href="styles/estilos.css">
</head>

<body>

<header class="header">

    <h2>Mi sitio web</h2>

    <div>
        Hola, <?= htmlspecialchars($_SESSION['usuario']) ?>

        <a href="cerrar_sesion.php" class="logout">
            Cerrar sesión
        </a>
    </div>

</header>

<main class="contenido">

    <img
        src="uploads/<?= rawurlencode(basename($contenido['imagen'])) ?>"
        alt="Imagen principal"
        class="imagen-principal"
    >

    <div class="descripcion">

        <?= nl2br(htmlspecialchars($contenido['descripcion'])) ?>

    </div>

    <?php if ($esAdmin): ?>

        <div class="administracion">

            <h2>Administrar contenido</h2>

            <p>
                Próximamente podrás cambiar la imagen y la descripción.
            </p>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
