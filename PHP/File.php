<?php
/**
 * Entrega imágenes guardadas solo a usuarios con sesión.
 *   PHP/File.php?signer=ID | template=ID (fondo) | organization=ID | partner=ID | institution=ID (logos)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/uploads.php';

if (!is_logged_in() || !is_staff()) {
    http_response_code(403);
    exit;
}

$sources = [
    'template' => 'SELECT background_path AS path FROM certificate_templates WHERE id = ?',
    'organization' => 'SELECT logo_path AS path FROM organizations WHERE id = ?',
    'partner' => 'SELECT logo_path AS path FROM partners WHERE id = ?',
    'institution' => 'SELECT logo_path AS path FROM institutions WHERE id = ?',
];
foreach ($sources as $param => $sql) {
    $id = $_GET[$param] ?? '';
    if (is_string($id) && ctype_digit($id)) {
        $row = db_one($sql, [$id]);
        if ($row !== null && $row['path'] !== null) {
            send_stored_file($row['path']);
        }
        http_response_code(404);
        exit;
    }
}

$signer = $_GET['signer'] ?? '';
if (is_string($signer) && ctype_digit($signer)) {
    $row = db_one('SELECT signature_path FROM signers WHERE id = ?', [$signer]);
    if ($row !== null && $row['signature_path'] !== null) {
        send_stored_file($row['signature_path']);
    }
}
http_response_code(404);
