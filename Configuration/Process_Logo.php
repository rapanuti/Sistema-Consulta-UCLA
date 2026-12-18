<?php
/**
 * Sube o quita el logo de la UCLA, de una organización o de una aliada.
 * El archivo anterior no se borra: los diplomas emitidos lo citan en su snapshot.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/uploads.php';

$back = 'PHP/Logos.php';
require_login();
require_post_with_csrf($back);

const LOGO_TABLES = ['institution' => 'institutions', 'organization' => 'organizations', 'partner' => 'partners'];
const LOGO_MAX_BYTES = 2 * 1024 * 1024;

$kind = input('kind');
$id = input('id');
$action = input('action');
if (!isset(LOGO_TABLES[$kind]) || !ctype_digit($id) || !in_array($action, ['upload', 'remove'], true)) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}
$table = LOGO_TABLES[$kind];
$row = db_one("SELECT id, logo_path FROM $table WHERE id = ?", [$id]);
$allowed = match ($kind) {
    'organization' => $row !== null && can_write_organization((int) $id),
    default => is_institution_admin(),
};
if ($row === null || !$allowed) {
    flash('error', 'No tiene permiso para cambiar este logo.');
    redirect($back);
}

$path = null;
if ($action === 'upload') {
    if (!upload_present('logo')) {
        flash('error', 'Elija la imagen del logo (PNG o JPG).');
        redirect($back);
    }
    [$image, $uploadError] = store_image('logo', 'logos', LOGO_MAX_BYTES);
    if ($uploadError !== null) {
        flash('error', $uploadError);
        redirect($back);
    }
    $path = $image['path'];
}

try {
    with_transaction(function () use ($table, $kind, $id, $row, $path): void {
        db_run("UPDATE $table SET logo_path = ? WHERE id = ?", [$path, $id]);
        audit($path === null ? 'remove_logo' : 'update_logo', $table, (int) $id, ['logo_path' => $row['logo_path']], ['logo_path' => $path]);
    });
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el logo.', $back);
}

flash('success', $path === null ? 'Logo quitado. Los diplomas nuevos saldrán sin él.' : 'Logo guardado. Ya aparece en las vistas previas y en los diplomas que se emitan.');
redirect($back);
