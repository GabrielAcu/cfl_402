<?php
/**
 * ============================================================
 * VERCEL FRONT-CONTROLLER (Single Serverless Function)
 * ============================================================
 * Enruta todas las peticiones PHP de CFL 402 a través de una
 * sola función Serverless en Vercel (evita superar el límite
 * de funciones del plan Hobby y protege archivos internos).
 */

$projectRoot = realpath(__DIR__ . '/..');
if ($projectRoot === false) {
    http_response_code(500);
    exit('Error interno de configuración.');
}

// Obtener la ruta solicitada sin query string
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);
$path = '/' . ltrim($path, '/');

// Normalizar múltiples barras
$path = preg_replace('#/+#', '/', $path);

// Bloqueo defensivo de directorios sensibles
$blockedPrefixes = ['/config/', '/include/', '/logs/', '/vendor/', '/api/', '/.git/'];
foreach ($blockedPrefixes as $prefix) {
    if (stripos($path, $prefix) === 0 || rtrim($path, '/') === rtrim($prefix, '/')) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
}

// Resolver archivo destino
$candidate = $projectRoot . $path;

// Si es un directorio, redirigir con barra final (como Apache DirectorySlash) y servir index.php
if (is_dir($candidate)) {
    if (substr($path, -1) !== '/') {
        $query = $_SERVER['QUERY_STRING'] ?? '';
        $redirect = $path . '/' . ($query !== '' ? '?' . $query : '');
        header('Location: ' . $redirect, true, 301);
        exit;
    }
    $candidate = rtrim($candidate, '/\\') . DIRECTORY_SEPARATOR . 'index.php';
    $path = rtrim($path, '/') . '/index.php';
}

$targetFile = realpath($candidate);

// Verificar que existe, está dentro del proyecto y es un archivo .php
if (
    $targetFile === false
    || !is_file($targetFile)
    || strpos($targetFile, $projectRoot . DIRECTORY_SEPARATOR) !== 0
    || strtolower(pathinfo($targetFile, PATHINFO_EXTENSION)) !== 'php'
) {
    http_response_code(404);
    exit('Página no encontrada.');
}

// Ajustar variables de entorno CGI/PHP y directorio de trabajo para rutas relativas
$_SERVER['SCRIPT_NAME'] = $path;
$_SERVER['PHP_SELF'] = $path;
$_SERVER['SCRIPT_FILENAME'] = $targetFile;

chdir(dirname($targetFile));

// Ejecutar el archivo destino
require $targetFile;
