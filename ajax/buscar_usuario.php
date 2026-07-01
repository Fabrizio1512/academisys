<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_rol'] !== 'admin') {
    http_response_code(403);
    exit;
}

$q = trim($_GET['q'] ?? '');

if (empty($q)) {
    require_once 'tabla_usuarios.php';
    exit;
}

$busqueda = '%' . $q . '%';
$stmt = $pdo->prepare(
    "SELECT u.id_usuario, u.nombre, u.apellido, u.dni, u.email,
            r.nombre AS rol, u.activo, u.fecha_registro
    FROM Usuario u
    JOIN Rol r ON u.id_rol = r.id_rol
    WHERE u.nombre    LIKE :q1
    OR    u.apellido  LIKE :q2
    OR    u.dni       LIKE :q3
    OR    u.email     LIKE :q4
    ORDER BY u.apellido ASC
    LIMIT 50"
);
$stmt->execute([':q1' => $busqueda, ':q2' => $busqueda, ':q3' => $busqueda, ':q4' => $busqueda]);
$usuarios = $stmt->fetchAll();
?>
<table>
    <thead>
        <tr>
            <th>Nombre</th>
            <th>DNI</th>
            <th>Email</th>
            <th>Rol</th>
            <th>Estado</th>
            <th>Acciones</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($usuarios)): ?>
            <tr>
                <td colspan="6" style="text-align:center; color:var(--text-muted); font-style:italic;">
                    Sin resultados para "<?= htmlspecialchars($q) ?>".
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['apellido'] . ', ' . $u['nombre']) ?></td>
                <td><?= htmlspecialchars($u['dni']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td>
                    <span class="badge <?= $u['rol'] === 'admin' ? 'badge-danger' : ($u['rol'] === 'docente' ? 'badge-warning' : 'badge-primary') ?>">
                        <?= $u['rol'] ?>
                    </span>
                </td>
                <td>
                    <span class="badge <?= $u['activo'] ? 'badge-success' : 'badge-danger' ?>">
                        <?= $u['activo'] ? 'Activo' : 'Baja' ?>
                    </span>
                </td>
                <td style="display:flex; gap:0.5rem;">
                    <?php if ($u['activo']): ?>
                        <form method="POST" action="/academisys/views/admin/usuarios.php">
                            <input type="hidden" name="accion" value="baja">
                            <input type="hidden" name="id_usuario" value="<?= $u['id_usuario'] ?>">
                            <button type="submit" class="btn btn-danger"
                                onclick="return confirm('¿Dar de baja a este usuario?')">
                                Baja
                            </button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="/academisys/views/admin/usuarios.php">
                            <input type="hidden" name="accion" value="activar">
                            <input type="hidden" name="id_usuario" value="<?= $u['id_usuario'] ?>">
                            <button type="submit" class="btn btn-success">
                                Activar
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>