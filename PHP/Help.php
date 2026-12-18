<?php
/** Ayuda: recorridos animados por tarea. Sin video: una réplica de la pantalla y pasos con subtítulos. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$key = (string) ($_GET['t'] ?? '');
$tour = $key !== '' ? help_tour($key) : null;
if ($key !== '' && $tour === null) {
    flash('error', 'Ese recorrido no existe.');
    redirect('PHP/Help.php');
}

page_start($tour['title'] ?? 'Ayuda', 'help', ['css' => ['CSS/tour.css'], 'js' => $tour ? ['JS/tour.js'] : []]);
?>
            <div class="container" style="max-width: 1080px">
<?php if ($tour === null): ?>
                <h2 class="mb-1">Ayuda</h2>
                <p class="text-muted mb-4">Recorridos cortos que muestran, paso a paso y sobre la pantalla, cómo se hace cada tarea.
                    También se abren con el botón <span class="text-nowrap"><i class="bx bx-help-circle"></i> ¿Cómo se hace?</span> de cada pantalla.</p>
                <div class="row g-3">
<?php foreach (HELP_TOURS as $k => $t): ?>
                    <div class="col-md-6 col-lg-4">
                        <a class="card help-card" href="<?= e(url('PHP/Help.php?t=' . $k)) ?>">
                            <div class="card-body">
                                <i class="bx bx-play-circle"></i>
                                <h5 class="card-title mt-2 mb-1"><?= e($t['title']) ?></h5>
                                <p class="card-text small text-muted mb-2"><?= e($t['summary']) ?></p>
                                <small class="text-muted"><i class="bx bx-user"></i> <?= e($t['who']) ?> · <?= e($t['screen']) ?></small>
                            </div>
                        </a>
                    </div>
<?php endforeach; ?>
                </div>
<?php else: ?>
                <a href="<?= e(url('PHP/Help.php')) ?>" class="btn btn-sm btn-link px-0 mb-2"><i class="bx bx-chevron-left"></i> Ayuda</a>
                <h2 class="mb-1"><?= e($tour['title']) ?></h2>
                <p class="text-muted mb-3"><?= e($tour['summary']) ?> <span class="text-nowrap">(<?= count($tour['steps']) ?> pasos, cerca de <?= max(1, (int) round(count($tour['steps']) * 6.5 / 60)) ?> min)</span></p>

                <div class="tour" data-tour tabindex="0" aria-label="Recorrido animado: <?= e($tour['title']) ?>">
                    <div class="tour-frame">
                        <div class="tour-viewport">
                            <div class="tour-stage" aria-hidden="true">
                                <div class="tour-screens"><?= $tour['html'] ?></div>
                                <div class="tour-ring" hidden></div>
                                <div class="tour-cursor"><svg viewBox="0 0 24 24"><path d="M4 2l15 11.2-6.6 1 3.9 7.3-2.9 1.5-3.9-7.4L4 20.5z" fill="#fff" stroke="#1d1d1f" stroke-width="1.4" stroke-linejoin="round"/></svg></div>
                            </div>
                        </div>
                        <div class="tour-progress"><span></span></div>
                        <div class="tour-caption-bar">
                            <p class="tour-caption" aria-live="polite"></p>
                            <span class="tour-counter"></span>
                        </div>
                        <div class="tour-controls">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-tour-prev aria-label="Paso anterior"><i class="bx bx-skip-previous"></i></button>
                            <button type="button" class="btn btn-sm btn-primary" data-tour-play aria-pressed="false"><i class="bx bx-play"></i> <span>Reproducir</span></button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-tour-next aria-label="Paso siguiente"><i class="bx bx-skip-next"></i></button>
                            <button type="button" class="btn btn-sm btn-link" data-tour-restart><i class="bx bx-revision"></i> Desde el principio</button>
                            <span class="tour-keys">Espacio: pausa · ← →: pasos</span>
                        </div>
                    </div>
                    <script type="application/json"><?= json_encode(['steps' => $tour['steps']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                </div>

                <details class="mt-3 tour-transcript">
                    <summary>Los pasos en texto</summary>
                    <ol class="mt-2">
<?php foreach ($tour['steps'] as $i => $step): ?>
                        <li><a href="#" data-tour-goto="<?= $i ?>"><?= e($step['caption']) ?></a></li>
<?php endforeach; ?>
                    </ol>
                </details>
<?php endif; ?>
            </div>
<?php
page_end();
