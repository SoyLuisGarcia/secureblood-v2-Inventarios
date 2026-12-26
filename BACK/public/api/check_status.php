<?php
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=UTF-8');

$userId = (int)($_SESSION['user']['id'] ?? 0);
if ($userId <= 0) {
    echo json_encode(['ok' => false, 'no_leidas' => 0]);
    exit;
}

try {
    $st = $conexion->prepare("SELECT COUNT(*) FROM notificaciones WHERE usuario_id = ? AND leida = 0");
    $st->execute([$userId]);
    echo json_encode(['ok' => true, 'no_leidas' => (int)$st->fetchColumn()]);
} catch (Exception $e) {
    echo json_encode(['ok' => false, 'no_leidas' => 0]);
}