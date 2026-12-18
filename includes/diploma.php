<?php
/**
 * Diseño de diplomas: formato del layout, validación, datos de muestra y dibujo en HTML.
 *
 * El layout es un JSON con medidas en milímetros desde la esquina superior izquierda:
 *   {"elements": [{"id": "e1", "type": "text", "x": 20, "y": 30, "w": 240, "text": "…{nombre}…", "size": 28, …}]}
 * Tipos: text (con campos entre llaves), signature (casilla de firma n.º slot), qr, logo.
 * El mismo HTML sirve para la vista previa y, en la etapa 2.4, para el PDF.
 */

declare(strict_types=1);

/** Tamaños de página en mm (vertical). */
const PAGE_SIZES = [
    'letter' => ['Carta', 215.9, 279.4],
    'legal' => ['Oficio', 215.9, 355.6],
    'a4' => ['A4', 210.0, 297.0],
];
const ORIENTATIONS = ['landscape' => 'Horizontal', 'portrait' => 'Vertical'];

/** Campos que se pueden escribir entre llaves en los textos: [descripción, ejemplo]. */
const DIPLOMA_FIELDS = [
    'nombre' => ['Nombre completo del participante', 'MARÍA JOSÉ PÉREZ RODRÍGUEZ'],
    'documento' => ['Cédula o pasaporte', 'V-12.345.678'],
    'motivo' => ['«haber aprobado el», «haber asistido al» o «su participación como ponente en el»', 'haber aprobado el'],
    'tipo' => ['Tipo de programa', 'Diplomado'],
    'programa' => ['Nombre del programa', 'GESTIÓN DE PROYECTOS'],
    'horas' => ['Horas de la cohorte', '120'],
    'organizacion' => ['Organización que lo ofrece', 'DECANATO DE CIENCIAS Y TECNOLOGÍA'],
    'aliada' => ['Aliada que avala (vacío si es solo de la UCLA)', 'ACADEMIA DE EJEMPLO'],
    'cohorte' => ['Número y año de la cohorte', 'Cohorte 7 · 2026'],
    'codigo_cohorte' => ['Código permanente de la cohorte', 'DIP-DCYT-GP-7-2026'],
    'registro_estudio' => ['N.º de registro del estudio (el de la cohorte)', 'CE-2026-015'],
    'fecha_inicio' => ['Fecha de inicio', '10 de enero de 2026'],
    'fecha_fin' => ['Fecha de culminación', '30 de junio de 2026'],
    'fecha_emision' => ['Fecha de emisión', '18 de diciembre de 2026'],
    'lugar_fecha' => ['Ciudad y fecha de emisión', 'Barquisimeto, 18 de diciembre de 2026'],
    'codigo_verificacion' => ['Código para verificar el diploma', 'K7QM-4XPA-29'],
    'registro' => ['Libro, folio y renglón del registro', 'Libro 3 · Folio 12 · N.º 7'],
];
/** Lo que todo diploma debe mostrar. */
const DIPLOMA_REQUIRED_FIELDS = ['nombre', 'programa', 'codigo_verificacion'];

const ELEMENT_TYPES = ['text' => 'Texto', 'signature' => 'Firma', 'qr' => 'Código QR', 'logo' => 'Logo'];
const LOGO_SOURCES = ['institution' => 'Universidad', 'organization' => 'Organización', 'partner' => 'Aliada'];
const FONTS = ['serif' => 'Serif (Times)', 'sans' => 'Sans (Helvetica)'];
const MAX_ELEMENTS = 40;
const MAX_SIGNATURE_SLOTS = 6;

/** Ancho y alto de la página en mm. */
function page_dimensions(string $size, string $orientation): array
{
    [, $w, $h] = PAGE_SIZES[$size] ?? PAGE_SIZES['letter'];
    return $orientation === 'portrait' ? [$w, $h] : [$h, $w];
}

