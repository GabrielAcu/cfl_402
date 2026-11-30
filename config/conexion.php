<?php
/**
 * Conexión PDO a PostgreSQL (Neon / Vercel) con soporte de caché por request.
 *
 * Variables de entorno soportadas (en orden de prioridad):
 * - DATABASE_URL (estándar Neon + integración Neon en Vercel)
 * - POSTGRES_URL (integración Postgres/Neon en Vercel)
 * - POSTGRES_URL_NON_POOLING
 * - Variables individuales: PGHOST/DB_HOST, PGPORT/DB_PORT, PGDATABASE/DB_NAME, PGUSER/DB_USER, PGPASSWORD/DB_PASS
 */

$envFile = __DIR__ . '/env.php';
if (file_exists($envFile)) {
    require_once $envFile;
}

function getEnvVar(string $key, $default = null) {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return $_SERVER[$key];
    }
    return $default;
}

function conectar(): PDO {
    static $conexion = null;

    if ($conexion instanceof PDO) {
        return $conexion;
    }

    $driver = strtolower((string) getEnvVar('DB_DRIVER', 'pgsql'));
    $url = getEnvVar('DATABASE_URL')
        ?: getEnvVar('POSTGRES_URL')
        ?: getEnvVar('POSTGRES_URL_NON_POOLING')
        ?: getEnvVar('NEON_DATABASE_URL');

    $host = null;
    $port = null;
    $dbname = null;
    $user = null;
    $pass = null;
    $queryParams = [];

    if ($url) {
        $parsed = parse_url($url);
        if (isset($parsed['scheme'])) {
            $scheme = strtolower($parsed['scheme']);
            if ($scheme === 'postgres' || $scheme === 'postgresql') {
                $driver = 'pgsql';
            } elseif ($scheme === 'mysql') {
                $driver = 'mysql';
            }
        }
        $host = $parsed['host'] ?? null;
        $port = $parsed['port'] ?? null;
        $dbname = isset($parsed['path']) ? ltrim($parsed['path'], '/') : null;
        $user = isset($parsed['user']) ? rawurldecode($parsed['user']) : null;
        $pass = isset($parsed['pass']) ? rawurldecode($parsed['pass']) : null;
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
        }
    } else {
        $host = getEnvVar('PGHOST') ?: getEnvVar('DB_HOST');
        $port = getEnvVar('PGPORT') ?: getEnvVar('DB_PORT');
        $dbname = getEnvVar('PGDATABASE') ?: getEnvVar('DB_NAME');
        $user = getEnvVar('PGUSER') ?: getEnvVar('DB_USER');
        $pass = getEnvVar('PGPASSWORD') ?: getEnvVar('DB_PASS');
    }

    try {
        if ($driver === 'pgsql') {
            $port = $port ?: 5432;
            $dsnParts = [
                "host=$host",
                "port=$port",
                "dbname=$dbname",
            ];

            // Neon requiere SSL; forzar sslmode=require en hosts remotos si no fue especificado
            $isLocal = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            $sslmode = $queryParams['sslmode'] ?? getEnvVar('PGSSLMODE') ?: ($isLocal ? 'prefer' : 'require');
            if ($sslmode) {
                $dsnParts[] = "sslmode=$sslmode";
            }

            if (!empty($queryParams['options'])) {
                $dsnParts[] = "options=" . $queryParams['options'];
            }

            $dsn = 'pgsql:' . implode(';', $dsnParts);
        } else {
            $hostWithPort = $port ? "$host:$port" : $host;
            $dsn = "mysql:host=$hostWithPort;dbname=$dbname;charset=utf8mb4";
        }

        $opciones = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $conexion = new PDO($dsn, $user, $pass, $opciones);

        if ($driver === 'pgsql') {
            $conexion->exec("SET NAMES 'UTF8'");
        }

        return $conexion;
    } catch (PDOException $e) {
        error_log('[DB_ERROR] ' . $e->getMessage());
        http_response_code(500);
        die("Error de conexión a la Base de Datos. Por favor contacte al administrador.");
    }
}
