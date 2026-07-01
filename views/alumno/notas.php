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

// DATOS DEL ALUMNO 
$stmt = $pdo->prepare(
    "SELECT a.id_alumno, a.legajo, c.nombre AS carrera
    FROM Alumno a
    JOIN Carrera c ON a.id_carrera = c.id_carrera
    WHERE a.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$alumno = $stmt->fetch();

//  NOTAS DEL ALUMNO 
$stmt2 = $pdo->prepare(
    "SELECT m.nombre AS materia, an.nota, an.estado,
            an.fecha_carga, an.fecha_modificacion,
            ud.nombre AS docente_nombre, ud.apellido AS docente_apellido,
            c.anio_lectivo
    FROM Inscripcion i
    JOIN Comision c ON i.id_comision = c.id_comision
    JOIN Materia m ON c.id_materia = m.id_materia
    JOIN Docente d ON c.id_docente = d.id_docente
    JOIN Usuario ud ON ud.id_usuario = d.id_usuario
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    WHERE i.id_alumno = :id_alumno
    AND i.estado = 'activa'
    ORDER BY an.estado ASC, m.nombre ASC"
);
$stmt2->execute([':id_alumno' => $alumno['id_alumno'] ?? 0]);
$notas = $stmt2->fetchAll();

//  ESTADÍSTICAS 
$aprobadas  = count(array_filter($notas, fn($n) => $n['estado'] === 'aprobado'));
$reprobadas = count(array_filter($notas, fn($n) => $n['estado'] === 'reprobado'));
$pendientes = count(array_filter($notas, fn($n) => $n['estado'] === 'pendiente' || $n['nota'] === null));
$con_nota   = array_filter($notas, fn($n) => $n['nota'] !== null);
$promedio   = count($con_nota) > 0
    ? round(array_sum(array_column($con_nota, 'nota')) / count($con_nota), 2)
    : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Mis Notas</title>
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
            <a href="dashboard.php">📚 Mis Materias</a>
            <a href="notas.php" class="active">📊 Mis Notas</a>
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
        <div class="dashboard-header">
            <h1>📊 Mis Notas</h1>
            <p>Legajo: <?= htmlspecialchars($alumno['legajo'] ?? '') ?> — <?= htmlspecialchars($alumno['carrera'] ?? '') ?></p>
        </div>

        <!-- ESTADÍSTICAS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number" style="color:var(--success)"><?= $aprobadas ?></div>
                <div class="stat-label">✅ Aprobadas</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color:var(--danger)"><?= $reprobadas ?></div>
                <div class="stat-label">❌ Reprobadas</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color:var(--warning)"><?= $pendientes ?></div>
                <div class="stat-label">⏳ Pendientes</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $promedio > 0 ? $promedio : '—' ?></div>
                <div class="stat-label">⭐ Promedio general</div>
            </div>
        </div>

        <!-- TABLA DE NOTAS -->
        <div class="table-container">
            <div class="table-header">
                <h3>Historial de notas</h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Año</th>
                        <th>Nota</th>
                        <th>Estado</th>
                        <th>Fecha carga</th>
                        <th>Última modificación</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($notas)): ?>
                        <tr>
                            <td colspan="7" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                No tenés notas registradas.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($notas as $n): ?>
                        <tr>
                            <td><?= htmlspecialchars($n['materia']) ?></td>
                            <td><?= htmlspecialchars($n['docente_apellido'] . ', ' . $n['docente_nombre']) ?></td>
                            <td><?= $n['anio_lectivo'] ?></td>
                            <td>
                                <?php if ($n['nota'] !== null): ?>
                                    <strong style="font-size:1.1rem; color:<?= $n['nota'] >= 6 ? 'var(--success)' : ($n['nota'] >= 4 ? 'var(--warning)' : 'var(--danger)') ?>">
                                        <?= $n['nota'] ?>
                                    </strong>
                                <?php else: ?>
                                    <span style="color:var(--text-muted)">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= match($n['estado'] ?? '') {
                                    'aprobado'  => 'badge-success',
                                    'reprobado' => 'badge-danger',
                                    'pendiente' => 'badge-warning',
                                    default     => 'badge-primary'
                                } ?>">
                                    <?= $n['estado'] ?? 'pendiente' ?>
                                </span>
                            </td>
                            <td style="font-size:0.8rem; color:var(--text-muted)">
                                <?= $n['fecha_carga'] ? date('d/m/Y', strtotime($n['fecha_carga'])) : '—' ?>
                            </td>
                            <td style="font-size:0.8rem; color:var(--text-muted)">
                                <?= $n['fecha_modificacion'] ? date('d/m/Y H:i', strtotime($n['fecha_modificacion'])) : '—' ?>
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