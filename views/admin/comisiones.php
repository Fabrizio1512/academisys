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

// DOCENTES CON SUS ALUMNOS
$docentes = $pdo->query(
    "SELECT u.nombre, u.apellido, u.email, u.activo,
            d.titulo, d.id_docente,
            COUNT(DISTINCT i.id_alumno) AS total_alumnos,
            COUNT(DISTINCT c.id_comision) AS total_comisiones,
            GROUP_CONCAT(DISTINCT m.nombre ORDER BY m.nombre SEPARATOR ', ') AS materias
    FROM Docente d
    JOIN Usuario u ON d.id_usuario = u.id_usuario
    LEFT JOIN Comision c ON c.id_docente = d.id_docente AND c.activa = 1
    LEFT JOIN Inscripcion i ON i.id_comision = c.id_comision AND i.estado = 'activa'
    LEFT JOIN Materia m ON c.id_materia = m.id_materia
    GROUP BY d.id_docente
    ORDER BY total_alumnos DESC"
)->fetchAll();

//  ALUMNOS POR DOCENTE 
$alumnos_por_docente = [];
$stmt_al = $pdo->query(
    "SELECT d.id_docente,
            ua.nombre, ua.apellido, ua.email, ua.dni,
            m.nombre AS materia, c.dia_cursado,
            c.horario_inicio, c.horario_fin,
            an.nota, an.estado AS estado_nota
    FROM Docente d
    JOIN Comision c ON c.id_docente = d.id_docente AND c.activa = 1
    JOIN Materia m ON c.id_materia = m.id_materia
    JOIN Inscripcion i ON i.id_comision = c.id_comision AND i.estado = 'activa'
    JOIN Alumno a ON a.id_alumno = i.id_alumno
    JOIN Usuario ua ON ua.id_usuario = a.id_usuario
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    ORDER BY ua.apellido ASC"
);
foreach ($stmt_al->fetchAll() as $row) {
    $alumnos_por_docente[$row['id_docente']][] = $row;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Comisiones</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .expand-row { display: none; background: rgba(0,0,0,0.2); }
        .expand-row.abierto { display: table-row; }
        .expand-content { padding: 1rem 1.5rem; }
        .expand-content table { margin-top: 0.5rem; }
        .expand-content thead th { background: rgba(0,0,0,0.3); }
        .btn-expand { background: none; border: 1px solid var(--border); color: var(--text-muted); 
                    padding: 0.3rem 0.7rem; border-radius: 6px; cursor: pointer; font-size: 0.8rem; }
        .btn-expand:hover { border-color: var(--primary); color: var(--primary); }
        .search-alumnos { width: 100%; padding: 0.5rem 0.75rem; margin-bottom: 0.75rem;
                        background: rgba(15,23,42,0.6); border: 1px solid var(--border);
                        border-radius: 6px; color: var(--text); outline: none; font-size: 0.875rem; }
        .search-alumnos:focus { border-color: var(--primary); }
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
            <a href="comisiones.php" class="active">🏫 Comisiones</a>
            <a href="asignar_comision.php">➕ Asignar Comisión</a>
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
            <h1>🏫 Comisiones por Docente</h1>
            <p>Vista global de docentes, sus comisiones y alumnos a cargo</p>
        </div>

        <!-- BUSCADOR GLOBAL -->
        <div class="search-box" style="margin-bottom:1rem;">
            <span class="search-icon">🔍</span>
            <input
                type="text"
                placeholder="Buscar docente por nombre o email..."
                oninput="filtrarDocentes(this.value)"
                id="buscador-docente"
            >
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3>Docentes activos</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($docentes) ?> docentes
                </span>
            </div>
            <table id="tabla-docentes">
                <thead>
                    <tr>
                        <th>Docente</th>
                        <th>Título</th>
                        <th>Materias</th>
                        <th>Comisiones</th>
                        <th>Alumnos</th>
                        <th>Estado</th>
                        <th>Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($docentes as $d): ?>
                    <!-- FILA PRINCIPAL -->
                    <tr class="fila-docente">
                        <td>
                            <strong><?= htmlspecialchars($d['apellido'] . ', ' . $d['nombre']) ?></strong>
                            <small style="display:block; color:var(--text-muted)"><?= htmlspecialchars($d['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($d['titulo'] ?? '—') ?></td>
                        <td><small><?= htmlspecialchars($d['materias'] ?? '—') ?></small></td>
                        <td style="text-align:center;">
                            <span class="badge badge-primary"><?= $d['total_comisiones'] ?></span>
                        </td>
                        <td style="text-align:center;">
                            <span class="badge <?= $d['total_alumnos'] > 0 ? 'badge-success' : 'badge-warning' ?>">
                                <?= $d['total_alumnos'] ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $d['activo'] ? 'badge-success' : 'badge-danger' ?>">
                                <?= $d['activo'] ? 'Activo' : 'Baja' ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($d['total_alumnos'] > 0): ?>
                            <button class="btn-expand" onclick="toggleAlumnos(<?= $d['id_docente'] ?>, this)">
                                ▼ Ver alumnos
                            </button>
                            <?php else: ?>
                                <span style="color:var(--text-muted); font-size:0.8rem;">Sin alumnos</span>
                            <?php endif; ?>
                        </td>
                    </tr>

                    <!-- FILA EXPANDIDA -->
                    <tr class="expand-row" id="expand-<?= $d['id_docente'] ?>">
                        <td colspan="7">
                            <div class="expand-content">
                                <input 
                                    type="text" 
                                    class="search-alumnos"
                                    placeholder="🔍 Buscar alumno por nombre, DNI o materia..."
                                    oninput="filtrarAlumnos(this, <?= $d['id_docente'] ?>)"
                                >
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Alumno</th>
                                            <th>DNI</th>
                                            <th>Email</th>
                                            <th>Materia</th>
                                            <th>Día / Horario</th>
                                            <th>Nota</th>
                                            <th>Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody id="alumnos-<?= $d['id_docente'] ?>">
                                        <?php if (!empty($alumnos_por_docente[$d['id_docente']])): ?>
                                            <?php foreach ($alumnos_por_docente[$d['id_docente']] as $al): ?>
                                            <tr class="fila-alumno">
                                                <td><?= htmlspecialchars($al['apellido'] . ', ' . $al['nombre']) ?></td>
                                                <td><?= htmlspecialchars($al['dni']) ?></td>
                                                <td><?= htmlspecialchars($al['email']) ?></td>
                                                <td><?= htmlspecialchars($al['materia']) ?></td>
                                                <td><?= htmlspecialchars($al['dia_cursado']) ?> <?= substr($al['horario_inicio'],0,5) ?>-<?= substr($al['horario_fin'],0,5) ?></td>
                                                <td><?= $al['nota'] ?? '—' ?></td>
                                                <td>
                                                    <span class="badge <?= match($al['estado_nota'] ?? '') {
                                                        'aprobado'  => 'badge-success',
                                                        'reprobado' => 'badge-danger',
                                                        'pendiente' => 'badge-warning',
                                                        default     => 'badge-primary'
                                                    } ?>">
                                                        <?= $al['estado_nota'] ?? 'sin nota' ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr><td colspan="7" style="text-align:center; color:var(--text-muted);">Sin alumnos.</td></tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<script src="../../assets/js/main.js"></script>


</body>
</html>