<?php
/**
 * Verificación pública de un diploma: por el enlace del QR (?id=<uuid>) o por el código impreso.
 * Muestra lo que dice el diploma emitido, con la cédula enmascarada. Sin sesión.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/diploma.php';
require_once __DIR__ . '/includes/public.php';

$publicId = isset($_GET['id']) ? strtolower(trim((string) $_GET['id'])) : null;
$code = isset($_GET['code']) ? trim((string) $_GET['code']) : null;
$limited = false;
$certificate = null;

if ($code !== null && $code !== '') {
    if (!rate_limit('code', PUBLIC_CODE_LIMIT, PUBLIC_WINDOW_SECONDS)) {
        $limited = true;
    } else {
        $certificate = find_public_certificate(null, $code);
        if ($certificate !== null) {
            redirect('Verify.php?id=' . $certificate['public_id']);
        }
    }
} elseif ($publicId !== null) {
    $certificate = find_public_certificate($publicId, null);
}

if ($certificate !== null && isset($_GET['pdf']) && $certificate['status'] === 'issued') {
    send_certificate_pdf($certificate, $_GET['pdf'] === 'ver');
}

$searched = ($publicId !== null && $publicId !== '') || ($code !== null && $code !== '');
if ($searched && $certificate === null) {
    http_response_code($limited ? 429 : 404);
}

if ($certificate === null):
    public_page_start('Verificar diploma', 'verify'); ?>
        <div class="public-card mx-auto" style="max-width: 560px">
            <h1 class="h4 mb-1">Verificar un diploma</h1>
            <p class="text-muted">Escriba el código de verificación impreso en el diploma o escanee su código QR. <a href="<?= e(url('Verify_Guide.php')) ?>" class="text-nowrap"><i class="bx bx-play-circle"></i> Vea cómo se hace</a></p>
<?php if ($limited): ?>
            <div class="alert alert-warning">Hizo demasiadas consultas seguidas. Espere unos minutos y vuelva a intentarlo.</div>
<?php elseif ($searched): ?>
            <div class="alert alert-danger"><i class="bx bx-error-circle"></i> No hay ningún diploma de la UCLA con ese código. Revise que esté bien escrito.</div>
<?php endif; ?>
            <form method="GET" action="<?= e(url('Verify.php')) ?>" class="d-flex gap-2">
                <label class="visually-hidden" for="code">Código de verificación</label>
                <input class="form-control form-control-lg code-input" id="code" name="code" required maxlength="20"
                       placeholder="XXXX-XXXX-XX" autocomplete="off" autocapitalize="characters" spellcheck="false" value="<?= e((string) $code) ?>">
                <button class="btn btn-primary btn-lg" type="submit">Verificar</button>
            </form>
        </div>
<?php
    public_page_end();
    exit;
endif;

$snapshot = json_decode($certificate['snapshot'], true);
$data = $snapshot['data'];
$masked = mask_document($snapshot['person']['document_type'], $snapshot['person']['document_number']);
$valid = $certificate['status'] === 'issued';
$replacement = $valid ? null : db_one("SELECT public_id FROM certificates WHERE replaces_certificate_id = ? AND status = 'issued'", [$certificate['id']]);
$diploma = render_diploma($snapshot['layout'], $snapshot['page_size'], $snapshot['orientation'], ['documento' => $masked] + $data, snapshot_assets($snapshot), false);
$link = $snapshot['verify_url'];
$fecha = fn (string $d) => date_long_es($d);
// La vista previa al compartir no lleva el nombre ni la cédula: solo qué diploma es y su estado.
public_page_start($valid ? 'Diploma válido de la UCLA' : 'Diploma anulado', 'verify', [
    'description' => (string) $data['tipo'] . ' «' . $data['programa'] . '» · ' . $data['organizacion'] . ' · código ' . $certificate['verification_code'],
]);
?>
        <div class="row g-4">
            <div class="col-lg-8">
<?php if ($valid): ?>
                <div class="status-banner status-valid mb-3">
                    <i class="bx bxs-badge-check"></i>
                    <div><strong>Diploma válido.</strong> Fue emitido por la UCLA y no ha sido anulado.</div>
                </div>
<?php else: ?>
                <div class="status-banner status-revoked mb-3">
                    <i class="bx bxs-x-circle"></i>
                    <div>
                        <strong>Diploma anulado</strong> el <?= e($fecha(substr((string) $certificate['revoked_at'], 0, 10))) ?>. No tiene validez.
<?php if ($replacement): ?>
                        <br><a href="<?= e(url('Verify.php?id=' . $replacement['public_id'])) ?>">Ver el diploma que lo reemplaza</a>
<?php endif; ?>
                    </div>
                </div>
<?php endif; ?>
                <div class="diploma-frame<?= $valid ? '' : ' is-revoked' ?>" aria-label="Imagen del diploma"><?= $diploma ?></div>
            </div>
            <div class="col-lg-4">
                <div class="public-card">
                    <h1 class="h5 mb-3"><?= e($data['nombre']) ?></h1>
                    <dl class="facts mb-3">
                        <dt>Cédula</dt>
                        <dd><?= e($masked) ?></dd>
                        <dt><?= e((string) $data['tipo']) ?></dt>
                        <dd><?= e($data['programa']) ?><?= (string) ($data['horas'] ?? '') !== '' ? ' · ' . e($data['horas']) . ' horas' : '' ?></dd>
                        <dt>Organización</dt>
                        <dd><?= e($data['organizacion']) ?></dd>
<?php if ((string) ($data['registro_estudio'] ?? '') !== ''): ?>
                        <dt>Registro del estudio</dt>
                        <dd><?= e($data['registro_estudio']) ?></dd>
<?php endif; ?>
<?php if (!empty($snapshot['endorsement'])): ?>
                        <dt>Avalado por</dt>
                        <dd><?= e($snapshot['endorsement']['partner']) ?></dd>
<?php endif; ?>
                        <dt>Emitido</dt>
                        <dd><?= e($fecha($certificate['issued_on'])) ?></dd>
                        <dt>Código de verificación</dt>
                        <dd><code><?= e($certificate['verification_code']) ?></code></dd>
                        <dt>Registro</dt>
                        <dd><?= e($certificate['registration_number']) ?><br><small class="text-muted"><?= e($data['registro']) ?></small></dd>
                    </dl>
<?php if ($valid): ?>
                    <div class="d-grid gap-2">
                        <a class="btn btn-primary" href="<?= e(url('Verify.php?id=' . $certificate['public_id'] . '&pdf=1')) ?>"><i class="bx bxs-file-pdf"></i> Descargar PDF</a>
                        <a class="btn btn-outline-primary" href="<?= e(linkedin_add_url($certificate, $snapshot)) ?>" target="_blank" rel="noopener noreferrer"><i class="bx bxl-linkedin-square"></i> Agregar a LinkedIn</a>
                        <button class="btn btn-light" type="button" data-copy="<?= e($link) ?>"><i class="bx bx-link"></i> Copiar enlace</button>
                    </div>
                    <p class="small text-muted mt-3 mb-1">Huella del PDF (SHA-256), para comprobar que una copia no fue alterada:</p>
                    <p class="fingerprint text-muted mb-0"><?= e((string) $certificate['pdf_sha256']) ?></p>
<?php endif; ?>
                </div>
            </div>
        </div>
<?php
public_page_end();
