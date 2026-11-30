<?php
require_once __DIR__ . '/../config/path.php';
require_once __DIR__ . '/../config/session.php';
startAppSession();

// Verificar si la sesión existe antes de acceder
if (isset($_SESSION['user'])) {
    unset($_SESSION['user']);
}

// Destruir la sesión completamente
session_destroy();

// Iniciar nueva sesión para mensajes
startAppSession();
$_SESSION['mensaje'] = 'Sesión cerrada correctamente';

header('Location: ' . BASE_URL . '/index.php');
exit();
