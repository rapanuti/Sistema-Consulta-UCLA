# Diagnóstico y plan — Sistema de Consulta UCLA

Fecha: 18-12-2026. Revisión hecha en local (PHP 8.5 + MariaDB 10.11 en Docker, con `ucla_system.sql`).
Cada error marcado **[probado]** se reprodujo contra la base local; los demás salen de leer el código.

---

## Estado de la fase 0 (18-12-2026)

Decisión: **se sigue con PHP sin framework** (ver 3.4).

La fase 0 está hecha en la copia de trabajo y la prueba automática `tests/smoke.sh` pasa (45 de 45, sin warnings de PHP). Resumen:

- **Base común** en `includes/`: configuración por `.env`, conexión con errores como excepciones, sesión con cookie `HttpOnly` y `SameSite`, CSRF en todos los formularios, mensajes por sesión en lugar de parámetros en la URL, escape al mostrar (`e()`) en vez de al guardar.
- **Los 7 catálogos académicos** se definen una sola vez (`includes/catalogs.php`), con validación por campo; las páginas de registro y consulta y el procesador se generan a partir de esa definición.
- **Errores corregidos**: 1, 2, 3, 4, 6, 7, 8, 9 (P0) y 10–24 (P1), salvo lo anotado abajo.
- **Contraseñas**: `password_hash`; las MD5 existentes se convierten solas al iniciar sesión. Migración `database/migrations/001_users_password_hash.sql` (amplía la columna) con `php database/migrate.php`.
- **Editar ya no cambia la fecha de registro** (`Date` queda como fecha de creación).
- **Cerrar sesión** solo por POST con token.
- **Código interno no publicado**: `.htaccess` (Apache) y `router.php` (servidor de desarrollo) bloquean `.env`, `includes/`, `database/`, `docs/`, `tests/` y los `.sql`.
- **Menú**: "Estudiantes", "Usuarios" y "Ajustes" aparecen marcados como *Pronto* en lugar de llevar a páginas inexistentes. La búsqueda del encabezado, que no hacía nada, se quitó.

Quedó para la fase 1 y ya se resolvió en el modelo nuevo: código permanente, vistas sin `DEFINER`, auditoría. ~~Sigue pendiente un límite de intentos de inicio de sesión más allá de una pausa corta.~~ *Resuelto (18-12-2026): bloqueo de 15 minutos tras 5 fallos (migración 010 y `includes/login_guard.php`).*

---

## Estado de la fase 1 (18-12-2026)

Modelo nuevo creado **junto** a las tablas actuales; las pantallas siguen funcionando igual. Detalle, diagrama, correspondencia y preguntas abiertas en [MODELO_DATOS.md](MODELO_DATOS.md).

- Migraciones `002_modelo_diplomas.sql` (16 tablas: organizaciones, permisos, personas, programas, cohortes, firmantes, inscripciones, plantillas, libros de registro, certificados y bitácora) y `003_vistas_sin_definer.sql`.
- Importador repetible `database/import_legacy.php` (con `--dry-run`): el código de cada estudio queda **congelado** como código permanente de la cohorte.
- Certificados y bitácora **inmutables por trigger**; unicidad de persona por documento, de cohorte por programa + año + número y de libro + folio + renglón.
- Bitácora de auditoría activa en todas las operaciones actuales (alta, edición, baja, inicio y cierre de sesión, intentos fallidos), en la misma transacción que el cambio.
- Pruebas: `tests/db_test.php` (33) y `tests/smoke.sh` (50), en MariaDB 10.4 y 10.11.

Siguiente: fase 2, emisión de diplomas verificables. Plan en [PLAN_FASE_2.md](PLAN_FASE_2.md).

---

## 1. Errores del sistema actual

### P0 — Bloquean el uso o exponen datos

