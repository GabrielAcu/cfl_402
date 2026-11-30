<?php
// Cargar path.php
require_once dirname(__DIR__, 3) . '/config/path.php';
// Dependencias
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';

// 3. Autenticación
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
    <link rel="stylesheet" href="instructores.css?v=3.3">
    <link rel="stylesheet" href="modal.css?v=3.3">
    <title>Instructores - CFL 402</title>
</head>
<body class="main_instructores_body">
    <?php require_once BASE_PATH . '/include/header.php'; ?>
    
    <h1>Instructores</h1>
    
    <!-- Mensajes de éxito/error -->
    <?php if (isset($_GET['ok'])): ?>
        <div class="mensaje-exito">
            <?php
            $mensajes = [
                '1' => 'Instructor creado correctamente',
                'modificado' => 'Instructor modificado correctamente',
                'eliminado' => 'Instructor eliminado correctamente'
            ];
            echo htmlspecialchars($mensajes[$_GET['ok']] ?? 'Operación realizada correctamente');
            ?>
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
        <div class="mensaje-error">
            <?php
            $errores = [
                'campos_vacios' => 'Por favor complete todos los campos requeridos',
                'email_invalido' => 'El correo electrónico no es válido',
                'dni_invalido' => 'El DNI no es válido',
                'dni_duplicado' => 'El DNI ya existe en la base de datos',
                'id_invalido' => 'ID de instructor inválido',
                'sin_cambios' => 'No se realizaron cambios',
                'no_encontrado' => 'Instructor no encontrado',
                'curso_asociado' => 'No se puede eliminar el instructor porque está asociado a un curso',
                'error_db' => 'Error en la base de datos'
            ];
            echo htmlspecialchars($errores[$_GET['error']] ?? 'Ocurrió un error');
            ?>
        </div>
    <?php endif; ?>

    <?php $busquedaInstructor = trim($_REQUEST['search'] ?? ''); ?>

    <div class="search_container">
        <div class="search_block">
            <div class="search_row">
                <form class="search_form" action="index.php" method="GET">
                    <input class="search_bar" type="search" name="search" value="<?= htmlspecialchars($busquedaInstructor) ?>" placeholder="Buscar por nombre, apellido, DNI, teléfono o correo..." autocomplete="off">
                    <button class="boton_enviar" type="submit">Buscar</button>
                </form>

                <button id="btnAbrirModal" class="btn-primary">
                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="Nuevo">
                    Nuevo Instructor
                </button>

                <form action='recuperar_instructor.php' method='POST' class='enlinea'>
                    <button type='submit' class='btn-secondary'>Eliminados 🗑️</button>
                </form>
            </div>
        </div>
    </div>

    <?php
    $isAjaxSearch = (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest');
    if (!$isAjaxSearch) {
        include 'modal.php';
        include 'modalDetalles.php';
    }
    ?>

    <h2>Listado de Instructores</h2>
    <div id="live-results" style="width:100%; display:flex; flex-direction:column; align-items:center;">

    <?php
    // ==========================
    //   PAGINACIÓN Y BÚSQUEDA
    // ==========================
    $registros_por_pagina = 10;
    $pagina_actual = isset($_GET['pagina']) ? max(1, (int)$_GET['pagina']) : 1;
    $offset = ($pagina_actual - 1) * $registros_por_pagina;

    $whereSql = "WHERE activo = 1";
    $searchLike = "%$busquedaInstructor%";
    if ($busquedaInstructor !== '') {
        $whereSql .= " AND (nombre ILIKE :q1 OR apellido ILIKE :q2 OR CAST(dni AS TEXT) ILIKE :q3 OR telefono ILIKE :q4 OR correo ILIKE :q5)";
    }

    // ==========================
    //   TOTAL REGISTROS
    // ==========================
    $stmt_total = $conn->prepare("SELECT COUNT(*) FROM instructores $whereSql");
    if ($busquedaInstructor !== '') {
        $stmt_total->execute([':q1' => $searchLike, ':q2' => $searchLike, ':q3' => $searchLike, ':q4' => $searchLike, ':q5' => $searchLike]);
    } else {
        $stmt_total->execute();
    }
    $total_registros = $stmt_total->fetchColumn();
    $total_paginas = ceil($total_registros / $registros_por_pagina);

    // ==========================
    //   CONSULTA PRINCIPAL
    // ==========================
    $sql = "SELECT * FROM instructores $whereSql ORDER BY apellido, nombre LIMIT :limit OFFSET :offset";
    $consulta = $conn->prepare($sql);
    if ($busquedaInstructor !== '') {
        $consulta->bindValue(':q1', $searchLike, PDO::PARAM_STR);
        $consulta->bindValue(':q2', $searchLike, PDO::PARAM_STR);
        $consulta->bindValue(':q3', $searchLike, PDO::PARAM_STR);
        $consulta->bindValue(':q4', $searchLike, PDO::PARAM_STR);
        $consulta->bindValue(':q5', $searchLike, PDO::PARAM_STR);
    }
    $consulta->bindValue(':limit', (int)$registros_por_pagina, PDO::PARAM_INT);
    $consulta->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $consulta->execute();

    if ($consulta->rowCount() > 0) {
        echo "<main class='main_instructores'>
                <table class='info_table'>
                <thead>
                    <tr>
                        <th>Ver</th>
                        <th>Instructor</th>
                        <th>Teléfono</th>
                        <th>Correo</th>
                        <th>Datos Extra</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>";
        
        while ($registro = $consulta->fetch()) {
            echo "
                    <tr>
                        <td> 
                            <button class='btnVerInstructor' data-id='" . htmlspecialchars($registro['id_instructor']) . "'>
                                <img class='svg_lite' src='" . BASE_URL . "/assets/svg/eye.svg' title='Ver Detalles'>
                            </button>
                        </td>
                        <td class='text-left'><strong>" . htmlspecialchars($registro['apellido']) . "</strong>, " . htmlspecialchars($registro['nombre']) . "</td>
                        <td>" . htmlspecialchars($registro['telefono']) . "</td>
                        <td>" . htmlspecialchars($registro['correo']) . "</td>
                        
                        <td class='td_actions'>
                            <div class='acciones_wrapper'>
                                <form action='../contacto/listar_contactos.php' method='POST' class='enlinea'>
                                    <input type='hidden' name='id_entidad' value='" . htmlspecialchars($registro['id_instructor']) . "'>
                                    <input type='hidden' name='tipo' value='instructor'>
                                    <button type='submit' class='submit-button'>
                                        <img class='svg_lite' src='" . BASE_URL . "/assets/svg/contact-card.svg' title='Gestionar Contactos'>
                                    </button>
                                </form>

                                <form action='listar_cursos_instructor.php' method='POST' class='enlinea'>
                                    <input type='hidden' name='id_instructor' value='" . htmlspecialchars($registro['id_instructor']) . "'>
                                    <button type='submit' class='submit-button'>
                                        <img class='svg_lite' src='" . BASE_URL . "/assets/svg/graduation-cap.svg' title='Cursos Asignados'>
                                    </button>
                                </form>
                            </div>
                        </td>

                        <td class='td_actions2'>
                            <div class='acciones_wrapper'>
                                <button class='btnModificarInstructor' data-id='" . htmlspecialchars($registro['id_instructor']) . "'>
                                    <img class='svg_lite' src='" . BASE_URL . "/assets/svg/edit-pencil.svg' title='Modificar Datos'>
                                </button>
            
                                <form action='eliminar_instructor.php' method='POST' class='enlinea' onsubmit='return confirm(\"¿Está seguro de eliminar este instructor?\");'>
                                    " . getCSRFTokenField() . "
                                    <input type='hidden' name='id_instructor' value='" . htmlspecialchars($registro['id_instructor']) . "'>
                                    <button type='submit' class='submit-button' title='Eliminar'>
                                        <img src='" . BASE_URL . "/assets/svg/trash-can.svg' class='svg_lite'>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>";
        }
        
        echo "</tbody></table></main>";

        // Paginación HTML
        if ($total_paginas > 1) {
            echo "<div class='pagination'>";
            
            // Primera
            echo "<a href='?pagina=1'><img class='svg_lite' src='" . BASE_URL . "/assets/svg/left_arrow.svg' title='Primera'></a>";
            
            // Anterior
            if ($pagina_actual > 1) {
                echo "<a href='?pagina=" . ($pagina_actual - 1) . "'><img class='svg_lite' src='" . BASE_URL . "/assets/svg/left_one_arrow.svg' title='Anterior'></a>";
            }

            // Números
            $rango = 2;
            for ($i = max(1, $pagina_actual - $rango); $i <= min($total_paginas, $pagina_actual + $rango); $i++) {
                $active = ($i == $pagina_actual) ? 'active' : '';
                echo "<a href='?pagina=$i' class='$active'>$i</a>";
            }

            // Siguiente
            if ($pagina_actual < $total_paginas) {
                echo "<a href='?pagina=" . ($pagina_actual + 1) . "'><img class='svg_lite' src='" . BASE_URL . "/assets/svg/right_one_arrow.svg' title='Siguiente'></a>";
            }

            // Última
            echo "<a href='?pagina=$total_paginas'><img class='svg_lite' src='" . BASE_URL . "/assets/svg/right_arrow.svg' title='Última'></a>";
            echo "</div>";
        }

    } else {
        echo "<div class='form-card' style='text-align: center;'><p>No se encontraron instructores</p></div>";
    }
    ?>
    </div>
    
    <script src="modalNuevoInstructor.js"></script>
    <script src="modalEditar.js"></script>
    <script src="modalVer.js"></script>
    <script src="<?= BASE_URL ?>/assets/js/live_search.js?v=1.0" defer></script>
</body>
</html>
