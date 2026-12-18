<?php
/** Cómo quedará el diploma de un borrador (para revisar o avalar antes de emitir). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/issuance.php';

if (!is_logged_in() || (!is_staff() && !partner_roles((int) $_SESSION['Id_User']))) {
    redirect('Login.php');
}
$draft = find_draft_for_user((string) ($_GET['draft'] ?? ''));
if ($draft === null) {
    error_page(404, 'El diploma no existe o no le corresponde revisarlo.');
}
$template = db_one('SELECT page_size, orientation FROM certificate_templates WHERE id = ?', [$draft['template_id']]);
[$w, $h] = page_dimensions($template['page_size'], $template['orientation']);
header('X-Robots-Tag: noindex');
header('Cache-Control: private, no-store');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Diploma por emitir · <?= e(DRAFT_STATUSES[$draft['status']]) ?></title>
    <link rel="stylesheet" href="<?= e(url('CSS/diploma.css')) ?>">
    <style>@page { size: <?= $w ?>mm <?= $h ?>mm; margin: 0; }</style>
</head>
<body class="diploma-print">
    <?= draft_html($draft) ?>
</body>
</html>
