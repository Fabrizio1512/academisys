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
    "SELECT a.id_alumno, a.legajo, a.id_carrera
    FROM Alumno a WHERE a.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$alumno = $stmt->fetch();
$id_alumno = $alumno['id_alumno'] ?? 0;

$mensaje = '';
$tipo_msg = '';
$errores  = [];

// PROCESAR INSCRIPCIÓN 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_comision = (int)($_POST['id_comision'] ?? 0);

    if ($id_comision <= 0) {
        $errores[] = 'Seleccioná una comisión válida.';
    } else {

        // REGLA 1 — Control de cupo
        $stmt = $pdo->prepare(
            "SELECT vacantes_disponibles, cupo_maximo FROM Comision 
            WHERE id_comision = :id AND activa = 1"
        );
        $stmt->execute([':id' => $id_comision]);
        $comision = $stmt->fetch();

        if (!$comision) {
            $errores[] = '❌ La comisión no existe o no está activa.';
        } elseif ($comision['vacantes_disponibles'] <= 0) {
            $errores[] = '❌ Regla 1: Sin vacantes disponibles (cupo máximo: ' . $comision['cupo_maximo'] . ').';
        }

        // REGLA 2 — Correlativas
        if (empty($errores)) {
            $stmt = $pdo->prepare(
                "SELECT m.nombre AS materia_previa,
                        COALESCE(MAX(an.nota), 0) AS nota
                FROM Correlativa co
                JOIN Materia m ON co.id_materia_previa = m.id_materia
                LEFT JOIN Inscripcion i ON i.id_alumno = :id_alumno AND i.estado = 'activa'
                LEFT JOIN Comision cp ON cp.id_comision = i.id_comision 
                    AND cp.id_materia = co.id_materia_previa
                LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
                    AND an.estado = 'aprobado'
                WHERE co.id_materia = (
                    SELECT id_materia FROM Comision WHERE id_comision = :id_comision
                )
                GROUP BY co.id_materia_previa, m.nombre"
            );
            $stmt->execute([
                ':id_comision' => $id_comision,
                ':id_alumno'   => $id_alumno,
            ]);
            $correlativas = $stmt->fetchAll();

            foreach ($correlativas as $corr) {
                if ($corr['nota'] < 4) {
                    $errores[] = '❌ Correlativa: Necesitás aprobar "' . $corr['materia_previa'] . '" con nota ≥ 4. Tu nota actual: ' . $corr['nota'];
                }
            }
        }

        // REGLA 3 — Solapamiento horario
        if (empty($errores)) {
            $stmt = $pdo->prepare(
                "SELECT m.nombre AS materia, c2.dia_cursado, c2.horario_inicio, c2.horario_fin
                FROM Inscripcion i
                JOIN Comision c2 ON i.id_comision = c2.id_comision
                JOIN Materia m ON c2.id_materia = m.id_materia
                JOIN Comision c1 ON c1.id_comision = :id_comision
                WHERE i.id_alumno = :id_alumno
                AND i.estado = 'activa'
                AND c2.dia_cursado = c1.dia_cursado
                AND c2.horario_inicio < c1.horario_fin
                AND c2.horario_fin   > c1.horario_inicio"
            );
            $stmt->execute([':id_comision' => $id_comision, ':id_alumno' => $id_alumno]);
            $solapamiento = $stmt->fetch();

            if ($solapamiento) {
                $errores[] = '❌ Solapamiento: Ya tenés "' . $solapamiento['materia'] . '" el ' . $solapamiento['dia_cursado'] . ' en ese horario.';
            }
        }

        // EJECUCIÓN TRANSACCIONAL ACID 
        if (empty($errores)) {
            try {
                $pdo->beginTransaction();

                $pdo->prepare(
                    "INSERT INTO Inscripcion (id_alumno, id_comision, estado)
                    VALUES (:id_alumno, :id_comision, 'activa')"
                )->execute([':id_alumno' => $id_alumno, ':id_comision' => $id_comision]);

                $id_inscripcion = $pdo->lastInsertId();

                $pdo->prepare(
                    "UPDATE Comision 
                    SET vacantes_disponibles = vacantes_disponibles - 1
                    WHERE id_comision = :id"
                )->execute([':id' => $id_comision]);

                // Crear registro de nota pendiente
                $pdo->prepare(
                    "INSERT INTO Acta_Nota (id_inscripcion, nota, estado)
                    VALUES (:id_insc, NULL, 'pendiente')"
                )->execute([':id_insc' => $id_inscripcion]);

                $pdo->prepare(
                    "INSERT INTO Auditoria_Inscripcion (id_inscripcion, id_alumno, ip_origen, accion)
                    VALUES (:id_insc, :id_alumno, :ip, 'inscripcion_confirmada')"
                )->execute([
                    ':id_insc'   => $id_inscripcion,
                    ':id_alumno' => $id_alumno,
                    ':ip'        => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]);

                $pdo->commit();
                $mensaje  = '✅ Inscripción confirmada correctamente.';
                $tipo_msg = 'success';

            } catch (PDOException $e) {
                $pdo->rollBack();
                $mensaje  = '❌ Error crítico: ' . $e->getMessage();
                $tipo_msg = 'error';
            }
        }
    }
}

