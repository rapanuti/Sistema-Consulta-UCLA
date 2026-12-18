<?php
/**
 * Emisión de diplomas: borradores, aval, emisión con libro/folio/renglón, PDF y anulación.
 *
 * Flujo: inscripción aprobada → borrador (listo, o esperando aval si la aliada lo exige)
 * → la aliada avala o rechaza → emisión (certificado inmutable + PDF con QR y huella).
 * El certificado guarda en "snapshot" todo lo que dice el diploma: el PDF se puede volver a
 * dibujar idéntico aunque después cambien la persona, el diseño o los firmantes.
 */

declare(strict_types=1);

require_once __DIR__ . '/diploma.php';
require_once __DIR__ . '/uploads.php';
require_once APP_ROOT . '/vendor/autoload.php';

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Dompdf\Dompdf;
use Dompdf\Options;

const DRAFT_STATUSES = [
    'draft' => 'Borrador',
    'pending_endorsement' => 'Esperando aval',
    'ready' => 'Listo para emitir',
    'rejected' => 'Rechazado por la aliada',
    'issued' => 'Emitido',
    'cancelled' => 'Cancelado',
];
const OPEN_DRAFT_STATUSES = ['draft', 'pending_endorsement', 'ready', 'rejected'];
const ISSUE_BATCH_MAX = 300;
const REVOCATION_MIN_CHARS = 10;
/** Alfabeto del código de verificación: sin 0/O, 1/I/L ni U, para que se lea sin dudas. */
const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

// ---------- Identificadores ----------

function uuid_v4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** Código corto impreso en el diploma: XXXX-XXXX-XX (≈ 50 bits). */
function new_verification_code(): string
{
    $c = '';
    for ($i = 0; $i < 10; $i++) {
        $c .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
    }
    return substr($c, 0, 4) . '-' . substr($c, 4, 4) . '-' . substr($c, 8, 2);
}

/**
 * Dirección pública configurada y de dónde sale: 'env' (PUBLIC_BASE_URL del servidor), 'settings'
 * (Ajustes, institutions.verify_base_url) o null si nadie la definió todavía.
 * @return array{0: ?string, 1: ?string}
 */
function configured_public_base_url(): array
{
    $env = env('PUBLIC_BASE_URL');
    if ($env !== null) {
        return [rtrim($env, '/'), 'env'];
    }
    $institution = db_one('SELECT verify_base_url FROM institutions ORDER BY id LIMIT 1');
    $saved = trim((string) ($institution['verify_base_url'] ?? ''));
    return $saved !== '' ? [rtrim($saved, '/'), 'settings'] : [null, null];
}

/** La dirección desde la que se está usando el sistema ahora mismo (sirve de sugerencia). */
function current_site_url(): string
{
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return ($https ? 'https://' : 'http://') . $host . rtrim(env('APP_BASE_URL', ''), '/');
}

/** Raíz pública para los enlaces de verificación (la del QR). Sin configurar, la del navegador. */
function public_base_url(): string
{
    return configured_public_base_url()[0] ?? current_site_url();
}

/**
 * Valida una dirección pública. Exige https salvo en equipos locales (localhost, 127.0.0.1, *.test, *.localhost).
 * @return array{0: ?string, 1: ?string} [dirección normalizada, error]
 */
function normalize_public_url(string $value): array
{
    $value = rtrim(trim($value), '/');
    $parts = parse_url($value);
    if ($value === '' || $parts === false || !isset($parts['scheme'], $parts['host'])) {
        return [null, 'Escriba la dirección completa, por ejemplo https://diplomas.ucla.edu.ve'];
    }
    $scheme = strtolower($parts['scheme']);
    $host = strtolower($parts['host']);
    if (!in_array($scheme, ['http', 'https'], true) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
        return [null, 'La dirección debe empezar con https:// y no llevar «?», «#» ni usuario.'];
    }
    $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
    if ($scheme === 'http' && !$local) {
        return [null, 'Use https://: el QR de los diplomas debe abrir una página segura.'];
    }
    if (!$local && !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $host)) {
        return [null, 'El nombre del dominio no es válido.'];
    }
    $path = rtrim($parts['path'] ?? '', '/');
    if ($path !== '' && !preg_match('#^(/[A-Za-z0-9._~-]+)+$#', $path)) {
        return [null, 'La carpeta de la dirección solo puede llevar letras, números, puntos y guiones.'];
    }
    return [$scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . $path, null];
}