| # | Error | Dónde | Evidencia |
|---|---|---|---|
| 1 | **El Dashboard no exige sesión.** Cualquiera entra sin iniciar sesión. | `PHP/Dashboard.php` | [probado] HTTP 200 sin cookie |
| 2 | **"Eliminar estudio" rompe con error fatal** y el estudio no se elimina: usa `$stmtStudyType`, que no existe. | `Configuration/Process_Study.php:63` | [probado] `Call to a member function execute() on null`; el estudio sigue `Active` |
| 3 | **La cédula del estudio se guarda como `0`.** `bind_param` declara `Identification_Document` como entero (`i`), así que `V-123` se convierte en `0`. El código del estudio queda mal (`DIP-CEE-1-2026-1234-0`). Lo mismo pasa al editar. | `Configuration/Register_Study.php:43`, `Process_Study.php:47` | [probado] |
| 4 | **Registrar un estudio deja la pantalla en blanco**: después del `INSERT` no hay redirección ni mensaje. | `Configuration/Register_Study.php` | [probado] HTTP 200 vacío |
| 5 | ~~No se puede registrar un responsable~~. **Descartado**: el formulario sí envía `V-` y `Female/Male/Other`; el fallo venía de la prueba manual, que mandó otros valores. Sí era cierto que el procesador no validaba los valores permitidos. | `Configuration/Academic_Data.php` | Corregido en la revisión |
| 6 | **Editar la relación Asociado–Responsable nunca funciona**: el botón se llama `action_edit`, pero el procesador busca `action_btn`. Además `bind_param("issd")` declara la fecha como número decimal. | `PHP/Academic_Consultation.php:978`, `Process_Academic_Data.php:147` | [probado] "Acción no válida" |
| 7 | **El modal de editar estudio no precarga los selectores** (tipo, academia, unidad, asociado) y lanza 7 errores de JavaScript. Al guardar, esos campos van vacíos y la edición falla con "Datos vacíos". | `JS/Modal.js` | [probado] 7 × `Cannot set properties of null` |
| 8 | **Contraseñas en MD5 sin sal**; el usuario semilla tiene una contraseña trivial. | `Configuration/Login.php`, tabla `users` | MD5 se revierte en segundos |
| 9 | **Credenciales de la base en el código** (ahora vacías en el repo; ya se leen de variables de entorno en local). | `Configuration/Connection_DB.php` | — |

### P1 — Funcionan mal o a medias

| # | Error | Dónde |
|---|---|---|
| 10 | `Process_Academic_Data.php` ejecuta **los 7 `UPDATE` en cada edición**, cada uno **dos veces**, con variables sin definir (genera *warnings*). Solo funciona de casualidad para la primera entidad. [probado] | `Configuration/Process_Academic_Data.php` |
| 11 | `$mysqli->insert_id` usa una variable que no existe (la conexión se llama `$Connection`). [probado: *warnings*] | `Configuration/Academic_Data.php:113,142` |
| 12 | Los errores de base de datos se muestran al usuario con `echo $e->getMessage()`: filtra detalles internos. | varios |
| 13 | Tras `header("Location…")` no hay `exit()`: el script sigue ejecutando. | `Academic_Consultation.php`, `Study_Consultation.php`, `Process_*.php` |
| 14 | Enlaces del menú a páginas que no existen: `Register_Student.php`, `Student_Information.php` (404). "Usuarios" y "Ajuste" apuntan a `#`. | menú lateral, todas las páginas |
| 15 | Scripts que no existen: `bootstrap/js/jquery.min.js`, `JS/Confirmation.js` (404). jQuery se carga dos veces y DataTables en dos versiones (1.10 y 2.1). | todas las páginas |
| 16 | La página de login carga Bootstrap desde `../bootstrap/...`, fuera de la raíz (404). | `Login.php` |
| 17 | `Study_Information.php` incluye la consulta **antes** de validar la sesión. | `PHP/Study_Information.php:4` |
| 18 | IDs HTML repetidos (`data-table`, `action_edit`, `deleteBtn`, `A_Name` dos veces en el mismo formulario). | `PHP/Academic_Consultation.php` |
| 19 | La tabla de estudios se sale de la pantalla y queda tapada por la barra lateral (`min-width: 900px`). [probado] | `CSS/Information_Query.css` |
| 20 | `Modal.js` registra 8 juegos de *listeners* sobre los mismos botones en todas las páginas. | `JS/Modal.js` |
| 21 | Sin protección CSRF en ningún formulario; sin regenerar el ID de sesión al iniciar sesión. | todos los formularios |
| 22 | El correo se guarda en MAYÚSCULAS y los datos se escapan con `htmlspecialchars` **antes** de guardarlos (se escapa al mostrar, no al guardar). | `Configuration/*.php` |
| 23 | "¿Olvidó su contraseña?" no hace nada. `lang="en"` en páginas en español. Fuente mal escrita (`'Monserrat'`). | `Login.php`, CSS |
| 24 | La pantalla para registrar un estudio se titula "Registrar Estudiante", y en el menú aparece como "Registrar Tipo de Estudios". | `PHP/Register_Study.php` |

### P2 — Funcionalidad que falta

- No hay módulo de **estudiantes** (la tabla `student` existe, pero no hay pantallas).
- No hay módulo de **usuarios ni roles** (`Level` 1/2 no se usa en ningún lado).
- El Dashboard es texto de relleno.
- La búsqueda del encabezado no hace nada.
- `unit_resources` se registra pero no se relaciona con nada.

---

## 2. Base de datos

### 2.1 Mirada técnica

