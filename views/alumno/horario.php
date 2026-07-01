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

//  DATOS DEL ALUMNO 
$stmt = $pdo->prepare(
    "SELECT a.id_alumno, a.legajo FROM Alumno a WHERE a.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$alumno = $stmt->fetch();

// HORARIO DEL ALUMNO 
$stmt2 = $pdo->prepare(
    "SELECT m.nombre AS materia,
            c.dia_cursado, c.horario_inicio, c.horario_fin,
            ud.nombre AS docente_nombre, ud.apellido AS docente_apellido,
            an.nota, an.estado AS estado_nota
    FROM Inscripcion i
    JOIN Comision c ON i.id_comision = c.id_comision
    JOIN Materia m ON c.id_materia = m.id_materia
    JOIN Docente d ON c.id_docente = d.id_docente
    JOIN Usuario ud ON ud.id_usuario = d.id_usuario
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    WHERE i.id_alumno = :id_alumno
    AND i.estado = 'activa'
    ORDER BY FIELD(c.dia_cursado, 'Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'), c.horario_inicio"
);
$stmt2->execute([':id_alumno' => $alumno['id_alumno'] ?? 0]);
$clases = $stmt2->fetchAll();

// ORGANIZAR POR DÍA 
$dias = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes'];
$horario = [];
foreach ($dias as $dia) {
    $horario[$dia] = array_filter($clases, fn($c) => $c['dia_cursado'] === $dia);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Mi Horario</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .horario-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1.5rem;
        }
        .dia-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
        }
        .dia-header {
            padding: 0.75rem 1rem;
            background: rgba(59,130,246,0.1);
            border-bottom: 1px solid var(--border);
            font-weight: 600;
            color: var(--primary);
            font-size: 0.9rem;
        }
        .dia-body { padding: 0.75rem; }
        .clase-item {
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 0.75rem;
            margin-bottom: 0.5rem;
        }
        .clase-item:last-child { margin-bottom: 0; }
        .clase-materia {
            font-weight: 600;
            color: var(--text);
            font-size: 0.875rem;
            margin-bottom: 0.25rem;
        }
        .clase-horario {
            font-size: 0.8rem;
            color: var(--primary);
            margin-bottom: 0.25rem;
        }
        .clase-docente {
            font-size: 0.75rem;
            color: var(--text-muted);
        }
        .dia-vacio {
            padding: 1rem;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.8rem;
            font-style: italic;
        }
    </style>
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
            <a href="inscripcion.php">➕ Inscribirse</a>
            <a href="horario.php" class="active">🕐 Mi Horario</a>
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
            <h1>🕐 Mi Horario</h1>
            <p>Legajo: <?= htmlspecialchars($alumno['legajo'] ?? '') ?> — Ciclo lectivo <?= date('Y') ?></p>
        </div>

        <?php if (empty($clases)): ?>
            <div class="alert alert-error">
                No tenés materias inscriptas todavía. <a href="inscripcion.php" style="color:var(--primary)">Inscribite aquí</a>.
            </div>
        <?php else: ?>
            <div class="horario-grid">
                <?php foreach ($dias as $dia): ?>
                <div class="dia-card">
                    <div class="dia-header">📅 <?= $dia ?></div>
                    <div class="dia-body">
                        <?php if (empty($horario[$dia])): ?>
                            <div class="dia-vacio">Sin clases</div>
                        <?php else: ?>
                            <?php foreach ($horario[$dia] as $c): ?>
                            <div class="clase-item">
                                <div class="clase-materia"><?= htmlspecialchars($c['materia']) ?></div>
                                <div class="clase-horario">
                                    🕐 <?= substr($c['horario_inicio'],0,5) ?> - <?= substr($c['horario_fin'],0,5) ?>
                                </div>
                                <div class="clase-docente">
                                    👨‍🏫 <?= htmlspecialchars($c['docente_nombre'] . ' ' . $c['docente_apellido']) ?>
                                </div>
                                <?php if ($c['nota'] !== null): ?>
                                <div style="margin-top:0.4rem;">
                                    <span class="badge <?= match($c['estado_nota']) {
                                        'aprobado'  => 'badge-success',
                                        'reprobado' => 'badge-danger',
                                        'pendiente' => 'badge-warning',
                                        default     => 'badge-primary'
                                    } ?>">
                                        Nota: <?= $c['nota'] ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</div>
</body>
</html>