function is_local_url(string $url): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    return in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
}

function verify_url(string $publicId): string
{
    return public_base_url() . '/Verify.php?id=' . $publicId;
}

// ---------- Datos del diploma ----------

/** Inscripción con todo lo que el diploma necesita. */
function enrollment_full(int $enrollmentId): ?array
{
    return db_one(
        "SELECT e.*, p.document_type, p.document_number, p.first_name, p.middle_name, p.last_name, p.second_last_name, p.email,
                c.code AS cohort_code, c.study_registration_number, c.cohort_number, c.year, c.starts_on, c.ends_on, c.hours, c.status AS cohort_status,
                c.endorsing_partner_id, c.program_id,
                pr.name AS program_name, pr.organization_id, t.name AS type_name, t.certificate_title AS type_title,
                o.name AS organization_name, o.code AS organization_code,
                pa.name AS endorser_name, pa.endorsement_required
         FROM enrollments e
         JOIN persons p ON p.id = e.person_id
         JOIN cohorts c ON c.id = e.cohort_id
         JOIN programs pr ON pr.id = c.program_id
         JOIN program_types t ON t.id = pr.program_type_id
         JOIN organizations o ON o.id = pr.organization_id
         LEFT JOIN partners pa ON pa.id = c.endorsing_partner_id
         WHERE e.id = ?",
        [$enrollmentId]
    );
}

function format_document(string $type, string $number): string
{
    $shown = in_array($type, ['V', 'E'], true) && ctype_digit($number) ? number_format((int) $number, 0, ',', '.') : $number;
    return $type . '-' . $shown;
}

function diploma_reason(string $participation, string $outcome): string
{
    return match ($participation) {
        'speaker' => 'su participación como ponente en el',
        'facilitator' => 'su participación como facilitador en el',
        'organizer' => 'su participación como organizador del',
        default => $outcome === 'attended' ? 'haber asistido al' : 'haber aprobado el',
    };
}

/**
 * Lo que dice el diploma de esta persona (sin lo que se asigna al emitir).
 * Es lo que la aliada avala: si cambia, el aval ya no vale.
 */
function diploma_person_data(array $e): array
{
    $name = trim(preg_replace('/\s+/', ' ', implode(' ', [$e['first_name'], $e['middle_name'] ?? '', $e['last_name'], $e['second_last_name'] ?? ''])));
    return [
        'nombre' => mb_strtoupper($name),
        'documento' => format_document($e['document_type'], $e['document_number']),
        'motivo' => diploma_reason($e['participation'], $e['outcome']),
        'tipo' => diploma_type_label($e['type_title'] ?? null, $e['type_name']),
        'programa' => $e['program_name'],
        'horas' => (string) (int) $e['hours'],
        'organizacion' => $e['organization_name'],
        'aliada' => (string) ($e['endorser_name'] ?? ''),
        'cohorte' => 'Cohorte ' . (int) $e['cohort_number'] . ' · ' . (int) $e['year'],
        'codigo_cohorte' => $e['cohort_code'],
        'registro_estudio' => (string) ($e['study_registration_number'] ?? ''),
        'fecha_inicio' => date_long_es($e['starts_on']),
        'fecha_fin' => date_long_es($e['ends_on']),
    ];
}

/** Datos para mostrar un borrador: los del aval más marcadores de lo que se asigna al emitir. */
function draft_display_data(array $preview): array
{
    $today = date_long_es(date('Y-m-d'));
    return $preview + [
        'fecha_emision' => $today,
        'lugar_fecha' => 'Barquisimeto, ' . $today,
        'codigo_verificacion' => '[se asigna al emitir]',
        'registro' => '[libro, folio y renglón al emitir]',
    ];
}

