<?php
session_start();
require_once "conexion.php";
require_once "imagen_utils.php";

if (!isset($_SESSION["usuario_id"], $_SESSION["usuario"]) || ($_SESSION["rol"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Acceso exclusivo para administradores.");
}
if ($_SERVER["REQUEST_METHOD"] !== "POST" || !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"] ?? "")) {
    http_response_code(403);
    exit("Solicitud no válida. Vuelve al panel e inténtalo de nuevo.");
}

$consulta = $conexion->query("SELECT DISTINCT imagen FROM contenido_imagenes");
$nombres = $consulta->fetchAll(PDO::FETCH_COLUMN);
$procesadas = 0;
$omitidas = 0;
$antes = 0;
$despues = 0;
$directorio = __DIR__ . "/uploads/";

foreach ($nombres as $nombre) {
    $archivo = basename((string)$nombre);
    if ($archivo === "" || $archivo !== (string)$nombre) { $omitidas++; continue; }
    $ruta = $directorio . $archivo;
    if (!is_file($ruta)) { $omitidas++; continue; }

    $antes += (int)filesize($ruta);
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $ruta);
    finfo_close($finfo);

    if (optimizarImagen($ruta, $ruta, $mime)) {
        $procesadas++;
    } else {
        $omitidas++;
    }
    $despues += (int)filesize($ruta);
}

$ahorro = max(0, $antes - $despues);
$porcentaje = $antes > 0 ? round(($ahorro / $antes) * 100, 1) : 0;
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, "UTF-8"); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Optimización de imágenes</title>
<link rel="stylesheet" href="styles/estilos.css">
</head>
<body>
<main class="pagina">
<section class="panel-formulario">
<h1>Optimización de imágenes completada</h1>
<p>Imágenes optimizadas: <strong><?= $procesadas ?></strong></p>
<p>Imágenes omitidas o que ya estaban optimizadas: <strong><?= $omitidas ?></strong></p>
<p>Tamaño antes: <strong><?= number_format($antes / 1048576, 2) ?> MB</strong></p>
<p>Tamaño después: <strong><?= number_format($despues / 1048576, 2) ?> MB</strong></p>
<p>Espacio ahorrado: <strong><?= number_format($ahorro / 1048576, 2) ?> MB (<?= $porcentaje ?> %)</strong></p>
<p>Se conservaron los nombres de los archivos y las referencias de la base de datos.</p>
<a class="boton" href="mi_cuenta.php">Volver a mi cuenta</a>
</section>
</main>
</body>
</html>
