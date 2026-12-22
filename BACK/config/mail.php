<?php
/* =====================================================================
   config/mail.php  -  EnvÃ­o de correos con PHPMailer
   ===================================================================== */

foreach (['mail.local.php', 'mail_local.php'] as $f_local) {
    if (file_exists(__DIR__ . '/' . $f_local)) {
        require_once __DIR__ . '/' . $f_local;
        break;
    }
}

function mail_env($nombre, $defecto = '')
{
    $v = getenv($nombre);
    return ($v === false || $v === '') ? $defecto : $v;
}

if (!defined('MAIL_MODO'))      define('MAIL_MODO',      mail_env('MAIL_MODO', 'smtp'));
if (!defined('MAIL_HOST'))      define('MAIL_HOST',      mail_env('MAIL_HOST', 'smtp.gmail.com'));
if (!defined('MAIL_PORT'))      define('MAIL_PORT',      (int)mail_env('MAIL_PORT', 587));
if (!defined('MAIL_SEGURIDAD')) define('MAIL_SEGURIDAD', mail_env('MAIL_SEGURIDAD', 'tls'));
if (!defined('MAIL_USUARIO'))   define('MAIL_USUARIO',   mail_env('MAIL_USUARIO', ''));
if (!defined('MAIL_PASSWORD'))  define('MAIL_PASSWORD',  mail_env('MAIL_PASSWORD', ''));

if (!defined('MAIL_DE_CORREO')) define('MAIL_DE_CORREO', mail_env('MAIL_DE_CORREO', MAIL_USUARIO !== '' ? MAIL_USUARIO : 'no-responder@bancodesangre.local'));
if (!defined('MAIL_DE_NOMBRE')) define('MAIL_DE_NOMBRE', mail_env('MAIL_DE_NOMBRE', 'Banco de Sangre'));

if (!defined('MAIL_SSL_VERIFICAR')) define('MAIL_SSL_VERIFICAR', mail_env('MAIL_SSL_VERIFICAR', '1') !== '0');
if (!defined('MAIL_DEBUG'))         define('MAIL_DEBUG',         mail_env('MAIL_DEBUG', '0') === '1');

/* URL pÃºblica alineada con el VirtualHost y la subcarpeta banco_sangre */
if (!defined('APP_URL')) define('APP_URL', 'https://secureblood-v2-inventarios-production.up.railway.app/BACK/public');

function mail_cargar_phpmailer()
{
    if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) return true;

    $auto = __DIR__ . '/../vendor/autoload.php';
    if (file_exists($auto)) {
        require_once $auto;
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) return true;
    }

    $dir = __DIR__ . '/../PHPMailer/src/';
    if (file_exists($dir . 'PHPMailer.php')) {
        require_once $dir . 'Exception.php';
        require_once $dir . 'PHPMailer.php';
        require_once $dir . 'SMTP.php';
        return true;
    }
    return false;
}