// ---------- Firmas, logos y QR para dibujar ----------

/** Firmantes de la cohorte por casilla, como se guardan en el certificado. */
function signer_snapshot(int $cohortId): array
{
    $out = [];
    foreach (cohort_signer_slots($cohortId) as $slot => $s) {
        $out[$slot] = [
            'signer_id' => (int) $s['id'],
            'name' => $s['full_name'],
            'title' => $s['display_title'] ?? $s['position_title'],
            'image' => $s['signature_path'],
        ];
    }
    return $out;
}

/** Logos como rutas de archivo: ['storage' => ruta] o ['public' => ruta dentro del proyecto]. */
function logo_files(?int $organizationId, ?int $partnerId): array
{
    $institution = db_one('SELECT logo_path FROM institutions ORDER BY id LIMIT 1');
    $org = $organizationId ? db_one('SELECT logo_path FROM organizations WHERE id = ?', [$organizationId]) : null;
    $partner = $partnerId ? db_one('SELECT logo_path FROM partners WHERE id = ?', [$partnerId]) : null;
    return [
        'institution' => !empty($institution['logo_path']) ? ['storage' => $institution['logo_path']] : ['public' => 'Images/logo_UCLA.png'],
        'organization' => !empty($org['logo_path']) ? ['storage' => $org['logo_path']] : null,
        'partner' => !empty($partner['logo_path']) ? ['storage' => $partner['logo_path']] : null,
    ];
}

/** Imagen guardada como data URI (para el PDF, que no lee URLs). */
function file_data_uri(?array $ref): ?string
{
    if ($ref === null) {
        return null;
    }
    $path = isset($ref['storage']) ? storage_root() . '/' . $ref['storage'] : APP_ROOT . '/' . ($ref['public'] ?? '');
    $real = realpath($path);
    if ($real === false || !is_file($real) || (!str_starts_with($real, realpath(storage_root()) ?: "\0") && !str_starts_with($real, APP_ROOT . '/Images/'))) {
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($real);
    return in_array($mime, ['image/png', 'image/jpeg'], true) ? 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($real)) : null;
}

function qr_data_uri(string $text): string
{
    $options = new QROptions([
        'outputType' => QROutputInterface::GDIMAGE_PNG,
        'eccLevel' => EccLevel::M,
        'scale' => 8,
        'quietzoneSize' => 1,
        'outputBase64' => true,
    ]);
    return (new QRCode($options))->render($text);
}

/** Recursos del snapshot como data URIs, listos para render_diploma(). */
function snapshot_assets(array $snapshot): array
{
    $signers = [];
    foreach ($snapshot['signers'] as $slot => $s) {
        $signers[(int) $slot] = ['name' => $s['name'], 'title' => $s['title'], 'image' => $s['image'] ? file_data_uri(['storage' => $s['image']]) : null];
    }
    return [
        'background' => $snapshot['background'] ? file_data_uri(['storage' => $snapshot['background']]) : null,
        'qr' => qr_data_uri($snapshot['verify_url']),
        'logos' => array_map('file_data_uri', $snapshot['logos']),
        'signers' => $signers,
    ];
}

