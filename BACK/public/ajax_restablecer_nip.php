<?php
/* ajax_restablecer_nip.php — Verifica la contraseña de login (multiformato), descifra datos PII con AES-256, regenera NIP temporal y envía alertas por WhatsApp y PHPMailer (NOM-024-SSA3 / HIPAA) */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

// 1. Cargar la conexión a la base de datos y constantes de cifrado
$dbPath1 = __DIR__ . "/../config/database.php";
$dbPath2 = __DIR__ . "/config/database.php";

if (file_exists($dbPath1)) {
    require_once $dbPath1;
} elseif (file_exists($dbPath2)) {
    require_once $dbPath2;
} else {
    echo json_encode(['success' => false, 'message' => 'No se encontró la configuración de la base de datos.']);
    exit;
}

// 2. Cargar el motor de correo (PHPMailer / SMTP)
$mailPath1 = __DIR__ . "/../config/mail.php";
$mailPath2 = __DIR__ . "/config/mail.php";
if (file_exists($mailPath1)) {
    require_once $mailPath1;
} elseif (file_exists($mailPath2)) {
    require_once $mailPath2;
}

// 3. Cargar el módulo del bot de WhatsApp
$waPath1 = __DIR__ . "/../config/whatsapp_bot.php";
$waPath2 = __DIR__ . "/config/whatsapp_bot.php";
$waPath3 = __DIR__ . "/../config/whatsapp.php";
$waPath4 = __DIR__ . "/config/whatsapp.php";

if (file_exists($waPath1)) require_once $waPath1;
elseif (file_exists($waPath2)) require_once $waPath2;
elseif (file_exists($waPath3)) require_once $waPath3;
elseif (file_exists($waPath4)) require_once $waPath4;

// 4. Función de verificación de contraseña multiformato (Bcrypt, Texto Plano, MD5, SHA256)
function verificarPasswordMultiformato($ingresada, $hashBD) {
    if (empty($ingresada) || empty($hashBD)) {
        return false;
    }
    // 1. Verificación estándar con password_verify (Bcrypt / Argon2)
    if (password_verify($ingresada, $hashBD)) {
        return true;
    }
    // 2. Comparación directa si está almacenada en texto plano
    if ($ingresada === $hashBD) {
        return true;
    }
    // 3. Comparación si está almacenada en hash MD5
    if (md5($ingresada) === strtolower($hashBD)) {
        return true;
    }
    // 4. Comparación si está almacenada en hash SHA256
    if (hash('sha256', $ingresada) === strtolower($hashBD)) {
        return true;
    }
    return false;
}

