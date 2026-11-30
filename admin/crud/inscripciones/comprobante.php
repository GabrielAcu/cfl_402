<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';

requireLogin();
if (!isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

$id = intval($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(400);
    die('Falta el ID de inscripción.');
}

$conn = conectar();

$stmt = $conn->prepare("
    SELECT ins.*,
           a.nombre AS al_nombre, a.apellido AS al_apellido, a.dni AS al_dni,
           a.fecha_nacimiento AS al_fecha_nac, a.telefono AS al_telefono,
           a.correo AS al_correo, a.direccion AS al_direccion,
           a.localidad AS al_localidad, a.cp AS al_cp,
           c.nombre_curso, c.codigo AS curso_codigo, c.fecha_inicio, c.fecha_fin,
           t.descripcion AS turno,
           CASE WHEN inst.id_instructor IS NOT NULL THEN inst.apellido || ', ' || inst.nombre ELSE 'Sin asignar' END AS instructor
    FROM inscripciones ins
    INNER JOIN alumnos a ON ins.id_alumno = a.id_alumno
    INNER JOIN cursos c ON ins.id_curso = c.id_curso
    LEFT JOIN turnos t ON c.id_turno = t.id_turno
    LEFT JOIN instructores inst ON c.id_instructor = inst.id_instructor
    WHERE ins.id_inscripcion = ?
");
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    http_response_code(404);
    die('Inscripción no encontrada.');
}

// Horarios del curso
$stmtH = $conn->prepare("
    SELECT dia_semana, hora_inicio, hora_fin
    FROM horarios
    WHERE id_curso = ?
    ORDER BY CASE dia_semana
        WHEN 'Lunes' THEN 1 WHEN 'Martes' THEN 2 WHEN 'Miércoles' THEN 3
        WHEN 'Jueves' THEN 4 WHEN 'Viernes' THEN 5 WHEN 'Sábado' THEN 6 ELSE 7
    END, hora_inicio ASC
");
$stmtH->execute([$row['id_curso']]);
$horarios = $stmtH->fetchAll(PDO::FETCH_ASSOC);

// Calcular edad
$edad = null;
if (!empty($row['al_fecha_nac'])) {
    $edad = (new DateTimeImmutable($row['al_fecha_nac']))->diff(new DateTimeImmutable('today'))->y;
}
$esMenor = ($edad !== null && $edad < 18);

// Estado de documentación
$docDni     = !empty($row['doc_dni']);
$docPartida = !empty($row['doc_partida']);
$docTitulo  = !empty($row['doc_titulo']);
$totalDocs  = ($docDni ? 1 : 0) + ($docPartida ? 1 : 0) + ($docTitulo ? 1 : 0);

$faltantes = [];
if (!$docDni)     $faltantes[] = 'Fotocopia de DNI';
if (!$docPartida) $faltantes[] = 'Partida de Nacimiento';
if (!$docTitulo)  $faltantes[] = 'Título Secundario o 9º Año (Polimodal)';

$esEspera = (($row['estado'] ?? 'confirmada') === 'espera');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planilla de Inscripción Nº <?= (int)$row['id_inscripcion'] ?> — CFL 402</title>
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            margin: 0;
            padding: 20px;
            background: #f1f5f9;
            color: #111;
        }
        .toolbar {
            max-width: 820px;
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
            max-width: 820px;
            margin: 0 auto;
            background: #fff;
            padding: 28px 34px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 18px;
        }
        .header h1 {
            margin: 0 0 4px 0;
            font-size: 19px;
            text-transform: uppercase;
        }
        .header p {
            margin: 0;
            font-size: 13px;
            color: #475569;
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            border: 1px solid #111;
        }
        .badge-ok { background: #dcfce7; color: #166534; border-color: #16a34a; }
        .badge-wait { background: #fef3c7; color: #92400e; border-color: #d97706; }
        .section-title {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            background: #e2e8f0;
            padding: 6px 10px;
            margin: 16px 0 10px 0;
            border-left: 4px solid #1e293b;
        }
        .grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 18px;
            font-size: 13px;
        }
        .field {
            padding: 4px 0;
            border-bottom: 1px dotted #cbd5e1;
        }
        .checklist {
            border: 1px solid #334155;
            border-radius: 6px;
            padding: 12px 14px;
            font-size: 13px;
        }
        .check-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 6px 0;
            border-bottom: 1px dashed #e2e8f0;
        }
        .check-row:last-child { border-bottom: none; }
        .box-mark {
            display: inline-block;
            width: 18px;
            height: 18px;
            line-height: 16px;
            text-align: center;
            border: 1.5px solid #111;
            font-weight: 700;
            margin-right: 8px;
        }
        .doc-status {
            margin-top: 10px;
            padding: 8px 10px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 700;
        }
        .doc-complete { background: #dcfce7; color: #166534; border: 1px solid #16a34a; }
        .doc-partial  { background: #fef3c7; color: #92400e; border: 1px solid #d97706; }
        .doc-empty    { background: #fee2e2; color: #991b1b; border: 1px solid #dc2626; }
        .tutor-card {
            border: 1.5px solid #92400e;
            background: #fffbeb;
            padding: 12px 14px;
            border-radius: 6px;
            font-size: 13px;
            margin-top: 14px;
        }
        .legal-note {
            margin-top: 14px;
            font-size: 11.5px;
            color: #334155;
            line-height: 1.45;
        }
        .signatures {
            margin-top: 52px;
            display: flex;
            justify-content: space-between;
            gap: 24px;
        }
        .sig-box {
            flex: 1;
            border-top: 1px solid #111;
            text-align: center;
            padding-top: 6px;
            font-size: 12px;
        }
        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { background: #fff; padding: 0; }
            .toolbar { display: none; }
            .sheet { border: none; border-radius: 0; padding: 0; max-width: none; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="index.php?tipo=alumno&id_alumno=<?= (int)$row['id_alumno'] ?>" class="btn">← Volver a Inscripciones</a>
        <div style="display:flex; gap:8px;">
            <a href="editar.php?id=<?= (int)$row['id_inscripcion'] ?>" class="btn">Editar Documentación</a>
            <button type="button" class="btn btn-primary" onclick="window.print()">🖨️ Imprimir Planilla</button>
        </div>
    </div>

    <div class="sheet">
        <div class="header">
            <div>
                <h1>Centro de Formación Laboral Nº 402</h1>
                <p><strong>PLANILLA DE INSCRIPCIÓN DE ALUMNO</strong></p>
            </div>
            <div style="text-align:right; font-size:12.5px;">
                <div><strong>Inscripción Nº:</strong> <?= str_pad((string)$row['id_inscripcion'], 5, '0', STR_PAD_LEFT) ?></div>
                <div><strong>Fecha:</strong> <?= htmlspecialchars($row['fecha_inscripcion'] ?? date('Y-m-d')) ?></div>
                <div style="margin-top:5px;">
                    <span class="badge <?= $esEspera ? 'badge-wait' : 'badge-ok' ?>">
                        <?= $esEspera ? 'Lista de Espera' : 'Inscripción Confirmada' ?>
                    </span>
                </div>
            </div>
        </div>

        <div class="section-title">1. Datos del Curso</div>
        <div class="grid-2">
            <div class="field"><strong>Curso:</strong> <?= htmlspecialchars($row['nombre_curso']) ?> (Cód. <?= htmlspecialchars((string)$row['curso_codigo']) ?>)</div>
            <div class="field"><strong>Turno:</strong> <?= htmlspecialchars($row['turno'] ?? '-') ?></div>
            <div class="field"><strong>Instructor:</strong> <?= htmlspecialchars($row['instructor']) ?></div>
            <div class="field"><strong>Período:</strong> <?= htmlspecialchars(($row['fecha_inicio'] ?? '-') . ' al ' . ($row['fecha_fin'] ?? '-')) ?></div>
            <div class="field" style="grid-column: span 2;">
                <strong>Horarios:</strong>
                <?= !empty($horarios) ? htmlspecialchars(implode(' | ', array_map(fn($h) => $h['dia_semana'] . ' ' . substr($h['hora_inicio'], 0, 5) . '-' . substr($h['hora_fin'], 0, 5), $horarios))) : 'A confirmar' ?>
            </div>
        </div>

        <div class="section-title">2. Datos Personales del Alumno</div>
        <div class="grid-2">
            <div class="field"><strong>Apellido y Nombre:</strong> <?= htmlspecialchars($row['al_apellido'] . ', ' . $row['al_nombre']) ?></div>
            <div class="field"><strong>DNI:</strong> <?= htmlspecialchars((string)$row['al_dni']) ?></div>
            <div class="field">
                <strong>Fecha de Nacimiento:</strong> <?= htmlspecialchars($row['al_fecha_nac'] ?? '-') ?>
                <?php if ($edad !== null): ?>
                    (<?= $edad ?> años<?= $esMenor ? ' — <strong>MENOR DE EDAD</strong>' : '' ?>)
                <?php endif; ?>
            </div>
            <div class="field"><strong>Teléfono:</strong> <?= htmlspecialchars($row['al_telefono'] ?? '-') ?></div>
            <div class="field"><strong>Correo:</strong> <?= htmlspecialchars($row['al_correo'] ?? '-') ?></div>
            <div class="field"><strong>Domicilio:</strong> <?= htmlspecialchars(($row['al_direccion'] ?? '-') . ', ' . ($row['al_localidad'] ?? '') . ' (CP ' . ($row['al_cp'] ?? '') . ')') ?></div>
        </div>

        <div class="section-title">3. Checklist de Documentación Adjunta (para abrochar con esta planilla)</div>
        <div class="checklist">
            <div class="check-row">
                <div><span class="box-mark"><?= $docDni ? '✓' : '&nbsp;' ?></span> Fotocopia de DNI (frente y dorso)</div>
                <strong><?= $docDni ? 'PRESENTADO' : 'PENDIENTE' ?></strong>
            </div>
            <div class="check-row">
                <div><span class="box-mark"><?= $docPartida ? '✓' : '&nbsp;' ?></span> Partida de Nacimiento</div>
                <strong><?= $docPartida ? 'PRESENTADO' : 'PENDIENTE' ?></strong>
            </div>
            <div class="check-row">
                <div><span class="box-mark"><?= $docTitulo ? '✓' : '&nbsp;' ?></span> Título Secundario o Certificado de 9º Año (Antiguo Polimodal)</div>
                <strong><?= $docTitulo ? 'PRESENTADO' : 'PENDIENTE' ?></strong>
            </div>

            <?php if ($totalDocs === 3): ?>
                <div class="doc-status doc-complete">
                    ✓ DOCUMENTACIÓN COMPLETA (3/3) — Adjuntar y abrochar los 3 comprobantes a esta planilla.
                </div>
            <?php elseif ($totalDocs > 0): ?>
                <div class="doc-status doc-partial">
                    ⚠ DOCUMENTACIÓN INCOMPLETA (<?= $totalDocs ?>/3) — Adjuntar lo entregado. Resta presentar: <?= htmlspecialchars(implode(', ', $faltantes)) ?>.
                </div>
            <?php else: ?>
                <div class="doc-status doc-empty">
                    ✕ SIN DOCUMENTACIÓN ADJUNTA (0/3) — Esta planilla queda sola, pendiente de entrega de toda la documentación.
                </div>
            <?php endif; ?>
        </div>

        <?php if ($esMenor): ?>
            <div class="tutor-card">
                <strong style="display:block; margin-bottom:6px; color:#92400e;">
                    AUTORIZACIÓN DE FAMILIAR / TUTOR A CARGO (ALUMNO MENOR DE 18 AÑOS)
                </strong>
                <div class="grid-2">
                    <div class="field"><strong>Familiar / Tutor:</strong> <?= htmlspecialchars($row['tutor_nombre'] ?? '__________________________') ?></div>
                    <div class="field"><strong>DNI Tutor:</strong> <?= htmlspecialchars($row['tutor_dni'] ?? '__________________') ?></div>
                    <div class="field" style="grid-column: span 2;"><strong>Parentesco:</strong> <?= htmlspecialchars($row['tutor_parentesco'] ?? '__________________') ?></div>
                </div>
                <p style="margin:8px 0 0 0; font-size:12px;">
                    En carácter de padre, madre o tutor legal del/la alumno/a menor de edad, autorizo su inscripción y participación en el curso arriba indicado en el CFL Nº 402.
                </p>
            </div>
        <?php endif; ?>

        <?php if (!empty($row['observaciones'])): ?>
            <div class="section-title">Observaciones</div>
            <p style="font-size:13px; margin:6px 0;"><?= nl2br(htmlspecialchars($row['observaciones'])) ?></p>
        <?php endif; ?>

        <p class="legal-note">
            Declaro bajo juramento que los datos consignados en la presente planilla son verídicos y me comprometo a entregar la documentación pendiente (en caso de corresponder) en los plazos establecidos por la institución.
        </p>

        <div class="signatures">
            <?php if ($esMenor): ?>
                <div class="sig-box">Firma y Aclaración Familiar / Tutor a Cargo<br><small>(Obligatoria — Menor de 18 años)</small></div>
                <div class="sig-box">Firma del Alumno</div>
                <div class="sig-box">Recibido por (Secretaría / Sello)</div>
            <?php else: ?>
                <div class="sig-box">Firma y Aclaración del Alumno</div>
                <div class="sig-box">Recibido por (Secretaría / Sello)</div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
