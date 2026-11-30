# Sistema de Gestión Educativa — CFL 402

Sistema web integral para la administración del **Centro de Formación Laboral 402**, desarrollado en **PHP 8** y **PostgreSQL (Neon)**, desplegado en **Vercel** mediante arquitectura serverless.

---

## Tabla de contenidos

- [Funcionalidades implementadas](#funcionalidades-implementadas)
- [Roles y permisos](#roles-y-permisos)
- [Stack y arquitectura (Vercel + Neon)](#stack-y-arquitectura-vercel--neon)
- [Estructura del proyecto](#estructura-del-proyecto)
- [Despliegue en Vercel + Neon](#despliegue-en-vercel--neon)
- [Desarrollo local](#desarrollo-local)
- [Seguridad implementada](#seguridad-implementada)
- [Pendientes para finalizar el proyecto (Roadmap)](#pendientes-para-finalizar-el-proyecto-roadmap)

---

## Funcionalidades implementadas

- **Autenticación y control de acceso**: inicio/cierre de sesión con contraseñas hasheadas (`bcrypt`), control por roles (`SuperAdmin`, `Admin`, `Instructor`), rate limiting anti fuerza bruta en base de datos y sesiones persistentes en PostgreSQL.
- **Gestión de Alumnos** (`admin/crud/alumnos/`): alta, baja lógica, modificación, búsqueda con paginación, listado de eliminados y consulta de inscripciones.
- **Gestión de Instructores** (`admin/crud/instructores/`): alta, baja lógica, recuperación, modificación, consulta de cursos asignados y contactos.
- **Gestión de Contactos de Emergencia** (`admin/crud/contacto/`): CRUD de contactos asociados tanto a alumnos como a instructores.
- **Gestión de Cursos y Horarios** (`admin/crud/cursos/`, `admin/crud/horarios/`): alta, baja, edición, asignación de turno e instructor (nullable), búsqueda paginada y carga de días/horarios por curso.
- **Inscripciones** (`admin/crud/inscripciones/`): inscripción de alumnos a cursos, edición y baja de inscripciones.
- **Planillas y Exportación** (`admin/crud/planillas/`): vista de ficha de curso (`ver_ficha.php`), exportación a Excel `.xlsx` con **PhpSpreadsheet** (`ficha_de_curso.php`), exportación a CSV (`exportar_csv.php`), planilla imprimible de presentismo (`presentismo.php`) y acta volante de examen (`acta_examen.php`).
- **Panel de Instructor** (`instructor/index.php`): listado y búsqueda de cursos activos con horarios, cantidad de inscriptos y acceso directo a ficha, Excel, presentismo y acta de examen.
- **Gestión de Usuarios** (`admin/crud/usuarios/`): alta, baja lógica, restauración y modificación de usuarios del sistema (exclusivo `SuperAdmin`).
- **Interfaz**: tema claro/oscuro persistente (`tema.js`), menú responsivo (`header.js`) y modales de visualización/edición.

---

## Roles y permisos

| Rol | Código (`usuarios.rol`) | Acceso |
| --- | :---: | --- |
| **SuperAdmin** | `0` | Acceso total: Alumnos, Instructores, Cursos, Horarios, Inscripciones, Planillas y **Usuarios** |
| **Administrador** | `1` | Alumnos, Instructores, Cursos, Horarios, Inscripciones y Planillas |
| **Instructor** | `2` | Panel de instructor (`instructor/index.php`): consulta de cursos, horarios, fichas, asistencia y actas |

---

## Stack y arquitectura (Vercel + Neon)

- **Backend**: PHP 8.3 sobre Vercel Serverless (`vercel-php@0.7.4`, con `pdo_pgsql`, `gd` y `zip` incluidos).
- **Front-Controller único**: [`api/index.php`](api/index.php) + [`vercel.json`](vercel.json) enrutan todas las vistas PHP mediante una sola Serverless Function (compatible con el plan Hobby de Vercel), mientras los archivos estáticos (`.css`, `.js`, `.svg`, `.png`) se sirven directo desde el CDN de Vercel.
- **Base de datos**: **Neon Serverless PostgreSQL** (esquema completo en [`database_neon.sql`](database_neon.sql)).
- **Sesiones y Rate Limiting serverless**:
  - Tabla `php_sessions` manejada por `PostgresSessionHandler` ([`config/session.php`](config/session.php)) para persistir sesiones entre invocaciones serverless.
  - Tabla `login_attempts` manejada por [`config/rate_limit.php`](config/rate_limit.php) para evitar escritura en disco.
- **Logging**: en Vercel los eventos se envían a `error_log()` (visibles en *Vercel Runtime Logs*); en local se escriben en `logs/`.
- **Dependencias PHP**: `phpoffice/phpspreadsheet` (`^5.3`) instalada automáticamente por Vercel durante el build.

---

## Estructura del proyecto

```text
cfl_402/
├── api/
│   └── index.php              # Front-controller único para Vercel Serverless
├── admin/
│   ├── index.php              # Panel principal de administración
│   └── crud/
│       ├── alumnos/           # CRUD de alumnos
│       ├── contacto/          # Contactos de emergencia (alumnos e instructores)
│       ├── cursos/            # CRUD de cursos
│       ├── horarios/          # Horarios por curso
│       ├── inscripciones/     # Inscripciones alumno-curso
│       ├── instructores/      # CRUD de instructores
│       ├── planillas/         # Fichas de curso, exportación Excel/CSV
│       ├── usuarios/          # Gestión de usuarios (SuperAdmin)
│       └── get_csrf_token.php # Endpoint de token CSRF
├── assets/
│   ├── css/                   # Estilos globales, login, header y panel
│   ├── images/                # Imágenes (og-preview.png)
│   ├── js/                    # Tema claro/oscuro y menú
│   └── svg/                   # Iconografía del sistema
├── auth/                      # login.php, logout.php, check.php
├── config/                    # conexion.php, session.php, path.php, csrf.php,
│                              # logger.php, rate_limit.php, security_headers.php,
│                              # env.example.php
├── include/
│   └── header.php             # Encabezado y navegación compartida
├── instructor/
│   └── index.php              # Panel de instructores (pendiente de implementar)
├── composer.json              # Dependencias Composer (PhpSpreadsheet)
├── composer.lock              # Lockfile de dependencias
├── database_neon.sql          # Esquema PostgreSQL + datos iniciales para Neon
├── index.php                  # Pantalla de login
├── vercel.json                # Configuración de runtime PHP y enrutamiento
└── .vercelignore              # Archivos excluidos del deploy en Vercel
```

---

## Despliegue en Vercel + Neon

1. **Conectar repositorio**: importar el repositorio en [Vercel](https://vercel.com) (**Add New → Project**).
2. **Vincular Neon**: desde la pestaña **Storage** del proyecto en Vercel, agregar **Neon (Serverless Postgres)**. Esto inyecta automáticamente `DATABASE_URL` y `POSTGRES_URL`.
3. **Cargar la base de datos**: abrir el **SQL Editor** de Neon, pegar el contenido de [`database_neon.sql`](database_neon.sql) y ejecutarlo con el botón **Run** *(no Explain)*.
4. **Desplegar**: hacer push a GitHub o **Redeploy** en Vercel.
5. **Credenciales iniciales**: cambiar de inmediato las contraseñas de `superAdmin`, `admin` e `instructor` tras el primer ingreso.

---

## Desarrollo local

1. Copiar `config/env.example.php` como `config/env.php` (ignorado por Git) y pegar la `DATABASE_URL` de Neon.
2. Habilitar la extensión `pdo_pgsql` en `php.ini` (`extension=pdo_pgsql`).
3. Ejecutar `composer install` si se desea probar la exportación de planillas Excel localmente.

---

## Seguridad implementada

- Consultas preparadas con **PDO** (`PDO::ATTR_EMULATE_PREPARES => false`).
- Contraseñas hasheadas con `password_hash()` / `password_verify()`.
- Protección **CSRF** en formularios y acciones `POST` ([`config/csrf.php`](config/csrf.php)).
- **Rate limiting** de login persistido en Neon (5 intentos cada 5 minutos por IP).
- Headers HTTP de seguridad (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `CSP`) en [`config/security_headers.php`](config/security_headers.php).
- Cookies de sesión con `HttpOnly`, `SameSite=Lax` y `Secure` en HTTPS.
- Bloqueo en Vercel y en `api/index.php` para impedir acceso web a `config/`, `include/`, `logs/`, `vendor/` y archivos `.sql`/`.json`/`.env`.

---

## Pendientes para finalizar el proyecto (Roadmap)

Relevamiento completo del estado actual del código con todo lo que falta implementar, corregir o endurecer antes del cierre definitivo del proyecto:

### 1. Seguridad y acceso (Prioridad alta)
- [x] **Agregar `requireLogin()` y validación de rol** en endpoints auxiliares (`alumnos/cargar_datos.php`, `alumnos/procesar_modificacion.php`, `cursos/cargar_curso.php`, `inscripciones/buscar_inscripciones.php`, `usuarios/cargar_datos.php`).
- [ ] **Cambiar credenciales de prueba**: reemplazar las contraseñas iniciales de `superAdmin`, `admin` e `instructor` en Neon y eliminar datos ficticios de alumnos/instructores/cursos antes de cargar datos reales.
- [x] **Habilitar HSTS en producción**: `Strict-Transport-Security` activo bajo HTTPS / Vercel en [`config/security_headers.php`](config/security_headers.php).
- [x] **Ocultar enlace "Usuarios" en el menú** ([`include/header.php`](include/header.php)) para usuarios que no sean `SuperAdmin` y adaptar la barra para el rol `Instructor`.

### 2. Funcionalidades incompletas (Prioridad alta)
- [x] **Desarrollar el Panel de Instructor** ([`instructor/index.php`](instructor/index.php)) con búsqueda de cursos, horarios, conteo de inscriptos y accesos a ficha, Excel, presentismo y acta de examen.
- [x] **Implementar los reportes faltantes en Planillas**: creados `admin/crud/planillas/presentismo.php` y `admin/crud/planillas/acta_examen.php` (imprimibles / exportables a PDF).
- [x] **Agregar tarjeta de acceso a Planillas** en el panel principal ([`admin/index.php`](admin/index.php)).

### 3. Enlaces rotos e íconos faltantes (Prioridad media)
- [x] **Corregir enlace roto en cursos del instructor**: [`admin/crud/instructores/listar_cursos_instructor.php`](admin/crud/instructores/listar_cursos_instructor.php) actualizado a `../planillas/index.php`.
- [x] **Limpiar enlaces heredados en vistas secundarias de Alumnos** (`admin/crud/alumnos/eliminados.php` y `admin/crud/alumnos/ver_inscripciones.php`).
- [x] **Agregar los 7 íconos SVG faltantes en `assets/svg/`** (`arrow-left.svg`, `arrow-right.svg`, `first_page.svg`, `last_page.svg`, `file-excel.svg`, `calendar-check.svg`, `file-certificate.svg`).

### 4. Mejoras recomendadas para cierre / producción (Prioridad baja)
- [ ] **Separar esquema limpio y datos de ejemplo**: dividir [`database_neon.sql`](database_neon.sql) en `schema.sql` (solo estructura) y `seed.sql` (datos de prueba).
- [ ] **Agregar `favicon.ico` / `favicon.png`** institucional en la raíz o `<link rel="icon">` para evitar solicitudes sin ícono.
- [ ] **Política de backups en Neon**: verificar retención y copias de seguridad periódicas al tratarse de datos personales de alumnos e instructores.
- [ ] **Limpieza periódica de sesiones viejas**: asegurar recolección de registros expirados en `php_sessions` y `login_attempts`.
- [ ] **Pruebas funcionales**: sumar una lista de pruebas o tests automatizados para los flujos críticos (login, CRUDs, inscripciones y exportación Excel).
