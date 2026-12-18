<?php
/** Pantalla de error para Apache (ErrorDocument en .htaccess). */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$status = (int) ($_SERVER['REDIRECT_STATUS'] ?? $_GET['code'] ?? 404);
error_page(in_array($status, [400, 403, 404, 405, 500], true) ? $status : 404);
