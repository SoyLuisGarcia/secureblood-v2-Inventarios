<?php
/*
 * config/citas_estados.php
 * Reglas automáticas del ciclo de vida de las citas.
 *
 *  1. Al agendar, la cita queda "pendiente".
 *  2. El usuario tiene CITA_MIN_CONFIRMAR minutos para confirmarla.
 *     Si no lo hace, el sistema la cancela automáticamente.
 *  3. Cuando faltan CITA_HORAS_ASISTENCIA horas (48) se abre la confirmación de asistencia.
 *     El usuario debe confirmarla antes de que falten CITA_HORAS_LIMITE horas (24);
 *     si no, la cita se cancela y se libera el lugar.
 *
 * Cambia los valores de abajo para ajustar los tiempos.
 */
if (!defined('CITA_AUTOCONFIRMAR'))       define('CITA_AUTOCONFIRMAR', false); // true = el sistema confirma solo, sin que el usuario haga clic
if (!defined('CITA_MIN_CONFIRMAR'))       define('CITA_MIN_CONFIRMAR', 30);    // minutos que tiene el usuario para confirmar
if (!defined('CITA_MIN_AUTOCONFIRMAR'))   define('CITA_MIN_AUTOCONFIRMAR', 2); // minutos que tarda la confirmación automática
if (!defined('CITA_HORAS_ASISTENCIA'))    define('CITA_HORAS_ASISTENCIA', 48); // la confirmación de asistencia se abre N horas antes
if (!defined('CITA_HORAS_LIMITE'))        define('CITA_HORAS_LIMITE', 24);     // fecha límite para confirmar asistencia (horas antes)

/* Agrega a la tabla citas las columnas necesarias (solo la primera vez). */
function citas_preparar(PDO $db)
{
    static $listo = false;
    if ($listo) return;
    $listo = true;

    $cols = $db->query("SHOW COLUMNS FROM citas")->fetchAll(PDO::FETCH_COLUMN);
    $nuevas = [
        'creada_en'          => "DATETIME NULL DEFAULT CURRENT_TIMESTAMP",
        'confirmada_en'      => "DATETIME NULL",
        'asistencia'         => "TINYINT(1) NOT NULL DEFAULT 0",
        'asistencia_en'      => "DATETIME NULL",
        'cancelada_en'       => "DATETIME NULL",
        'motivo_cancelacion' => "VARCHAR(120) NULL",
    ];
    foreach ($nuevas as $col => $def) {
        if (!in_array($col, $cols, true)) {
            $db->exec("ALTER TABLE citas ADD COLUMN `$col` $def");
            if ($col === 'asistencia') {
                // Las citas ya confirmadas antes de este cambio no necesitan reconfirmar
                $db->exec("UPDATE citas SET asistencia = 1 WHERE estado = 'confirmada'");
            }
        }
    }
}

/* Aplica las confirmaciones y cancelaciones automáticas. Es seguro llamarla en cada página. */
function citas_actualizar_estados(PDO $db)
{
    try {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        citas_preparar($db);

        $minC = (int)CITA_MIN_CONFIRMAR;
        $minA = (int)CITA_MIN_AUTOCONFIRMAR;
        $hAs  = (int)CITA_HORAS_ASISTENCIA;
        $hLim = (int)CITA_HORAS_LIMITE;

        // Confirmación automática casi inmediata (opcional)
        if (CITA_AUTOCONFIRMAR) {
            $db->exec("UPDATE citas
                       SET estado = 'confirmada', confirmada_en = NOW(),
                           asistencia = IF(TIMESTAMP(fecha, hora) <= DATE_ADD(NOW(), INTERVAL $hAs HOUR), 1, asistencia)
                       WHERE estado = 'pendiente'
                         AND creada_en <= DATE_SUB(NOW(), INTERVAL $minA MINUTE)
                         AND TIMESTAMP(fecha, hora) > NOW()");
        }

        // Pendientes que no se confirmaron a tiempo
        $db->exec("UPDATE citas
                   SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = 'No se confirmó a tiempo'
                   WHERE estado = 'pendiente'
                     AND creada_en <= DATE_SUB(NOW(), INTERVAL $minC MINUTE)");

        // Confirmadas cuya asistencia no se confirmó antes del límite
        $db->exec("UPDATE citas
                   SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = 'No se confirmó la asistencia'
                   WHERE estado = 'confirmada' AND asistencia = 0
                     AND TIMESTAMP(fecha, hora) > NOW()
                     AND NOW() >= DATE_SUB(TIMESTAMP(fecha, hora), INTERVAL $hLim HOUR)");
    } catch (Throwable $e) {
        // Nunca romper la página por este proceso
    }
}
