<?php
/** Descarga del PDF de un diploma emitido (personal de la organización o usuarios de la aliada). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/issuance.php';

if (!is_logged_in() || (!is_staff() && !partner_roles((int) $_SESSION['Id_User']))) {
    http_response_code(403);
    exit;
}
$certificate = find_certificate_for_user((string) ($_GET['id'] ?? ''));
if ($certificate === null || $certificate['pdf_path'] === null) {
    http_response_code(404);
    exit('Diploma no encontrado.');
}
$path = storage_root() . '/' . $certificate['pdf_path'];
// El archivo debe ser el mismo que se emitió: se compara con su huella.
if (!is_file($path) || !hash_equals((string) $certificate['pdf_sha256'], hash_file('sha256', $path))) {
    error_log('[ucla] PDF ausente o alterado: certificado ' . $certificate['id']);
    http_response_code(500);
    exit('El archivo del diploma no coincide con el emitido. Avise al administrador.');
}
header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="diploma-' . $certificate['verification_code'] . '.pdf"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
