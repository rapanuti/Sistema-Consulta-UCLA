<?php
/**
 * Bloqueo temporal tras intentos fallidos de inicio de sesión.
 * Cuenta solo los fallos: por usuario desde una misma dirección IP y por dirección IP en total.
 */

declare(strict_types=1);

require_once __DIR__ . '/uploads.php';

const LOGIN_MAX_FAILS_PER_USER = 5;
const LOGIN_MAX_FAILS_PER_IP = 20;
const LOGIN_LOCK_SECONDS = 900;

/** @return list<string> claves que se cuentan para este usuario */
function login_keys(string $user): array
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    return ['user' => 'login-user|' . mb_strtolower(trim($user)) . '|' . $ip, 'ip' => 'login-ip|' . $ip];
}

/** Abre el registro de una clave y le aplica $change a sus marcas de tiempo vigentes. */
function login_attempts(string $key, ?callable $change = null): int
{
    $dir = storage_root() . '/ratelimit';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return 0;
    }
    $handle = @fopen($dir . '/' . hash('sha256', $key . '|' . env('APP_KEY', 'ucla')) . '.json', 'c+');
    if ($handle === false) {
        return 0;
    }
    flock($handle, LOCK_EX);
    $now = time();
    $hits = array_values(array_filter(json_decode((string) stream_get_contents($handle), true) ?: [], fn ($t) => is_int($t) && $t > $now - LOGIN_LOCK_SECONDS));
    if ($change !== null) {
        $hits = $change($hits, $now);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($hits));
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return count($hits);
}

function login_locked(string $user): bool
{
    $keys = login_keys($user);
    return login_attempts($keys['user']) >= LOGIN_MAX_FAILS_PER_USER || login_attempts($keys['ip']) >= LOGIN_MAX_FAILS_PER_IP;
}

function login_record_failure(string $user): void
{
    foreach (login_keys($user) as $key) {
        login_attempts($key, fn (array $hits, int $now) => [...$hits, $now]);
    }
}

/** Tras entrar bien, se olvidan los fallos de ese usuario (no los de la IP). */
function login_clear(string $user): void
{
    login_attempts(login_keys($user)['user'], fn () => []);
}
