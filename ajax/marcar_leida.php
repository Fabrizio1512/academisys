<?php
session_start();
require_once '../config/db.php';

if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_rol'] !== 'alumno') {
    http_response_code(403);
    exit;
}

$id_notificacion = (int)($_POST['id_notificacion'] ?? 0);

if ($id_notificacion > 0) {
    $pdo->prepare(
        "UPDATE Notificacion SET leida = 1 
        WHERE id_notificacion = :id"
    )->execute([':id' => $id_notificacion]);
}

header("Location: ../views/alumno/dashboard.php");
exit;