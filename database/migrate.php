<?php
/**
 * Aplica, en orden, las migraciones de database/migrations/*.sql que aún no se aplicaron.
 * Uso: php database/migrate.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/bootstrap.php';

$db = db();
$db->query(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(190) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
);

$applied = array_column(db_all('SELECT migration FROM schema_migrations'), 'migration');
$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files, SORT_STRING);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    echo "Aplicando {$name}… ";
    $db->multi_query((string) file_get_contents($file));
    do {
        if ($result = $db->store_result()) {
            $result->free();
        }
    } while ($db->more_results() && $db->next_result());
    db_run('INSERT INTO schema_migrations (migration) VALUES (?)', [$name]);
    echo "listo\n";
    $count++;
}

echo $count === 0 ? "No hay migraciones pendientes.\n" : "Migraciones aplicadas: $count\n";
