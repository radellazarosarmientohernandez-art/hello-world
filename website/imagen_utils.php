<?php
/**
 * Redimensiona imágenes grandes y las comprime sin cambiar su formato ni nombre.
 * Requiere la extensión GD. Devuelve true si pudo generar el archivo optimizado.
 */
function optimizarImagen($origen, $destino, $mime, $maxLado = 1600) {
    if (!extension_loaded("gd") || !is_file($origen)) return false;

    $info = @getimagesize($origen);
    if (!$info || empty($info[0]) || empty($info[1])) return false;

    $ancho = (int)$info[0];
    $alto = (int)$info[1];
    if ($ancho > $maxLado || $alto > $maxLado) {
        $escala = min($maxLado / $ancho, $maxLado / $alto);
        $nuevoAncho = max(1, (int)round($ancho * $escala));
        $nuevoAlto = max(1, (int)round($alto * $escala));
    } else {
        $nuevoAncho = $ancho;
        $nuevoAlto = $alto;
    }

    switch ($mime) {
        case "image/jpeg": $imagen = @imagecreatefromjpeg($origen); break;
        case "image/png": $imagen = @imagecreatefrompng($origen); break;
        case "image/webp": $imagen = function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($origen) : false; break;
        default: return false; // GIF animado u otros formatos se conservan intactos.
    }
    if (!$imagen) return false;

    $salida = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    if (!$salida) { imagedestroy($imagen); return false; }

    if ($mime === "image/png" || $mime === "image/webp") {
        imagealphablending($salida, false);
        imagesavealpha($salida, true);
        $transparente = imagecolorallocatealpha($salida, 0, 0, 0, 127);
        imagefilledrectangle($salida, 0, 0, $nuevoAncho, $nuevoAlto, $transparente);
    }

    imagecopyresampled($salida, $imagen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
    $temporal = $destino . ".optimizado";
    $ok = false;
    if ($mime === "image/jpeg") $ok = imagejpeg($salida, $temporal, 82);
    elseif ($mime === "image/png") $ok = imagepng($salida, $temporal, 8);
    elseif ($mime === "image/webp" && function_exists("imagewebp")) $ok = imagewebp($salida, $temporal, 80);

    imagedestroy($salida);
    imagedestroy($imagen);

    if (!$ok || !is_file($temporal)) {
        if (is_file($temporal)) unlink($temporal);
        return false;
    }

    $bytesOriginales = filesize($origen);
    $bytesOptimizados = filesize($temporal);
    if ($bytesOptimizados >= $bytesOriginales && $nuevoAncho === $ancho && $nuevoAlto === $alto) {
        unlink($temporal);
        return false;
    }

    if (!@rename($temporal, $destino)) {
        if (is_file($temporal)) unlink($temporal);
        return false;
    }
    return true;
}
