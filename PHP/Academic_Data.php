<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalogs.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$selected = $_GET['Register_Type'] ?? '';
$selected = is_string($selected) && catalog($selected) ? $selected : '';

page_start('Registrar datos académicos', 'academic_data');
?>
            <div class="container">
                <h2>Registrar datos académicos</h2>

                <div class="mb-4" style="max-width: 420px">
                    <label for="Register_Type" class="form-label">¿Qué desea registrar?</label>
                    <select id="Register_Type" name="Register_Type" class="form-select" data-section-switch="#catalog-forms">
                        <option value="">Seleccione…</option>
<?php foreach (catalogs() as $key => $catalog): ?>
                        <option value="<?= e($key) ?>"<?= $key === $selected ? ' selected' : '' ?>><?= e($catalog['label']) ?></option>
<?php endforeach; ?>
                    </select>
                </div>

                <div id="catalog-forms">
<?php foreach (catalogs() as $key => $catalog): ?>
                    <form data-section="<?= e($key) ?>" hidden action="<?= e(url('Configuration/Academic_Data.php')) ?>" method="POST">
                        <?= csrf_field() ?>
                        <input type="hidden" name="Register_Type" value="<?= e($key) ?>">
                        <h3>Nuevo: <?= e($catalog['singular']) ?></h3>
                        <div class="row g-3">
<?php foreach ($catalog['fields'] as $name => $field): ?>
                            <div class="col-md-6"><?= render_catalog_field($key, $name, $field, 'new_' . $key) ?></div>
<?php endforeach; ?>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary" data-confirm="¿Registrar este <?= e($catalog['singular']) ?>?">Guardar</button>
                        </div>
                    </form>
<?php endforeach; ?>
                </div>
            </div>
<?php
page_end();
