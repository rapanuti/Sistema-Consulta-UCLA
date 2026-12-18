<?php
/**
 * Diseño común del panel: encabezado, menú lateral, avisos y scripts.
 * Uso: page_start('Título', 'clave-menu', ['datatables' => true]); … page_end();
 */

declare(strict_types=1);

/** Menú del portal de las organizaciones aliadas (sus usuarios no entran al panel de la UCLA). */
const PARTNER_MENU = [
    'ALIADA' => [
        ['key' => 'endorsements', 'label' => 'Diplomas por avalar', 'icon' => 'bx-check-shield', 'href' => 'PHP/Partner_Endorsements.php'],
        ['key' => 'partner_certificates', 'label' => 'Diplomas emitidos', 'icon' => 'bx-certification', 'href' => 'PHP/Partner_Certificates.php'],
    ],
];

const MENU = [
    'MENÚ' => [
        ['key' => 'dashboard', 'label' => 'Panel principal', 'icon' => 'bx-home-alt', 'href' => 'PHP/Dashboard.php'],
        ['key' => 'students', 'label' => 'Estudiantes', 'icon' => 'bx-group', 'soon' => true],
        ['key' => 'studies', 'label' => 'Estudios', 'icon' => 'bx-book-bookmark', 'children' => [
            ['key' => 'academic_data', 'label' => 'Registrar datos académicos', 'href' => 'PHP/Academic_Data.php'],
            ['key' => 'academic_consultation', 'label' => 'Consultar datos académicos', 'href' => 'PHP/Academic_Consultation.php'],
            ['key' => 'register_study', 'label' => 'Registrar estudio', 'href' => 'PHP/Register_Study.php'],
            ['key' => 'study_information', 'label' => 'Consultar estudios', 'href' => 'PHP/Study_Information.php'],
        ]],
        ['key' => 'programs', 'label' => 'Programas y cohortes', 'icon' => 'bx-certification', 'href' => 'PHP/Programs.php'],
        ['key' => 'templates', 'label' => 'Plantillas de diploma', 'icon' => 'bx-palette', 'href' => 'PHP/Templates.php'],
        ['key' => 'registry_books', 'label' => 'Libros de registro', 'icon' => 'bx-book', 'href' => 'PHP/Registry_Books.php'],
        ['key' => 'organizations', 'label' => 'Organizaciones', 'icon' => 'bx-buildings', 'children' => [
            ['key' => 'partners', 'label' => 'Aliadas y coorganizadores', 'href' => 'PHP/Partners.php'],
            ['key' => 'signers', 'label' => 'Firmantes', 'href' => 'PHP/Signers.php'],
            ['key' => 'logos', 'label' => 'Logos', 'href' => 'PHP/Logos.php'],
        ]],
    ],
    'PERFIL' => [
        ['key' => 'users', 'label' => 'Usuarios', 'icon' => 'bx-user-plus', 'href' => 'PHP/Users.php', 'admin' => true],
        ['key' => 'settings', 'label' => 'Ajustes', 'icon' => 'bx-cog', 'soon' => true],
    ],
];

$GLOBALS['page_options'] = [];

function page_start(string $title, string $active, array $options = []): void
{
    $GLOBALS['page_options'] = $options;
    $datatables = !empty($options['datatables']);
    ?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title) ?> · UCLA</title>
    <link rel="stylesheet" href="<?= e(url('bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css">
<?php if ($datatables): ?>
    <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css">
<?php endif; ?>
    <link rel="stylesheet" href="<?= e(url('CSS/Sidebar.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('CSS/macos.css')) ?>">
<?php foreach ($options['css'] ?? [] as $css): ?>
    <link rel="stylesheet" href="<?= e(url($css)) ?>">
<?php endforeach; ?>
</head>

