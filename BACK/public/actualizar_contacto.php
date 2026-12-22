<?php
/* actualizar_contacto.php — Procesa los cambios de perfil y exige verificación OTP si cambió el teléfono */

require_once "../middleware/auth.php";
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$id = (int)($_SESSION['user']['id'] ?? 0);

if ($id <= 0) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $curp            = strtoupper(trim($_POST['curp'] ?? ''));
    $fechaNacimiento = trim($_POST['fecha_nacimiento'] ?? '');
    $sexo            = trim($_POST['sexo'] ?? '');
    $correo          = trim($_POST['correo'] ?? '');
    $telefono        = preg_replace('/\D/', '', trim($_POST['telefono'] ?? ''));

    // Calcular edad desde fecha de nacimiento
    $edad = null;
    if (!empty($fechaNacimiento)) {
        $fechaNacObj = new DateTime($fechaNacimiento);
        $hoyObj      = new DateTime();
        $edad        = $hoyObj->diff($fechaNacObj)->y;

        if ($edad < 18 || $edad > 75) {
            $_SESSION['flash'] = ['err', 'La edad debe estar entre 18 y 75 años para el expediente de perfil.'];
            header("Location: perfil.php");
            exit;
        }
    }

    // Obtener teléfono actual guardado en la base de datos
    $stmtActual = $conexion->prepare("SELECT telefono FROM users WHERE id = ?");
    $stmtActual->execute([$id]);
    $telActual = preg_replace('/\D/', '', (string)$stmtActual->fetchColumn());

    // 1. Detectar si el usuario cambió su número
    if ($telefono !== '' && $telefono !== $telActual) {
        
        // 2. Comprobar si la sesión de verificación fue aprobada por ajax_verificar_otp.php
        if (empty($_SESSION['otp_verificado']) || $_SESSION['otp_verificado'] !== true) {
            // Bloquear y regresar con error
            $_SESSION['flash'] = ['err', 'Debes verificar tu nuevo número de WhatsApp antes de guardar los cambios.'];
            header("Location: perfil.php");
            exit;
        }
    }

    try {
        // Actualizar datos en la tabla de usuarios
        $stmt = $conexion->prepare("UPDATE users SET 
            curp = ?, 
            edad = ?, 
            sexo = ?, 
            correo = ?, 
            telefono = ? 
            WHERE id = ?");
        $stmt->execute([$curp, $edad, $sexo, $correo, $telefono, $id]);

        // Actualizar expediente en la tabla de donantes si existe
        $stmtD = $conexion->prepare("UPDATE donantes SET 
            curp = IF(? != '', ?, curp),
            telefono = IF(? != '', ?, telefono)
            WHERE user_id = ?");
        $stmtD->execute([$curp, $curp, $telefono, $telefono, $id]);

        // Actualizar sesión activa
        if (!empty($_SESSION['user'])) {
            $_SESSION['user']['correo']   = $correo;
            $_SESSION['user']['telefono'] = $telefono;
        }

        // 3. Una vez guardado exitosamente en la BD, destruimos la sesión de verificación por seguridad
        unset($_SESSION['otp_temporal'], $_SESSION['otp_verificado'], $_SESSION['requiere_otp_tel']);

        $_SESSION['flash'] = ['ok', 'Datos de identificación y contacto actualizados correctamente.'];
    } catch (PDOException $e) {
        $_SESSION['flash'] = ['err', 'No se pudieron actualizar los datos: ' . $e->getMessage()];
    }
}

header("Location: perfil.php");
exit;