function enviarCorreo($para, $asunto, $html, $texto = '')
{
    if (MAIL_MODO === 'log') {
        $dir = __DIR__ . '/../storage';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
            @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }
        $linea = "==== " . date('Y-m-d H:i:s') . " | Para: $para | Asunto: $asunto ====\n"
               . ($texto ?: strip_tags($html)) . "\n\n";
        @file_put_contents($dir . '/correos.log', $linea, FILE_APPEND);
        return [true, 'MODO LOG: el correo NO se enviÃ³, quedÃ³ en storage/correos.log'];
    }

    if (MAIL_HOST === '') {
        return [false, 'Falta configurar MAIL_HOST.'];
    }
    if (MAIL_USUARIO !== '' && MAIL_PASSWORD === '') {
        return [false, 'Hay MAIL_USUARIO pero falta MAIL_PASSWORD.'];
    }

    if (!mail_cargar_phpmailer()) {
        return [false, 'PHPMailer no estÃ¡ instalado.'];
    }

    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        return [false, 'El correo destino no es vÃ¡lido.'];
    }

    try {
        $m = new \PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host    = MAIL_HOST;
        $m->Port    = (int)MAIL_PORT;
        $m->CharSet = 'UTF-8';
        $m->Timeout = 15;

        if (MAIL_USUARIO !== '') {
            $m->SMTPAuth = true;
            $m->Username = MAIL_USUARIO;
            $m->Password = str_replace(' ', '', MAIL_PASSWORD);
        } else {
            $m->SMTPAuth = false;
        }

        if (MAIL_SEGURIDAD === 'tls') {
            $m->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } elseif (MAIL_SEGURIDAD === 'ssl') {
            $m->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $m->SMTPSecure  = '';
            $m->SMTPAutoTLS = false;
        }

        if (!MAIL_SSL_VERIFICAR) {
            $m->SMTPOptions = ['ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ]];
        }

        if (MAIL_DEBUG) {
            $m->SMTPDebug   = 2;
            $m->Debugoutput = function ($str, $nivel) {
                error_log('[SMTP] ' . trim($str));
            };
        }

        $m->setFrom(MAIL_DE_CORREO, MAIL_DE_NOMBRE);
        $m->addAddress($para);
        $m->isHTML(true);
        $m->Subject = $asunto;
        $m->Body    = $html;
        $m->AltBody = $texto ?: strip_tags($html);
        $m->send();
        return [true, ''];
    } catch (\Throwable $e) {
        error_log('[MAIL] FallÃ³ el envÃ­o a ' . $para . ': ' . $e->getMessage());
        return [false, $e->getMessage()];
    }
}

function correoCodigoVerificacion($nombre, $codigo, $minutos)
{
    $n = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;background:#fbf7f6;padding:30px">'
          . '<div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,.08)">'
          . '<div style="background:#c1121f;background:linear-gradient(120deg,#8f0d1f,#c1121f);color:#ffffff;padding:26px 30px;font-size:20px;font-weight:700">Banco de Sangre</div>'
          . '<div style="padding:30px;color:#2b2d42">'
          . '<p style="font-size:16px;margin:0 0 14px">Hola ' . $n . ',</p>'
          . '<p style="font-size:15px;margin:0 0 20px;color:#555">Usa este cÃ³digo para verificar tu correo y terminar tu registro:</p>'
          . '<div style="text-align:center;font-size:36px;font-weight:700;letter-spacing:10px;color:#c1121f;background:#fdecee;border-radius:12px;padding:18px 0;margin:0 0 20px">' . htmlspecialchars((string)$codigo) . '</div>'
          . '<p style="font-size:14px;color:#555;margin:0 0 8px">El cÃ³digo vence en <b>' . (int)$minutos . ' minutos</b>.</p>'
          . '<p style="font-size:13px;color:#8a8d99;margin:0">Si no solicitaste este registro, ignora este mensaje: nadie podrÃ¡ crear una cuenta con tu correo sin este cÃ³digo.</p>'
          . '</div></div></div>';
    $texto = "Hola $nombre,\n\nTu cÃ³digo de verificaciÃ³n es: $codigo\nVence en $minutos minutos.\n\nSi no solicitaste este registro, ignora este mensaje.";
    return [$html, $texto];
}