/** PDF del certificado, dibujado solo a partir de su snapshot. */
function certificate_pdf(array $snapshot): string
{
    $html = render_diploma($snapshot['layout'], $snapshot['page_size'], $snapshot['orientation'], $snapshot['data'], snapshot_assets($snapshot), false);
    $css = (string) file_get_contents(APP_ROOT . '/CSS/diploma.css');
    $css = substr($css, 0, strpos($css, '/* ---------- Diseñador') ?: strlen($css));
    [$w, $h] = page_dimensions($snapshot['page_size'], $snapshot['orientation']);

    $options = new Options();
    $options->setIsRemoteEnabled(false);
    $options->setIsPhpEnabled(false);
    $options->setIsJavascriptEnabled(false);
    $options->setChroot([APP_ROOT]);
    $options->setDefaultFont('times');
    $options->setDpi(96);
    $options->setTempDir(sys_get_temp_dir());
    $options->setFontCache(storage_root() . '/fonts');
    if (!is_dir(storage_root() . '/fonts')) {
        @mkdir(storage_root() . '/fonts', 0750, true);
    }

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml('<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>@page{margin:0}html,body{margin:0;padding:0}' . $css . '</style></head><body>' . $html . '</body></html>', 'UTF-8');
    $dompdf->setPaper([0, 0, $w * 72 / 25.4, $h * 72 / 25.4]);
    $dompdf->addInfo('Title', 'Diploma ' . $snapshot['data']['codigo_verificacion']);
    $dompdf->addInfo('Author', 'Universidad Centroccidental Lisandro Alvarado');
    $dompdf->addInfo('Subject', $snapshot['verify_url']);
    $dompdf->render();
    return (string) $dompdf->output();
}

// ---------- Estado de una cohorte ----------

/** ¿Qué falta para emitir en esta cohorte? @return list<string> */
function issuance_blockers(array $cohort, ?array $template): array
{
    $out = [];
    if ($template === null) {
        $out[] = 'La cohorte no tiene diseño de diploma.';
        return $out;
    }
    $slots = layout_signature_slots(json_decode($template['layout'], true));
    $assigned = cohort_signer_slots((int) $cohort['id']);
    $missing = array_diff($slots, array_keys($assigned));
    if ($missing) {
        $out[] = 'Faltan firmantes en las casillas ' . implode(', ', $missing) . ' del diseño.';
    }
    foreach ($assigned as $slot => $s) {
        $signer = db_one('SELECT status, valid_from, valid_until FROM signers WHERE id = ?', [$s['id']]);
        if ($signer['status'] !== 'active' || !signer_is_current($signer)) {
            $out[] = "La firma de la casilla $slot ({$s['full_name']}) ya no está vigente.";
        }
    }
    if (open_registry_book((int) $cohort['organization_id']) === null) {
        $out[] = 'La organización no tiene un libro de registro abierto.';
    }
    if (in_array('registro_estudio', layout_placeholders(json_decode($template['layout'], true)), true)
        && trim((string) ($cohort['study_registration_number'] ?? '')) === '') {
        $out[] = 'El diseño imprime el N.º de registro del estudio, pero la cohorte no lo tiene.';
    }
    // La dirección va impresa en el QR: no se emite hasta que alguien la defina.
    if (configured_public_base_url()[0] === null) {
        $out[] = 'Falta definir la dirección pública del sistema, la que va en el QR de cada diploma.';
    }
    return $out;
}

function open_registry_book(int $organizationId, bool $lock = false): ?array
{
    return db_one(
        'SELECT * FROM registry_books WHERE organization_id = ? AND closed_on IS NULL' . ($lock ? ' FOR UPDATE' : ''),
        [$organizationId]
    );
}

/** Próximo folio y renglón libres del libro. @return array{0: int, 1: int}|null */
function next_registry_position(array $book): ?array
{
    $last = db_one('SELECT folio, line FROM certificates WHERE registry_book_id = ? ORDER BY folio DESC, line DESC LIMIT 1', [$book['id']]);
    if ($last === null) {
        return [1, 1];
    }
    [$folio, $line] = [(int) $last['folio'], (int) $last['line'] + 1];
    if ($line > (int) $book['lines_per_folio']) {
        [$folio, $line] = [$folio + 1, 1];
    }
    return $folio > (int) $book['folios'] ? null : [$folio, $line];
}

