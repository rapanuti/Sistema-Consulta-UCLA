<?php
/** Guarda la dirección pública del sistema (la del QR de los diplomas). Solo administradores de la UCLA. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/issuance.php';

require_admin();
$back = 'PHP/Settings.php';
require_post_with_csrf($back);

[$before, $source] = configured_public_base_url();
if ($source === 'env') {
    flash('error', 'La dirección la fija el servidor en .env (PUBLIC_BASE_URL); cámbiela allí.');
    redirect($back);
}
[$url, $error] = normalize_public_url(input('public_url'));
if ($error !== null) {
    flash('error', $error);
    redirect($back);
}
if ($url === $before) {
    flash('info', 'La dirección no cambió.');
    redirect($back);
}
$issued = (int) db_one('SELECT COUNT(*) AS n FROM certificates')['n'];
if ($issued > 0 && input('confirm_change') !== '1') {
    flash('error', "Ya hay $issued diploma(s) con la dirección anterior en su QR. Marque la confirmación para cambiarla.");
    redirect($back);
}
$institution = db_one('SELECT id FROM institutions ORDER BY id LIMIT 1');
if ($institution === null) {
    flash('error', 'Falta la institución principal: ejecute la importación inicial (database/import_legacy.php).');
    redirect($back);
}

try {
    with_transaction(function () use ($institution, $before, $url): void {
        db_run('UPDATE institutions SET verify_base_url = ? WHERE id = ?', [$url, $institution['id']]);
        audit('update_settings', 'institutions', $institution['id'], ['verify_base_url' => $before], ['verify_base_url' => $url]);
    });
} catch (Throwable $e) {
    fail($e, 'No se pudo guardar la dirección.', $back);
}

flash('success', 'Dirección pública guardada: ' . $url . (is_local_url($url) ? '. Es local: úsela solo para pruebas.' : '.'));
redirect($back);
