<?php
// Controlador del portal docente
require_once __DIR__ . '/../models/Docente.php';

class DocenteController {
    private PDO $pdo;
    private Docente $modelo;

    public function __construct(PDO $pdo) {
        $this->pdo    = $pdo;
        $this->modelo = new Docente($pdo);
    }

    /**
     * Carga todos los datos para el dashboard del docente
     */
    public function dashboard(int $id_usuario): array {
        $docente   = $this->modelo->obtenerPorUsuario($id_usuario);
        $comisiones = $docente ? $this->modelo->obtenerComisiones($docente['id_docente']) : [];

        return [
            'docente'    => $docente,
            'comisiones' => $comisiones,
        ];
    }

    /**
     * Carga los alumnos de una comisión específica
     */
    public function alumnosComision(int $id_comision): array {
        return $this->modelo->obtenerAlumnosComision($id_comision);
    }

    /**
     * Carga o actualiza una nota — activa el trigger de auditoría
     */
    public function cargarNota(int $id_inscripcion, float $nota, ?int $id_nota): string {
        if ($nota < 0 || $nota > 10) {
            return 'error';
        }

        $estado = match(true) {
            $nota >= 6 => 'aprobado',
            $nota >= 4 => 'pendiente',
            default    => 'reprobado'
        };

        try {
            if ($id_nota > 0) {
                // UPDATE — dispara el trigger de auditoria_nota
                $this->pdo->prepare(
                    "UPDATE Acta_Nota 
                    SET nota = :nota, estado = :estado, fecha_modificacion = NOW()
                    WHERE id_nota = :id"
                )->execute([':nota' => $nota, ':estado' => $estado, ':id' => $id_nota]);
            } else {
                // INSERT nueva nota
                $this->pdo->prepare(
                    "INSERT INTO Acta_Nota (id_inscripcion, nota, estado)
                    VALUES (:id_insc, :nota, :estado)"
                )->execute([':id_insc' => $id_inscripcion, ':nota' => $nota, ':estado' => $estado]);
            }
            return 'success';
        } catch (PDOException $e) {
            return 'error';
        }
    }
}