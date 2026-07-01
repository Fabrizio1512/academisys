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
    "SELECT a.id_alumno, a.legajo, a.id_carrera, c.nombre AS carrera
    FROM Alumno a
    JOIN Carrera c ON c.id_carrera = a.id_carrera
    WHERE a.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$alumno = $stmt->fetch();
$id_alumno  = $alumno['id_alumno'] ?? 0;
$id_carrera = $alumno['id_carrera'] ?? 0;

// MATERIAS DE LA CARRERA
$materias = $pdo->prepare(
    "SELECT m.id_materia, m.nombre, m.horas_semanales
    FROM Materia m
    WHERE m.id_carrera = :id_carrera
    ORDER BY m.nombre ASC"
);
$materias->execute([':id_carrera' => $id_carrera]);
$materias = $materias->fetchAll();

// CORRELATIVAS 
$stmt_corr = $pdo->query(
    "SELECT co.id_materia, m.nombre AS previa
    FROM Correlativa co
    JOIN Materia m ON m.id_materia = co.id_materia_previa"
);
$correlativas = [];
foreach ($stmt_corr->fetchAll() as $row) {
    $correlativas[$row['id_materia']][] = $row['previa'];
}

// HISTORIAL DEL ALUMNO 
$stmt_hist = $pdo->prepare(
    "SELECT m.id_materia, MAX(an.nota) AS mejor_nota, an.estado
    FROM Inscripcion i
    JOIN Comision c ON c.id_comision = i.id_comision
    JOIN Materia m ON m.id_materia = c.id_materia
    LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
    WHERE i.id_alumno = :id_alumno
    GROUP BY m.id_materia"
);
$stmt_hist->execute([':id_alumno' => $id_alumno]);
$historial = [];
foreach ($stmt_hist->fetchAll() as $row) {
    $historial[$row['id_materia']] = $row;
}

// INSCRIPCIONES ACTIVAS 
$stmt_activas = $pdo->prepare(
    "SELECT m.id_materia
    FROM Inscripcion i
    JOIN Comision c ON c.id_comision = i.id_comision
    JOIN Materia m ON m.id_materia = c.id_materia
    WHERE i.id_alumno = :id_alumno AND i.estado = 'activa'"
);
$stmt_activas->execute([':id_alumno' => $id_alumno]);
$inscriptas = array_column($stmt_activas->fetchAll(), 'id_materia');

