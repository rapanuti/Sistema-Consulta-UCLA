<?php
/**
 * Diseñador de diplomas.
 *   ?cohort=ID[&base=ID]  diseño del diploma de una cohorte (parte de una plantilla base)
 *   ?template=ID          plantilla base (guardar crea la versión siguiente)
 *   ?new=1                plantilla base nueva
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/diploma.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$cohort = null;
$source = null;      // versión que se edita (o plantilla base de partida)
$current = null;     // versión vigente de lo que se guarda (para detectar ediciones simultáneas)
$bases = [];
$organizationId = null;

if (isset($_GET['cohort'])) {
    $cohort = find_cohort((string) $_GET['cohort']);
    if ($cohort === null) {
        flash('error', 'La cohorte no existe o no tiene acceso a ella.');
        redirect('PHP/Programs.php');
    }
    $organizationId = (int) $cohort['organization_id'];
    $canWrite = can_write_organization($organizationId) && $cohort['status'] !== 'cancelled';
    $current = cohort_template((int) $cohort['id']);
    $bases = base_templates_for($organizationId);
    if ($current !== null) {
        $source = $current;
    } else {
        $baseId = (string) ($_GET['base'] ?? '');
        foreach ($bases as $b) {
            if ((string) $b['id'] === $baseId || ($baseId === '' && $source === null)) {
                $source = db_one('SELECT * FROM certificate_templates WHERE id = ?', [$b['id']]);
            }
        }
    }
    $key = 'cohort:' . $cohort['id'];
    $title = 'Diploma de ' . $cohort['code'];
    $back = 'PHP/Cohorts.php?program=' . $cohort['program_id'];
} elseif (isset($_GET['template'])) {
    $id = (string) $_GET['template'];
    $source = ctype_digit($id) ? db_one('SELECT * FROM certificate_templates WHERE id = ? AND cohort_id IS NULL', [$id]) : null;
    $visible = visible_organization_ids();
    if ($source === null || ($source['organization_id'] !== null && $visible !== null && !in_array((int) $source['organization_id'], $visible, true))) {
        flash('error', 'La plantilla no existe o no tiene acceso a ella.');
        redirect('PHP/Templates.php');
    }
    if (!$source['is_active']) {
        $latest = db_one('SELECT id FROM certificate_templates WHERE cohort_id IS NULL AND is_active = 1 AND organization_id <=> ? AND name = ?', [$source['organization_id'], $source['name']]);
        if ($latest !== null) {
            redirect('PHP/Template_Designer.php?template=' . $latest['id']);
        }
    }
    $current = $source;
    $organizationId = $source['organization_id'] !== null ? (int) $source['organization_id'] : null;
    $canWrite = (bool) $source['is_active'] && ($organizationId === null ? is_institution_admin() : can_write_organization($organizationId));
    $key = 'template:' . $source['id'];
    $title = 'Plantilla ' . $source['name'];
    $back = 'PHP/Templates.php';
} else {
    $orgs = db_all("SELECT id, name FROM organizations WHERE status = 'active' ORDER BY name");
    $orgs = array_values(array_filter($orgs, fn ($o) => can_write_organization((int) $o['id'])));
    $canWrite = $orgs || is_institution_admin();
    if (!$canWrite) {
        flash('error', 'No tiene permiso para crear plantillas.');
        redirect('PHP/Templates.php');
    }
    $key = 'new';
    $title = 'Nueva plantilla base';
    $back = 'PHP/Templates.php';
}

// Si el último guardado falló, se recupera lo que se estaba diseñando.
$draft = $_SESSION['designer_draft'][$key] ?? null;
unset($_SESSION['designer_draft'][$key]);

$layout = $draft['layout'] ?? ($source !== null ? json_decode($source['layout'], true) : default_layout());
if (!is_array($layout) || !isset($layout['elements'])) {
    $layout = default_layout();
}
$size = $draft['page_size'] ?? ($source['page_size'] ?? 'letter');
$orientation = $draft['orientation'] ?? ($source['orientation'] ?? 'landscape');

$signers = null;
$signerChoice = [];
if ($cohort !== null) {
    $signers = array_map(fn ($s) => [
        'id' => (int) $s['id'],
        'name' => $s['full_name'],
        'title' => $s['position_title'],
        'image' => $s['signature_path'] ? url('PHP/File.php?signer=' . $s['id']) : null,
        'current' => signer_is_current($s),
        'label' => $s['full_name'] . ' · ' . $s['position_title'] . ($s['partner_name'] ? ' (' . $s['partner_name'] . ')' : '') . (signer_is_current($s) ? '' : ' — no vigente'),
    ], eligible_signers($cohort));
    foreach (cohort_signer_slots((int) $cohort['id']) as $slot => $row) {
        $signerChoice[$slot] = (int) $row['id'];
    }
    foreach ($draft['signers'] ?? [] as $slot => $id) {
        $signerChoice[(int) $slot] = (int) $id;
    }
}

$config = [
    'layout' => $layout,
    'size' => $size,
    'orientation' => $orientation,
    'background' => !empty($source['background_path']) ? url('PHP/File.php?template=' . $source['id']) : null,
    'canWrite' => $canWrite,
    'dirty' => $draft !== null,
    'data' => diploma_sample_data($cohort),
    'fields' => array_map(fn ($f) => $f[0], DIPLOMA_FIELDS),
    'required' => DIPLOMA_REQUIRED_FIELDS,
    'types' => ELEMENT_TYPES,
    'fonts' => FONTS,
    'logos' => logo_urls($cohort, $organizationId),
    'logoLabels' => LOGO_SOURCES,
    'maxSlots' => MAX_SIGNATURE_SLOTS,
    'signers' => $signers,
    'signerChoice' => (object) $signerChoice,
];

page_start($title, $cohort !== null ? 'programs' : 'templates', ['css' => ['CSS/diploma.css'], 'js' => ['JS/designer.js']]);
?>
            <div class="container-fluid">
                <a href="<?= e(url($back)) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> <?= $cohort !== null ? 'Cohortes de ' . e($cohort['program_name']) : 'Plantillas' ?></a>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <h2 class="mb-0 me-auto"><?= e($title) ?></h2>
<?php if ($cohort !== null): ?>
                    <?= help_button('disenar') ?>
<?php endif; ?>
<?php if ($current !== null): ?>
                    <span class="badge text-bg-light border">Versión <?= (int) $current['version'] ?></span>
                    <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('PHP/Template_Preview.php?template=' . $current['id'])) ?>" target="_blank" rel="noopener"><i class="bx bx-show"></i> Vista previa</a>
<?php endif; ?>
                </div>
<?php if ($cohort !== null): ?>
                <p class="text-muted">
                    Los datos del programa y la cohorte son reales; los del participante son de ejemplo.
<?php if ($current === null): ?>
                    Esta cohorte aún no tiene diseño: se parte de <?= $source !== null ? 'la plantilla «' . e($source['name']) . '»' : 'un diseño inicial' ?>.
<?php endif; ?>
                </p>
<?php if ($current === null && $bases): ?>
                <form method="GET" class="d-flex gap-2 align-items-center mb-3" style="max-width: 560px">
                    <input type="hidden" name="cohort" value="<?= (int) $cohort['id'] ?>">
                    <label class="form-label mb-0 text-nowrap" for="base_pick">Partir de</label>
                    <select class="form-select form-select-sm" id="base_pick" name="base" onchange="this.form.submit()">
<?php foreach ($bases as $b): ?>
                        <option value="<?= (int) $b['id'] ?>"<?= (int) $b['id'] === (int) ($source['id'] ?? 0) ? ' selected' : '' ?>><?= e($b['name'] . ' · ' . ($b['organization_name'] ?? 'Toda la universidad')) ?></option>
<?php endforeach; ?>
                    </select>
                </form>
<?php endif; ?>
<?php endif; ?>

                <form id="designer-form" action="<?= e(url('Configuration/Process_Template.php')) ?>" method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="layout">
                    <input type="hidden" name="template_id" value="<?= e((string) ($current['id'] ?? '')) ?>">
                    <input type="hidden" name="base_id" value="<?= e((string) ($current === null ? ($source['id'] ?? '') : ($current['base_template_id'] ?? ''))) ?>">
                    <input type="hidden" name="cohort_id" value="<?= e((string) ($cohort['id'] ?? '')) ?>">
                    <div class="row g-3">
                        <div class="col-xl-8">
                            <div class="designer-stage">
                                <div id="designer-viewport" class="designer-viewport"></div>
                            </div>
<?php if ($canWrite): ?>
                            <p class="small text-muted mt-2 mb-0">Arrastre los elementos para ubicarlos; el borde azul de la derecha cambia el ancho. Con un elemento seleccionado, las flechas lo mueven 0,5 mm (con Mayús, 5 mm).</p>
<?php endif; ?>
                        </div>
                        <div class="col-xl-4 designer-panel">
<?php if ($key === 'new'): ?>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Plantilla</h6>
                                <label class="form-label small mb-0" for="tpl_name">Nombre</label>
                                <input class="form-control form-control-sm mb-2" id="tpl_name" name="name" maxlength="100" required value="<?= e($draft['name'] ?? '') ?>" placeholder="Diploma estándar">
                                <label class="form-label small mb-0" for="tpl_org">Organización</label>
                                <select class="form-select form-select-sm" id="tpl_org" name="organization_id">
<?php if (is_institution_admin()): ?>
                                    <option value="">Toda la universidad (institucional)</option>
<?php endif; ?>
<?php foreach ($orgs as $o): ?>
                                    <option value="<?= (int) $o['id'] ?>"<?= (string) ($draft['organization_id'] ?? '') === (string) $o['id'] ? ' selected' : '' ?>><?= e($o['name']) ?></option>
<?php endforeach; ?>
                                </select>
                            </div></div>
<?php endif; ?>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Página</h6>
                                <div class="row g-2">
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="tpl_size">Tamaño</label>
                                        <select class="form-select form-select-sm" id="tpl_size" name="page_size"<?= $canWrite ? '' : ' disabled' ?>>
<?php foreach (PAGE_SIZES as $k => $p): ?>
                                            <option value="<?= e($k) ?>"<?= $k === $size ? ' selected' : '' ?>><?= e($p[0]) ?></option>
<?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label small mb-0" for="tpl_orientation">Orientación</label>
                                        <select class="form-select form-select-sm" id="tpl_orientation" name="orientation"<?= $canWrite ? '' : ' disabled' ?>>
<?php foreach (ORIENTATIONS as $k => $label): ?>
                                            <option value="<?= e($k) ?>"<?= $k === $orientation ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
                                        </select>
                                    </div>
<?php if ($canWrite): ?>
                                    <div class="col-12">
                                        <label class="form-label small mb-0" for="tpl_bg">Fondo <span class="text-muted">(PNG o JPG, hasta 5 MB)</span></label>
                                        <input class="form-control form-control-sm" type="file" id="tpl_bg" name="background" accept="image/png,image/jpeg">
<?php if (!empty($source['background_path'])): ?>
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="checkbox" id="tpl_bg_remove" name="remove_background" value="1">
                                            <label class="form-check-label small" for="tpl_bg_remove">Quitar el fondo actual</label>
                                        </div>
<?php endif; ?>
                                    </div>
<?php endif; ?>
                                </div>
                            </div></div>
<?php if ($canWrite): ?>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Agregar</h6>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-add="text"><i class="bx bx-text"></i> Texto</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-add="signature"><i class="bx bx-pen"></i> Firma</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-add="logo"><i class="bx bx-image"></i> Logo</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" data-add="qr"><i class="bx bx-qr"></i> QR</button>
                                </div>
                            </div></div>
<?php endif; ?>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Elementos</h6>
                                <div class="list-group" id="designer-elements"></div>
                            </div></div>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Propiedades</h6>
                                <div id="designer-props"></div>
                            </div></div>
<?php if ($cohort !== null): ?>
                            <div class="card mb-3"><div class="card-body">
                                <h6 class="card-title">Quién firma</h6>
                                <p class="small text-muted">Firmantes académicos de <?= e($cohort['organization_name']) ?> o de toda la universidad<?= $cohort['endorser_name'] ? ', y de ' . e($cohort['endorser_name']) : '' ?>.</p>
                                <div id="designer-signers"></div>
                            </div></div>
<?php endif; ?>
<?php if ($canWrite): ?>
                            <button type="submit" name="action" value="save" class="btn btn-primary w-100 mb-3">
                                <?= $current !== null ? 'Guardar como versión ' . ((int) $current['version'] + 1) : 'Guardar diseño' ?>
                            </button>
<?php if ($current !== null): ?>
                            <p class="small text-muted">Cada cambio guardado es una versión nueva: los diplomas ya emitidos conservan el diseño con el que se emitieron.</p>
<?php endif; ?>
<?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
            <script type="application/json" id="designer-config"><?= json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<?php
page_end();
