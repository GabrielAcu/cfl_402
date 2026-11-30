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

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    requireCSRFToken();
}

$id_inscripcion = $_POST['id_inscripcion'] ?? null;
$tipo = $_POST['tipo_retorno'] ?? null;
$id_retorno = $_POST['id_retorno'] ?? null;

if (!$id_inscripcion || !$tipo || !$id_retorno) {
    $_SESSION['mensaje'] = "Error: Faltan datos para eliminar la inscripción.";
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit();
}

$conn = conectar();
try {
    // Verificar que exista y obtener datos para avisar si se liberó vacante
    $check = $conn->prepare("SELECT id_inscripcion, id_curso, estado FROM inscripciones WHERE id_inscripcion = ?");
    $check->execute([$id_inscripcion]);
    if ($insEliminada = $check->fetch(PDO::FETCH_ASSOC)) {
        $stmt = $conn->prepare("DELETE FROM inscripciones WHERE id_inscripcion = ?");
        $stmt->execute([$id_inscripcion]);

        if ($insEliminada['estado'] === 'confirmada') {
            $stmtWait = $conn->prepare("SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = ? AND a.activo = 1 AND i.estado = 'espera'");
            $stmtWait->execute([$insEliminada['id_curso']]);
            $enEspera = (int) $stmtWait->fetchColumn();
            if ($enEspera > 0) {
                $_SESSION['mensaje'] = "Inscripción eliminada. ¡Se liberó 1 vacante y hay $enEspera alumno(s) en Lista de Espera para llamar y confirmar!";
            } else {
                $_SESSION['mensaje'] = "Inscripción eliminada correctamente.";
            }
        } else {
            $_SESSION['mensaje'] = "Registro eliminado de la Lista de Espera.";
        }
    } else {
        $_SESSION['mensaje'] = "Error: La inscripción no existe.";
    }
} catch (PDOException $e) {
    error_log("Error Eliminando Inscripción: " . $e->getMessage());
    $_SESSION['mensaje'] = "Error en base de datos al eliminar.";
}

// Redireccionar
// Mapear el param de vuelta
$map = [
    "curso"      => "id_curso",
    "alumno"     => "id_alumno",
    "instructor" => "id_instructor"
];
$param = $map[$tipo] ?? 'id';

header("Location: index.php?tipo=$tipo&$param=$id_retorno");
exit();
?>
