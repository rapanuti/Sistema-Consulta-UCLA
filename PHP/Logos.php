<?php
/** Logos de la UCLA, sus organizaciones y las aliadas, para los diplomas. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$admin = is_institution_admin();
$institution = db_one('SELECT id, name, logo_path, updated_at FROM institutions ORDER BY id LIMIT 1');
[$orgWhere, $orgParams] = organization_filter('o.id');
$organizations = db_all("SELECT o.id, o.code, o.name, o.logo_path, o.updated_at FROM organizations o WHERE o.status = 'active' AND $orgWhere ORDER BY o.name", $orgParams);
$partners = db_all("SELECT id, code, name, logo_path, updated_at FROM partners WHERE status = 'active' AND role = 'aliada' ORDER BY name");

/** Fila de la tabla: logo actual, a quién pertenece y los botones si puede cambiarlo. */
function logo_row(string $kind, array $row, string $label, bool $canEdit): void
{
    $src = $row['logo_path'] !== null ? url('PHP/File.php?' . $kind . '=' . $row['id'] . '&v=' . substr(md5($row['logo_path']), 0, 8))
        : ($kind === 'institution' ? url('Images/logo_UCLA.png') : null);
    ?>
                            <tr>
                                <td class="logo-cell">
<?php if ($src !== null): ?>
                                    <img src="<?= e($src) ?>" alt="Logo de <?= e($label) ?>">
<?php else: ?>
                                    <span class="text-muted small">Sin logo</span>
<?php endif; ?>
                                </td>
                                <td>
                                    <?= e($label) ?>
<?php if ($kind === 'institution' && $row['logo_path'] === null): ?>
                                    <br><small class="text-muted">Se usa el escudo que trae el sistema.</small>
<?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
<?php if ($canEdit): ?>
                                    <form class="d-inline-flex gap-1 align-items-center" method="POST" enctype="multipart/form-data" action="<?= e(url('Configuration/Process_Logo.php')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="kind" value="<?= e($kind) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                        <label class="btn btn-sm btn-outline-primary mb-0">
                                            <i class="bx bx-upload"></i> <?= $row['logo_path'] !== null ? 'Cambiar' : 'Subir' ?>
                                            <input type="file" name="logo" accept="image/png,image/jpeg" class="d-none" onchange="this.form.requestSubmit(this.form.querySelector('[value=upload]'))">
                                        </label>
                                        <button type="submit" name="action" value="upload" class="d-none">Subir</button>
<?php if ($row['logo_path'] !== null): ?>
                                        <button type="submit" name="action" value="remove" class="btn btn-sm btn-outline-danger" title="Quitar el logo" data-confirm="¿Quitar este logo? Los diplomas ya emitidos lo conservan; los nuevos saldrán sin él.<?= $kind === 'institution' ? ' Se volverá a usar el escudo del sistema.' : '' ?>"><i class="bx bx-trash"></i></button>
<?php endif; ?>
                                    </form>
<?php endif; ?>
                                </td>
                            </tr>
<?php
}

page_start('Logos', 'logos', ['css' => ['CSS/logos.css']]);
?>
            <div class="container">
                <h2 class="mb-1">Logos</h2>
                <p class="text-muted mb-4">
                    Los logos aparecen en los diplomas donde el diseño de cada curso tenga un elemento «Logo».
                    Use PNG con fondo transparente (o JPG), de hasta 2 MB. Cambiar un logo no altera los diplomas ya emitidos.
                </p>

                <h5>Universidad</h5>
                <table class="table align-middle logo-table mb-4">
                    <tbody>
<?php if ($institution !== null) {
    logo_row('institution', $institution, $institution['name'], $admin);
} ?>
                    </tbody>
                </table>

                <h5>Organizaciones de la universidad</h5>
                <table class="table align-middle logo-table mb-4">
                    <tbody>
<?php foreach ($organizations as $o) {
    logo_row('organization', $o, $o['name'] . ' (' . $o['code'] . ')', can_write_organization((int) $o['id']));
} ?>
<?php if (!$organizations): ?>
                        <tr><td class="text-muted">No tiene organizaciones asignadas.</td></tr>
<?php endif; ?>
                    </tbody>
                </table>

                <h5>Organizaciones aliadas</h5>
                <table class="table align-middle logo-table">
                    <tbody>
<?php foreach ($partners as $p) {
    logo_row('partner', $p, $p['name'] . ' (' . $p['code'] . ')', $admin);
} ?>
<?php if (!$partners): ?>
                        <tr><td class="text-muted">No hay aliadas registradas.</td></tr>
<?php endif; ?>
                    </tbody>
                </table>
<?php if (!$admin): ?>
                <p class="small text-muted">Solo los administradores de la UCLA cambian el logo de la universidad y los de las aliadas.</p>
<?php endif; ?>
            </div>
<?php
page_end();
