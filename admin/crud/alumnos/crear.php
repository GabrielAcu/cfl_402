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

function redirigirErrorAlumno(string $msg): void {
    $_SESSION['flash_error'] = $msg;
    header('Location: index.php');
    exit();
}

$conn = conectar();

// Sanitización
$nombre           = trim($_POST['nombre'] ?? '');
$apellido         = trim($_POST['apellido'] ?? '');
$dni              = trim($_POST['dni'] ?? '');
$telefono         = trim($_POST['telefono'] ?? '');
$correo           = trim($_POST['email'] ?? '');
$nacimiento       = $_POST['nacimiento'] ?? '';
$domicilio        = trim($_POST['domicilio'] ?? '');
$localidad        = trim($_POST['localidad'] ?? '');
$postal           = trim($_POST['postal'] ?? '');
$autos            = trim($_POST['autos'] ?? '');
$patente          = trim($_POST['patente'] ?? '');
$observaciones    = htmlspecialchars(trim($_POST['observaciones'] ?? ''));
$id_curso         = !empty($_POST['id_curso']) ? (int) $_POST['id_curso'] : null;
$doc_dni          = isset($_POST['doc_dni']) ? 1 : 0;
$doc_partida      = isset($_POST['doc_partida']) ? 1 : 0;
$doc_titulo       = isset($_POST['doc_titulo']) ? 1 : 0;
$tutor_nombre     = trim($_POST['tutor_nombre'] ?? '');
$tutor_dni        = trim($_POST['tutor_dni'] ?? '');
$tutor_parentesco = trim($_POST['tutor_parentesco'] ?? '');
$activo           = 1;

// Calcular edad para validar menor de 18 años al inscribir
$esMenor = false;
if (!empty($nacimiento)) {
    try {
        $edad = (new DateTimeImmutable($nacimiento))->diff(new DateTimeImmutable('today'))->y;
        $esMenor = ($edad < 18);
    } catch (Throwable $e) {
        $esMenor = false;
    }
}

if (empty($nombre) || strlen($nombre) > 50 || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u', $nombre)) {
    redirigirErrorAlumno('Nombre inválido (solo letras, máx. 50 caracteres).');
}
if (empty($apellido) || strlen($apellido) > 50 || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u', $apellido)) {
    redirigirErrorAlumno('Apellido inválido (solo letras, máx. 50 caracteres).');
}
if (!ctype_digit($dni) || strlen($dni) < 7 || strlen($dni) > 8) {
    redirigirErrorAlumno('DNI inválido (debe tener 7 u 8 números).');
}
if (!preg_match('/^[0-9\-\+\s]+$/', $telefono) || strlen($telefono) < 6) {
    redirigirErrorAlumno('Teléfono inválido.');
}
if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
    redirigirErrorAlumno('Email inválido.');
}
if (empty($nacimiento)) {
    redirigirErrorAlumno('Falta la fecha de nacimiento.');
}
if (empty($domicilio)) {
    redirigirErrorAlumno('Falta el domicilio.');
}
if (empty($localidad)) {
    redirigirErrorAlumno('Falta la localidad.');
}
if (empty($postal)) {
    redirigirErrorAlumno('Falta el código postal.');
}
if ($id_curso !== null && $esMenor && $tutor_nombre === '') {
    redirigirErrorAlumno('El alumno es menor de 18 años: debe completar el Familiar / Tutor a cargo para inscribirlo.');
}

