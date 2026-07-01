<?php
// Modelo de datos para Alumno
class Alumno {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Obtiene los datos del alumno por id_usuario
     */
    public function obtenerPorUsuario(int $id_usuario): array|false {
        $stmt = $this->pdo->prepare(
            "SELECT a.id_alumno, a.legajo, a.fecha_nacimiento, 
                    c.nombre AS carrera, a.id_carrera
            FROM Alumno a
            JOIN Carrera c ON a.id_carrera = c.id_carrera
            WHERE a.id_usuario = :id"
        );
        $stmt->execute([':id' => $id_usuario]);
        return $stmt->fetch();
    }

    /**
     * Obtiene las materias inscriptas del alumno
     */
    public function obtenerMaterias(int $id_alumno): array {
        $stmt = $this->pdo->prepare(
            "SELECT m.nombre AS materia, c.dia_cursado,
                    c.horario_inicio, c.horario_fin,
                    ud.nombre AS docente_nombre, ud.apellido AS docente_apellido,
                    an.nota, an.estado AS estado_nota,
                    i.fecha_inscripcion
            FROM Inscripcion i
            JOIN Comision c ON i.id_comision = c.id_comision
            JOIN Materia m ON c.id_materia = m.id_materia
            JOIN Docente d ON c.id_docente = d.id_docente
            JOIN Usuario ud ON ud.id_usuario = d.id_usuario
            LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
            WHERE i.id_alumno = :id_alumno
            AND i.estado = 'activa'
            ORDER BY m.nombre ASC"
        );
        $stmt->execute([':id_alumno' => $id_alumno]);
        return $stmt->fetchAll();
    }

    /**
     * Obtiene las notificaciones no leídas del alumno
     */
    public function obtenerNotificaciones(int $id_alumno): array {
        $stmt = $this->pdo->prepare(
            "SELECT id_notificacion, mensaje, fecha_creacion
            FROM Notificacion
            WHERE id_alumno = :id_alumno AND leida = 0
            ORDER BY fecha_creacion DESC"
        );
        $stmt->execute([':id_alumno' => $id_alumno]);
        return $stmt->fetchAll();
    }

    /**
     * Calcula el promedio del alumno
     */
    public function calcularPromedio(array $materias): float {
        $con_nota = array_filter($materias, fn($m) => $m['nota'] !== null);
        if (count($con_nota) === 0) return 0;
        return round(array_sum(array_column($con_nota, 'nota')) / count($con_nota), 2);
    }
}