// 5. Validar sesión activa de usuario
if (!isset($_SESSION['user']['id'])) {
    echo json_encode(['success' => false, 'message' => 'Sesión no válida o expirada. Por favor, inicia sesión de nuevo.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['password'])) {
    echo json_encode(['success' => false, 'message' => 'Por favor ingresa tu contraseña actual para continuar.']);
    exit;
}

$idUser = (int)$_SESSION['user']['id'];
$passwordIngresada = (string)$_POST['password'];
$passwordTrim = trim($passwordIngresada);
$keyAES = defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : 'SecureBlood_HIPAA_SecretKey_2026_AES256#';

try {
    // 6. Consultar usuario descifrando el teléfono con parámetros unívocos (:key1 y :key2)
    $sql = "SELECT u.password, u.nombre, u.correo,
                   CAST(AES_DECRYPT(u.telefono, :key1) AS CHAR) AS tel_u_dec,
                   CAST(AES_DECRYPT(d.telefono, :key2) AS CHAR) AS tel_d_dec,
                   u.telefono AS raw_u_tel,
                   d.telefono AS raw_d_tel
            FROM users u
            LEFT JOIN donantes d ON (d.user_id = u.id OR (d.user_id IS NULL AND LOWER(d.nombre) = LOWER(u.nombre)))
            WHERE u.id = :id
            ORDER BY d.id DESC LIMIT 1";

    $stmt = $conexion->prepare($sql);
    $stmt->execute([
        ':key1' => $keyAES,
        ':key2' => $keyAES,
        ':id'   => $idUser
    ]);
    $userRow = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$userRow || empty($userRow['password'])) {
        echo json_encode(['success' => false, 'message' => 'Usuario no encontrado en la base de datos.']);
        exit;
    }

    // 7. Validar coincidencia de contraseña (probando versión con y sin trim)
    $esValida = verificarPasswordMultiformato($passwordTrim, $userRow['password']) ||
                verificarPasswordMultiformato($passwordIngresada, $userRow['password']);

    if (!$esValida) {
        echo json_encode(['success' => false, 'message' => 'La contraseña ingresada es incorrecta. Inténtalo de nuevo.']);
        exit;
    }

    // 8. Generar NIP temporal aleatorio de 4 dígitos
    $nuevoNipTemporal = sprintf("%04d", mt_rand(1000, 9999));

    // 9. Actualizar en la base de datos marcando nip_configurado = 0
    $upd = $conexion->prepare("UPDATE users SET nip_firma = ?, nip_configurado = 0 WHERE id = ?");
    $upd->execute([$nuevoNipTemporal, $idUser]);

    // 10. Sincronizar variables de sesión activa
    $_SESSION['user']['nip_firma'] = $nuevoNipTemporal;
    $_SESSION['user']['nip_configurado'] = 0;

    // 11. Resolver teléfono descifrado con fallback
    $telBruto = !empty($userRow['tel_u_dec']) ? $userRow['tel_u_dec'] : (!empty($userRow['tel_d_dec']) ? $userRow['tel_d_dec'] : (!empty($userRow['raw_u_tel']) ? $userRow['raw_u_tel'] : ($userRow['raw_d_tel'] ?? '')));
    $telLimpio = preg_replace('/\D/', '', (string)$telBruto);

    $nombreUsuario = $userRow['nombre'] ?? 'Usuario';
    $correoUsuario = trim((string)($userRow['correo'] ?? ''));

   // 12. Despachar Alerta de Seguridad por WhatsApp mediante la función nativa
    if (strlen($telLimpio) === 10) {
        $msgWa = "ALERTA DE SEGURIDAD SECUREBLOOD\n\nHola " . $nombreUsuario . ", se ha verificado tu identidad para restablecer tu NIP de Firma Digital Sanitaria.\n\nTu NIP temporal de activación es: *" . $nuevoNipTemporal . "*\n\nSi tú no realizaste esta solicitud, tu contraseña de inicio de sesión podría estar comprometida.";

        // Asegúrate de requerir el archivo del bot al inicio de tu script si no lo has hecho
        require_once __DIR__ . '/config/whatsapp_bot.php';
        
        // Usamos la función nativa que ya maneja correctamente el endpoint y el formato JSON
        $respuestaWa = enviarWhatsAppAutomatico($telLimpio, $msgWa);
        
        if (($respuestaWa['status'] ?? '') !== 'success') {
            error_log("Error al enviar WhatsApp en recuperación de NIP: " . ($respuestaWa['message'] ?? 'Desconocido'));
        }
    }
    // 13. Despachar Alerta de Seguridad por Correo Electrónico con PHPMailer
    if (!empty($correoUsuario) && filter_var($correoUsuario, FILTER_VALIDATE_EMAIL)) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'Desconocida';
        $navegador = $_SERVER['HTTP_USER_AGENT'] ?? 'Navegador no identificado';
        $fecha = date('d/m/Y H:i:s');

        if (function_exists('correoAlertaSeguridad') && function_exists('enviarCorreo')) {
            list($html, $texto) = correoAlertaSeguridad($nombreUsuario, $ip, $navegador, $fecha);
            $asunto = "Alerta de Seguridad Crítica: Verificación de NIP de Firma Digital";
            @enviarCorreo($correoUsuario, $asunto, $html, $texto);
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Identidad verificada exitosamente. Se ha generado tu nuevo NIP temporal y enviado la alerta a tu WhatsApp y correo electrónico.'
    ]);
    exit;

} catch (Throwable $e) {
    error_log("Error en ajax_restablecer_nip.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error interno de servidor al procesar la solicitud.']);
    exit;
}