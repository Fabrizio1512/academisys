<?php
//  Controlador del panel admin
require_once __DIR__ . '/../models/Usuario.php';

class AdminController {
    private PDO $pdo;
    private Usuario $modelo;

    public function __construct(PDO $pdo) {
        $this->pdo    = $pdo;
        $this->modelo = new Usuario($pdo);
    }

    /**
     * Carga los datos para el dashboard del admin
     */
    public function dashboard(): array {
        $stats   = $this->modelo->obtenerEstadisticas($this->pdo);
        $ultimos = $this->pdo->query(
            "SELECT u.nombre, u.apellido, u.email, r.nombre AS rol, u.fecha_registro
            FROM Usuario u
            JOIN Rol r ON u.id_rol = r.id_rol
            ORDER BY u.fecha_registro DESC
            LIMIT 10"
        )->fetchAll();

        return [
            'stats'   => $stats,
            'ultimos' => $ultimos,
        ];
    }

    /**
     * Crea un nuevo usuario y su perfil según el rol
     */
    public function crearUsuario(array $datos): string {
        try {
            $hash = password_hash($datos['password'], PASSWORD_DEFAULT);
            $this->pdo->prepare(
                "INSERT INTO Usuario (nombre, apellido, dni, email, password_hash, id_rol)
                VALUES (:nombre, :apellido, :dni, :email, :hash, :id_rol)"
            )->execute([
                ':nombre'   => $datos['nombre'],
                ':apellido' => $datos['apellido'],
                ':dni'      => $datos['dni'],
                ':email'    => $datos['email'],
                ':hash'     => $hash,
                ':id_rol'   => $datos['id_rol']
            ]);

            $nuevo_id = $this->pdo->lastInsertId();

            if ($datos['id_rol'] == 3) {
                $this->pdo->prepare(
                    "INSERT INTO Alumno (id_usuario, legajo, fecha_nacimiento, id_carrera)
                    VALUES (:id, :legajo, '2000-01-01', 1)"
                )->execute([
                    ':id'     => $nuevo_id,
                    ':legajo' => 'LIC' . str_pad($nuevo_id, 5, '0', STR_PAD_LEFT)
                ]);
            }

            if ($datos['id_rol'] == 2) {
                $this->pdo->prepare(
                    "INSERT INTO Docente (id_usuario, legajo_docente, titulo)
                    VALUES (:id, :legajo, 'Lic. en Sistemas')"
                )->execute([
                    ':id'     => $nuevo_id,
                    ':legajo' => 'DOC' . str_pad($nuevo_id, 4, '0', STR_PAD_LEFT)
                ]);
            }

            return 'success';
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    /**
     * Da de baja un usuario y notifica a sus alumnos si es docente
     */
    public function darDeBaja(int $id): void {
        $stmt_rol = $this->pdo->prepare(
            "SELECT r.nombre AS rol FROM Usuario u
            JOIN Rol r ON u.id_rol = r.id_rol
            WHERE u.id_usuario = :id"
        );
        $stmt_rol->execute([':id' => $id]);
        $rol_usuario = $stmt_rol->fetch();

        $this->modelo->darDeBaja($id);

        if ($rol_usuario && $rol_usuario['rol'] === 'docente') {
            $stmt_doc = $this->pdo->prepare(
                "SELECT u.nombre, u.apellido, d.id_docente
                FROM Docente d
                JOIN Usuario u ON d.id_usuario = u.id_usuario
                WHERE d.id_usuario = :id"
            );
            $stmt_doc->execute([':id' => $id]);
            $docente_baja = $stmt_doc->fetch();

            if ($docente_baja) {
                $stmt_alumnos = $this->pdo->prepare(
                    "SELECT DISTINCT i.id_alumno, c.dia_cursado,
                            c.horario_inicio, m.nombre AS materia
                    FROM Inscripcion i
                    JOIN Comision c ON i.id_comision = c.id_comision
                    JOIN Materia m ON c.id_materia = m.id_materia
                    WHERE c.id_docente = :id_docente
                    AND i.estado = 'activa'
                    AND c.activa = 1"
                );
                $stmt_alumnos->execute([':id_docente' => $docente_baja['id_docente']]);
                $alumnos_afectados = $stmt_alumnos->fetchAll();

                $stmt_notif = $this->pdo->prepare(
                    "INSERT INTO Notificacion (id_alumno, mensaje)
                    VALUES (:id_alumno, :mensaje)"
                );

                foreach ($alumnos_afectados as $al) {
                    $msg = "⚠️ El docente " . $docente_baja['nombre'] . " " . $docente_baja['apellido'] .
                        " ha sido dado de baja. La comisión de \"" . $al['materia'] .
                        "\" los " . $al['dia_cursado'] . " a las " .
                        substr($al['horario_inicio'], 0, 5) . " hs puede verse afectada.";
                    $stmt_notif->execute([
                        ':id_alumno' => $al['id_alumno'],
                        ':mensaje'   => $msg
                    ]);
                }
            }
        }
    }

    /**
     * Reactiva un usuario
     */
    public function activar(int $id): void {
        $this->modelo->activar($id);
    }

    /**
     * Asigna un rol a un usuario y crear su perfil correctamente
     */
    public function asignarRol(int $id, int $id_rol): void {
        $this->pdo->beginTransaction();

        $this->pdo->prepare("UPDATE Usuario SET id_rol = :id_rol WHERE id_usuario = :id")
            ->execute([':id_rol' => $id_rol, ':id' => $id]);

        if ($id_rol == 3) {
            $existe = $this->pdo->prepare("SELECT id_alumno FROM Alumno WHERE id_usuario = :id");
            $existe->execute([':id' => $id]);
            if (!$existe->fetch()) {
                $this->pdo->prepare(
                    "INSERT INTO Alumno (id_usuario, legajo, fecha_nacimiento, id_carrera)
                    VALUES (:id, :legajo, '2000-01-01', 1)"
                )->execute([
                    ':id'     => $id,
                    ':legajo' => 'LIC' . str_pad($id, 5, '0', STR_PAD_LEFT)
                ]);
            }
        }

        if ($id_rol == 2) {
            $existe = $this->pdo->prepare("SELECT id_docente FROM Docente WHERE id_usuario = :id");
            $existe->execute([':id' => $id]);
            if (!$existe->fetch()) {
                $this->pdo->prepare(
                    "INSERT INTO Docente (id_usuario, legajo_docente, titulo)
                    VALUES (:id, :legajo, 'Lic. en Sistemas')"
                )->execute([
                    ':id'     => $id,
                    ':legajo' => 'DOC' . str_pad($id, 4, '0', STR_PAD_LEFT)
                ]);
            }
        }

        $this->pdo->commit();
    }

    /**
     * Busca usuarios por término
     */
    public function buscar(string $query): array {
        return $this->modelo->buscar($query);
    }
}