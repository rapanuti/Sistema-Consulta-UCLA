<?php
/**
 * Búsqueda pública por cédula completa y exacta: muestra el nombre y los diplomas vigentes.
 * Va por POST para que la cédula no quede en la dirección, el historial ni los registros del servidor.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/diploma.php';
require_once __DIR__ . '/includes/public.php';

$type = 'V';
$number = '';
$results = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sent = $_POST['csrf_token'] ?? '';
    $type = in_array($_POST['document_type'] ?? '', ['V', 'E', 'P'], true) ? $_POST['document_type'] : 'V';
    $number = preg_replace('/[^0-9A-Za-z]/', '', (string) ($_POST['document_number'] ?? ''));
    $number = $type === 'P' ? strtoupper($number) : ltrim($number, '0');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        $error = 'La página estuvo abierta mucho tiempo. Vuelva a intentarlo.';
    } elseif ($type !== 'P' && !preg_match('/^[0-9]{5,9}$/', $number) || $type === 'P' && !preg_match('/^[0-9A-Z]{5,15}$/', $number)) {
        $error = 'Escriba la cédula completa, solo con números (sin puntos).';
    } elseif (!rate_limit('search', PUBLIC_SEARCH_LIMIT, PUBLIC_WINDOW_SECONDS)) {
        $error = 'Hizo demasiadas búsquedas seguidas. Espere unos minutos y vuelva a intentarlo.';
        http_response_code(429);
    } else {
        $results = db_all(
            "SELECT c.public_id, c.issued_on, c.snapshot
             FROM certificates c
             JOIN enrollments e ON e.id = c.enrollment_id
             JOIN persons p ON p.id = e.person_id
             WHERE p.document_type = ? AND p.document_number = ? AND c.status = 'issued'
             ORDER BY c.issued_on DESC, c.id DESC
             LIMIT 100",
            [$type, $number]
        );
    }
}

public_page_start('Buscar diplomas por cédula', 'search');
?>
        <div class="public-card mx-auto" style="max-width: 720px">
            <h1 class="h4 mb-1">Buscar diplomas por cédula</h1>
            <p class="text-muted">Escriba la cédula completa. Se muestran solo los diplomas vigentes emitidos en este sistema. <a href="<?= e(url('Verify_Guide.php')) ?>" class="text-nowrap"><i class="bx bx-play-circle"></i> Vea cómo se hace</a></p>
<?php if ($error): ?>
            <div class="alert alert-warning"><?= e($error) ?></div>
<?php endif; ?>
            <form method="POST" action="<?= e(url('Search.php')) ?>" class="row g-2 mb-2" autocomplete="off">
                <?= csrf_field() ?>
                <div class="col-4 col-sm-3">
                    <label class="visually-hidden" for="document_type">Tipo de documento</label>
                    <select class="form-select form-select-lg" id="document_type" name="document_type">
<?php foreach (['V' => 'V', 'E' => 'E', 'P' => 'Pasaporte'] as $k => $label): ?>
                        <option value="<?= $k ?>"<?= $type === $k ? ' selected' : '' ?>><?= $label ?></option>
<?php endforeach; ?>
                    </select>
                </div>
                <div class="col-8 col-sm-6">
                    <label class="visually-hidden" for="document_number">Número de cédula</label>
                    <input class="form-control form-control-lg" id="document_number" name="document_number" inputmode="numeric" required maxlength="20" placeholder="Ej.: 12345678">
                </div>
                <div class="col-12 col-sm-3 d-grid">
                    <button class="btn btn-primary btn-lg" type="submit">Buscar</button>
                </div>
            </form>
<?php if ($results !== null): ?>
            <hr>
<?php if (!$results): ?>
            <p class="mb-0">No hay diplomas vigentes para <strong class="text-nowrap"><?= e(mask_document($type, $number)) ?></strong>.
                Los diplomas emitidos antes de este sistema todavía no aparecen aquí.</p>
<?php else:
    $first = json_decode($results[0]['snapshot'], true); ?>
            <p class="mb-3"><strong><?= e($first['data']['nombre']) ?></strong> · <span class="text-nowrap"><?= e(mask_document($type, $number)) ?></span></p>
            <div class="list-group">
<?php foreach ($results as $r):
        $s = json_decode($r['snapshot'], true)['data']; ?>
                <a class="list-group-item list-group-item-action d-flex align-items-center gap-3" href="<?= e(url('Verify.php?id=' . $r['public_id'])) ?>">
                    <i class="bx bxs-badge-check text-success fs-3"></i>
                    <span class="me-auto">
                        <strong><?= e((string) $s['tipo']) ?> «<?= e($s['programa']) ?>»</strong><br>
                        <small class="text-muted"><?= e($s['organizacion']) ?> · <?= e(date_long_es($r['issued_on'])) ?></small>
                    </span>
                    <i class="bx bx-chevron-right"></i>
                </a>
<?php endforeach; ?>
            </div>
<?php endif; ?>
<?php endif; ?>
        </div>
<?php
public_page_end();