/** Diseño inicial de una plantilla nueva (carta horizontal). */
function default_layout(): array
{
    $t = fn (string $id, float $y, string $text, float $size, array $extra = []) => $extra + [
        'id' => $id, 'type' => 'text', 'x' => 20.0, 'y' => $y, 'w' => 239.4, 'text' => $text, 'size' => $size,
        'align' => 'center', 'weight' => 'normal', 'style' => 'normal', 'font' => 'serif', 'color' => '#1d1d1f',
    ];
    return ['elements' => [
        ['id' => 'logo1', 'type' => 'logo', 'source' => 'institution', 'x' => 127.7, 'y' => 12.0, 'w' => 24.0],
        $t('t1', 40.0, 'UNIVERSIDAD CENTROCCIDENTAL «LISANDRO ALVARADO»', 16, ['weight' => 'bold']),
        $t('t2', 48.0, '{organizacion}', 12),
        $t('t3', 62.0, 'Otorga el presente certificado a', 13, ['style' => 'italic']),
        $t('t4', 72.0, '{nombre}', 28, ['weight' => 'bold', 'color' => '#0b3d91']),
        $t('t5', 86.0, '{documento}', 12),
        $t('t6', 97.0, "Por {motivo} {tipo} «{programa}»,\ncon una duración de {horas} horas, del {fecha_inicio} al {fecha_fin}.", 13),
        $t('t7', 118.0, '{lugar_fecha}', 11),
        ['id' => 's1', 'type' => 'signature', 'slot' => 1, 'x' => 30.0, 'y' => 140.0, 'w' => 65.0, 'size' => 9],
        ['id' => 's2', 'type' => 'signature', 'slot' => 2, 'x' => 107.2, 'y' => 140.0, 'w' => 65.0, 'size' => 9],
        ['id' => 's3', 'type' => 'signature', 'slot' => 3, 'x' => 184.4, 'y' => 140.0, 'w' => 65.0, 'size' => 9],
        ['id' => 'qr1', 'type' => 'qr', 'x' => 239.4, 'y' => 180.0, 'w' => 25.0],
        $t('t8', 199.0, "Código de verificación: {codigo_verificacion} · {codigo_cohorte}\n{registro}", 8, ['x' => 15.0, 'w' => 200.0, 'align' => 'left', 'font' => 'sans', 'color' => '#555555']),
    ]];
}

/**
 * Valida y normaliza un layout recibido del diseñador: solo pasan propiedades conocidas,
 * con valores dentro de la página.
 * @return array{0: array, 1: list<string>} [layout, errores]
 */
