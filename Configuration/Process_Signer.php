<?php
/** Alta, edición y baja de firmantes (solo administradores de la UCLA). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/uploads.php';

require_admin();

$back = 'PHP/Signers.php';
require_post_with_csrf($back);

$id = input('id');
$action = match (input('action')) {
    'save' => $id === '' ? 'create' : 'edit',
    'delete' => 'delete',
    default => '',
};
if ($action === '' || ($action !== 'create' && !ctype_digit($id))) {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

$before = null;
if ($action !== 'create') {
    $before = db_one("SELECT * FROM signers WHERE id = ? AND status = 'active'", [$id]);
    if ($before === null) {
        flash('error', 'El firmante no existe o ya fue dado de baja.');
        redirect($back);
    }
}

if ($action === 'delete') {
    try {
        with_transaction(function () use ($id, $before): void {
            db_run("UPDATE signers SET status = 'inactive', updated_by = ? WHERE id = ?", [$_SESSION['Id_User'], $id]);
            audit('deactivate', 'signers', $id, $before, ['status' => 'inactive']);
        });
    } catch (Throwable $error) {
        fail($error, 'No se pudo dar de baja el firmante.', $back);
    }
    flash('success', 'Firmante dado de baja. Los diplomas ya emitidos conservan su firma.');
    redirect($back);
}

[$v, $person, $errors] = signer_input($action === 'create');

$image = null;
if (upload_present('signature')) {
    [$image, $uploadError] = store_image('signature', 'signatures');
    if ($uploadError !== null) {
        $errors[] = $uploadError;
    }
} elseif ($action === 'create') {
    $errors[] = 'Adjunte la imagen de la firma (PNG o JPG, idealmente con fondo transparente).';
}
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}
if ($image !== null) {
    $v['signature_path'] = $image['path'];
    $v['signature_sha256'] = $image['sha256'];
}

$notice = null;
try {
    with_transaction(function () use ($action, $v, $person, $id, $before, &$notice): void {
        if ($action === 'create') {
            [$personId, $notice] = find_or_create_person($person);
            $row = $v + ['person_id' => $personId, 'created_by' => $_SESSION['Id_User']];
            db_run(
                sprintf(
                    'INSERT INTO signers (%s) VALUES (%s)',
                    implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))),
                    implode(', ', array_fill(0, count($row), '?'))
                ),
                array_values($row)
            );
            audit('create', 'signers', db()->insert_id, null, $row);
            return;
        }
        db_run(
            'UPDATE signers SET ' . implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($v))) . ', updated_by = ? WHERE id = ?',
            [...array_values($v), $_SESSION['Id_User'], $id]
        );
        audit('update', 'signers', $id, array_intersect_key($before, $v), $v);
    });
} catch (mysqli_sql_exception $error) {
    if ($error->getCode() === 1062) {
        flash('error', 'Esa persona ya está registrada con ese cargo en el mismo banco de firmas.');
        redirect($back);
    }
    fail($error, 'No se pudo guardar el firmante.', $back);
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el firmante.', $back);
}

if ($notice !== null) {
    flash('info', $notice);
}
flash('success', $action === 'create' ? 'Firmante registrado.' : 'Cambios guardados.');
redirect($back);
