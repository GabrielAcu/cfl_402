<?php
require_once __DIR__ . '/../config/path.php';
require_once BASE_PATH . '/config/conexion.php';
require_once BASE_PATH . '/auth/check.php';

requireLogin();

if (!isInstructor() && !isAdmin() && !isSuperAdmin()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit();
}

$conn = conectar();
$busqueda = trim($_GET['q'] ?? '');

$sql = "
    SELECT c.id_curso, c.codigo, c.nombre_curso, c.descripcion, c.cupo, c.fecha_inicio, c.fecha_fin,
           t.descripcion AS turno,
           CASE WHEN i.id_instructor IS NOT NULL THEN i.apellido || ', ' || i.nombre ELSE NULL END AS instructor,
           (SELECT COUNT(*) FROM inscripciones ins INNER JOIN alumnos a ON ins.id_alumno = a.id_alumno WHERE ins.id_curso = c.id_curso AND a.activo = 1 AND ins.estado = 'confirmada') AS total_alumnos
    FROM cursos c
    LEFT JOIN turnos t ON c.id_turno = t.id_turno
    LEFT JOIN instructores i ON c.id_instructor = i.id_instructor
    WHERE c.activo = 1
";

$params = [];
if ($busqueda !== '') {
    $sql .= " AND (
        c.nombre_curso ILIKE :q1
        OR CAST(c.codigo AS TEXT) ILIKE :q2
        OR COALESCE(t.descripcion, '') ILIKE :q3
        OR COALESCE(i.nombre, '') ILIKE :q4
        OR COALESCE(i.apellido, '') ILIKE :q5
    )";
    $like = "%$busqueda%";
    $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like, ':q5' => $like];
}

