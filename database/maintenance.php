<?php
/**
 * Modo mantenimiento: mientras está activo, toda página web responde 503 con un aviso.
 *   php database/maintenance.php on ["Mensaje para los usuarios"]
 *   php database/maintenance.php off
 *   php database/maintenance.php status
 * Úselo antes de migrar o restaurar la base en un servidor con usuarios.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';

$flag = maintenance_flag();
switch ($argv[1] ?? 'status') {
    case 'on':
        if (!is_dir(dirname($flag))) {
            mkdir(dirname($flag), 0750, true);
        }
        file_put_contents($flag, trim(implode(' ', array_slice($argv, 2))));
        echo "Mantenimiento activado: el sitio muestra el aviso.\n";
        break;
    case 'off':
        is_file($flag) && unlink($flag);
        echo "Mantenimiento desactivado: el sitio vuelve a funcionar.\n";
        break;
    case 'status':
        echo is_file($flag) ? "Activo.\n" : "Inactivo.\n";
        break;
    default:
        fwrite(STDERR, "Uso: php database/maintenance.php on [mensaje] | off | status\n");
        exit(2);
}