/** Filas de la pantalla de emisión: inscripciones de la cohorte con su borrador abierto y su último certificado. */
function issuance_rows(int $cohortId): array
{
    return db_all(
        "SELECT e.id AS enrollment_id, e.participation, e.outcome, p.document_type, p.document_number,
                CONCAT(p.last_name, ', ', p.first_name) AS person_name,
                d.id AS draft_id, d.status AS draft_status, d.template_id AS draft_template_id, d.replaces_certificate_id,
                (SELECT ce.reason FROM certificate_endorsements ce WHERE ce.draft_id = d.id ORDER BY ce.decided_at DESC, ce.id DESC LIMIT 1) AS last_reason,
                (SELECT ce.decision FROM certificate_endorsements ce WHERE ce.draft_id = d.id ORDER BY ce.decided_at DESC, ce.id DESC LIMIT 1) AS last_decision,
                c.id AS certificate_id, c.verification_code, c.status AS certificate_status, c.issued_on, c.folio, c.line,
                c.revocation_reason, rb.book_number
         FROM enrollments e
         JOIN persons p ON p.id = e.person_id
         LEFT JOIN certificate_drafts d ON d.enrollment_id = e.id AND d.status IN ('draft','pending_endorsement','ready','rejected')
         LEFT JOIN certificates c ON c.id = (SELECT MAX(c2.id) FROM certificates c2 WHERE c2.enrollment_id = e.id)
         LEFT JOIN registry_books rb ON rb.id = c.registry_book_id
         WHERE e.cohort_id = ?
         ORDER BY p.last_name, p.first_name",
        [$cohortId]
    );
}

// ---------- Acciones ----------

/**
 * Crea los borradores que faltan (inscripciones aprobadas o con asistencia, sin borrador abierto ni
 * diploma vigente) y pone al día los abiertos: si cambió el diseño o lo que dice el diploma, vuelven
 * a aval (o quedan listos si no se exige). Los rechazados se reenvían.
 * @return array{created: int, updated: int}
 */
function prepare_drafts(array $cohort, array $template): array
{
    $created = $updated = 0;
    $required = (int) ($cohort['endorsement_required'] ?? 0) === 1 && $cohort['endorsing_partner_id'] !== null;
    $initial = $required ? 'pending_endorsement' : 'ready';
    $rows = db_all(
        "SELECT e.id FROM enrollments e
         WHERE e.cohort_id = ? AND e.outcome IN ('approved','attended')
           AND NOT EXISTS (SELECT 1 FROM certificates c WHERE c.enrollment_id = e.id AND c.status = 'issued')",
        [$cohort['id']]
    );
    foreach ($rows as $r) {
        $e = enrollment_full((int) $r['id']);
        $preview = json_encode(diploma_person_data($e), JSON_UNESCAPED_UNICODE);
        $open = db_one("SELECT * FROM certificate_drafts WHERE open_enrollment_id = ? FOR UPDATE", [$r['id']]);
        if ($open === null) {
            $replaces = db_one("SELECT MAX(id) AS id FROM certificates WHERE enrollment_id = ? AND status = 'revoked'", [$r['id']])['id'];
            db_run(
                'INSERT INTO certificate_drafts (enrollment_id, template_id, endorsing_partner_id, endorsement_required, preview, status, replaces_certificate_id, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$r['id'], $template['id'], $cohort['endorsing_partner_id'], (int) $required, $preview, $initial, $replaces, $_SESSION['Id_User']]
            );
            audit('create', 'certificate_drafts', db()->insert_id, null, ['enrollment_id' => (int) $r['id'], 'status' => $initial, 'replaces' => $replaces]);
            $created++;
            continue;
        }
        $changed = (int) $open['template_id'] !== (int) $template['id'] || json_decode((string) $open['preview'], true) !== json_decode($preview, true);
        if ($changed || $open['status'] === 'rejected' || $open['status'] === 'draft') {
            // La aliada y la exigencia de aval quedaron fijadas al crear el borrador.
            $status = (int) $open['endorsement_required'] === 1 ? 'pending_endorsement' : 'ready';
            if (!$changed && $open['status'] === $status) {
                continue;
            }
            db_run('UPDATE certificate_drafts SET template_id = ?, preview = ?, status = ?, updated_by = ? WHERE id = ?', [$template['id'], $preview, $status, $_SESSION['Id_User'], $open['id']]);
            audit('update', 'certificate_drafts', $open['id'], ['status' => $open['status'], 'template_id' => $open['template_id']], ['status' => $status, 'template_id' => $template['id']]);
            $updated++;
        }
    }
    return ['created' => $created, 'updated' => $updated];
}

