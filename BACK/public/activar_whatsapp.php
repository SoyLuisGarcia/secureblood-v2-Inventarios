<?php
/* =====================================================================
   public/activar_whatsapp.php  -  Endpoint AJAX del modal "¿Activar notificaciones por WhatsApp?"
   Recibe (POST): token (CSRF), acepta (1/0), cita_id (opcional)
   - Guarda la decisión del paciente (users.recibir_whatsapp + fecha_consentimiento).
   - Si aceptó y viene cita_id, manda los datos de la cita + QR por WhatsApp en segundo plano.
   ===================================================================== */
require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../config/whatsapp_bot.php";

header('Content-Type: application/json; charset=utf-8');

function waResponder($ok, $extra = [])
{
    echo json_encode(array_merge(['success' => $ok], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') waResponder(false, ['error' => 'Método no permitido.']);

$uid = (int)($_SESSION['user']['id'] ?? 0);
if (!$uid) waResponder(false, ['error' => 'Sesión no válida.']);

if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
    waResponder(false, ['error' => 'Token de seguridad inválido. Recarga la página.']);
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$acepta = (($_POST['acepta'] ?? '0') === '1');
$citaId = (int)($_POST['cita_id'] ?? 0);

try {
    // El paciente dijo que NO: se guarda su decisión y listo
    if (!$acepta) {
        $db->prepare("UPDATE users SET recibir_whatsapp = 0, fecha_consentimiento = NOW() WHERE id = ?")->execute([$uid]);
        waResponder(true, ['activado' => false]);
    }

    $st = $db->prepare("SELECT telefono FROM users WHERE id = ?");
    $st->execute([$uid]);
    if (!trim((string)$st->fetchColumn())) {
        waResponder(false, ['error' => 'No tienes un número de teléfono registrado en tu perfil. Agrégalo para recibir notificaciones.']);
    }

    $db->prepare("UPDATE users SET recibir_whatsapp = 1, fecha_consentimiento = NOW() WHERE id = ?")->execute([$uid]);

    $enviado = null;
    $aviso   = '';
    if ($citaId > 0) {
        session_write_close();   // no bloquear otras pestañas mientras se habla con el bot
        $r = enviarCitaPorWhatsApp($db, $uid, $citaId, true);
        $enviado = (($r['status'] ?? '') === 'success');
        if (!$enviado) $aviso = $r['message'] ?? 'No se pudo enviar el mensaje.';
    }

    waResponder(true, ['activado' => true, 'enviado' => $enviado, 'aviso' => $aviso]);

} catch (Throwable $e) {
    error_log('[WA] activar_whatsapp: ' . $e->getMessage());
    waResponder(false, ['error' => 'Ocurrió un error al guardar tu preferencia.']);
}