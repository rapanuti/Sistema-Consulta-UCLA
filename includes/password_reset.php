<?php
/**
 * Recuperación de la contraseña por correo.
 *
 * - La respuesta es siempre la misma, exista o no el usuario: así no sirve para averiguar cuentas.
 * - El enlace lleva 32 bytes al azar; en la base queda solo su huella (SHA-256).
 * - Vence en RESET_TTL_MINUTES, sirve una vez y se anula al pedir otro o al cambiar la contraseña.
 * - El enlace usa la dirección pública configurada (Ajustes o PUBLIC_BASE_URL), nunca la que envía el
 *   navegador: así nadie puede hacer que el correo apunte a otro sitio.
 */

declare(strict_types=1);

require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/issuance.php';
require_once __DIR__ . '/public.php';

const RESET_TTL_MINUTES = 60;
const RESET_MAX_PER_USER_HOUR = 3;
const RESET_MAX_PER_IP_HOUR = 10;

/** Sin correo o sin dirección pública no se pueden enviar enlaces. */
function password_reset_available(): bool
{
    return mail_configured() && configured_public_base_url()[0] !== null;
}

/**
 * Si $login (usuario o correo) es de una cuenta activa con correo válido, le envía un enlace.
 * No dice si la cuenta existe. @return bool false solo si se superó el límite de pedidos de esta IP
 */
function request_password_reset(string $login): bool
{
    if (!rate_limit('password-reset', RESET_MAX_PER_IP_HOUR, 3600)) {
        return false;
    }
    $login = trim($login);
    if ($login === '' || mb_strlen($login) > 150 || !password_reset_available()) {
        return true;
    }
    $user = db_one(
        "SELECT Id_User, User, User_Name, User_LastName, Email FROM users
         WHERE Status = 'Active' AND (User = ? OR LOWER(Email) = LOWER(?)) LIMIT 1",
        [$login, $login]
    );
    if ($user === null || filter_var($user['Email'], FILTER_VALIDATE_EMAIL) === false) {
        return true;
    }
    $id = (int) $user['Id_User'];
    $recent = (int) db_one('SELECT COUNT(*) AS n FROM password_resets WHERE user_id = ? AND created_at > NOW() - INTERVAL 1 HOUR', [$id])['n'];
    if ($recent >= RESET_MAX_PER_USER_HOUR) {
        audit('password_reset_throttled', 'users', $id, null, ['recent' => $recent], $id);
        return true;
    }

    $token = bin2hex(random_bytes(32));
    with_transaction(function () use ($id, $token): void {
        db_run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$id]);
        db_run(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . RESET_TTL_MINUTES . ' MINUTE)',
            [$id, hash('sha256', $token)]
        );
    });

    $link = configured_public_base_url()[0] . '/Reset_Password.php?token=' . $token;
    $name = trim($user['User_Name'] . ' ' . $user['User_LastName']);
    $sent = send_mail((string) $user['Email'], $name, 'Recuperar su contraseña · Diplomas UCLA', implode("\n", [
        'Hola, ' . $name . ':',
        '',
        'Recibimos una solicitud para cambiar la contraseña del usuario «' . $user['User'] . '» en el sistema de diplomas de la UCLA.',
        '',
        'Para elegir una nueva, abra este enlace antes de ' . RESET_TTL_MINUTES . ' minutos:',
        $link,
        '',
        'El enlace sirve una sola vez. Si usted no lo pidió, ignore este correo: su contraseña no cambia.',
    ]));
    audit('password_reset_requested', 'users', $id, null, ['sent' => $sent], $id);
    return true;
}

/** El pedido vigente que corresponde a este enlace, o null si no existe, venció o ya se usó. */
function find_password_reset(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return db_one(
        "SELECT r.id, r.user_id, u.User, u.Password FROM password_resets r
         JOIN users u ON u.Id_User = r.user_id
         WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > NOW() AND u.Status = 'Active'",
        [hash('sha256', $token)]
    );
}

/**
 * Cambia la contraseña con un enlace vigente. @return list<string> errores (vacío si se cambió)
 */
function complete_password_reset(string $token, string $password, string $confirm): array
{
    $reset = find_password_reset($token);
    if ($reset === null) {
        return ['El enlace venció o ya se usó. Pida uno nuevo.'];
    }
    $errors = new_password_errors($password, $confirm, (string) $reset['User']);
    if ($errors) {
        return $errors;
    }
    $id = (int) $reset['user_id'];
    try {
        with_transaction(function () use ($id, $password, $reset): void {
            // Se marca el enlace dentro de la transacción: si dos pestañas lo usan a la vez, solo una gana.
            $taken = db_run('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [(int) $reset['id']])->affected_rows;
            if ($taken !== 1) {
                throw new DomainException('El enlace ya se usó.');
            }
            db_run('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', [$id]);
            db_run('UPDATE users SET Password = ?, must_change_password = 0 WHERE Id_User = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
            audit('password_reset', 'users', $id, null, ['password_changed' => true], $id);
        });
    } catch (DomainException) {
        return ['El enlace venció o ya se usó. Pida uno nuevo.'];
    }
    return [];
}
