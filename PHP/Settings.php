<?php
/** Ajustes del sistema (solo administradores de la UCLA): por ahora, la dirección pública del QR. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/issuance.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

[$publicUrl, $source] = configured_public_base_url();
$current = current_site_url();
$issued = (int) db_one('SELECT COUNT(*) AS n FROM certificates')['n'];
$usedBases = $issued > 0
    ? array_column(db_all("SELECT DISTINCT SUBSTRING_INDEX(JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.verify_url')), '/Verify.php', 1) AS base FROM certificates"), 'base')
    : [];

page_start('Ajustes', 'settings');
?>
            <div class="container" style="max-width: 860px">
                <h2 class="mb-1">Ajustes</h2>
                <p class="text-muted mb-4">Configuración que define quien instala el sistema en su servidor.</p>

                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-1"><i class="bx bx-link-alt"></i> Dirección pública del sistema</h5>
                        <p class="text-muted">
                            Es la dirección donde está publicado el sistema. Va impresa en el código QR de cada diploma
                            (<code>…/Verify.php?id=…</code>) y es la que abre quien lo escanea.
                        </p>

<?php if ($source === null): ?>
                        <div class="alert alert-warning"><i class="bx bx-error"></i>
                            <strong>Todavía no está definida.</strong> Hasta que la defina no se pueden emitir diplomas.
                        </div>
<?php elseif ($source === 'env'): ?>
                        <div class="alert alert-info"><i class="bx bx-server"></i>
                            La fijó el servidor en <code>.env</code> (<code>PUBLIC_BASE_URL</code>) y manda sobre este ajuste.
                            Para cambiarla aquí, quite esa variable.
                        </div>
<?php endif; ?>
<?php if ($publicUrl !== null): ?>
                        <p class="mb-3">Dirección actual: <strong><?= e($publicUrl) ?></strong>
                            <a class="ms-2 small" href="<?= e($publicUrl . '/Verify.php') ?>" target="_blank" rel="noopener">Probar <i class="bx bx-link-external"></i></a>
<?php if (is_local_url($publicUrl)): ?>
                            <br><small class="text-warning-emphasis"><i class="bx bx-error"></i> Es una dirección local: los QR solo funcionarán en este equipo. Sirve para pruebas, no para diplomas reales.</small>
<?php endif; ?>
                        </p>
<?php endif; ?>

<?php if ($source !== 'env'): ?>
                        <form method="POST" action="<?= e(url('Configuration/Process_Settings.php')) ?>">
                            <?= csrf_field() ?>
                            <label class="form-label" for="public_url">Dirección pública</label>
                            <div class="input-group mb-2">
                                <input class="form-control" type="url" id="public_url" name="public_url" required maxlength="200"
                                       placeholder="https://diplomas.ucla.edu.ve" value="<?= e($publicUrl ?? '') ?>" spellcheck="false" autocomplete="off">
                                <button class="btn btn-outline-secondary" type="button" onclick="document.getElementById('public_url').value = this.dataset.url" data-url="<?= e($current) ?>">Usar la dirección actual</button>
                            </div>
                            <div class="form-text mb-3">
                                Escriba la dirección completa con <code>https://</code>; si el sistema está en una carpeta, inclúyala
                                (p. ej. <code>https://www.ucla.edu.ve/diplomas</code>). Ahora mismo lo está usando desde <code><?= e($current) ?></code>.
                            </div>
<?php if ($issued > 0): ?>
                            <div class="alert alert-danger small">
                                <strong>Ya hay <?= $issued ?> diploma(s) emitido(s)</strong> con su QR apuntando a
                                <?= implode(', ', array_map(fn ($b) => '<code>' . e($b) . '</code>', $usedBases)) ?>.
                                Cambiar la dirección <strong>no cambia esos QR</strong>: la dirección anterior debe seguir funcionando
                                (o redirigir a la nueva) para que se sigan pudiendo verificar.
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="confirm_change" name="confirm_change" value="1">
                                    <label class="form-check-label" for="confirm_change">Entiendo: la dirección anterior seguirá funcionando o redirigirá a la nueva.</label>
                                </div>
                            </div>
<?php endif; ?>
                            <button class="btn btn-primary" type="submit">Guardar dirección</button>
                        </form>
<?php endif; ?>
                    </div>
                </div>
            </div>
<?php
page_end();
