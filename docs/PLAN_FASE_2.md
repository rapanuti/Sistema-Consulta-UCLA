# Plan de la fase 2 — emisión de diplomas verificables

Requisitos acordados con el responsable del proyecto (18-12-2026). Parte del modelo de la fase 1 ([MODELO_DATOS.md](MODELO_DATOS.md)).

## Lo que debe hacer el sistema

1. **Organizaciones aliadas.** La universidad acredita instituciones externas (academias, fundaciones, empresas) para que dicten cursos avalados por ella. Cada una tiene un **código único**, que forma parte del código de sus cursos. Las crea la universidad desde una sección propia.
2. **La universidad registra todo.** Cursos, cohortes, participantes y diplomas los carga la universidad. Cada aliada tiene **usuarios propios** que solo ven lo suyo: consultan sus certificados y les dan el **aval**.
3. **Aval configurable.** Cada aliada decide si su aval es **obligatorio** antes de emitir o si el diploma puede salir sin él.
4. **Dos bancos de firmas.** Las firmas **académicas** (autoridades de la universidad) y las de **cada aliada** se registran por separado, con nombre, cargo, vigencia e imagen de la firma.
5. **Diseño por curso.** Cada curso diseña su diploma, partiendo de una plantilla base de su organización, y ubica libremente las firmas, el logo, el QR y los textos.
6. **Verificación pública.** Cada participante recibe un enlace y un **código QR** que abren una página pública con:
   - el diploma tal como se emitió;
   - los datos en texto (participante, curso, organización, fecha, horas, firmantes);
   - el estado: **válido** o **anulado**;
   - la cédula parcialmente oculta;
   - botones para **descargar el PDF**, **agregar a LinkedIn** (formulario ya lleno: nombre, emisor, fecha, ID y enlace) y **copiar el enlace**.
7. **Búsqueda pública por cédula.** Una página donde, con la **cédula completa y exacta**, se ven todos los diplomas de esa persona en cualquier organización. Solo muestra el nombre; no se busca por nombre (evita que cualquiera rastree a otras personas).

## Cambios al modelo (migración 004)

| Cambio | Motivo |
|---|---|
| Unificar `partners` y `academies` en **organizaciones aliadas** (`partners`), con `code` único, `kind` (academia, fundación, empresa…), logo y `endorsement_required` | **Decidido:** la "Academia" heredada es la organización aliada; su número es el código que ya forma parte del código del curso |
| `memberships` admite alcance **aliada** (`partner_id`) con rol `endorser` o `viewer` | Usuarios de las aliadas que avalan o consultan |
| `signers`: firmante de la **universidad** o de una **aliada**, con imagen de firma y huella | Dos bancos de firmas separados |
| `certificate_templates`: plantilla **base** por organización y plantilla **por cohorte** derivada de ella; versionadas | Cada curso diseña su diploma |
| Antes de emitir, un **borrador** (`certificate_drafts`) por inscripción aprobada: se revisa, se avala si corresponde y recién ahí se emite el certificado inmutable | El certificado emitido sigue sin poder cambiarse; el aval ocurre antes |
| `certificate_endorsements`: quién avaló, cuándo y con qué decisión (aprobado o rechazado, con motivo) | Trazabilidad del aval |

## Etapas

Cada etapa termina con pruebas (`db_test.php`, `smoke.sh`) y un recorrido en el navegador.

1. **Modelo** — migración 004 e importador ajustado. ✅ *Hecho el 18-12-2026: 62 pruebas de base de datos y 50 de humo, en MariaDB 10.4 (base nueva) y 10.11 (sobre datos ya importados).*
2. **Pantallas de administración sobre el modelo nuevo**
   - Organizaciones de la universidad.
   - Organizaciones aliadas: alta, código, aval obligatorio o no. ✅ *Pantalla `PHP/Partners.php` (aliadas y coorganizadores; migración 005 con el papel de cada una). El logo se carga en `PHP/Logos.php` (ver abajo).*
   - Usuarios y permisos, incluidos los usuarios de las aliadas. ✅ *`PHP/Users.php` y `PHP/User_Permissions.php`, solo para administradores. Un usuario es del personal de la UCLA o de una aliada, nunca de ambos; los de aliadas no entran al panel (su portal llega con la emisión). Nadie se quita su propio permiso de administrador ni deja a la UCLA sin administradores. Migración 006: nombre de usuario único.*
   - Firmantes académicos y firmantes de cada aliada, con carga de imagen. ✅ *`PHP/Signers.php`. Las imágenes se validan (PNG/JPG, 2 MB), se recodifican a PNG, se guardan en `storage/` con su huella SHA-256 (fuera de la web y de git) y solo se ven con sesión, por `PHP/File.php`. La persona se reutiliza por documento. Solo administradores editan aliadas y firmantes.*
   - Programas y cohortes. ✅ *`PHP/Programs.php` y `PHP/Cohorts.php`. Código permanente al crear la cohorte: `TIPO-ORG-SIGLA-COHORTE-AÑO[-ALIADA]` (la sigla del programa evita que dos programas del mismo tipo y organización den el mismo código; no cambia una vez usada). La aliada es opcional («Solo la UCLA»). Cada usuario ve y edita solo sus organizaciones (administrador o emisor escriben; consulta solo lee). La aliada de una cohorte no cambia si ya hay diplomas en preparación.*
   - Inscripción de participantes, también por carga de planilla (CSV). ✅ *`PHP/Enrollments.php`. Uno a uno o por planilla (plantilla descargable; acepta «;» o «,», UTF-8 o Latin-1, cédulas con puntos o con la letra). La planilla se importa completa o nada, con el error por fila. La persona es única por documento: si ya existe se reutiliza su ficha y su nombre. Resultado, nota y asistencia por participante, y «Aprobar pendientes» en bloque.*
   - Retirar las pantallas y tablas heredadas una vez portadas. ✅ *Pantallas retiradas: datos académicos (registrar y consultar) y estudios (registrar y consultar), con sus procesadores. Las reemplazan `PHP/Catalogs.php` (organizaciones, tipos de programa y unidades de recursos; el código no cambia si ya tiene programas) y `PHP/Programs.php`. Las direcciones viejas redirigen (301). El panel principal cuenta programas, cohortes y diplomas. Las **tablas** heredadas se conservan como origen del importador, que ya no pisa lo corregido. Sin pantalla por ahora: los contactos de las aliadas (`partner_contacts`), que el sistema no usa todavía. El «título en el diploma» del tipo de programa ahora sí se imprime.*
