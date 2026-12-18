<?php
/**
 * Bitácora de auditoría (tabla audit_log, solo se agregan filas).
 *
 * Se llama dentro de la misma transacción que el cambio, para que el cambio y su
 * registro se guarden o se descarten juntos.
 */

declare(strict_types=1);

/** Datos que nunca se copian a la bitácora. */
const AUDIT_REDACT = ['Password', 'password', 'csrf_token'];

function audit_clean(?array $data): ?string
{
    if ($data === null) {
        return null;
    }
    foreach (AUDIT_REDACT as $key) {
        if (array_key_exists($key, $data)) {
            $data[$key] = '[omitido]';
        }
    }
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * @param string      $action  create, update, deactivate, login, login_failed, logout, import, issue, revoke…
 * @param string      $entity  tabla o concepto afectado
 * @param string|int|null $entityId
 */
function audit(string $action, string $entity, string|int|null $entityId = null, ?array $before = null, ?array $after = null, ?int $userId = null): void
{
    $userId ??= isset($_SESSION['Id_User']) ? (int) $_SESSION['Id_User'] : null;
    $agent = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : (PHP_SAPI === 'cli' ? 'cli' : null);

    db_run(
        'INSERT INTO audit_log (user_id, action, entity, entity_id, before_data, after_data, ip, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $userId,
            $action,
            $entity,
            $entityId === null ? null : (string) $entityId,
            audit_clean($before),
            audit_clean($after),
            $_SERVER['REMOTE_ADDR'] ?? null,
            $agent,
        ]
    );
}

/** Ejecuta $work y su registro de auditoría en una sola transacción. */
function with_transaction(callable $work): mixed
{
    $db = db();
    $db->begin_transaction();
    try {
        $result = $work();
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}
