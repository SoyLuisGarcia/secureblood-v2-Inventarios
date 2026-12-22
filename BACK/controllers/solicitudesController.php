<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = $_POST['token'] ?? '';
    $accion = $_POST['accion'] ?? '';

    // Validar token de seguridad CSRF
    if (!empty($_SESSION['csrf']) && !hash_equals($_SESSION['csrf'], $token)) {
        $_SESSION['flash'] = ['err', 'La sesión de seguridad expiró o el token de validación es inválido.'];
        header("Location: ../public/solicitudes.php");
        exit;
    }

    // RECHAZO TÉCNICO EN SERVIDOR PARA "PRUEBA CRUZADA / DESPACHAR BOLSA"
    if ($accion === 'despachar_unidad' || $accion === 'prueba_cruzada') {
        if (!esQuimico()) {
            $_SESSION['flash'] = [
                'err', 
                'Acceso Denegado (NOM-253-SSA1-2012): El procesamiento de Pruebas Cruzadas de compatibilidad y el Despacho de hemocomponentes requiere perfil exclusivo de Químico / Laboratorio.'
            ];
            header("Location: ../public/solicitudes.php");
            exit;
        }
    }

    // RECHAZO TÉCNICO EN SERVIDOR PARA "NUEVA SOLICITUD"
    if ($accion === 'crear_solicitud') {
        if (!esMedico() && !esRecepcion() && !esAdmin()) {
            $_SESSION['flash'] = [
                'err', 
                'Acceso Denegado: No tienes los privilegios necesarios para emitir órdenes de transfusión hospitalaria.'
            ];
            header("Location: ../public/solicitudes.php");
            exit;
        }
    }
}