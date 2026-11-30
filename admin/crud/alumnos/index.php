<?php
// ==========================
//   CONFIGURACIÓN INICIAL
// ==========================
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';
require_once BASE_PATH . '/config/csrf.php';
// Header moved to body
require_once 'layouts.php';

// Autenticación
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
    <title>Alumnos - CFL 402</title>
    
    <!-- CSS Global -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=3.2">
    <!-- CSS Específicos -->
    <link rel="stylesheet" href="modal.css?v=3.2">
    <link rel="stylesheet" href="alumnos2.css?v=3.2">
</head>
<body class="main_alumnos_body">
    <?php require_once BASE_PATH . '/include/header.php'; ?>
    <h1>Alumnos</h1>

    <?php
    $flashOk = $_SESSION['flash_ok'] ?? null;
    $flashErr = $_SESSION['flash_error'] ?? null;
    $flashInsId = $_SESSION['flash_inscripcion_id'] ?? null;
    unset($_SESSION['flash_ok'], $_SESSION['flash_error'], $_SESSION['flash_inscripcion_id']);
    ?>
    <?php if ($flashOk): ?>
        <div class="flash-banner flash-ok">
            <span>✓ <?= htmlspecialchars($flashOk) ?></span>
            <?php if ($flashInsId): ?>
                <a href="../inscripciones/comprobante.php?id=<?= (int)$flashInsId ?>" target="_blank" class="btn-primary" style="padding:7px 14px; font-size:0.86rem;">
                    🖨️ Imprimir Planilla de Inscripción
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($flashErr): ?>
        <div class="flash-banner flash-error">
            <span>⚠️ <?= htmlspecialchars($flashErr) ?></span>
        </div>
    <?php endif; ?>

<?php
$input = trim($_REQUEST["search"] ?? "");
?>
    <div class="search_container">
        <div class="search_block">
            <div class="search_row">
                            <!-- Buscador -->
                <form class="search_form" action="index.php" method="get">
                    <input class="search_bar" type="search" name="search" value="<?= htmlspecialchars($input) ?>" placeholder="Buscar por nombre, apellido, DNI o teléfono..." autocomplete="off">
                    <button class="boton_enviar" type="submit">Buscar</button>
                </form>

                    <!-- Registrar nuevo alumno -->
                <button id="btnAbrirModal" class="btn-primary">
                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="Nuevo">
                    Nuevo Alumno
                </button>

                <form action="eliminados.php" method="post" class="enlinea">
                    <button type="submit" class="btn-secondary">Eliminados 🗑️</button>
                </form>
            </div>
        </div>
    </div>


    <h2>Listado de Alumnos</h2>
    <div id="live-results" style="width:100%; display:flex; flex-direction:column; align-items:center;">
<?php

// ==========================
//   PAGINACIÓN
// ==========================
$registros_por_pagina = 10;
$pagina_actual = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
$pagina_actual = max(1, $pagina_actual);
$offset = ($pagina_actual - 1) * $registros_por_pagina;