//  COMISIONES DISPONIBLES 
$disponibles = $pdo->prepare(
    "SELECT c.id_comision, m.nombre AS materia, m.id_materia,
            u.nombre AS docente_nombre, u.apellido AS docente_apellido,
            c.dia_cursado, c.horario_inicio, c.horario_fin,
            c.vacantes_disponibles, c.cupo_maximo,
            IF(i.id_inscripcion IS NOT NULL, 1, 0) AS ya_inscripto
    FROM Comision c
    JOIN Materia m ON c.id_materia = m.id_materia
    JOIN Docente d ON c.id_docente = d.id_docente
    JOIN Usuario u ON d.id_usuario = u.id_usuario
    LEFT JOIN Inscripcion i ON i.id_comision = c.id_comision 
        AND i.id_alumno = :id_alumno AND i.estado = 'activa'
    WHERE c.activa = 1
    ORDER BY m.nombre ASC"
);
$disponibles->execute([':id_alumno' => $id_alumno]);
$disponibles = $disponibles->fetchAll();

//  CORRELATIVAS POR MATERIA
$correlativas_por_materia = [];
$stmt_corr = $pdo->query(
    "SELECT co.id_materia, m.nombre AS previa
    FROM Correlativa co
    JOIN Materia m ON m.id_materia = co.id_materia_previa"
);
foreach ($stmt_corr->fetchAll() as $row) {
    $correlativas_por_materia[$row['id_materia']][] = $row['previa'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Inscripción a Materias</title>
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
            <a href="notas.php">📊 Mis Notas</a>
            <a href="inscripcion.php" class="active">➕ Inscribirse</a>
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
            <h1>➕ Inscripción a Materias</h1>
            <p>Legajo: <?= htmlspecialchars($alumno['legajo'] ?? '') ?></p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errores)): ?>
            <div class="alert alert-error">
                <?php foreach ($errores as $e): ?>
                    <div><?= htmlspecialchars($e) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <div class="table-header">
                <h3>Comisiones disponibles</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    <?= count($disponibles) ?> comisiones
                </span>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>Materia</th>
                        <th>Correlativas requeridas</th>
                        <th>Docente</th>
                        <th>Día / Horario</th>
                        <th>Vacantes</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($disponibles)): ?>
                        <tr>
                            <td colspan="6" style="text-align:center; color:var(--text-muted); font-style:italic;">
                                No hay comisiones disponibles.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($disponibles as $c): ?>
                        <tr>
                            <td><?= htmlspecialchars($c['materia']) ?></td>
                            <td>
                                <?php if (!empty($correlativas_por_materia[$c['id_materia']])): ?>
                                    <?php foreach ($correlativas_por_materia[$c['id_materia']] as $previa): ?>
                                        <span class="badge badge-warning" style="margin-bottom:2px; display:inline-block;">
                                            📋 <?= htmlspecialchars($previa) ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span style="color:var(--text-muted); font-size:0.8rem;">Sin correlativas</span>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($c['docente_nombre'] . ' ' . $c['docente_apellido']) ?></td>
                            <td><?= htmlspecialchars($c['dia_cursado']) ?> <?= substr($c['horario_inicio'],0,5) ?>-<?= substr($c['horario_fin'],0,5) ?></td>
                            <td>
                                <span class="badge <?= $c['vacantes_disponibles'] > 5 ? 'badge-success' : ($c['vacantes_disponibles'] > 0 ? 'badge-warning' : 'badge-danger') ?>">
                                    <?= $c['vacantes_disponibles'] ?>/<?= $c['cupo_maximo'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($c['ya_inscripto']): ?>
                                    <span class="badge badge-success">✅ Inscripto</span>
                                <?php elseif ($c['vacantes_disponibles'] <= 0): ?>
                                    <span class="badge badge-danger">Sin vacantes</span>
                                <?php else: ?>
                                    <form method="POST">
                                        <input type="hidden" name="id_comision" value="<?= $c['id_comision'] ?>">
                                        <button type="submit" class="btn btn-primary"
                                            onclick="return confirm('¿Inscribirse en <?= htmlspecialchars($c['materia']) ?>?')">
                                            Inscribirse
                                        </button>
                                    </form>
                                <?php endif; ?>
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