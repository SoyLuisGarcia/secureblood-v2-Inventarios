<?php
/* =====================================================================
   config/whatsapp_bot.php  -  Cliente PHP del bot de WhatsApp (Node.js)

   Funciones:
     enviarWhatsAppAutomatico($tel, $mensaje, $qrTexto = null, $async = false)
     enviarCodigoOtpWhatsApp($telefono, $codigo)                       <- Verificación OTP vía WhatsApp
     enviarCitaPorWhatsApp(PDO $db, $userId, $citaId, $async = true)   <- Datos + QR de la cita + Requisitos
     enviarWhatsAppMasivoAutomatico($destinatarios)                    <- Alertas de stock crítico
     waBotEstado()
   ===================================================================== */

if (!defined('WA_BOT_URL')) define('WA_BOT_URL', rtrim(getenv('WA_BOT_URL') ?: 'http://127.0.0.1:3000', '/'));
if (!defined('WA_BOT_KEY')) define('WA_BOT_KEY', getenv('WA_BOT_KEY') ?: '');

/* Llamada HTTP al bot. Siempre devuelve ['status' => ..., 'message' => ...] */
function waBotLlamar($metodo, $ruta, $datos = null, $timeout = 45)
{
    @set_time_limit($timeout + 15);

    $cabeceras = ['Content-Type: application/json', 'Accept: application/json'];
    if (WA_BOT_KEY !== '') $cabeceras[] = 'x-api-key: ' . WA_BOT_KEY;

    $ch = curl_init(WA_BOT_URL . $ruta);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $cabeceras,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
    ]);
    if ($datos !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($datos, JSON_UNESCAPED_UNICODE));
    }

    $resp  = curl_exec($ch);
    $errno = curl_errno($ch);
    $err   = curl_error($ch);
    $http  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($errno === 7) {
        return ['status' => 'error', 'message' => 'El bot de WhatsApp está apagado. En la carpeta del bot ejecuta: node server.js'];
    }
    if ($errno === 28) {
        return ['status' => 'error', 'message' => 'El bot recibió la petición pero no respondió a tiempo. Revisa la terminal del bot.'];
    }
    if ($errno !== 0) {
        return ['status' => 'error', 'message' => 'Error de conexión con el bot: ' . $err];
    }

    $json = json_decode((string)$resp, true);
    if (!is_array($json) || !isset($json['status'])) {
        return ['status' => 'error', 'message' => 'Respuesta no válida del bot (HTTP ' . $http . ').'];
    }
    return $json;
}

/* Envía un mensaje de WhatsApp validando que el número contenga exactamente 10 dígitos numéricos */
function enviarWhatsAppAutomatico($telefono, $mensaje, $qrTexto = null, $async = false)
{
    $telLimpio = preg_replace('/\D/', '', (string)$telefono);
    if (strlen($telLimpio) !== 10) {
        return ['status' => 'error', 'message' => 'El número telefónico debe contener exactamente 10 dígitos numéricos.'];
    }
    if (empty($mensaje)) {
        return ['status' => 'error', 'message' => 'Falta el mensaje a enviar.'];
    }

    $datos = ['phone' => $telLimpio, 'message' => $mensaje];
    if ($qrTexto) $datos['qrText'] = $qrTexto;
    if ($async)   $datos['async']  = true;
    return waBotLlamar('POST', '/send-message', $datos, $async ? 8 : 45);
}

/* Envía el código OTP de verificación por WhatsApp */
function enviarCodigoOtpWhatsApp($telefono, $codigo)
{
    $mensaje = "*VERIFICACIÓN DE SEGURIDAD - SECUREBLOOD*\n\n"
             . "Tu código de confirmación es: *" . $codigo . "*\n\n"
             . "Ingresa estos 6 dígitos en la plataforma para verificar que este número te pertenece. El código vence en 10 minutos.";
    return enviarWhatsAppAutomatico($telefono, $mensaje, null, false);
}

