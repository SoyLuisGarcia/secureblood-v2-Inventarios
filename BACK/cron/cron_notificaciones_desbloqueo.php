<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/whatsapp_bot.php";

$db = $conexion;

echo "===============================================\n";
echo "   SECUREBLOOD - CRON DE NOTIFICACIONES\n";
echo "===============================================\n\n";

/* =========================================================
   TAREA 1: DESBLOQUEO DE DONANTES DIFERIDOS (AJUSTADO A 1 DÃA PARA PRUEBAS)
   ========================================================= */
echo "--> TAREA 1: Verificando donantes prÃ³ximos a desbloquearse (en 1 dÃ­a)...\n";

$sqlDif = "SELECT d.id AS dif_id, d.fecha_desbloqueo, d.tipo_donacion_previa, u.nombre, u.telefono, u.correo, u.recibir_whatsapp
           FROM diferimientos_donante d
           JOIN users u ON d.user_id = u.id
           WHERE d.tipo_diferimiento = 'temporal'
             AND d.notificacion_enviada = 0
             AND DATEDIFF(d.fecha_desbloqueo, CURDATE()) = 1";

$stDif = $db->query($sqlDif);
$donantesProx = $stDif->fetchAll(PDO::FETCH_ASSOC);

echo "Donantes para notificar desbloqueo hoy: " . count($donantesProx) . "\n";

foreach ($donantesProx as $d) {
    $fechaFmt = date('d/m/Y', strtotime($d['fecha_desbloqueo']));
    $tipoComponente = !empty($d['tipo_donacion_previa']) ? $d['tipo_donacion_previa'] : "sangre";
    
    $msgDif = "*SECUREBLOOD - RECORDATORIO DE DONACIÃ“N*\n\n"
            . "Hola " . $d['nombre'] . ", Â¡estÃ¡s muy cerca de poder donar nuevamente! ðŸ©¸\n\n"
            . "Tu periodo de recuperaciÃ³n por donaciÃ³n de *" . $tipoComponente . "* concluye el prÃ³ximo *" . $fechaFmt . "* (en 1 dÃ­a).\n"
            . "Te invitamos a ir preparando tu agenda y salud para acudir a tu banco de sangre habitual.\n\n"
            . "Agenda tu cita ingresando a:\n"
            . "https://secureblood-v2-inventarios-production.up.railway.app/BACK/public/agendar.php";

    if ($d['recibir_whatsapp'] == 1 && !empty($d['telefono'])) {
        $res = enviarWhatsAppAutomatico($d['telefono'], $msgDif);
        echo "[OK] NotificaciÃ³n de desbloqueo enviada a " . $d['nombre'] . " (" . $d['telefono'] . ")\n";
    } else {
        echo "[SKIP] " . $d['nombre'] . " no tiene WhatsApp activo o carece de nÃºmero.\n";
    }

    $db->prepare("UPDATE diferimientos_donante SET notificacion_enviada = 1 WHERE id = ?")->execute([$d['dif_id']]);
}

echo "\n-----------------------------------------------\n\n";

/* =========================================================
   TAREA 2: RECORDATORIOS DE CITAS PROGRAMADAS (PARA MAÃ‘ANA)
   ========================================================= */
echo "--> TAREA 2: Verificando citas programadas para maÃ±ana...\n";

$sqlCitas = "SELECT c.id AS cita_id, c.fecha, c.hora, c.sede, u.nombre, u.telefono, u.recibir_whatsapp
             FROM citas c
             JOIN users u ON c.user_id = u.id
             WHERE c.estado IN ('pendiente', 'confirmada')
               AND (c.asistencia IS NULL OR c.asistencia = 0)
               AND DATEDIFF(c.fecha, CURDATE()) = 1";

$stCitas = $db->query($sqlCitas);
$citasManana = $stCitas->fetchAll(PDO::FETCH_ASSOC);

echo "Citas encontradas para maÃ±ana: " . count($citasManana) . "\n";

foreach ($citasManana as $c) {
    $folio    = "SB-CIT-" . str_pad($c['cita_id'], 6, "0", STR_PAD_LEFT);
    $fechaFmt = date('d/m/Y', strtotime($c['fecha']));
    $horaFmt  = substr($c['hora'], 0, 5);
    $sede     = !empty($c['sede']) ? $c['sede'] : 'Hospital General';

    $msgCita = "*SECUREBLOOD - RECORDATORIO DE CITA*\n\n"
             . "Hola " . $c['nombre'] . ", te saludamos de SecureBlood. ðŸ©¸\n\n"
             . "Te recordamos que tu cita de donaciÃ³n (*" . $folio . "*) estÃ¡ programada para *MAÃ‘ANA " . $fechaFmt . " a las " . $horaFmt . " hrs*.\n\n"
             . "ðŸ“ *Sede:* " . $sede . "\n\n"
             . "Por favor, recuerda acudir en ayuno leve de grasas, haber descansado bien y llevar tu identificaciÃ³n oficial.\n\n"
             . "Consulta tu pase QR ingresando a:\n"
             . "https://secureblood-v2-inventarios-production.up.railway.app/BACK/public/mis_citas.php";

    if ($c['recibir_whatsapp'] == 1 && !empty($c['telefono'])) {
        $res = enviarWhatsAppAutomatico($c['telefono'], $msgCita);
        echo "[OK] Recordatorio de cita enviado a " . $c['nombre'] . " (" . $c['telefono'] . ")\n";
    } else {
        echo "[SKIP] " . $c['nombre'] . " no tiene WhatsApp activo o carece de nÃºmero.\n";
    }
}

echo "\n===============================================\n";
echo "   PROCESO COMPLETO FINALIZADO CON Ã‰XITO\n";
echo "===============================================\n";