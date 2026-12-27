<?php
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido. El Kardex es de solo lectura.']);
    exit;
}

require_once dirname(__DIR__) . '/config/db.php';
require_once dirname(__DIR__) . '/models/Inventario.php';

$filtros = [
    'fecha_inicio'     => $_GET['fecha_inicio'] ?? null,
    'fecha_fin'        => $_GET['fecha_fin'] ?? null,
    'unidad_id'        => $_GET['unidad_id'] ?? null,
    'insumo_id'        => $_GET['insumo_id'] ?? null,
    'tipo'             => $_GET['tipo'] ?? null,
    'referencia_folio' => $_GET['referencia_folio'] ?? null,
];

try {
    $db = $conexion ?? $conn ?? $pdo ?? null;
    if (!$db) {
        throw new RuntimeException('No se encontró la variable de conexión a la base de datos.');
    }

    $inventario = new Inventario($db);
    $movimientos = $inventario->obtenerKardex($filtros);
    echo json_encode(['data' => $movimientos]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error al consultar el Kardex: ' . $e->getMessage()]);
}