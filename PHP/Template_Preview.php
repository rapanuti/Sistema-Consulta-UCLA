<?php
/** Vista previa de una versión de diseño con datos de ejemplo (dibujada por el servidor, como el PDF). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/diploma.php';

require_login();

$id = (string) ($_GET['template'] ?? '');
$template = ctype_digit($id) ? db_one('SELECT * FROM certificate_templates WHERE id = ?', [$id]) : null;
$cohort = null;
if ($template !== null && $template['cohort_id'] !== null) {
    $cohort = find_cohort((string) $template['cohort_id']);
    if ($cohort === null) {
        $template = null;
    }
} elseif ($template !== null && $template['organization_id'] !== null) {
    $visible = visible_organization_ids();
    if ($visible !== null && !in_array((int) $template['organization_id'], $visible, true)) {
        $template = null;
    }
}
if ($template === null) {
    error_page(404, 'La plantilla no existe o no pertenece a sus organizaciones.');
}

$signers = [];
if ($cohort !== null) {
    foreach (cohort_signer_slots((int) $cohort['id']) as $slot => $s) {
        $signers[$slot] = [
            'name' => $s['full_name'],
            'title' => $s['display_title'] ?? $s['position_title'],
            'image' => $s['signature_path'] ? url('PHP/File.php?signer=' . $s['id']) : null,
        ];
    }
}
$html = render_diploma(
    json_decode($template['layout'], true),
    $template['page_size'],
    $template['orientation'],
    diploma_sample_data($cohort),
    [
        'background' => $template['background_path'] ? url('PHP/File.php?template=' . $template['id']) : null,
        'logos' => logo_urls($cohort, $template['organization_id'] !== null ? (int) $template['organization_id'] : null),
        'signers' => $signers,
    ]
);
[$w, $h] = page_dimensions($template['page_size'], $template['orientation']);
header('X-Robots-Tag: noindex');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Vista previa · <?= e($template['name']) ?> v<?= (int) $template['version'] ?></title>
    <link rel="stylesheet" href="<?= e(url('CSS/diploma.css')) ?>">
    <style>@page { size: <?= $w ?>mm <?= $h ?>mm; margin: 0; }</style>
</head>
<body class="diploma-print">
    <?= $html ?>
</body>
</html>