function plantillaCorreo2FA($nombre, $codigo, $minutos = 10)
{
    $n = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;background:#fbf7f6;padding:30px">'
          . '<div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,.08)">'
          . '<div style="background:#c1121f;background:linear-gradient(120deg,#8f0d1f,#c1121f);color:#ffffff;padding:26px 30px;font-size:20px;font-weight:700">Banco de Sangre</div>'
          . '<div style="padding:30px;color:#2b2d42">'
          . '<p style="font-size:16px;margin:0 0 14px">Hola ' . $n . ',</p>'
          . '<p style="font-size:15px;margin:0 0 20px;color:#555">Usa este cÃ³digo para verificar tu identidad e iniciar sesiÃ³n en tu cuenta:</p>'
          . '<div style="text-align:center;font-size:36px;font-weight:700;letter-spacing:10px;color:#c1121f;background:#fdecee;border-radius:12px;padding:18px 0;margin:0 0 20px">' . htmlspecialchars((string)$codigo) . '</div>'
          . '<p style="font-size:14px;color:#555;margin:0 0 8px">El cÃ³digo vence en <b>' . (int)$minutos . ' minutos</b>.</p>'
          . '<p style="font-size:13px;color:#8a8d99;margin:0">Si no solicitaste este inicio de sesiÃ³n, te recomendamos cambiar tu contraseÃ±a de inmediato. Nadie podrÃ¡ ingresar sin este cÃ³digo.</p>'
          . '</div></div></div>';
    $texto = "Hola $nombre,\n\nTu cÃ³digo de verificaciÃ³n para iniciar sesiÃ³n en Banco de Sangre es: $codigo\n\nEl cÃ³digo vence en $minutos minutos.";
    return [$html, $texto];
}

function correoRecuperarPassword($nombre, $enlace, $minutos, $motivo = 'olvido')
{
    $n   = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $url = htmlspecialchars($enlace, ENT_QUOTES, 'UTF-8');

    $intro = ($motivo === 'bloqueo')
        ? 'Detectamos varios intentos fallidos de inicio de sesiÃ³n en tu cuenta, por eso la bloqueamos unos minutos por seguridad. Si fuiste tÃº, puedes cambiar tu contraseÃ±a aquÃ­:'
        : 'Recibimos una solicitud para cambiar la contraseÃ±a de tu cuenta. Presiona el botÃ³n para elegir una nueva:';

    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;background:#fbf7f6;padding:30px">'
          . '<div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(0,0,0,.08)">'
          . '<div style="background:#c1121f;background:linear-gradient(120deg,#8f0d1f,#c1121f);color:#ffffff;padding:26px 30px;font-size:20px;font-weight:700">Banco de Sangre</div>'
          . '<div style="padding:30px;color:#2b2d42">'
          . '<p style="font-size:16px;margin:0 0 14px">Hola ' . $n . ',</p>'
          . '<p style="font-size:15px;margin:0 0 22px;color:#555">' . $intro . '</p>'
          . '<p style="text-align:center;margin:0 0 22px"><a href="' . $url . '" style="display:inline-block;background:#c1121f;color:#ffffff;text-decoration:none;font-weight:700;font-size:16px;padding:14px 30px;border-radius:30px">Cambiar mi contraseÃ±a</a></p>'
          . '<p style="font-size:14px;color:#555;margin:0 0 8px">El enlace vence en <b>' . (int)$minutos . ' minutos</b> y solo se puede usar una vez.</p>'
          . '<p style="font-size:12.5px;color:#8a8d99;margin:0 0 8px;word-break:break-all">Si el botÃ³n no funciona, copia y pega este enlace en tu navegador:<br>' . $url . '</p>'
          . '<p style="font-size:13px;color:#8a8d99;margin:0">Si no fuiste tÃº, ignora este mensaje: tu contraseÃ±a actual no cambiarÃ¡.</p>'
          . '</div></div></div>';

    $texto = "Hola $nombre,\n\n" . ($motivo === 'bloqueo'
            ? "Detectamos varios intentos fallidos de inicio de sesiÃ³n y bloqueamos tu cuenta unos minutos.\n"
            : "Recibimos una solicitud para cambiar tu contraseÃ±a.\n")
          . "Cambia tu contraseÃ±a aquÃ­: $enlace\n\nEl enlace vence en $minutos minutos y solo se usa una vez.\nSi no fuiste tÃº, ignora este mensaje.";
    return [$html, $texto];
}

