<?php
/**
 * Controlador de Donantes - Cumplimiento HIPAA (Prevención XSS/SQLi)
 * Plataforma SecureBlood
 */

require_once '../models/Donante.php';

class donantes {

    private $model;

    public function __construct($db) {
        $this->model = new Donante($db);
    }

    public function index() {
        return $this->model->listar();
    }

    public function store($data) {
        // Desinfección de entrada previa al cifrado en el modelo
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

    public function edit($id) {
        $id_sanitizado = filter_var($id, FILTER_VALIDATE_INT);
        if (!$id_sanitizado) {
            return false;
        }
        return $this->model->obtener($id_sanitizado);
    }

    public function update($id, $data) {
        $id_sanitizado = filter_var($id, FILTER_VALIDATE_INT);
        if (!$id_sanitizado) {
            return false;
        }
        $sanitized_data = $this->sanitizarEntrada($data);
        return $this->model->actualizar($id_sanitizado, $sanitized_data);
    }

    /**
     * Limpieza estricta de variables antes del procesamiento de cifrado.
     * Mapeo exacto de llaves requeridas por el modelo Donante.
     */
    private function sanitizarEntrada($data) {
        // Se determina el tipo de sangre buscando la llave 'tipo' o 'tipo_sangre_id'
        $tipo_sangre = $data['tipo'] ?? $data['tipo_sangre_id'] ?? null;

        return [
            'user_id'   => isset($data['user_id']) ? filter_var($data['user_id'], FILTER_VALIDATE_INT) : null,
            'curp'      => isset($data['curp']) ? htmlspecialchars(strtoupper(trim(strip_tags($data['curp']))), ENT_QUOTES, 'UTF-8') : null,
            'nombre'    => isset($data['nombre']) ? htmlspecialchars(trim(strip_tags($data['nombre'])), ENT_QUOTES, 'UTF-8') : null,
            'edad'      => isset($data['edad']) ? filter_var($data['edad'], FILTER_VALIDATE_INT) : null,
            'telefono'  => isset($data['telefono']) ? preg_replace('/\D/', '', $data['telefono']) : null,
            'estado'    => isset($data['estado']) ? htmlspecialchars(trim(strip_tags($data['estado'])), ENT_QUOTES, 'UTF-8') : null,
            'municipio' => isset($data['municipio']) ? htmlspecialchars(trim(strip_tags($data['municipio'])), ENT_QUOTES, 'UTF-8') : null,
            'direccion' => isset($data['direccion']) ? htmlspecialchars(trim(strip_tags($data['direccion'])), ENT_QUOTES, 'UTF-8') : null,
            'tipo'      => $tipo_sangre ? filter_var($tipo_sangre, FILTER_VALIDATE_INT) : null // Llave corregida para el modelo
        ];
    }
}
?>