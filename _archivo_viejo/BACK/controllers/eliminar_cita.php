<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../middleware/auth.php";
require_once "../config/database.php";

// VALIDACIÓN NORMATIVA: Acceso exclusivo para el Administrador
requerirRol(['admin']);

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Captura flexible del ID (vía POST o GET)
$id = (int)($_POST['cita_id'] ?? ($_POST['id'] ?? ($_GET['id'] ?? 0)));

// Validación del Token CSRF en solicitudes POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';
    if (!empty($_SESSION['csrf']) && !hash_equals($_SESSION['csrf'], $token)) {
        $_SESSION['flash'] = ['err', 'La sesión de seguridad expiró o el token de validación es inválido.'];
        header("Location: ../public/citas_admin.php");
        exit;
    }
}

if ($id > 0) {
    try {
        $db->beginTransaction();

        // 1. Eliminar evaluaciones registradas asociadas a esta cita
        $stEv = $db->prepare("DELETE FROM evaluaciones_citas WHERE cita_id = ?");
        $stEv->execute([$id]);

        // 2. Eliminar la cita principal
        $stCita = $db->prepare("DELETE FROM citas WHERE id = ?");
        $stCita->execute([$id]);

        $db->commit();
        $_SESSION['flash'] = ['ok', 'La cita y su historial fueron eliminados permanentemente por el Administrador.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $_SESSION['flash'] = ['err', 'Error al eliminar la cita: ' . $e->getMessage()];
    }
} else {
    $_SESSION['flash'] = ['err', 'ID de cita no válido.'];
}

header("Location: ../public/citas_admin.php");
exit;