<?php
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/whatsapp_bot.php";

$db = $conexion;

echo "===============================================\n";
echo "   SECUREBLOOD - CRON DE NOTIFICACIONES\n";
echo "===============================================\n\n";

/* =========================================================
   TAREA 1: DESBLOQUEO DE DONANTES DIFERIDOS (AJUSTADO A 1 DÍA PARA PRUEBAS)
   ========================================================= */
echo "--> TAREA 1: Verificando donantes próximos a desbloquearse (en 1 día)...\n";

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
    
    $msgDif = "*SECUREBLOOD - RECORDATORIO DE DONACIÓN*\n\n"
            . "Hola " . $d['nombre'] . ", ¡estás muy cerca de poder donar nuevamente! 🩸\n\n"
            . "Tu periodo de recuperación por donación de *" . $tipoComponente . "* concluye el próximo *" . $fechaFmt . "* (en 1 día).\n"
            . "Te invitamos a ir preparando tu agenda y salud para acudir a tu banco de sangre habitual.\n\n"
            . "Agenda tu cita ingresando a:\n"
            . "https://musty-faceless-wise.ngrok-free.dev/banco_sangre/BACK/public/agendar.php";

    if ($d['recibir_whatsapp'] == 1 && !empty($d['telefono'])) {
        $res = enviarWhatsAppAutomatico($d['telefono'], $msgDif);
        echo "[OK] Notificación de desbloqueo enviada a " . $d['nombre'] . " (" . $d['telefono'] . ")\n";
    } else {
        echo "[SKIP] " . $d['nombre'] . " no tiene WhatsApp activo o carece de número.\n";
    }

    $db->prepare("UPDATE diferimientos_donante SET notificacion_enviada = 1 WHERE id = ?")->execute([$d['dif_id']]);
}

echo "\n-----------------------------------------------\n\n";

/* =========================================================
   TAREA 2: RECORDATORIOS DE CITAS PROGRAMADAS (PARA MAÑANA)
   ========================================================= */
echo "--> TAREA 2: Verificando citas programadas para mañana...\n";

$sqlCitas = "SELECT c.id AS cita_id, c.fecha, c.hora, c.sede, u.nombre, u.telefono, u.recibir_whatsapp
             FROM citas c
             JOIN users u ON c.user_id = u.id
             WHERE c.estado IN ('pendiente', 'confirmada')
               AND (c.asistencia IS NULL OR c.asistencia = 0)
               AND DATEDIFF(c.fecha, CURDATE()) = 1";

$stCitas = $db->query($sqlCitas);
$citasManana = $stCitas->fetchAll(PDO::FETCH_ASSOC);

echo "Citas encontradas para mañana: " . count($citasManana) . "\n";

foreach ($citasManana as $c) {
    $folio    = "SB-CIT-" . str_pad($c['cita_id'], 6, "0", STR_PAD_LEFT);
    $fechaFmt = date('d/m/Y', strtotime($c['fecha']));
    $horaFmt  = substr($c['hora'], 0, 5);
    $sede     = !empty($c['sede']) ? $c['sede'] : 'Hospital General';

    $msgCita = "*SECUREBLOOD - RECORDATORIO DE CITA*\n\n"
             . "Hola " . $c['nombre'] . ", te saludamos de SecureBlood. 🩸\n\n"
             . "Te recordamos que tu cita de donación (*" . $folio . "*) está programada para *MAÑANA " . $fechaFmt . " a las " . $horaFmt . " hrs*.\n\n"
             . "📍 *Sede:* " . $sede . "\n\n"
             . "Por favor, recuerda acudir en ayuno leve de grasas, haber descansado bien y llevar tu identificación oficial.\n\n"
             . "Consulta tu pase QR ingresando a:\n"
             . "https://musty-faceless-wise.ngrok-free.dev/banco_sangre/BACK/public/mis_citas.php";

    if ($c['recibir_whatsapp'] == 1 && !empty($c['telefono'])) {
        $res = enviarWhatsAppAutomatico($c['telefono'], $msgCita);
        echo "[OK] Recordatorio de cita enviado a " . $c['nombre'] . " (" . $c['telefono'] . ")\n";
    } else {
        echo "[SKIP] " . $c['nombre'] . " no tiene WhatsApp activo o carece de número.\n";
    }
}

echo "\n===============================================\n";
echo "   PROCESO COMPLETO FINALIZADO CON ÉXITO\n";
echo "===============================================\n";