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

// ─── CONSULTAR VISTAS ─────────────────────────────────
$alumnos_carrera = $pdo->query(
    "SELECT * FROM Vista_Alumnos_Carrera"
)->fetchAll();

$inscripciones = $pdo->query(
    "SELECT * FROM Vista_Inscripciones"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Vistas SQL</title>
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
            <a href="vistas.php" class="active">🔍 Vistas SQL</a>
            <a href="materias.php">📚 Materias</a>
            <a href="comisiones.php">🏫 Comisiones</a>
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
            <h1>🔍 Vistas SQL</h1>
            <p>Consultas guardadas en la base de datos como objetos reutilizables</p>
        </div>

        <!-- VISTA 1: ALUMNOS POR CARRERA -->
        <div class="table-container" style="margin-bottom:2rem;">
            <div class="table-header">
                <h3>Vista_Alumnos_Carrera</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($alumnos_carrera) ?> registros
                </span>
            </div>

            <!-- BUSCADOR -->
            <div class="search-box" style="margin:1rem;">
                <span class="search-icon">🔍</span>
                <input type="text" placeholder="Buscar por nombre, DNI o carrera..."
                    oninput="filtrarVista(this.value, 'fila-vista1')">
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Carrera</th>
                        <th>Nombre</th>
                        <th>Apellido</th>
                        <th>DNI</th>
                        <th>Email</th>
                        <th>Legajo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alumnos_carrera as $a): ?>
                    <tr class="fila-vista1">
                        <td><span class="badge badge-primary"><?= htmlspecialchars($a['carrera']) ?></span></td>
                        <td><?= htmlspecialchars($a['nombre']) ?></td>
                        <td><?= htmlspecialchars($a['apellido']) ?></td>
                        <td><?= htmlspecialchars($a['dni']) ?></td>
                        <td><?= htmlspecialchars($a['email']) ?></td>
                        <td><?= htmlspecialchars($a['legajo']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- VISTA 2: INSCRIPCIONES -->
        <div class="table-container">
            <div class="table-header">
                <h3>Vista_Inscripciones</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($inscripciones) ?> registros
                </span>
            </div>

            <!-- BUSCADOR -->
            <div class="search-box" style="margin:1rem;">
                <span class="search-icon">🔍</span>
                <input type="text" placeholder="Buscar por nombre o materia..."
                    oninput="filtrarVista(this.value, 'fila-vista2')">
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Apellido</th>
                        <th>Materia</th>
                        <th>Día</th>
                        <th>Nota</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inscripciones as $i): ?>
                    <tr class="fila-vista2">
                        <td><?= htmlspecialchars($i['nombre']) ?></td>
                        <td><?= htmlspecialchars($i['apellido']) ?></td>
                        <td><?= htmlspecialchars($i['materia']) ?></td>
                        <td><?= htmlspecialchars($i['dia_cursado']) ?></td>
                        <td><?= $i['nota'] ?? '—' ?></td>
                        <td>
                            <span class="badge <?= match($i['estado'] ?? '') {
                                'aprobado'  => 'badge-success',
                                'reprobado' => 'badge-danger',
                                'pendiente' => 'badge-warning',
                                default     => 'badge-primary'
                            } ?>">
                                <?= $i['estado'] ?? 'pendiente' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<script>
function filtrarVista(query, clase) {
    query = query.toLowerCase();
    document.querySelectorAll('.' + clase).forEach(fila => {
        fila.style.display = fila.textContent.toLowerCase().includes(query) ? '' : 'none';
    });
}
</script>
</body>
</html>