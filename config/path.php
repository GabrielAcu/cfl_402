<?php
// Ruta absoluta del proyecto
if (!defined('BASE_PATH')) {
    define('BASE_PATH', realpath(__DIR__ . '/..'));
}

if (!defined('BASE_URL')) {
    // Permitir sobrescribir por variable de entorno (opcional)
    $appUrl = getenv('APP_URL') ?: ($_ENV['APP_URL'] ?? '');

    if (!empty($appUrl)) {
        define('BASE_URL', rtrim($appUrl, '/'));
    } else {
        // Detectar protocolo detrás de proxy (Vercel / Railway / HTTPS directo)
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (bool) getenv('VERCEL');
        $protocol = $isHttps ? 'https' : 'http';

        // Priorizar X-Forwarded-Host para proxies (Vercel / Railway)
        $host = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
        $hostOnly = strtolower(explode(':', $host)[0]);

        $isLocalhost = in_array($hostOnly, ['localhost', '127.0.0.1', '::1'], true)
            && !getenv('VERCEL')
            && !getenv('RAILWAY_ENVIRONMENT');

        if ($isLocalhost) {
            // En local (XAMPP), detectar si la app vive bajo /cfl_402
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            if (strpos($scriptName, '/cfl_402/') === 0 || strpos($requestUri, '/cfl_402') === 0) {
                define('BASE_URL', $protocol . '://' . $host . '/cfl_402');
            } else {
                define('BASE_URL', $protocol . '://' . $host);
            }
        } else {
            // En Vercel, Railway o dominio propio servido desde la raíz
            $hostNoPort = explode(':', $host)[0];
            define('BASE_URL', $protocol . '://' . $hostNoPort);
        }
    }
}

// Incluir headers de seguridad globales
require_once __DIR__ . '/security_headers.php';