3. **Diseñador de diplomas** — lienzo tamaño carta u oficio, horizontal o vertical; fondo; elementos que se arrastran (textos con variables como `{nombre}` o `{horas}`, firmas, logos, QR); vista previa con datos reales; guardar como versión. ✅
   - *`PHP/Templates.php` (plantillas base: de una organización o de toda la universidad, estas solo para administradores) y `PHP/Template_Designer.php` (la misma pantalla diseña una plantilla base o el diploma de una cohorte, que parte de una base).*
   - *Medidas en milímetros; el layout es JSON (`includes/diploma.php`) y el mismo HTML (`CSS/diploma.css`) sirve para el diseñador, la vista previa del servidor (`PHP/Template_Preview.php`) y el PDF de la etapa 4.*
   - *Todo diploma debe mostrar `{nombre}`, `{programa}`, `{codigo_verificacion}` y el QR; un campo inexistente se rechaza. Si el guardado falla, lo diseñado se recupera.*
   - *Guardar nunca modifica: crea la versión siguiente y retira la anterior. Si otra persona guardó antes, se avisa en vez de pisar su versión.*
   - *En el diseño de una cohorte se elige quién firma cada casilla: firmantes académicos de su organización o de toda la universidad, y los de la aliada que avala; solo firmas vigentes. Se avisa de las casillas sin firmante.*
   - *Fondo PNG o JPG hasta 5 MB (los JPG se conservan como JPG), guardado en `storage/templates/` y servido solo con sesión.*
   - *El QR real llegó en la etapa 4. Logos: `PHP/Logos.php` carga el de la UCLA y los de las aliadas (administradores de la UCLA) y los de las organizaciones (quien puede editar la organización). PNG o JPG de hasta 2 MB, validado y regrabado como PNG. Cambiar o quitar un logo no borra el archivo anterior, porque los diplomas emitidos lo citan en su `snapshot`; queda en la bitácora (`update_logo`, `remove_logo`). Sin logo propio, la UCLA usa el escudo del sistema.*
4. **Emisión** ✅
   - Borradores por cohorte; avalar o rechazar (usuarios de la aliada). ✅ *`PHP/Issuance.php` → «Preparar diplomas» crea un borrador por cada aprobado o asistente (los que no aprobaron no reciben diploma). Si la aliada exige aval quedan «esperando aval»; si no, «listos». Lo que dice el diploma queda congelado en el borrador: si después cambian los datos o el diseño, «Preparar» los pone al día y, si hay aval, vuelven a la aliada.*
   - *Portal de aliadas (`PHP/Partner_Endorsements.php`, `PHP/Partner_Certificates.php`): sus usuarios entran con el mismo inicio de sesión y solo ven los diplomas de sus cursos. Revisan cada uno y avalan o rechazan (con motivo) en lote; el rol «consulta» solo mira. Cada decisión queda en `certificate_endorsements` (inmutable).*
   - Emisión en lote: número de registro, libro, folio y renglón. ✅ *`PHP/Registry_Books.php`: un libro abierto por organización (migración 008). Cada diploma ocupa el folio y renglón siguientes; número de registro `ORG-AÑO-00001`; código de verificación de 10 caracteres sin letras confusas (`XXXX-XXXX-XX`). Hasta 300 por vez. Todo o nada: si el libro se llena a mitad, no se emite ninguno ni queda PDF suelto.*
   - PDF generado del diseño, con QR y huella SHA-256. ✅ *Dompdf con el mismo HTML del diseñador; imágenes incrustadas, sin acceso a la red. El certificado guarda un `snapshot` con todo lo que dice el diploma (datos, diseño, firmantes y rutas de las imágenes por su huella), así que el PDF se puede rehacer idéntico. La descarga (`PHP/Certificate_File.php`) comprueba la huella antes de entregarlo. El QR apunta a `PUBLIC_BASE_URL/Verify.php?id=<uuid>` (la página pública llega en la etapa 5).*
   - Anulación con motivo y reemisión. ✅ *Anular pide motivo y no se deshace. Para reemitir se corrigen los datos y se usa «Preparar»: el nuevo borrador apunta al certificado anulado, pasa por el aval si corresponde y el nuevo diploma queda enlazado (`replaces_certificate_id`). Migración 008: varios borradores por inscripción, pero uno solo abierto.*