<body>
    <header class="header">
        <div class="header_container">
            <img src="<?= e(url('Images/logo_UCLA.png')) ?>" alt="Logo de la UCLA" class="header_img">
            <a href="<?= e(url(is_staff() ? 'PHP/Dashboard.php' : 'PHP/Partner_Endorsements.php')) ?>" class="header_logo">UCLA</a>
            <span class="header_user"><i class="bx bx-user-circle"></i> <?= e(current_user_name()) ?></span>
            <div class="header_toggle">
                <i class="bx bx-menu" id="header-toggle"></i>
            </div>
        </div>
    </header>

    <div class="nav" id="navbar">
        <nav class="nav_container">
            <div>
                <a href="<?= e(url(is_staff() ? 'PHP/Dashboard.php' : 'PHP/Partner_Endorsements.php')) ?>" class="nav_link nav_logo">
                    <i class="bx bx-chevrons-right nav_icon"></i>
                    <span class="nav_logo-name">UCLA</span>
                </a>
                <div class="nav_list">
<?php foreach (is_staff() ? MENU : PARTNER_MENU as $section => $items): ?>
                    <div class="nav_items">
                        <h3 class="nav_subtitle"><?= e($section) ?></h3>
<?php foreach ($items as $item):
    if (!empty($item['admin']) && !is_institution_admin()) {
        continue;
    } ?>
<?php if (!empty($item['children'])):
    $isOpen = in_array($active, array_column($item['children'], 'key'), true); ?>
                        <div class="nav_dropdown<?= $isOpen ? ' is-open' : '' ?>">
                            <a href="#" class="nav_link<?= $isOpen ? ' active' : '' ?>">
                                <i class="bx <?= e($item['icon']) ?> nav_icon"></i>
                                <span class="nav_name"><?= e($item['label']) ?></span>
                                <i class="bx bx-chevron-down nav_dropdown-icon"></i>
                            </a>
                            <div class="nav_dropdown-collapse">
                                <div class="nav_dropdown-content">
<?php foreach ($item['children'] as $child): ?>
                                    <a href="<?= e(url($child['href'])) ?>" class="nav_dropdown-item<?= $child['key'] === $active ? ' is-current' : '' ?>"><?= e($child['label']) ?></a>
<?php endforeach; ?>
                                </div>
                            </div>
                        </div>
<?php elseif (!empty($item['soon'])): ?>
                        <span class="nav_link is-disabled" title="Disponible próximamente">
                            <i class="bx <?= e($item['icon']) ?> nav_icon"></i>
                            <span class="nav_name"><?= e($item['label']) ?> <small class="nav_soon">Pronto</small></span>
                        </span>
<?php else: ?>
                        <a href="<?= e(url($item['href'])) ?>" class="nav_link<?= $item['key'] === $active ? ' active' : '' ?>">
                            <i class="bx <?= e($item['icon']) ?> nav_icon"></i>
                            <span class="nav_name"><?= e($item['label']) ?></span>
                        </a>
<?php endif; ?>
<?php endforeach; ?>
                    </div>
<?php endforeach; ?>
                </div>
            </div>

            <form action="<?= e(url('PHP/Sign_Out.php')) ?>" method="POST" class="nav_logout-form">
                <?= csrf_field() ?>
                <button type="submit" class="nav_link nav_logout">
                    <i class="bx bx-log-out nav_icon"></i>
                    <span class="nav_name">Cerrar sesión</span>
                </button>
            </form>
        </nav>
    </div>

    <main>
        <section>
<?php
}

function page_end(): void
{
    $options = $GLOBALS['page_options'];
    $flashes = take_flashes();
    ?>
        </section>
    </main>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="<?= e(url('bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/2.1.4/toastr.min.js"></script>
<?php if (!empty($options['datatables'])): ?>
    <script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<?php endif; ?>
    <script src="<?= e(url('JS/app.js')) ?>"></script>
<?php foreach ($options['js'] ?? [] as $js): ?>
    <script src="<?= e(url($js)) ?>"></script>
<?php endforeach; ?>
    <script>
        window.App && App.showFlashes(<?= json_encode($flashes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>);
    </script>
</body>

</html>
<?php
}