try {
    $conn->beginTransaction();

    $estadoInscripcion = 'confirmada';
    $nombreCursoElegido = '';

    if ($id_curso !== null) {
        $stmtCupo = $conn->prepare("
            SELECT c.nombre_curso, c.cupo,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados
            FROM cursos c
            WHERE c.id_curso = :id_curso AND c.activo = 1
        ");
        $stmtCupo->execute([':id_curso' => $id_curso]);
        $cursoInfo = $stmtCupo->fetch(PDO::FETCH_ASSOC);

        if (!$cursoInfo) {
            $conn->rollBack();
            redirigirErrorAlumno('El curso seleccionado no existe o no está activo.');
        }

        $nombreCursoElegido = $cursoInfo['nombre_curso'];
        if ((int) $cursoInfo['confirmados'] >= (int) $cursoInfo['cupo']) {
            $estadoInscripcion = 'espera';
        }
    }

    $sql = "INSERT INTO alumnos (
                nombre, apellido, dni, fecha_nacimiento,
                telefono, correo, direccion, localidad, cp,
                activo, vehiculo, patente, observaciones
            ) VALUES (
                :nombre, :apellido, :dni, :nacimiento,
                :telefono, :correo, :direccion, :localidad, :cp,
                :activo, :autos, :patente, :observaciones
            ) RETURNING id_alumno";

    $consulta = $conn->prepare($sql);
    $consulta->execute([
        ':nombre'        => $nombre,
        ':apellido'      => $apellido,
        ':dni'           => $dni,
        ':nacimiento'    => $nacimiento,
        ':telefono'      => $telefono,
        ':correo'        => $correo,
        ':direccion'     => $domicilio,
        ':localidad'     => $localidad,
        ':cp'            => $postal,
        ':activo'        => $activo,
        ':autos'         => $autos !== '' ? $autos : null,
        ':patente'       => $patente !== '' ? $patente : null,
        ':observaciones' => $observaciones
    ]);

    $nuevoIdAlumno = (int) $consulta->fetchColumn();
    $nuevaInscripcionId = null;

    if ($id_curso !== null && $nuevoIdAlumno > 0) {
        $stmtIns = $conn->prepare("
            INSERT INTO inscripciones (
                id_curso, id_alumno, fecha_inscripcion, estado,
                doc_dni, doc_partida, doc_titulo,
                tutor_nombre, tutor_dni, tutor_parentesco, observaciones
            ) VALUES (
                :id_curso, :id_alumno, CURRENT_DATE, :estado,
                :doc_dni, :doc_partida, :doc_titulo,
                :tutor_nombre, :tutor_dni, :tutor_parentesco, ''
            ) RETURNING id_inscripcion
        ");
        $stmtIns->execute([
            ':id_curso'         => $id_curso,
            ':id_alumno'        => $nuevoIdAlumno,
            ':estado'           => $estadoInscripcion,
            ':doc_dni'          => $doc_dni,
            ':doc_partida'      => $doc_partida,
            ':doc_titulo'       => $doc_titulo,
            ':tutor_nombre'     => $tutor_nombre !== '' ? $tutor_nombre : null,
            ':tutor_dni'        => $tutor_dni !== '' ? $tutor_dni : null,
            ':tutor_parentesco' => $tutor_parentesco !== '' ? $tutor_parentesco : null,
        ]);
        $nuevaInscripcionId = (int) $stmtIns->fetchColumn();
    }

    $conn->commit();

    if ($nuevaInscripcionId) {
        $lbl = ($estadoInscripcion === 'espera') ? 'en LISTA DE ESPERA' : 'CONFIRMADA';
        $_SESSION['flash_ok'] = "Alumno $apellido, $nombre registrado e inscripto ($lbl) en \"$nombreCursoElegido\".";
        $_SESSION['flash_inscripcion_id'] = $nuevaInscripcionId;
    } else {
        $_SESSION['flash_ok'] = "Alumno $apellido, $nombre registrado correctamente.";
    }

    header('Location: index.php');
    exit();

} catch (PDOException $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    if (in_array((string)$e->getCode(), ['23000', '23505'], true)) {
        redirigirErrorAlumno("No se pudo guardar: el DNI $dni ya está registrado.");
    }

    error_log('Error DB creando alumno: ' . $e->getMessage());
    redirigirErrorAlumno('Ocurrió un error al guardar el alumno. Intente nuevamente.');
}
