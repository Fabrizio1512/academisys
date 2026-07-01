<?php
// Si se llama directo (no desde usuarios.php), necesito la conexión
if (!isset($pdo)) {
    require_once '../config/db.php';
}

$usuarios = $pdo->query(
    "SELECT u.id_usuario, u.nombre, u.apellido, u.dni, u.email,
            r.nombre AS rol, u.activo, u.fecha_registro
    FROM Usuario u
    JOIN Rol r ON u.id_rol = r.id_rol
    ORDER BY u.fecha_registro DESC"
)->fetchAll();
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
                    Sin resultados.
                </td>
            </tr>
        <?php else: ?>
            <?php foreach ($usuarios as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['apellido'] . ', ' . $u['nombre']) ?></td>
                <td><?= htmlspecialchars($u['dni']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td>
                    <span class="badge <?= $u['rol'] === 'admin' ? 'badge-danger' : ($u['rol'] === 'docente' ? 'badge-warning' : ($u['rol'] === 'usuario' ? 'badge-warning' : 'badge-primary')) ?>">
                        <?= $u['rol'] ?>
                    </span>
                </td>
                <td>
                    <span class="badge <?= $u['activo'] ? 'badge-success' : 'badge-danger' ?>">
                        <?= $u['activo'] ? 'Activo' : 'Baja' ?>
                    </span>
                </td>
                <td>
                    <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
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

                        <?php if ($u['rol'] === 'usuario'): ?>
                            <button class="btn btn-primary" onclick="toggleRol(<?= $u['id_usuario'] ?>)">
                                🎓 Asignar rol
                            </button>
                            <div id="asignar-<?= $u['id_usuario'] ?>" style="display:none; margin-top:0.5rem; width:100%;">
                                <form method="POST" action="/academisys/views/admin/usuarios.php"
                                    style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                                    <input type="hidden" name="accion" value="asignar_rol">
                                    <input type="hidden" name="id_usuario" value="<?= $u['id_usuario'] ?>">
                                    <select name="id_rol_nuevo" style="padding:0.4rem 0.5rem; font-size:0.8rem;
                                            background:rgba(15,23,42,0.8); border:1px solid var(--border);
                                            border-radius:6px; color:var(--text); outline:none;">
                                        <option value="2">Docente</option>
                                        <option value="3">Alumno</option>
                                    </select>
                                    <button type="submit" class="btn btn-success">Confirmar</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<script>
function toggleRol(id) {
    const div = document.getElementById('asignar-' + id);
    div.style.display = div.style.display === 'none' ? 'block' : 'none';
}
</script>