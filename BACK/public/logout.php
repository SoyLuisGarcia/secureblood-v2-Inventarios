<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../config/database.php"; 
require_once "../config/seguridad.php"; 

if (!empty($_SESSION['user'])) {
    $u = $_SESSION['user'];
    
    // Determinar la razón del cierre de sesión
    $motivo = isset($_GET['reason']) && $_GET['reason'] === 'timeout' 
              ? 'CIERRE_INACTIVIDAD_HIPAA' 
              : 'CERRAR_SESION';
              
    $descripcion = $motivo === 'CIERRE_INACTIVIDAD_HIPAA'
                   ? 'El sistema cerró la sesión automáticamente por 15 minutos de inactividad.'
                   : 'El usuario cerró sesión voluntariamente.';
    
    // 1. Registrar evento en la bitácora
    try {
        sg_registrar_bitacora(
            $conexion, 
            $u['correo'], 
            $motivo, 
            $descripcion, 
            $u['id'], 
            $u['rol'] ?? 'usuario'
        );
    } catch (Throwable $e) {
        error_log('[LOGOUT] Error registrando bitácora: ' . $e->getMessage());
    }
}

// 2. Limpiar variables de sesión activa
$_SESSION = array();

// 3. Destruir la cookie de la sesión PHP actual (PHPSESSID)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Destruir la sesión en el servidor
session_destroy();

// 5. Encabezados para evitar la memoria caché del navegador (Regla estricta)
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// 6. Redirigir explícitamente a login.php
// Si fue timeout, enviamos un parámetro para que el login muestre un aviso
if (isset($_GET['reason']) && $_GET['reason'] === 'timeout') {
    header("Location: login.php?msg=timeout");
} else {
    header("Location: login.php");
}
exit;