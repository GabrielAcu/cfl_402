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

$conn = conectar();

$id = $_GET['id'] ?? null;
if (!$id) {
    die("Error: ID de inscripción no especificado.");
}

// Obtener datos actuales
$stmt = $conn->prepare("
    SELECT i.*, a.fecha_nacimiento
    FROM inscripciones i
    INNER JOIN alumnos a ON i.id_alumno = a.id_alumno
    WHERE i.id_inscripcion = ?
");
$stmt->execute([$id]);
$inscripcion = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$inscripcion) {
    die("Error: Inscripción no encontrada.");
}

$edadAlumno = null;
if (!empty($inscripcion['fecha_nacimiento'])) {
    $edadAlumno = (new DateTimeImmutable($inscripcion['fecha_nacimiento']))->diff(new DateTimeImmutable('today'))->y;
}
$esMenor = ($edadAlumno !== null && $edadAlumno < 18);

// Cargar listas para selects
$alumnos = $conn->query("SELECT id_alumno, nombre, apellido FROM alumnos WHERE activo = 1 ORDER BY apellido, nombre")->fetchAll();
$cursos = $conn->query("SELECT id_curso, nombre_curso FROM cursos WHERE activo = 1 ORDER BY nombre_curso")->fetchAll();

// PROCESAR POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCSRFToken();

    $id_alumno        = intval($_POST['id_alumno']);
    $id_curso         = intval($_POST['id_curso']);
    $fecha_inscripcion = $_POST['fecha_inscripcion'];
    $doc_dni          = isset($_POST['doc_dni']) ? 1 : 0;
    $doc_partida      = isset($_POST['doc_partida']) ? 1 : 0;
    $doc_titulo       = isset($_POST['doc_titulo']) ? 1 : 0;
    $tutor_nombre     = trim($_POST['tutor_nombre'] ?? '');
    $tutor_dni        = trim($_POST['tutor_dni'] ?? '');
    $tutor_parentesco = trim($_POST['tutor_parentesco'] ?? '');
    $observaciones    = trim($_POST['observaciones'] ?? '');

    if (!$id_alumno || !$id_curso || !$fecha_inscripcion) {
        $error = "Faltan datos obligatorios.";
    } else {
        $sql = "UPDATE inscripciones
                SET id_alumno = ?, id_curso = ?, fecha_inscripcion = ?,
                    doc_dni = ?, doc_partida = ?, doc_titulo = ?,
                    tutor_nombre = ?, tutor_dni = ?, tutor_parentesco = ?,
                    observaciones = ?
                WHERE id_inscripcion = ?";
        $stmt = $conn->prepare($sql);
        $stmt->execute([
            $id_alumno, $id_curso, $fecha_inscripcion,
            $doc_dni, $doc_partida, $doc_titulo,
            $tutor_nombre !== '' ? $tutor_nombre : null,
            $tutor_dni !== '' ? $tutor_dni : null,
            $tutor_parentesco !== '' ? $tutor_parentesco : null,
            $observaciones, $id
        ]);

        $_SESSION['mensaje'] = "Inscripción y documentación actualizadas correctamente.";
        header("Location: index.php?tipo=alumno&id_alumno=$id_alumno");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Inscripción - CFL 402</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=3.2">
    <link rel="stylesheet" href="../alumnos/alumnos2.css?v=3.2">
    <style>
        .form-card {
            background: var(--card-bg);
            padding: 30px;
            border-radius: 16px;
            border: 1px solid var(--border);
            max-width: 650px;
            margin: 20px auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        label { font-weight: bold; margin-bottom: 5px; display: block; }
        input[type="text"], input[type="date"], select, textarea {
            padding: 10px;
            border: 1px solid var(--border);
            border-radius: 8px;
            width: 100%;
            background: var(--bg);
            color: var(--text);
            box-sizing: border-box;
        }
        .doc-box {
            padding: 14px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: rgba(37, 99, 235, 0.05);
            margin: 12px 0;
        }
        .doc-box label.chk {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: normal;
            cursor: pointer;
            margin: 8px 0;
        }
        .tutor-box {
            padding: 14px;
            border-radius: 10px;
            border: 1px solid #d97706;
            background: rgba(245, 158, 11, 0.1);
            margin: 12px 0;
        }
    </style>
</head>
<body class="main_alumnos_body">

<?php require_once BASE_PATH . '/include/header.php'; ?>

<h1>Editar Inscripción y Documentación</h1>

<div class="form-card">
    <form method="POST">
        <?= getCSRFTokenField() ?>

        <div style="margin-bottom:12px;">
            <label>Alumno:</label>
            <select name="id_alumno" required>
                <?php foreach ($alumnos as $a): ?>
                    <option value="<?= $a['id_alumno'] ?>" <?= $a['id_alumno'] == $inscripcion['id_alumno'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($a['apellido'] . ", " . $a['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="margin-bottom:12px;">
            <label>Curso:</label>
            <select name="id_curso" required>
                <?php foreach ($cursos as $c): ?>
                    <option value="<?= $c['id_curso'] ?>" <?= $c['id_curso'] == $inscripcion['id_curso'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['nombre_curso']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="margin-bottom:12px;">
            <label>Fecha de inscripción:</label>
            <input type="date" name="fecha_inscripcion" value="<?= htmlspecialchars($inscripcion['fecha_inscripcion'] ?? date('Y-m-d')) ?>" required>
        </div>

        <div class="doc-box">
            <strong>Checklist de Documentación Entregada:</strong>
            <label class="chk">
                <input type="checkbox" name="doc_dni" value="1" <?= !empty($inscripcion['doc_dni']) ? 'checked' : '' ?>>
                Fotocopia de DNI
            </label>
            <label class="chk">
                <input type="checkbox" name="doc_partida" value="1" <?= !empty($inscripcion['doc_partida']) ? 'checked' : '' ?>>
                Partida de Nacimiento
            </label>
            <label class="chk">
                <input type="checkbox" name="doc_titulo" value="1" <?= !empty($inscripcion['doc_titulo']) ? 'checked' : '' ?>>
                Título Secundario o Certificado de 9º Año (Antiguo Polimodal)
            </label>
        </div>

        <div class="tutor-box">
            <strong style="display:block; margin-bottom:10px; color:#92400e;">
                <?= $esMenor ? "⚠️ Alumno menor de 18 años ($edadAlumno años) — Familiar / Tutor a cargo (requiere firma):" : "Familiar / Tutor a cargo (obligatorio solo si el alumno es menor de 18 años):" ?>
            </strong>
            <div style="margin-bottom:8px;">
                <label>Nombre y Apellido del Familiar/Tutor:</label>
                <input type="text" name="tutor_nombre" value="<?= htmlspecialchars($inscripcion['tutor_nombre'] ?? '') ?>" placeholder="Ej: María Gómez" <?= $esMenor ? 'required' : '' ?>>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                <div>
                    <label>DNI del Familiar/Tutor:</label>
                    <input type="text" name="tutor_dni" value="<?= htmlspecialchars($inscripcion['tutor_dni'] ?? '') ?>" placeholder="DNI">
                </div>
                <div>
                    <label>Parentesco:</label>
                    <input type="text" name="tutor_parentesco" value="<?= htmlspecialchars($inscripcion['tutor_parentesco'] ?? '') ?>" placeholder="Madre / Padre / Tutor">
                </div>
            </div>
        </div>

        <div style="margin-bottom:12px;">
            <label>Observaciones:</label>
            <textarea name="observaciones" rows="3"><?= htmlspecialchars($inscripcion['observaciones'] ?? '') ?></textarea>
        </div>

        <div style="display: flex; justify-content: space-between; align-items:center; gap:10px; margin-top: 14px; flex-wrap:wrap;">
            <a href="index.php?tipo=alumno&id_alumno=<?= $inscripcion['id_alumno'] ?>" style="padding: 10px 18px; border: 1px solid var(--border); border-radius: 8px; color: var(--text); text-decoration: none;">Cancelar</a>
            <div style="display:flex; gap:10px;">
                <a href="comprobante.php?id=<?= (int)$id ?>" target="_blank" style="padding: 10px 16px; border: 1px solid #2563eb; border-radius: 8px; color: #2563eb; text-decoration: none; font-weight:600;">🖨️ Imprimir Planilla</a>
                <button type="submit" class="btn-primary">Guardar Cambios</button>
            </div>
        </div>
    </form>
</div>

</body>
</html>
