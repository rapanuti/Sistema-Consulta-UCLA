<?php
/**
 * Parte pública (sin sesión): verificación de diplomas y búsqueda por cédula.
 * Solo muestra lo que dice el diploma emitido (su snapshot), con la cédula enmascarada.
 */

declare(strict_types=1);

require_once __DIR__ . '/issuance.php';

const PUBLIC_SEARCH_LIMIT = 20;      // búsquedas por cédula
const PUBLIC_CODE_LIMIT = 30;        // verificaciones por código
const PUBLIC_WINDOW_SECONDS = 600;   // en 10 minutos, por dirección IP

/** «V-12345678» → «V-•••••678»: confirma a quien ya conoce la cédula sin revelarla. */
function mask_document(string $type, string $number): string
{
    $visible = 3;
    return $type . '-' . str_repeat('•', max(0, strlen($number) - $visible)) . substr($number, -$visible);
}

/**
 * Límite de consultas por IP en una ventana de tiempo (contra búsquedas masivas de cédulas).
 * Guarda solo una huella de la IP, no la IP. @return bool true si todavía se permite
 */
function rate_limit(string $bucket, int $max, int $seconds): bool
{
    $dir = storage_root() . '/ratelimit';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        return true;
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $file = $dir . '/' . hash('sha256', $bucket . '|' . $ip . '|' . env('APP_KEY', 'ucla')) . '.json';
    $handle = fopen($file, 'c+');
    if ($handle === false) {
        return true;
    }
    flock($handle, LOCK_EX);
    $now = time();
    $hits = array_values(array_filter(json_decode((string) stream_get_contents($handle), true) ?: [], fn ($t) => is_int($t) && $t > $now - $seconds));
    $allowed = count($hits) < $max;
    if ($allowed) {
        $hits[] = $now;
    }
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($hits));
    flock($handle, LOCK_UN);
    fclose($handle);
    return $allowed;
}

/** Certificado por su identificador público (UUID) o su código impreso. */
function find_public_certificate(?string $publicId, ?string $code): ?array
{
    $sql = 'SELECT c.*, rb.book_number, o.name AS organization_name, o.linkedin_organization_id
            FROM certificates c
            JOIN registry_books rb ON rb.id = c.registry_book_id
            JOIN organizations o ON o.id = rb.organization_id
            WHERE ';
    if ($publicId !== null && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $publicId)) {
        return db_one($sql . 'c.public_id = ?', [$publicId]);
    }
    if ($code !== null) {
        $code = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $code));
        if (strlen($code) === 10) {
            return db_one($sql . 'c.verification_code = ?', [substr($code, 0, 4) . '-' . substr($code, 4, 4) . '-' . substr($code, 8, 2)]);
        }
    }
    return null;
}

/** Enlace «Agregar a mi perfil» de LinkedIn, ya relleno. */
function linkedin_add_url(array $certificate, array $snapshot): string
{
    $data = $snapshot['data'];
    $params = [
        'startTask' => 'CERTIFICATION_NAME',
        'name' => $data['tipo'] . ' ' . $data['programa'],
        'issueYear' => date('Y', strtotime($certificate['issued_on'])),
        'issueMonth' => (int) date('n', strtotime($certificate['issued_on'])),
        'certUrl' => $snapshot['verify_url'],
        'certId' => $certificate['verification_code'],
    ];
    $orgId = $certificate['linkedin_organization_id'] ?: env('LINKEDIN_ORGANIZATION_ID');
    if ($orgId) {
        $params['organizationId'] = $orgId;
    } else {
        $params['organizationName'] = 'Universidad Centroccidental Lisandro Alvarado';
    }
    return 'https://www.linkedin.com/profile/add?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * @param array{description?: string} $share vista previa al compartir el enlace (WhatsApp, LinkedIn…)
 * @param list<string> $css hojas de estilo propias de la página
 */
function public_page_start(string $title, string $active = '', array $share = [], array $css = []): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> · UCLA</title>
<?php if ($share): ?>
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Universidad Centroccidental «Lisandro Alvarado»">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($share['description'] ?? '') ?>">
    <meta property="og:image" content="<?= e(public_base_url() . '/Images/logo_UCLA.png') ?>">
    <meta name="description" content="<?= e($share['description'] ?? '') ?>">
<?php endif; ?>
    <link rel="stylesheet" href="<?= e(url('bootstrap/css/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/boxicons@2.1.4/css/boxicons.min.css">
    <link rel="stylesheet" href="<?= e(url('CSS/diploma.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('CSS/public.css')) ?>">
<?php foreach ($css as $file): ?>
    <link rel="stylesheet" href="<?= e(url($file)) ?>">
<?php endforeach; ?>
</head>
<body class="public">
    <header class="public-header">
        <div class="container d-flex align-items-center gap-3">
            <img src="<?= e(url('Images/logo_UCLA.png')) ?>" alt="" height="40">
            <div class="me-auto lh-sm">
                <strong class="d-none d-md-inline">Universidad Centroccidental «Lisandro Alvarado»</strong><strong class="d-md-none">UCLA</strong><br>
                <small class="text-muted">Verificación de diplomas</small>
            </div>
            <nav class="d-flex gap-1">
                <a class="btn btn-sm <?= $active === 'verify' ? 'btn-primary' : 'btn-light' ?>" href="<?= e(url('Verify.php')) ?>">Verificar<span class="d-none d-sm-inline"> código</span></a>
                <a class="btn btn-sm <?= $active === 'search' ? 'btn-primary' : 'btn-light' ?>" href="<?= e(url('Search.php')) ?>">Buscar<span class="d-none d-sm-inline"> por cédula</span></a>
            </nav>
        </div>
    </header>
    <main class="container py-4">
<?php
}

/** @param list<string> $js scripts propios de la página */
function public_page_end(array $js = []): void
{
    ?>
    </main>
    <footer class="container pb-4 small text-muted">
        Los diplomas de la UCLA se verifican aquí con el código impreso o el QR. Ante cualquier duda, escriba a la organización que lo emitió.
    </footer>
    <script src="<?= e(url('JS/public.js')) ?>"></script>
<?php foreach ($js as $file): ?>
    <script src="<?= e(url($file)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
