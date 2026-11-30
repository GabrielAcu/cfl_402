<?php
require_once dirname(__DIR__, 3) . '/config/path.php';
require_once BASE_PATH . '/config/csrf.php';
require_once BASE_PATH . '/config/conexion.php';

$connModal = conectar();
$cursosModal = $connModal->query("
    SELECT c.id_curso, c.codigo, c.nombre_curso, c.cupo, t.descripcion AS turno,
           (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'confirmada') AS confirmados,
           (SELECT COUNT(*) FROM inscripciones i INNER JOIN alumnos a ON i.id_alumno = a.id_alumno WHERE i.id_curso = c.id_curso AND a.activo = 1 AND i.estado = 'espera') AS en_espera
    FROM cursos c
    LEFT JOIN turnos t ON c.id_turno = t.id_turno
    WHERE c.activo = 1
    ORDER BY c.nombre_curso ASC, c.id_turno ASC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<link rel="stylesheet" href="modal.css">

<div id="modalAlumno" class="modal">
    <div class="modal-content">
    <span class="cerrar">&times;</span>
    <h2>Nuevo Alumno / Inscripción</h2>

    <form class="new-form" id="formCurso" action="crear.php" method="POST">
        <?= getCSRFTokenField() ?>

        <h3>Curso al que se anota</h3>
        <div class='fila'>
            <div class="campo" style="width: 100%;">
                <label for="curso-alumno">Seleccionar Curso (cupo y lista de espera en tiempo real):</label>
                <select class="input-modify" name="id_curso" id="curso-alumno">
                    <option value="">-- Solo registrar datos personales (sin inscribir todavía) --</option>
                    <?php foreach ($cursosModal as $c): ?>
                        <?php
                            $cupo = (int) $c['cupo'];
                            $confirmados = (int) $c['confirmados'];
                            $enEspera = (int) $c['en_espera'];
                            $libres = max(0, $cupo - $confirmados);
                            $sinCupo = $libres <= 0;
                            $etiquetaCupo = $sinCupo
                                ? "SIN CUPO ($confirmados/$cupo) · Lista de espera ($enEspera)"
                                : "$libres vacante" . ($libres === 1 ? '' : 's') . " ($confirmados/$cupo)";
                        ?>
                        <option
                            value="<?= (int)$c['id_curso'] ?>"
                            data-nombre="<?= htmlspecialchars(mb_strtolower(trim($c['nombre_curso']))) ?>"
                            data-titulo="<?= htmlspecialchars($c['nombre_curso']) ?>"
                            data-turno="<?= htmlspecialchars($c['turno'] ?? '-') ?>"
                            data-libres="<?= $libres ?>"
                            data-cupo="<?= $cupo ?>"
                            data-confirmados="<?= $confirmados ?>"
                        >
                            <?= htmlspecialchars($c['nombre_curso']) ?> (Cód. <?= htmlspecialchars((string)$c['codigo']) ?>) — <?= htmlspecialchars($c['turno'] ?? '-') ?> — <?= $etiquetaCupo ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div id="aviso-cupo-modal" style="display:none; margin-top:8px; padding:10px 12px; border-radius:6px; font-size:0.9rem; background:rgba(245,158,11,0.14); border:1px solid #d97706; color:#92400e;"></div>
            </div>
        </div>

        <h3>Información Personal</h3>
        <div class='fila'>
            <div class="campo">
                <label for="nombre-alumno"> Nombre de Alumno: </label>
                <input class="input-modify" type="text" name="nombre" id="nombre-alumno" placeholder="Nombre" required>
            </div>
            <div class="campo">
                <label for="apellido-alumno"> Apellido de Alumno: </label>
                <input class="input-modify" type="text" name="apellido" id="apellido-alumno" placeholder="Apellido" required>
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="dni-alumno"> DNI de Alumno: </label>
                <input class="input-modify" type="number" id="dni-alumno" name="dni" placeholder="DNI" required>
            </div>

            <div class="campo">
                <label for="email-alumno"> Email de Alumno: </label>
                <input class="input-modify" type="email" id="email-alumno" name="email" placeholder="Email" required>
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="telefono-alumno"> Teléfono de Alumno: </label>
                <input class="input-modify" type="text" id="telefono-alumno" name="telefono" placeholder="Teléfono" required>
            </div>

            <div class="campo">
                <label for="fecha-alumno"> Fecha De Nacimiento: </label>
                <input class="input-modify" type="date" id="fecha-alumno" name="nacimiento" placeholder="Fecha de Nacimiento" required>
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="domicilio-alumno"> Domicilio: </label>
                <input class="input-modify" type="text" id="domicilio-alumno" name="domicilio" placeholder="Domicilio" required>
            </div>

            <div class="campo">
                <label for="localidad-alumno"> Localidad: </label>
                <input class="input-modify" type="text" id="localidad-alumno" name="localidad" placeholder="Localidad" required>
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="postal-alumno"> Código Postal: </label>
                <input class="input-modify" type="text" id="postal-alumno" name="postal" placeholder="Código Postal" required>
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="auto-alumno"> Modelo de Auto (si posee): </label>
                <input class="input-modify" type="text" id="auto-alumno" name="autos" placeholder="Modelo de Auto">
            </div>

            <div class="campo">
                <label for="patente-alumno"> Patente: </label>
                <input class="input-modify" type="text" id="patente-alumno" name="patente" placeholder="Patente">
            </div>
        </div>

        <div class='fila'>
            <div class="campo">
                <label for="observaciones-alumno"> Observaciones: </label>
                <textarea class="input-modify" name="observaciones" id="observaciones-alumno" placeholder="Observaciones"></textarea>
            </div>
        </div>

        <div class='form_bottom'>
            <input type="submit" value="Guardar" class="btn-submit">
        </div>
    </form>
    </div>
</div>

<script>
(function() {
    const select = document.getElementById('curso-alumno');
    const aviso = document.getElementById('aviso-cupo-modal');
    if (!select || !aviso) return;

    select.addEventListener('change', function() {
        const opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) {
            aviso.style.display = 'none';
            aviso.innerHTML = '';
            return;
        }

        const libres = parseInt(opt.dataset.libres || '0', 10);
        if (libres > 0) {
            aviso.style.display = 'none';
            aviso.innerHTML = '';
            return;
        }

        // Buscar el mismo curso en otro turno con vacantes
        const nombreActual = opt.dataset.nombre || '';
        const alternativas = [];
        for (const o of select.options) {
            if (!o.value || o === opt) continue;
            if ((o.dataset.nombre || '') === nombreActual && parseInt(o.dataset.libres || '0', 10) > 0) {
                alternativas.push(`${o.dataset.titulo} — Turno ${o.dataset.turno} (${o.dataset.libres} vacantes)`);
            }
        }

        let msg = `⚠️ <strong>Sin cupo disponible (${opt.dataset.confirmados}/${opt.dataset.cupo}).</strong> Si el alumno acepta, al guardar quedará anotado en <strong>LISTA DE ESPERA</strong> para avisarle si se libera una vacante.`;
        if (alternativas.length > 0) {
            msg += `<br>💡 <strong>Hay cupo en otro turno:</strong> ${alternativas.join(' · ')}`;
        }
        aviso.innerHTML = msg;
        aviso.style.display = 'block';
    });
})();
</script>