//ESTADÍSTICAS 
$total      = count($materias);
$aprobadas  = count(array_filter($historial, fn($h) => $h['estado'] === 'aprobado'));
$cursando   = count($inscriptas);
$pendientes = $total - $aprobadas;
$porcentaje = $total > 0 ? round(($aprobadas / $total) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Plan de Estudios</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .progress-bar-wrap {
            background: var(--surface-2);
            border-radius: 20px;
            height: 12px;
            overflow: hidden;
            margin-top: 0.5rem;
        }
        .progress-bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, var(--primary), var(--success));
            transition: width 0.5s ease;
        }
        .materia-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 1rem 1.25rem;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .materia-card.aprobada { border-left: 4px solid var(--success); }
        .materia-card.cursando { border-left: 4px solid var(--primary); }
        .materia-card.pendiente { border-left: 4px solid var(--border); }
        .materia-card.bloqueada { border-left: 4px solid var(--danger); opacity: 0.7; }
        .materia-nombre { font-weight: 600; font-size: 0.95rem; color: var(--text); }
        .materia-info { font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem; }
        .materia-corr { font-size: 0.75rem; color: var(--text-muted); margin-top: 0.3rem; }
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
            <a href="plan_estudios.php" class="active">📖 Plan de Estudios</a>
            <a href="dashboard.php">📚 Mis Materias</a>
            <a href="notas.php">📊 Mis Notas</a>
            <a href="inscripcion.php">➕ Inscribirse</a>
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
            <h1>📖 Plan de Estudios</h1>
            <p><?= htmlspecialchars($alumno['carrera'] ?? '') ?> — Legajo: <?= htmlspecialchars($alumno['legajo'] ?? '') ?></p>
        </div>

        <!-- PROGRESO GENERAL -->
        <div class="table-container" style="padding:1.5rem; margin-bottom:1.5rem;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.5rem;">
                <h3 style="color:var(--text); font-size:1rem;">Progreso de la carrera</h3>
                <span style="color:var(--primary); font-weight:700; font-size:1.2rem;"><?= $porcentaje ?>%</span>
            </div>
            <div class="progress-bar-wrap">
                <div class="progress-bar-fill" style="width:<?= $porcentaje ?>%"></div>
            </div>
            <div style="display:flex; gap:2rem; margin-top:1rem; flex-wrap:wrap;">
                <span style="font-size:0.875rem; color:var(--success)">✅ Aprobadas: <strong><?= $aprobadas ?></strong></span>
                <span style="font-size:0.875rem; color:var(--primary)">📚 Cursando: <strong><?= $cursando ?></strong></span>
                <span style="font-size:0.875rem; color:var(--text-muted)">⏳ Pendientes: <strong><?= $pendientes ?></strong></span>
                <span style="font-size:0.875rem; color:var(--text-muted)">📋 Total: <strong><?= $total ?></strong></span>
            </div>
        </div>

        <!-- LISTADO DE MATERIAS -->
        <div class="table-container" style="padding:1.5rem;">
            <h3 style="color:var(--text); margin-bottom:1.25rem; font-size:1rem;">Materias de la carrera</h3>

            <?php foreach ($materias as $m): ?>
                <?php
                $hist      = $historial[$m['id_materia']] ?? null;
                $aprobada  = $hist && $hist['estado'] === 'aprobado';
                $en_curso  = in_array($m['id_materia'], $inscriptas);
                $corrs     = $correlativas[$m['id_materia']] ?? [];

                // Verificar si está bloqueada por correlativas
            $bloqueada = false;
                if (!$aprobada && !$en_curso && !empty($correlativas[$m['id_materia']])) {
            // Obtener ids de materias previas requeridas
            $stmt_previas = $pdo->prepare(
                "SELECT co.id_materia_previa
                FROM Correlativa co
                WHERE co.id_materia = :id_materia"
            );
            $stmt_previas->execute([':id_materia' => $m['id_materia']]);
            $previas_ids = array_column($stmt_previas->fetchAll(), 'id_materia_previa');

    foreach ($previas_ids as $previa_id) {
        $aprobada_previa = isset($historial[$previa_id]) && $historial[$previa_id]['estado'] === 'aprobado' && $historial[$previa_id]['mejor_nota'] >= 4;
        if (!$aprobada_previa) {
            $bloqueada = true;
            break;
        }
    }
}
                if ($aprobada) $clase = 'aprobada';
                elseif ($en_curso) $clase = 'cursando';
                elseif ($bloqueada) $clase = 'bloqueada';
                else $clase = 'pendiente';
                ?>
                <div class="materia-card <?= $clase ?>">
                    <div style="flex:1;">
                        <div class="materia-nombre"><?= htmlspecialchars($m['nombre']) ?></div>
                        <div class="materia-info"><?= $m['horas_semanales'] ?> hs semanales</div>
                        <?php if (!empty($corrs)): ?>
                            <div class="materia-corr">
                                📋 Requiere: <?= implode(', ', array_map('htmlspecialchars', $corrs)) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div style="text-align:right; min-width:120px;">
                        <?php if ($aprobada): ?>
                            <span class="badge badge-success">✅ Aprobada</span>
                            <?php if ($hist['mejor_nota']): ?>
                                <div style="font-size:0.8rem; color:var(--success); margin-top:0.3rem;">
                                    Nota: <?= $hist['mejor_nota'] ?>
                                </div>
                            <?php endif; ?>
                        <?php elseif ($en_curso): ?>
                            <span class="badge badge-primary">📚 Cursando</span>
                        <?php elseif ($bloqueada): ?>
                            <span class="badge badge-danger">🔒 Bloqueada</span>
                        <?php else: ?>
                            <span class="badge badge-warning">⏳ Pendiente</span>
                            <div style="margin-top:0.5rem;">
                                <a href="inscripcion.php" class="btn btn-primary" style="font-size:0.75rem; padding:0.3rem 0.7rem;">
                                    Inscribirse
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>
</div>
</body>
</html>