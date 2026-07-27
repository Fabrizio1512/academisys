<?php
session_start();
require_once '../../config/db.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php"); exit;
}
if ($_SESSION['usuario_rol'] !== 'admin') {
    http_response_code(403); die("<h1>403 — Acceso Denegado</h1>");
}
if (time() - $_SESSION['ultimo_acceso'] > 1800) {
    session_destroy();
    header("Location: ../login.php?motivo=timeout"); exit;
}
$_SESSION['ultimo_acceso'] = time();

$mensaje = '';
$tipo_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? 'agregar';

    //  CREAR COMISIÓN 
    if ($accion === 'agregar') {
        $id_docente = (int)($_POST['id_docente'] ?? 0);
        $id_materia = (int)($_POST['id_materia'] ?? 0);
        $dia        = trim($_POST['dia_cursado'] ?? '');
        $h_inicio   = trim($_POST['horario_inicio'] ?? '');
        $h_fin      = trim($_POST['horario_fin'] ?? '');
        $cupo       = (int)($_POST['cupo_maximo'] ?? 30);

        if (!$id_docente || !$id_materia || empty($dia) || empty($h_inicio) || empty($h_fin)) {
            $mensaje = '❌ Completá todos los campos.';
            $tipo_msg = 'error';
        } else {
            try {
                $pdo->prepare(
                    "INSERT INTO Comision (id_materia, id_docente, anio_lectivo, cupo_maximo,
                            vacantes_disponibles, dia_cursado, horario_inicio, horario_fin, activa)
                    VALUES (:id_materia, :id_docente, 2026, :cupo1, :cupo2, :dia, :h_inicio, :h_fin, 1)"
                )->execute([
                    ':id_materia' => $id_materia,
                    ':id_docente' => $id_docente,
                    ':cupo1'      => $cupo,
                    ':cupo2'      => $cupo,
                    ':dia'        => $dia,
                    ':h_inicio'   => $h_inicio,
                    ':h_fin'      => $h_fin
                ]);
                $mensaje = '✅ Comisión creada correctamente.';
                $tipo_msg = 'success';
            } catch (PDOException $e) {
                $mensaje = '❌ Error: ' . $e->getMessage();
                $tipo_msg = 'error';
            }
        }
    }

    // EDITAR HORARIO 
    if ($accion === 'editar') {
        $id_comision = (int)($_POST['id_comision'] ?? 0);
        $dia         = trim($_POST['dia_cursado'] ?? '');
        $h_inicio    = trim($_POST['horario_inicio'] ?? '');
        $h_fin       = trim($_POST['horario_fin'] ?? '');
        $cupo        = (int)($_POST['cupo_maximo'] ?? 30);

        if (!$id_comision || empty($dia) || empty($h_inicio) || empty($h_fin)) {
            $mensaje = '❌ Completá todos los campos.';
            $tipo_msg = 'error';
        } else {
            try {
                $pdo->prepare(
                    "UPDATE Comision 
                    SET dia_cursado = :dia, horario_inicio = :h_inicio, 
                        horario_fin = :h_fin, cupo_maximo = :cupo
                    WHERE id_comision = :id"
                )->execute([
                    ':dia'      => $dia,
                    ':h_inicio' => $h_inicio,
                    ':h_fin'    => $h_fin,
                    ':cupo'     => $cupo,
                    ':id'       => $id_comision
                ]);
                $mensaje = '✅ Comisión actualizada correctamente.';
                $tipo_msg = 'success';
            } catch (PDOException $e) {
                $mensaje = '❌ Error: ' . $e->getMessage();
                $tipo_msg = 'error';
            }
        }
    }
}

$docentes = $pdo->query(
    "SELECT d.id_docente, u.nombre, u.apellido, u.email
    FROM Docente d
    JOIN Usuario u ON d.id_usuario = u.id_usuario
    WHERE u.activo = 1
    ORDER BY u.apellido ASC"
)->fetchAll();

$materias = $pdo->query(
    "SELECT m.id_materia, m.nombre, c.nombre AS carrera
    FROM Materia m
    JOIN Carrera c ON c.id_carrera = m.id_carrera
    ORDER BY c.nombre, m.nombre ASC"
)->fetchAll();

$comisiones = $pdo->query(
    "SELECT c.id_comision, u.nombre, u.apellido,
            m.nombre AS materia, c.dia_cursado,
            c.horario_inicio, c.horario_fin,
            c.cupo_maximo, c.vacantes_disponibles, c.activa,
            COUNT(i.id_inscripcion) AS inscriptos
    FROM Comision c
    JOIN Docente d ON d.id_docente = c.id_docente
    JOIN Usuario u ON u.id_usuario = d.id_usuario
    JOIN Materia m ON m.id_materia = c.id_materia
    LEFT JOIN Inscripcion i ON i.id_comision = c.id_comision AND i.estado = 'activa'
    GROUP BY c.id_comision
    ORDER BY c.activa DESC, u.apellido ASC"
)->fetchAll();

