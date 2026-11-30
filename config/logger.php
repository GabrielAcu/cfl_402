<?php
/**
 * ============================================
 * SISTEMA DE LOGGING (COMPATIBLE CON VERCEL)
 * ============================================
 * En Vercel el filesystem es de solo lectura, por lo que
 * los logs se envían a error_log() (Runtime Logs de Vercel).
 * En desarrollo local se escriben en /logs si es escribible.
 */

function logEvent($message, $level = 'INFO', $context = []) {
    // Obtener IP del cliente
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ips[0]);
    }

    // Obtener usuario si está en sesión
    $user = 'anonymous';
    if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user'])) {
        $user = $_SESSION['user']['name'] ?? 'unknown';
    }

    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE) : '';
    $logEntry = "[$timestamp] [$level] [$ip] [$user] $message$contextStr";

    // En Vercel (serverless), enviar siempre a error_log (capturado por Vercel Logs)
    if (getenv('VERCEL')) {
        error_log($logEntry);
        return;
    }

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    if (is_dir($logDir) && is_writable($logDir)) {
        $logFile = $logDir . '/app_' . date('Y-m-d') . '.log';
        @file_put_contents($logFile, $logEntry . PHP_EOL, FILE_APPEND | LOCK_EX);
    } else {
        error_log($logEntry);
    }
}

function logError($message, $exception = null, $context = []) {
    $context['exception'] = $exception ? $exception->getMessage() : null;
    logEvent($message, 'ERROR', $context);
}

function logWarning($message, $context = []) {
    logEvent($message, 'WARNING', $context);
}

function logInfo($message, $context = []) {
    logEvent($message, 'INFO', $context);
}

function logLoginAttempt($username, $success, $reason = null) {
    $context = [
        'username' => $username,
        'success' => $success,
        'reason' => $reason
    ];
    $level = $success ? 'INFO' : 'WARNING';
    $message = $success ? 'Login exitoso' : 'Intento de login fallido';
    logEvent($message, $level, $context);
}

function logUserAction($action, $details = []) {
    $context = array_merge(['action' => $action], $details);
    logEvent("Acción de usuario: $action", 'INFO', $context);
}
