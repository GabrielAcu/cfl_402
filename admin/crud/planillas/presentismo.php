<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';

requireLogin();
if (!isAdmin() && !isSuperAdmin() && !isInstructor()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

$id_curso = $_REQUEST['id_curso'] ?? null;
if (!$id_curso) {
    $backUrl = isInstructor() ? BASE_URL . '/instructor/index.php' : BASE_URL . '/admin/crud/planillas/index.php';
    header('Location: ' . $backUrl);
    exit();
}

$conn = conectar();

// 1. Datos del curso
$stmtCurso = $conn->prepare("
    SELECT c.*, t.descripcion AS turno,
           CASE WHEN i.id_instructor IS NOT NULL THEN i.apellido || ', ' || i.nombre ELSE NULL END AS instructor
    FROM cursos c
    LEFT JOIN turnos t ON c.id_turno = t.id_turno
    LEFT JOIN instructores i ON c.id_instructor = i.id_instructor
    WHERE c.id_curso = :id
");
$stmtCurso->execute([':id' => $id_curso]);
$curso = $stmtCurso->fetch(PDO::FETCH_ASSOC);

if (!$curso) {
    http_response_code(404);
    die('Curso no encontrado.');
}

// 2. Horarios del curso
$stmtHorarios = $conn->prepare("
    SELECT dia_semana, hora_inicio, hora_fin
    FROM horarios
    WHERE id_curso = :id
    ORDER BY CASE dia_semana
        WHEN 'Lunes' THEN 1 WHEN 'Martes' THEN 2 WHEN 'Miércoles' THEN 3
        WHEN 'Jueves' THEN 4 WHEN 'Viernes' THEN 5 WHEN 'Sábado' THEN 6 ELSE 7
    END, hora_inicio ASC
");
$stmtHorarios->execute([':id' => $id_curso]);
$horarios = $stmtHorarios->fetchAll(PDO::FETCH_ASSOC);

// 3. Alumnos inscriptos activos
$stmtAlumnos = $conn->prepare("
    SELECT a.apellido, a.nombre, a.dni, a.telefono
    FROM inscripciones ins
    INNER JOIN alumnos a ON ins.id_alumno = a.id_alumno
    WHERE ins.id_curso = :id AND a.activo = 1 AND ins.estado = 'confirmada'
    ORDER BY a.apellido ASC, a.nombre ASC
");
$stmtAlumnos->execute([':id' => $id_curso]);
$alumnos = $stmtAlumnos->fetchAll(PDO::FETCH_ASSOC);

$columnasAsistencia = 12;
$backUrl = isInstructor() ? BASE_URL . '/instructor/index.php' : BASE_URL . '/admin/crud/planillas/index.php';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planilla de Presentismo — <?= htmlspecialchars($curso['nombre_curso']) ?></title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 20px;
            color: #111;
            background: #f5f7fa;
        }
        .toolbar {
            max-width: 1100px;
            margin: 0 auto 16px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }
        .btn {
            padding: 9px 16px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #1e293b;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-primary {
            background: #2563eb;
            border-color: #2563eb;
            color: #fff;
        }
        .sheet {
            max-width: 1100px;
            margin: 0 auto;
            background: #fff;
            padding: 24px 28px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
        }
        .sheet-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .sheet-header h1 {
            margin: 0 0 4px 0;
            font-size: 20px;
            text-transform: uppercase;
        }
        .sheet-header p {
            margin: 0;
            font-size: 13px;
            color: #475569;
        }
        .meta-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px 16px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .meta-grid div {
            padding: 6px 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
        }
        th, td {
            border: 1px solid #334155;
            padding: 6px 5px;
            text-align: center;
        }
        th {
            background: #e2e8f0;
            font-weight: 700;
        }
        td.left, th.left {
            text-align: left;
            padding-left: 8px;
        }
        .col-dia {
            width: 38px;
            height: 28px;
        }
        .legend {
            margin-top: 12px;
            font-size: 12px;
            color: #334155;
        }
        .signatures {
            margin-top: 42px;
            display: flex;
            justify-content: space-around;
            gap: 40px;
        }
        .sig-box {
            width: 240px;
            border-top: 1px solid #111;
            text-align: center;
            padding-top: 6px;
            font-size: 12px;
        }
        @media print {
            @page { size: landscape; margin: 10mm; }
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { border: none; border-radius: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?= htmlspecialchars($backUrl) ?>" class="btn">← Volver</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Imprimir / Guardar PDF</button>
    </div>

    <div class="sheet">
        <div class="sheet-header">
            <div>
                <h1>Centro de Formación Laboral Nº 402 — Planilla de Presentismo</h1>
                <p>Control de Asistencia de Alumnos</p>
            </div>
            <div style="text-align:right; font-size:13px;">
                <strong>Mes / Año:</strong> _______________<br>
                <strong>Emisión:</strong> <?= date('d/m/Y') ?>
            </div>
        </div>

        <div class="meta-grid">
            <div><strong>Curso:</strong> <?= htmlspecialchars($curso['nombre_curso']) ?> (Cód. <?= htmlspecialchars((string)$curso['codigo']) ?>)</div>
            <div><strong>Instructor:</strong> <?= htmlspecialchars($curso['instructor'] ?? 'Sin Asignar') ?></div>
            <div><strong>Turno:</strong> <?= htmlspecialchars($curso['turno'] ?? '-') ?></div>
            <div><strong>Inicio:</strong> <?= htmlspecialchars($curso['fecha_inicio'] ?? '-') ?></div>
            <div><strong>Fin:</strong> <?= htmlspecialchars($curso['fecha_fin'] ?? '-') ?></div>
            <div>
                <strong>Horarios:</strong>
                <?php if (!empty($horarios)): ?>
                    <?= htmlspecialchars(implode(' | ', array_map(fn($h) => $h['dia_semana'] . ' ' . substr($h['hora_inicio'], 0, 5) . '-' . substr($h['hora_fin'], 0, 5), $horarios))) ?>
                <?php else: ?>
                    Sin horarios cargados
                <?php endif; ?>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:32px;">Nº</th>
                    <th class="left" style="width:220px;">Apellido y Nombre</th>
                    <th style="width:85px;">DNI</th>
                    <?php for ($i = 1; $i <= $columnasAsistencia; $i++): ?>
                        <th class="col-dia">___/___</th>
                    <?php endfor; ?>
                    <th style="width:55px;">Obs.</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($alumnos)): ?>
                    <tr>
                        <td colspan="<?= 4 + $columnasAsistencia ?>" style="padding:18px; color:#64748b;">
                            No hay alumnos inscriptos en este curso.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($alumnos as $idx => $al): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td class="left"><?= htmlspecialchars($al['apellido'] . ', ' . $al['nombre']) ?></td>
                            <td><?= htmlspecialchars((string)$al['dni']) ?></td>
                            <?php for ($i = 1; $i <= $columnasAsistencia; $i++): ?>
                                <td class="col-dia"></td>
                            <?php endfor; ?>
                            <td></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="legend">
            <strong>Referencias:</strong> P = Presente &nbsp;|&nbsp; A = Ausente &nbsp;|&nbsp; J = Ausente Justificado &nbsp;|&nbsp; T = Tarde &nbsp;|&nbsp; Total inscriptos: <strong><?= count($alumnos) ?></strong>
        </div>

        <div class="signatures">
            <div class="sig-box">Firma y Aclaración del Instructor</div>
            <div class="sig-box">Firma Dirección / Secretaría</div>
        </div>
    </div>
</body>
</html>
