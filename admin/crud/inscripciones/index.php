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

// Validar entrada
$tipo = $_POST["tipo"] ?? $_GET["tipo"] ?? null;
$volver = $_POST["volver"] ?? $_GET["volver"] ?? null;

// Si no hay parametros, redirigir al panel principal
if (!$tipo) {
    header('Location: ' . BASE_URL . '/admin/index.php');
    exit();
}

$map = [
    "curso"      => "id_curso",
    "alumno"     => "id_alumno",
    "instructor" => "id_instructor"
];

if (!isset($map[$tipo])) {
    die("Error: Tipo inválido en inscripciones.");
}

$param = $map[$tipo];
$id = $_POST[$param] ?? $_GET[$param] ?? null;

if (!$id) {
    die("Error: Falta ID ($param).");
}

$id = intval($id);

// Mensajes de Sesión
$mensaje = $_SESSION['mensaje'] ?? '';
unset($_SESSION['mensaje']);

// ==========================
// CARGA DE DATOS SEGÚN TIPO
// ==========================

switch ($tipo) {
    case "alumno":
        $stmt = $conn->prepare("SELECT id_alumno, apellido, nombre, fecha_nacimiento FROM alumnos WHERE id_alumno = ?");
        $stmt->execute([$id]);
        $origen = $stmt->fetch();
        if (!$origen) die("Alumno no encontrado.");
        $edadOrigen = !empty($origen["fecha_nacimiento"]) ? (new DateTimeImmutable($origen["fecha_nacimiento"]))->diff(new DateTimeImmutable('today'))->y : null;
        $esMenorOrigen = ($edadOrigen !== null && $edadOrigen < 18);
        $titulo = "Alumno: " . $origen["apellido"] . ", " . $origen["nombre"] . ($esMenorOrigen ? " (Menor de edad — $edadOrigen años)" : "");

        // Cursos disponibles con cupo y lista de espera en tiempo real
        $cursos = $conn->query("
            SELECT c.id_curso, c.codigo, c.nombre_curso, c.cupo, t.descripcion AS turno,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'espera') AS en_espera
            FROM cursos c
            LEFT JOIN turnos t ON c.id_turno = t.id_turno
            WHERE c.activo = 1
            ORDER BY c.nombre_curso, c.id_turno
        ")->fetchAll();

        // Inscripciones previas del alumno (con estado, documentación y cupo libre del curso)
        $inscripciones = $conn->prepare("
            SELECT i.id_inscripcion, c.nombre_curso, i.fecha_inscripcion, i.estado,
                   i.doc_dni, i.doc_partida, i.doc_titulo, i.tutor_nombre,
                   c.id_curso, c.cupo,
                   (SELECT COUNT(*) FROM inscripciones i2 INNER JOIN alumnos a2 ON i2.id_alumno = a2.id_alumno WHERE i2.id_curso = c.id_curso AND a2.activo = 1 AND i2.estado = 'confirmada') AS confirmados_curso
            FROM inscripciones i
            JOIN cursos c ON i.id_curso = c.id_curso
            WHERE i.id_alumno = ?
            ORDER BY CASE WHEN i.estado = 'confirmada' THEN 0 ELSE 1 END, i.id_inscripcion ASC
        ");
        $inscripciones->execute([$id]);
    break;

    case "curso":
        $stmt = $conn->prepare("
            SELECT c.id_curso, c.nombre_curso, c.cupo, t.descripcion AS turno,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'espera') AS en_espera
            FROM cursos c
            LEFT JOIN turnos t ON c.id_turno = t.id_turno
            WHERE c.id_curso = ?
        ");
        $stmt->execute([$id]);
        $origen = $stmt->fetch();
        if (!$origen) die("Curso no encontrado.");
        $cupoTotal = (int) $origen["cupo"];
        $inscriptosActuales = (int) $origen["confirmados"];
        $enEsperaActuales = (int) $origen["en_espera"];
        $vacantesLibres = max(0, $cupoTotal - $inscriptosActuales);
        $titulo = "Curso: " . $origen["nombre_curso"] . " (" . ($origen["turno"] ?? '-') . ") — Confirmados: $inscriptosActuales / $cupoTotal" . ($enEsperaActuales > 0 ? " · En espera: $enEsperaActuales" : "");

        // Alternativas del mismo curso en otros turnos con cupo disponible
        $stmtAlt = $conn->prepare("
            SELECT c.id_curso, c.nombre_curso, c.cupo, t.descripcion AS turno,
                   (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados
            FROM cursos c
            LEFT JOIN turnos t ON c.id_turno = t.id_turno
            WHERE c.activo = 1 AND c.id_curso <> ? AND LOWER(TRIM(c.nombre_curso)) = LOWER(TRIM(?))
        ");
        $stmtAlt->execute([$id, $origen["nombre_curso"]]);
        $alternativasTurno = array_filter($stmtAlt->fetchAll(PDO::FETCH_ASSOC), fn($c) => (int)$c['confirmados'] < (int)$c['cupo']);

        // Alumnos disponibles (con fecha_nacimiento para detectar menores de 18)
        $alumnos = $conn->query("SELECT id_alumno, apellido, nombre, fecha_nacimiento FROM alumnos WHERE activo = 1 ORDER BY apellido, nombre")->fetchAll();

        // Inscriptos en este curso (confirmados primero, luego lista de espera por orden de llegada)
        $inscripciones = $conn->prepare("
            SELECT i.id_inscripcion, a.apellido, a.nombre, a.telefono, i.fecha_inscripcion, i.estado,
                   i.doc_dni, i.doc_partida, i.doc_titulo, i.tutor_nombre, a.id_alumno
            FROM inscripciones i
            JOIN alumnos a ON i.id_alumno = a.id_alumno
            WHERE i.id_curso = ?
            ORDER BY CASE WHEN i.estado = 'confirmada' THEN 0 ELSE 1 END, i.id_inscripcion ASC
        ");
        $inscripciones->execute([$id]);
    break;

    case "instructor":
        $stmt = $conn->prepare("SELECT id_instructor, apellido, nombre FROM instructores WHERE id_instructor = ?");
        $stmt->execute([$id]);
        $origen = $stmt->fetch();
        if (!$origen) die("Instructor no encontrado.");
        $titulo = "Instructor: " . $origen["apellido"] . ", " . $origen["nombre"];

        // Cursos asignados (pivot)
        $cursos_asignados_stmt = $conn->prepare("
             SELECT c.id_curso, c.nombre_curso
             FROM cursos c
             WHERE c.id_instructor = ?
        ");
        $cursos_asignados_stmt->execute([$id]);
        $cursos_asignados = $cursos_asignados_stmt->fetchAll();

        // Cursos disponibles para asignar (activos)
        $cursos_disponibles = $conn->query("
            SELECT id_curso, nombre_curso 
            FROM cursos 
            WHERE activo = 1
        ")->fetchAll();

        // Reutilizamos $inscripciones para mostrar la lista de cursos asignados
        // Nota: Esto no son "inscripciones" de alumnos, sino asignaciones docente-curso.
        // Adaptamos la vista de tabla para esto.
        $es_instructor = true;
    break;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscripciones - CFL 402</title>
    <!-- CSS Global -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=3.2">
    <!-- CSS Panel/Alumnos (Reutilizado) -->
    <link rel="stylesheet" href="../alumnos/alumnos2.css?v=3.2">
    <style>
        .form-card {
            background: var(--card-bg);
            padding: 20px;
            border-radius: 12px;
            border: 1px solid var(--border);
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        .form-row {
            display: flex;
            gap: 10px;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
        }
        select {
            padding: 10px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--bg);
            color: var(--text);
            min-width: 250px;
        }
        h3 { color: var(--accent); margin-bottom: 15px; text-align: center; }
    </style>
</head>
<body class="main_alumnos_body">

<?php require_once BASE_PATH . '/include/header.php'; ?>

<h1>Gestión de Inscripciones</h1>
<h2><?= htmlspecialchars($titulo) ?></h2>

<?php if ($mensaje): ?>
    <div style="max-width: 800px; margin: 0 auto 20px; padding: 15px; background: rgba(59, 130, 246, 0.1); color: var(--accent); border: 1px solid var(--accent); border-radius: 8px; text-align: center;">
        <?= htmlspecialchars($mensaje) ?>
    </div>
<?php endif; ?>

<main class="main_alumnos" style="flex-direction: column; align-items: center;">

    <!-- FORMULARIO DE INSCRIPCIÓN / ASIGNACIÓN -->
    <div class="search_container" style="margin-bottom: 10px;">
        <div class="form-card">
            <?php if ($tipo === "alumno"): ?>
                <h3>Inscribir a Curso</h3>
                <form action="crear.php" method="POST" style="display:flex; flex-direction:column; gap:12px;">
                    <?= getCSRFTokenField() ?>
                    <input type="hidden" name="tipo" value="alumno">
                    <input type="hidden" name="id_alumno" value="<?= $id ?>">

                    <div class="form-row">
                        <select name="id_curso" required>
                            <option value="">-- Seleccionar Curso --</option>
                            <?php foreach ($cursos as $c): ?>
                                <?php
                                    $cupoC = (int) $c["cupo"];
                                    $insC = (int) $c["confirmados"];
                                    $espC = (int) $c["en_espera"];
                                    $libresC = max(0, $cupoC - $insC);
                                    $sinCupoC = $libresC <= 0;
                                    $etiquetaC = $sinCupoC
                                        ? "SIN CUPO ($insC/$cupoC) · Lista de espera ($espC)"
                                        : "$libresC vacante" . ($libresC === 1 ? "" : "s") . " ($insC/$cupoC)";
                                ?>
                                <option value="<?= $c["id_curso"] ?>">
                                    <?= htmlspecialchars($c["nombre_curso"]) ?> — <?= htmlspecialchars($c["turno"] ?? '-') ?> — <?= $etiquetaC ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="btn-primary">
                            <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="+"> Inscribir / Lista de Espera
                        </button>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:14px; font-size:0.88rem; padding:8px 12px; border-radius:8px; background:rgba(37,99,235,0.05); border:1px solid var(--border);">
                        <strong>Documentación:</strong>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_dni" value="1"> Fotocopia DNI</label>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_partida" value="1"> Partida Nac.</label>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_titulo" value="1"> Título Sec. / 9º Año</label>
                    </div>

                    <?php if (!empty($esMenorOrigen)): ?>
                        <div style="padding:10px 12px; border-radius:8px; background:rgba(245,158,11,0.14); border:1px solid #d97706;">
                            <strong style="display:block; margin-bottom:8px; color:#92400e; font-size:0.88rem; text-align:center;">
                                ⚠️ Alumno menor de 18 años — Completar Familiar / Tutor a cargo (requiere su firma):
                            </strong>
                            <div class="form-row">
                                <input type="text" name="tutor_nombre" placeholder="Nombre y Apellido del Familiar/Tutor" required style="padding:8px; border-radius:6px; border:1px solid var(--border); min-width:210px;">
                                <input type="text" name="tutor_dni" placeholder="DNI Tutor" style="padding:8px; border-radius:6px; border:1px solid var(--border); width:130px;">
                                <input type="text" name="tutor_parentesco" placeholder="Parentesco (Madre/Padre)" style="padding:8px; border-radius:6px; border:1px solid var(--border); width:170px;">
                            </div>
                        </div>
                    <?php endif; ?>
                </form>

            <?php elseif ($tipo === "curso"): ?>
                <?php $cursoLleno = isset($vacantesLibres) && $vacantesLibres <= 0; ?>
                <h3><?= $cursoLleno ? 'Sin cupo — Anotar en Lista de Espera' : 'Inscribir Alumno' ?></h3>
                <?php if ($cursoLleno): ?>
                    <div style="margin-bottom:12px; padding:10px 14px; border-radius:6px; background:rgba(245,158,11,0.14); border:1px solid #d97706; color:#92400e; font-size:0.92rem; text-align:center;">
                        ⚠️ Cupo completo (<?= $inscriptosActuales ?>/<?= $cupoTotal ?>). Si el alumno acepta, podés anotarlo en <strong>Lista de Espera</strong> para llamarlo si se libera una vacante.
                        <?php if (!empty($alternativasTurno)): ?>
                            <br>💡 <strong>Hay cupo en otro turno:</strong>
                            <?php foreach ($alternativasTurno as $alt): ?>
                                <?php $libAlt = max(0, (int)$alt['cupo'] - (int)$alt['confirmados']); ?>
                                <a href="index.php?tipo=curso&id_curso=<?= (int)$alt['id_curso'] ?>" style="color:#1d4ed8; font-weight:700; margin-left:6px;">
                                    Turno <?= htmlspecialchars($alt['turno'] ?? '-') ?> (<?= $libAlt ?> vacantes)
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <form action="crear.php" method="POST" style="display:flex; flex-direction:column; gap:12px;">
                    <?= getCSRFTokenField() ?>
                    <input type="hidden" name="tipo" value="curso">
                    <input type="hidden" name="id_curso" value="<?= $id ?>">

                    <div class="form-row">
                        <select name="id_alumno" id="select-alumno-curso" required>
                            <option value="">-- Seleccionar Alumno --</option>
                            <?php foreach ($alumnos as $a): ?>
                                <?php
                                    $edadA = !empty($a["fecha_nacimiento"]) ? (new DateTimeImmutable($a["fecha_nacimiento"]))->diff(new DateTimeImmutable('today'))->y : 99;
                                    $menorA = $edadA < 18;
                                ?>
                                <option value="<?= $a["id_alumno"] ?>" data-menor="<?= $menorA ? '1' : '0' ?>">
                                    <?= htmlspecialchars($a["apellido"] . ", " . $a["nombre"]) ?><?= $menorA ? " (Menor — $edadA años)" : "" ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="btn-primary">
                            <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="+"> <?= $cursoLleno ? 'Anotar en Lista de Espera' : 'Inscribir' ?>
                        </button>
                    </div>

                    <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:14px; font-size:0.88rem; padding:8px 12px; border-radius:8px; background:rgba(37,99,235,0.05); border:1px solid var(--border);">
                        <strong>Documentación:</strong>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_dni" value="1"> Fotocopia DNI</label>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_partida" value="1"> Partida Nac.</label>
                        <label style="display:inline-flex; align-items:center; gap:5px; cursor:pointer;"><input type="checkbox" name="doc_titulo" value="1"> Título Sec. / 9º Año</label>
                    </div>

                    <div id="bloque-tutor-curso" style="display:none; padding:10px 12px; border-radius:8px; background:rgba(245,158,11,0.14); border:1px solid #d97706;">
                        <strong style="display:block; margin-bottom:8px; color:#92400e; font-size:0.88rem; text-align:center;">
                            ⚠️ Alumno menor de 18 años — Completar Familiar / Tutor a cargo (requiere su firma):
                        </strong>
                        <div class="form-row">
                            <input type="text" name="tutor_nombre" id="tutor-nombre-curso" placeholder="Nombre y Apellido del Familiar/Tutor" style="padding:8px; border-radius:6px; border:1px solid var(--border); min-width:210px;">
                            <input type="text" name="tutor_dni" placeholder="DNI Tutor" style="padding:8px; border-radius:6px; border:1px solid var(--border); width:130px;">
                            <input type="text" name="tutor_parentesco" placeholder="Parentesco (Madre/Padre)" style="padding:8px; border-radius:6px; border:1px solid var(--border); width:170px;">
                        </div>
                    </div>
                </form>
                <script>
                (function() {
                    const sel = document.getElementById('select-alumno-curso');
                    const box = document.getElementById('bloque-tutor-curso');
                    const inp = document.getElementById('tutor-nombre-curso');
                    if (!sel || !box) return;
                    sel.addEventListener('change', function() {
                        const opt = sel.options[sel.selectedIndex];
                        const esMenor = opt && opt.dataset.menor === '1';
                        box.style.display = esMenor ? 'block' : 'none';
                        if (inp) inp.required = esMenor;
                    });
                })();
                </script>

            <?php elseif ($tipo === "instructor"): ?>
                <h3>Asignar Nuevo Curso</h3>
                 <form action="crear.php" method="POST" class="form-row">
                    <?= getCSRFTokenField() ?>
                    <input type="hidden" name="tipo" value="instructor">
                    <input type="hidden" name="id_instructor" value="<?= $id ?>">

                    <select name="id_curso" required>
                        <option value="">-- Seleccionar Curso --</option>
                        <?php foreach ($cursos_disponibles as $c): ?>
                            <option value="<?= $c["id_curso"] ?>"><?= htmlspecialchars($c["nombre_curso"]) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="btn-primary">
                        <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/plus_circle.svg" alt="+"> Asignar
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- LISTADO (TABLA) -->
    <?php if (isset($es_instructor) && $es_instructor): ?>
        <!-- TABLA ESPECIAL PARA INSTRUCTORES (CURSOS ASIGNADOS) -->
         <table class="info_table">
            <thead>
                <tr class="table_header">
                    <th class="text-left">Curso Asignado</th>
                    <th>ID Curso</th>
                    <th>Acciones</th> <!-- Para desasignar si fuera necesario -->
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cursos_asignados as $c): ?>
                <tr>
                    <td class="text-left"><strong><?= htmlspecialchars($c["nombre_curso"]) ?></strong></td>
                    <td><?= $c["id_curso"] ?></td>
                    <td class="td_actions">
                        <!-- Implementar desasignar si se requiere -->
                        <span style="color: grey;">-</span>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

    <?php else: ?>
        <!-- TABLA STANDARD INSCRIPCIONES (ALUMNOS <-> CURSOS) -->
        <table class="info_table">
            <thead>
                <tr class="table_header">
                    <th>ID</th>
                    <?php if ($tipo !== "curso"): ?><th class="text-left">Curso</th><?php endif; ?>
                    <?php if ($tipo !== "alumno"): ?><th class="text-left">Alumno</th><?php endif; ?>
                    <?php if ($tipo === "curso"): ?><th>Teléfono</th><?php endif; ?>
                    <th>Estado</th>
                    <th>Documentación</th>
                    <th>Fecha Inscripción</th>
                    <th>Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($inscripciones as $i): ?>
                <?php
                    $esEspera = (($i['estado'] ?? 'confirmada') === 'espera');
                    $puedePromover = false;
                    if ($esEspera) {
                        if ($tipo === 'curso') {
                            $puedePromover = ($vacantesLibres > 0);
                        } else {
                            $puedePromover = ((int)($i['confirmados_curso'] ?? 0) < (int)($i['cupo'] ?? 0));
                        }
                    }
                    $docsCount = (!empty($i['doc_dni']) ? 1 : 0) + (!empty($i['doc_partida']) ? 1 : 0) + (!empty($i['doc_titulo']) ? 1 : 0);
                    $faltantes = [];
                    if (empty($i['doc_dni'])) $faltantes[] = 'DNI';
                    if (empty($i['doc_partida'])) $faltantes[] = 'Partida Nac.';
                    if (empty($i['doc_titulo'])) $faltantes[] = 'Título Sec./9º';
                    $tooltipDocs = empty($faltantes) ? 'Documentación completa (3/3)' : 'Falta: ' . implode(', ', $faltantes);
                ?>
                <tr>
                    <td><?= $i["id_inscripcion"] ?></td>

                    <?php if ($tipo !== "curso"): ?>
                        <td class="text-left"><strong><?= htmlspecialchars($i["nombre_curso"] ?? '-') ?></strong></td>
                    <?php endif; ?>

                    <?php if ($tipo !== "alumno"): ?>
                        <td class="text-left"><strong><?= htmlspecialchars(($i["apellido"] ?? '') . ", " . ($i["nombre"] ?? '')) ?></strong></td>
                    <?php endif; ?>

                    <?php if ($tipo === "curso"): ?>
                        <td><?= htmlspecialchars($i["telefono"] ?? '-') ?></td>
                    <?php endif; ?>

                    <td>
                        <?php if ($esEspera): ?>
                            <span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:0.78rem; font-weight:700; background:rgba(245,158,11,0.18); color:#b45309;">
                                Lista de Espera
                            </span>
                        <?php else: ?>
                            <span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:0.78rem; font-weight:700; background:rgba(22,163,74,0.16); color:#15803d;">
                                Confirmada
                            </span>
                        <?php endif; ?>
                    </td>

                    <td title="<?= htmlspecialchars($tooltipDocs) ?>">
                        <?php if ($docsCount === 3): ?>
                            <span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:0.78rem; font-weight:700; background:rgba(22,163,74,0.16); color:#15803d;">
                                3/3 Completa
                            </span>
                        <?php elseif ($docsCount > 0): ?>
                            <span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:0.78rem; font-weight:700; background:rgba(245,158,11,0.18); color:#b45309;">
                                <?= $docsCount ?>/3 Pendiente
                            </span>
                        <?php else: ?>
                            <span style="display:inline-block; padding:3px 9px; border-radius:999px; font-size:0.78rem; font-weight:700; background:rgba(220,38,38,0.15); color:#dc2626;">
                                0/3 Sin papeles
                            </span>
                        <?php endif; ?>
                    </td>

                    <td><?= htmlspecialchars($i["fecha_inscripcion"] ?? '-') ?></td>
                    
                    <td class="td_actions">
                        <div class="acciones_wrapper">
                            <a href="comprobante.php?id=<?= $i['id_inscripcion'] ?>" target="_blank" class="submit-button" style="text-decoration:none; display:inline-flex; align-items:center;" title="Imprimir Planilla de Inscripción (para firmar y abrochar con papeles)">
                                <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/file-text.svg" alt="Planilla">
                            </a>

                            <?php if ($puedePromover): ?>
                                <form action="promover.php" method="POST" class="enlinea">
                                    <?= getCSRFTokenField() ?>
                                    <input type="hidden" name="id_inscripcion" value="<?= $i['id_inscripcion'] ?>">
                                    <input type="hidden" name="tipo_retorno" value="<?= $tipo ?>">
                                    <input type="hidden" name="id_retorno" value="<?= $id ?>">
                                    <button type="submit" class="submit-button" style="background:#15803d; color:#fff; padding:4px 8px; border-radius:6px; font-size:0.78rem; font-weight:600;" title="Confirmar vacante">
                                        ✓ Confirmar
                                    </button>
                                </form>
                            <?php endif; ?>

                            <form action="editar.php" method="GET" class="enlinea">
                                <input type="hidden" name="id" value="<?= $i['id_inscripcion'] ?>">
                                <button type="submit" class="submit-button">
                                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/edit-pencil.svg" title="Editar Inscripción">
                                </button>
                            </form>

                            <form action="eliminar.php" method="POST" class="enlinea confirm-delete">
                                <?= getCSRFTokenField() ?>
                                <input type="hidden" name="id_inscripcion" value="<?= $i['id_inscripcion'] ?>">
                                <!-- Necesitamos pasar params para volver correctamente -->
                                <input type="hidden" name="tipo_retorno" value="<?= $tipo ?>">
                                <input type="hidden" name="id_retorno" value="<?= $id ?>">
                                
                                <button type="submit" class="submit-button" onclick="return confirm('¿Estás seguro de eliminar esta inscripción?');">
                                    <img class="svg_lite" src="<?= BASE_URL ?>/assets/svg/trash-can.svg" title="Eliminar Inscripción">
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <br>
    <?php 
        // Determinar ruta de vuelta
        $backLink = "../$tipo/index.php"; 
        if ($tipo == 'instructor') $backLink = '../instructores/index.php'; // plural fix
        if ($tipo == 'curso') $backLink = '../cursos/index.php';
        if ($tipo == 'alumno') $backLink = '../alumnos/index.php';
    ?>
    <a href="<?= $backLink ?>" style="color: var(--accent); text-decoration: none; font-weight: bold; font-size: 1.1rem;">
        &larr; Volver
    </a>

</main>

</body>
</html>