5. **Parte pública** ✅
   - Verificación: diploma, datos, estado y botones (PDF, LinkedIn, copiar enlace). ✅ *`Verify.php?id=<uuid>` (el enlace del QR) o `Verify.php?code=…` (el código impreso, con o sin guiones). Se dibuja desde el `snapshot`, con la cédula enmascarada también dentro del diploma (`V-•••••162`). El anulado lo dice con su fecha, se marca «ANULADO», no ofrece PDF ni LinkedIn y enlaza al diploma que lo reemplaza. La huella SHA-256 permite comprobar una copia del PDF.*
   - Búsqueda por código o por cédula exacta, con límite de consultas por IP. ✅ *`Search.php`: cédula completa (acepta puntos), por POST para que no quede en la dirección ni en los registros; muestra el nombre y solo los diplomas vigentes. Si no hay diplomas, no revela el nombre. Límite: 30 códigos y 20 búsquedas cada 10 minutos por IP (`storage/ratelimit/`, solo una huella de la IP). Las páginas públicas piden no ser indexadas por buscadores.*
   - Metadatos para que el enlace se vea bien al compartirlo. ✅ *Open Graph con el tipo, el programa, la organización y el estado; sin nombre ni cédula.*
   - *LinkedIn: «Agregar a mi perfil» con nombre, organización, mes y año, enlace e identificador ya rellenos. Con `LINKEDIN_ORGANIZATION_ID` (o el campo de la organización) LinkedIn muestra el logo de la UCLA.*
6. **Pantallas de error** ✅ *`includes/errors.php`: una sola pantalla con el tema de la parte pública, sin usar la base (funciona aunque la base sea lo que falló). Lo que una página escribió antes de fallar se descarta. En local la usa `router.php`; en Apache, `ErrorDocument` → `Error.php`.*
   - 404 página no encontrada, 403 sin permiso (p. ej., usuario de una aliada que intenta ver otra), 500 error interno con un código de referencia para buscarlo en el log, sesión vencida o formulario expirado (CSRF), mantenimiento. ✅ *404 también para el código interno bloqueado, sin revelar que existe. Lo ajeno (diploma o plantilla de otra organización o aliada) responde 404, no 403, para no confirmar que existe. 500: código de 8 caracteres que aparece en el log como `[ucla] ref …`; con `APP_DEBUG=1` muestra además el error. Sesión: se cierra tras `SESSION_IDLE_MINUTES` sin actividad y el inicio de sesión lo explica; un formulario vencido (CSRF) vuelve a su pantalla con el aviso. Mantenimiento: `php database/maintenance.php on [mensaje] | off`, responde 503 con `Retry-After`.*
   - En la parte pública: diploma no encontrado, diploma **anulado** (con fecha y aviso, sin ocultarlo), demasiadas consultas. ✅ *Resuelto en la etapa 5, dentro de la misma página para poder intentar de nuevo (404 y 429).*
   - Configurarlas en `router.php` y en `.htaccess` (`ErrorDocument`), sin mostrar detalles técnicos fuera del modo de desarrollo.

## Decisiones tomadas

- La **UCLA es siempre la institución principal** de todo diploma.
- La "Academia" heredada es la **organización aliada que avala**; su número es su código.
- Los "asociados" heredados (p. ej., Amigos de la UCLA) **coorganizan** junto con la UCLA y **no avalan**: en la cohorte van como coorganizador (`partner_id`), separados de la aliada que avala (`endorsing_partner_id`).

## Decisiones pendientes

1. ~~¿"Academia" = organización aliada?~~ **Sí** (18-12-2026). Se fusionan; el número de la academia pasa a ser el código de la aliada.
2. ~~¿Qué es el "Número de identificación" de cada estudio?~~ **El número de registro del estudio** (18-12-2026): `cohorts.study_registration_number`, imprimible con `{registro_estudio}`.
3. ~~Generador de PDF~~ **Dompdf con Composer** (18-12-2026).
4. ~~Dominio público de las páginas de verificación~~ **Lo define quien instala el sistema, en Ajustes** (18-12-2026). Va impreso en el QR y no debe cambiar.
5. ~~Cuántos dígitos de la cédula se muestran~~ **Los 3 últimos** (18-12-2026), `V-•••••162`.
