<?php
/**
 * ============================================
 * MANEJADOR DE SESIONES EN POSTGRESQL (NEON)
 * ============================================
 * En Vercel Serverless el sistema de archivos es efímero,
 * por lo que las sesiones PHP deben persistirse en Neon
 * (tabla `php_sessions`) para sobrevivir entre requests.
 */

require_once __DIR__ . '/conexion.php';

class PostgresSessionHandler implements SessionHandlerInterface {
    private PDO $pdo;
    private ?string $lastId = null;
    private ?string $lastData = null;
    private int $lastUpdatedAt = 0;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    public function open(string $path, string $name): bool {
        return true;
    }

    public function close(): bool {
        return true;
    }

    public function read(string $id): string|false {
        try {
            $stmt = $this->pdo->prepare('SELECT data, updated_at FROM php_sessions WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $this->lastId = $id;
                $this->lastData = (string) $row['data'];
                $this->lastUpdatedAt = (int) $row['updated_at'];
                return $this->lastData;
            }
            $this->lastId = null;
            $this->lastData = null;
            $this->lastUpdatedAt = 0;
            return '';
        } catch (Throwable $e) {
            error_log('[SESSION_READ_ERROR] ' . $e->getMessage());
            return '';
        }
    }

    public function write(string $id, string $data): bool {
        // Evitar round-trip a Neon si la sesión no cambió y fue refrescada hace menos de 10 minutos
        if (
            $this->lastId === $id
            && $this->lastData === $data
            && (time() - $this->lastUpdatedAt) < 600
        ) {
            return true;
        }

        try {
            $now = time();
            $sql = 'INSERT INTO php_sessions (id, data, updated_at)
                    VALUES (:id, :data, :updated_at)
                    ON CONFLICT (id)
                    DO UPDATE SET data = EXCLUDED.data, updated_at = EXCLUDED.updated_at';
            $stmt = $this->pdo->prepare($sql);
            $ok = $stmt->execute([
                ':id' => $id,
                ':data' => $data,
                ':updated_at' => $now,
            ]);
            if ($ok) {
                $this->lastId = $id;
                $this->lastData = $data;
                $this->lastUpdatedAt = $now;
            }
            return $ok;
        } catch (Throwable $e) {
            error_log('[SESSION_WRITE_ERROR] ' . $e->getMessage());
            return false;
        }
    }

    public function destroy(string $id): bool {
        try {
            $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE id = :id');
            return $stmt->execute([':id' => $id]);
        } catch (Throwable $e) {
            error_log('[SESSION_DESTROY_ERROR] ' . $e->getMessage());
            return false;
        }
    }

    public function gc(int $max_lifetime): int|false {
        try {
            $cutoff = time() - $max_lifetime;
            $stmt = $this->pdo->prepare('DELETE FROM php_sessions WHERE updated_at < :cutoff');
            $stmt->execute([':cutoff' => $cutoff]);
            return $stmt->rowCount();
        } catch (Throwable $e) {
            error_log('[SESSION_GC_ERROR] ' . $e->getMessage());
            return false;
        }
    }
}

function startAppSession(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (bool) getEnvVar('VERCEL');

    if (!headers_sent()) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // Usar Neon para sesiones en Vercel o cuando SESSION_DRIVER=database
    $useDbSessions = (bool) getEnvVar('VERCEL')
        || strtolower((string) getEnvVar('SESSION_DRIVER', '')) === 'database';

    if ($useDbSessions) {
        try {
            $pdo = conectar();
            $handler = new PostgresSessionHandler($pdo);
            session_set_save_handler($handler, true);
        } catch (Throwable $e) {
            error_log('[SESSION_INIT_FALLBACK] ' . $e->getMessage());
        }
    }

    session_start();
}
