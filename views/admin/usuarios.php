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

    // AGREGAR USUARIO
    if ($accion === 'agregar') {
        $nombre   = trim($_POST['nombre'] ?? '');
        $apellido = trim($_POST['apellido'] ?? '');
        $dni      = trim($_POST['dni'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $pass     = trim($_POST['password'] ?? '');
        $id_rol   = (int)($_POST['id_rol'] ?? 0);

        if (empty($nombre) || empty($apellido) || empty($dni) || empty($email) || empty($pass) || $id_rol === 0) {
            $mensaje = 'Completá todos los campos.';
            $tipo_msg = 'error';
        } else {
            try {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    "INSERT INTO Usuario (nombre, apellido, dni, email, password_hash, id_rol)
                    VALUES (:nombre, :apellido, :dni, :email, :hash, :id_rol)"
                );
                $stmt->execute([
                    ':nombre'   => $nombre,
                    ':apellido' => $apellido,
                    ':dni'      => $dni,
                    ':email'    => $email,
                    ':hash'     => $hash,
                    ':id_rol'   => $id_rol
                ]);
                $nuevo_id = $pdo->lastInsertId();

                if ($id_rol == 3) {
                    $pdo->prepare(
                        "INSERT INTO Alumno (id_usuario, legajo, fecha_nacimiento, id_carrera)
                        VALUES (:id, :legajo, '2000-01-01', 1)"
                    )->execute([
                        ':id'     => $nuevo_id,
                        ':legajo' => 'LIC' . str_pad($nuevo_id, 5, '0', STR_PAD_LEFT)
                    ]);
                }
                if ($id_rol == 2) {
                    $pdo->prepare(
                        "INSERT INTO Docente (id_usuario, legajo_docente, titulo)
                        VALUES (:id, :legajo, 'Lic. en Sistemas')"
                    )->execute([
                        ':id'     => $nuevo_id,
                        ':legajo' => 'DOC' . str_pad($nuevo_id, 4, '0', STR_PAD_LEFT)
                    ]);
                }

                $mensaje = '✅ Usuario creado correctamente.';
                $tipo_msg = 'success';
            } catch (PDOException $e) {
                $mensaje = '❌ Error: ' . $e->getMessage();
                $tipo_msg = 'error';
            }
        }
    }

// DAR DE BAJA
if ($accion === 'baja') {
    $id = (int)($_POST['id_usuario'] ?? 0);

    $stmt_rol = $pdo->prepare(
        "SELECT r.nombre AS rol FROM Usuario u 
        JOIN Rol r ON u.id_rol = r.id_rol 
        WHERE u.id_usuario = :id"
    );
    $stmt_rol->execute([':id' => $id]);
    $rol_usuario = $stmt_rol->fetch();

    $pdo->prepare("UPDATE Usuario SET activo = 0 WHERE id_usuario = :id")
        ->execute([':id' => $id]);

    if ($rol_usuario && $rol_usuario['rol'] === 'docente') {
        $stmt_doc = $pdo->prepare(
            "SELECT u.nombre, u.apellido, d.id_docente
            FROM Docente d
            JOIN Usuario u ON d.id_usuario = u.id_usuario
            WHERE d.id_usuario = :id"
        );
        $stmt_doc->execute([':id' => $id]);
        $docente_baja = $stmt_doc->fetch();

        if ($docente_baja) {
            // Obtener comisiones activas del docente dado de baja
            $stmt_comisiones = $pdo->prepare(
                "SELECT c.id_comision, c.id_materia, c.dia_cursado,
                        c.horario_inicio, c.horario_fin, m.nombre AS materia
                FROM Comision c
                JOIN Materia m ON m.id_materia = c.id_materia
                WHERE c.id_docente = :id_docente AND c.activa = 1"
            );
            $stmt_comisiones->execute([':id_docente' => $docente_baja['id_docente']]);
            $comisiones_afectadas = $stmt_comisiones->fetchAll();

            $stmt_notif = $pdo->prepare(
                "INSERT INTO Notificacion (id_alumno, mensaje)
                VALUES (:id_alumno, :mensaje)"
            );

            foreach ($comisiones_afectadas as $com) {
                // Buscar docente que tenga reemplazo disponible
                $stmt_reemplazo = $pdo->prepare(
                    "SELECT d.id_docente, u.nombre, u.apellido
                    FROM Docente d
                    JOIN Usuario u ON d.id_usuario = u.id_usuario
                    WHERE u.activo = 1
                    AND d.id_docente != :id_docente
                    AND d.id_docente NOT IN (
                        SELECT id_docente FROM Comision 
                        WHERE id_materia = :id_materia AND activa = 1
                    )
                    ORDER BY RAND()
                    LIMIT 1"
                );
                $stmt_reemplazo->execute([
                    ':id_docente' => $docente_baja['id_docente'],
                    ':id_materia' => $com['id_materia']
                ]);
                $docente_reemplazo = $stmt_reemplazo->fetch();

                if ($docente_reemplazo) {
                    // Crear nueva comisión con el docente reemplazo
                    $pdo->prepare(
                        "INSERT INTO Comision (id_materia, id_docente, anio_lectivo, 
                                cupo_maximo, vacantes_disponibles, dia_cursado, 
                                horario_inicio, horario_fin, activa)
                        VALUES (:id_materia, :id_docente, 2026, 30, 30,
                                :dia, :h_inicio, :h_fin, 1)"
                    )->execute([
                        ':id_materia' => $com['id_materia'],
                        ':id_docente' => $docente_reemplazo['id_docente'],
                        ':dia'        => $com['dia_cursado'],
                        ':h_inicio'   => $com['horario_inicio'],
                        ':h_fin'      => $com['horario_fin']
                    ]);

                    $nueva_comision = $pdo->lastInsertId();

                    // Reasignar alumnos a la nueva comisión
                    $pdo->prepare(
                        "UPDATE Inscripcion SET id_comision = :nueva
                        WHERE id_comision = :vieja AND estado = 'activa'"
                    )->execute([
                        ':nueva' => $nueva_comision,
                        ':vieja' => $com['id_comision']
                    ]);

                    // Notificar a los alumnos reasignados
                    $stmt_alumnos = $pdo->prepare(
                        "SELECT id_alumno FROM Inscripcion 
                        WHERE id_comision = :id_comision AND estado = 'activa'"
                    );
                    $stmt_alumnos->execute([':id_comision' => $nueva_comision]);
                    $alumnos = $stmt_alumnos->fetchAll();

                    foreach ($alumnos as $al) {
                        $msg = "🔄 Tu docente de \"" . $com['materia'] . "\" (" . 
                            $docente_baja['nombre'] . " " . $docente_baja['apellido'] . 
                            ") fue dado de baja. Tu nueva docente es " .
                            $docente_reemplazo['nombre'] . " " . $docente_reemplazo['apellido'] .
                            ". Mismo horario: " . $com['dia_cursado'] . " " . 
                            substr($com['horario_inicio'], 0, 5) . " hs.";
                        $stmt_notif->execute([
                            ':id_alumno' => $al['id_alumno'],
                            ':mensaje'   => $msg
                        ]);
                    }

                    // Desactivar la comisión vieja
                    $pdo->prepare("UPDATE Comision SET activa = 0 WHERE id_comision = :id")
                        ->execute([':id' => $com['id_comision']]);

                } else {
                    // No hay docente reemplazo — notificar igual y dar baja a inscripciones
                    $stmt_alumnos = $pdo->prepare(
                        "SELECT id_alumno FROM Inscripcion 
                        WHERE id_comision = :id_comision AND estado = 'activa'"
                    );
                    $stmt_alumnos->execute([':id_comision' => $com['id_comision']]);
                    $alumnos = $stmt_alumnos->fetchAll();

                    foreach ($alumnos as $al) {
                        $msg = "⚠️ Tu docente de \"" . $com['materia'] . "\" fue dado de baja " .
                            "y no hay docente disponible para reemplazarlo. " .
                            "Tu inscripción fue cancelada temporalmente.";
                        $stmt_notif->execute([
                            ':id_alumno' => $al['id_alumno'],
                            ':mensaje'   => $msg
                        ]);
                    }

                    // Dar de baja inscripciones y desactivar comisión
                    $pdo->prepare(
                        "UPDATE Inscripcion SET estado = 'baja' 
                        WHERE id_comision = :id AND estado = 'activa'"
                    )->execute([':id' => $com['id_comision']]);

                    $pdo->prepare("UPDATE Comision SET activa = 0 WHERE id_comision = :id")
                        ->execute([':id' => $com['id_comision']]);
                }
            }
        }
    }

    $mensaje = '⚠️ Usuario dado de baja. Comisiones reasignadas y alumnos notificados.';
    $tipo_msg = 'warning';
    }
    // REACTIVAR
    if ($accion === 'activar') {
        $id = (int)($_POST['id_usuario'] ?? 0);
        $pdo->prepare("UPDATE Usuario SET activo = 1 WHERE id_usuario = :id")
            ->execute([':id' => $id]);
        $mensaje = '✅ Usuario reactivado correctamente.';
        $tipo_msg = 'success';
    }

    // ASIGNAR ROL
    if ($accion === 'asignar_rol') {
        $id     = (int)($_POST['id_usuario'] ?? 0);
        $id_rol = (int)($_POST['id_rol_nuevo'] ?? 0);

        try {
            $pdo->beginTransaction();

            $pdo->prepare("UPDATE Usuario SET id_rol = :id_rol WHERE id_usuario = :id")
                ->execute([':id_rol' => $id_rol, ':id' => $id]);

            if ($id_rol == 3) {
                $existe = $pdo->prepare("SELECT id_alumno FROM Alumno WHERE id_usuario = :id");
                $existe->execute([':id' => $id]);
                if (!$existe->fetch()) {
                    $pdo->prepare(
                        "INSERT INTO Alumno (id_usuario, legajo, fecha_nacimiento, id_carrera)
                        VALUES (:id, :legajo, '2000-01-01', 1)"
                    )->execute([
                        ':id'     => $id,
                        ':legajo' => 'LIC' . str_pad($id, 5, '0', STR_PAD_LEFT)
                    ]);
                }
            }

            if ($id_rol == 2) {
                $existe = $pdo->prepare("SELECT id_docente FROM Docente WHERE id_usuario = :id");
                $existe->execute([':id' => $id]);
                if (!$existe->fetch()) {
                    $pdo->prepare(
                        "INSERT INTO Docente (id_usuario, legajo_docente, titulo)
                        VALUES (:id, :legajo, 'Lic. en Sistemas')"
                    )->execute([
                        ':id'     => $id,
                        ':legajo' => 'DOC' . str_pad($id, 4, '0', STR_PAD_LEFT)
                    ]);
                }
            }

            $pdo->commit();
            $mensaje  = '✅ Rol asignado correctamente.';
            $tipo_msg = 'success';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $mensaje  = '❌ Error: ' . $e->getMessage();
            $tipo_msg = 'error';
        }
    }
}

