<?php
session_start();
require_once '../../config/db.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php"); exit;
}
if ($_SESSION['usuario_rol'] !== 'alumno') {
    http_response_code(403); die("<h1>403 — Acceso Denegado</h1>");
}
if (time() - $_SESSION['ultimo_acceso'] > 1800) {
    session_destroy();
    header("Location: ../login.php?motivo=timeout"); exit;
}
$_SESSION['ultimo_acceso'] = time();

//  DATOS DEL ALUMNO 
$stmt = $pdo->prepare(
    "SELECT a.id_alumno, a.legajo, a.fecha_nacimiento, c.nombre AS carrera
    FROM Alumno a
    JOIN Carrera c ON a.id_carrera = c.id_carrera
    JOIN Usuario u ON a.id_usuario = u.id_usuario
    WHERE u.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$alumno = $stmt->fetch();

//  NOTIFICACIONES DEL ALUMNO 
$stmt_notif = $pdo->prepare(
    "SELECT id_notificacion, mensaje, fecha_creacion
    FROM Notificacion
    WHERE id_alumno = :id_alumno AND leida = 0
    ORDER BY fecha_creacion DESC"
);
$stmt_notif->execute([':id_alumno' => $alumno['id_alumno'] ?? 0]);
$notificaciones = $stmt_notif->fetchAll();

//  MATERIAS E INSCRIPCIONES DEL ALUMNO 
$stmt2 = $pdo->prepare(
    "SELECT m.nombre AS materia, c.dia_cursado,
            c.horario_inicio, c.horario_fin,
            u.nombre AS docente_nombre, u.apellido AS docente_apellido,
            an.nota, an.estado AS estado_nota,
            i.fecha_inscripcion
    FROM Inscripcion i
    JOIN Comision c ON i.id_comision = c.id_comision
    JOIN Materia m ON c.id_materia = m.id_materia
    JOIN Docente d ON c.id_docente = d.id_docente
    JOIN Usuario u ON d.id_usuario = u.id_usuario
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    WHERE i.id_alumno = :id_alumno
    AND i.estado = 'activa'
    ORDER BY m.nombre ASC"
);
$stmt2->execute([':id_alumno' => $alumno['id_alumno'] ?? 0]);
$materias = $stmt2->fetchAll();

// PROMEDIO DEL ALUMNO 
$promedio = 0;
$con_nota = array_filter($materias, fn($m) => $m['nota'] !== null);
if (count($con_nota) > 0) {
    $promedio = round(array_sum(array_column($con_nota, 'nota')) / count($con_nota), 2);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Portal Alumno</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<div class="dashboard-layout">

    <aside class="sidebar">
        <div class="sidebar-logo">
            <h2>🎓 AcademiSys</h2>
            <p>Portal Alumno</p>
        </div>
        <nav class="sidebar-nav">
            <a href="plan_estudios.php">📖 Plan de Estudios</a>
            <a href="dashboard.php" class="active">📚 Mis Materias</a>
            <a href="notas.php">📊 Mis Notas</a>
            <a href="inscripcion.php">➕ Inscribirse</a>
            <a href="horario.php">🕐 Mi Horario</a>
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

        <!-- NOTIFICACIONES -->
        <?php if (!empty($notificaciones)): ?>
            <div style="margin-bottom:1.5rem;">
                <?php foreach ($notificaciones as $notif): ?>
                <div class="alert alert-error" style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;">
                    <div>
                        <strong>📢 Notificación</strong><br>
                        <?= htmlspecialchars($notif['mensaje']) ?>
                        <small style="color:var(--text-muted); display:block; margin-top:0.25rem;">
                            <?= $notif['fecha_creacion'] ?>
                        </small>
                    </div>
                    <form method="POST" action="../../ajax/marcar_leida.php" style="margin-left:1rem;">
                        <input type="hidden" name="id_notificacion" value="<?= $notif['id_notificacion'] ?>">
                        <button type="submit" class="btn btn-danger" style="white-space:nowrap;">
                            ✓ Marcar leída
                        </button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="dashboard-header">
            <h1>Mis Materias</h1>
            <p>Legajo: <?= htmlspecialchars($alumno['legajo'] ?? '') ?> — <?= htmlspecialchars($alumno['carrera'] ?? '') ?></p>
        </div>

        <!-- STATS DEL ALUMNO -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= count($materias) ?></div>
                <div class="stat-label">📚 Materias inscriptas</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= count(array_filter($materias, fn($m) => $m['estado_nota'] === 'aprobado')) ?></div>
                <div class="stat-label">✅ Aprobadas</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $promedio > 0 ? $promedio : '—' ?></div>
                <div class="stat-label">⭐ Promedio</div>
            </div>
        </div>

        <!-- TABLA DE MATERIAS -->
        <div class="table-container">
            <div class="table-header">
                <h3>Materias inscriptas</h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Día / Horario</th>
                        <th>Nota</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($materias)): ?>
                        <tr>
                            <td colspan="5" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                No tenés materias inscriptas.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($materias as $m): ?>
                        <tr>
                            <td><?= htmlspecialchars($m['materia']) ?></td>
                            <td><?= htmlspecialchars($m['docente_nombre'] . ' ' . $m['docente_apellido']) ?></td>
                            <td><?= htmlspecialchars($m['dia_cursado']) ?> <?= substr($m['horario_inicio'],0,5) ?>-<?= substr($m['horario_fin'],0,5) ?></td>
                            <td><?= $m['nota'] !== null ? $m['nota'] : '—' ?></td>
                            <td>
                                <?php
                                $badge = match($m['estado_nota']) {
                                    'aprobado'  => 'badge-success',
                                    'reprobado' => 'badge-danger',
                                    'pendiente' => 'badge-warning',
                                    default     => 'badge-primary'
                                };
                                ?>
                                <span class="badge <?= $badge ?>">
                                    <?= $m['estado_nota'] ?? 'pendiente' ?>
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
</body>
</html>