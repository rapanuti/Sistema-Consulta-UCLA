<?php
/**
 * Catálogos del modelo nuevo: organizaciones de la universidad, tipos de programa y unidades de recursos.
 * Reemplazan a los «datos académicos» heredados (attached_units, study_types, unit_resources).
 */

declare(strict_types=1);

const ORGANIZATION_KINDS = [
    'rectorado' => 'Rectorado',
    'vicerrectorado' => 'Vicerrectorado',
    'decanato' => 'Decanato',
    'direccion' => 'Dirección',
    'coordinacion' => 'Coordinación',
    'externa' => 'Externa',
    'otra' => 'Otra',
];

/**
 * Cada catálogo: tabla, títulos, campos del formulario y qué lo usa.
 * 'locks_code': consulta que cuenta lo que ya usa el código (si hay algo, el código no cambia).
 * 'blocks_delete': consulta que cuenta lo activo que impide darlo de baja.
 */
const MASTER_CATALOGS = [
    'organizations' => [
        'table' => 'organizations',
        'title' => 'Organizaciones de la universidad',
        'singular' => 'organización',
        'new_label' => 'Nueva organización',
        'intro' => 'Decanatos, direcciones y demás dependencias que ofrecen programas. Su código forma parte del código de cada cohorte y del número de registro de los diplomas.',
        'fields' => [
            'code' => ['Código', 'code', 10, true],
            'name' => ['Nombre', 'text', 150, true],
            'kind' => ['Tipo', 'select', ORGANIZATION_KINDS, true],
            'parent_id' => ['Depende de', 'parent', null, false],
            'email' => ['Correo de contacto', 'email', 150, false],
            'linkedin_organization_id' => ['Identificador en LinkedIn', 'digits', 30, false],
        ],
        'usage' => 'SELECT COUNT(*) AS n FROM programs WHERE organization_id = ?',
        'usage_label' => 'Programas',
        'locks_code' => 'SELECT COUNT(*) AS n FROM programs WHERE organization_id = ?',
        'blocks_delete' => "SELECT COUNT(*) AS n FROM programs WHERE organization_id = ? AND status = 'active'",
        'blocks_delete_label' => 'programa(s) activo(s)',
    ],
    'program_types' => [
        'table' => 'program_types',
        'title' => 'Tipos de programa',
        'singular' => 'tipo de programa',
        'new_label' => 'Nuevo tipo de programa',
        'intro' => 'Diplomado, curso, taller… El código forma parte del código de cada cohorte. El título es lo que dice el diploma tal como se escribe (p. ej., «Curso de Extensión»); si se deja vacío, el diploma usa el nombre.',
        'fields' => [
            'code' => ['Código', 'code', 10, true],
            'name' => ['Nombre', 'text', 60, true],
            'certificate_title' => ['Título en el diploma', 'label', 100, false],
        ],
        'usage' => 'SELECT COUNT(*) AS n FROM programs WHERE program_type_id = ?',
        'usage_label' => 'Programas',
        'locks_code' => 'SELECT COUNT(*) AS n FROM programs WHERE program_type_id = ?',
        'blocks_delete' => "SELECT COUNT(*) AS n FROM programs WHERE program_type_id = ? AND status = 'active'",
        'blocks_delete_label' => 'programa(s) activo(s)',
    ],
    'funding_units' => [
        'table' => 'funding_units',
        'title' => 'Unidades de recursos',
        'singular' => 'unidad de recursos',
        'new_label' => 'Nueva unidad de recursos',
        'intro' => 'Unidades que financian o administran los recursos de una cohorte. Es un dato opcional de cada cohorte.',
        'fields' => [
            'code' => ['Código', 'code', 10, true],
            'name' => ['Nombre', 'text', 150, true],
        ],
        'usage' => 'SELECT COUNT(*) AS n FROM cohorts WHERE funding_unit_id = ?',
        'usage_label' => 'Cohortes',
        'locks_code' => null,
        'blocks_delete' => null,
        'blocks_delete_label' => '',
    ],
];

function master_catalog(string $key): ?array
{
    return MASTER_CATALOGS[$key] ?? null;
}

/** Filas activas del catálogo con su uso. */
function master_rows(array $catalog, int $institutionId): array
{
    $extra = $catalog['table'] === 'organizations' ? ', (SELECT p.name FROM organizations p WHERE p.id = t.parent_id) AS parent_name' : '';
    $rows = db_all("SELECT t.*$extra FROM `{$catalog['table']}` t WHERE t.institution_id = ? AND t.status = 'active' ORDER BY t.name", [$institutionId]);
    foreach ($rows as &$r) {
        $r['usage'] = (int) db_one($catalog['usage'], [$r['id']])['n'];
    }
    return $rows;
}

/**
 * Lee y valida el formulario del catálogo. @return array{0: array<string, mixed>, 1: list<string>}
 */
function master_input(array $catalog, int $institutionId, ?array $before): array
{
    $id = $before !== null ? (int) $before['id'] : null;
    $v = [];
    $errors = [];
    foreach ($catalog['fields'] as $name => [$label, $type, $limit, $required]) {
        $value = trim(preg_replace('/\s+/', ' ', input($name)));
        if ($value === '') {
            if ($required) {
                $errors[] = "Falta «{$label}».";
            }
            $v[$name] = null;
            continue;
        }
        switch ($type) {
            case 'code':
                // Los códigos heredados (p. ej. «DCyT») se respetan tal cual si no se cambian.
                if ($before !== null && strcasecmp($value, (string) $before[$name]) === 0) {
                    $value = $before[$name];
                    break;
                }
                $value = mb_strtoupper($value);
                if (!preg_match('/^[0-9A-Z][0-9A-Z]{0,' . ($limit - 1) . '}$/', $value)) {
                    $errors[] = "«{$label}»: solo letras y números, sin espacios, hasta {$limit} caracteres.";
                }
                break;
            case 'text':
                $value = mb_strtoupper($value);
                if (mb_strlen($value) > $limit) {
                    $errors[] = "«{$label}» admite hasta {$limit} caracteres.";
                }
                break;
            case 'label':
                // Se imprime tal cual en el diploma: se respetan mayúsculas y minúsculas.
                if (mb_strlen($value) > $limit) {
                    $errors[] = "«{$label}» admite hasta {$limit} caracteres.";
                }
                break;
            case 'select':
                if (!isset($limit[$value])) {
                    $errors[] = "«{$label}» no es válido.";
                }
                break;
            case 'parent':
                if (!ctype_digit($value) || (int) $value === $id
                    || db_one("SELECT 1 AS x FROM organizations WHERE id = ? AND institution_id = ? AND status = 'active'", [$value, $institutionId]) === null) {
                    $errors[] = "«{$label}» no es válida.";
                }
                break;
            case 'email':
                $value = mb_strtolower($value);
                if (mb_strlen($value) > $limit || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    $errors[] = "«{$label}» no es un correo válido.";
                }
                break;
            case 'digits':
                if (!preg_match('/^[0-9]{1,' . $limit . '}$/', $value)) {
                    $errors[] = "«{$label}» lleva solo números.";
                }
                break;
        }
        $v[$name] = $value;
    }
    return [$v, $errors];
}
