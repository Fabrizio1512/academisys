<?php
session_start();
require_once '../config/db.php';

// Si ya está logueado, redirigir según rol
if (isset($_SESSION['usuario_id'])) {
    switch ($_SESSION['usuario_rol']) {
        case 'admin':   header("Location: admin/dashboard.php");   exit;
        case 'docente': header("Location: docente/dashboard.php"); exit;
        case 'alumno':  header("Location: alumno/dashboard.php");  exit;
    }
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = trim($_POST['password'] ?? '');

    if (empty($email) || empty($pass)) {
        $error = 'Completá todos los campos.';
    } else {
        $sql  = "SELECT u.id_usuario, u.nombre, u.apellido, u.password_hash, r.nombre AS rol
                FROM   Usuario u
                JOIN   Rol r ON u.id_rol = r.id_rol
                WHERE  u.email = :email
                AND    u.activo = 1
                LIMIT  1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($pass, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['usuario_id']     = $user['id_usuario'];
            $_SESSION['usuario_nombre'] = $user['nombre'] . ' ' . $user['apellido'];
            $_SESSION['usuario_rol']    = $user['rol'];
            $_SESSION['ultimo_acceso']  = time();

            switch ($user['rol']) {
                case 'admin':   header("Location: admin/dashboard.php");   exit;
                case 'docente': header("Location: docente/dashboard.php"); exit;
                case 'alumno':  header("Location: alumno/dashboard.php");  exit;
                default:
                    session_destroy();
                    $error = '⏳ Tu cuenta está pendiente de activación. Aguardá que el administrador te asigne un rol.';
                    break;
            }
        } else {
            $error = 'Email o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Iniciar Sesión</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-container">
        <div class="login-logo">
            <h1>🎓 AcademiSys</h1>
            <p>Sistema de Gestión Académica</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" class="login-form">
            <div class="form-group">
                <label for="email">Correo electrónico</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="tu@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                    required
                    autofocus
                >
            </div>
            <div class="form-group">
                <label for="password">Contraseña</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="••••••••"
                    required
                >
            </div>
            <button type="submit" class="btn-login">Ingresar al Sistema</button>
            <p style="text-align:center; margin-top:1rem; color:var(--text-muted); font-size:0.875rem;">
                ¿No tenés cuenta? <a href="register.php" style="color:var(--primary)">Registrate aquí</a>
            </p>
        </form>
    </div>
</body>
</html>