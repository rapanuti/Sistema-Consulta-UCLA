<?php
/**
 * Arranque común: configuración (.env), conexión, sesión segura y utilidades.
 * Todas las páginas y procesadores lo incluyen primero.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

// ---------- Configuración ----------

/** Carga APP_ROOT/.env sin pisar variables que ya vengan del entorno. */
function load_env(string $path): void
{
    if (!is_readable($path)) {
        return;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        if (getenv($key) === false) {
            putenv("$key=$value");
        }
    }
}

load_env(APP_ROOT . '/.env');

function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

// Las fechas de emisión salen de aquí: no deben depender de la zona del servidor (a menudo UTC).
date_default_timezone_set(in_array(env('APP_TIMEZONE', 'America/Caracas'), timezone_identifiers_list(), true) ? env('APP_TIMEZONE', 'America/Caracas') : 'America/Caracas');

// ---------- Errores ----------

$appDebug = env('APP_DEBUG', '0') === '1';
ini_set('display_errors', $appDebug ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/errors.php';

// ---------- Base de datos ----------

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function db(): mysqli
{
    static $connection = null;
    if ($connection === null) {
        $connection = new mysqli(
            env('DB_HOST', '127.0.0.1'),
            env('DB_USER', 'root'),
            env('DB_PASS', ''),
            env('DB_NAME', 'ucla_system'),
            (int) env('DB_PORT', '3306')
        );
        $connection->set_charset('utf8mb4');
    }
    return $connection;
}

/** Ejecuta una consulta preparada; los parámetros se envían siempre como texto salvo que se indiquen tipos. */
function db_run(string $sql, array $params = [], ?string $types = null): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($params) {
        $types ??= str_repeat('s', count($params));
        $stmt->bind_param($types, ...array_values($params));
    }
    $stmt->execute();
    return $stmt;
}

/** @return array<int, array<string, mixed>> */
function db_all(string $sql, array $params = []): array
{
    $result = db_run($sql, $params)->get_result();
    return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
}

function db_one(string $sql, array $params = []): ?array
{
    $rows = db_all($sql, $params);
    return $rows[0] ?? null;
}

// ---------- Sesión ----------

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('ucla_session');
    session_start();
}

// Cierre de sesión por inactividad: el panel no queda abierto en un equipo compartido.
if (isset($_SESSION['Id_User'])) {
    $idle = max(300, (int) env('SESSION_IDLE_MINUTES', '120') * 60);
    if (isset($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > $idle) {
        $_SESSION = ['session_expired' => true];
        session_regenerate_id(true);
    } else {
        $_SESSION['last_activity'] = time();
    }
}

// Quien debe cambiar su contraseña no usa el sistema hasta hacerlo (ni pantallas ni acciones).
if (!empty($_SESSION['Id_User']) && !empty($_SESSION['must_change_password'])) {
    $script = substr((string) ($_SERVER['SCRIPT_NAME'] ?? ''), strlen(rtrim(env('APP_BASE_URL', ''), '/')));
    $free = ['/PHP/Change_Password.php', '/Configuration/Process_Password.php', '/PHP/Sign_Out.php'];
    if (preg_match('#^/(PHP|Configuration)/#', $script) && !in_array($script, $free, true)) {
        redirect('PHP/Change_Password.php');
    }
}

/** Ruta relativa a la raíz del sitio, válida desde cualquier carpeta. */
function url(string $path): string
{
    $base = rtrim(env('APP_BASE_URL', ''), '/');
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_logged_in(): bool
{
    return isset($_SESSION['Id_User']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        $expired = !empty($_SESSION['session_expired']);
        unset($_SESSION['session_expired']);
        flash($expired ? 'warning' : 'error', $expired
            ? 'Su sesión se cerró por inactividad. Inicie sesión de nuevo; si estaba llenando un formulario, vuelva a enviarlo.'
            : 'Debe iniciar sesión para acceder.');
        redirect('Login.php');
    }
    // El panel es del personal de la UCLA; los usuarios de aliadas tendrán su propio portal.
    if (!is_staff()) {
        if (partner_roles((int) $_SESSION['Id_User'])) {
            redirect('PHP/Partner_Endorsements.php');
        }
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', 'Su usuario no tiene acceso al panel de la UCLA.');
        redirect('Login.php');
    }
}

function current_user_name(): string
{
    return trim(($_SESSION['User_Name'] ?? '') . ' ' . ($_SESSION['User_LastName'] ?? ''));
}

// ---------- Mensajes (flash) ----------

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type: string, message: string}> */
function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---------- CSRF ----------

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Corta la petición si no es POST o si el token no coincide. */
function require_post_with_csrf(string $backTo): void
{
    $sent = $_POST['csrf_token'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        flash('error', 'La sesión del formulario expiró. Intente de nuevo.');
        redirect($backTo);
    }
}

// ---------- Utilidades ----------

/** Escapa para HTML. Los datos se guardan tal cual y se escapan solo al mostrarlos. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Registra el error técnico en el log y muestra un mensaje genérico. */
function fail(Throwable $error, string $message, string $backTo): never
{
    error_log('[ucla] ' . $error::class . ': ' . $error->getMessage() . ' @ ' . $error->getFile() . ':' . $error->getLine());
    flash('error', $message);
    redirect($backTo);
}

/** Fecha AAAA-MM-DD válida o null si viene vacía; agrega un error si no es válida. */
function valid_date_or_null(string $value, string $label, array &$errors): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        $errors[] = "La fecha «{$label}» no es válida.";
        return null;
    }
    return $value;
}

require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/permissions.php';

// Modo mantenimiento (database/maintenance.php on|off): toda página responde 503. La línea de comandos sigue funcionando.
if (PHP_SAPI !== 'cli' && is_file(maintenance_flag())) {
    $note = trim((string) @file_get_contents(maintenance_flag()));
    error_page(503, $note !== '' ? $note : null);
}