$docentes_js = json_encode(array_map(fn($d) => [
    'id'     => $d['id_docente'],
    'nombre' => $d['apellido'] . ', ' . $d['nombre'],
    'email'  => $d['email']
], $docentes));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Asignar Comisión</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .form-group label { display:block; margin-bottom:0.4rem; font-size:0.8rem; color:var(--text-muted); }
        .form-control { width:100%; padding:0.7rem 1rem; background:rgba(15,23,42,0.6); border:1px solid var(--border); border-radius:8px; color:var(--text); font-size:0.875rem; outline:none; transition:all 0.3s ease; }
        .form-control:focus { border-color:var(--primary); box-shadow:0 0 0 3px rgba(59,130,246,0.15); }
        #lista-docentes {
            display: none;
            position: fixed;
            z-index: 9999;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            max-height: 250px;
            overflow-y: auto;
            box-shadow: 0 8px 24px rgba(0,0,0,0.5);
        }
        .docente-opcion { padding:0.6rem 1rem; cursor:pointer; font-size:0.875rem; color:var(--text); border-bottom:1px solid var(--border); }
        .docente-opcion:last-child { border-bottom:none; }
        .docente-opcion:hover { background:rgba(59,130,246,0.15); }
        .edit-row { display:none; background:rgba(0,0,0,0.2); }
        .edit-row.abierto { display:table-row; }
        .edit-content { padding:1rem 1.5rem; }
    </style>
