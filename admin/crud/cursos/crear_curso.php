<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';

requireLogin();
if (!isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit();
}

requireCSRFToken();

function redirigirErrorCurso(string $msg): void {
    $_SESSION['flash_error'] = $msg;
    header('Location: index.php');
    exit();
}

$conn = conectar();

$codigo        = trim($_POST['codigo'] ?? '');
$nombre_curso  = trim($_POST['nombre_curso'] ?? '');
$descripcion   = trim($_POST['descripcion'] ?? '');
$cupo          = trim($_POST['cupo'] ?? '');
$id_instructor = $_POST['instructor'] ?? '';
$id_turno      = $_POST['turno'] ?? '';
$fecha_inicio  = $_POST['fecha_inicio'] ?? null;
$fecha_fin     = $_POST['fecha_fin'] ?? null;

if ($codigo === '' || !is_numeric($codigo)) {
    redirigirErrorCurso('El código del curso debe ser numérico.');
}
if ($nombre_curso === '') {
    redirigirErrorCurso('El nombre del curso es obligatorio.');
}
if (!is_numeric($cupo) || (int)$cupo < 1) {
    redirigirErrorCurso('El cupo debe ser un número mayor a 0.');
}
if (!is_numeric($id_turno) || (int)$id_turno < 1) {
    redirigirErrorCurso('Debe seleccionar un turno válido.');
}
if (!empty($fecha_inicio) && !empty($fecha_fin) && $fecha_inicio > $fecha_fin) {
    redirigirErrorCurso('La fecha de inicio no puede ser posterior a la fecha de fin.');
}

$instructorVal = (is_numeric($id_instructor) && (int)$id_instructor > 0) ? (int)$id_instructor : null;

try {
    $sql = "INSERT INTO cursos
            (codigo, nombre_curso, descripcion, cupo, id_turno, id_instructor, fecha_inicio, fecha_fin)
            VALUES
            (:codigo, :nombre_curso, :descripcion, :cupo, :id_turno, :id_instructor, :fecha_inicio, :fecha_fin)";

    $consulta = $conn->prepare($sql);
    $consulta->execute([
        ':codigo'        => (int)$codigo,
        ':nombre_curso'  => $nombre_curso,
        ':descripcion'   => $descripcion,
        ':cupo'          => (int)$cupo,
        ':id_turno'      => (int)$id_turno,
        ':id_instructor' => $instructorVal,
        ':fecha_inicio'  => !empty($fecha_inicio) ? $fecha_inicio : null,
        ':fecha_fin'     => !empty($fecha_fin) ? $fecha_fin : null,
    ]);

    $_SESSION['flash_ok'] = "Curso \"$nombre_curso\" creado correctamente.";
    header('Location: index.php');
    exit();

} catch (PDOException $e) {
    if (in_array((string)$e->getCode(), ['23000', '23505'], true)) {
        redirigirErrorCurso('No se pudo registrar porque el código del curso ya existe.');
    }
    error_log('Error DB creando curso: ' . $e->getMessage());
    redirigirErrorCurso('Ocurrió un error al crear el curso. Intente nuevamente.');
}
