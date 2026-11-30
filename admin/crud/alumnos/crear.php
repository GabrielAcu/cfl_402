<?php
// ==========================
//   CONFIGURACIÓN INICIAL
// ==========================
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';
require_once BASE_PATH . '/include/header.php';
require_once 'layouts.php';

// Autenticación
requireLogin();
if (!isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

// Validar CSRF en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCSRFToken();
}

// Conexión
$conn = conectar();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Sanitización
    $nombre        = trim($_POST["nombre"] ?? '');
    $apellido      = trim($_POST["apellido"] ?? '');
    $dni           = trim($_POST["dni"] ?? '');
    $telefono      = trim($_POST["telefono"] ?? '');
    $correo        = trim($_POST["email"] ?? '');
    $nacimiento    = $_POST["nacimiento"] ?? '';
    $domicilio     = trim($_POST["domicilio"] ?? '');
    $localidad     = trim($_POST["localidad"] ?? '');
    $postal        = trim($_POST["postal"] ?? '');
    $autos         = trim($_POST["autos"] ?? '');
    $patente       = trim($_POST["patente"] ?? '');
    $observaciones = htmlspecialchars(trim($_POST["observaciones"] ?? ''));
    $id_curso      = !empty($_POST["id_curso"]) ? (int) $_POST["id_curso"] : null;
    $doc_dni       = isset($_POST["doc_dni"]) ? 1 : 0;
    $doc_partida   = isset($_POST["doc_partida"]) ? 1 : 0;
    $doc_titulo    = isset($_POST["doc_titulo"]) ? 1 : 0;
    $tutor_nombre  = trim($_POST["tutor_nombre"] ?? '');
    $tutor_dni     = trim($_POST["tutor_dni"] ?? '');
    $tutor_parentesco = trim($_POST["tutor_parentesco"] ?? '');
    $activo        = 1;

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
        fallido("Nombre inválido (solo letras, max 50 caracteres)");
    } elseif (empty($apellido) || strlen($apellido) > 50 || !preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑ\s]+$/u', $apellido)) {
        fallido("Apellido inválido (solo letras, max 50 caracteres)");
    } elseif (!ctype_digit($dni) || strlen($dni) < 7 || strlen($dni) > 8) {
        fallido("DNI inválido (debe tener 7 u 8 números)");
    } elseif (!preg_match('/^[0-9\-\+\s]+$/', $telefono) || strlen($telefono) < 6) {
        fallido("Teléfono inválido");
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        fallido("Email inválido");
    } elseif (empty($nacimiento)) {
        fallido("Sin Fecha de Nacimiento");
    } elseif (empty($domicilio)) {
        fallido("Sin Domicilio");
    } elseif (empty($localidad)) {
        fallido("Sin Localidad");
    } elseif (empty($postal)) {
        fallido("Sin Código Postal");
    } elseif ($id_curso !== null && $esMenor && $tutor_nombre === '') {
        fallido("El alumno es menor de 18 años: debe indicar el Familiar / Tutor a cargo para poder inscribirlo.");
    } else {

        try {
            $conn->beginTransaction();

            // Si eligió un curso, determinar si entra confirmado o en lista de espera
            $estadoInscripcion = 'confirmada';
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
                    fallido("El curso seleccionado no existe o no está activo.");
                    exit;
                }

                if ((int) $cursoInfo['confirmados'] >= (int) $cursoInfo['cupo']) {
                    $estadoInscripcion = 'espera';
                }
            }

            // Insertar alumno y obtener id_alumno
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

            // Si eligió un curso, inscribirlo automáticamente (confirmado o en lista de espera)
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
                    )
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
            }

            $conn->commit();
            header("Location: index.php");
            exit;

        } catch (PDOException $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if (in_array((string)$e->getCode(), ['23000', '23505'], true)) {
                fallido("El DNI ya existe");
            } elseif ($e->getCode() == '42S22') {
                fallido("El campo 'autos' no existe en tu tabla");
            } else {
                error_log("Error DB: " . $e->getMessage());
                echo "Ocurrió un error al insertar los datos. Por favor contacte al administrador.";
            }
        }
    }

} else {
    header("Location: index.php");
    exit;
}
