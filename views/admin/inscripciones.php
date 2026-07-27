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

//  LISTAR INSCRIPCIONES 
$inscripciones = $pdo->query(
    "SELECT i.id_inscripcion, i.fecha_inscripcion, i.estado,
            ua.nombre AS alumno_nombre, ua.apellido AS alumno_apellido, ua.dni,
            m.nombre AS materia,
            ud.nombre AS docente_nombre, ud.apellido AS docente_apellido,
            c.dia_cursado, c.horario_inicio, c.horario_fin,
            an.nota, an.estado AS estado_nota
    FROM Inscripcion i
    JOIN Alumno a ON a.id_alumno = i.id_alumno
    JOIN Usuario ua ON ua.id_usuario = a.id_usuario
    JOIN Comision c ON c.id_comision = i.id_comision
    JOIN Materia m ON m.id_materia = c.id_materia
    JOIN Docente d ON d.id_docente = c.id_docente
    JOIN Usuario ud ON ud.id_usuario = d.id_usuario
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    ORDER BY i.fecha_inscripcion DESC
    LIMIT 200"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Inscripciones</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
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
            <a href="asignar_comision.php">➕ Asignar Comisión</a>
            <a href="inscripciones.php" class="active">📝 Inscripciones</a>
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
            <h1>📝 Inscripciones</h1>
            <p>Vista global de todas las inscripciones del sistema</p>
        </div>

        <!-- BUSCADOR -->
        <div class="search-box" style="margin-bottom:1rem;">
            <span class="search-icon">🔍</span>
            <input
                type="text"
                placeholder="Buscar por alumno, materia o docente..."
                oninput="filtrar(this.value)"
            >
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3>Todas las inscripciones</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($inscripciones) ?> registros
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>DNI</th>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Día / Horario</th>
                        <th>Nota</th>
                        <th>Estado nota</th>
                        <th>Estado insc.</th>
                    </tr>
                </thead>
                <tbody id="tabla-inscripciones">
                    <?php if (empty($inscripciones)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                Sin inscripciones.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($inscripciones as $i): ?>
                        <tr class="fila-insc">
                            <td><?= htmlspecialchars($i['alumno_apellido'] . ', ' . $i['alumno_nombre']) ?></td>
                            <td><?= htmlspecialchars($i['dni']) ?></td>
                            <td><?= htmlspecialchars($i['materia']) ?></td>
                            <td><?= htmlspecialchars($i['docente_apellido'] . ', ' . $i['docente_nombre']) ?></td>
                            <td><?= htmlspecialchars($i['dia_cursado']) ?> <?= substr($i['horario_inicio'],0,5) ?>-<?= substr($i['horario_fin'],0,5) ?></td>
                            <td><?= $i['nota'] ?? '—' ?></td>
                            <td>
                                <span class="badge <?= match($i['estado_nota'] ?? '') {
                                    'aprobado'  => 'badge-success',
                                    'reprobado' => 'badge-danger',
                                    'pendiente' => 'badge-warning',
                                    default     => 'badge-primary'
                                } ?>">
                                    <?= $i['estado_nota'] ?? 'sin nota' ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $i['estado'] === 'activa' ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $i['estado'] ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<script src="../../assets/js/main.js"></script>


</body>
</html>