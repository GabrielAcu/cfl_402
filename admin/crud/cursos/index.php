<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
// Dependencias
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';
// Seguridad
requireLogin();
// Si no es admin ni superadmin, afuera del panel
if (!isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}
// Conexión
$conn = conectar();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=3.3">
    <link rel="stylesheet" href="cursos.css?v=3.7">
    <link rel="stylesheet" href="modal.css?v=3.7">
    <title>Cursos - CFL 402</title>
</head>
<body class="main_cursos_body">
    <?php require_once BASE_PATH . '/include/header.php'; ?>
    
    <h1>Cursos</h1>

    <?php
    $flashOk = $_SESSION['flash_ok'] ?? null;
    $flashErr = $_SESSION['flash_error'] ?? null;
    unset($_SESSION['flash_ok'], $_SESSION['flash_error']);
    ?>
    <?php if ($flashOk): ?>
        <div class="flash-banner flash-ok"><span>✓ <?= htmlspecialchars($flashOk) ?></span></div>
    <?php endif; ?>
    <?php if ($flashErr): ?>
        <div class="flash-banner flash-error"><span>⚠️ <?= htmlspecialchars($flashErr) ?></span></div>
    <?php endif; ?>

    <?php $datoActual = trim($_REQUEST['dato'] ?? ''); ?>
    <div class="search_container">
        <div class="search_block">
            <div class="search_row">
                <!-- Buscador -->
                <form class="search_form" action="index.php" method="GET">
                    <input class="search_bar" type="search" name="dato" value="<?= htmlspecialchars($datoActual) ?>" placeholder="Buscar curso, código, turno o instructor..." autocomplete="off">
                    <button class="boton_enviar" type="submit">Buscar</button>
                </form>

                <!-- Registrar nuevo curso -->
                <button id="btnAbrirModal" class="btn-primary">
                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="Nuevo">
                    Nuevo Curso
                </button>
            </div>
        </div>
    </div>

    <!-- sección para mostrar la lista de cursos -->
    <h2>Listado de Cursos</h2> 
    
    <!-- Contenido principal -->
    <div id="live-results" style="width:100%; display:flex; flex-direction:column; align-items:center;">
        <?php
        include 'logica_cursos.php'; // incluye la lógica para obtener los cursos y la paginación
        include 'paginacion.php'; // incluye la función de paginación
        include 'tabla_cursos.php'; // incluye la tabla que muestra los cursos
        ?>
        <div class="pagination">
            <?php echo paginacion($pagina_actual, $total_paginas); ?>
        </div>
    </div>
    
    <?php
    $isAjaxSearch = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest');
    if (!$isAjaxSearch) {
        include 'modal.php';
        include 'modalDetalles.php';
    }
    ?>

    <script src="modalCurso.js"></script>
    <script src="modal_detalles.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/live_search.js?v=1.0" defer></script>
</body>
</html>