<?php
/**
 * Redimensiona imágenes para el catálogo y las comprime conservando formato y nombre.
 * Solo sustituye el original cuando el archivo resultante ocupa menos espacio.
 * Requiere GD.
 */
function optimizarImagen($origen, $destino, $mime, $maxLado = 1200) {
    if (!extension_loaded("gd") || !is_file($origen)) return false;
    $info = @getimagesize($origen);
    if (!$info || empty($info[0]) || empty($info[1])) return false;

    $ancho = (int)$info[0];
    $alto = (int)$info[1];
    $escala = min(1, $maxLado / max($ancho, $alto));
    $nuevoAncho = max(1, (int)round($ancho * $escala));
    $nuevoAlto = max(1, (int)round($alto * $escala));

    switch ($mime) {
        case "image/jpeg": $imagen = @imagecreatefromjpeg($origen); break;
        case "image/png": $imagen = @imagecreatefrompng($origen); break;
        case "image/webp": $imagen = function_exists("imagecreatefromwebp") ? @imagecreatefromwebp($origen) : false; break;
        default: return false;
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
    if ($mime === "image/jpeg") $ok = imagejpeg($salida, $temporal, 75);
    elseif ($mime === "image/png") $ok = imagepng($salida, $temporal, 9);
    elseif ($mime === "image/webp" && function_exists("imagewebp")) $ok = imagewebp($salida, $temporal, 75);
    imagedestroy($salida);
    imagedestroy($imagen);

    if (!$ok || !is_file($temporal)) {
        if (is_file($temporal)) @unlink($temporal);
        return false;
    }
    if (filesize($temporal) >= filesize($origen)) {
        @unlink($temporal);
        return false;
    }
    if (!@rename($temporal, $destino)) {
        @unlink($temporal);
        return false;
    }
    return true;
}