// LISTAR USUARIOS 
$usuarios = $pdo->query(
    "SELECT u.id_usuario, u.nombre, u.apellido, u.dni, u.email,
            r.nombre AS rol, u.activo, u.fecha_registro
    FROM Usuario u
    JOIN Rol r ON u.id_rol = r.id_rol
    ORDER BY u.fecha_registro DESC"
)->fetchAll();

$roles = $pdo->query("SELECT * FROM Rol")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AcademiSys — Gestión de Usuarios</title>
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
            <a href="usuarios.php" class="active">👥 Usuarios</a>
            <a href="vistas.php">🔍 Vistas SQL</a>
            <a href="materias.php">📚 Materias</a>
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
            <h1>Gestión de Usuarios</h1>
            <p>Alta, baja y modificación de usuarios del sistema</p>
        </div>

        <?php if ($mensaje): ?>
            <div class="alert alert-<?= $tipo_msg === 'error' ? 'error' : 'success' ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>


        <!-- BUSCADOR AJAX -->
        <div class="search-box" style="margin-bottom:1rem;">
            <span class="search-icon">🔍</span>
            <input
                type="text"
                id="buscador"
                placeholder="Buscar por nombre, apellido, DNI o email..."
                oninput="buscarUsuario(this.value)"
            >
        </div>

        <!-- TABLA DE USUARIOS -->
        <div class="table-container">
            <div class="table-header">
                <h3>Usuarios del sistema</h3>
                <span style="color:var(--text-muted); font-size:0.875rem">
                    Total: <?= count($usuarios) ?>
                </span>
            </div>
            <div id="tabla-usuarios">
                <?php include '../../ajax/tabla_usuarios.php'; ?>
            </div>
        </div>
    </main>
</div>

<script src="../../assets/js/main.js"></script>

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