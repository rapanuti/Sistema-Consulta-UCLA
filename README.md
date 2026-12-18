# Sistema de Consulta UCLA

Registro y consulta de estudios (cursos, diplomados y otros) y de sus datos académicos.
PHP 8.1+ sin framework, MariaDB/MySQL y Bootstrap 5.

El diagnóstico y el plan hacia los diplomas verificables están en [docs/DIAGNOSTICO.md](docs/DIAGNOSTICO.md).

## Puesta en marcha (desarrollo)

1. Base de datos. Con Docker:

   ```bash
   docker run -d --name ucla-db -p 127.0.0.1:3307:3306 \
     -e MARIADB_ROOT_PASSWORD=ucla_dev -e MARIADB_DATABASE=ucla_system \
     -v "$PWD/ucla_system.sql:/docker-entrypoint-initdb.d/ucla_system.sql:ro" mariadb:10.11
   ```

2. Configuración: copie `.env.example` como `.env` y complete los datos de la base
   (con el contenedor anterior: puerto `3307`, usuario `root`, clave `ucla_dev`).

3. Migraciones:

   ```bash
   php database/migrate.php
   ```

4. Servidor:

   ```bash
   php -S 127.0.0.1:8080 router.php
   ```

   Abra http://127.0.0.1:8080. El usuario inicial es el que trae `ucla_system.sql`;
   cambie su contraseña antes de usar el sistema con datos reales.

## Pruebas

Con el servidor en marcha (crea registros de prueba con prefijo `ZZ`; úsela solo en desarrollo):

```bash
./tests/smoke.sh
```

## Estructura

| Carpeta | Contenido |
|---|---|
| `includes/` | Arranque común (`bootstrap.php`), diseño (`layout.php`), catálogos y estudios |
| `PHP/` | Páginas del panel |
| `Configuration/` | Procesadores de formularios (solo POST con token CSRF) |
| `database/` | Migraciones numeradas y su ejecutor |
| `JS/app.js`, `CSS/` | Comportamiento y estilos (tema `macos.css`) |
| `tests/` | Prueba de humo de punta a punta |

En producción con Apache, `.htaccess` impide servir `.env`, `includes/`, `database/`, `docs/`, `tests/` y los `.sql`.
