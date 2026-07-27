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

//  HISTORIAL DE CAMBIOS 
$historial = $pdo->query(
    "SELECT hc.id_historial, hc.nota_anterior, hc.nota_nueva, hc.fecha_cambio,
            ua.nombre AS alumno_nombre, ua.apellido AS alumno_apellido, ua.dni,
            m.nombre AS materia,
            ud.nombre AS docente_nombre, ud.apellido AS docente_apellido
    FROM Historial_Cambios hc
    JOIN Inscripcion i ON i.id_inscripcion = hc.id_inscripcion
    JOIN Alumno a ON a.id_alumno = i.id_alumno
    JOIN Usuario ua ON ua.id_usuario = a.id_usuario
    JOIN Comision c ON c.id_comision = i.id_comision
    JOIN Materia m ON m.id_materia = c.id_materia
    JOIN Docente d ON d.id_docente = c.id_docente
    JOIN Usuario ud ON ud.id_usuario = d.id_usuario
    ORDER BY hc.fecha_cambio DESC
    LIMIT 200"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Historial de Cambios</title>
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
            <a href="inscripciones.php">📝 Inscripciones</a>
            <a href="historial.php" class="active">📋 Historial</a>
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
            <h1>📋 Historial de Cambios</h1>
            <p>Registro automático de modificaciones de notas</p>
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
                <h3>Auditoría de notas</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($historial) ?> registros
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Alumno</th>
                        <th>DNI</th>
                        <th>Materia</th>
                        <th>Docente</th>
                        <th>Nota anterior</th>
                        <th>Nota nueva</th>
                        <th>Variación</th>
                        <th>Fecha cambio</th>
                    </tr>
                </thead>
                <tbody id="tabla-historial">
                    <?php if (empty($historial)): ?>
                        <tr>
                            <td colspan="9" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                Sin cambios registrados todavía.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($historial as $h): ?>
                        <?php
                            $variacion = $h['nota_nueva'] - ($h['nota_anterior'] ?? 0);
                            $color_var = $variacion > 0 ? 'var(--success)' : ($variacion < 0 ? 'var(--danger)' : 'var(--text-muted)');
                            $signo = $variacion > 0 ? '+' : '';
                        ?>
                        <tr class="fila-historial">
                            <td style="color:var(--text-muted); font-size:0.8rem"><?= $h['id_historial'] ?></td>
                            <td><?= htmlspecialchars($h['alumno_apellido'] . ', ' . $h['alumno_nombre']) ?></td>
                            <td><?= htmlspecialchars($h['dni']) ?></td>
                            <td><?= htmlspecialchars($h['materia']) ?></td>
                            <td><?= htmlspecialchars($h['docente_apellido'] . ', ' . $h['docente_nombre']) ?></td>
                            <td style="text-align:center;">
                                <span class="badge badge-danger"><?= $h['nota_anterior'] ?? '—' ?></span>
                            </td>
                            <td style="text-align:center;">
                                <span class="badge badge-success"><?= $h['nota_nueva'] ?></span>
                            </td>
                            <td style="text-align:center; font-weight:600; color:<?= $color_var ?>">
                                <?= $signo . round($variacion, 2) ?>
                            </td>
                            <td style="font-size:0.8rem; color:var(--text-muted)">
                                <?= date('d/m/Y H:i:s', strtotime($h['fecha_cambio'])) ?>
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