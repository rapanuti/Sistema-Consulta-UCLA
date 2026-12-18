<?php
/** Cierra la sesión. Solo por POST con token, para que un enlace externo no pueda cerrarla. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(is_logged_in() ? 'PHP/Dashboard.php' : 'Login.php');
}
require_post_with_csrf('PHP/Dashboard.php');

audit('logout', 'session');

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

session_start();
flash('success', 'Sesión cerrada.');
redirect('Login.php');
