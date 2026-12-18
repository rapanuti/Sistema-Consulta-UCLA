<?php
/**
 * Pantallas de error con el diseño del sistema, y el manejador de fallos inesperados.
 * No usa la base de datos: debe funcionar aunque la base sea lo que falló.
 */

declare(strict_types=1);

const ERROR_PAGES = [
    400 => ['bx-error', 'Solicitud no válida', 'La dirección o el formulario llegaron incompletos o con datos que no se entienden.'],
    403 => ['bx-lock-alt', 'No tiene permiso', 'Su usuario no tiene acceso a esta página. Si cree que debería tenerlo, pídalo al administrador de su organización.'],
    404 => ['bx-search-alt', 'Página no encontrada', 'La dirección no existe o cambió. Revise que esté bien escrita.'],
    405 => ['bx-error', 'Acción no permitida', 'Esta página no se puede usar de esa manera.'],
    429 => ['bx-time-five', 'Demasiadas consultas', 'Hizo muchas consultas en poco tiempo. Espere unos minutos y vuelva a intentarlo.'],
    500 => ['bx-wrench', 'Algo salió mal', 'Ocurrió un error inesperado y no se completó la acción. Ya quedó registrado. Si se repite, avise al administrador con el código de referencia.'],
    503 => ['bx-cog', 'Sistema en mantenimiento', 'Estamos haciendo trabajos de mantenimiento. Vuelva a intentarlo en unos minutos.'],
];

/** Archivo que activa el modo mantenimiento (ver database/maintenance.php). */
function maintenance_flag(): string
{
    return APP_ROOT . '/storage/maintenance.flag';
}

/** Muestra una pantalla de error y termina. Descarta lo que la página ya hubiera escrito. */
function error_page(int $status, ?string $message = null, ?string $reference = null): never
{
    $status = isset(ERROR_PAGES[$status]) ? $status : 500;
    [$icon, $title, $text] = ERROR_PAGES[$status];
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header_remove('Content-Disposition');
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        if ($status === 503) {
            header('Retry-After: 600');
        }
    }
    $loggedIn = session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['Id_User']);
    $h = fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title><?= $h($title) ?> · UCLA</title>
    <link rel="stylesheet" href="<?= $h(url('bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css">
    <link rel="stylesheet" href="<?= $h(url('CSS/public.css')) ?>">
</head>
<body class="public">
    <main class="container py-5">
        <div class="public-card error-card mx-auto text-center">
            <img src="<?= $h(url('Images/logo_UCLA.png')) ?>" alt="UCLA" height="56" class="mb-3">
            <div class="error-icon error-<?= $status ?>"><i class="bx <?= $h($icon) ?>"></i></div>
            <p class="error-status mb-1">Error <?= $status ?></p>
            <h1 class="h3 mb-2"><?= $h($title) ?></h1>
            <p class="text-muted mb-4"><?= $h($message ?? $text) ?></p>
<?php if ($reference !== null): ?>
            <p class="small mb-4">Código de referencia: <code class="user-select-all"><?= $h($reference) ?></code></p>
<?php endif; ?>
<?php if ($status !== 503): ?>
            <div class="d-flex flex-wrap gap-2 justify-content-center">
<?php if ($loggedIn): ?>
                <a class="btn btn-primary" href="<?= $h(url('PHP/Dashboard.php')) ?>">Ir al inicio</a>
<?php else: ?>
                <a class="btn btn-primary" href="<?= $h(url('Login.php')) ?>">Iniciar sesión</a>
<?php endif; ?>
                <a class="btn btn-light" href="<?= $h(url('Verify.php')) ?>">Verificar un diploma</a>
            </div>
<?php endif; ?>
        </div>
    </main>
</body>
</html>
<?php
    exit;
}

/** Registra un fallo con un código corto para encontrarlo en el log, y muestra la pantalla 500. */
function handle_unexpected(Throwable $error): never
{
    $reference = strtoupper(bin2hex(random_bytes(4)));
    error_log(sprintf('[ucla] ref %s %s: %s @ %s:%d', $reference, $error::class, $error->getMessage(), $error->getFile(), $error->getLine()));
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $error . PHP_EOL);
        exit(1);
    }
    $debug = getenv('APP_DEBUG') === '1' ? $error::class . ': ' . $error->getMessage() . ' (' . basename($error->getFile()) . ':' . $error->getLine() . ')' : null;
    error_page(500, $debug, $reference);
}

if (PHP_SAPI !== 'cli') {
    // Lo que una página escribe queda en un búfer hasta el final: si falla a mitad, se muestra solo la pantalla de error.
    ob_start();
    set_exception_handler('handle_unexpected');
    register_shutdown_function(static function (): void {
        $last = error_get_last();
        if ($last !== null && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            handle_unexpected(new ErrorException($last['message'], 0, $last['type'], $last['file'], $last['line']));
        }
    });
}
