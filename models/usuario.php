<?php
// Modelo de datos para el Usuario
class Usuario {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Busca un usuario por email para el login
     */
    public function obtenerPorEmail(string $email): array|false {
        $stmt = $this->pdo->prepare(
            "SELECT u.id_usuario, u.nombre, u.apellido, u.password_hash,
                    r.nombre AS rol
            FROM Usuario u
            JOIN Rol r ON u.id_rol = r.id_rol
            WHERE u.email = :email
            AND u.activo = 1
            LIMIT 1"
        );
        $stmt->execute([':email' => $email]);
        return $stmt->fetch();
    }

    /**
     * Obtiene todos los usuarios con su rol
     */
    public function obtenerTodos(): array {
        return $this->pdo->query(
            "SELECT u.id_usuario, u.nombre, u.apellido, u.dni, u.email,
                    r.nombre AS rol, u.activo, u.fecha_registro
            FROM Usuario u
            JOIN Rol r ON u.id_rol = r.id_rol
            ORDER BY u.fecha_registro DESC"
        )->fetchAll();
    }

    /**
     * Busca usuarios por nombre, apellido, DNI o email
     */
    public function buscar(string $query): array {
        $busqueda = '%' . $query . '%';
        $stmt = $this->pdo->prepare(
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
        return $stmt->fetchAll();
    }

    /**
     * Da de baja lógica a un usuario
     */
    public function darDeBaja(int $id): void {
        $this->pdo->prepare("UPDATE Usuario SET activo = 0 WHERE id_usuario = :id")
            ->execute([':id' => $id]);
    }

    /**
     * Reactiva un usuario
     */
    public function activar(int $id): void {
        $this->pdo->prepare("UPDATE Usuario SET activo = 1 WHERE id_usuario = :id")
            ->execute([':id' => $id]);
    }

    /**
     * Obtiene estadísticas globales del sistema
     */
    public function obtenerEstadisticas(PDO $pdo): array {
        return [
            'usuarios'      => $pdo->query("SELECT COUNT(*) FROM Usuario WHERE activo = 1")->fetchColumn(),
            'alumnos'       => $pdo->query("SELECT COUNT(*) FROM Alumno")->fetchColumn(),
            'docentes'      => $pdo->query("SELECT COUNT(*) FROM Docente")->fetchColumn(),
            'materias'      => $pdo->query("SELECT COUNT(*) FROM Materia")->fetchColumn(),
            'comisiones'    => $pdo->query("SELECT COUNT(*) FROM Comision WHERE activa = 1")->fetchColumn(),
            'inscripciones' => $pdo->query("SELECT COUNT(*) FROM Inscripcion WHERE estado = 'activa'")->fetchColumn(),
        ];
    }
}