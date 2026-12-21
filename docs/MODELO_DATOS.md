# Modelo de datos

Esquema en `database/migrations/002_modelo_diplomas.sql`, ajustado en la fase 2 por `004_aliadas_firmas_aval.sql`. Convive con las tablas heredadas, que ya no tienen pantallas: desde el retiro de lo heredado (fase 2) se conservan solo como origen del importador y como respaldo. Los datos se administran en el modelo nuevo (Catálogos, Programas, Aliadas). El importador se puede repetir: agrega lo que falte y no pisa lo ya importado, salvo con `--refresh`.

```bash
php database/migrate.php                    # crea las tablas nuevas
php database/import_legacy.php --dry-run    # muestra qué haría, sin guardar
php database/import_legacy.php              # copia los datos (repetible)
php tests/db_test.php                       # comprueba reglas e importación
```

Probado sobre MariaDB **10.4** (versión del servidor original) y 10.11.

## Diagrama

```mermaid
erDiagram
    institutions ||--o{ organizations : "tiene"
    organizations ||--o{ organizations : "depende de"
    users ||--o{ memberships : "tiene permisos"
    organizations ||--o{ memberships : "en"
    institutions ||--o{ program_types : ""
    organizations ||--o{ programs : "ofrece"
    program_types ||--o{ programs : "clasifica"
    programs ||--o{ cohorts : "se dicta en"
    partners |o--o{ cohorts : "avala (aliada acreditada)"
    partners ||--o{ memberships : "usuarios de la aliada"
    partners ||--o{ signers : "firmantes de la aliada"
    funding_units |o--o{ cohorts : "financia"
    partners |o--o{ cohorts : "coorganiza"
    partners ||--o{ partner_contacts : "representado por"
    persons ||--o{ partner_contacts : ""
    organizations ||--o{ signers : ""
    persons ||--o{ signers : "es"
    cohorts ||--o{ cohort_signers : "firmado por"
    signers ||--o{ cohort_signers : ""
    cohorts ||--o{ enrollments : "inscribe"
    persons ||--o{ enrollments : "participa"
    enrollments ||--o{ certificates : "recibe"
    certificate_templates ||--o{ certificates : "diseño"
    cohorts ||--o{ certificate_templates : "diseño del curso"
    enrollments ||--o{ certificate_drafts : "borradores (uno abierto)"
    certificate_drafts ||--o{ certificate_endorsements : "aval o rechazo"
    certificate_drafts |o--o| certificates : "al emitirse"
    registry_books ||--o{ certificates : "libro / folio / renglón"
    certificates |o--o| certificates : "reemplaza a"
```

## Tablas

| Tabla | Qué guarda | Reglas principales |
|---|---|---|
| `institutions` | La UCLA | Siglas únicas |
| `organizations` | Decanatos, direcciones, rectorado… que emiten diplomas | Siglas únicas por institución; jerarquía opcional; id de página de LinkedIn |
| `memberships` | Permisos: usuarios de la universidad (`admin`, `issuer`, `viewer`) en una organización o en toda la institución, y usuarios de una aliada (`endorser`, `viewer`) | Un permiso por usuario y alcance; un usuario de aliada no administra |
| `persons` | Ficha única de persona: estudiantes, responsables, firmantes | **Documento único** (tipo + número) |
| `partners` / `partner_contacts` | **Organizaciones aliadas** (academias, fundaciones, empresas) y su persona responsable. Papel (`role`): **aliada** (acreditada, avala) o **coorganizador** (no avala). Incluye si su aval es obligatorio | **Código único** (mayúsculas, dígitos y guiones) y nombre único |
| `program_types` | Curso, diplomado, taller… | Siglas únicas |
| `programs` | El programa (lo que se ofrece) | Nombre único por organización y tipo. `code`: sigla única en la organización (2–12 letras o números), va en el código de sus cohortes: `TIPO-ORG-SIGLA-COHORTE-AÑO[-ALIADA]` |
| `cohorts` | Cada vez que se dicta: año, cohorte, fechas, modalidad, horas | **Código permanente único**; no se repite programa + año + cohorte; fin ≥ inicio |
| `signers` / `cohort_signers` | Dos bancos de firmas: **académicas** (universidad) y de cada **aliada**, con cargo, vigencia e imagen; y quién firma cada cohorte | Un firmante es académico o de una aliada, nunca ambos |
| `enrollments` | Participación y resultado (aprobado, asistió, ponente…) | Una por persona, cohorte y rol; asistencia 0–100 % |
| `certificate_templates` | Plantilla **base** de la organización y **diseño propio de cada curso** (`cohort_id`, `base_template_id`), con tamaño y orientación | Versionadas: una versión no se edita (trigger); solo se activa o desactiva. `layout`: JSON con los elementos en mm (`text` con campos `{nombre}`…, `signature` con su casilla, `qr`, `logo`); quién firma cada casilla va en `cohort_signers.sort_order` |
| `certificate_drafts` | Diploma en preparación, antes de emitir | Si la aliada exige aval, no queda listo ni se emite sin un aval aprobado posterior a cualquier rechazo; emitido y cancelado son finales. Varios por inscripción (reemisión, `replaces_certificate_id`), pero uno solo abierto (`open_enrollment_id`, migración 008) |
| `certificate_endorsements` | Avales y rechazos de la aliada | Solo la aliada del curso, solo mientras espera aval; rechazo con motivo; no se modifica ni se borra |
| `registry_books` | Libros de registro de títulos | Número de libro único por organización; uno solo abierto a la vez (`open_organization_id`, migración 008) |
| `certificates` | Diplomas emitidos | Ver abajo |
| `audit_log` | Quién hizo qué, cuándo, desde dónde, con valor anterior y nuevo | **No se modifica ni se borra** (triggers) |
| `password_resets` | Enlaces para recuperar la contraseña (migración 011) | Solo la **huella SHA-256** del enlace; vence en 60 minutos, sirve una vez y se anula al pedir otro o al cambiar la contraseña |

