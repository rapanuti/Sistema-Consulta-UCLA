<?php
/**
 * Imágenes subidas (firmas, logos). Se guardan en storage/, que el servidor web no publica,
 * y se entregan por PHP/File.php a usuarios con sesión.
 *
 * Cada imagen se vuelve a codificar como PNG (si está GD): así se descarta cualquier contenido
 * que no sea la imagen (metadatos, código incrustado) y se conserva la transparencia.
 */

declare(strict_types=1);

const UPLOAD_MAX_BYTES = 2 * 1024 * 1024;
const UPLOAD_MAX_SIDE = 4000;
const UPLOAD_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

function storage_root(): string
{
    return dirname(__DIR__) . '/storage';
}

/** ¿Se envió un archivo en este campo? */
function upload_present(string $field): bool
{
    return isset($_FILES[$field]) && is_array($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/**
 * Valida y guarda la imagen del campo $field en storage/$folder.
 * @return array{0: ?array{path: string, sha256: string}, 1: ?string} [archivo, error]
 */
function store_image(string $field, string $folder, int $maxBytes = UPLOAD_MAX_BYTES, bool $keepJpeg = false): array
{
    $maxLabel = round($maxBytes / 1024 / 1024) . ' MB';
    $file = $_FILES[$field] ?? null;
    if (!is_array($file) || !is_string($file['tmp_name'] ?? null)) {
        return [null, 'No se recibió la imagen.'];
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > $maxBytes) {
        return [null, "La imagen supera los $maxLabel."];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'No se pudo recibir la imagen. Intente de nuevo.'];
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $size = @getimagesize($file['tmp_name']);
    if (!isset(UPLOAD_TYPES[$mime]) || $size === false || !in_array($size['mime'], array_keys(UPLOAD_TYPES), true)) {
        return [null, 'La imagen debe ser PNG o JPG.'];
    }
    if ($size[0] > UPLOAD_MAX_SIDE || $size[1] > UPLOAD_MAX_SIDE || $size[0] < 20 || $size[1] < 20) {
        return [null, 'La imagen debe medir entre 20 y ' . UPLOAD_MAX_SIDE . ' píxeles por lado.'];
    }

    if (extension_loaded('gd')) {
        $image = $mime === 'image/png' ? @imagecreatefrompng($file['tmp_name']) : @imagecreatefromjpeg($file['tmp_name']);
        if ($image === false) {
            return [null, 'La imagen está dañada.'];
        }
        ob_start();
        if ($keepJpeg && $mime === 'image/jpeg') {
            // Fondos fotográficos: en PNG pesarían varias veces más.
            imagejpeg($image, null, 90);
            $extension = 'jpg';
        } else {
            imagesavealpha($image, true);
            imagepng($image, null, 6);
            $extension = 'png';
        }
        $bytes = (string) ob_get_clean();
    } else {
        $bytes = (string) file_get_contents($file['tmp_name']);
        $extension = UPLOAD_TYPES[$mime];
    }

    $sha = hash('sha256', $bytes);
    $relative = $folder . '/' . $sha . '.' . $extension;
    $target = storage_root() . '/' . $relative;
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true) && !is_dir(dirname($target))) {
        return [null, 'No se pudo guardar la imagen (carpeta storage).'];
    }
    // El nombre es su huella: si ya existe, es idéntica y no se reescribe.
    if (!is_file($target) && file_put_contents($target, $bytes, LOCK_EX) === false) {
        return [null, 'No se pudo guardar la imagen.'];
    }
    return [['path' => $relative, 'sha256' => $sha], null];
}

/** Envía un archivo de storage/ al navegador, sin caché pública. */
function send_stored_file(string $relative): never
{
    $path = realpath(storage_root() . '/' . $relative);
    $root = realpath(storage_root());
    if ($path === false || $root === false || !str_starts_with($path, $root . DIRECTORY_SEPARATOR) || !is_file($path)) {
        error_page(404);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    header('Content-Type: ' . (isset(UPLOAD_TYPES[$mime]) ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'");
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    readfile($path);
    exit;
}
