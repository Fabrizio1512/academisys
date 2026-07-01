<?php
session_start();
require_once '../config/db.php';

// Si ya está logueado, redirigir
if (isset($_SESSION['usuario_id'])) {
    header("Location: login.php"); exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre   = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $dni      = trim($_POST['dni'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $pass     = trim($_POST['password'] ?? '');
    $pass2    = trim($_POST['password2'] ?? '');

    if (empty($nombre) || empty($apellido) || empty($dni) || empty($email) || empty($pass)) {
        $error = 'Completá todos los campos.';
    } elseif ($pass !== $pass2) {
        $error = 'Las contraseñas no coinciden.';
    } elseif (strlen($pass) < 6) {
        $error = 'La contraseña debe tener al menos 6 caracteres.';
    } else {
        try {
            // Verificar si el email o DNI ya existe
            $stmt = $pdo->prepare(
                "SELECT id_usuario FROM Usuario 
                WHERE email = :email OR dni = :dni"
            );
            $stmt->execute([':email' => $email, ':dni' => $dni]);
            
            if ($stmt->fetch()) {
                $error = 'El email o DNI ya está registrado.';
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $pdo->prepare(
                    "INSERT INTO Usuario (nombre, apellido, dni, email, password_hash, id_rol)
                    VALUES (:nombre, :apellido, :dni, :email, :hash, 4)"
                )->execute([
                    ':nombre'   => $nombre,
                    ':apellido' => $apellido,
                    ':dni'      => $dni,
                    ':email'    => $email,
                    ':hash'     => $hash
                ]);
                $success = '✅ Cuenta creada correctamente. Aguardá que el administrador te asigne un rol para poder ingresar.';
            }
        } catch (PDOException $e) {
            $error = '❌ Error al registrar: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Registrarse</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="login-body">
    <div class="login-container" style="max-width:500px;">
        <div class="login-logo">
            <h1>🎓 AcademiSys</h1>
            <p>Crear cuenta nueva</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <p style="text-align:center; margin-top:1rem;">
                <a href="login.php" style="color:var(--primary)">← Volver al login</a>
            </p>
        <?php else: ?>

        <form method="POST" class="login-form">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem;">
                <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" name="nombre" placeholder="Juan"
                        value="<?= htmlspecialchars($_POST['nombre'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>Apellido</label>
                    <input type="text" name="apellido" placeholder="Pérez"
                        value="<?= htmlspecialchars($_POST['apellido'] ?? '') ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label>DNI</label>
                <input type="text" name="dni" placeholder="12345678"
                    value="<?= htmlspecialchars($_POST['dni'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Email</label>
                <input type="email" name="email" placeholder="juan@email.com"
                    value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Contraseña</label>
                <input type="password" name="password" placeholder="Mínimo 6 caracteres" required>
            </div>
            <div class="form-group">
                <label>Confirmar contraseña</label>
                <input type="password" name="password2" placeholder="Repetí la contraseña" required>
            </div>
            <button type="submit" class="btn-login">Crear cuenta</button>
        </form>

        <p style="text-align:center; margin-top:1rem; color:var(--text-muted); font-size:0.875rem;">
            ¿Ya tenés cuenta? <a href="login.php" style="color:var(--primary)">Iniciá sesión</a>
        </p>

        <?php endif; ?>

        <p class="login-footer">Universidad Champagnat © 2026</p>
    </div>
</body>
</html>