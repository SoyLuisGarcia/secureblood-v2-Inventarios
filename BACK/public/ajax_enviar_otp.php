<?php
/* ajax_enviar_otp.php — Genera el código OTP de 6 dígitos y lo envía vía WhatsApp */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../config/whatsapp_bot.php";

header('Content-Type: application/json; charset=utf-8');

// Validar que el usuario esté autenticado por seguridad
if (!isset($_SESSION['user']['id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no válida o expirada.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['telefono'])) {
    echo json_encode(['success' => false, 'message' => 'Solicitud inválida o falta el número telefónico.']);
    exit;
}

$telefono = preg_replace('/\D/', '', (string)$_POST['telefono']);

if (strlen($telefono) !== 10) {
    echo json_encode(['success' => false, 'message' => 'El número telefónico debe contener exactamente 10 dígitos.']);
    exit;
}

try {
    // Resetear cualquier autorización de verificación previa
    unset($_SESSION['otp_verificado']);

    // Generar código numérico aleatorio de 6 dígitos
    $codigo = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    // Guardar en la sesión del servidor con expiración de 10 minutos
    $_SESSION['otp_temporal'] = [
        'codigo'   => $codigo,
        'telefono' => $telefono,
        'expira'   => time() + 600
    ];

    // Enviar código por WhatsApp utilizando la función centralizada
    $resultado = enviarCodigoOtpWhatsApp($telefono, $codigo);

    if (isset($resultado['status']) && $resultado['status'] === 'success') {
        echo json_encode(['success' => true, 'message' => 'Código enviado correctamente.']);
    } else {
        echo json_encode([
            'success' => false, 
            'message' => $resultado['message'] ?? 'Error al conectar con el bot de WhatsApp.'
        ]);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => 'Ocurrió un error interno al generar el código.']);
}
exit;