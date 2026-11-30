<?php
/**
 * Plantilla de configuración local para desarrollo con Neon PostgreSQL.
 *
 * 1. Copie este archivo como `config/env.php` (ignorado por Git).
 * 2. Pegue su cadena de conexión de Neon en DATABASE_URL.
 *
 * En Vercel NO necesita este archivo: la integración Neon + Vercel
 * inyecta DATABASE_URL automáticamente en las variables de entorno.
 */

putenv('DATABASE_URL=postgresql://USUARIO:PASSWORD@ep-xxxxx.us-east-2.aws.neon.tech/neondb?sslmode=require');

// Opcional: forzar sesiones en PostgreSQL también en local
// putenv('SESSION_DRIVER=database');
