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
    "SELECT d.id_docente FROM Docente d
    WHERE d.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$docente = $stmt->fetch();
$id_docente = $docente['id_docente'] ?? 0;

// COMISIÓN SELECCIONADA 
$id_comision = (int)($_GET['comision'] ?? 0);

// PROCESAR CARGA DE NOTA 
$mensaje = '';
$tipo_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_nota      = (int)($_POST['id_nota'] ?? 0);
    $id_insc      = (int)($_POST['id_inscripcion'] ?? 0);
    $nota         = (float)($_POST['nota'] ?? 0);
    $id_comision  = (int)($_POST['id_comision'] ?? 0);

    if ($nota < 0 || $nota > 10) {
        $mensaje = '❌ La nota debe estar entre 0 y 10.';
        $tipo_msg = 'error';
    } else {
        try {
            $estado = $nota >= 6 ? 'aprobado' : ($nota >= 4 ? 'pendiente' : 'reprobado');

            if ($id_nota > 0) {
                // UPDATE — el trigger de auditoría se dispara acá
                $pdo->prepare(
                    "UPDATE Acta_Nota 
                    SET nota = :nota, estado = :estado, fecha_modificacion = NOW()
                    WHERE id_nota = :id"
                )->execute([':nota' => $nota, ':estado' => $estado, ':id' => $id_nota]);
                $mensaje = '✅ Nota actualizada. Cambio registrado en historial.';
            } else {
                // INSERT nueva nota
                $pdo->prepare(
                    "INSERT INTO Acta_Nota (id_inscripcion, nota, estado)
                    VALUES (:id_insc, :nota, :estado)"
                )->execute([':id_insc' => $id_insc, ':nota' => $nota, ':estado' => $estado]);
                $mensaje = '✅ Nota cargada correctamente.';
            }
            $tipo_msg = 'success';
        } catch (PDOException $e) {
            $mensaje = '❌ Error: ' . $e->getMessage();
            $tipo_msg = 'error';
        }
    }
}

// COMISIONES DEL DOCENTE 
$comisiones = $pdo->prepare(
    "SELECT c.id_comision, m.nombre AS materia, c.dia_cursado
    FROM Comision c
    JOIN Materia m ON c.id_materia = m.id_materia
    WHERE c.id_docente = :id AND c.activa = 1"
);
$comisiones->execute([':id' => $id_docente]);
$comisiones = $comisiones->fetchAll();

// ALUMNOS DE LA COMISIÓN SELECCIONADA 
$alumnos = [];
if ($id_comision > 0) {
    $stmt = $pdo->prepare(
        "SELECT i.id_inscripcion, i.id_alumno,
                u.nombre, u.apellido, u.dni,
                an.id_nota, an.nota, an.estado AS estado_nota
        FROM Inscripcion i
        JOIN Alumno a ON i.id_alumno = a.id_alumno
        JOIN Usuario u ON a.id_usuario = u.id_usuario
        LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
        WHERE i.id_comision = :id_comision
        AND i.estado = 'activa'
        ORDER BY u.apellido ASC"
    );
    $stmt->execute([':id_comision' => $id_comision]);
    $alumnos = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Cargar Notas</title>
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
            <a href="notas.php" class="active">📝 Cargar Notas</a>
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
            <h1>📝 Cargar / Editar Notas</h1>
            <p>Seleccioná una comisión para ver y cargar notas</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- SELECTOR DE COMISIÓN -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:2rem;">
            <h3 style="margin-bottom:1rem; color:var(--text)">Seleccionar comisión</h3>
            <div style="display:flex; gap:1rem; flex-wrap:wrap;">
                <?php foreach ($comisiones as $c): ?>
                    <a href="notas.php?comision=<?= $c['id_comision'] ?>"
                    class="btn <?= $id_comision == $c['id_comision'] ? 'btn-primary' : 'btn-success' ?>">
                        <?= htmlspecialchars($c['materia']) ?> — <?= $c['dia_cursado'] ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- TABLA DE ALUMNOS Y NOTAS -->
        <?php if ($id_comision > 0): ?>
        <div class="table-container">
            <div class="table-header">
                <h3>Alumnos inscriptos — <?= count($alumnos) ?> alumnos</h3>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Alumno</th>
                        <th>DNI</th>
                        <th>Nota actual</th>
                        <th>Estado</th>
                        <th>Cargar / Editar nota</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($alumnos)): ?>
                        <tr>
                            <td colspan="5" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                Sin alumnos inscriptos en esta comisión.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($alumnos as $a): ?>
                        <tr>
                            <td><?= htmlspecialchars($a['apellido'] . ', ' . $a['nombre']) ?></td>
                            <td><?= htmlspecialchars($a['dni']) ?></td>
                            <td><?= $a['nota'] !== null ? $a['nota'] : '—' ?></td>
                            <td>
                                <?php if ($a['estado_nota']): ?>
                                <span class="badge <?= match($a['estado_nota']) {
                                    'aprobado'  => 'badge-success',
                                    'reprobado' => 'badge-danger',
                                    'pendiente' => 'badge-warning',
                                    default     => 'badge-primary'
                                } ?>">
                                    <?= $a['estado_nota'] ?>
                                </span>
                                <?php else: ?>
                                    <span class="badge badge-primary">sin nota</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" style="display:flex; gap:0.5rem; align-items:center;">
                                    <input type="hidden" name="id_inscripcion" value="<?= $a['id_inscripcion'] ?>">
                                    <input type="hidden" name="id_nota" value="<?= $a['id_nota'] ?? 0 ?>">
                                    <input type="hidden" name="id_comision" value="<?= $id_comision ?>">
                                    <input 
                                        type="number" 
                                        name="nota" 
                                        min="0" max="10" step="0.01"
                                        value="<?= $a['nota'] ?? '' ?>"
                                        placeholder="0-10"
                                        style="width:80px; padding:0.4rem 0.5rem; background:var(--surface-2);
                                            border:1px solid var(--border); border-radius:6px; 
                                            color:var(--text); outline:none;"
                                        required
                                    >
                                    <button type="submit" class="btn btn-primary">
                                        <?= $a['id_nota'] ? 'Actualizar' : 'Cargar' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </main>
</div>
</body>
</html>