$sql .= " ORDER BY c.nombre_curso ASC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$cursos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obtener horarios agrupados por id_curso
$horariosPorCurso = [];
if (!empty($cursos)) {
    $ids = array_column($cursos, 'id_curso');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtH = $conn->prepare("
        SELECT id_curso, dia_semana, hora_inicio, hora_fin
        FROM horarios
        WHERE id_curso IN ($placeholders)
        ORDER BY CASE dia_semana
            WHEN 'Lunes' THEN 1 WHEN 'Martes' THEN 2 WHEN 'Miércoles' THEN 3
            WHEN 'Jueves' THEN 4 WHEN 'Viernes' THEN 5 WHEN 'Sábado' THEN 6 ELSE 7
        END, hora_inicio ASC
    ");
    $stmtH->execute($ids);
    foreach ($stmtH->fetchAll(PDO::FETCH_ASSOC) as $h) {
        $horariosPorCurso[$h['id_curso']][] = $h['dia_semana'] . ' ' . substr($h['hora_inicio'], 0, 5) . '-' . substr($h['hora_fin'], 0, 5);
    }
}

$nombreUsuario = $_SESSION['user']['name'] ?? 'Instructor';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Instructor — CFL 402</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css?v=2.1">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/header.css?v=2.1">
    <style>
        .instructor-wrapper {
            max-width: 1180px;
            margin: 24px auto 48px auto;
            padding: 0 20px;
        }
        .instructor-hero {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }
        .instructor-hero h1 {
            margin: 0 0 4px 0;
            font-size: 1.7rem;
        }
        .instructor-hero p {
            margin: 0;
            opacity: 0.8;
        }
        .search-bar {
            display: flex;
            gap: 8px;
        }
        .search-bar input {
            padding: 10px 14px;
            border-radius: 8px;
            border: 1px solid var(--border, #cbd5e1);
            background: var(--card-bg, #fff);
            color: var(--text, #111);
            min-width: 240px;
        }
        .search-bar button, .btn-action {
            padding: 9px 14px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.88rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            text-decoration: none;
        }
        .btn-primary-act {
            background: #2563eb;
            color: #fff;
        }
        .btn-secondary-act {
            background: #475569;
            color: #fff;
        }
        .btn-excel-act {
            background: #15803d;
            color: #fff;
        }
        .courses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
            gap: 20px;
        }
        .course-card {
            background: var(--card-bg, #fff);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 12px;
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .course-title {
            font-size: 1.15rem;
            font-weight: 700;
            margin: 0 0 6px 0;
        }
        .course-badge {
            display: inline-block;
            font-size: 0.78rem;
            padding: 2px 8px;
            border-radius: 999px;
            background: rgba(37, 99, 235, 0.14);
            color: #2563eb;
            font-weight: 600;
            margin-left: 6px;
        }
        .course-meta {
            font-size: 0.9rem;
            line-height: 1.55;
            opacity: 0.9;
        }
        .course-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-top: 6px;
        }
        .course-actions form {
            margin: 0;
        }
        .course-actions button {
            width: 100%;
        }
        .empty-state {
            text-align: center;
            padding: 48px 20px;
            background: var(--card-bg, #fff);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 12px;
        }
    </style>
</head>
<body>
<?php require_once BASE_PATH . '/include/header.php'; ?>

<main class="instructor-wrapper">
    <div class="instructor-hero">
        <div>
            <h1>Panel de Instructor</h1>
            <p>Bienvenido, <strong><?= htmlspecialchars($nombreUsuario) ?></strong> — Consultá tus cursos, fichas, asistencia y actas de examen.</p>
        </div>

        <form class="search-bar" method="GET" action="index.php">
            <input type="text" name="q" value="<?= htmlspecialchars($busqueda) ?>" placeholder="Buscar curso, código, turno...">
            <button type="submit" class="btn-primary-act">Buscar</button>
            <?php if ($busqueda !== ''): ?>
                <a href="index.php" class="btn-action btn-secondary-act">Limpiar</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if (empty($cursos)): ?>
        <div class="empty-state">
            <h3>No se encontraron cursos activos</h3>
            <p>Probá con otro término de búsqueda o consultá con administración.</p>
        </div>
    <?php else: ?>
        <section class="courses-grid">
            <?php foreach ($cursos as $curso): ?>
                <?php $horarios = $horariosPorCurso[$curso['id_curso']] ?? []; ?>
                <article class="course-card">
                    <div>
                        <h2 class="course-title">
                            <?= htmlspecialchars($curso['nombre_curso']) ?>
                            <span class="course-badge">Cód. <?= htmlspecialchars((string)$curso['codigo']) ?></span>
                        </h2>
                        <div class="course-meta">
                            <div><strong>Instructor:</strong> <?= htmlspecialchars($curso['instructor'] ?? 'Sin Asignar') ?></div>
                            <div><strong>Turno:</strong> <?= htmlspecialchars($curso['turno'] ?? '-') ?></div>
                            <div><strong>Inscriptos:</strong> <?= (int)$curso['total_alumnos'] ?> / <?= (int)$curso['cupo'] ?></div>
                            <div><strong>Período:</strong> <?= htmlspecialchars(($curso['fecha_inicio'] ?? '-') . ' al ' . ($curso['fecha_fin'] ?? '-')) ?></div>
                            <div>
                                <strong>Horarios:</strong>
                                <?= !empty($horarios) ? htmlspecialchars(implode(' · ', $horarios)) : 'Sin horarios cargados' ?>
                            </div>
                        </div>
                    </div>

                    <div class="course-actions">
                        <form action="<?= BASE_URL ?>/admin/crud/planillas/ver_ficha.php" method="POST">
                            <input type="hidden" name="id_curso" value="<?= (int)$curso['id_curso'] ?>">
                            <button type="submit" class="btn-action btn-primary-act">Ver Ficha</button>
                        </form>

                        <form action="<?= BASE_URL ?>/admin/crud/planillas/ficha_de_curso.php" method="POST">
                            <input type="hidden" name="id_curso" value="<?= (int)$curso['id_curso'] ?>">
                            <button type="submit" class="btn-action btn-excel-act">Excel (.xlsx)</button>
                        </form>

                        <form action="<?= BASE_URL ?>/admin/crud/planillas/presentismo.php" method="POST" target="_blank">
                            <input type="hidden" name="id_curso" value="<?= (int)$curso['id_curso'] ?>">
                            <button type="submit" class="btn-action btn-secondary-act">Asistencia</button>
                        </form>

                        <form action="<?= BASE_URL ?>/admin/crud/planillas/acta_examen.php" method="POST" target="_blank">
                            <input type="hidden" name="id_curso" value="<?= (int)$curso['id_curso'] ?>">
                            <button type="submit" class="btn-action btn-secondary-act">Acta Examen</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
</main>

</body>
</html>
