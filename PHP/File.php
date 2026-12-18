<?php
/**
 * Entrega imágenes guardadas (firmas) solo a usuarios con sesión.
 *   PHP/File.php?signer=ID
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/uploads.php';

if (!is_logged_in() || !is_staff()) {
    http_response_code(403);
    exit;
}

$signer = $_GET['signer'] ?? '';
if (is_string($signer) && ctype_digit($signer)) {
    $row = db_one('SELECT signature_path FROM signers WHERE id = ?', [$signer]);
    if ($row !== null && $row['signature_path'] !== null) {
        send_stored_file($row['signature_path']);
    }
}
http_response_code(404);