### Certificados como documento de archivo

- Identificadores únicos e independientes: `public_id` (UUID para la URL), `verification_code` (corto, impreso), `registration_number` (institucional) y la terna **libro / folio / renglón**.
- `snapshot`: JSON congelado con todo lo que dice el diploma el día de emisión. Si mañana se corrige el nombre del programa, el diploma emitido no cambia.
- `pdf_sha256`: huella del PDF para comprobar en la página de verificación que el archivo no fue alterado.
- **Inmutable por trigger**: nada de lo emitido se puede modificar; el PDF se adjunta una sola vez; solo se permite pasar de *emitido* a *anulado*, con fecha, responsable y motivo obligatorios; un anulado no se reactiva; nada se borra. Para corregir, se anula y se emite otro que apunta al anterior (`replaces_certificate_id`).

## Correspondencia con las tablas heredadas

| Heredada | Nueva | Notas |
|---|---|---|
| `attached_units` | `organizations` | El tipo (decanato, dirección…) se deduce del nombre |
| `study_types` | `program_types` | — |
| `studies` | `programs` + `cohorts` | Cada fila es una cohorte; los programas se agrupan por organización + tipo + nombre. El **código heredado** (`DIP-DC-6-2024-1234-…`) se guarda como código permanente de la cohorte. `Identification_Document` es el **número de registro del estudio**: pasa a `cohorts.study_registration_number` (migración 009) |
| `associates` | `partners` | Coorganizan junto con la UCLA, que es siempre la institución principal; **no avalan** diplomas. La cohorte los referencia en `partner_id` (decidido el 18-12-2026) |
| `responsibles`, `student` | `persons` | Se unifican por documento; `V-` pasa a `V`; correos en minúsculas |
| `responsible_associates` | `partner_contacts` | — |
| `academy` | `partners` (`kind = academia`) | Es la organización aliada acreditada: su número pasa a ser su código. La cohorte la referencia en `endorsing_partner_id` |
| `unit_resources` | `funding_units` | Ahora se puede asociar a una cohorte |
| `student_studies` | `enrollments` | Libro, folio y renglón heredados van a las notas (la tabla está vacía) |
| `users` | `users` + `memberships` | Se reutiliza `users`. Nivel 1 → administrador de la institución; nivel 2 → consulta |

Cada fila nueva guarda el id de origen (`legacy_*`) y la fecha de registro original (`created_at`). Los registros desactivados también se importan, como inactivos o cancelados.

El importador se detiene sin guardar nada si dos estudios repiten programa, año y cohorte; ese caso exige corregir el dato de origen. Las siglas o nombres repetidos se distinguen con un sufijo (`-id`), y las personas con el mismo documento se unifican con un aviso.

## Preguntas abiertas

1. ~~¿Qué es la "Academia"?~~ **Resuelto:** es la organización aliada acreditada por la universidad; su número es su código único. Fusionada con `partners` en la migración 004.
2. ~~¿Qué es `Identification_Document` en un estudio?~~ **Resuelto:** es el número de registro de cada estudio. Va en `cohorts.study_registration_number`, se edita en la cohorte, se puede imprimir con `{registro_estudio}` y se muestra al verificar el diploma.
3. **¿Cómo se numeran hoy los libros de registro** (un libro por organización, o uno institucional)? El modelo admite libros por organización.
4. **Estados de una cohorte**: el importador marca *abierta* toda cohorte activa. ¿Las de años anteriores deben pasar a *cerrada*?
