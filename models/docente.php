<?php
// Modelo de datos para el Docente
class Docente {
    private PDO $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Obtiene los datos del docente por id_usuario
     */
    public function obtenerPorUsuario(int $id_usuario): array|false {
        $stmt = $this->pdo->prepare(
            "SELECT d.id_docente, d.legajo_docente, d.titulo
            FROM Docente d
            WHERE d.id_usuario = :id"
        );
        $stmt->execute([':id' => $id_usuario]);
        return $stmt->fetch();
    }

    /**
     * Obtiene las comisiones activas del docente
     */
    public function obtenerComisiones(int $id_docente): array {
        $stmt = $this->pdo->prepare(
            "SELECT c.id_comision, m.nombre AS materia, c.anio_lectivo,
                    c.dia_cursado, c.horario_inicio, c.horario_fin,
                    c.cupo_maximo, c.vacantes_disponibles,
                    COUNT(i.id_inscripcion) AS inscriptos
            FROM Comision c
            JOIN Materia m ON c.id_materia = m.id_materia
            LEFT JOIN Inscripcion i ON c.id_comision = i.id_comision AND i.estado = 'activa'
            WHERE c.id_docente = :id_docente
            AND c.activa = 1
            GROUP BY c.id_comision"
        );
        $stmt->execute([':id_docente' => $id_docente]);
        return $stmt->fetchAll();
    }

    /**
     * Obtiene los alumnos de una comisión específica
     */
    public function obtenerAlumnosComision(int $id_comision): array {
        $stmt = $this->pdo->prepare(
            "SELECT i.id_inscripcion, i.id_alumno,
                    u.nombre, u.apellido, u.dni,
                    an.id_nota, an.nota, an.estado AS estado_nota
            FROM Inscripcion i
            JOIN Alumno a ON i.id_alumno = a.id_alumno
            JOIN Usuario u ON a.id_usuario = u.id_usuario
            LEFT JOIN Acta_Nota an ON an.id_inscripcion = i.id_inscripcion
            WHERE i.id_comision = :id_comision
            AND i.estado = 'activa'
            ORDER BY u.apellido ASC"
        );
        $stmt->execute([':id_comision' => $id_comision]);
        return $stmt->fetchAll();
    }
}