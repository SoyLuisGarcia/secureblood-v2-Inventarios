<?php
require_once __DIR__ . '/../middleware/auth.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=UTF-8');

$userId = (int)($_SESSION['user']['id'] ?? 0);
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Sesión no válida']);
    exit;
}

$marcarTodas = isset($_POST['todas']) && $_POST['todas'] == '1';
$notifId     = (int)($_POST['id'] ?? 0);

try {
    if ($marcarTodas) {
        $st = $conexion->prepare("UPDATE notificaciones SET leida = 1 WHERE usuario_id = ? AND leida = 0");
        $st->execute([$userId]);
        echo json_encode(['ok' => true, 'todas' => true]);
        exit;
    }

    if ($notifId > 0) {
        $st = $conexion->prepare("UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?");
        $st->execute([$notifId, $userId]);
        echo json_encode(['ok' => true, 'id' => $notifId]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Parámetros incompletos']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Error al actualizar notificación']);
}