<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';
require_once BASE_PATH . '/config/csrf.php';

requireLogin();

// Validar CSRF en POST
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    requireCSRFToken();
} else {
    // Si intentan entrar por GET, afuera
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit();
}

$conn = conectar();

// VALIDAR TIPO
$tipo = $_POST["tipo"] ?? null;
if (!$tipo) {
    die("Error: Falta tipo.");
}

// Mapear parámetros
$map = [
    "curso"      => ["id_param" => "id_curso",      "redir_input" => "id_curso"],
    "alumno"     => ["id_param" => "id_alumno",     "redir_input" => "id_alumno"],
    "instructor" => ["id_param" => "id_instructor", "redir_input" => "id_instructor"],
];

if (!isset($map[$tipo])) {
    die("Error: Tipo inválido.");
}

// Recibir IDs
$id_param_name = $map[$tipo]["id_param"];
$id_main = $_POST[$id_param_name] ?? null;

if (!$id_main) {
    die("Error: Falta ID principal ($id_param_name).");
}
$id_main = intval($id_main);

// Variable para mensaje
$mensaje = "";

// PROCESAR SEGÚN TIPO
try {
    if ($tipo === "curso" || $tipo === "alumno") {
        // ambos insertan en inscripciones
        if ($tipo === "curso") {
            $id_curso = $id_main;
            $id_alumno = intval($_POST["id_alumno"] ?? 0);
        } else { // alumno
            $id_alumno = $id_main;
            $id_curso = intval($_POST["id_curso"] ?? 0);
        }

        if (!$id_curso || !$id_alumno) {
            $_SESSION['mensaje'] = "Error: Datos incompletos.";
        } else {
            $doc_dni          = isset($_POST['doc_dni']) ? 1 : 0;
            $doc_partida      = isset($_POST['doc_partida']) ? 1 : 0;
            $doc_titulo       = isset($_POST['doc_titulo']) ? 1 : 0;
            $tutor_nombre     = trim($_POST['tutor_nombre'] ?? '');
            $tutor_dni        = trim($_POST['tutor_dni'] ?? '');
            $tutor_parentesco = trim($_POST['tutor_parentesco'] ?? '');

            // Verificar si el alumno es menor de 18 años
            $stmtAl = $conn->prepare("SELECT fecha_nacimiento FROM alumnos WHERE id_alumno = ?");
            $stmtAl->execute([$id_alumno]);
            $fechaNac = $stmtAl->fetchColumn();
            $esMenor = false;
            if ($fechaNac) {
                $edad = (new DateTimeImmutable($fechaNac))->diff(new DateTimeImmutable('today'))->y;
                $esMenor = ($edad < 18);
            }

            // Verificar si ya existe
            $check = $conn->prepare("SELECT id_inscripcion, estado FROM inscripciones WHERE id_alumno = ? AND id_curso = ?");
            $check->execute([$id_alumno, $id_curso]);
            if ($existente = $check->fetch()) {
                $lblEstado = ($existente['estado'] === 'espera') ? 'en lista de espera' : 'confirmado';
                $_SESSION['mensaje'] = "Aviso: El alumno ya está registrado ($lblEstado) en este curso.";
            } elseif ($esMenor && $tutor_nombre === '') {
                $_SESSION['mensaje'] = "Atención: El alumno es menor de 18 años. Completá el nombre del Familiar / Tutor a cargo para poder inscribirlo.";
            } else {
                // Verificar cupo disponible del curso (si está lleno, pasa a lista de espera)
                $stmtCupo = $conn->prepare("
                    SELECT c.nombre_curso, c.cupo,
                           (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados
                    FROM cursos c
                    WHERE c.id_curso = ? AND c.activo = 1
                ");
                $stmtCupo->execute([$id_curso]);
                $cursoInfo = $stmtCupo->fetch(PDO::FETCH_ASSOC);

                if (!$cursoInfo) {
                    $_SESSION['mensaje'] = "Error: El curso seleccionado no existe o está inactivo.";
                } else {
                    $sinCupo = ((int)$cursoInfo['confirmados'] >= (int)$cursoInfo['cupo']);
                    $estado = $sinCupo ? 'espera' : 'confirmada';

                    $stmt = $conn->prepare("
                        INSERT INTO inscripciones (
                            id_curso, id_alumno, fecha_inscripcion, estado,
                            doc_dni, doc_partida, doc_titulo,
                            tutor_nombre, tutor_dni, tutor_parentesco, observaciones
                        ) VALUES (?, ?, CURRENT_DATE, ?, ?, ?, ?, ?, ?, ?, '')
                    ");
                    $stmt->execute([
                        $id_curso,
                        $id_alumno,
                        $estado,
                        $doc_dni,
                        $doc_partida,
                        $doc_titulo,
                        $tutor_nombre !== '' ? $tutor_nombre : null,
                        $tutor_dni !== '' ? $tutor_dni : null,
                        $tutor_parentesco !== '' ? $tutor_parentesco : null
                    ]);

                    if ($sinCupo) {
                        $_SESSION['mensaje'] = "Sin cupo disponible ({$cursoInfo['confirmados']}/{$cursoInfo['cupo']}). El alumno fue anotado en LISTA DE ESPERA para {$cursoInfo['nombre_curso']}.";
                    } else {
                        $_SESSION['mensaje'] = "Inscripción confirmada con éxito.";
                    }
                }
            }
        }

    } elseif ($tipo === "instructor") {
        $id_instructor = $id_main;
        $id_curso = intval($_POST["id_curso"] ?? 0);

        if (!$id_instructor || !$id_curso) {
             $_SESSION['mensaje'] = "Error: Datos incompletos.";
        } else {
            // Asignar instructor al curso (UPDATE cursos table)
            // Validar que el curso exista
            $stmt = $conn->prepare("UPDATE cursos SET id_instructor = ? WHERE id_curso = ?");
            $stmt->execute([$id_instructor, $id_curso]);
            $_SESSION['mensaje'] = "Curso asignado correctamente.";
        }
    } else {
        die("Tipo no soportado");
    }

} catch (Exception $e) {
    error_log("Error DB: " . $e->getMessage());
    $_SESSION['mensaje'] = "Error en base de datos. Intente nuevamente.";
}

// Redireccionar usando GET (parametro mapped)
$redir_param = $map[$tipo]["redir_input"];
header("Location: index.php?tipo=$tipo&$redir_param=$id_main");
exit();
?>
