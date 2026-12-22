<?php
/* ajax_verificar_otp.php — Comprueba que el código PIN ingresado coincida y esté vigente */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// Validar que el usuario esté autenticado
if (!isset($_SESSION['user']['id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no válida o expirada.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['codigo'])) {
    echo json_encode(['success' => false, 'message' => 'Código no recibido.']);
    exit;
}

$codigoIngresado = trim((string)$_POST['codigo']);

if (isset($_SESSION['otp_temporal'])) {
    $otp = $_SESSION['otp_temporal'];
    
    // Validar coincidencia del PIN y que no haya expirado el tiempo de 10 minutos
    if ($otp['codigo'] === $codigoIngresado && time() <= $otp['expira']) {
        // Marca la sesión como verificada para permitir el UPDATE final en actualizar_contacto.php
        $_SESSION['otp_verificado'] = true;
        
        // Opcional: Limpiar el OTP temporal por seguridad una vez usado
        unset($_SESSION['otp_temporal']); 
        
        echo json_encode(['success' => true]);
        exit;
    }
}

echo json_encode(['success' => false, 'message' => 'Código incorrecto o expirado.']);
exit;