function normalize_layout(mixed $layout, string $size, string $orientation): array
{
    $errors = [];
    if (!is_array($layout) || !isset($layout['elements']) || !is_array($layout['elements']) || !array_is_list($layout['elements'])) {
        return [['elements' => []], ['El diseño recibido no es válido.']];
    }
    if (count($layout['elements']) > MAX_ELEMENTS) {
        return [['elements' => []], ['El diseño tiene más de ' . MAX_ELEMENTS . ' elementos.']];
    }
    [$pw, $ph] = page_dimensions($size, $orientation);
    $num = fn ($v, float $min, float $max, float $default) => is_numeric($v) ? round(max($min, min($max, (float) $v)), 1) : $default;
    $pick = fn ($v, array $allowed, string $default) => is_string($v) && isset($allowed[$v]) ? $v : $default;

    $out = [];
    $ids = [];
    $slots = [];
    $text = '';
    $hasQr = false;
    foreach ($layout['elements'] as $i => $el) {
        if (!is_array($el) || !isset(ELEMENT_TYPES[$el['type'] ?? ''])) {
            $errors[] = 'Elemento ' . ($i + 1) . ': tipo desconocido.';
            continue;
        }
        $id = is_string($el['id'] ?? null) && preg_match('/^[a-z0-9_-]{1,20}$/i', $el['id']) && !isset($ids[$el['id']]) ? $el['id'] : 'e' . ($i + 1);
        $ids[$id] = true;
        $w = $num($el['w'] ?? null, 5, $pw, 50);
        $item = [
            'id' => $id,
            'type' => $el['type'],
            'x' => $num($el['x'] ?? null, 0, $pw - 5, 10),
            'y' => $num($el['y'] ?? null, 0, $ph - 3, 10),
            'w' => $w,
        ];
        switch ($el['type']) {
            case 'text':
                $value = is_string($el['text'] ?? null) ? str_replace("\r", '', $el['text']) : '';
                if (trim($value) === '' || mb_strlen($value) > 1000) {
                    $errors[] = 'Hay un texto vacío o de más de 1000 caracteres.';
                }
                foreach (diploma_placeholders($value) as $field) {
                    if (!isset(DIPLOMA_FIELDS[$field])) {
                        $errors[] = "El campo {{$field}} no existe.";
                    }
                }
                $text .= ' ' . $value;
                $item += [
                    'text' => $value,
                    'size' => $num($el['size'] ?? null, 5, 72, 12),
                    'align' => $pick($el['align'] ?? null, ['left' => 1, 'center' => 1, 'right' => 1], 'center'),
                    'weight' => $pick($el['weight'] ?? null, ['normal' => 1, 'bold' => 1], 'normal'),
                    'style' => $pick($el['style'] ?? null, ['normal' => 1, 'italic' => 1], 'normal'),
                    'font' => $pick($el['font'] ?? null, FONTS, 'serif'),
                    'color' => is_string($el['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $el['color']) ? strtolower($el['color']) : '#1d1d1f',
                ];
                break;
            case 'signature':
                $slot = (int) ($el['slot'] ?? 0);
                if ($slot < 1 || $slot > MAX_SIGNATURE_SLOTS || isset($slots[$slot])) {
                    $errors[] = 'Cada firma necesita un número de casilla distinto, del 1 al ' . MAX_SIGNATURE_SLOTS . '.';
                }
                $slots[$slot] = true;
                $item += ['slot' => $slot, 'size' => $num($el['size'] ?? null, 6, 16, 9)];
                break;
            case 'qr':
                $hasQr = true;
                $item['w'] = $num($el['w'] ?? null, 15, 60, 25);
                break;
            case 'logo':
                $item['source'] = $pick($el['source'] ?? null, LOGO_SOURCES, 'institution');
                break;
        }
        $out[] = $item;
    }
    foreach (DIPLOMA_REQUIRED_FIELDS as $field) {
        if (!in_array($field, diploma_placeholders($text), true)) {
            $errors[] = "El diploma debe mostrar el campo {{$field}}.";
        }
    }
    if (!$hasQr) {
        $errors[] = 'El diploma debe tener el código QR de verificación.';
    }
    return [['elements' => $out], array_values(array_unique($errors))];
}

/** @return list<string> campos {así} usados en un texto */
function diploma_placeholders(string $text): array
{
    preg_match_all('/\{([a-z_]+)\}/', $text, $m);
    return array_values(array_unique($m[1]));
}

/** Campos {así} que usan los textos de un layout. @return list<string> */
function layout_placeholders(array $layout): array
{
    $text = '';
    foreach ($layout['elements'] ?? [] as $el) {
        if (($el['type'] ?? '') === 'text') {
            $text .= ' ' . (string) ($el['text'] ?? '');
        }
    }
    return diploma_placeholders($text);
}

/** Casillas de firma que usa un layout, en orden. @return list<int> */
function layout_signature_slots(array $layout): array
{
    $slots = [];
    foreach ($layout['elements'] ?? [] as $el) {
        if (($el['type'] ?? '') === 'signature') {
            $slots[] = (int) $el['slot'];
        }
    }
    sort($slots);
    return $slots;
}

/** Lo que dice el diploma como tipo: el título del tipo de programa tal cual, o su nombre en tipo título. */
function diploma_type_label(?string $title, string $name): string
{
    return $title !== null && trim($title) !== '' ? trim($title) : mb_convert_case(mb_strtolower($name), MB_CASE_TITLE);
}

function date_long_es(?string $date): string
{
    if (!$date) {
        return '';
    }
    $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $t = strtotime($date);
    return (int) date('j', $t) . ' de ' . $months[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
}

/** Datos de muestra para la vista previa; con cohorte, los del programa y la cohorte son reales. */
function diploma_sample_data(?array $cohort = null): array
{
    $data = array_map(fn ($f) => $f[1], DIPLOMA_FIELDS);
    $data['fecha_emision'] = date_long_es(date('Y-m-d'));
    $data['lugar_fecha'] = 'Barquisimeto, ' . $data['fecha_emision'];
    if ($cohort !== null) {
        $data = array_merge($data, array_filter([
            'tipo' => diploma_type_label($cohort['type_title'] ?? null, $cohort['type_name']),
            'programa' => $cohort['program_name'],
            'horas' => (string) (int) $cohort['hours'],
            'organizacion' => $cohort['organization_name'],
            'cohorte' => 'Cohorte ' . (int) $cohort['cohort_number'] . ' · ' . (int) $cohort['year'],
            'codigo_cohorte' => $cohort['code'],
        ], fn ($v) => $v !== ''));
        // Sin fechas en la cohorte se avisa en la vista previa en vez de mostrar las de ejemplo.
        $data['fecha_inicio'] = date_long_es($cohort['starts_on']) ?: '[sin fecha de inicio]';
        $data['fecha_fin'] = date_long_es($cohort['ends_on']) ?: '[sin fecha de fin]';
        $data['aliada'] = (string) ($cohort['endorser_name'] ?? '');
        $data['registro_estudio'] = (string) ($cohort['study_registration_number'] ?? '') ?: '[sin N.º de registro]';
    }
    return $data;
}

function fill_placeholders(string $text, array $data): string
{
    return preg_replace_callback('/\{([a-z_]+)\}/', fn ($m) => array_key_exists($m[1], $data) ? (string) $data[$m[1]] : $m[0], $text);
}

/**
 * Dibuja el diploma en HTML (medidas en mm).
 * @param array $assets ['background' => url|null, 'qr' => url|null, 'logos' => [source => url|null],
 *                       'signers' => [slot => ['name', 'title', 'image' => url|null]]]
 */
function render_diploma(array $layout, string $size, string $orientation, array $data, array $assets, bool $placeholders = true): string
{
    [$pw, $ph] = page_dimensions($size, $orientation);
    $mm = fn (float $v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . 'mm';
    $html = sprintf('<div class="diploma" style="width:%s;height:%s">', $mm($pw), $mm($ph));
    if (!empty($assets['background'])) {
        $html .= '<img class="diploma-bg" src="' . e($assets['background']) . '" alt="">';
    }
    foreach ($layout['elements'] ?? [] as $el) {
        $box = sprintf('left:%s;top:%s;width:%s;', $mm($el['x']), $mm($el['y']), $mm($el['w']));
        switch ($el['type']) {
            case 'text':
                $style = $box . sprintf(
                    'font-size:%spt;text-align:%s;font-weight:%s;font-style:%s;color:%s;',
                    $el['size'], $el['align'], $el['weight'], $el['style'], $el['color']
                );
                $html .= '<div class="d-el d-text d-font-' . e($el['font']) . '" style="' . $style . '">'
                    . nl2br(e(fill_placeholders($el['text'], $data)), false) . '</div>';
                break;
            case 'signature':
                $s = $assets['signers'][$el['slot']] ?? null;
                if ($s === null && !$placeholders) {
                    break;
                }
                $html .= '<div class="d-el d-sign" style="' . $box . 'font-size:' . $el['size'] . 'pt">'
                    . '<table class="d-sign-img"><tr><td>' . (!empty($s['image']) ? '<img src="' . e($s['image']) . '" alt="">' : '') . '</td></tr></table>'
                    . '<div class="d-sign-name">' . e($s['name'] ?? 'Firma ' . $el['slot']) . '</div>'
                    . '<div class="d-sign-title">' . e($s['title'] ?? 'Cargo') . '</div></div>';
                break;
            case 'qr':
                $html .= '<div class="d-el d-qr" style="' . $box . 'height:' . $mm($el['w']) . '">'
                    . (!empty($assets['qr']) ? '<img src="' . e($assets['qr']) . '" alt="QR">' : '<span>QR</span>') . '</div>';
                break;
            case 'logo':
                $src = $assets['logos'][$el['source']] ?? null;
                if ($src) {
                    $html .= '<div class="d-el d-logo" style="' . $box . '"><img src="' . e($src) . '" alt="" style="width:100%;display:block"></div>';
                } elseif ($placeholders) {
                    $html .= '<div class="d-el d-logo d-missing" style="' . $box . 'height:' . $mm($el['w'] * 0.6) . '">Logo: ' . e(LOGO_SOURCES[$el['source']]) . '</div>';
                }
                break;
        }
    }
    return $html . '</div>';
}

/** Plantillas base que puede usar una organización: las suyas y las institucionales (activas). */
function base_templates_for(?int $organizationId): array
{
    return db_all(
        'SELECT t.id, t.organization_id, t.name, t.version, t.orientation, t.page_size, o.name AS organization_name
         FROM certificate_templates t
         LEFT JOIN organizations o ON o.id = t.organization_id
         WHERE t.cohort_id IS NULL AND t.is_active = 1 AND (t.organization_id IS NULL OR t.organization_id <=> ?)
         ORDER BY t.organization_id IS NULL, t.name',
        [$organizationId]
    );
}

/** Diseño vigente de una cohorte (la última versión activa) o null. */
function cohort_template(int $cohortId): ?array
{
    return db_one('SELECT * FROM certificate_templates WHERE cohort_id = ? AND is_active = 1 ORDER BY version DESC LIMIT 1', [$cohortId]);
}

/** Firmantes que pueden firmar los diplomas de una cohorte: académicos de su organización
 *  o de toda la universidad, y los de la aliada que avala. */
function eligible_signers(array $cohort): array
{
    return db_all(
        "SELECT s.id, s.source, s.position_title, s.valid_from, s.valid_until, s.signature_path,
                CONCAT(p.first_name, ' ', p.last_name) AS full_name, pa.name AS partner_name
         FROM signers s
         JOIN persons p ON p.id = s.person_id
         LEFT JOIN partners pa ON pa.id = s.partner_id
         WHERE s.status = 'active'
           AND ((s.source = 'academic' AND (s.organization_id IS NULL OR s.organization_id = ?))
             OR (s.source = 'partner' AND s.partner_id <=> ?))
         ORDER BY s.source, p.last_name",
        [$cohort['organization_id'], $cohort['endorsing_partner_id']]
    );
}

/** Firmantes asignados a la cohorte, por casilla: [slot => fila]. */
function cohort_signer_slots(int $cohortId): array
{
    $rows = db_all(
        "SELECT cs.sort_order, s.id, s.position_title, cs.display_title, s.signature_path,
                CONCAT(p.first_name, ' ', p.last_name) AS full_name
         FROM cohort_signers cs
         JOIN signers s ON s.id = cs.signer_id
         JOIN persons p ON p.id = s.person_id
         WHERE cs.cohort_id = ?",
        [$cohortId]
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['sort_order']] = $r;
    }
    return $out;
}

/** Logos disponibles para la vista previa, como URL. La huella del archivo evita ver uno viejo guardado en caché. */
function logo_urls(?array $cohort, ?int $organizationId): array
{
    $institution = db_one('SELECT id, logo_path FROM institutions ORDER BY id LIMIT 1');
    $org = $organizationId ? db_one('SELECT id, logo_path FROM organizations WHERE id = ?', [$organizationId]) : null;
    $partner = !empty($cohort['endorsing_partner_id']) ? db_one('SELECT id, logo_path FROM partners WHERE id = ?', [$cohort['endorsing_partner_id']]) : null;
    $link = fn (string $kind, ?array $row): ?string => !empty($row['logo_path'])
        ? url('PHP/File.php?' . $kind . '=' . $row['id'] . '&v=' . substr(md5($row['logo_path']), 0, 8))
        : null;
    return [
        'institution' => $link('institution', $institution) ?? url('Images/logo_UCLA.png'),
        'organization' => $link('organization', $org),
        'partner' => $link('partner', $partner),
    ];
}
