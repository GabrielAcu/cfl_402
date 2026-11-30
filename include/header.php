<?php
// header.php — Header general del sistema CFL_402
// Se incluye en todos los index de los CRUD y admin

// Asegurar que los headers de seguridad estén establecidos
if (!headers_sent()) {
    require_once __DIR__ . '/../config/security_headers.php';
}
?>
<script>if(localStorage.getItem('theme_v2')==='light'){document.body.classList.add('light-mode');}</script>

<header class="main-header">
  <div class="header-container">

    <!-- Logo -->
    <div class="logo">
      <a href="<?= BASE_URL ?>/<?= (function_exists('isInstructor') && isInstructor()) ? 'instructor' : 'admin' ?>/index.php">CFL 402</a>
    </div>

    <!-- Contenedor derecho -->
    <div class="right-section">
      <!-- Botón menú hamburguesa -->
      <button class="menu-toggle" id="menu-toggle" aria-label="Abrir menú">☰</button>
      
      <!-- Toggle Tema Moderno -->
      <button id="toggleTheme" class="theme-btn" aria-label="Cambiar tema">🌙</button>

      <!-- Menú principal -->
      <nav class="main-nav" id="main-nav">
        <ul>
          <?php if (function_exists('isInstructor') && isInstructor()): ?>
            <li class="crud-link"><a href="<?= BASE_URL ?>/instructor/index.php">Mis Cursos</a></li>
          <?php else: ?>
            <li class="crud-link"><a href="<?= BASE_URL ?>/admin/index.php">Inicio</a></li>
            <li class="crud-link"><a href="<?= BASE_URL ?>/admin/crud/alumnos/index.php">Alumnos</a></li>
            <li class="crud-link"><a href="<?= BASE_URL ?>/admin/crud/instructores/index.php">Instructores</a></li>
            <li class="crud-link"><a href="<?= BASE_URL ?>/admin/crud/cursos/index.php">Cursos</a></li>
            <li class="crud-link"><a href="<?= BASE_URL ?>/admin/crud/planillas/index.php">Planillas</a></li>
            <?php if (function_exists('isSuperAdmin') && isSuperAdmin()): ?>
              <li class="crud-link"><a href="<?= BASE_URL ?>/admin/crud/usuarios/index.php">Usuarios</a></li>
            <?php endif; ?>
          <?php endif; ?>
          <li><a href="<?= BASE_URL ?>/auth/logout.php" class="btn-logout">Cerrar sesión</a></li>
        </ul>
      </nav>
    </div>

  </div>
</header>

<!-- CSS Global y JS -->
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=3.1">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/header.css?v=3.1">

<script src="<?= BASE_URL ?>/assets/js/tema.js?v=3.0" defer></script>
<script src="<?= BASE_URL ?>/assets/js/header.js?v=3.0" defer></script>
