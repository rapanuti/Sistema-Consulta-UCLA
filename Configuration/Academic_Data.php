<?php
/** Registra un dato académico (cualquier catálogo de includes/catalogs.php). */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalogs.php';

require_login();

$key = input('Register_Type');
$back = 'PHP/Academic_Data.php' . ($key !== '' ? '?Register_Type=' . rawurlencode($key) : '');
require_post_with_csrf($back);

$catalog = catalog($key);
if ($catalog === null) {
    flash('error', 'Seleccione qué tipo de dato desea registrar.');
    redirect('PHP/Academic_Data.php');
}

[$values, $errors] = catalog_input($catalog);
if ($errors) {
    flash('error', implode(' ', $errors));
    redirect($back);
}

try {
    with_transaction(function () use ($catalog, $values): void {
        $columns = array_keys($values);
        $sql = sprintf(
            'INSERT INTO `%s` (%s, `Date`, `Status`) VALUES (%s, CURDATE(), \'Active\')',
            $catalog['table'],
            implode(', ', array_map(fn ($c) => "`$c`", $columns)),
            implode(', ', array_fill(0, count($columns), '?'))
        );
        db_run($sql, array_values($values));
        audit('create', $catalog['table'], db()->insert_id, null, $values);
    });
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el registro.', $back);
}

flash('success', ucfirst($catalog['singular']) . ': registro guardado.');
redirect($back);
