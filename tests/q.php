<?php
// Ayuda de las pruebas: ejecuta una consulta con la configuración de .env e imprime el primer valor.
// Uso: php tests/q.php "SELECT ..." [param1 param2 ...]
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../includes/bootstrap.php';

$row = db_one($argv[1], array_slice($argv, 2));
echo $row === null ? '' : (string) array_values($row)[0];