/**
 * Emite los borradores listos de la cohorte (todos o los indicados).
 * Todo o nada: si algo falla no queda ningún certificado ni PDF a medias.
 * @param list<int>|null $draftIds
 * @return array{issued: list<int>, skipped: list<string>}
 */
function issue_drafts(array $cohort, array $template, ?array $draftIds): array
{
    $written = [];
    try {
        return with_transaction(function () use ($cohort, $template, $draftIds, &$written): array {
            $book = open_registry_book((int) $cohort['organization_id'], true);
            if ($book === null) {
                throw new DomainException('La organización no tiene un libro de registro abierto.');
            }
            $sql = "SELECT d.* FROM certificate_drafts d JOIN enrollments e ON e.id = d.enrollment_id
                    WHERE e.cohort_id = ? AND d.status = 'ready'";
            $params = [$cohort['id']];
            if ($draftIds !== null) {
                if (!$draftIds) {
                    return ['issued' => [], 'skipped' => []];
                }
                $sql .= ' AND d.id IN (' . implode(',', array_fill(0, count($draftIds), '?')) . ')';
                array_push($params, ...$draftIds);
            }
            $drafts = db_all($sql . ' ORDER BY d.id LIMIT ' . (ISSUE_BATCH_MAX + 1) . ' FOR UPDATE', $params);
            if (count($drafts) > ISSUE_BATCH_MAX) {
                throw new DomainException('Se emiten hasta ' . ISSUE_BATCH_MAX . ' diplomas por vez: seleccione menos.');
            }

            $signers = signer_snapshot((int) $cohort['id']);
            $logos = logo_files((int) $cohort['organization_id'], $cohort['endorsing_partner_id'] !== null ? (int) $cohort['endorsing_partner_id'] : null);
            $layout = json_decode($template['layout'], true);
            $today = date('Y-m-d');
            $prefix = $cohort['organization_code'] . '-' . date('Y') . '-';
            $seq = (int) db_one('SELECT COALESCE(MAX(CAST(SUBSTRING(registration_number, ?) AS UNSIGNED)), 0) AS n FROM certificates WHERE registration_number LIKE ?', [strlen($prefix) + 1, $prefix . '%'])['n'];

            $issued = [];
            $skipped = [];
            foreach ($drafts as $d) {
                $e = enrollment_full((int) $d['enrollment_id']);
                if (!in_array($e['outcome'], CERTIFIABLE_OUTCOMES, true)) {
                    $skipped[] = $e['first_name'] . ' ' . $e['last_name'] . ': su resultado ya no da derecho a diploma.';
                    continue;
                }
                if ((int) $d['template_id'] !== (int) $template['id'] || json_decode((string) $d['preview'], true) !== diploma_person_data($e)) {
                    $skipped[] = $e['first_name'] . ' ' . $e['last_name'] . ': cambió el diseño o sus datos desde que se preparó; use «Preparar diplomas».';
                    continue;
                }
                if (db_one("SELECT 1 AS x FROM certificates WHERE enrollment_id = ? AND status = 'issued'", [$e['id']]) !== null) {
                    $skipped[] = $e['first_name'] . ' ' . $e['last_name'] . ': ya tiene un diploma vigente.';
                    continue;
                }
                $position = next_registry_position($book);
                if ($position === null) {
                    throw new DomainException('El libro ' . $book['book_number'] . ' se llenó: ciérrelo y abra uno nuevo para seguir emitiendo.');
                }
                $publicId = uuid_v4();
                do {
                    $code = new_verification_code();
                } while (db_one('SELECT 1 AS x FROM certificates WHERE verification_code = ?', [$code]) !== null);
                $number = $prefix . str_pad((string) ++$seq, 5, '0', STR_PAD_LEFT);
                $endorsement = (int) $d['endorsement_required'] === 1
                    ? db_one("SELECT ce.user_id, ce.decided_at, pa.name AS partner FROM certificate_endorsements ce JOIN partners pa ON pa.id = ce.partner_id
                              WHERE ce.draft_id = ? ORDER BY ce.decided_at DESC, ce.id DESC LIMIT 1", [$d['id']])
                    : null;

                $data = json_decode((string) $d['preview'], true) + [
                    'fecha_emision' => date_long_es($today),
                    'lugar_fecha' => 'Barquisimeto, ' . date_long_es($today),
                    'codigo_verificacion' => $code,
                    'registro' => 'Libro ' . $book['book_number'] . ' · Folio ' . $position[0] . ' · N.º ' . $position[1],
                ];
                $snapshot = [
                    'v' => 1,
                    'public_id' => $publicId,
                    'verify_url' => verify_url($publicId),
                    'data' => $data,
                    'person' => ['document_type' => $e['document_type'], 'document_number' => $e['document_number'], 'email' => $e['email']],
                    'cohort' => ['id' => (int) $e['cohort_id'], 'code' => $e['cohort_code'], 'program_id' => (int) $e['program_id'], 'organization_id' => (int) $e['organization_id']],
                    'participation' => $e['participation'],
                    'outcome' => $e['outcome'],
                    'grade' => $e['grade'],
                    'layout' => $layout,
                    'page_size' => $template['page_size'],
                    'orientation' => $template['orientation'],
                    'background' => $template['background_path'],
                    'signers' => $signers,
                    'logos' => $logos,
                    'endorsement' => $endorsement,
                ];
                db_run(
                    'INSERT INTO certificates (public_id, verification_code, registration_number, enrollment_id, template_id, registry_book_id, folio, line,
                                               issued_on, completed_on, snapshot, replaces_certificate_id, issued_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$publicId, $code, $number, $e['id'], $template['id'], $book['id'], $position[0], $position[1],
                     $today, $e['completed_on'] ?? $e['ends_on'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), $d['replaces_certificate_id'], $_SESSION['Id_User']]
                );
                $certificateId = (int) db()->insert_id;

                $pdf = certificate_pdf($snapshot);
                $relative = 'certificates/' . $publicId . '.pdf';
                $target = storage_root() . '/' . $relative;
                if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true) && !is_dir(dirname($target))) {
                    throw new RuntimeException('No se pudo crear storage/certificates.');
                }
                if (file_put_contents($target, $pdf, LOCK_EX) === false) {
                    throw new RuntimeException('No se pudo guardar el PDF.');
                }
                $written[] = $target;
                db_run('UPDATE certificates SET pdf_path = ?, pdf_sha256 = ? WHERE id = ?', [$relative, hash('sha256', $pdf), $certificateId]);
                db_run("UPDATE certificate_drafts SET status = 'issued', certificate_id = ?, updated_by = ? WHERE id = ?", [$certificateId, $_SESSION['Id_User'], $d['id']]);
                audit('issue', 'certificates', $certificateId, null, [
                    'registration_number' => $number, 'verification_code' => $code, 'book' => (int) $book['book_number'],
                    'folio' => $position[0], 'line' => $position[1], 'draft_id' => (int) $d['id'], 'replaces' => $d['replaces_certificate_id'],
                ]);
                $issued[] = $certificateId;
            }
            return ['issued' => $issued, 'skipped' => $skipped];
        });
    } catch (Throwable $error) {
        foreach ($written as $file) {
            @unlink($file);
        }
        throw $error;
    }
}

