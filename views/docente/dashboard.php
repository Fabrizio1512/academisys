<?php
session_start();
require_once '../../config/db.php';

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../../views/login.php");
    exit;
}

if ($_SESSION['usuario_rol'] !== 'docente') {
    http_response_code(403);
    die("<h1>403 — Acceso Denegado</h1>");
}

if (time() - $_SESSION['ultimo_acceso'] > 1800) {
    session_destroy();
    header("Location: ../../views/login.php?motivo=timeout");
    exit;
}
$_SESSION['ultimo_acceso'] = time();

// DATOS DEL DOCENTE 
$stmt = $pdo->prepare(
    "SELECT d.id_docente, d.titulo
    FROM Docente d
    JOIN Usuario u ON d.id_usuario = u.id_usuario
    WHERE u.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$docente = $stmt->fetch();

// COMISIONES DEL DOCENTE 
$stmt2 = $pdo->prepare(
    "SELECT c.id_comision, m.nombre AS materia, c.anio_lectivo,
            c.dia_cursado, c.horario_inicio, c.horario_fin,
            c.cupo_maximo, c.vacantes_disponibles,
            COUNT(i.id_inscripcion) AS inscriptos
    FROM Comision c
    JOIN Materia m ON c.id_materia = m.id_materia
    LEFT JOIN Inscripcion i ON c.id_comision = i.id_comision AND i.estado = 'activa'
    WHERE c.id_docente = :id_docente
    AND c.activa = 1
    GROUP BY c.id_comision"
);
$stmt2->execute([':id_docente' => $docente['id_docente'] ?? 0]);
$comisiones = $stmt2->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Portal Docente</title>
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
            <a href="dashboard.php" class="active">📊 Mis Comisiones</a>
            <a href="notas.php">📝 Cargar Notas</a>
            <a href="alumnos.php">👥 Mis Alumnos</a>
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
            <h1>Mis Comisiones</h1>
            <p><?= htmlspecialchars($docente['titulo'] ?? '') ?> — <?= date('d/m/Y') ?></p>
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3>Comisiones asignadas — <?= date('Y') ?></h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Día</th>
                        <th>Horario</th>
                        <th>Inscriptos</th>
                        <th>Cupo</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($comisiones)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                Sin comisiones asignadas.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($comisiones as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['materia']) ?></td>
                            <td><?= htmlspecialchars($c['dia_cursado']) ?></td>
                            <td><?= substr($c['horario_inicio'],0,5) ?> - <?= substr($c['horario_fin'],0,5) ?></td>
                            <td><?= $c['inscriptos'] ?></td>
                            <td>
                                <span class="badge <?= $c['vacantes_disponibles'] > 5 ? 'badge-success' : 'badge-danger' ?>">
                                    <?= $c['vacantes_disponibles'] ?> vacantes
                                </span>
                            </td>
                            <td>
                                <a href="notas.php?comision=<?= $c['id_comision'] ?>" class="btn btn-primary">
                                    Ver notas
                                </a>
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