</head>
<body>
<div class="dashboard-layout">

    <aside class="sidebar">
        <div class="sidebar-logo">
            <h2>🎓 AcademiSys</h2>
            <p>Panel Administrador</p>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">📊 Dashboard</a>
            <a href="usuarios.php">👥 Usuarios</a>
            <a href="vistas.php">🔍 Vistas SQL</a>
            <a href="materias.php">📚 Materias</a>
            <a href="comisiones.php">🏫 Comisiones</a>
            <a href="asignar_comision.php" class="active">➕ Asignar Comisión</a>
            <a href="inscripciones.php">📝 Inscripciones</a>
            <a href="historial.php">📋 Historial</a>
            <a href="backup.php">💾 Backups</a>
            <a href="perfil.php">👤 Mi Perfil</a>
        </nav>
        <div class="sidebar-footer">
            <p style="color:var(--text-muted); font-size:0.8rem; margin-bottom:0.5rem">
                👤 <?= htmlspecialchars($_SESSION['usuario_nombre']) ?>
            </p>
            <a href="../logout.php">🚪 Cerrar Sesión</a>
        </div>
    </aside>

    <main class="dashboard-main">
        <div class="dashboard-header">
            <h1>➕ Asignar Comisión a Docente</h1>
            <p>Creá o editá comisiones del sistema</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>" style="margin-bottom:1.5rem;">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- Formulario para nueva comisión -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:2rem;">
            <h3 style="margin-bottom:1.5rem; color:var(--text)">Nueva comisión</h3>
            <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:1rem;">
                <input type="hidden" name="accion" value="agregar">

                <div class="form-group">
                    <label>Docente</label>
                    <input type="text" id="buscar-docente" class="form-control"
                        placeholder="Escribí apellido o nombre..."
                        autocomplete="off">
                    <input type="hidden" name="id_docente" id="id_docente_hidden">
                </div>

                <div class="form-group">
                    <label>Materia</label>
                    <select name="id_materia" class="form-control" required>
                        <option value="">Seleccionar...</option>
                        <?php foreach ($materias as $m): ?>
                            <option value="<?= $m['id_materia'] ?>"><?= htmlspecialchars($m['nombre'] . ' — ' . $m['carrera']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Día</label>
                    <select name="dia_cursado" class="form-control" required>
                        <option value="">Seleccionar...</option>
                        <option value="Lunes">Lunes</option>
                        <option value="Martes">Martes</option>
                        <option value="Miércoles">Miércoles</option>
                        <option value="Jueves">Jueves</option>
                        <option value="Viernes">Viernes</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Horario inicio</label>
                    <input type="time" name="horario_inicio" class="form-control" required>
                </div>

                <div class="form-group">
                    <label>Horario fin</label>
                    <input type="time" name="horario_fin" class="form-control" required>
                </div>

                <div class="form-group">
                    <label>Cupo máximo</label>
                    <input type="number" name="cupo_maximo" class="form-control" value="30" min="1" max="100" required>
                </div>

                <div class="form-group" style="display:flex; align-items:flex-end;">
                    <button type="submit" class="btn btn-primary" style="width:100%; padding:0.8rem;">
                        Crear Comisión
                    </button>
                </div>
            </form>
        </div>

        <div id="lista-docentes"></div>

        <!-- TABLA DE COMISIONES -->
        <div class="table-container">
            <div class="table-header">
                <h3>Todas las comisiones</h3>
                <span style="color:var(--text-muted); font-size:0.875rem"><?= count($comisiones) ?> comisiones</span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Docente</th>
                        <th>Materia</th>
                        <th>Día / Horario</th>
                        <th>Inscriptos</th>
                        <th>Vacantes</th>
                        <th>Estado</th>
                        <th>Editar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($comisiones as $c): ?>
                    <!-- FILA PRINCIPAL -->
                    <tr>
                        <td><?= htmlspecialchars($c['apellido'] . ', ' . $c['nombre']) ?></td>
                        <td><?= htmlspecialchars($c['materia']) ?></td>
                        <td><?= htmlspecialchars($c['dia_cursado']) ?> <?= substr($c['horario_inicio'],0,5) ?>-<?= substr($c['horario_fin'],0,5) ?></td>
                        <td style="text-align:center;"><span class="badge badge-primary"><?= $c['inscriptos'] ?></span></td>
                        <td style="text-align:center;">
                            <span class="badge <?= $c['vacantes_disponibles'] > 5 ? 'badge-success' : ($c['vacantes_disponibles'] > 0 ? 'badge-warning' : 'badge-danger') ?>">
                                <?= $c['vacantes_disponibles'] ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $c['activa'] ? 'badge-success' : 'badge-danger' ?>">
                                <?= $c['activa'] ? 'Activa' : 'Inactiva' ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn btn-primary" style="font-size:0.8rem; padding:0.3rem 0.7rem;"
                                    onclick="toggleEdit(<?= $c['id_comision'] ?>, '<?= $c['dia_cursado'] ?>', '<?= substr($c['horario_inicio'],0,5) ?>', '<?= substr($c['horario_fin'],0,5) ?>', <?= $c['cupo_maximo'] ?>)">
                                ✏️ Editar
                            </button>
                        </td>
                    </tr>

                    <!-- FILA DE EDICIÓN -->
                    <tr class="edit-row" id="edit-<?= $c['id_comision'] ?>">
                        <td colspan="7">
                            <div class="edit-content">
                                <form method="POST" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:1rem;">
                                    <input type="hidden" name="accion" value="editar">
                                    <input type="hidden" name="id_comision" value="<?= $c['id_comision'] ?>">

                                    <div class="form-group">
                                        <label>Día</label>
                                        <select name="dia_cursado" class="form-control" id="dia-<?= $c['id_comision'] ?>" required>
                                            <?php foreach (['Lunes','Martes','Miércoles','Jueves','Viernes'] as $dia): ?>
                                                <option value="<?= $dia ?>" <?= $c['dia_cursado'] === $dia ? 'selected' : '' ?>><?= $dia ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label>Horario inicio</label>
                                        <input type="time" name="horario_inicio" class="form-control"
                                            id="hinicio-<?= $c['id_comision'] ?>"
                                            value="<?= substr($c['horario_inicio'],0,5) ?>" required>
                                    </div>

                                    <div class="form-group">
                                        <label>Horario fin</label>
                                        <input type="time" name="horario_fin" class="form-control"
                                            id="hfin-<?= $c['id_comision'] ?>"
                                            value="<?= substr($c['horario_fin'],0,5) ?>" required>
                                    </div>

                                    <div class="form-group">
                                        <label>Cupo máximo</label>
                                        <input type="number" name="cupo_maximo" class="form-control"
                                            id="cupo-<?= $c['id_comision'] ?>"
                                            value="<?= $c['cupo_maximo'] ?>" min="1" max="100" required>
                                    </div>

                                    <div class="form-group" style="display:flex; align-items:flex-end; gap:0.5rem;">
                                        <button type="submit" class="btn btn-success" style="flex:1; padding:0.7rem;">
                                            Guardar
                                        </button>
                                        <button type="button" class="btn btn-danger" style="padding:0.7rem;"
                                                onclick="toggleEdit(<?= $c['id_comision'] ?>)">
                                            Cancelar
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<script>
const DOCENTES = <?= $docentes_js ?>;
const input    = document.getElementById('buscar-docente');
const lista    = document.getElementById('lista-docentes');
const hidden   = document.getElementById('id_docente_hidden');

input.addEventListener('input', function() {
    const query = this.value.toLowerCase().trim();
    if (query.length < 2) { lista.style.display = 'none'; hidden.value = ''; return; }

    const filtrados = DOCENTES.filter(d => d.nombre.toLowerCase().includes(query));
    if (filtrados.length === 0) { lista.style.display = 'none'; return; }

    lista.innerHTML = filtrados.map(d => `
        <div class="docente-opcion" data-id="${d.id}" data-nombre="${d.nombre}" onclick="seleccionarDocente(this)">
            ${d.nombre}
            <small style="color:var(--text-muted); display:block">${d.email}</small>
        </div>
    `).join('');

    const rect = input.getBoundingClientRect();
    lista.style.display = 'block';
    lista.style.top     = (rect.bottom + window.scrollY + 4) + 'px';
    lista.style.left    = rect.left + 'px';
    lista.style.width   = rect.width + 'px';
});

function seleccionarDocente(el) {
    input.value  = el.dataset.nombre;
    hidden.value = el.dataset.id;
    lista.style.display = 'none';
}

document.addEventListener('click', function(e) {
    if (e.target !== input && !lista.contains(e.target)) {
        lista.style.display = 'none';
    }
});

function toggleEdit(id) {
    const fila = document.getElementById('edit-' + id);
    fila.classList.toggle('abierto');
}
</script>
</body>
</html>