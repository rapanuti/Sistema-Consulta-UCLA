<?php
/** Ayuda: recorridos animados por tarea. Sin video: una réplica de la pantalla y pasos con subtítulos. */

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/help.php';
require_once __DIR__ . '/../includes/layout.php';

// La Ayuda es para el personal y también para las aliadas (con sus propios recorridos).
if (!is_logged_in() || (!is_staff() && !partner_roles((int) $_SESSION['Id_User']))) {
    require_login();
}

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
                    También se abren con el botón <span class="text-nowrap"><i class="bx bx-help-circle"></i> ¿Cómo se hace?</span> de las pantallas principales.</p>
                <div class="row g-3">
<?php foreach (help_tours() as $k => $t): ?>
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

                <?= help_player($tour) ?>
<?php if ($tour['key'] === 'verificar'): ?>
                <p class="small text-muted mt-2">Este recorrido también está abierto al público, sin usuario: <a href="<?= e(url('Verify_Guide.php')) ?>" target="_blank" rel="noopener">Cómo verificar un diploma</a>. Puede compartir ese enlace.</p>
<?php endif; ?>
<?php endif; ?>
            </div>
<?php
page_end();
