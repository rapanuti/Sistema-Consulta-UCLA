<?php
// Enrutador para el servidor de desarrollo: php -S 127.0.0.1:8080 router.php
// Bloquea lo mismo que .htaccess en Apache y muestra la pantalla de error del sistema.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');
if ($path === '/') {
    header('Location: /Login.php');
    exit;
}
// Pantallas heredadas retiradas: llevan a su reemplazo (lo mismo hace .htaccess en Apache).
const RETIRED = [
    '/PHP/Academic_Data.php' => '/PHP/Catalogs.php',
    '/PHP/Academic_Consultation.php' => '/PHP/Catalogs.php',
    '/PHP/Register_Study.php' => '/PHP/Programs.php',
    '/PHP/Study_Information.php' => '/PHP/Programs.php',
];
if (isset(RETIRED[$path])) {
    header('Location: ' . RETIRED[$path], true, 301);
    exit;
}
$blocked = preg_match('#(^|/)\.|^/(includes|database|docs|tests|storage|vendor)(/|$)|\.(sql|md|sh|json|lock)$#', $path);
$file = __DIR__ . $path;
if ($blocked || !is_file($file)) {
    require __DIR__ . '/includes/bootstrap.php';
    error_page(404);
}
return false;
