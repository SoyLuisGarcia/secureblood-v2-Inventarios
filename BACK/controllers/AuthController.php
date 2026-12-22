<?php
define('OMITIR_VALIDACION_SESION', true);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../config/database.php";
require_once "../config/seguridad.php";   // incluye mail.php
require_once "../models/User.php";
require_once "../middleware/auth.php";    // Incluyo auth para tener acceso a notificarAdmins()

// URL Base dinámica alineada a la publicación en ngrok
$baseURL = defined('APP_URL') && APP_URL !== '' 
    ? APP_URL 
    : 'https://musty-faceless-wise.ngrok-free.dev/banco_sangre/BACK/public';

// Llave secreta para cookies, consumida desde variables de entorno o constante
$secretKey = $_ENV['SECRET_KEY'] ?? (defined('SECRET_KEY') ? SECRET_KEY : 'DEFAULT_FALLBACK_KEY_REPLACE_ME');

function volverLogin($mensaje = null)
{
    global $baseURL;
    if ($mensaje !== null) { $_SESSION['error'] = $mensaje; }
    header("Location: $baseURL/login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $db = $conexion;
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $userModel = new User($db);

    // =========================
    // REGISTRO
    // =========================
    if (isset($_POST['action']) && $_POST['action'] === 'register') {

        $userModel->register(
            $_POST['nombre'],
            $_POST['correo'],
            $_POST['telefono'],
            $_POST['password']
        );

        header("Location: $baseURL/login.php?registrado=1");
        exit;
    }

    // =========================
    // LOGIN (con verificación reCAPTCHA, 2FA e Inmunidad de 30 días)
    // =========================
    if (isset($_POST['action']) && $_POST['action'] === 'login') {

        $correoIn = trim($_POST['correo'] ?? '');
        $passIn   = $_POST['password'] ?? '';
        $recaptchaResponse = $_POST['g-recaptcha-response'] ?? '';

        // 0) Validar Google reCAPTCHA v2
        $recaptchaSecret = '6LdtBwMuAAAAAGJ7rPhIrjaw_C4SDnAimUQrD-vG';
        $verifyUrl = 'https://www.google.com/recaptcha/api/siteverify';
        
        $responseData = null;

        if (function_exists('curl_init')) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $verifyUrl);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'secret'   => $recaptchaSecret,
                'response' => $recaptchaResponse,
                'remoteip' => sg_obtener_ip_real()
            ]));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); 
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $response = curl_exec($ch);
            curl_close($ch);
            
            if ($response !== false) {
                $responseData = json_decode($response, true);
            }
        }

        if (empty($responseData)) {
            $opts = [
                'http' => [
                    'method'  => 'POST',
                    'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                    'content' => http_build_query([
                        'secret'   => $recaptchaSecret,
                        'response' => $recaptchaResponse,
                        'remoteip' => sg_obtener_ip_real()
                    ]),
                    'timeout' => 10
                ],
                'ssl' => [
                    'verify_peer'      => true,
                    'verify_peer_name' => true,
                ]
            ];
            $context  = stream_context_create($opts);
            $response = @file_get_contents($verifyUrl, false, $context);
            if ($response !== false) {
                $responseData = json_decode($response, true);
            }
        }

        if (empty($responseData['success'])) {
            volverLogin("Por favor, confirma que no eres un robot completando el reCAPTCHA.");
        }

        $clave = strtolower($correoIn);

        try {
            // 1) ¿Está bloqueado actualmente?
            $resta = sg_bloqueo_restante($db, $clave);
            if ($resta > 0) {
                $min = (int)ceil($resta / 60);
                
                sg_registrar_bitacora($db, $correoIn, 'LOGIN_DENEGADO', "Intento de acceso mientras la cuenta está bloqueada");
                
                volverLogin("Tu acceso está bloqueado temporalmente por intentos fallidos. "
                          . "Intenta de nuevo en $min minuto(s) o cambia tu contraseña con «¿Olvidaste tu contraseña?».");
            }

            // 2) Intentar iniciar sesión
            $user = $userModel->login($correoIn, $passIn);

            if ($user) {

                sg_limpiar_intentos($db, $clave);
                session_regenerate_id(true);

                $rolBD = strtolower(trim($user['rol'] ?? ($user['permiso'] ?? 'usuario')));
                $user['rol']     = $rolBD;
                $user['permiso'] = $rolBD;

                // VERIFICAR DISPOSITIVO DE CONFIANZA (30 DÍAS)
                $cookieName = '2fa_trusted_' . md5($user['id']);
                $hasTrustedCookie = isset($_COOKIE[$cookieName]) && $_COOKIE[$cookieName] === hash('sha256', $user['id'] . $secretKey);

                if ($hasTrustedCookie) {
                    $_SESSION['user'] = $user;

                    sg_registrar_bitacora($db, $correoIn, 'LOGIN_EXITO', 'Inicio de sesión exitoso (Dispositivo recordado por 30 días)', $user['id'], $user['rol']);

                    $fechaUltimoCambio = new DateTime($user['password_updated_at'] ?? $user['created_at'] ?? 'now');
                    $hoy = new DateTime();
                    $diasTranscurridos = $hoy->diff($fechaUltimoCambio)->days;

                    if ($diasTranscurridos >= 90) {
                        header("Location: $baseURL/cambiar_password_expirada.php");
                        exit;
                    }

                    if (in_array($rolBD, ['admin', 'medico', 'doctor', 'laboratorio', 'recepcion'], true)) {
                        if ($rolBD === 'laboratorio') {
                            header("Location: $baseURL/laboratorio.php");
                        } elseif ($rolBD === 'recepcion') {
                            header("Location: $baseURL/citas_admin.php");
                        } else {
                            header("Location: $baseURL/dashboard_admin.php");
                        }
                    } else {
                        header("Location: $baseURL/dashboard.php");
                    }
                    exit;
                }

                $_SESSION['2fa_pending_user'] = $user;
                $codigoOtp = sprintf("%06d", random_int(0, 999999));
                $_SESSION['2fa_code'] = $codigoOtp;
                $_SESSION['2fa_expires'] = time() + 600;

                if (function_exists('enviarCorreo')) {
                    $nombreUser = $user['nombre'] ?? 'Usuario';
                    if (function_exists('plantillaCorreo2FA')) {
                        [$htmlMsg, $textoMsg] = plantillaCorreo2FA($nombreUser, $codigoOtp, 10);
                    } else {
                        $htmlMsg = "<h2>Código de Verificación</h2><p>Tu código es: <b>$codigoOtp</b></p>";
                        $textoMsg = "Tu código es: $codigoOtp";
                    }
                    enviarCorreo($user['correo'], "Tu código de verificación - Banco de Sangre", $htmlMsg, $textoMsg);
                }

                if (!empty($user['telefono'])) {
                    require_once __DIR__ . '/../config/whatsapp_bot.php';
                    if (function_exists('enviarWhatsAppAutomatico')) {
                        $mensajeWa = "*BANCO DE SANGRE - VERIFICACIÓN 2FA*\n\n"
                                   . "Hola *" . trim($user['nombre']) . "*, tu código de acceso para iniciar sesión es: *" . $codigoOtp . "*\n\n"
                                   . "Válido durante 10 minutos.";
                        enviarWhatsAppAutomatico($user['telefono'], $mensajeWa, null, true);
                    }
                }

                header("Location: $baseURL/verificar_2fa.php");
                exit;
            }

            // 3) Contraseña incorrecta
            $r = sg_registrar_fallo($db, $clave);

            if ($r['quedan'] <= 1 || $r['recien']) { 
                $stmtU = $db->prepare("SELECT nombre, correo, telefono FROM users WHERE LOWER(correo) = ?");
                $stmtU->execute([$clave]);
                $datosU = $stmtU->fetch(PDO::FETCH_ASSOC);

                if ($datosU) {
                    $ipUser = sg_obtener_ip_real();
                    $navegadorUser = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Desconocido', 0, 50);
                    
                    date_default_timezone_set('America/Mexico_City');
                    $fechaTexto = date("d \d\\e F, h:i a");

                    if (function_exists('correoAlertaSeguridad')) {
                        [$htmlAlerta, $textoAlerta] = correoAlertaSeguridad($datosU['nombre'], $ipUser, $navegadorUser, $fechaTexto);
                        enviarCorreo($datosU['correo'], "Alerta de seguridad crítica", $htmlAlerta, $textoAlerta);
                    }

                    if (!empty($datosU['telefono'])) {
                        require_once __DIR__ . '/../config/whatsapp_bot.php';
                        if (function_exists('enviarWhatsAppAutomatico')) {
                            $urlRecuperar = "$baseURL/olvide_password.php";
                            
                            $mensajeWa = "*ALERTA CRÍTICA DE SEGURIDAD - SECUREBLOOD*\n\n"
                                       . "Hola *" . trim($datosU['nombre']) . "*, el sistema evitó un intento de acceso sospechoso a tu cuenta.\n\n"
                                       . "*Dispositivo:* " . $navegadorUser . "\n"
                                       . "*IP:* " . $ipUser . "\n"
                                       . "*Fecha:* " . $fechaTexto . "\n\n"
                                       . "Si no fuiste tú, te recomendamos cambiar tu contraseña de inmediato ingresando aquí:\n"
                                       . $urlRecuperar;
                                
                            enviarWhatsAppAutomatico($datosU['telefono'], $mensajeWa, null, true);
                        }
                    }
                }
            }

            if ($r['recien']) {
                sg_registrar_bitacora($db, $correoIn, 'BLOQUEO', 'Cuenta bloqueada por superar el máximo de intentos permitidos');
                try {
                    sg_enviar_recuperacion($db, $clave, 'bloqueo');
                } catch (Throwable $e) {
                    error_log('[AUTH] No se pudo enviar correo: ' . $e->getMessage());
                }
                
                // --- INYECCIÓN DE LA ALERTA PARA ADMINISTRADORES ---
                if (function_exists('notificarAdmins')) {
                    notificarAdmins(
                        $db, 
                        'seguridad', 
                        'alta', 
                        'Bloqueo de Cuenta', 
                        "La cuenta vinculada al correo {$correoIn} fue bloqueada tras múltiples intentos fallidos de inicio de sesión.",
                        'admin/usuarios.php' 
                    );
                }

                // Activo el flag para que login.php muestre tu interfaz de cuenta bloqueada
                $_SESSION['bloqueado'] = true;

                volverLogin("Superaste los " . LOGIN_MAX_INTENTOS . " intentos permitidos. Por seguridad no podrás iniciar sesión durante "
                          . LOGIN_BLOQUEO_MIN . " minutos. Te enviamos correos de seguridad al respecto.");
            }

            if ($r['bloqueado']) {
                $min = (int)ceil($r['segundos'] / 60);
                volverLogin("Tu acceso está bloqueado temporalmente. Intenta de nuevo en $min minuto(s).");
            }

            $q = $r['quedan'];
            sg_registrar_bitacora($db, $correoIn, 'LOGIN_FALLIDO', "Contraseña incorrecta. Quedan $q intentos");
            
            volverLogin("Correo o contraseña incorrectos. Te quedan $q intento(s) antes de que se bloquee el acceso.");

        } catch (Throwable $e) {
            error_log('[AUTH] Error en login: ' . $e->getMessage());
            volverLogin("Ocurrió un error al iniciar sesión. Intenta de nuevo.");
        }

    }

    // =========================
    // VERIFICACIÓN CÓDIGO 2FA
    // =========================
    if (isset($_POST['action']) && $_POST['action'] === 'verify_2fa') {
        if (!isset($_SESSION['2fa_pending_user'])) {
            volverLogin();
        }

        $codeEntered = trim($_POST['code'] ?? '');

        if (time() > ($_SESSION['2fa_expires'] ?? 0)) {
            $_SESSION['error_2fa'] = "El código ha expirado. Por favor solicita uno nuevo.";
            header("Location: $baseURL/verificar_2fa.php");
            exit;
        }

        if ($codeEntered === ($_SESSION['2fa_code'] ?? '')) {
            $user = $_SESSION['2fa_pending_user'];
            $_SESSION['user'] = $user;

            if (!empty($_POST['remember_device'])) {
                $cookieName = '2fa_trusted_' . md5($user['id']);
                $cookieValue = hash('sha256', $user['id'] . $secretKey);
                setcookie($cookieName, $cookieValue, time() + (86400 * 30), "/", "", false, true);
            }

            unset($_SESSION['2fa_pending_user'], $_SESSION['2fa_code'], $_SESSION['2fa_expires']);

            sg_registrar_bitacora($db, $user['correo'], 'LOGIN_2FA_EXITO', 'Inicio de sesión exitoso completando verificación 2FA', $user['id'], $user['rol']);

            $fechaUltimoCambio = new DateTime($user['password_updated_at'] ?? $user['created_at'] ?? 'now');
            $hoy = new DateTime();
            $diasTranscurridos = $hoy->diff($fechaUltimoCambio)->days;

            if ($diasTranscurridos >= 90) {
                header("Location: $baseURL/cambiar_password_expirada.php");
                exit;
            }

            $rolBD = $user['rol'];
            if (in_array($rolBD, ['admin', 'medico', 'doctor', 'laboratorio', 'recepcion'], true)) {
                if ($rolBD === 'laboratorio') {
                    header("Location: $baseURL/laboratorio.php");
                } elseif ($rolBD === 'recepcion') {
                    header("Location: $baseURL/citas_admin.php");
                } else {
                    header("Location: $baseURL/dashboard_admin.php");
                }
            } else {
                header("Location: $baseURL/dashboard.php");
            }
            exit;
        } else {
            $_SESSION['error_2fa'] = "Código de verificación incorrecto. Intenta de nuevo.";
            header("Location: $baseURL/verificar_2fa.php");
            exit;
        }
    }

    // =========================
    // REENVIAR CÓDIGO 2FA
    // =========================
    if (isset($_POST['action']) && $_POST['action'] === 'resend_2fa') {
        if (isset($_SESSION['2fa_pending_user'])) {
            $user = $_SESSION['2fa_pending_user'];
            $codigoOtp = sprintf("%06d", random_int(0, 999999));
            $_SESSION['2fa_code'] = $codigoOtp;
            $_SESSION['2fa_expires'] = time() + 600;

            if (function_exists('enviarCorreo')) {
                $nombreUser = $user['nombre'] ?? 'Usuario';
                if (function_exists('plantillaCorreo2FA')) {
                    [$htmlMsg, $textoMsg] = plantillaCorreo2FA($nombreUser, $codigoOtp, 10);
                } else {
                    $htmlMsg = "<h2>Código de Verificación</h2><p>Tu código es: <b>$codigoOtp</b></p>";
                    $textoMsg = "Tu código es: $codigoOtp";
                }
                enviarCorreo($user['correo'], "Tu código de verificación - Banco de Sangre", $htmlMsg, $textoMsg);
            }

            if (!empty($user['telefono'])) {
                require_once __DIR__ . '/../config/whatsapp_bot.php';
                if (function_exists('enviarWhatsAppAutomatico')) {
                    $mensajeWa = "*BANCO DE SANGRE - NUEVO CÓDIGO 2FA*\n\n"
                               . "Hola *" . trim($user['nombre']) . "*, tu nuevo código de acceso es: *" . $codigoOtp . "*\n\n"
                               . "Válido durante 10 minutos.";
                    enviarWhatsAppAutomatico($user['telefono'], $mensajeWa, null, true);
                }
            }

            $_SESSION['error_2fa'] = "Se ha enviado un nuevo código a tu correo y/o WhatsApp.";
        }
        header("Location: $baseURL/verificar_2fa.php");
        exit;
    }

} else {
    volverLogin();
}