function revoke_certificate(array $certificate, string $reason): void
{
    with_transaction(function () use ($certificate, $reason): void {
        $stmt = db_run(
            "UPDATE certificates SET status = 'revoked', revoked_at = NOW(), revoked_by = ?, revocation_reason = ? WHERE id = ? AND status = 'issued'",
            [$_SESSION['Id_User'], $reason, $certificate['id']]
        );
        if ($stmt->affected_rows !== 1) {
            throw new DomainException('El diploma ya estaba anulado.');
        }
        audit('revoke', 'certificates', $certificate['id'], ['status' => 'issued'], ['status' => 'revoked', 'reason' => $reason]);
    });
}

// ---------- Acceso y vista de un borrador ----------

/** Borrador con su cohorte, si el usuario puede verlo (personal de la organización o aliada que avala). */
function find_draft_for_user(string $id): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    $d = db_one(
        "SELECT d.*, e.cohort_id, pr.organization_id FROM certificate_drafts d
         JOIN enrollments e ON e.id = d.enrollment_id
         JOIN cohorts c ON c.id = e.cohort_id
         JOIN programs pr ON pr.id = c.program_id
         WHERE d.id = ?",
        [$id]
    );
    if ($d === null) {
        return null;
    }
    if (is_staff()) {
        $visible = visible_organization_ids();
        return $visible === null || in_array((int) $d['organization_id'], $visible, true) ? $d : null;
    }
    return $d['endorsing_partner_id'] !== null && isset(partner_roles((int) $_SESSION['Id_User'])[(int) $d['endorsing_partner_id']]) ? $d : null;
}

