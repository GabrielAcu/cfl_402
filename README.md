# Sistema de Gestión Educativa — CFL 402

Sistema web en PHP 8 + PostgreSQL (Neon) preparado para desplegar en **Vercel** junto con **Neon Serverless Postgres**.

## Arquitectura Vercel + Neon

- **Runtime PHP en Vercel**: `vercel-php@0.7.4` (PHP 8.3 con `pdo_pgsql`, `gd` y `zip` incluidos).
- **Front-controller único** ([api/index.php](api/index.php) + [vercel.json](vercel.json)): enruta todas las vistas PHP mediante una sola Serverless Function (compatible con el plan Hobby de Vercel) y sirve CSS/JS/SVG/imágenes directamente desde el CDN.
- **Base de datos PostgreSQL en Neon**: esquema completo en [database_neon.sql](database_neon.sql).
- **Sesiones y Rate Limiting persistentes**: almacenados en Neon (`php_sessions` y `login_attempts`) para funcionar correctamente en un entorno serverless sin disco persistente.
- **Logging serverless**: en Vercel los logs se envían a `error_log()` (visibles en *Vercel Runtime Logs*).

---

## Despliegue en Vercel + Neon (Paso a paso)

### 1. Crear el proyecto en Vercel y conectar Neon
1. Sube este repositorio a GitHub/GitLab/Bitbucket.
2. En [Vercel](https://vercel.com), haz clic en **Add New → Project** e importa el repositorio.
3. En la pestaña **Storage** del proyecto en Vercel (o desde el Marketplace de Vercel), agrega **Neon (Serverless Postgres)** y vincúlalo al proyecto.
   - Esto inyectará automáticamente `DATABASE_URL` y `POSTGRES_URL` en las variables de entorno de Vercel.

### 2. Cargar el esquema de base de datos en Neon
1. Abre la consola de **Neon** → **SQL Editor** (o usa `psql`).
2. Copia y ejecuta el contenido completo de `database_neon.sql`.
   - Esto crea todas las tablas (`alumnos`, `instructores`, `contactos`, `turnos`, `cursos`, `horarios`, `inscripciones`, `usuarios`, `php_sessions`, `login_attempts`), índices, claves foráneas, datos iniciales y secuencias.
3. **Importante (Seguridad)**: tras el primer ingreso, cambia las contraseñas de los usuarios iniciales (`superAdmin`, `admin`, `instructor`).

### 3. Desplegar
1. Haz un redeploy desde Vercel (o un `git push`).
2. `vercel-php` instalará automáticamente las dependencias de `composer.json` (`phpoffice/phpspreadsheet`).
3. ¡Listo! Accede a tu dominio `https://tu-proyecto.vercel.app/`.

---

## Desarrollo Local (Opcional con Neon)

1. Copia `config/env.example.php` como `config/env.php` (este archivo está en `.gitignore`).
2. Pega tu cadena de conexión `DATABASE_URL` de Neon en `config/env.php`.
3. Asegúrate de tener habilitada la extensión `pdo_pgsql` en `C:\xampp\php\php.ini` (`extension=pdo_pgsql`).
4. Instala dependencias con `composer install` si deseas exportar planillas Excel localmente.