- **Sin restricciones de unicidad**: se pueden duplicar tipos de estudio, unidades, academias y personas con la misma cédula.
- **Tipos mal elegidos**: `Cohort` es entero (no admite "2026-I"); `Year YEAR(4)`; `Number_Hours INT` sin decimales; `Phone_Number varchar(13)` sin formato; `Password varchar(33)` (MD5).
- **Columnas genéricas `Date` y `Status`** en todas las tablas: no se sabe si `Date` es de creación o de modificación, y cada edición **sobrescribe la fecha** (se pierde la fecha original).
- **Borrado lógico sin rastro**: `Status='Inactive'` no dice quién, cuándo ni por qué.
- **El código del estudio no se guarda**: la vista `study_consultation` lo arma en cada consulta (`DIP-DC-6-2024-1234-29762162`). Si se edita la unidad o la academia, **el código cambia**. Eso invalida cualquier diploma ya emitido con el código anterior.
- **La vista filtra por estado**: si se desactiva una academia, desaparecen todos sus estudios de la consulta, aunque sean históricos.
- **Persona duplicada**: `responsibles` y `student` repiten la misma estructura de persona (documento, nombres, teléfono, correo, género).
- Typos que se arrastran al código: `Firts_Name`.
- Las claves foráneas usan `RESTRICT` por defecto (bien), pero no hay índices sobre `Status` ni sobre la cédula, que son los filtros más usados.
- `DEFINER=root@localhost` en las vistas: falla al importar en un servidor sin ese usuario.

### 2.2 Mirada académica

- **El "estudio" mezcla la oferta y la cohorte.** Un diplomado (programa) se dicta varias veces (ediciones o cohortes). Hoy cada repetición es un registro nuevo con nombre libre, sin vínculo con el programa.
- **Faltan datos que un diploma necesita**: fechas de inicio y fin, modalidad (presencial, virtual, mixta), créditos o unidades crédito, horas teóricas y prácticas, contenidos o competencias, calificación, condición (aprobado, asistió, participó, ponente, facilitador).
- **Una sola persona responsable por estudio** (`Id_RA`). Un diploma suele llevar varias firmas: coordinador, decano, director de la unidad.
- **No hay inscripción ni resultado**: `student_studies` existe, pero sin calificación, asistencia ni estado académico, y sin pantallas.
- `Identification_Document` en `studies` no tiene sentido académico: es la cédula de una persona dentro del registro del curso. *(Aclarado el 18-12-2026: es el número de registro del estudio; ver `MODELO_DATOS.md`.)*
- Los nombres de las tablas (`academy`, `associates`, `unit_resources`) no corresponden al vocabulario institucional. Hay que definirlo: decanato, programa, coordinación, aval, ente coorganizador.

### 2.3 Mirada archivística

Un diploma es un **documento de archivo**: debe poder probarse auténtico, íntegro y fiable años después.

- **Registro de títulos**: `student_studies` tiene `Book`, `Folio` y `Line` (libro, folio y renglón). Es la idea correcta y hay que conservarla, con **unicidad por (libro, folio, renglón)** y numeración controlada por el sistema, no tecleada.
- **Identificador permanente**: cada certificado necesita un número de registro y un identificador público (UUID o código corto) que **nunca cambie**, aunque se corrija un dato.
- **Inmutabilidad**: un certificado emitido no se edita. Se **anula** (con motivo, fecha y responsable) y, si hace falta, se emite uno nuevo que referencia al anterior.
- **Instantánea de los datos**: el diploma debe guardar una copia congelada de lo que dijo el día que se emitió (nombre del estudiante, horas, firmantes, plantilla usada). Si mañana se corrige el nombre del programa, el diploma ya emitido no debe cambiar.
- **Integridad**: guardar el hash SHA-256 del PDF emitido, para que la verificación web compare el archivo.
- **Bitácora de auditoría**: quién creó, modificó, firmó, emitió, anuló o descargó cada registro. Hoy no existe.
- **Fechas con significado**: fecha de emisión, fecha de culminación y fecha de registro son tres datos distintos.
- **Plazos de conservación y datos personales**: definir qué se publica en la página de verificación (nombre y programa sí; cédula completa no, mejor enmascarada: `V-29.***.162`).
- **Respaldo**: el PDF emitido y su hash se guardan fuera de la base (almacenamiento de archivos con versión), con copia de seguridad.

---

## 3. Propuesta de producto: diplomas verificables

### 3.1 Qué debe hacer

