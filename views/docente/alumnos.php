<?php
session_start();
require_once '../../config/db.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../login.php"); exit;
}
if ($_SESSION['usuario_rol'] !== 'docente') {
    http_response_code(403); die("<h1>403 — Acceso Denegado</h1>");
}
if (time() - $_SESSION['ultimo_acceso'] > 1800) {
    session_destroy();
    header("Location: ../login.php?motivo=timeout"); exit;
}
$_SESSION['ultimo_acceso'] = time();

// DATOS DEL DOCENTE 
$stmt = $pdo->prepare(
    "SELECT d.id_docente FROM Docente d WHERE d.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$docente = $stmt->fetch();
$id_docente = $docente['id_docente'] ?? 0;

// LLAMAR AL SP DE REPORTE 
$stmt2 = $pdo->prepare("CALL SP_ReporteDocente(:id_docente)");
$stmt2->execute([':id_docente' => $id_docente]);
$alumnos = $stmt2->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Mis Alumnos</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body>
<div class="dashboard-layout">

    <aside class="sidebar">
        <div class="sidebar-logo">
            <h2>🎓 AcademiSys</h2>
            <p>Portal Docente</p>
        </div>
        <nav class="sidebar-nav">
            <a href="dashboard.php">📊 Mis Comisiones</a>
            <a href="notas.php">📝 Cargar Notas</a>
            <a href="alumnos.php" class="active">👥 Mis Alumnos</a>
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
            <h1>👥 Mis Alumnos</h1>
            <p>Listado completo via Stored Procedure — SP_ReporteDocente</p>
        </div>

        <!-- BUSCADOR -->
        <div class="search-box" style="margin-bottom:1rem;">
            <span class="search-icon">🔍</span>
            <input
                type="text"
                placeholder="Buscar por nombre, DNI o materia..."
                oninput="filtrar(this.value)"
            >
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3>Alumnos a cargo</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($alumnos) ?> alumnos
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>DNI</th>
                        <th>Materia</th>
                        <th>Día / Horario</th>
                        <th>Nota</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody id="tabla-alumnos">
                    <?php if (empty($alumnos)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                No tenés alumnos asignados.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($alumnos as $a): ?>
                        <tr class="fila-alumno">
                            <td><?= htmlspecialchars($a['apellido'] . ', ' . $a['nombre']) ?></td>
                            <td><?= htmlspecialchars($a['dni']) ?></td>
                            <td><?= htmlspecialchars($a['materia']) ?></td>
                            <td><?= htmlspecialchars($a['dia_cursado']) ?> <?= substr($a['horario_inicio'],0,5) ?>-<?= substr($a['horario_fin'],0,5) ?></td>
                            <td><?= $a['nota'] ?? '—' ?></td>
                            <td>
                                <span class="badge <?= match($a['estado_nota'] ?? '') {
                                    'aprobado'  => 'badge-success',
                                    'reprobado' => 'badge-danger',
                                    'pendiente' => 'badge-warning',
                                    default     => 'badge-primary'
                                } ?>">
                                    <?= $a['estado_nota'] ?? 'sin nota' ?>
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

<script>
function filtrar(query) {
    query = query.toLowerCase();
    document.querySelectorAll('.fila-alumno').forEach(fila => {
        fila.style.display = fila.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}
</script>
</body>
</html>