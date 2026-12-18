<?php
/** Descarga del PDF de un diploma emitido (personal de la organización o usuarios de la aliada). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/issuance.php';

if (!is_logged_in() || (!is_staff() && !partner_roles((int) $_SESSION['Id_User']))) {
    error_page(403, 'Inicie sesión para descargar diplomas desde el panel. Para verificar uno, use su código o su QR.');
}
$certificate = find_certificate_for_user((string) ($_GET['id'] ?? ''));
if ($certificate === null || $certificate['pdf_path'] === null) {
    error_page(404, 'El diploma no existe o no le corresponde.');
}
send_certificate_pdf($certificate);
