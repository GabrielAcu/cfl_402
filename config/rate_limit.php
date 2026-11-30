<?php
/**
 * ============================================
 * SISTEMA DE RATE LIMITING (POSTGRESQL / NEON)
 * ============================================
 * Almacena intentos de login en la tabla `login_attempts`
 * de Neon para funcionar correctamente en Vercel Serverless.
 * Incluye fallback a sys_get_temp_dir() si la BD no responde.
 */

require_once __DIR__ . '/conexion.php';

function getClientIp(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
    }
    return $ip;
}

function checkRateLimit($maxAttempts = 5, $timeWindow = 300) {
    $ipHash = hash('sha256', getClientIp());
    $currentTime = time();
    $cutoff = $currentTime - $timeWindow;

    try {
        $pdo = conectar();

        // Limpiar intentos antiguos para esta IP
        $del = $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = :ip_hash AND attempted_at < :cutoff');
        $del->execute([':ip_hash' => $ipHash, ':cutoff' => $cutoff]);

        // Contar intentos recientes y obtener el más antiguo de la ventana
        $stmt = $pdo->prepare('SELECT COUNT(*) AS total, MIN(attempted_at) AS oldest FROM login_attempts WHERE ip_hash = :ip_hash');
        $stmt->execute([':ip_hash' => $ipHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $attemptCount = (int) ($row['total'] ?? 0);

        if ($attemptCount >= $maxAttempts) {
            $oldest = (int) ($row['oldest'] ?? $currentTime);
            $remainingTime = max(0, $timeWindow - ($currentTime - $oldest));
            return [
                'allowed' => false,
                'remaining_time' => $remainingTime,
                'message' => 'Demasiados intentos. Por favor, espere ' . max(1, (int) ceil($remainingTime / 60)) . ' minutos.'
            ];
        }

        // Registrar nuevo intento
        $ins = $pdo->prepare('INSERT INTO login_attempts (ip_hash, attempted_at) VALUES (:ip_hash, :attempted_at)');
        $ins->execute([':ip_hash' => $ipHash, ':attempted_at' => $currentTime]);

        return [
            'allowed' => true,
            'attempts' => $attemptCount + 1,
            'remaining' => $maxAttempts - ($attemptCount + 1)
        ];
    } catch (Throwable $e) {
        error_log('[RATE_LIMIT_DB_FALLBACK] ' . $e->getMessage());
        return checkRateLimitFileFallback($ipHash, $maxAttempts, $timeWindow, $currentTime);
    }
}

function checkRateLimitFileFallback(string $ipHash, int $maxAttempts, int $timeWindow, int $currentTime): array {
    $logFile = rtrim(sys_get_temp_dir(), '/\\') . '/cfl402_rl_' . $ipHash . '.json';
    $attempts = [];
    if (file_exists($logFile)) {
        $attempts = json_decode((string) @file_get_contents($logFile), true) ?: [];
    }
    $attempts = array_values(array_filter($attempts, fn($ts) => ($currentTime - $ts) < $timeWindow));

    if (count($attempts) >= $maxAttempts) {
        $remainingTime = max(0, $timeWindow - ($currentTime - min($attempts)));
        return [
            'allowed' => false,
            'remaining_time' => $remainingTime,
            'message' => 'Demasiados intentos. Por favor, espere ' . max(1, (int) ceil($remainingTime / 60)) . ' minutos.'
        ];
    }

    $attempts[] = $currentTime;
    @file_put_contents($logFile, json_encode($attempts), LOCK_EX);

    return [
        'allowed' => true,
        'attempts' => count($attempts),
        'remaining' => $maxAttempts - count($attempts)
    ];
}

function clearRateLimit($ip = null) {
    $ipHash = hash('sha256', $ip ?? getClientIp());

    try {
        $pdo = conectar();
        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = :ip_hash');
        $stmt->execute([':ip_hash' => $ipHash]);
    } catch (Throwable $e) {
        error_log('[RATE_LIMIT_CLEAR_ERROR] ' . $e->getMessage());
    }

    $logFile = rtrim(sys_get_temp_dir(), '/\\') . '/cfl402_rl_' . $ipHash . '.json';
    if (file_exists($logFile)) {
        @unlink($logFile);
    }
}
