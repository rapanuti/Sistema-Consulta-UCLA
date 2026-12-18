<?php
// Enrutador para el servidor de desarrollo: php -S 127.0.0.1:8080 router.php
// Bloquea lo mismo que .htaccess en Apache y muestra la pantalla de error del sistema.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($path === '/') {
    header('Location: /Login.php');
    exit;
}
$blocked = preg_match('#(^|/)\.|^/(includes|database|docs|tests|storage|vendor)(/|$)|\.(sql|md|sh|json|lock)$#', $path);
$file = __DIR__ . $path;
if ($blocked || !is_file($file)) {
    require __DIR__ . '/includes/bootstrap.php';
    error_page(404);
}
return false;