/** HTML del diploma de un borrador, con imágenes incrustadas (sirve también a los usuarios de aliadas). */
function draft_html(array $draft): string
{
    $template = db_one('SELECT * FROM certificate_templates WHERE id = ?', [$draft['template_id']]);
    $signers = [];
    foreach (signer_snapshot((int) $draft['cohort_id']) as $slot => $s) {
        $signers[$slot] = ['name' => $s['name'], 'title' => $s['title'], 'image' => $s['image'] ? file_data_uri(['storage' => $s['image']]) : null];
    }
    return render_diploma(
        json_decode($template['layout'], true),
        $template['page_size'],
        $template['orientation'],
        draft_display_data(json_decode((string) $draft['preview'], true)),
        [
            'background' => $template['background_path'] ? file_data_uri(['storage' => $template['background_path']]) : null,
            'logos' => array_map('file_data_uri', logo_files((int) $draft['organization_id'], $draft['endorsing_partner_id'] !== null ? (int) $draft['endorsing_partner_id'] : null)),
            'signers' => $signers,
        ]
    );
}

/** Entrega el PDF emitido, solo si coincide con su huella. */
function send_certificate_pdf(array $certificate, bool $inline = false): never
{
    $path = storage_root() . '/' . $certificate['pdf_path'];
    if ($certificate['pdf_path'] === null || !is_file($path) || !hash_equals((string) $certificate['pdf_sha256'], hash_file('sha256', $path))) {
        $reference = strtoupper(bin2hex(random_bytes(4)));
        error_log('[ucla] ref ' . $reference . ' PDF ausente o alterado: certificado ' . $certificate['id']);
        error_page(500, 'El archivo del diploma no coincide con el emitido, así que no se entrega. Avise a la organización que lo emitió con el código de referencia.', $reference);
    }
    header('Content-Type: application/pdf');
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="diploma-' . $certificate['verification_code'] . '.pdf"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    readfile($path);
    exit;
}

/** Certificado si el usuario puede verlo (personal de la organización o aliada de la cohorte). */
function find_certificate_for_user(string $id): ?array
{
    if (!ctype_digit($id)) {
        return null;
    }
    $c = db_one(
        "SELECT ce.*, pr.organization_id, co.endorsing_partner_id FROM certificates ce
         JOIN enrollments e ON e.id = ce.enrollment_id
         JOIN cohorts co ON co.id = e.cohort_id
         JOIN programs pr ON pr.id = co.program_id
         WHERE ce.id = ?",
        [$id]
    );
    if ($c === null) {
        return null;
    }
    if (is_staff()) {
        $visible = visible_organization_ids();
        return $visible === null || in_array((int) $c['organization_id'], $visible, true) ? $c : null;
    }
    return $c['endorsing_partner_id'] !== null && isset(partner_roles((int) $_SESSION['Id_User'])[(int) $c['endorsing_partner_id']]) ? $c : null;
}
