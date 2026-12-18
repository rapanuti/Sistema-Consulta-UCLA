<?php
/**
 * Permisos (tabla memberships).
 *
 * - Personal de la UCLA: permiso en toda la institución (organization_id NULL) o en una
 *   organización, con rol admin, issuer o viewer.
 * - Usuarios de una aliada: permiso en esa aliada (partner_id), con rol endorser o viewer.
 *   No entran al panel de la universidad (su portal llega con la emisión).
 *
 * Si la base aún no tiene memberships (migraciones o importación pendientes), se usa el
 * nivel heredado de users.Level: '1' = administrador.
 */

declare(strict_types=1);

const STAFF_ROLES = [
    'admin' => 'Administrador',
    'issuer' => 'Registra y emite',
    'viewer' => 'Consulta',
];

const PARTNER_USER_ROLES = [
    'endorser' => 'Avala diplomas',
    'viewer' => 'Consulta',
];

/** Permisos del usuario, con el nombre de su alcance. */
function user_memberships(int $userId): array
{
    return db_all(
        "SELECT m.id, m.role, m.organization_id, m.partner_id,
                o.name AS organization_name, o.code AS organization_code,
                p.name AS partner_name, p.code AS partner_code
         FROM memberships m
         LEFT JOIN organizations o ON o.id = m.organization_id
         LEFT JOIN partners p ON p.id = m.partner_id
         WHERE m.user_id = ?
         ORDER BY m.partner_id IS NOT NULL, m.organization_id IS NOT NULL, o.name, p.name",
        [$userId]
    );
}

/** Texto corto del alcance de un permiso. */
function membership_scope_label(array $m): string
{
    if ($m['partner_id'] !== null) {
        return 'Aliada: ' . $m['partner_name'] . ($m['partner_code'] ? ' (' . $m['partner_code'] . ')' : '');
    }
    if ($m['organization_id'] !== null) {
        return $m['organization_name'];
    }
    return 'Toda la UCLA';
}

function membership_role_label(array $m): string
{
    return $m['partner_id'] !== null
        ? (PARTNER_USER_ROLES[$m['role']] ?? $m['role'])
        : (STAFF_ROLES[$m['role']] ?? $m['role']);
}

/**
 * Resumen de acceso del usuario: ['staff' => bool, 'admin' => bool].
 * Se calcula una vez por petición.
 */
function access_of(int $userId): array
{
    static $cache = [];
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    try {
        $row = db_one(
            "SELECT COUNT(*) AS total,
                    SUM(partner_id IS NULL) AS staff,
                    SUM(partner_id IS NULL AND organization_id IS NULL AND role = 'admin') AS admin
             FROM memberships WHERE user_id = ?",
            [$userId]
        );
        // Un usuario sin permisos no entra, salvo que todavía nadie tenga permisos
        // (importación pendiente): entonces rige el nivel heredado.
        if ((int) $row['total'] > 0 || db_one('SELECT 1 AS x FROM memberships LIMIT 1') !== null) {
            return $cache[$userId] = ['staff' => (int) $row['staff'] > 0, 'admin' => (int) $row['admin'] > 0];
        }
    } catch (mysqli_sql_exception) {
        // Tabla memberships inexistente: se usa el nivel heredado.
    }
    $legacy = db_one('SELECT Level FROM users WHERE Id_User = ?', [$userId]);
    $isAdmin = $legacy !== null && $legacy['Level'] === '1';
    return $cache[$userId] = ['staff' => $legacy !== null, 'admin' => $isAdmin];
}

function is_staff(): bool
{
    return is_logged_in() && access_of((int) $_SESSION['Id_User'])['staff'];
}

function is_institution_admin(): bool
{
    return is_logged_in() && access_of((int) $_SESSION['Id_User'])['admin'];
}

function require_admin(): void
{
    require_login();
    if (!is_institution_admin()) {
        flash('error', 'Esta sección es solo para administradores de la UCLA.');
        redirect('PHP/Dashboard.php');
    }
}

