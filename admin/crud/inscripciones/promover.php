<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';
require_once BASE_PATH . '/config/conexion.php';

requireLogin();
if (!isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit();
}

requireCSRFToken();

$id_inscripcion = intval($_POST['id_inscripcion'] ?? 0);
$tipo = $_POST['tipo_retorno'] ?? 'curso';
$id_retorno = intval($_POST['id_retorno'] ?? 0);

if (!$id_inscripcion || !$id_retorno) {
    $_SESSION['mensaje'] = "Error: Faltan datos para confirmar la vacante.";
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit();
}

$conn = conectar();

try {
    $stmt = $conn->prepare("
        SELECT i.id_inscripcion, i.id_curso, i.estado, c.nombre_curso, c.cupo,
               a.apellido, a.nombre,
               (SELECT COUNT(*) FROM inscripciones i2 INNER JOIN alumnos a2 ON i2.id_alumno = a2.id_alumno WHERE i2.id_curso = i.id_curso AND a2.activo = 1 AND i2.estado = 'confirmada') AS confirmados
        FROM inscripciones i
        INNER JOIN cursos c ON i.id_curso = c.id_curso
        INNER JOIN alumnos a ON i.id_alumno = a.id_alumno
        WHERE i.id_inscripcion = ?
    ");
    $stmt->execute([$id_inscripcion]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $_SESSION['mensaje'] = "Error: La inscripción no existe.";
    } elseif ($row['estado'] === 'confirmada') {
        $_SESSION['mensaje'] = "El alumno ya está confirmado en este curso.";
    } elseif ((int)$row['confirmados'] >= (int)$row['cupo']) {
        $_SESSION['mensaje'] = "Todavía no hay cupo libre en {$row['nombre_curso']} ({$row['confirmados']}/{$row['cupo']}).";
    } else {
        $upd = $conn->prepare("UPDATE inscripciones SET estado = 'confirmada', fecha_inscripcion = CURRENT_DATE WHERE id_inscripcion = ?");
        $upd->execute([$id_inscripcion]);
        $_SESSION['mensaje'] = "Vacante confirmada: {$row['apellido']}, {$row['nombre']} pasó de Lista de Espera a Confirmado en {$row['nombre_curso']}.";
    }
} catch (PDOException $e) {
    error_log("Error Promoviendo Inscripción: " . $e->getMessage());
    $_SESSION['mensaje'] = "Error en base de datos al confirmar la vacante.";
}

$map = [
    "curso"      => "id_curso",
    "alumno"     => "id_alumno",
    "instructor" => "id_instructor"
];
$param = $map[$tipo] ?? 'id';

header("Location: index.php?tipo=$tipo&$param=$id_retorno");
exit();
