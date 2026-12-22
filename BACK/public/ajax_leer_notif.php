<?php
/* ajax_leer_notif.php — Marca una notificación como leída en la base de datos */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php'; // Ajusta la ruta a tu database.php si es necesario

// Verificar que sea una petición válida y que el usuario esté logueado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id']) && isset($_SESSION['user']['id'])) {
    try {
        $stmt = $conexion->prepare("UPDATE notificaciones SET leida = 1 WHERE id = ? AND usuario_id = ?");
        $stmt->execute([$_POST['id'], $_SESSION['user']['id']]);
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Error de BD']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Petición no válida']);
}