// ==========================
//   TOTAL REGISTROS
// ==========================
$stmt_total = $conn->prepare("
    SELECT COUNT(*) FROM alumnos
    WHERE activo = 1 AND (alumnos.nombre ILIKE :nombre
        OR alumnos.apellido ILIKE :apellido
        OR CAST(alumnos.dni AS TEXT) ILIKE :dni
        OR alumnos.telefono ILIKE :telefono)
");

$stmt_total->execute([
    ":nombre" => "%$input%",
    ":apellido" => "%$input%",
    ":dni" => "%$input%",
    ":telefono" => "%$input%"
]);

$total_registros = $stmt_total->fetchColumn();
$total_paginas = ceil($total_registros / $registros_por_pagina);


// ==========================
//   CONSULTA PRINCIPAL
// ==========================
$sql = "
    SELECT alumnos.*, alumnos.nombre, alumnos.apellido, alumnos.dni, alumnos.telefono
    FROM alumnos
    WHERE activo = 1
        AND (alumnos.nombre ILIKE :nombre
            OR alumnos.apellido ILIKE :apellido
            OR CAST(alumnos.dni AS TEXT) ILIKE :dni
            OR alumnos.telefono ILIKE :telefono)
    ORDER BY id_alumno ASC
    LIMIT :registros_por_pagina OFFSET :offset
";

$consulta = $conn->prepare($sql);
$consulta->bindValue(':nombre', "%$input%", PDO::PARAM_STR);
$consulta->bindValue(':apellido', "%$input%", PDO::PARAM_STR);
$consulta->bindValue(':dni', "%$input%", PDO::PARAM_STR);
$consulta->bindValue(':telefono', "%$input%", PDO::PARAM_STR);
$consulta->bindValue(':registros_por_pagina', (int)$registros_por_pagina, PDO::PARAM_INT);
$consulta->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$consulta->execute();

// ==========================
//   MOSTRAR TABLA
// ==========================
if ($consulta->rowCount() > 0) {

    echo "
    <main class='main_alumnos'>
    <table class='info_table'>
        <thead>
            <tr class='table_header'>
                <th>Ver</th>
                <th>Alumno</th>
                <th>Teléfono</th>
                <th>Dirección</th>
                <th>Datos Extra</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
    ";

    while ($registro = $consulta->fetch()) : ?>
    <tr>
        <td> 
            <button class="btnVerCurso" data-id="<?= $registro['id_alumno'] ?>">
                <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/eye.svg" title="Ver Detalles">
            </button>
        </td>
        <td class="text-left"><strong><?= $registro['apellido'] ?></strong>, <?= $registro['nombre'] ?></td>
        <td><?= $registro['telefono'] ?></td>
        <td><?= $registro['direccion'] ?></td>

        <td class="td_actions">
            <div class="acciones_wrapper">

                <form action="../contacto/listar_contactos.php" method="POST" class="enlinea">
                    <input type="hidden" name="id_entidad" value="<?= $registro['id_alumno'] ?>">
                    <input type="hidden" name="tipo" value="alumno">
                    <button type="submit" class="submit-button">
                        <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/contact-card.svg" title="Gestionar Contactos">
                    </button>
                </form>

                <form action="<?= BASE_URL ?>/admin/crud/cursos/index.php" method="POST" class="enlinea">
                    <input type="hidden" name="id_alumno" value="<?= $registro['id_alumno'] ?>">
                    <button type="submit" class="submit-button">
                        <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/graduation-cap.svg" title="Historial Académico">
                    </button>
                </form>
            </div>
        </td>

        <td class="td_actions2">
            <div class="acciones_wrapper">
                <button class="btnModificarAlumno" data-id="<?= $registro['id_alumno'] ?>">
                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/edit-pencil.svg" title="Modificar Datos">
                </button>

                <form action="../alumnos/bajar.php" method="POST" class="enlinea confirm-delete">
                    <?= getCSRFTokenField() ?>
                    <input type="hidden" name="id_alumno" value="<?= $registro['id_alumno'] ?>">
                    <button type="submit" class="submit-button">
                        <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/trash-can.svg" title="Dar de Baja">
                    </button>
                </form>

                <form action="../inscripciones/index.php" method="POST" class="enlinea">
                    <input type="hidden" name="tipo" value="alumno">
                    <input type="hidden" name="id_alumno" value="<?= $registro['id_alumno'] ?>">
                    <input type="hidden" name="volver" value="alumnos">
                    <button type="submit" class="submit-button">
                        <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/user-plus.svg" title="Inscribir en Curso">
                    </button>
                </form>
            </div>
        </td>
    </tr>
    
    
<?php endwhile; 
echo"
        </tbody>
    </table>
    </main>";
}
    // ==========================
    //   PAGINACIÓN
    // ==========================
    function render_pagination($total_paginas, $pagina_actual) {
        if ($total_paginas <= 1) {
            return; // No mostrar nada si no hay más páginas
        }
    
        echo "<div class='pagination'>";
    
        // 👉 Primera página
        echo "<a href='?pagina=1' class='" . ($pagina_actual == 1 ? "active" : "") . "'>
                <img class='svg_lite' src='" . BASE_URL . "/assets/svg/left_arrow.svg' alt='Primera'>
              </a>";
    
        // 👉 Página anterior
        if ($pagina_actual > 1) {
            echo "<a href='?pagina=" . ($pagina_actual - 1) . "'>
                    <img class='svg_lite' src='" . BASE_URL . "/assets/svg/left_one_arrow.svg' alt='Anterior'>
                  </a>";
        }
    
        // 👉 Rango de páginas centrado
        $rango = 2;
        for ($i = max(1, $pagina_actual - $rango); $i <= min($total_paginas, $pagina_actual + $rango); $i++) {
            echo "<a href='?pagina=$i' class='" . (($i == $pagina_actual) ? 'active' : '') . "'>$i</a>";
        }
    
        // 👉 Página siguiente
        if ($pagina_actual < $total_paginas) {
            echo "<a href='?pagina=" . ($pagina_actual + 1) . "'>
                    <img class='svg_lite' src='" . BASE_URL . "/assets/svg/right_one_arrow.svg' alt='Siguiente'>
                  </a>";
        }
    
        // 👉 Última página
        echo "<a href='?pagina=$total_paginas' class='" . (($pagina_actual == $total_paginas) ? 'active' : '') . "'>
                <img class='svg_lite' src='" . BASE_URL . "/assets/svg/right_arrow.svg' alt='Última'>
              </a>";
    
        echo "</div>";
    }
    render_pagination($total_paginas, $pagina_actual);    
    echo '</div>';

    $isAjaxSearch = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest');
    if (!$isAjaxSearch) {
        include 'modal.php'; //incluye el modal para crear un nuevo alumno
        include 'modal_modificar.php';
        include 'modalDetalles.php';
    }
       
?>

<script src="delete.js"></script>

<script src="modal_nuevo.js"></script>
<script src="modal_detalles.js"> </script>
<script src="modal_ver.js"></script>
<script src="modal_editar.js"></script>
<script src="<?= BASE_URL ?>/assets/js/live_search.js?v=1.0" defer></script>

    
    </body>
</html>