1. **Multi-organización.** La institución (UCLA) crea **organizaciones** (decanatos, coordinaciones, entes aliados). Cada una administra sus programas, cohortes, firmantes, plantillas y estudiantes, y no ve los de las demás.
2. **Catálogo** de tipos de estudio (curso, diplomado, taller, seminario, congreso…) y de programas por organización.
3. **Cohortes o ediciones** de cada programa, con fechas, horas, modalidad y firmantes.
4. **Inscripción y resultado** de cada estudiante en la cohorte (aprobado, asistió, ponente…).
5. **Plantillas de diploma configurables** por organización y tipo de estudio: fondo, logos, colores, tipografía, textos y posición de firmas. Siempre conservan los **datos base obligatorios** (nombre, cédula, programa, horas, fecha, número de registro, código y QR de verificación), que no se pueden quitar.
6. **Emisión** individual o por lote: genera el PDF, guarda la instantánea y el hash, y asigna libro, folio y renglón.
7. **Verificación pública**: `https://<dominio>/v/<código>` muestra si el diploma es válido o está anulado, con los datos públicos, y permite subir el PDF para comparar su hash. El QR del diploma lleva a esa página.
8. **LinkedIn**: botón "Agregar a mi perfil" que abre el formulario de certificaciones de LinkedIn ya rellenado (nombre del programa, organización emisora, fecha, ID y URL de verificación). Usa la URL pública de LinkedIn para añadir certificaciones (`linkedin.com/profile/add?startTask=CERTIFICATION_NAME&…`) y **no requiere API ni permisos especiales**. Conviene registrar la organización como página de empresa en LinkedIn para pasar su `organizationId` y que salga con logo.
9. **Envío por correo** al estudiante con el PDF y los enlaces de verificación y LinkedIn.
10. (Opcional, fase posterior) Publicar también como **Open Badges 3.0 / W3C Verifiable Credential**, el estándar abierto de credenciales digitales verificables.

### 3.2 Modelo de datos propuesto (resumen)

```
institutions            (la UCLA)
organizations           id, institution_id, nombre, siglas, logo, linkedin_org_id, estado
users                   id, email, password_hash (bcrypt/argon2), nombre, estado
memberships             user_id, organization_id, rol (admin, emisor, consulta)
persons                 id, tipo_doc, documento (único con tipo_doc), nombres, apellidos, correo, teléfono, fecha_nac
study_types             id, organization_id|null, código, nombre
programs                id, organization_id, study_type_id, código, nombre, horas, créditos, contenido, competencias
cohorts                 id, program_id, código (p. ej. 2026-I), inicio, fin, modalidad, horas, estado
cohort_signers          cohort_id, signer_id, orden, cargo_mostrado
signers                 id, organization_id, person_id, cargo, firma_imagen
enrollments             id, cohort_id, person_id, condición, calificación, asistencia, estado
certificate_templates   id, organization_id, study_type_id|null, nombre, versión, diseño (JSON), fondo, activa
certificates            id, uuid_público, número_registro, enrollment_id, template_id + versión,
                        libro, folio, renglón (únicos juntos), fecha_emisión,
                        snapshot (JSON congelado), pdf_path, pdf_sha256,
                        estado (emitido|anulado), anulado_por, anulado_en, motivo, reemplaza_a
audit_log               id, user_id, organization_id, acción, entidad, entidad_id, antes, después, ip, fecha
```

Columnas comunes: `created_at`, `created_by`, `updated_at`, `updated_by` y borrado lógico con `deleted_at` en catálogos. Los certificados nunca se borran.

### 3.3 Plan por fases

| Fase | Contenido | Resultado |
|---|---|---|
| **0. Estabilizar** (corto) | Corregir los P0 y P1 de la sección 1; sesión obligatoria en todas las páginas; `password_hash`; CSRF; `.env`; scripts locales; quitar 404. | El sistema actual funciona sin errores |
| **1. Base de datos nueva** | Migraciones con el modelo de la sección 3.2; script que pase los datos actuales; auditoría. | Base preparada para multi-organización |
| **2. Organizaciones y usuarios** | Alta de organizaciones, usuarios, roles y aislamiento por organización. | Cada ente administra lo suyo |
| **3. Programas, cohortes e inscripciones** | Pantallas de catálogo, cohortes, personas e inscripción (con importación desde Excel/CSV). | Datos académicos completos |
| **4. Plantillas y emisión** | Editor de plantilla con vista previa; generación de PDF; libro, folio y renglón; hash; emisión por lote. | Diplomas en PDF |
| **5. Verificación y LinkedIn** | Página pública `/v/<código>` + QR + comparación de hash; botón de LinkedIn; envío por correo. | Diplomas verificables y compartibles |
| **6. Opcional** | Open Badges 3.0; firma digital del PDF (PAdES); API para terceros. | Interoperabilidad |

### 3.4 Decisión tomada

Se evoluciona **en PHP sin framework** (decidido el 18-12-2026). La base de la fase 0 (`includes/`, migraciones numeradas en `database/migrations/`, prueba `tests/smoke.sh`) es el punto de partida; para necesidades puntuales (PDF, QR) se usarán librerías sueltas con Composer.
