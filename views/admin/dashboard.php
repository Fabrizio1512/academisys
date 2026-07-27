<?php
session_start();
require_once '../../config/db.php';
require_once '../../controllers/AdminController.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../../views/login.php"); exit;
}
if ($_SESSION['usuario_rol'] !== 'admin') {
    http_response_code(403); die("<h1>403 — Acceso Denegado</h1>");
}
if (time() - $_SESSION['ultimo_acceso'] > 1800) {
    session_destroy();
    header("Location: ../../views/login.php?motivo=timeout"); exit;
}
$_SESSION['ultimo_acceso'] = time();

// USAR EL CONTROLADOR 
$controller = new AdminController($pdo);
$datos      = $controller->dashboard();
$stats      = $datos['stats'];
$ultimos    = $datos['ultimos'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Panel Admin</title>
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
            <a href="dashboard.php" class="active">📊 Dashboard</a>
            <a href="usuarios.php">👥 Usuarios</a>
            <a href="vistas.php">🔍 Vistas SQL</a>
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
            <h1>Panel de Administración</h1>
            <p>Bienvenido, <?= htmlspecialchars($_SESSION['usuario_nombre']) ?>. Hoy es <?= date('d/m/Y') ?></p>
        </div>

        <!-- ESTADÍSTICAS -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= $stats['usuarios'] ?></div>
                <div class="stat-label">👥 Usuarios activos</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['alumnos'] ?></div>
                <div class="stat-label">🎓 Alumnos</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['docentes'] ?></div>
                <div class="stat-label">👨‍🏫 Docentes</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['materias'] ?></div>
                <div class="stat-label">📚 Materias</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['comisiones'] ?></div>
                <div class="stat-label">🏫 Comisiones activas</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $stats['inscripciones'] ?></div>
                <div class="stat-label">📝 Inscripciones</div>
            </div>
        </div>

        <!-- ÚLTIMOS USUARIOS -->
        <div class="table-container">
            <div class="table-header">
                <h3>Últimos usuarios registrados</h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Email</th>
                        <th>Rol</th>
                        <th>Fecha registro</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ultimos as $u): ?>
                    <tr>
                        <td><?= htmlspecialchars($u['nombre'] . ' ' . $u['apellido']) ?></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td>
                            <span class="badge <?= $u['rol'] === 'admin' ? 'badge-danger' : ($u['rol'] === 'docente' ? 'badge-warning' : 'badge-primary') ?>">
                                <?= $u['rol'] ?>
                            </span>
                        </td>
                        <td><?= $u['fecha_registro'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>
</body>
</html>