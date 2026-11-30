<?php
/**
 * ============================================
 * HEADERS DE SEGURIDAD HTTP
 * ============================================
 * 
 * Este archivo establece headers de seguridad
 * para proteger contra varios tipos de ataques.
 * 
 * Incluir este archivo al inicio de cada página PHP
 * (antes de cualquier output)
 * 
 * ============================================
 */

if (!headers_sent()) {
    // Prevenir que el navegador detecte el tipo MIME incorrectamente
    header('X-Content-Type-Options: nosniff');

    // Prevenir clickjacking (no permitir que la página se cargue en iframes)
    header('X-Frame-Options: DENY');

    // Habilitar protección XSS del navegador
    header('X-XSS-Protection: 1; mode=block');

    // Política de referrer (controlar qué información se envía en el header Referer)
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // Política de permisos (limitar acceso a APIs del navegador)
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

    // Content Security Policy básica
    $csp = "default-src 'self'; " .
           "script-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
           "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
           "font-src 'self' https://fonts.gstatic.com; " .
           "img-src 'self' data:; " .
           "connect-src 'self';";
    header("Content-Security-Policy: $csp");

    // HSTS solo bajo HTTPS / Vercel
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
        || (bool) getenv('VERCEL');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