/* Genera el enlace dinámico a la vista de citas */
function waLinkMisCitas()
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return ($https ? 'https://' : 'http://') . $host . $dir . '/mis_citas.php';
}

/* Manda al paciente los datos de su cita y su pase en formato QR */
function enviarCitaPorWhatsApp(PDO $db, $userId, $citaId, $async = true)
{
    $st = $db->prepare("SELECT c.*, u.nombre, u.curp, u.telefono FROM citas c JOIN users u ON c.user_id = u.id WHERE c.id = ? AND c.user_id = ?");
    $st->execute([(int)$citaId, (int)$userId]);
    $c = $st->fetch(PDO::FETCH_ASSOC);

    if (!$c) return ['status' => 'error', 'message' => 'Cita no encontrada.'];

    $telLimpio = preg_replace('/\D/', '', (string)($c['telefono'] ?? ''));
    if (strlen($telLimpio) !== 10) {
        return ['status' => 'error', 'message' => 'El usuario no tiene un teléfono de 10 dígitos registrado en su perfil.'];
    }

    $folio = 'SB-CIT-' . str_pad($c['id'], 6, '0', STR_PAD_LEFT);

    $mensaje = "*PASE DIGITAL DE CITA - SECUREBLOOD*\n\n"
             . "Hola " . $c['nombre'] . ", tu cita quedó agendada:\n\n"
             . "*Folio:* " . $folio . "\n"
             . "*Fecha:* " . date('d/m/Y', strtotime($c['fecha'])) . "\n"
             . "*Hora:* " . substr($c['hora'], 0, 5) . " hrs\n"
             . "*Sede:* " . ($c['sede'] ?: 'Hospital General') . "\n"
             . "*Tipo:* " . ($c['tipo_donacion'] ?: 'Sangre Total') . "\n\n"
             . "*REQUISITOS OBLIGATORIOS PARA TU DONACIÓN:*\n"
             . "- Presentar identificación oficial vigente con fotografía original (INE, Pasaporte, Cédula Profesional).\n"
             . "- Ayuno mínimo de 4 horas (evita grasas por 24 hrs. Puedes consumir agua, jugo, café sin leche o fruta antes de donar).\n"
             . "- Haber dormido al menos 6 horas la noche anterior.\n"
             . "- Sentirte bien de salud (sin gripa, tos, dolor de garganta ni estómago).\n"
             . "- No estar tomando antibióticos ni analgésicos en los últimos 5 días.\n\n"
             . "*Consulta tus citas registradas en el portal:*\n"
             . waLinkMisCitas() . "\n\n"
             . "Presenta este código QR al llegar a la recepción del hospital.";
             
    $qr = 'SECUREBLOOD|FOLIO:' . $folio . '|CURP:' . ($c['curp'] ?: 'NA') . '|FECHA:' . $c['fecha'] . '|HORA:' . $c['hora'];

    return enviarWhatsAppAutomatico($telLimpio, $mensaje, $qr, $async);
}

/* Envía alertas masivas filtrando y validando números telefónicos a exactamente 10 dígitos */
function enviarWhatsAppMasivoAutomatico(array $destinatarios)
{
    $lista = [];
    foreach ($destinatarios as $d) {
        $tel = preg_replace('/\D/', '', (string)($d['telefono'] ?? ''));
        if (strlen($tel) === 10 && !empty($d['mensaje'])) {
            $lista[] = ['phone' => $tel, 'message' => $d['mensaje']];
        }
    }
    if (!$lista) return ['status' => 'error', 'message' => 'No hay destinatarios válidos con número de 10 dígitos.'];
    return waBotLlamar('POST', '/broadcast', ['destinatarios' => $lista], 10);
}

/* Verifica el estado de conexión del bot */
function waBotEstado()
{
    $r = waBotLlamar('GET', '/health', null, 4);
    if (($r['status'] ?? '') !== 'success') return [false, $r['message'] ?? 'Sin respuesta del bot.'];
    return !empty($r['listo']) ? [true, 'Bot listo.'] : [false, 'El bot está encendido pero WhatsApp aún no está listo.'];
}