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
$motivos = [];
$formatos = [];
$detalle = [];
$directorio = __DIR__ . "/uploads/";
$gdDisponible = extension_loaded("gd");

foreach ($nombres as $nombre) {
    $info = null;
    $archivo = basename((string)$nombre);
    if ($archivo === "" || $archivo !== (string)$nombre) {
        $omitidas++;
        $motivos["Nombre de archivo no válido"] = ($motivos["Nombre de archivo no válido"] ?? 0) + 1;
        continue;
    }
    $ruta = $directorio . $archivo;
    if (!is_file($ruta)) {
        $omitidas++;
        $motivos["Archivo no encontrado en uploads"] = ($motivos["Archivo no encontrado en uploads"] ?? 0) + 1;
        continue;
    }

    $bytesAntes = (int)filesize($ruta);
    $antes += $bytesAntes;
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $ruta);
    finfo_close($finfo);
    $formatos[$mime] = ($formatos[$mime] ?? 0) + 1;

    if (!$gdDisponible) {
        $motivo = "Extensión GD no disponible en PHP";
    } elseif (!in_array($mime, ["image/jpeg", "image/png", "image/webp"], true)) {
        $motivo = "Formato no compatible: " . $mime;
    } else {
        $info = @getimagesize($ruta);
        if (!$info) {
            $motivo = "No se pudieron leer las dimensiones";
        } else {
            $motivo = "No se pudo procesar con GD (permisos o funciones de imagen)";
            if (optimizarImagen($ruta, $ruta, $mime)) {
                $procesadas++;
                $despues += (int)filesize($ruta);
                $detalle[] = $archivo . ": " . $info[0] . "x" . $info[1] . ", optimizada correctamente.";
                continue;
            }
            $motivo = "La nueva versión no ocupó menos espacio; se conservó el original";
        }
    }

    $omitidas++;
    $motivos[$motivo] = ($motivos[$motivo] ?? 0) + 1;
    $despues += (int)filesize($ruta);
    $dimensiones = isset($info) && is_array($info) ? ((int)$info[0] . "x" . (int)$info[1]) : "desconocidas";
    $detalle[] = $archivo . ": " . $dimensiones . ". " . $motivo . ".";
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
<title>Diagnóstico y optimización de imágenes</title>
<link rel="stylesheet" href="styles/estilos.css?v=<?= filemtime(__DIR__ . "/styles/estilos.css") ?>">
</head>
<body>
<main class="pagina">
<section class="panel-formulario">
<h1>Diagnóstico y optimización de imágenes</h1>
<p>Extensión GD disponible: <strong><?= $gdDisponible ? "Sí" : "No" ?></strong></p>
<p>Imágenes optimizadas: <strong><?= $procesadas ?></strong></p>
<p>Imágenes no optimizadas: <strong><?= $omitidas ?></strong></p>
<h2>Motivos de omisión</h2>
<?php if ($motivos): ?>
<ul>
<?php foreach ($motivos as $motivo => $cantidad): ?>
<li><?= h($motivo) ?>: <strong><?= (int)$cantidad ?></strong></li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<p>No hubo omisiones.</p>
<?php endif; ?>
<h2>Detalle por imagen</h2>
<ul>
<?php foreach ($detalle as $linea): ?>
<li><?= h($linea) ?></li>
<?php endforeach; ?>
</ul>
<h2>Formatos encontrados</h2>
<ul>
<?php foreach ($formatos as $formato => $cantidad): ?>
<li><?= h($formato) ?>: <strong><?= (int)$cantidad ?></strong></li>
<?php endforeach; ?>
</ul>
<p>Tamaño antes: <strong><?= number_format($antes / 1048576, 2) ?> MB</strong></p>
<p>Tamaño después: <strong><?= number_format($despues / 1048576, 2) ?> MB</strong></p>
<p>Espacio ahorrado: <strong><?= number_format($ahorro / 1048576, 2) ?> MB (<?= $porcentaje ?> %)</strong></p>
<p>Los nombres de archivo y las referencias de la base de datos se conservan.</p>
<a class="boton" href="mi_cuenta.php">Volver a mi cuenta</a>
</section>
</main>
</body>
</html>
