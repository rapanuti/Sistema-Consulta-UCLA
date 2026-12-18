<?php
/** Público: recorrido animado que enseña a verificar un diploma y a buscar los de una persona por su cédula. */

declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/public.php';
require_once __DIR__ . '/includes/help.php';

$tour = help_public_tour();

public_page_start('Cómo verificar un diploma', 'guide', ['description' => 'Recorrido de un minuto: cómo comprobar un diploma de la UCLA con su código o su QR.'], ['CSS/tour.css']);
?>
        <div class="public-card mx-auto" style="max-width: 1080px">
            <h1 class="h4 mb-1">Cómo verificar un diploma</h1>
            <p class="text-muted">En un minuto: cómo comprobar que un diploma de la UCLA es auténtico, con su código o su QR, y cómo ver todos los diplomas de una persona con su cédula. Pulse «Reproducir» o avance paso a paso.</p>
            <?= help_player($tour) ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a class="btn btn-primary" href="<?= e(url('Verify.php')) ?>">Verificar un código</a>
                <a class="btn btn-outline-primary" href="<?= e(url('Search.php')) ?>">Buscar por cédula</a>
            </div>
        </div>
<?php
public_page_end(['JS/tour.js']);
