<?php
/**
 * Guarda un diseño de diploma. Nunca modifica una versión: crea la siguiente y desactiva la anterior.
 * Con cohort_id es el diseño de una cohorte (y guarda quién firma en cada casilla);
 * sin él, una plantilla base (de una organización o de toda la universidad).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/programs.php';
require_once __DIR__ . '/../includes/enrollments.php';
require_once __DIR__ . '/../includes/signers.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/diploma.php';

require_login();

const BACKGROUND_MAX_BYTES = 5 * 1024 * 1024;

$cohortId = input('cohort_id');
$templateId = input('template_id');
$cohort = null;
$current = null;

if ($cohortId !== '') {
    $cohort = find_cohort($cohortId);
    $back = $cohort ? 'PHP/Template_Designer.php?cohort=' . $cohort['id'] : 'PHP/Programs.php';
    $key = 'cohort:' . $cohortId;
} elseif ($templateId !== '') {
    $back = 'PHP/Template_Designer.php?template=' . (ctype_digit($templateId) ? $templateId : '');
    $key = 'template:' . $templateId;
} else {
    $back = 'PHP/Template_Designer.php?new=1';
    $key = 'new';
}
require_post_with_csrf($back);

/** Vuelve al diseñador conservando lo diseñado, con el mensaje de error. */
function back_with_draft(string $message): never
{
    global $key, $back;
    $_SESSION['designer_draft'][$key] = [
        'layout' => json_decode(input('layout'), true),
        'page_size' => input('page_size'),
        'orientation' => input('orientation'),
        'name' => input('name'),
        'organization_id' => input('organization_id'),
        'signers' => is_array($_POST['signers'] ?? null) ? $_POST['signers'] : [],
    ];
    flash('error', $message);
    redirect($back);
}

if (input('action') !== 'save') {
    flash('error', 'Solicitud no válida.');
    redirect($back);
}

// ---------- A qué se le crea la versión nueva ----------
if ($cohortId !== '') {
    if ($cohort === null) {
        flash('error', 'La cohorte no existe.');
        redirect('PHP/Programs.php');
    }
    if (!can_write_organization((int) $cohort['organization_id']) || $cohort['status'] === 'cancelled') {
        flash('error', 'No puede modificar el diseño de esta cohorte.');
        redirect($back);
    }
    $current = cohort_template((int) $cohort['id']);
    $organizationId = (int) $cohort['organization_id'];
    $name = 'DIPLOMA ' . $cohort['code'];
    $baseId = $current['base_template_id'] ?? null;
    if ($current === null && input('base_id') !== '') {
        $allowed = array_column(base_templates_for($organizationId), 'id');
        $baseId = in_array((int) input('base_id'), array_map('intval', $allowed), true) ? (int) input('base_id') : null;
    }
    $inherit = $current ?? ($baseId ? db_one('SELECT * FROM certificate_templates WHERE id = ?', [$baseId]) : null);
} elseif ($templateId !== '') {
    $current = ctype_digit($templateId) ? db_one('SELECT * FROM certificate_templates WHERE id = ? AND cohort_id IS NULL', [$templateId]) : null;
    if ($current === null) {
        flash('error', 'La plantilla no existe.');
        redirect('PHP/Templates.php');
    }
    $organizationId = $current['organization_id'] !== null ? (int) $current['organization_id'] : null;
    $name = $current['name'];
    $baseId = $current['base_template_id'];
    $inherit = $current;
} else {
    $organizationId = input('organization_id') === '' ? null : (ctype_digit(input('organization_id')) ? (int) input('organization_id') : -1);
    $name = mb_strtoupper(trim(preg_replace('/\s+/', ' ', input('name'))));
    $baseId = null;
    $inherit = null;
    if ($name === '' || mb_strlen($name) > 100 || str_starts_with($name, 'DIPLOMA ')) {
        back_with_draft('Escriba un nombre para la plantilla (hasta 100 caracteres; no puede empezar por «Diploma », reservado a las cohortes).');
    }
    if ($organizationId !== null && db_one("SELECT id FROM organizations WHERE id = ? AND status = 'active'", [$organizationId]) === null) {
        back_with_draft('Seleccione una organización válida.');
    }
}
if ($cohort === null && !($organizationId === null ? is_institution_admin() : can_write_organization($organizationId))) {
    flash('error', $organizationId === null ? 'Solo un administrador de la universidad modifica plantillas institucionales.' : 'No tiene permiso para modificar plantillas de esa organización.');
    redirect($templateId !== '' ? 'PHP/Templates.php' : $back);
}
if ($current !== null && !$current['is_active']) {
    back_with_draft('Mientras diseñaba, otra persona guardó una versión más nueva. Abra el diseñador de nuevo para partir de ella.');
}
if ($cohort !== null && (string) ($current['id'] ?? '') !== $templateId) {
    back_with_draft('Mientras diseñaba, otra persona guardó una versión del diseño. Abra el diseñador de nuevo para partir de ella.');
}

// ---------- Validación ----------
$size = isset(PAGE_SIZES[input('page_size')]) ? input('page_size') : 'letter';
$orientation = isset(ORIENTATIONS[input('orientation')]) ? input('orientation') : 'landscape';
[$layout, $errors] = normalize_layout(json_decode(input('layout'), true), $size, $orientation);

