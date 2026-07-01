<?php
// Controlador del portal alumno
require_once __DIR__ . '/../models/Alumno.php';

class AlumnoController {
    private PDO $pdo;
    private Alumno $modelo;

    public function __construct(PDO $pdo) {
        $this->pdo    = $pdo;
        $this->modelo = new Alumno($pdo);
    }

    /**
     * Carga todos los datos necesarios para el dashboard del alumno
     */
    public function dashboard(int $id_usuario): array {
        $alumno         = $this->modelo->obtenerPorUsuario($id_usuario);
        $materias       = $alumno ? $this->modelo->obtenerMaterias($alumno['id_alumno']) : [];
        $notificaciones = $alumno ? $this->modelo->obtenerNotificaciones($alumno['id_alumno']) : [];
        $promedio       = $this->modelo->calcularPromedio($materias);

        return [
            'alumno'         => $alumno,
            'materias'       => $materias,
            'notificaciones' => $notificaciones,
            'promedio'       => $promedio,
            'aprobadas'      => count(array_filter($materias, fn($m) => $m['estado_nota'] === 'aprobado')),
        ];
    }

    /**
     * Verifica las 3 reglas antes de inscribirse
     */
    public function verificarInscripcion(int $id_alumno, int $id_comision): array {
        $errores = [];

        // Regla 1 — Control de cupo
        $stmt = $this->pdo->prepare(
            "SELECT vacantes_disponibles, cupo_maximo FROM Comision 
            WHERE id_comision = :id AND activa = 1"
        );
        $stmt->execute([':id' => $id_comision]);
        $comision = $stmt->fetch();

        if (!$comision) {
            $errores[] = '❌ La comisión no existe o no está activa.';
            return $errores;
        }
        if ($comision['vacantes_disponibles'] <= 0) {
            $errores[] = '❌ Regla 1: Sin vacantes disponibles.';
        }

        // Regla 2 — Correlativas
        if (empty($errores)) {
            $stmt = $this->pdo->prepare(
                "SELECT m.nombre AS materia_previa, COALESCE(an.nota, 0) AS nota
                FROM Correlativa co
                JOIN Comision c ON c.id_comision = :id_comision
                JOIN Materia m ON co.id_materia_previa = m.id_materia
                LEFT JOIN Inscripcion i ON i.id_alumno = :id_alumno
                LEFT JOIN Comision cp ON cp.id_comision = i.id_comision
                    AND cp.id_materia = co.id_materia_previa
                LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
                WHERE co.id_materia = (SELECT id_materia FROM Comision WHERE id_comision = :id_comision2)"
            );
            $stmt->execute([
                ':id_comision'  => $id_comision,
                ':id_alumno'    => $id_alumno,
                ':id_comision2' => $id_comision
            ]);
            foreach ($stmt->fetchAll() as $corr) {
                if ($corr['nota'] < 4) {
                    $errores[] = '❌ Regla 2: Necesitás aprobar "' . $corr['materia_previa'] . '" con nota ≥ 4.';
                }
            }
        }

        // Regla 3 — Solapamiento de horario
        if (empty($errores)) {
            $stmt = $this->pdo->prepare(
                "SELECT m.nombre AS materia
                FROM Inscripcion i
                JOIN Comision c2 ON i.id_comision = c2.id_comision
                JOIN Materia m ON c2.id_materia = m.id_materia
                JOIN Comision c1 ON c1.id_comision = :id_comision
                WHERE i.id_alumno = :id_alumno
                AND i.estado = 'activa'
                AND c2.dia_cursado = c1.dia_cursado
                AND c2.horario_inicio < c1.horario_fin
                AND c2.horario_fin   > c1.horario_inicio"
            );
            $stmt->execute([':id_comision' => $id_comision, ':id_alumno' => $id_alumno]);
            $solapamiento = $stmt->fetch();
            if ($solapamiento) {
                $errores[] = '❌ Regla 3: Solapamiento con "' . $solapamiento['materia'] . '"';
            }
        }

        return $errores;
    }

    /**
     * Ejecuta la inscripción con transacción ACID
     */
    public function inscribir(int $id_alumno, int $id_comision, string $ip): bool {
        try {
            $this->pdo->beginTransaction();

            $this->pdo->prepare(
                "INSERT INTO Inscripcion (id_alumno, id_comision, estado)
                VALUES (:id_alumno, :id_comision, 'activa')"
            )->execute([':id_alumno' => $id_alumno, ':id_comision' => $id_comision]);

            $id_inscripcion = $this->pdo->lastInsertId();

            $this->pdo->prepare(
                "UPDATE Comision SET vacantes_disponibles = vacantes_disponibles - 1
                WHERE id_comision = :id"
            )->execute([':id' => $id_comision]);

            $this->pdo->prepare(
                "INSERT INTO Auditoria_Inscripcion (id_inscripcion, id_alumno, ip_origen, accion)
                VALUES (:id_insc, :id_alumno, :ip, 'inscripcion_via_controller')"
            )->execute([
                ':id_insc'   => $id_inscripcion,
                ':id_alumno' => $id_alumno,
                ':ip'        => $ip
            ]);

            $this->pdo->commit();
            return true;
        } catch (PDOException $e) {
            $this->pdo->rollBack();
            return false;
        }
    }
}