<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Definición de la URL base absoluta para evitar fallos de ruta desde subcarpetas como /reportes/
$rutaBase = defined('APP_URL') && APP_URL !== '' 
    ? APP_URL 
    : 'https://musty-faceless-wise.ngrok-free.dev/banco_sangre/BACK/public';

// Redirección limpia a login si no hay sesión activa
if (!isset($_SESSION['user']) && !defined('OMITIR_VALIDACION_SESION')) {
    header("Location: $rutaBase/login.php");  
    exit;
}

// Control de Inactividad de Sesión (Cierre automático por norma de seguridad)
if (isset($_SESSION['user']) && !defined('OMITIR_VALIDACION_SESION')) {
    $tiempoInactividadMax = 1800; // 30 minutos por norma sanitaria
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $tiempoInactividadMax)) {
        unset($_SESSION['user']);
        session_unset();
        session_destroy();
        header("Location: $rutaBase/logout.php?reason=timeout");
        exit;
    }
    $_SESSION['last_activity'] = time();
}

/**
 * Retorna el rol del usuario autenticado de forma estandarizada en minúsculas.
 * Verifica tanto 'rol' como 'permiso' para evitar inconsistencias de sesión.
 */
if (!function_exists('obtenerRolUsuario')) {
    function obtenerRolUsuario() {
        $rol = $_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario');
        return strtolower(trim((string)$rol));
    }
}

/**
 * Verifica si el usuario actual es Administrador.
 */
if (!function_exists('esAdmin')) {
    function esAdmin() {
        return obtenerRolUsuario() === 'admin';
    }
}

/**
 * Verifica si el usuario tiene rol de Personal Médico o Admin.
 */
if (!function_exists('esMedico')) {
    function esMedico() {
        return in_array(obtenerRolUsuario(), ['admin', 'medico', 'doctor'], true);
    }
}

/**
 * Verifica si el usuario es del área de Recepción.
 */
if (!function_exists('esRecepcion')) {
    function esRecepcion() {
        return obtenerRolUsuario() === 'recepcion';
    }
}

/**
 * Verifica si el usuario pertenece al Laboratorio o Control Serológico (Químico / Analista).
 */
if (!function_exists('esQuimico')) {
    function esQuimico() {
        return in_array(obtenerRolUsuario(), ['admin', 'quimico', 'laboratorio', 'analista'], true);
    }
}

/**
 * Restringe el acceso a una página según los roles permitidos.
 * El rol 'admin' siempre mantiene acceso global implícito.
 */
if (!function_exists('requerirRol')) {
    function requerirRol($rolesPermitidos = []) {
        if (!is_array($rolesPermitidos)) {
            $rolesPermitidos = [$rolesPermitidos];
        }
        
        $rolActual = obtenerRolUsuario();
        
        // Administrador conserva acceso total por jerarquía
        if ($rolActual === 'admin') {
            return true;
        }

        $normalizados = array_map('strtolower', array_map('trim', $rolesPermitidos));
        if (in_array($rolActual, $normalizados, true)) {
            return true;
        }

        $_SESSION['flash'] = [
            'err', 
            'Acceso denegado: No tienes los permisos necesarios para acceder a este módulo.'
        ];
        header("Location: dashboard.php");
        exit;
    }
}

/**
 * Registra una notificación directa para un usuario específico.
 */
if (!function_exists('registrarNotificacion')) {
    function registrarNotificacion($conexion, $usuario_id, $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino = '#') {
        try {
            $stmt = $conexion->prepare("INSERT INTO notificaciones (usuario_id, tipo_alerta, prioridad, titulo, mensaje, url_destino, leida, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
            return $stmt->execute([$usuario_id, $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino]);
        } catch (Exception $e) {
            error_log("Error al registrar notificación: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Envía una alerta de seguridad u operativa a todos los administradores.
 */
if (!function_exists('notificarAdmins')) {
    function notificarAdmins($conexion, $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino = '#') {
        try {
            $filtroRol = ($tipo_alerta === 'clinica') ? "rol IN ('admin', 'medico', 'doctor')" : "rol = 'admin'";
            $stmt = $conexion->query("SELECT id FROM users WHERE $filtroRol");
            $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($admins as $admin) {
                registrarNotificacion($conexion, $admin['id'], $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino);
            }
            return true;
        } catch (Exception $e) {
            error_log("Error al notificar admins: " . $e->getMessage());
            return false;
        }
    }
}