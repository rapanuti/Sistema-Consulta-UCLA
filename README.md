# Sistema de Consulta UCLA

Sistema para que la **UCLA** registre cursos, diplomados y otros estudios, y emita **diplomas
verificables en la web**. La UCLA es siempre la institución principal; a su lado participan:

- **Organizaciones de la universidad** (decanatos, direcciones, rectorado…), que ofrecen los programas.
- **Organizaciones aliadas** (academias acreditadas, con código único), que dictan cursos y los
  **avalan**; cada aliada decide si su aval es obligatorio para emitir.
- **Coorganizadores** (fundaciones, asociaciones), que organizan junto con la UCLA y no avalan.

Cada diploma tendrá un diseño propio por curso, firmas académicas y de la aliada, PDF, código QR,
página pública de verificación, botón para agregarlo a LinkedIn y búsqueda pública por cédula.

PHP 8.1+ sin framework, MariaDB 10.4+ (o MySQL 8) y Bootstrap 5. Dependencias con Composer:
Dompdf (PDF del diploma) y chillerlan/php-qrcode (código QR).

## Estado y hoja de ruta

| Fase | Contenido | Estado |
|---|---|---|
| 0. Estabilización | Seguridad (CSRF, contraseñas, sesiones, consultas preparadas), errores corregidos, tema tipo macOS | ✅ Hecha |
| 1. Modelo de datos | Esquema nuevo junto al heredado, importador repetible, certificados y bitácora inmutables, auditoría | ✅ Hecha |
| 2.1 Modelo de diplomas | Aliadas con código, usuarios de aliadas, dos bancos de firmas, diseño por curso, aval antes de emitir | ✅ Hecha |
| 2.2 Administración | Pantallas sobre el modelo nuevo: aliadas, usuarios, firmantes, programas, cohortes, participantes (también por CSV) | ✅ Lista |
| 2.3 Diseñador | Plantillas base por organización e institucionales; diseño propio de cada cohorte con elementos que se arrastran, firmantes por casilla y versiones | ✅ Lista |
| 2.4 Emisión | Libros de registro, preparación, aval en el portal de la aliada, emisión en lote con libro/folio/renglón, PDF con QR y huella, anulación y reemisión | ✅ Lista |
| 2.5 Parte pública | Verificación por QR, enlace o código; PDF, LinkedIn y copiar enlace; búsqueda por cédula completa | ✅ Lista |
| 2.6 Pantallas de error | 404, 403, 500 con código de referencia, sesión vencida por inactividad, modo mantenimiento | ✅ Lista |
| Logos | Carga de los logos de la UCLA, sus organizaciones y las aliadas (`PHP/Logos.php`), usados en el diseñador, la vista previa y el PDF | ✅ Listo |
| Retiro de lo heredado | Pantallas de «datos académicos» y «estudios» reemplazadas por Catálogos y Programas; panel principal sobre el modelo nuevo; las direcciones viejas redirigen | ✅ Listo |

Documentación:

- [docs/DIAGNOSTICO.md](docs/DIAGNOSTICO.md): errores encontrados y análisis académico y archivístico.
- [docs/MODELO_DATOS.md](docs/MODELO_DATOS.md): tablas, diagrama, correspondencia con las tablas heredadas.
- [docs/PLAN_FASE_2.md](docs/PLAN_FASE_2.md): requisitos, etapas y decisiones de la fase 2.

## Puesta en marcha (desarrollo)

1. Base de datos. Con Docker:

   ```bash
   docker run -d --name ucla-db -p 127.0.0.1:3307:3306 \
     -e MARIADB_ROOT_PASSWORD=ucla_dev -e MARIADB_DATABASE=ucla_system \
     -v "$PWD/ucla_system.sql:/docker-entrypoint-initdb.d/ucla_system.sql:ro" mariadb:10.11
   ```

2. Configuración: copie `.env.example` como `.env` y complete los datos de la base
   (con el contenedor anterior: puerto `3307`, usuario `root`, clave `ucla_dev`).

3. Dependencias (Composer 2):

   ```bash
   composer install
   ```

4. Migraciones e importación al modelo nuevo (ver [docs/MODELO_DATOS.md](docs/MODELO_DATOS.md)):

   ```bash
   php database/migrate.php
   php database/import_legacy.php
   ```

   El importador se puede repetir: agrega lo que falte y **no toca lo ya importado**, porque desde el
   retiro de las pantallas heredadas los datos se corrigen en el modelo nuevo. `--refresh` vuelve a
   copiar todo desde las tablas heredadas y pisa esas correcciones: úselo solo sobre una base nueva.

   En un servidor con datos, **respalde la base antes de migrar**: MariaDB no deshace los
   cambios de estructura, y una migración que falla a mitad deja la base a medio cambiar.

5. Servidor:

   ```bash
   php -S 127.0.0.1:8080 router.php
   ```

   Abra http://127.0.0.1:8080. El usuario inicial es el que trae `ucla_system.sql`;
   cambie su contraseña antes de usar el sistema con datos reales.

## Mantenimiento

Antes de migrar o restaurar la base en un servidor con usuarios:

```bash
php database/maintenance.php on "Volvemos a las 3:00 p. m."   # todo el sitio muestra el aviso (503)
php database/maintenance.php off
```

Si un usuario ve «Algo salió mal», la pantalla le da un **código de referencia**; búsquelo en el log de PHP
(`[ucla] ref <código>`) para ver el error técnico. La sesión se cierra tras `SESSION_IDLE_MINUTES` minutos sin
actividad (120 por defecto).

## Pruebas

Con el servidor en marcha (crea registros de prueba con prefijo `ZZ`; úsela solo en desarrollo):

```bash
./tests/smoke.sh        # recorre las pantallas por HTTP (235 comprobaciones)
php tests/db_test.php   # reglas del modelo e importación (74 comprobaciones)
```

`db_test.php` también sirve contra otra base: `DB_PORT=3308 DB_PASS=… php tests/db_test.php`.

## Estructura

| Carpeta | Contenido |
|---|---|
| `includes/` | Arranque común (`bootstrap.php`), auditoría (`audit.php`), permisos (`permissions.php`), diseño (`layout.php`) y la lógica de cada pantalla |
| `PHP/` | Páginas del panel |
| `Configuration/` | Procesadores de formularios (solo POST con token CSRF) |
| `database/` | Migraciones numeradas, su ejecutor e importador desde las tablas heredadas |
| `JS/app.js`, `CSS/` | Comportamiento y estilos (tema `macos.css`) |
| `storage/` | Firmas, fondos, logos y **PDF de los diplomas emitidos** (`storage/certificates/`). No se publica ni va a git: respáldela junto con la base; un PDF perdido no se puede reemplazar por otro distinto |
| `vendor/` | Dependencias de Composer (`composer install`); no va a git |
| `tests/` | Prueba de humo de punta a punta y pruebas de base de datos |
| `docs/` | Diagnóstico, modelo de datos y plan |

En producción con Apache, `.htaccess` impide servir `.env`, `includes/`, `database/`, `docs/`, `tests/`, `storage/`, `vendor/`, los `.sql` y los archivos de Composer.
El servidor necesita las extensiones `gd`, `fileinfo`, `mbstring` y `dom`, y permiso de escritura en `storage/`.
Páginas públicas (sin sesión): `Verify.php` (verificación) y `Search.php` (búsqueda por cédula). Tienen un límite de
consultas por dirección IP, guardado en `storage/ratelimit/` (solo una huella de la IP).
En producción defina `PUBLIC_BASE_URL` en `.env`: es la dirección que va en el QR de cada diploma y no cambia después de emitido.
