<?php
/**
 * Controlador de Pacientes - Cumplimiento HIPAA (Prevención XSS/SQLi)
 * Plataforma SecureBlood
 */

require_once '../models/Paciente.php';

class pacientes {

    private $model;

    public function __construct($db) {
        $this->model = new Paciente($db);
    }

    public function index() {
        return $this->model->listar();
    }

    public function store($data) {
        $sanitized_data = $this->sanitizarEntrada($data);
        return $this->model->agregar($sanitized_data);
    }

    public function destroy($id) {
        $id_sanitizado = filter_var($id, FILTER_VALIDATE_INT);
        if (!$id_sanitizado) {
            return false;
        }
        return $this->model->eliminar($id_sanitizado);
    }

    /**
     * Limpieza estricta de variables antes del procesamiento de cifrado.
     * Mapeo exacto de llaves requeridas por el modelo Paciente.
     */
    private function sanitizarEntrada($data) {
        $tipo_sangre = $data['tipo'] ?? $data['tipo_sangre_id'] ?? null;
        $cantidad = $data['cantidad'] ?? $data['cantidad_requerida'] ?? null;

        return [
            'nombre'   => isset($data['nombre']) ? htmlspecialchars(trim(strip_tags($data['nombre'])), ENT_QUOTES, 'UTF-8') : null,
            'hospital' => isset($data['hospital']) ? htmlspecialchars(trim(strip_tags($data['hospital'])), ENT_QUOTES, 'UTF-8') : null,
            'tipo'     => $tipo_sangre ? filter_var($tipo_sangre, FILTER_VALIDATE_INT) : null, // Llave corregida
            'cantidad' => $cantidad ? filter_var($cantidad, FILTER_VALIDATE_INT) : null // Llave corregida
        ];
    }
}
?>