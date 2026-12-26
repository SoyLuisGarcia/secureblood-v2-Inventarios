<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../models/Insumo.php";

header('Content-Type: application/json; charset=utf-8');

$insumoModel = new Insumo($conexion);
$accion = strtolower(trim((string)($_POST['accion'] ?? $_GET['accion'] ?? 'listar')));

try {
    switch ($accion) {
        case 'listar':
            $soloActivos = !isset($_GET['todos']);
            echo json_encode([
                'ok' => true,
                'data' => $insumoModel->listar($soloActivos)
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'crear':
            $id = $insumoModel->crear($_POST);
            echo json_encode([
                'ok' => true,
                'id' => $id,
                'mensaje' => 'Insumo creado correctamente.'
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'editar':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException("ID de insumo no válido.");
            }
            $insumoModel->editar($id, $_POST);
            echo json_encode([
                'ok' => true,
                'mensaje' => 'Insumo actualizado correctamente.'
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'desactivar':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException("ID de insumo no válido.");
            }
            $insumoModel->desactivar($id);
            echo json_encode([
                'ok' => true,
                'mensaje' => 'Insumo desactivado (activo = 0).'
            ], JSON_UNESCAPED_UNICODE);
            break;

        default:
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Acción no válida.'], JSON_UNESCAPED_UNICODE);
    }
} catch (\Throwable $e) {
    http_response_code(400);
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}