function correoAlertaSeguridad($nombre, $ip, $navegador, $fecha) {
    $n = htmlspecialchars($nombre, ENT_QUOTES, 'UTF-8');
    $f = htmlspecialchars($fecha, ENT_QUOTES, 'UTF-8');
    $nav = htmlspecialchars($navegador, ENT_QUOTES, 'UTF-8');
    $ipSafe = htmlspecialchars($ip, ENT_QUOTES, 'UTF-8');

    $urlRecuperar = (defined('APP_URL') && APP_URL !== '') 
        ? APP_URL . '/olvide_password.php' 
        : 'https://secureblood-v2-inventarios-production.up.railway.app/BACK/public/olvide_password.php';

    $html = '
    <div style="font-family: \'Segoe UI\', Arial, sans-serif; max-width: 580px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 18px rgba(0,0,0,0.08); border: 1px solid #e0e0e0;">
        <div style="background-color: #d93025; color: #ffffff; padding: 22px 28px;">
            <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%">
                <tr>
                    <td style="width: 32px; vertical-align: middle;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line>
                            <line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    </td>
                    <td style="padding-left: 10px; font-size: 18px; font-weight: 700; color: #ffffff; vertical-align: middle;">
                        Alerta de seguridad crÃ­tica
                    </td>
                </tr>
            </table>
        </div>
        <div style="padding: 30px 28px; color: #2b2d42;">
            <p style="margin: 0 0 12px 0; color: #70757a; font-size: 13px; font-weight: 600;">' . $f . '</p>
            <h3 style="color: #202124; font-size: 20px; font-weight: 700; margin: 0 0 16px 0;">
                Se evitÃ³ un intento de acceso sospechoso
            </h3>
            <p style="color: #3c4043; font-size: 15px; line-height: 1.6; margin: 0 0 24px 0;">
                Hola <strong>' . $n . '</strong>, el sistema impidiÃ³ que alguien accediera a tu cuenta. Si no fuiste tÃº, te sugerimos asegurar tu cuenta de inmediato.
            </p>
            <div style="background-color: #f8f9fa; border-left: 4px solid #d93025; padding: 18px; border-radius: 0 8px 8px 0; margin-bottom: 28px;">
                <div style="font-weight: 700; font-size: 14px; color: #202124; margin-bottom: 8px;">
                    Detalles del intento de acceso:
                </div>
                <table role="presentation" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; color: #5f6368; width: 100%;">
                    <tr>
                        <td style="padding: 3px 0; font-weight: 600; width: 110px;">Navegador/SO:</td>
                        <td style="padding: 3px 0; color: #3c4043;">' . $nav . '</td>
                    </tr>
                    <tr>
                        <td style="padding: 3px 0; font-weight: 600;">DirecciÃ³n IP:</td>
                        <td style="padding: 3px 0; color: #3c4043;">' . $ipSafe . '</td>
                    </tr>
                </table>
            </div>
            <div style="text-align: center; margin: 30px 0 20px 0;">
                <a href="' . $urlRecuperar . '" style="background-color: #d93025; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 15px; padding: 13px 28px; border-radius: 6px; display: inline-block;">
                    Proteger mi cuenta
                </a>
            </div>
            <p style="color: #80868b; font-size: 12px; text-align: center; margin: 25px 0 0 0; border-top: 1px solid #f1f3f4; padding-top: 20px;">
                NotificaciÃ³n automÃ¡tica de seguridad del Banco de Sangre.
            </p>
        </div>
    </div>';

    $texto = "Alerta de seguridad crÃ­tica\n\nHola $nombre,\nEl sistema evitÃ³ un intento de acceso sospechoso a tu cuenta.\n\nDispositivo: $navegador\nIP: $ip\nFecha: $fecha\n\nSi no fuiste tÃº, protege tu cuenta ingresando aquÃ­: $urlRecuperar";

    return [$html, $texto];
}

function enviarAlertaWhatsApp($telefono, $mensaje) {
    error_log("[WHATSAPP SIMULADO] Mensaje enviado a $telefono: $mensaje");
}