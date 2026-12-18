# Sistema de Consulta UCLA

Sistema para que la **UCLA** registre cursos, diplomados y otros estudios, y emita **diplomas
verificables en la web**. La UCLA es siempre la institución principal; a su lado participan:

- **Organizaciones de la universidad** (decanatos, direcciones, rectorado…), que ofrecen los programas.
- **Organizaciones aliadas** (academias acreditadas, con código único), que dictan cursos y los
  **avalan**; cada aliada decide si su aval es obligatorio para emitir.
- **Coorganizadores** (fundaciones, asociaciones), que organizan junto con la UCLA y no avalan.

Cada diploma tendrá un diseño propio por curso, firmas académicas y de la aliada, PDF, código QR,
página pública de verificación, botón para agregarlo a LinkedIn y búsqueda pública por cédula.

PHP 8.1+ sin framework, MariaDB 10.4+ (o MySQL 8) y Bootstrap 5.

## Estado y hoja de ruta

| Fase | Contenido | Estado |
|---|---|---|
| 0. Estabilización | Seguridad (CSRF, contraseñas, sesiones, consultas preparadas), errores corregidos, tema tipo macOS | ✅ Hecha |
| 1. Modelo de datos | Esquema nuevo junto al heredado, importador repetible, certificados y bitácora inmutables, auditoría | ✅ Hecha |
| 2.1 Modelo de diplomas | Aliadas con código, usuarios de aliadas, dos bancos de firmas, diseño por curso, aval antes de emitir | ✅ Hecha |
| 2.2 Administración | Pantallas sobre el modelo nuevo: aliadas, usuarios, firmantes, programas, cohortes, participantes (también por CSV) | ✅ Lista |
| 2.3 Diseñador | Plantillas base por organización e institucionales; diseño propio de cada cohorte con elementos que se arrastran, firmantes por casilla y versiones | ✅ Lista |
| 2.4 Emisión | Aval, emisión en lote con libro/folio/renglón, PDF con QR y huella | Pendiente |
| 2.5 Parte pública | Verificación, LinkedIn, búsqueda por cédula | Pendiente |
| 2.6 Pantallas de error | 404, 403, 500, sesión vencida, mantenimiento; diploma anulado o no encontrado | Pendiente |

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

3. Migraciones e importación al modelo nuevo (ver [docs/MODELO_DATOS.md](docs/MODELO_DATOS.md)):

   ```bash
   php database/migrate.php
   php database/import_legacy.php
   ```

   En un servidor con datos, **respalde la base antes de migrar**: MariaDB no deshace los
   cambios de estructura, y una migración que falla a mitad deja la base a medio cambiar.

4. Servidor:

   ```bash
   php -S 127.0.0.1:8080 router.php
   ```

   Abra http://127.0.0.1:8080. El usuario inicial es el que trae `ucla_system.sql`;
   cambie su contraseña antes de usar el sistema con datos reales.

## Pruebas

Con el servidor en marcha (crea registros de prueba con prefijo `ZZ`; úsela solo en desarrollo):

```bash
./tests/smoke.sh        # recorre las pantallas por HTTP (154 comprobaciones)
php tests/db_test.php   # reglas del modelo e importación (69 comprobaciones)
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
| `storage/` | Imágenes subidas (firmas). No se publica ni va a git: respáldela junto con la base |
| `tests/` | Prueba de humo de punta a punta y pruebas de base de datos |
| `docs/` | Diagnóstico, modelo de datos y plan |

En producción con Apache, `.htaccess` impide servir `.env`, `includes/`, `database/`, `docs/`, `tests/`, `storage/` y los `.sql`.
El servidor necesita las extensiones `gd` y `fileinfo` para recibir imágenes, y permiso de escritura en `storage/`.
