<?php
// Enrutador para el servidor de desarrollo: php -S 127.0.0.1:8080 router.php
// Bloquea lo mismo que .htaccess en Apache.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
if (preg_match('#(^|/)\.|^/(includes|database|docs|tests|storage|vendor)(/|$)|\.(sql|md|sh|json|lock)$#', $path)) {
    http_response_code(404);
    exit('No encontrado');
}
if ($path === '/') {
    header('Location: /Login.php');
    exit;
}
return false;