$slots = [];
if ($cohort !== null && !$errors) {
    $eligible = [];
    foreach (eligible_signers($cohort) as $s) {
        $eligible[(int) $s['id']] = $s;
    }
    $posted = is_array($_POST['signers'] ?? null) ? $_POST['signers'] : [];
    $used = [];
    foreach (layout_signature_slots($layout) as $slot) {
        $value = (string) ($posted[$slot] ?? '');
        if ($value === '') {
            continue;
        }
        $signer = ctype_digit($value) ? ($eligible[(int) $value] ?? null) : null;
        if ($signer === null) {
            $errors[] = "Casilla $slot: ese firmante no puede firmar diplomas de esta cohorte.";
        } elseif (!signer_is_current($signer)) {
            $errors[] = "Casilla $slot: la firma de {$signer['full_name']} no está vigente.";
        } elseif (isset($used[(int) $value])) {
            $errors[] = "{$signer['full_name']} está en dos casillas.";
        } else {
            $used[(int) $value] = true;
            $slots[$slot] = (int) $value;
        }
    }
}
if ($errors) {
    back_with_draft('No se guardó: ' . implode(' ', $errors));
}

$backgroundPath = $inherit['background_path'] ?? null;
if (input('remove_background') === '1') {
    $backgroundPath = null;
}
if (upload_present('background')) {
    [$stored, $error] = store_image('background', 'templates', BACKGROUND_MAX_BYTES, true);
    if ($error !== null) {
        back_with_draft('Fondo: ' . $error);
    }
    $backgroundPath = $stored['path'];
}

// ---------- Guardar la versión ----------
try {
    $newId = with_transaction(function () use ($cohort, $organizationId, $name, $baseId, $size, $orientation, $layout, $backgroundPath, $slots, $current): int {
        if ($current === null && $cohort === null
            && db_one('SELECT id FROM certificate_templates WHERE cohort_id IS NULL AND organization_id <=> ? AND name = ? LIMIT 1', [$organizationId, $name]) !== null) {
            throw new DomainException('Ya existe una plantilla con ese nombre en esa organización.');
        }
        $version = (int) db_one(
            'SELECT COALESCE(MAX(version), 0) AS v FROM certificate_templates WHERE organization_id <=> ? AND name = ? FOR UPDATE',
            [$organizationId, $name]
        )['v'] + 1;
        $row = [
            'organization_id' => $organizationId,
            'cohort_id' => $cohort['id'] ?? null,
            'base_template_id' => $baseId,
            'name' => $name,
            'version' => $version,
            'orientation' => $orientation,
            'page_size' => $size,
            'layout' => json_encode($layout, JSON_UNESCAPED_UNICODE),
            'background_path' => $backgroundPath,
            'created_by' => $_SESSION['Id_User'],
        ];
        db_run(
            sprintf('INSERT INTO certificate_templates (%s) VALUES (%s)', implode(', ', array_map(fn ($c) => "`$c`", array_keys($row))), implode(', ', array_fill(0, count($row), '?'))),
            array_values($row)
        );
        $id = (int) db()->insert_id;
        db_run('UPDATE certificate_templates SET is_active = 0 WHERE organization_id <=> ? AND name = ? AND id <> ?', [$organizationId, $name, $id]);
        audit('create', 'certificate_templates', $id, $current !== null ? ['id' => $current['id'], 'version' => $current['version']] : null,
            ['name' => $name, 'version' => $version, 'cohort_id' => $row['cohort_id'], 'elements' => count($layout['elements']), 'background' => $backgroundPath]);

        if ($cohort !== null) {
            $before = db_all('SELECT signer_id, sort_order FROM cohort_signers WHERE cohort_id = ? ORDER BY sort_order', [$cohort['id']]);
            db_run('DELETE FROM cohort_signers WHERE cohort_id = ?', [$cohort['id']]);
            foreach ($slots as $slot => $signerId) {
                db_run('INSERT INTO cohort_signers (cohort_id, signer_id, sort_order) VALUES (?, ?, ?)', [$cohort['id'], $signerId, $slot]);
            }
            $after = array_map(fn ($s, $id) => ['signer_id' => $id, 'sort_order' => $s], array_keys($slots), $slots);
            if (array_map('intval', array_column($before, 'signer_id', 'sort_order')) !== $slots) {
                audit('update', 'cohort_signers', $cohort['id'], ['signers' => $before], ['signers' => $after]);
            }
        }
        return $id;
    });
} catch (DomainException $error) {
    back_with_draft($error->getMessage());
} catch (Throwable $error) {
    fail($error, 'No se pudo guardar el diseño.', $back);
}

$version = db_one('SELECT version FROM certificate_templates WHERE id = ?', [$newId])['version'];
$missing = $cohort !== null ? array_diff(layout_signature_slots($layout), array_keys($slots)) : [];
flash('success', 'Diseño guardado (versión ' . $version . ').');
if ($missing) {
    flash('info', 'Faltan firmantes en las casillas ' . implode(', ', $missing) . ': asígnelos antes de emitir.');
}
redirect($cohort !== null ? 'PHP/Template_Designer.php?cohort=' . $cohort['id'] : 'PHP/Template_Designer.php?template=' . $newId);