/** Cantidad de administradores activos de toda la institución. */
function institution_admin_count(): int
{
    $row = db_one(
        "SELECT COUNT(DISTINCT m.user_id) AS n FROM memberships m JOIN users u ON u.Id_User = m.user_id
         WHERE m.partner_id IS NULL AND m.organization_id IS NULL AND m.role = 'admin' AND u.Status = 'Active'"
    );
    return (int) $row['n'];
}

/** Mantiene users.Level (heredado) alineado con los permisos: '1' si administra la UCLA. */
function sync_legacy_level(int $userId): void
{
    db_run(
        "UPDATE users SET Level = IF(EXISTS (SELECT 1 FROM memberships
            WHERE user_id = ? AND partner_id IS NULL AND organization_id IS NULL AND role = 'admin'), '1', '2')
         WHERE Id_User = ?",
        [$userId, $userId]
    );
}

/**
 * Organizaciones que el usuario puede ver: null = todas (permiso en toda la UCLA).
 * @return list<int>|null
 */
function visible_organization_ids(): ?array
{
    if (!is_logged_in()) {
        return [];
    }
    $userId = (int) $_SESSION['Id_User'];
    if (access_of($userId)['admin']) {
        return null;
    }
    $rows = db_all('SELECT organization_id, role FROM memberships WHERE user_id = ? AND partner_id IS NULL', [$userId]);
    if (!$rows) {
        // Sin permisos registrados (importación pendiente): nivel heredado.
        return access_of($userId)['staff'] ? null : [];
    }
    $ids = [];
    foreach ($rows as $r) {
        if ($r['organization_id'] === null) {
            return null;
        }
        $ids[] = (int) $r['organization_id'];
    }
    return $ids;
}

/** ¿Puede registrar y editar programas y cohortes de esta organización? (admin o issuer) */
function can_write_organization(int $organizationId): bool
{
    if (!is_logged_in()) {
        return false;
    }
    $userId = (int) $_SESSION['Id_User'];
    if (access_of($userId)['admin']) {
        return true;
    }
    return db_one(
        "SELECT 1 AS x FROM memberships WHERE user_id = ? AND partner_id IS NULL AND role IN ('admin','issuer')
           AND (organization_id IS NULL OR organization_id = ?)",
        [$userId, $organizationId]
    ) !== null;
}

/** Condición SQL para limitar a las organizaciones visibles: [sql, params]. */
function organization_filter(string $column): array
{
    $ids = visible_organization_ids();
    if ($ids === null) {
        return ['1 = 1', []];
    }
    if (!$ids) {
        return ['1 = 0', []];
    }
    return [$column . ' IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids];
}

// ---------- Usuarios de aliadas ----------

/** Aliadas del usuario y su papel en cada una: [partner_id => 'endorser'|'viewer']. */
function partner_roles(int $userId): array
{
    $out = [];
    foreach (db_all(
        "SELECT m.partner_id, m.role FROM memberships m JOIN partners p ON p.id = m.partner_id
         WHERE m.user_id = ? AND m.partner_id IS NOT NULL AND p.status = 'active'",
        [$userId]
    ) as $r) {
        $out[(int) $r['partner_id']] = $r['role'];
    }
    return $out;
}

/**
 * Para las páginas del portal de aliadas: exige sesión de un usuario de aliada.
 * El personal de la UCLA va a su panel. @return array [partner_id => papel]
 */
function require_partner_user(): array
{
    if (!is_logged_in()) {
        flash('error', 'Debe iniciar sesión para acceder.');
        redirect('Login.php');
    }
    if (is_staff()) {
        redirect('PHP/Dashboard.php');
    }
    $roles = partner_roles((int) $_SESSION['Id_User']);
    if (!$roles) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('error', 'Su usuario no tiene acceso.');
        redirect('Login.php');
    }
    return $roles;
}
