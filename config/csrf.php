<?php
/**
 * ============================================
 * PROTECCIÓN CSRF (Cross-Site Request Forgery)
 * ============================================
 */

require_once __DIR__ . '/session.php';

function generateCSRFToken() {
    startAppSession();

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function getCSRFTokenField() {
    $token = generateCSRFToken();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

function validateCSRFToken($token = null) {
    startAppSession();

    if ($token === null) {
        $token = $_POST['csrf_token'] ?? null;
    }

    if (!isset($_SESSION['csrf_token'])) {
        return false;
    }

    if ($token === null || !is_string($token)) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $token);
}

function requireCSRFToken() {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!validateCSRFToken()) {
            http_response_code(403);
            die('Error: Token CSRF inválido. Por favor, recargue la página e intente nuevamente.');
        }
    }
}

function regenerateCSRFToken() {
    startAppSession();

    unset($_SESSION['csrf_token']);
    return generateCSRFToken();
}
