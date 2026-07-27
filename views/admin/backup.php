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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'backup') {

    $fecha   = date('Y-m-d_H-i-s');
    $carpeta = __DIR__ . '/../../backups/';
    $archivo = $carpeta . 'backup_' . $fecha . '.sql';

    $mysqldump = 'C:\\xampp\\mysql\\bin\\mysqldump.exe';

    $comando = sprintf(
        '"%s" --user=%s --password=%s --host=%s --routines --triggers %s > %s 2>&1',
        $mysqldump,
        escapeshellarg('root'),
        escapeshellarg(''),
        escapeshellarg('localhost'),
        escapeshellarg('academisys'),
        escapeshellarg($archivo)
    );

    exec($comando, $output, $codigo);

    if ($codigo === 0 && file_exists($archivo) && filesize($archivo) > 0) {
        $mensaje  = '✅ Backup generado: backup_' . $fecha . '.sql (' . round(filesize($archivo)/1024, 2) . ' KB)';
        $tipo_msg = 'success';
    } else {
        $mensaje  = '❌ Error al generar el backup. Verificá que mysqldump esté disponible.';
        $tipo_msg = 'error';
    }
}

$carpeta_backups = __DIR__ . '/../../backups/';
$archivos = glob($carpeta_backups . '*.sql') ?: [];
rsort($archivos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Backups</title>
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
            <a href="historial.php">📋 Historial</a>
            <a href="backup.php" class="active">💾 Backups</a>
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
            <h1>💾 Estrategia de Backup</h1>
            <p>Respaldo lógico con mysqldump</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- BACKUP MANUAL -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:2rem;">
            <h3 style="margin-bottom:0.5rem; color:var(--text)">🔴 Backup Manual</h3>
            <p style="color:var(--text-muted); font-size:0.875rem; margin-bottom:1.5rem;">
                Genera un respaldo completo de la base de datos incluyendo Stored Procedures y Triggers.
            </p>
            <form method="POST">
                <input type="hidden" name="accion" value="backup">
                <button type="submit" class="btn btn-danger" style="padding:0.8rem 2rem; font-size:1rem;">
                    💾 Generar Backup Ahora
                </button>
            </form>
        </div>

        <!-- COMANDOS -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:2rem;">
            <h3 style="margin-bottom:1rem; color:var(--text)">⌨️ Comando mysqldump</h3>
            <p style="color:var(--text-muted); font-size:0.875rem; margin-bottom:1rem;">
                Para ejecutar desde CMD o Terminal:
            </p>
            <div style="background:rgba(0,0,0,0.4); border-radius:8px; padding:1rem; font-family:monospace; font-size:0.85rem; color:#6ee7b7; overflow-x:auto;">
                mysqldump -u root -p --routines --triggers academisys > backup_<?= date('Y-m-d') ?>.sql
            </div>

            <h3 style="margin:1.5rem 0 1rem; color:var(--text)">♻️ Restaurar Backup</h3>
            <div style="background:rgba(0,0,0,0.4); border-radius:8px; padding:1rem; font-family:monospace; font-size:0.85rem; color:#93c5fd; overflow-x:auto;">
                mysql -u root -p academisys &lt; backup_<?= date('Y-m-d') ?>.sql
            </div>
        </div>

        <!-- BACKUPS EXISTENTES -->
        <div class="table-container">
            <div class="table-header">
                <h3>📁 Backups generados</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($archivos) ?> archivos
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Archivo</th>
                        <th>Tamaño</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($archivos)): ?>
                        <tr>
                            <td colspan="3" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                No hay backups generados todavía.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($archivos as $arch): ?>
                        <tr>
                            <td style="font-family:monospace; font-size:0.875rem;">
                                <?= htmlspecialchars(basename($arch)) ?>
                            </td>
                            <td><?= round(filesize($arch)/1024, 2) ?> KB</td>
                            <td><?= date('d/m/Y H:i:s', filemtime($arch)) ?></td>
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