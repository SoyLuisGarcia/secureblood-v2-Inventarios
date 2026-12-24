<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// DefiniciÃ³n de la URL base absoluta para evitar fallos de ruta desde subcarpetas como /reportes/
$rutaBase = defined('APP_URL') && APP_URL !== '' 
    ? APP_URL 
    : 'https://secureblood-v2-inventarios-production.up.railway.app/BACK/public';

// RedirecciÃ³n limpia a login si no hay sesiÃ³n activa
if (!isset($_SESSION['user']) && !defined('OMITIR_VALIDACION_SESION')) {
    header("Location: $rutaBase/login.php");  
    exit;
}

// Control de Inactividad de SesiÃ³n (Cierre automÃ¡tico por norma de seguridad)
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
 * Retorna el rol del usuario autenticado de forma estandarizada en minÃºsculas.
 * Verifica tanto 'rol' como 'permiso' para evitar inconsistencias de sesiÃ³n.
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
        return in_array(obtenerRolUsuario(), ['admin', 'administrador'], true);
    }
}

/**
 * Verifica si el usuario tiene rol de Personal MÃ©dico o Admin.
 */
if (!function_exists('esMedico')) {
    function esMedico() {
        return in_array(obtenerRolUsuario(), ['admin', 'medico', 'doctor'], true);
    }
}

/**
 * Verifica si el usuario es del Ã¡rea de RecepciÃ³n.
 */
if (!function_exists('esRecepcion')) {
    function esRecepcion() {
        return obtenerRolUsuario() === 'recepcion';
    }
}

/**
 * Verifica si el usuario pertenece al Laboratorio o Control SerolÃ³gico (QuÃ­mico / Analista).
 */
if (!function_exists('esQuimico')) {
    function esQuimico() {
        return in_array(obtenerRolUsuario(), ['admin', 'quimico', 'laboratorio', 'analista'], true);
    }
}

/**
 * Restringe el acceso a una pÃ¡gina segÃºn los roles permitidos.
 * El rol 'admin' siempre mantiene acceso global implÃ­cito.
 */
if (!function_exists('requerirRol')) {
    function requerirRol($rolesPermitidos = []) {
        if (!is_array($rolesPermitidos)) {
            $rolesPermitidos = [$rolesPermitidos];
        }
        
        $rolActual = obtenerRolUsuario();
        
        // Administrador conserva acceso total por jerarquÃ­a
        if (in_array($rolActual, ['admin', 'administrador'], true)) {
            return true;
        }

        $normalizados = array_map('strtolower', array_map('trim', $rolesPermitidos));
        if (in_array($rolActual, $normalizados, true)) {
            return true;
        }

        $_SESSION['flash'] = [
            'err', 
            'Acceso denegado: No tienes los permisos necesarios para acceder a este mÃ³dulo.'
        ];
        header("Location: /BACK/public/dashboard_admin.php");
        exit;
    }
}

/**
 * Registra una notificaciÃ³n directa para un usuario especÃ­fico.
 */
if (!function_exists('registrarNotificacion')) {
    function registrarNotificacion($conexion, $usuario_id, $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino = '#') {
        try {
            $stmt = $conexion->prepare("INSERT INTO notificaciones (usuario_id, tipo_alerta, prioridad, titulo, mensaje, url_destino, leida, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
            return $stmt->execute([$usuario_id, $tipo_alerta, $prioridad, $titulo, $mensaje, $url_destino]);
        } catch (Exception $e) {
            error_log("Error al registrar notificaciÃ³n: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * EnvÃ­a una alerta de seguridad u operativa a todos los administradores.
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

/**
 * Retorna el ID de la unidad/hospital asignada al usuario autenticado.
 */
if (!function_exists('obtenerUnidadUsuario')) {
    function obtenerUnidadUsuario() {
        $unidadId = $_SESSION['user']['unidad_id'] ?? ($_SESSION['unidad_id'] ?? 1);
        return (int)$unidadId;
    }
}

if (!function_exists('esAlmacen')) {
    function esAlmacen() {
        return in_array(obtenerRolUsuario(), ['admin', 'administrador', 'almacen'], true);
    }
}

if (!function_exists('esGestor')) {
    function esGestor() {
        return in_array(obtenerRolUsuario(), ['admin', 'administrador', 'gestor'], true);
    }
}


if (!function_exists('esResponsableUnidad')) {
    function esResponsableUnidad() {
        return in_array(obtenerRolUsuario(), ['admin', 'administrador', 'responsable_unidad'], true);
    }
}

if (!function_exists('esPersonalUnidad')) {
    function esPersonalUnidad() {
        return in_array(obtenerRolUsuario(), ['admin', 'administrador', 'responsable_unidad', 'personal_unidad'], true);
    }
}

if (!function_exists('esConsulta')) {
    function esConsulta() {
        return obtenerRolUsuario() === 'consulta';
    }
}
