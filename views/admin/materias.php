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
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'agregar') {
        $nombre = trim($_POST['nombre'] ?? '');
        $horas  = (int)($_POST['horas_semanales'] ?? 0);

        if (empty($nombre) || $horas <= 0) {
            $mensaje = 'Completá todos los campos.';
            $tipo_msg = 'error';
        } else {
            try {
                $pdo->prepare(
                    "INSERT INTO Materia (nombre, horas_semanales, id_carrera)
                     VALUES (:nombre, :horas, 1)"
                )->execute([':nombre' => $nombre, ':horas' => $horas]);
                $mensaje = '✅ Materia agregada correctamente.';
                $tipo_msg = 'success';
            } catch (PDOException $e) {
                $mensaje = '❌ Error: ' . $e->getMessage();
                $tipo_msg = 'error';
            }
        }
    }

    if ($accion === 'eliminar') {
        $id = (int)($_POST['id_materia'] ?? 0);
        try {
            $pdo->prepare("DELETE FROM Materia WHERE id_materia = :id")
                ->execute([':id' => $id]);
            $mensaje = '✅ Materia eliminada.';
            $tipo_msg = 'success';
        } catch (PDOException $e) {
            $mensaje = '❌ No se puede eliminar: tiene comisiones asociadas.';
            $tipo_msg = 'error';
        }
    }
}

$materias = $pdo->query(
    "SELECT m.id_materia, m.nombre, m.horas_semanales,
            COUNT(DISTINCT co.id_comision) AS comisiones
    FROM Materia m
    LEFT JOIN Comision co ON co.id_materia = m.id_materia
    GROUP BY m.id_materia
    ORDER BY m.nombre"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Materias</title>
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
            <a href="materias.php" class="active">📚 Materias</a>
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
            <h1>📚 Gestión de Materias</h1>
            <p>Alta y baja de materias — Licenciatura en Sistemas de Información</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- FORMULARIO AGREGAR -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:2rem;">
            <h3 style="margin-bottom:1.5rem; color:var(--text)">➕ Agregar materia</h3>
            <form method="POST" style="display:grid; grid-template-columns:2fr 1fr auto; gap:1rem; align-items:flex-end;">
                <input type="hidden" name="accion" value="agregar">
                <div class="form-group">
                    <label>Nombre de la materia</label>
                    <input type="text" name="nombre" class="form-control" placeholder="Ej: Base de Datos III" required>
                </div>
                <div class="form-group">
                    <label>Horas semanales</label>
                    <input type="number" name="horas_semanales" class="form-control" min="1" max="10" placeholder="4" required>
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary" style="padding:0.7rem 1.5rem;">
                        Agregar
                    </button>
                </div>
            </form>
        </div>

        <!-- TABLA DE MATERIAS -->
        <div class="table-container">
            <div class="table-header">
                <h3>Materias registradas</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($materias) ?> materias
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Hs. Semanales</th>
                        <th>Comisiones</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($materias as $m): ?>
                    <tr>
                        <td><?= htmlspecialchars($m['nombre']) ?></td>
                        <td style="text-align:center;">
                            <span class="badge badge-primary"><?= $m['horas_semanales'] ?>hs</span>
                        </td>
                        <td style="text-align:center;">
                            <span class="badge <?= $m['comisiones'] > 0 ? 'badge-success' : 'badge-warning' ?>">
                                <?= $m['comisiones'] ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($m['comisiones'] == 0): ?>
                            <form method="POST">
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id_materia" value="<?= $m['id_materia'] ?>">
                                <button type="submit" class="btn btn-danger"
                                    onclick="return confirm('¿Eliminar esta materia?')">
                                    Eliminar
                                </button>
                            </form>
                            <?php else: ?>
                                <span style="color:var(--text-muted); font-size:0.8rem;">Tiene comisiones</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</div>

<style>
.form-group label {
    display: block;
    margin-bottom: 0.4rem;
    font-size: 0.8rem;
    color: var(--text-muted);
}
.form-control {
    width: 100%;
    padding: 0.7rem 1rem;
    background: rgba(15,23,42,0.6);
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text);
    font-size: 0.875rem;
    outline: none;
    transition: all 0.3s ease;
}
.form-control:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(59,130,246,0.15);
}
</style>
</body>
</html>