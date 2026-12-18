<?php
/**
 * Edita o desactiva un dato académico.
 * La fecha de registro (`Date`) no se modifica al editar: es la fecha de creación.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalogs.php';

require_login();

$key = input('catalog');
$back = 'PHP/Academic_Consultation.php' . ($key !== '' ? '?Consult_Data=' . rawurlencode($key) : '');
require_post_with_csrf($back);

$catalog = catalog($key);
$id = input('id');
$action = input('action');

if ($catalog === null || !ctype_digit($id) || !in_array($action, ['edit', 'delete'], true)) {
    flash('error', 'Solicitud no válida.');
    redirect('PHP/Academic_Consultation.php');
}

$exists = db_one("SELECT 1 AS ok FROM `{$catalog['table']}` WHERE `{$catalog['pk']}` = ? AND Status = 'Active'", [$id]);
if ($exists === null) {
    flash('error', 'El registro no existe o ya fue desactivado.');
    redirect($back);
}

if ($action === 'delete') {
    try {
        db_run("UPDATE `{$catalog['table']}` SET Status = 'Inactive' WHERE `{$catalog['pk']}` = ?", [$id]);
    } catch (Throwable $error) {
        fail($error, 'No se pudo eliminar el registro.', $back);
    }
    flash('success', ucfirst($catalog['singular']) . ': registro eliminado.');
    redirect($back);
}

[$values, $errors] = catalog_input($catalog);
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    $assignments = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($values)));
    db_run(
        "UPDATE `{$catalog['table']}` SET $assignments WHERE `{$catalog['pk']}` = ?",
        [...array_values($values), $id]
    );
} catch (Throwable $error) {
    fail($error, 'No se pudieron guardar los cambios.', $back);
}

flash('success', ucfirst($catalog['singular']) . ': cambios guardados.');
redirect($back);
