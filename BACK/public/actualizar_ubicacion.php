<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user']['id'])) {
    header("Location: login.php");
    exit;
}

$id = (int)$_SESSION['user']['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $estado    = trim($_POST['estado'] ?? '');
    $municipio = trim($_POST['municipio'] ?? '');
    $direccion = trim($_POST['direccion'] ?? '');

    if (empty($estado) || empty($municipio) || empty($direccion)) {
        $_SESSION['flash'] = ['error', 'Todos los campos de la ubicación geográfica son obligatorios.'];
        header("Location: perfil.php");
        exit;
    }

    try {
        // 1. Actualizar en la tabla de usuarios generales
        $stmtU = $conexion->prepare("UPDATE users SET estado = ?, municipio = ?, direccion = ? WHERE id = ?");
        $stmtU->execute([$estado, $municipio, $direccion, $id]);

        // 2. Actualizar y cifrar en la tabla de donantes (HIPAA Compliant)
        $key = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : 'SecureBlood_HIPAA_SecretKey_2026_AES256#';
        
        $stmtD = $conexion->prepare("UPDATE donantes 
                                     SET estado = ?, 
                                         municipio = ?, 
                                         direccion = AES_ENCRYPT(?, ?) 
                                     WHERE user_id = ? 
                                        OR (user_id IS NULL AND LOWER(nombre) = (SELECT LOWER(nombre) FROM users WHERE id = ? LIMIT 1))");
        $stmtD->execute([$estado, $municipio, $direccion, $key, $id, $id]);

        $_SESSION['flash'] = ['ok', 'Ubicación geográfica actualizada correctamente.'];
    } catch (Throwable $ex) {
        error_log("Error en actualizar_ubicacion.php: " . $ex->getMessage());
        $_SESSION['flash'] = ['error', 'Ocurrió un error al guardar los datos de ubicación.'];
    }
}

header("Location: perfil.php");
exit;