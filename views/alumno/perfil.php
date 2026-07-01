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

$mensaje = '';
$tipo_msg = '';

//  PROCESAR CAMBIOS 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // CAMBIAR EMAIL
    if ($accion === 'email') {
        $email_nuevo = trim($_POST['email'] ?? '');
        $pass_actual = trim($_POST['password_actual'] ?? '');

        // Verificar contraseña actual
        $stmt = $pdo->prepare("SELECT password_hash FROM Usuario WHERE id_usuario = :id");
        $stmt->execute([':id' => $_SESSION['usuario_id']]);
        $user = $stmt->fetch();

        if (!password_verify($pass_actual, $user['password_hash'])) {
            $mensaje = '❌ La contraseña actual es incorrecta.';
            $tipo_msg = 'error';
        } elseif (empty($email_nuevo) || !filter_var($email_nuevo, FILTER_VALIDATE_EMAIL)) {
            $mensaje = '❌ El email no es válido.';
            $tipo_msg = 'error';
        } else {
            try {
                $pdo->prepare("UPDATE Usuario SET email = :email WHERE id_usuario = :id")
                    ->execute([':email' => $email_nuevo, ':id' => $_SESSION['usuario_id']]);
                $_SESSION['usuario_email'] = $email_nuevo;
                $mensaje = '✅ Email actualizado correctamente.';
                $tipo_msg = 'success';
            } catch (PDOException $e) {
                $mensaje = '❌ Ese email ya está en uso.';
                $tipo_msg = 'error';
            }
        }
    }

    // CAMBIAR CONTRASEÑA
    if ($accion === 'password') {
        $pass_actual = trim($_POST['password_actual'] ?? '');
        $pass_nueva  = trim($_POST['password_nueva'] ?? '');
        $pass_conf   = trim($_POST['password_confirm'] ?? '');

        $stmt = $pdo->prepare("SELECT password_hash FROM Usuario WHERE id_usuario = :id");
        $stmt->execute([':id' => $_SESSION['usuario_id']]);
        $user = $stmt->fetch();

        if (!password_verify($pass_actual, $user['password_hash'])) {
            $mensaje = '❌ La contraseña actual es incorrecta.';
            $tipo_msg = 'error';
        } elseif (strlen($pass_nueva) < 6) {
            $mensaje = '❌ La nueva contraseña debe tener al menos 6 caracteres.';
            $tipo_msg = 'error';
        } elseif ($pass_nueva !== $pass_conf) {
            $mensaje = '❌ Las contraseñas no coinciden.';
            $tipo_msg = 'error';
        } else {
            $hash = password_hash($pass_nueva, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE Usuario SET password_hash = :hash WHERE id_usuario = :id")
                ->execute([':hash' => $hash, ':id' => $_SESSION['usuario_id']]);
            $mensaje = '✅ Contraseña actualizada correctamente.';
            $tipo_msg = 'success';
        }
    }
}

//  DATOS ACTUALES 
$stmt = $pdo->prepare(
    "SELECT u.nombre, u.apellido, u.dni, u.email, a.legajo, c.nombre AS carrera
    FROM Usuario u
    JOIN Alumno a ON a.id_usuario = u.id_usuario
    JOIN Carrera c ON c.id_carrera = a.id_carrera
    WHERE u.id_usuario = :id"
);
$stmt->execute([':id' => $_SESSION['usuario_id']]);
$perfil = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Mi Perfil</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .perfil-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }
        .perfil-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.5rem;
        }
        .perfil-card h3 {
            color: var(--primary);
            margin-bottom: 1.25rem;
            font-size: 1rem;
        }
        .form-group {
            margin-bottom: 1rem;
        }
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
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 0.6rem 0;
            border-bottom: 1px solid var(--border);
            font-size: 0.875rem;
        }
        .info-item:last-child { border-bottom: none; }
        .info-label { color: var(--text-muted); }
        .info-value { color: var(--text); font-weight: 500; }
        @media (max-width: 768px) {
            .perfil-grid { grid-template-columns: 1fr; }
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
            <a href="horario.php">🕐 Mi Horario</a>
            <a href="perfil.php" class="active">👤 Mi Perfil</a>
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
            <h1>👤 Mi Perfil</h1>
            <p>Actualizá tu email y contraseña</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>" style="margin-bottom:1.5rem;">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <!-- INFO PERSONAL -->
        <div class="perfil-card" style="margin-bottom:1.5rem;">
            <h3>📋 Datos personales</h3>
            <div class="info-item">
                <span class="info-label">Nombre completo</span>
                <span class="info-value"><?= htmlspecialchars($perfil['apellido'] . ', ' . $perfil['nombre']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">DNI</span>
                <span class="info-value"><?= htmlspecialchars($perfil['dni']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Legajo</span>
                <span class="info-value"><?= htmlspecialchars($perfil['legajo']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Carrera</span>
                <span class="info-value"><?= htmlspecialchars($perfil['carrera']) ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Email actual</span>
                <span class="info-value"><?= htmlspecialchars($perfil['email']) ?></span>
            </div>
        </div>

        <div class="perfil-grid">
            <!-- CAMBIAR EMAIL -->
            <div class="perfil-card">
                <h3>📧 Cambiar email</h3>
                <form method="POST">
                    <input type="hidden" name="accion" value="email">
                    <div class="form-group">
                        <label>Nuevo email</label>
                        <input type="email" name="email" class="form-control"
                            placeholder="nuevo@email.com" required>
                    </div>
                    <div class="form-group">
                        <label>Contraseña actual (para confirmar)</label>
                        <input type="password" name="password_actual" class="form-control"
                            placeholder="••••••••" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%; padding:0.8rem;">
                        Actualizar email
                    </button>
                </form>
            </div>

            <!-- CAMBIAR CONTRASEÑA -->
            <div class="perfil-card">
                <h3>🔐 Cambiar contraseña</h3>
                <form method="POST">
                    <input type="hidden" name="accion" value="password">
                    <div class="form-group">
                        <label>Contraseña actual</label>
                        <input type="password" name="password_actual" class="form-control"
                            placeholder="••••••••" required>
                    </div>
                    <div class="form-group">
                        <label>Nueva contraseña</label>
                        <input type="password" name="password_nueva" class="form-control"
                            placeholder="Mínimo 6 caracteres" required>
                    </div>
                    <div class="form-group">
                        <label>Confirmar nueva contraseña</label>
                        <input type="password" name="password_confirm" class="form-control"
                            placeholder="Repetí la contraseña" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%; padding:0.8rem;">
                        Cambiar contraseña
                    </button>
                </form>
            </div>
        </div>
    </main>
</div>
</body>
</html>