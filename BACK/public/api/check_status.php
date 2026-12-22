<?php
require_once "../../middleware/auth.php";
require_once "../../config/database.php";

header('Content-Type: application/json');

$userId = (int)($_SESSION['user']['id'] ?? 0);
if (!$userId) {
    echo json_encode(['status' => 'error', 'message' => 'No autenticado']);
    exit;
}

try {
    // Obtener la última cita del usuario logueado
    $stmt = $conexion->prepare("SELECT id, estado, fecha, hora FROM citas WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $cita = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'status' => 'success',
        'cita_id' => $cita['id'] ?? null,
        'estado'  => $cita['estado'] ?? null,
        'fecha'   => $cita['fecha'] ?? null
    ]);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}