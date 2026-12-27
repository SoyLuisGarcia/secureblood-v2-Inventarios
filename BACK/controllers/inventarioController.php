
<?php

require_once __DIR__ . '/../models/Inventario.php';

class InventarioController {

    private $model;

    public function __construct($conexion) {
        $this->model = new Inventario($conexion);
    }

    /**
     * Listar inventario.
     */
    public function index() {
        return $this->model->listar();
    }

    /**
     * Registrar entrada de inventario.
     */
    public function registrarEntrada($data) {

        // Validar insumo
        if (
            !isset($data['insumo_id']) ||
            !filter_var($data['insumo_id'], FILTER_VALIDATE_INT) ||
            (int) $data['insumo_id'] <= 0
        ) {
            return [
                'success' => false,
                'message' => 'Selecciona un insumo válido.'
            ];
        }

        // Validar cantidad entera positiva
        if (
            !isset($data['cantidad']) ||
            filter_var(
                $data['cantidad'],
                FILTER_VALIDATE_INT
            ) === false ||
            (int) $data['cantidad'] <= 0
        ) {
            return [
                'success' => false,
                'message' => 'La cantidad debe ser un entero mayor a cero.'
            ];
        }

        // Normalizar lote
        $data['lote'] = isset($data['lote'])
            ? trim($data['lote'])
            : null;

        // Normalizar caducidad
        $data['fecha_caducidad'] = !empty($data['fecha_caducidad'])
            ? trim($data['fecha_caducidad'])
            : null;

        // Normalizar observaciones
        $data['observaciones'] = isset($data['observaciones'])
            ? trim($data['observaciones'])
            : null;

        return $this->model->registrarEntrada($data);
    }
}
