<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../models/Cita.php";
require_once "../config/citas_estados.php";
require_once "../config/whatsapp_bot.php";

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// AUTO-REPARACIÓN PREVENTIVA DE TABLAS Y CAMPOS EXTENDIDOS (OPTIMIZADA)
try {
    // Ampliar capacidad solo si la columna aun no es VARCHAR(255) o TEXT
    $colPeso = $db->query("SHOW COLUMNS FROM citas LIKE 'peso'")->fetch(PDO::FETCH_ASSOC);
    if ($colPeso && strpos(strtolower($colPeso['Type']), 'varchar(255)') === false && strpos(strtolower($colPeso['Type']), 'text') === false) {
        $db->exec("ALTER TABLE citas MODIFY COLUMN peso VARCHAR(255) NULL");
    }

    $colMed = $db->query("SHOW COLUMNS FROM citas LIKE 'medicamentos'")->fetch(PDO::FETCH_ASSOC);
    if ($colMed && strpos(strtolower($colMed['Type']), 'text') === false && strpos(strtolower($colMed['Type']), 'varchar(255)') === false) {
        $db->exec("ALTER TABLE citas MODIFY COLUMN medicamentos TEXT NULL");
    }

    $colCir = $db->query("SHOW COLUMNS FROM citas LIKE 'cirugia'")->fetch(PDO::FETCH_ASSOC);
    if ($colCir && strpos(strtolower($colCir['Type']), 'text') === false && strpos(strtolower($colCir['Type']), 'varchar(255)') === false) {
        $db->exec("ALTER TABLE citas MODIFY COLUMN cirugia TEXT NULL");
    }

    if (!$db->query("SHOW COLUMNS FROM citas LIKE 'nombre_paciente'")->fetch()) {
        $db->exec("ALTER TABLE citas ADD COLUMN nombre_paciente VARCHAR(255) NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM citas LIKE 'cama_piso'")->fetch()) {
        $db->exec("ALTER TABLE citas ADD COLUMN cama_piso VARCHAR(100) NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM citas LIKE 'expediente_paciente'")->fetch()) {
        $db->exec("ALTER TABLE citas ADD COLUMN expediente_paciente VARCHAR(100) NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'recibir_whatsapp'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN recibir_whatsapp TINYINT(1) DEFAULT 0");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'fecha_consentimiento'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN fecha_consentimiento DATETIME NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'sexo'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN sexo VARCHAR(20) NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'edad'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN edad INT NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'telefono_verificado'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN telefono_verificado TINYINT(1) DEFAULT 0");
    }
    
    // Tabla de diferimientos con campos extendidos
    $db->exec("CREATE TABLE IF NOT EXISTS diferimientos_donante (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        tipo_diferimiento ENUM('temporal','definitivo') NOT NULL,
        motivo VARCHAR(255) NOT NULL,
        fecha_inicio DATE NOT NULL,
        fecha_desbloqueo DATE NULL,
        pais_donacion VARCHAR(100) DEFAULT 'México',
        institucion_donacion VARCHAR(255) NULL,
        institucion_otro VARCHAR(255) NULL,
        ciudad_donacion VARCHAR(100) NULL,
        estado_donacion VARCHAR(100) NULL,
        tipo_donacion_previa VARCHAR(50) NULL,
        reaccion_previa VARCHAR(100) NULL,
        notificacion_enviada TINYINT(1) DEFAULT 0,
        creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    if (!$db->query("SHOW COLUMNS FROM diferimientos_donante LIKE 'pais_donacion'")->fetch()) {
        $db->exec("ALTER TABLE diferimientos_donante ADD COLUMN pais_donacion VARCHAR(100) DEFAULT 'México'");
    }
    if (!$db->query("SHOW COLUMNS FROM diferimientos_donante LIKE 'institucion_otro'")->fetch()) {
        $db->exec("ALTER TABLE diferimientos_donante ADD COLUMN institucion_otro VARCHAR(255) NULL");
    }
} catch (Throwable $ex) { }

$citaModel = new Cita($db);
$uid = (int)$_SESSION['user']['id'];

citas_actualizar_estados($db);

// VERIFICAR BLOQUEO ACTIVO POR CITA DUPLICADA (PENDIENTE O CONFIRMADA)
$stCitaActiva = $db->prepare("SELECT * FROM citas 
                              WHERE user_id = ? 
                                AND estado IN ('pendiente', 'confirmada') 
                              ORDER BY id DESC LIMIT 1");
$stCitaActiva->execute([$uid]);
$citaActiva = $stCitaActiva->fetch(PDO::FETCH_ASSOC);

// VERIFICAR BLOQUEO ACTIVO POR DIFERIMIENTO CLÍNICO
$stBloqueo = $db->prepare("SELECT * FROM diferimientos_donante 
                           WHERE user_id = ? 
                             AND (tipo_diferimiento = 'definitivo' OR (tipo_diferimiento = 'temporal' AND (fecha_desbloqueo IS NULL OR fecha_desbloqueo >= CURDATE())))
                           ORDER BY id DESC LIMIT 1");
$stBloqueo->execute([$uid]);
$bloqueoActivo = $stBloqueo->fetch(PDO::FETCH_ASSOC);

// Consultar CURP, Teléfono, Sexo, Edad y Datos desde la BD del usuario
$st = $db->prepare("SELECT curp, telefono, tipo_sanguineo, recibir_whatsapp, fecha_consentimiento, sexo, edad, telefono_verificado FROM users WHERE id = ?");
$st->execute([$uid]);
$uInfo = $st->fetch(PDO::FETCH_ASSOC) ?: [];

$userCurp = strtoupper(trim((string)($uInfo['curp'] ?? '')));
$hasCurp  = !empty($userCurp);
$userWa   = (int)($uInfo['recibir_whatsapp'] ?? 0);

$waYaDecidio = !empty($uInfo['fecha_consentimiento']);
$telNumLimpio = preg_replace('/\D/', '', (string)($uInfo['telefono'] ?? ''));

/* ============ HORARIO DE ATENCION ============ */
$apertura        = '07:00';          
$ultimaCita      = '18:00';          
$cierre          = '19:00';          
$intervalo       = 30;               
$diasAtencion    = [1, 2, 3, 4, 5, 6]; 
$anticipacionMin = 60;               
$horizonteDias   = 90;               

$nombresDias = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

$slots = [];
for ($t = strtotime("2000-01-01 $apertura"), $fin = strtotime("2000-01-01 $ultimaCita"); $t <= $fin; $t += $intervalo * 60) {
    $slots[] = date('H:i', $t);
}

$r = $db->query("SELECT DATE_FORMAT(NOW(),'%Y-%m-%d') AS hoy, DATE_FORMAT(NOW(),'%H') AS h, DATE_FORMAT(NOW(),'%i') AS m,
                        DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL " . (int)$horizonteDias . " DAY),'%Y-%m-%d') AS maxf")->fetch(PDO::FETCH_ASSOC);
$hoy           = $r['hoy'];
$maxFecha      = $r['maxf'];

$sedes        = ['Hospital General', 'Cruz Roja', 'Banco Central de Sangre', 'Hospital de Especialidades'];
$tiposDon     = ['Sangre Total', 'Plaquetas', 'Plasma'];

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    // DATOS DE ANTECEDENTES Y UBICACIÓN
    $donadoAntes         = $_POST['donado_antes'] ?? '';
    $fechaUltDonac       = $_POST['fecha_ultima_donacion'] ?? '';
    $paisDonac           = $_POST['pais_donacion'] ?? 'México';
    $paisOtroRaw         = trim($_POST['pais_otro'] ?? '');
    $instDonac           = $_POST['institucion_donacion'] ?? '';
    $instOtroRaw         = trim($_POST['institucion_otro'] ?? '');
    $estadoDonac         = $_POST['estado_donacion'] ?? '';
    $ciudadDonac         = $_POST['ciudad_donacion'] ?? '';
    $ciudadOtroRaw       = trim($_POST['ciudad_otro'] ?? '');
    $tipoDonacionPrevia  = $_POST['tipo_donacion_previa'] ?? 'Sangre Total';
    $reacPrev            = $_POST['reaccion_previa'] ?? 'Sin complicaciones';
    
    // CAMPOS DE SALUD Y CONTACTO
    $sexoIn              = $_POST['sexo'] ?? ($uInfo['sexo'] ?? '');
    $edadIn              = (int)($_POST['edad'] ?? ($uInfo['edad'] ?? 0));
    $tipoSangreIn        = $_POST['tipo_sanguineo'] ?? ($uInfo['tipo_sanguineo'] ?? '');
    $embarazoLactancia   = $_POST['embarazo_lactancia'] ?? 'No';
    $telefonoIn          = preg_replace('/\D/', '', $_POST['telefono'] ?? '');

    // SANITIZACIÓN DE CAMPOS DE TEXTO Y FORMATEO A TÍTULO
    $paisOtroClean      = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', $paisOtroRaw);
    $paisOtro           = mb_convert_case(mb_strtolower($paisOtroClean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');

    $instOtroClean      = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', $instOtroRaw);
    $instOtro           = mb_convert_case(mb_strtolower($instOtroClean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');

    $ciudadOtroClean    = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', $ciudadOtroRaw);
    $ciudadOtro         = mb_convert_case(mb_strtolower($ciudadOtroClean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');

    // Formatear institución y ubicación finales
    $instFinal   = ($instDonac === 'Otro' && !empty($instOtro)) ? "Otro: " . $instOtro : $instDonac;
    $ciudadFinal = ($ciudadDonac === 'Otro' && !empty($ciudadOtro)) ? $ciudadOtro : $ciudadDonac;
    $paisFinal   = ($paisDonac === 'Otro' && !empty($paisOtro)) ? $paisOtro : 'México';

    // Actualizar datos del perfil (incluyendo teléfono sanitizado a 10 dígitos)
    if (!empty($sexoIn) || !empty($edadIn) || !empty($tipoSangreIn) || !empty($telefonoIn)) {
        $db->prepare("UPDATE users SET sexo = ?, edad = ?, tipo_sanguineo = ?, telefono = ? WHERE id = ?")
           ->execute([$sexoIn, $edadIn, $tipoSangreIn, $telefonoIn, $uid]);
        $telNumLimpio = $telefonoIn;
    }

    // EVALUAR BLOQUEO POR EMBARAZO/LACTANCIA (NOM-253: 6 MESES TRAS PARTO/LACTANCIA)
    if ($sexoIn === 'Mujer' && $embarazoLactancia === 'Si') {
        $fechaDesbEmb = date('Y-m-d', strtotime("+6 months"));
        $stInsertEmb = $db->prepare("INSERT INTO diferimientos_donante 
            (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo, notificacion_enviada) 
            VALUES (?, 'temporal', 'Diferimiento preventivo: Embarazo, lactancia o parto reciente (6 meses de reposo normativo)', CURDATE(), ?, 0)");
        $stInsertEmb->execute([$uid, $fechaDesbEmb]);

        header("Location: mis_citas.php");
        exit;
    }

    // PROCESAR DIFERIMIENTO DINÁMICO POR DONACIÓN PREVIA
    if ($donadoAntes === 'Si' && !empty($fechaUltDonac)) {
        $timeUlt = strtotime($fechaUltDonac);
        $diasEspera = ($tipoDonacionPrevia === 'Sangre Total') ? 90 : 1;
        $timeDesbloqueo = strtotime("+{$diasEspera} days", $timeUlt);
        
        if ($timeDesbloqueo > time()) {
            $fechaDesb = date('Y-m-d', $timeDesbloqueo);
            $motivoText = "Diferimiento preventivo: donación previa de {$tipoDonacionPrevia} ({$diasEspera} día(s) de reposo)";
            
            $stInsertDif = $db->prepare("INSERT INTO diferimientos_donante 
                (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo, pais_donacion, institucion_donacion, institucion_otro, ciudad_donacion, estado_donacion, tipo_donacion_previa, reaccion_previa, notificacion_enviada) 
                VALUES (?, 'temporal', ?, CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, 0)");
            $stInsertDif->execute([$uid, $motivoText, $fechaDesb, $paisFinal, $instFinal, $instOtro, $ciudadFinal, $estadoDonac, $tipoDonacionPrevia, $reacPrev]);

            header("Location: mis_citas.php");
            exit;
        }
    }

    if ($citaActiva) {
        $error = 'Ya cuentas con una cita programada activa. Por norma médica solo puedes agendar una nueva cita una vez concluida o cancelada la anterior.';
    } elseif ($bloqueoActivo) {
        $error = ($bloqueoActivo['tipo_diferimiento'] === 'definitivo')
            ? 'No tienes permitido agendar nuevas citas debido a un Rechazo Definitivo en tu expediente médico.'
            : 'No tienes permitido agendar citas hasta el ' . date('d/m/Y', strtotime($bloqueoActivo['fecha_desbloqueo'])) . ' debido a un diferimiento temporal activo.';
    } else {
        $curpIn       = $hasCurp ? $userCurp : strtoupper(trim($_POST['curp'] ?? ''));
        $fecha        = $_POST['fecha'] ?? '';
        $hora         = $_POST['hora'] ?? '';
        $tipoDonacion = $_POST['tipo_donacion'] ?? '';
        $sede         = $_POST['sede'] ?? '';
        $peso         = trim((string)($_POST['peso'] ?? ''));
        $tipoDonante  = $_POST['tipo_donante'] ?? '';

        $nombrePacRaw = trim($_POST['nombre_paciente'] ?? '');
        $nombrePacClean = preg_replace('/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/u', '', $nombrePacRaw);
        $nombrePac  = ($tipoDonante === 'reposicion' && !empty($nombrePacClean)) ? mb_convert_case(mb_strtolower($nombrePacClean, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') : null;
        $camaPiso   = ($tipoDonante === 'reposicion') ? trim($_POST['cama_piso'] ?? '') : null;
        $expediente = ($tipoDonante === 'reposicion') ? trim($_POST['expediente_paciente'] ?? '') : null;

        // VALIDACIÓN OFICIAL RENAPO DE CURP
        $regexCURPOficial = '/^[A-Z]{4}\d{6}[HM](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9]\d$/i';

        if (strlen($telefonoIn) !== 10) {
            $error = 'El número telefónico móvil debe contener exactamente 10 dígitos numéricos.';
        } elseif (!preg_match($regexCURPOficial, $curpIn)) {
            $error = 'La CURP ingresada no es válida según la estructura oficial RENAPO. Revisa la clave del Estado y consonantes.';
        } elseif ($edadIn < 18 || $edadIn > 65) {
            $error = 'Para ser donante voluntario debes tener entre 18 y 65 años de edad.';
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !checkdate((int)substr($fecha, 5, 2), (int)substr($fecha, 8, 2), (int)substr($fecha, 0, 4))) {
            $error = 'Por favor selecciona una fecha válida en el calendario.';
        } elseif (!in_array($hora, $slots, true)) {
            $error = 'Elige una hora dentro del horario de atención (' . $apertura . ' a ' . $cierre . ').';
        } elseif (!in_array((int)date('w', strtotime($fecha)), $diasAtencion, true)) {
            $error = 'No hay atención el día ' . $nombresDias[(int)date('w', strtotime($fecha))] . '. Elige otra fecha.';
        } elseif ((float)$peso < 50) {
            $error = 'El peso mínimo requerido para donar es de 50 kg por norma de salud.';
        } elseif ($tipoDonante === 'reposicion' && (empty($nombrePac) || empty($camaPiso) || empty($expediente))) {
            $error = 'Para donaciones por reposición, ingresa un nombre de paciente válido (solo letras), su cama/piso y número de expediente.';
        } else {
            if (!$hasCurp && !empty($curpIn)) {
                $db->prepare("UPDATE users SET curp = ? WHERE id = ?")->execute([$curpIn, $uid]);
            }

            $st = $db->prepare("SELECT TIMESTAMP(?, ?) >= DATE_ADD(NOW(), INTERVAL " . (int)$anticipacionMin . " MINUTE)");
            $st->execute([$fecha, $hora]);
            if (!$st->fetchColumn()) {
                $error = 'Esa hora ya no está disponible. Agenda con al menos ' . $anticipacionMin . ' minutos de anticipación.';
            } else {
                $st = $db->prepare("SELECT COUNT(*) FROM citas WHERE user_id = ? AND fecha = ? AND estado IN ('pendiente','confirmada')");
                $st->execute([$uid, $fecha]);
                if ($st->fetchColumn() > 0) {
                    $error = 'Ya tienes una cita programada para este mismo día.';
                }
            }
        }
    }

    if ($error === '') {
        $medicamentosIn = trim($_POST['medicamentos'] ?? '');
        $cirugiaIn      = trim($_POST['cirugia'] ?? '');

        // Llamada al método agendar con cifrado hexadecimal seguro
        $citaModel->agendar(
            $uid, 
            $fecha, 
            $hora, 
            $tipoDonacion, 
            $sede,
            $peso, 
            $donadoAntes,
            $medicamentosIn, 
            $cirugiaIn, 
            $tipoDonante
        );

        $lastId = $db->lastInsertId();
        if ($lastId && $tipoDonante === 'reposicion') {
            $db->prepare("UPDATE citas SET nombre_paciente = ?, cama_piso = ?, expediente_paciente = ? WHERE id = ?")
               ->execute([$nombrePac, $camaPiso, $expediente, $lastId]);
        }

        $waNota = '';
        try {
            $waOpt = $_POST['wa_opt'] ?? '1';
            if ($userWa !== 1) {
                $db->prepare("UPDATE users SET recibir_whatsapp = 1, fecha_consentimiento = NOW() WHERE id = ?")
                   ->execute([$uid]);
                $userWa = 1;
            }

            if (strlen($telNumLimpio) === 10 && $lastId) {
                $rWa = enviarCitaPorWhatsApp($db, $uid, (int)$lastId, true);
                if (($rWa['status'] ?? '') === 'success') {
                    $waNota = ' Te estamos enviando tu pase con código QR a tu WhatsApp.';
                } else {
                    $waNota = ' Cita agendada. Puedes consultar tu pase digital en Mis Citas.';
                }
            }
        } catch (Throwable $exWa) { }

        $_SESSION['flash'] = ['ok', 'Cita agendada exitosamente. Tu expediente clínico ha sido actualizado.' . $waNota];
        $_SESSION['cita_recien_agendada_id'] = $lastId;

        header("Location: mis_citas.php");
        exit();
    }
}

function sel($campo, $valor) { return (($_POST[$campo] ?? '') === $valor) ? 'selected' : ''; }

$pageTitle = "Agendar cita";
$active    = "agendar";
require "layout/header_user.php";
?>

<style>
.mini{border-radius:26px;padding:38px 44px;color:#fff;background:linear-gradient(120deg,#8f0d1f,#c1121f 55%,#e63946);position:relative;overflow:hidden;margin-bottom:28px}
.mini::before{content:"";position:absolute;width:300px;height:300px;border-radius:50%;background:rgba(255,255,255,.07);right:-70px;top:-110px}
.mini h1{font-size:32px;margin-bottom:8px;font-weight:800}
.mini p{font-size:16px;max-width:620px;opacity:.95}

.alert-banner-senior {
    background: #fef2f2;
    border: 3px solid #fca5a5;
    border-radius: 18px;
    padding: 20px 24px;
    margin-bottom: 24px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 10px 25px rgba(220,38,38,0.12);
}

.warning-box-senior {
    background: #fff1f2;
    border: 2.5px solid #f87171;
    border-radius: 14px;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 6px 16px rgba(220,38,38,0.08);
}

.input-senior-error {
    border: 3px solid #dc2626 !important;
    background-color: #fef2f2 !important;
    box-shadow: 0 0 0 4px rgba(220,38,38,0.2) !important;
}

.input-senior-ok {
    border: 2px solid #059669 !important;
    background-color: #f0fdf4 !important;
}

.banner-bloqueo-definitivo {
    background: #fef2f2;
    border: 2px solid #fca5a5;
    border-radius: 20px;
    padding: 28px 32px;
    margin-bottom: 28px;
    text-align: center;
    box-shadow: 0 10px 25px rgba(220,38,38,0.08);
}
.banner-bloqueo-definitivo h3 { color: #991b1b; font-size: 22px; font-weight: 800; margin: 0; }
.banner-bloqueo-definitivo p { color: #7f1d1d; font-size: 15.5px; margin: 12px 0 16px; line-height: 1.5; }

.banner-bloqueo-temporal {
    background: #fff7ed;
    border: 2px solid #fdba74;
    border-radius: 20px;
    padding: 28px 32px;
    margin-bottom: 28px;
    text-align: center;
    box-shadow: 0 10px 25px rgba(234,88,12,0.08);
}
.banner-bloqueo-temporal h3 { color: #9a3412; font-size: 22px; font-weight: 800; margin: 0; }
.banner-bloqueo-temporal p { color: #7c2d12; font-size: 16px; margin: 12px 0 16px; }

.banner-bloqueo-cita-activa {
    background: #f0f9ff;
    border: 2px solid #bae6fd;
    border-radius: 20px;
    padding: 28px 32px;
    margin-bottom: 28px;
    text-align: center;
    box-shadow: 0 10px 25px rgba(2,132,199,0.08);
}
.banner-bloqueo-cita-activa h3 { color: #0369a1; font-size: 22px; font-weight: 800; margin: 0; }
.banner-bloqueo-cita-activa p { color: #0c4a6e; font-size: 16px; margin: 12px 0 16px; line-height: 1.5; }

.cols{display:grid;grid-template-columns:1.4fr .6fr;gap:24px;align-items:start}
.fsec{background:#fff;border-radius:20px;box-shadow:0 8px 24px rgba(0,0,0,.04);padding:26px;margin-bottom:20px;border:1.5px solid #f1f5f9}
.fh{display:flex;align-items:center;gap:12px;margin-bottom:18px}
.fh i{font-style:normal;width:36px;height:36px;border-radius:12px;background:linear-gradient(135deg,var(--red),#8f0d1f);color:#fff;font-weight:800;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0}
.fh h3{font-size:18px;font-weight:700;color:#0f172a}
.fg{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.fg .full{grid-column:1/-1}

.fsec label{display:block;font-size:14px;font-weight:800;margin-bottom:6px;color:#0f172a}
.fsec input[type=date], .fsec input[type=text], .fsec input[type=number], .fsec select{width:100%;padding:14px 16px;border:2px solid #cbd5e1;border-radius:12px;font-size:15px;font-weight:600;font-family:inherit;outline:none;background:#fff;transition:.2s}
.fsec input:focus, .fsec select:focus, .fsec textarea:focus{border-color:var(--red);box-shadow:0 0 0 3px rgba(193,18,31,.15)}
.fsec input[readonly]{background:#f8fafc;color:#475569;cursor:not-allowed;border-color:#cbd5e1;font-weight:700}
.fsec textarea{width:100%;min-height:90px;padding:14px 16px;border:2px solid #cbd5e1;border-radius:12px;font-size:15px;font-family:inherit;outline:none;resize:vertical}
.curp-status{display:inline-flex;align-items:center;gap:8px;font-size:13.5px;color:#059669;font-weight:800;margin-top:8px}

.triaje-box{background:#f8fafc;border:2px solid #e2e8f0;border-radius:16px;padding:20px;margin-bottom:20px}
.triaje-q{margin-bottom:16px}
.triaje-q:last-child{margin-bottom:0}
.triaje-q label{font-size:15px;font-weight:800;color:#0f172a;display:block;margin-bottom:8px}
.triaje-opts{display:flex;gap:12px}
.triaje-opts button{flex:1;padding:12px;border-radius:12px;border:2px solid #cbd5e1;background:#fff;font-size:15px;font-weight:800;color:#334155;cursor:pointer;transition:.2s}
.triaje-opts button.active-yes{background:#fef2f2;border-color:#fca5a5;color:#dc2626}
.triaje-opts button.active-no{background:#f0fdf4;border-color:#86efac;color:#16a34a}

.triaje-result{display:none;padding:18px;border-radius:14px;margin-top:16px;font-size:15px;line-height:1.6;font-weight:600}
.triaje-result.ok{background:#f0fdf4;border:2px solid #86efac;color:#15803d}
.triaje-result.bad{background:#fef2f2;border:2px solid #fca5a5;color:#991b1b}

.patient-box{background:#f8fafc;border:2px dashed #94a3b8;border-radius:16px;padding:22px;margin-top:14px;display:none}

.privacy-modal-overlay{position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(15,23,42,.6);backdrop-filter:blur(4px);z-index:9999;display:none;align-items:center;justify-content:center;padding:20px}
.privacy-modal-card{background:#fff;border-radius:24px;max-width:560px;width:100%;padding:30px;box-shadow:0 20px 50px rgba(0,0,0,.2);position:relative;animation:modalIn .3s ease}
@keyframes modalIn{from{opacity:0;transform:scale(.95)}to{opacity:1;transform:scale(1)}}

.block-modal-overlay{position:fixed;top:0;left:0;width:100%;height:100%;background:rgba(15,23,42,.75);backdrop-filter:blur(6px);z-index:10001;display:none;align-items:center;justify-content:center;padding:20px}
.block-modal-card{background:#fff;border-radius:28px;max-width:520px;width:100%;padding:32px;text-align:center;box-shadow:0 25px 50px rgba(0,0,0,.3);border:3px solid #fdba74;animation:modalIn .3s ease}

.send{display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:10px}
.send a{color:#64748b;font-weight:700;font-size:15px;text-decoration:none}
.send a:hover{text-decoration:underline}
.side{position:sticky;top:90px}
.chk{list-style:none;padding:0;margin:0}
.chk li{padding:12px 0 12px 36px;position:relative;font-size:14.5px;font-weight:600;border-bottom:1px dashed #e2e8f0;color:#334155}
.chk li:last-child{border:none}
.chk li svg{position:absolute;left:0;top:10px;color:var(--red)}
.btn-gob{display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-size:13.5px;color:#0284c7;font-weight:800;text-decoration:none}

@media(max-width:900px){.cols{grid-template-columns:1fr}.fg{grid-template-columns:1fr}.side{position:static}.mini{padding:28px 24px}}
</style>

<section class="mini">
    <h1>Agenda tu Cita de Donación</h1>
    <p>Completa el cuestionario preventivo para confirmar tu aptitud médica y reservar tu horario sin esperas en ventanilla.</p>
</section>

<!-- BANNER PRINCIPAL DE ERRORES -->
<div id="main_error_banner" class="alert-banner-senior" style="display:none;">
    <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#991b1b" stroke-width="2.5" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div>
        <strong id="main_error_title" style="font-size:18px; color:#991b1b; display:block; margin-bottom:4px;">Hay datos por corregir en el formulario</strong>
        <p id="main_error_desc" style="font-size:15.5px; color:#7f1d1d; margin:0; font-weight:600;">Por favor revisa la sección indicada en pantalla.</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert-banner-senior">
        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#991b1b" stroke-width="2.5" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div>
            <strong style="font-size:18px; color:#991b1b; display:block; margin-bottom:4px;">Atención:</strong>
            <p style="font-size:15.5px; color:#7f1d1d; margin:0; font-weight:600;"><?= e($error) ?></p>
        </div>
    </div>
<?php endif; ?>

<!-- 1. BLOQUEO POR CITA DUPLICADA EN CURSO -->
<?php if ($citaActiva): 
    $folioActivo = "SB-CIT-" . str_pad($citaActiva['id'], 6, "0", STR_PAD_LEFT);
    $fechaActiva = date('d/m/Y', strtotime($citaActiva['fecha']));
    $horaActiva  = substr($citaActiva['hora'], 0, 5);
?>
    <div class="banner-bloqueo-cita-activa">
        <div style="display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:8px">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M12 14v-2"/><path d="M12 18h.01"/></svg>
            <h3>CITA PROGRAMADA EN CURSO</h3>
        </div>
        <p>
            Ya cuentas con una cita activa registrada bajo el Folio <b><?= $folioActivo ?></b> para el día <b><?= $fechaActiva ?></b> a las <b><?= $horaActiva ?> hrs</b>.<br>
            Por normativa hospitalaria, únicamente se permite tener una cita agendada a la vez. Puedes consultar tu pase digital QR o gestionar tu cita actual desde tu panel.
        </p>
        <a href="mis_citas.php" class="btn-r" style="display:inline-block;margin-top:6px; background:#0284c7;">Ver y Administrar Mi Cita</a>
    </div>

<!-- 2. BLOQUEO DEFINITIVO POR ITS / PERMANENTE -->
<?php elseif ($bloqueoActivo && $bloqueoActivo['tipo_diferimiento'] === 'definitivo'): ?>
    <div class="banner-bloqueo-definitivo">
        <div style="display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:8px">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#991b1b" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
            <h3>PERFIL NO APTO PARA DONACIÓN DE SANGRE</h3>
        </div>
        <p>
            Estimado donante, según los registros de valoración médica de tu expediente, tu perfil cuenta con un <b>Rechazo Definitivo</b> por criterio clínico normativo.<br>
            <b>Por seguridad de la red hospitalaria no es posible agendar nuevas citas para donación.</b>
        </p>
        <a href="mis_citas.php" class="btn-r" style="display:inline-block;margin-top:10px">Ver Historial de Citas</a>
    </div>

<!-- 3. BLOQUEO TEMPORAL DE DONACIÓN RECIENTE O CLÍNICO -->
<?php elseif ($bloqueoActivo && $bloqueoActivo['tipo_diferimiento'] === 'temporal'): 
    $diasFaltantes = (int)ceil((strtotime($bloqueoActivo['fecha_desbloqueo']) - time()) / 86400);
    if ($diasFaltantes < 1) $diasFaltantes = 1;
?>
    <div class="banner-bloqueo-temporal">
        <div style="display:flex;align-items:center;justify-content:center;gap:12px;margin-bottom:8px">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#9a3412" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <h3>PERIODO DE DIFERIMIENTO TEMPORAL EN CURSO</h3>
        </div>
        <p style="margin-bottom:10px;">
            <?= e($bloqueoActivo['motivo'] ?: 'Cuentas con un periodo de recuperación por donación de sangre reciente.') ?><br>
            <b>Te faltan <span style="font-size:22px; color:#c1121f; font-weight:800;"><?= $diasFaltantes ?> día(s)</span> para poder realizar tu próxima donación.</b>
        </p>
        <p>
            <b>Su próxima cita podrá ser agendada a partir del:</b> 
            <span style="font-size: 20px; font-weight: 800; color: #c1121f; text-decoration: underline;">
                <?= date('d/m/Y', strtotime($bloqueoActivo['fecha_desbloqueo'])) ?>
            </span>
        </p>
        <a href="mis_citas.php" class="btn-r" style="display:inline-block;margin-top:10px">Ver Historial de Citas</a>
    </div>

<?php else: ?>

<div class="cols">
<form method="POST" id="formAgenda">
    <input type="hidden" name="wa_opt" id="waOpt" value="1">

    <!-- PASO 1: CUESTIONARIO PREVENTIVO DE DONACIÓN -->
    <div class="fsec" id="sec_triaje">
        <div class="fh"><i>1</i><h3>Cuestionario Preventivo de Donación</h3></div>
        <p style="font-size:14px;color:#64748b;margin-bottom:16px">Responde estas breves preguntas sanitarias para calcular tu aptitud antes de acudir al hospital:</p>

        <div class="triaje-box">
            <div class="triaje-q">
                <label>1. ¿Tienes entre 18 y 65 años de edad?</label>
                <div class="triaje-opts">
                    <button type="button" onclick="setTriaje('edad', true, this)">Sí</button>
                    <button type="button" onclick="setTriaje('edad', false, this)">No</button>
                </div>
            </div>

            <div class="triaje-q">
                <label>2. ¿Te has realizado tatuajes, piercings o acupuntura en los últimos 12 meses?</label>
                <div class="triaje-opts">
                    <button type="button" onclick="setTriaje('tatuaje', true, this)">Sí</button>
                    <button type="button" onclick="setTriaje('tatuaje', false, this)">No</button>
                </div>
            </div>

            <div class="triaje-q">
                <label>3. ¿Has tenido fiebre, gripe, diarrea o tomado antibióticos en los últimos 14 días?</label>
                <div class="triaje-opts">
                    <button type="button" onclick="setTriaje('infeccion', true, this)">Sí</button>
                    <button type="button" onclick="setTriaje('infeccion', false, this)">No</button>
                </div>
            </div>

            <div class="triaje-q">
                <label>4. ¿Has tenido alguna cirugía mayor en los últimos 6 meses?</label>
                <div class="triaje-opts">
                    <button type="button" onclick="setTriaje('cirugia', true, this)">Sí</button>
                    <button type="button" onclick="setTriaje('cirugia', false, this)">No</button>
                </div>
            </div>

            <div class="triaje-result" id="triajeResult"></div>
        </div>
    </div>

    <!-- PASO 2: IDENTIFICACIÓN Y TIPO DE DONANTE -->
    <div class="fsec" id="sec_curp">
        <div class="fh"><i>2</i><h3>Identificación y Datos del Donante</h3></div>
        <div class="fg">
            <div class="full" id="curpGroup">
                <label for="curpInput">CURP (Clave Única de Registro de Población) *</label>
                <?php if ($hasCurp): ?>
                    <input type="text" id="curpInput" name="curp" value="<?= e($userCurp) ?>" readonly>
                    <span class="curp-status">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                        CURP verificada y vinculada a tu expediente
                    </span>
                <?php else: ?>
                    <input type="text" id="curpInput" name="curp" maxlength="18" value="<?= e($_POST['curp'] ?? '') ?>" style="text-transform:uppercase" placeholder="Ingresa los 18 caracteres de tu CURP" required>
                    
                    <div id="curp_warning_box" class="warning-box-senior" style="display:none; margin-top:10px;">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#991b1b" stroke-width="2.5" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <div>
                            <strong style="font-size:16px; color:#991b1b; display:block;">Atención con la CURP:</strong>
                            <span id="curp_warning_text" style="font-size:15px; color:#7f1d1d; font-weight:600;">La CURP debe cumplir con la estructura oficial RENAPO (18 caracteres).</span>
                        </div>
                    </div>

                    <a href="https://www.gob.mx/curp/" target="_blank" class="btn-gob">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <span>Consulta tu CURP en el portal oficial</span>
                    </a>
                <?php endif; ?>
            </div>

            <div class="full">
                <label for="telefonoInput">Número Telefónico Móvil * (10 dígitos para tu Pase QR vía WhatsApp)</label>
                <input type="text" id="telefonoInput" name="telefono" inputmode="numeric" pattern="[0-9]{10}" maxlength="10"
                       placeholder="Ej. 9661234567" value="<?= e($telNumLimpio ?: ($_POST['telefono'] ?? '')) ?>"
                       oninput="this.value = this.value.replace(/[^0-9]/g, '');" required>
                <small style="color:#0284c7; font-size:13px; font-weight:700; display:flex; align-items:center; gap:6px; margin-top:6px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2.5"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <span>A este número te enviaremos tu Pase Digital y recordatorio de cita.</span>
                </small>
            </div>

            <div>
                <label for="sexoSelect">Sexo Biológico *</label>
                <select id="sexoSelect" name="sexo" onchange="evaluarSexoBiologico()" required>
                    <option value="">Seleccione</option>
                    <option value="Hombre" <?= (($uInfo['sexo'] ?? '') === 'Hombre' || ($_POST['sexo'] ?? '') === 'Hombre') ? 'selected' : '' ?>>Hombre</option>
                    <option value="Mujer" <?= (($uInfo['sexo'] ?? '') === 'Mujer' || ($_POST['sexo'] ?? '') === 'Mujer') ? 'selected' : '' ?>>Mujer</option>
                </select>
            </div>

            <div>
                <label for="edadInput">Edad Actual (años) *</label>
                <input type="number" id="edadInput" name="edad" min="18" max="65" placeholder="Ej. 28" value="<?= e($uInfo['edad'] ?? $_POST['edad'] ?? '') ?>" required>
            </div>

            <div class="full">
                <label for="tipoSangreSelect">Grupo y Factor Rh (Tipo de Sangre) *</label>
                <select id="tipoSangreSelect" name="tipo_sanguineo" required>
                    <option value="">Seleccione grupo sanguíneo</option>
                    <option value="O+" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'O+' || ($_POST['tipo_sanguineo'] ?? '') === 'O+') ? 'selected' : '' ?>>O positivo (O+)</option>
                    <option value="O-" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'O-' || ($_POST['tipo_sanguineo'] ?? '') === 'O-') ? 'selected' : '' ?>>O negativo (O-)</option>
                    <option value="A+" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'A+' || ($_POST['tipo_sanguineo'] ?? '') === 'A+') ? 'selected' : '' ?>>A positivo (A+)</option>
                    <option value="A-" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'A-' || ($_POST['tipo_sanguineo'] ?? '') === 'A-') ? 'selected' : '' ?>>A negativo (A-)</option>
                    <option value="B+" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'B+' || ($_POST['tipo_sanguineo'] ?? '') === 'B+') ? 'selected' : '' ?>>B positivo (B+)</option>
                    <option value="B-" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'B-' || ($_POST['tipo_sanguineo'] ?? '') === 'B-') ? 'selected' : '' ?>>B negativo (B-)</option>
                    <option value="AB+" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'AB+' || ($_POST['tipo_sanguineo'] ?? '') === 'AB+') ? 'selected' : '' ?>>AB positivo (AB+)</option>
                    <option value="AB-" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'AB-' || ($_POST['tipo_sanguineo'] ?? '') === 'AB-') ? 'selected' : '' ?>>AB negativo (AB-)</option>
                    <option value="No lo se" <?= (($uInfo['tipo_sanguineo'] ?? '') === 'No lo se' || ($_POST['tipo_sanguineo'] ?? '') === 'No lo se') ? 'selected' : '' ?>>No lo sé (Se determinará en el laboratorio)</option>
                </select>
            </div>

            <div class="full" id="boxMujerEmbarazo" style="display:none; background:#fef2f2; border:2px solid #fca5a5; padding:18px; border-radius:14px;">
                <label for="embarazo_lactancia" style="color:#991b1b;">
                    ¿Te encuentras actualmente embarazada, en periodo de lactancia o tuviste un parto/aborto en los últimos 6 meses? *
                </label>
                <select id="embarazo_lactancia" name="embarazo_lactancia">
                    <option value="No" selected>No (Ninguna de las anteriores)</option>
                    <option value="Si">Sí (Embarazada, lactando o parto/aborto &lt;6 meses)</option>
                </select>
                <small style="color:#7f1d1d; display:block; margin-top:6px; font-weight:600;">
                    Por seguridad materno-infantil (NOM-253), las mujeres gestantes o en periodo de lactancia deben guardar reposo de 6 meses antes de donar.
                </small>
            </div>

            <div class="full">
                <label for="tipoDonante">¿Cuál es el destino de tu donación? *</label>
                <select id="tipoDonante" name="tipo_donante" onchange="togglePacienteBox()" required>
                    <option value="">Seleccione</option>
                    <option value="altruista" <?= sel('tipo_donante', 'altruista') ?>>Donación Altruista (Para cualquier paciente en urgencias)</option>
                    <option value="reposicion" <?= sel('tipo_donante', 'reposicion') ?>>Donación por Reposición (Para familiar o conocido)</option>
                </select>
            </div>

            <div class="full patient-box" id="pacienteBox">
                <h4 style="margin:0 0 14px;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:10px;font-weight:800">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--red)" stroke-width="2.5"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    Ficha del Paciente Hospitalizado
                </h4>
                <div class="fg">
                    <div class="full">
                        <label for="nombre_paciente">Nombre Completo del Paciente * (Solo letras)</label>
                        <input type="text" id="nombre_paciente" name="nombre_paciente" value="<?= e($_POST['nombre_paciente'] ?? '') ?>" placeholder="Ej. María Elena Gómez López"
                               oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');">
                    </div>
                    <div>
                        <label for="cama_piso">Cama / Piso / Área *</label>
                        <input type="text" id="cama_piso" name="cama_piso" value="<?= e($_POST['cama_piso'] ?? '') ?>" placeholder="Ej. Cama 302 - Piso 3 Quirófano">
                    </div>
                    <div>
                        <label for="expediente_paciente">Número de Expediente / Folio *</label>
                        <input type="text" id="expediente_paciente" name="expediente_paciente" value="<?= e($_POST['expediente_paciente'] ?? '') ?>" placeholder="Ej. EXP-2026-8891">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- PASO 3: INFORMACIÓN DE LA CITA -->
    <div class="fsec" id="sec_reserva">
        <div class="fh"><i>3</i><h3>Reserva de Cita</h3></div>
        <div class="fg">
            <div>
                <label for="fecha">Fecha de Cita *</label>
                <input type="date" id="fecha" name="fecha" min="<?= e($hoy) ?>" max="<?= e($maxFecha) ?>" value="<?= e($_POST['fecha'] ?? '') ?>" required>
            </div>
            <div>
                <label for="hora">Horario Disponible * (<?= e($apertura) ?> a <?= e($ultimaCita) ?>)</label>
                <select id="hora" name="hora" required>
                    <option value="">Seleccione</option>
                    <?php foreach ($slots as $s): ?>
                        <option value="<?= $s ?>" <?= sel('hora', $s) ?>><?= $s ?> hrs</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="tipo_donacion">Tipo de Donación *</label>
                <select id="tipo_donacion" name="tipo_donacion" required>
                    <option value="">Seleccione</option>
                    <?php foreach ($tiposDon as $td): ?>
                        <option value="<?= e($td) ?>" <?= sel('tipo_donacion', $td) ?>><?= e($td) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="sede">Sede Hospitalaria *</label>
                <select id="sede" name="sede" required>
                    <option value="">Seleccione</option>
                    <?php foreach ($sedes as $sd): ?>
                        <option value="<?= e($sd) ?>" <?= sel('sede', $sd) ?>><?= e($sd) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <!-- PASO 4: ANTECEDENTES Y REGISTRO DE ÚLTIMA DONACIÓN -->
    <div class="fsec" id="sec_fisicos">
        <div class="fh"><i>4</i><h3>Parámetros Físicos y Antecedentes</h3></div>
        <div class="fg">
            <div>
                <label for="pesoInput">Peso Corporal (kg) *</label>
                <input type="number" id="pesoInput" name="peso" min="50" max="250" placeholder="Mínimo 50 kg" value="<?= e($_POST['peso'] ?? '') ?>" required>
            </div>
            <div>
                <label for="donado_antes">¿Ha donado anteriormente? *</label>
                <select id="donado_antes" name="donado_antes" onchange="toggleUltimaDonacionBox()" required>
                    <option value="">Seleccione</option>
                    <option value="Si" <?= sel('donado_antes', 'Si') ?>>Sí</option>
                    <option value="No" <?= sel('donado_antes', 'No') ?>>No</option>
                </select>
            </div>

            <div class="full" id="ultimaDonacionBox" style="display:none; background:#fff7ed; padding:24px; border-radius:20px; border:2px solid #fdba74; margin-top:10px;">
                <div style="display:flex; align-items:center; gap:10px; margin-bottom:14px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ea580c" stroke-width="2.5"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    <h4 style="margin:0; font-size:17px; color:#9a3412; font-weight:800;">
                        Detalles de tu Última Donación (Registro NOM-253)
                    </h4>
                </div>

                <div class="fg">
                    <div class="full">
                        <label for="pais_donacion" style="color:#7c2d12;">¿En qué País realizaste tu última donación? *</label>
                        <select id="pais_donacion" name="pais_donacion" onchange="togglePaisDonacion()">
                            <option value="México" selected>México</option>
                            <option value="Otro">Otro País</option>
                        </select>
                    </div>

                    <div class="full" id="pais_otro_box" style="display:none;">
                        <label for="pais_otro" style="color:#7c2d12;">Escribe el Nombre del País * (Solo letras)</label>
                        <input type="text" id="pais_otro" name="pais_otro" placeholder="Ej. Estados Unidos, Guatemala, España"
                               oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');">
                    </div>

                    <div class="full">
                        <label for="institucion_donacion" style="color:#7c2d12;">¿En qué institución u hospital la realizaste? *</label>
                        <select id="institucion_donacion" name="institucion_donacion" onchange="toggleInstitucionOtro()">
                            <option value="">Seleccione Institución</option>
                            <option value="IMSS">IMSS (Instituto Mexicano del Seguro Social)</option>
                            <option value="Hospital General">Hospital General / Secretaría de Salud</option>
                            <option value="Cruz Roja">Cruz Roja Mexicana</option>
                            <option value="Banco Central de Sangre">Banco Central de Sangre</option>
                            <option value="ISSSTE">ISSSTE</option>
                            <option value="ISSTECH">ISSTECH / Estatal</option>
                            <option value="Hospital Privado">Hospital / Clínica Privada</option>
                            <option value="Otro">Otro (Especificar)</option>
                        </select>
                    </div>

                    <div class="full" id="institucion_otro_box" style="display:none;">
                        <label for="institucion_otro" style="color:#7c2d12;">Escribe el nombre del Hospital o Banco de Sangre *</label>
                        <input type="text" id="institucion_otro" name="institucion_otro" placeholder="Ej. Sanatorio San José, Clínica San Cristóbal">
                    </div>

                    <div class="full fg" id="estado_ciudad_box">
                        <div>
                            <label for="estado_donacion" style="color:#7c2d12;">Estado *</label>
                            <select id="estado_donacion" name="estado_donacion" onchange="cargarMunicipios()">
                                <option value="">Seleccione Estado</option>
                                <option value="Aguascalientes">Aguascalientes</option>
                                <option value="Baja California">Baja California</option>
                                <option value="Baja California Sur">Baja California Sur</option>
                                <option value="Campeche">Campeche</option>
                                <option value="Chiapas">Chiapas</option>
                                <option value="Chihuahua">Chihuahua</option>
                                <option value="Ciudad de México">Ciudad de México (CDMX)</option>
                                <option value="Coahuila">Coahuila</option>
                                <option value="Colima">Colima</option>
                                <option value="Durango">Durango</option>
                                <option value="Estado de México">Estado de México</option>
                                <option value="Guanajuato">Guanajuato</option>
                                <option value="Guerrero">Guerrero</option>
                                <option value="Hidalgo">Hidalgo</option>
                                <option value="Jalisco">Jalisco</option>
                                <option value="Michoacán">Michoacán</option>
                                <option value="Morelos">Morelos</option>
                                <option value="Nayarit">Nayarit</option>
                                <option value="Nuevo León">Nuevo León</option>
                                <option value="Oaxaca">Oaxaca</option>
                                <option value="Puebla">Puebla</option>
                                <option value="Querétaro">Querétaro</option>
                                <option value="Quintana Roo">Quintana Roo</option>
                                <option value="San Luis Potosí">San Luis Potosí</option>
                                <option value="Sinaloa">Sinaloa</option>
                                <option value="Sonora">Sonora</option>
                                <option value="Tabasco">Tabasco</option>
                                <option value="Tamaulipas">Tamaulipas</option>
                                <option value="Tlaxcala">Tlaxcala</option>
                                <option value="Veracruz">Veracruz</option>
                                <option value="Yucatán">Yucatán</option>
                                <option value="Zacatecas">Zacatecas</option>
                            </select>
                        </div>

                        <div>
                            <label for="ciudad_donacion" style="color:#7c2d12;">Ciudad / Municipio *</label>
                            <select id="ciudad_donacion" name="ciudad_donacion" onchange="toggleCiudadOtro()">
                                <option value="">Seleccione un Estado primero</option>
                            </select>
                        </div>

                        <div class="full" id="ciudad_otro_box" style="display:none;">
                            <label for="ciudad_otro" style="color:#7c2d12;">Escribe tu Ciudad o Municipio * (Solo letras)</label>
                            <input type="text" id="ciudad_otro" name="ciudad_otro" placeholder="Ej. Villaflores, Huixtla, San Juan Chamula"
                                   oninput="this.value = this.value.replace(/[^a-zA-ZáéíóúÁÉÍÓÚñÑ\s\.\'-]/g, '');">
                        </div>
                    </div>

                    <div>
                        <label for="tipo_donacion_previa" style="color:#7c2d12;">¿Qué tipo de donación realizaste? *</label>
                        <select id="tipo_donacion_previa" name="tipo_donacion_previa" onchange="verificarDonacionReciente()">
                            <option value="Sangre Total" selected>Sangre Total (3 meses de espera)</option>
                            <option value="Plaquetas">Plaquetas / Aféresis (14 días de espera - Modo Prueba: 1 día)</option>
                            <option value="Plasma">Plasma (14 días de espera - Modo Prueba: 1 día)</option>
                        </select>
                    </div>

                    <div>
                        <label for="reaccion_previa" style="color:#7c2d12;">¿Tuviste alguna complicación o reacción? *</label>
                        <select id="reaccion_previa" name="reaccion_previa">
                            <option value="Sin complicaciones">Ninguna / Todo excelente</option>
                            <option value="Mareo o desmayo">Mareo / Reacción vagal leve</option>
                        </select>
                    </div>

                    <div class="full" style="border-top:1.5px dashed #fdba74; padding-top:14px; margin-top:6px;">
                        <label for="fecha_ultima_donacion" style="color:#9a3412; font-size:15px;">¿En qué fecha fue tu última donación? *</label>
                        <input type="date" id="fecha_ultima_donacion" name="fecha_ultima_donacion" max="<?= date('Y-m-d') ?>" onchange="verificarDonacionReciente()">
                    </div>
                </div>

                <div style="font-size:13px; color:#7c2d12; margin-top:14px; font-weight:600; line-height:1.4; background:rgba(255,255,255,0.6); padding:10px 14px; border-radius:10px; display:flex; align-items:center; gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#9a3412" stroke-width="2.5" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                    <span><b>Optimización de expediente:</b> Estos datos se guardan en tu perfil. El sistema calcula automáticamente el periodo de reposo normativo.</span>
                </div>
            </div>

            <div class="full">
                <label for="medicamentos">Medicamentos actuales o tratamientos activos</label>
                <textarea id="medicamentos" name="medicamentos" placeholder="Si no consumes ningún medicamento, déjalo en blanco"><?= e($_POST['medicamentos'] ?? '') ?></textarea>
            </div>
        </div>
    </div>

    <div class="send">
        <button type="button" class="btn-r" id="btnSubmit" onclick="solicitarConfirmacion()">Confirmar y Agendar Cita</button>
        <a href="dashboard.php">Cancelar y volver</a>
    </div>
</form>

<aside class="side">
    <div class="card">
        <h3>Indicaciones de Cita</h3>
        <ul class="chk">
            <li>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                Llevar identificación oficial (INE o Pasaporte)
            </li>
            <li>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                CURP vinculada al expediente
            </li>
            <li>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                Ayuno ligero de 4 horas (evitar grasas)
            </li>
            <li>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                Haber dormido mínimo 6 horas la noche previa
            </li>
        </ul>
    </div>
</aside>
</div>

<?php endif; ?>

<!-- VENTANA MODAL DE BLOQUEO TEMPORAL -->
<div class="block-modal-overlay" id="blockModalDonacion">
    <div class="block-modal-card">
        <div style="width:64px;height:64px;border-radius:50%;background:#ffedd5;color:#ea580c;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </div>
        <h3 style="font-size:22px; font-weight:800; color:#9a3412; margin-bottom:10px;">DONACIÓN RECIENTE DETECTADA</h3>
        <p style="font-size:15px; color:#7c2d12; line-height:1.5; margin-bottom:14px;">
            Has indicado que donaste recientemente en <b id="lblInstDonac">otra institución</b>. Por norma médica oficial (NOM-253-SSA1), se requiere un periodo de reposo de <b id="lblTiempoReposo">90 días (3 meses)</b>.
        </p>
        
        <div style="background:#fff7ed; border:2px solid #fdba74; padding:18px; border-radius:18px; margin-bottom:20px;">
            <span style="font-size:14px; color:#9a3412; display:block; font-weight:700;">DÍAS FALTANTES PARA TU PRÓXIMA DONACIÓN:</span>
            <div id="cntDiasFaltantes" style="font-size:38px; font-weight:800; color:#c1121f; margin:6px 0;">-- días</div>
            <span style="font-size:14.5px; color:#7c2d12; font-weight:700;">
                Podrás agendar tu nueva cita a partir del: <u id="txtFechaProximaDonacion" style="color:#c1121f;">--/--/----</u>
            </span>
        </div>

        <button type="button" class="btn-r" style="width:100%; font-size:16px; padding:14px;" onclick="confirmarBloqueoDonacionReciente()">
            Entendido y Guardar Registro
        </button>
    </div>
</div>

<!-- VENTANA MODAL DE PRIVACIDAD Y CONSENTIMIENTO -->
<div class="privacy-modal-overlay" id="privacyModal">
    <div class="privacy-modal-card">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px">
            <div style="width:40px;height:40px;border-radius:12px;background:#dbeafe;color:#1e40af;display:flex;align-items:center;justify-content:center">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </div>
            <h3 style="font-size:20px;font-weight:800;color:#0f172a;margin:0">Consentimiento y Protección de Datos</h3>
        </div>
        <p style="font-size:14.5px;color:#475569;line-height:1.6;margin-bottom:14px">
            Antes de procesar tu cita, declaras que las respuestas proporcionadas son verídicas y autorizas el tratamiento confidencial de tus datos médicos bajo la <b>NOM-253-SSA1-2012</b>. Te enviaremos tu Pase Digital QR por WhatsApp al número ingresado.
        </p>
        <div style="display:flex;gap:10px;margin-top:16px">
            <button type="button" class="btn-r" style="flex:1" onclick="procesarEnvioFinal()">Aceptar y Agendar Cita</button>
            <button type="button" style="background:#e2e8f0;color:#334155;border:none;padding:12px 18px;border-radius:12px;font-weight:700;cursor:pointer" onclick="closePrivacyModal()">Revisar Datos</button>
        </div>
    </div>
</div>

<script>
// VALIDACIÓN DE CURP Y TELÉFONO EN TIEMPO REAL
document.addEventListener("DOMContentLoaded", function() {
    const curpInp = document.getElementById("curpInput");
    const warnBox = document.getElementById("curp_warning_box");
    const warnTxt = document.getElementById("curp_warning_text");
    const telInp  = document.getElementById("telefonoInput");
    
    // REGEX ESTRICTA ESTRUCTURA RENAPO CON ENTIDADES FEDERATIVAS
    const regexCURP = /^[A-Z]{4}\d{6}[HM](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9]\d$/i;

    if (curpInp && !curpInp.readOnly) {
        curpInp.addEventListener("input", function() {
            let val = this.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            this.value = val;

            if (val.length === 0) {
                warnBox.style.display = "none";
                this.classList.remove("input-senior-error", "input-senior-ok");
            } else if (val.length < 18) {
                warnBox.style.display = "flex";
                warnTxt.textContent = "La CURP debe tener exactamente 18 caracteres (llevas " + val.length + ").";
                this.classList.add("input-senior-error");
                this.classList.remove("input-senior-ok");
            } else if (val.length === 18) {
                if (!regexCURP.test(val)) {
                    warnBox.style.display = "flex";
                    warnTxt.textContent = "El formato de la CURP es inválido según RENAPO. Revisa la clave del Estado o consonantes.";
                    this.classList.add("input-senior-error");
                    this.classList.remove("input-senior-ok");
                } else {
                    warnBox.style.display = "none";
                    this.classList.remove("input-senior-error");
                    this.classList.add("input-senior-ok");
                }
            }
        });
    }

    if (telInp) {
        telInp.addEventListener("input", function() {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length === 10) {
                this.classList.remove("input-senior-error");
                this.classList.add("input-senior-ok");
            } else {
                this.classList.remove("input-senior-ok");
            }
        });
    }
});

// BASE DE DATOS DE MUNICIPIOS POR ESTADO
const municipiosMX = {
    "Chiapas": ["Tuxtla Gutiérrez", "Tapachula", "San Cristóbal de las Casas", "Comitán de Domínguez", "Chiapa de Corzo", "Palenque", "Tonalá", "Villaflores", "Ocosingo", "Huixtla", "Motozintla", "Pichucalco", "Arriaga", "Otro"],
    "Ciudad de México": ["Álvaro Obregón", "Azcapotzalco", "Benito Juárez", "Coyoacán", "Cuajimalpa", "Cuauhtémoc", "Gustavo A. Madero", "Iztacalco", "Iztapalapa", "Magdalena Contreras", "Miguel Hidalgo", "Milpa Alta", "Tláhuac", "Tlalpan", "Venustiano Carranza", "Xochimilco"],
    "Jalisco": ["Guadalajara", "Zapopan", "Tlaquepaque", "Tonalá", "Puerto Vallarta", "Tlajomulco de Zúñiga", "Ciudad Guzmán", "Lagos de Moreno", "Otro"],
    "Nuevo León": ["Monterrey", "Guadalupe", "San Pedro Garza García", "San Nicolás de los Garza", "Apodaca", "General Escobedo", "Santa Catarina", "Otro"],
    "Estado de México": ["Toluca", "Ecatepec", "Nezahualcóyotl", "Naucalpan", "Tlalnepantla", "Chimalhuacán", "Cuautitlán Izcalli", "Metepec", "Otro"],
    "Veracruz": ["Veracruz", "Xalapa", "Coatzacoalcos", "Poza Rica", "Córdoba", "Orizaba", "Minatitlán", "Tuxpan", "Otro"],
    "Puebla": ["Puebla", "Tehuacán", "San Martín Texmelucan", "San Pedro Cholula", "Atlixco", "Otro"],
    "Yucatán": ["Mérida", "Valladolid", "Tizimín", "Progreso", "Kanasín", "Otro"]
};

function evaluarSexoBiologico() {
    var sexo = document.getElementById("sexoSelect").value;
    var box = document.getElementById("boxMujerEmbarazo");
    if (box) {
        box.style.display = (sexo === "Mujer") ? "block" : "none";
        document.getElementById("embarazo_lactancia").required = (sexo === "Mujer");
    }
}

function togglePaisDonacion() {
    var pais = document.getElementById("pais_donacion").value;
    var boxOtroPais = document.getElementById("pais_otro_box");
    var boxEstCiu = document.getElementById("estado_ciudad_box");
    var inPaisOtro = document.getElementById("pais_otro");

    if (pais === "Otro") {
        boxOtroPais.style.display = "block";
        boxEstCiu.style.display = "none";
        inPaisOtro.required = true;

        document.getElementById("estado_donacion").required = false;
        document.getElementById("ciudad_donacion").required = false;
    } else {
        boxOtroPais.style.display = "none";
        boxEstCiu.style.display = "flex";
        inPaisOtro.required = false;

        document.getElementById("estado_donacion").required = true;
        document.getElementById("ciudad_donacion").required = true;
    }
}

function toggleInstitucionOtro() {
    var inst = document.getElementById("institucion_donacion").value;
    var boxOtro = document.getElementById("institucion_otro_box");
    var inputOtro = document.getElementById("institucion_otro");

    if (inst === "Otro") {
        boxOtro.style.display = "block";
        inputOtro.required = true;
        inputOtro.focus();
    } else {
        boxOtro.style.display = "none";
        inputOtro.required = false;
        inputOtro.value = "";
    }
}

function cargarMunicipios() {
    var estado = document.getElementById("estado_donacion").value;
    var selectCiu = document.getElementById("ciudad_donacion");
    selectCiu.innerHTML = '<option value="">Seleccione Municipio</option>';

    if (estado && municipiosMX[estado]) {
        municipiosMX[estado].forEach(function(m) {
            var opt = document.createElement("option");
            opt.value = m;
            opt.textContent = m;
            selectCiu.appendChild(opt);
        });
    } else if (estado) {
        var listaEstandar = ["Centro / Cabecera", "Norte", "Sur", "Oriente", "Poniente", "Otro"];
        listaEstandar.forEach(function(m) {
            var opt = document.createElement("option");
            opt.value = m;
            opt.textContent = m;
            selectCiu.appendChild(opt);
        });
    }
    toggleCiudadOtro();
}

function toggleCiudadOtro() {
    var ciu = document.getElementById("ciudad_donacion").value;
    var boxOtro = document.getElementById("ciudad_otro_box");
    var inputOtro = document.getElementById("ciudad_otro");

    if (ciu === "Otro") {
        boxOtro.style.display = "block";
        inputOtro.required = true;
        inputOtro.focus();
    } else {
        boxOtro.style.display = "none";
        inputOtro.required = false;
        inputOtro.value = "";
    }
}

function togglePacienteBox() {
    var select = document.getElementById("tipoDonante");
    var box = document.getElementById("pacienteBox");
    if (select && box) {
        box.style.display = (select.value === "reposicion") ? "block" : "none";
    }
}

function toggleUltimaDonacionBox() {
    var select = document.getElementById("donado_antes");
    var box = document.getElementById("ultimaDonacionBox");
    if (select && box) {
        var esSi = (select.value === "Si");
        box.style.display = esSi ? "block" : "none";
        
        document.getElementById("fecha_ultima_donacion").required = esSi;
        document.getElementById("institucion_donacion").required = esSi;
        document.getElementById("pais_donacion").required = esSi;

        if (esSi) {
            togglePaisDonacion();
        }
    }
}

function verificarDonacionReciente() {
    var inpFecha = document.getElementById("fecha_ultima_donacion");
    var inpInst  = document.getElementById("institucion_donacion");
    var tipoPrevSelect = document.getElementById("tipo_donacion_previa");
    var tipoPrev = tipoPrevSelect ? tipoPrevSelect.value : "Sangre Total";

    if (!inpFecha || !inpFecha.value) return;

    if (!inpInst.value) {
        alert("Por favor selecciona primero la Institución u Hospital donde realizaste tu donación.");
        inpFecha.value = "";
        inpInst.focus();
        return;
    }

    var fDon = new Date(inpFecha.value + "T00:00:00");
    var hoy = new Date();
    
    var diasDiferimiento = (tipoPrev === "Sangre Total") ? 90 : 1;
    
    var fDesb = new Date(fDon);
    fDesb.setDate(fDesb.getDate() + diasDiferimiento);

    if (fDesb > hoy) {
        var diffTime = fDesb - hoy;
        var diffDias = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
        if (diffDias < 1) diffDias = 1;

        var fStr = fDesb.toLocaleDateString("es-MX", { day: '2-digit', month: '2-digit', year: 'numeric' });
        
        var lblInst = document.getElementById("lblInstDonac");
        if (lblInst) lblInst.textContent = inpInst.value;
        
        var lblTiempo = document.getElementById("lblTiempoReposo");
        if (lblTiempo) lblTiempo.textContent = (diasDiferimiento === 90) ? "3 meses (90 días)" : "1 día (Modo Prueba)";

        document.getElementById("cntDiasFaltantes").textContent = diffDias + " día(s)";
        document.getElementById("txtFechaProximaDonacion").textContent = fStr;
        
        document.getElementById("blockModalDonacion").style.display = "flex";
    }
}

function confirmarBloqueoDonacionReciente() {
    document.getElementById("formAgenda").submit();
}

var triajeState = { edad: null, tatuaje: null, infeccion: null, cirugia: null };

function setTriaje(key, val, btn) {
    triajeState[key] = val;
    var parent = btn.parentElement;
    var btns = parent.querySelectorAll("button");
    btns.forEach(b => b.classList.remove("active-yes", "active-no"));
    
    if (val) btn.classList.add("active-yes");
    else btn.classList.add("active-no");

    evaluarTriaje();
}

function evaluarTriaje() {
    var resBox = document.getElementById("triajeResult");
    var btnSub = document.getElementById("btnSubmit");

    if (!resBox || !btnSub) return;

    if (triajeState.edad === null || triajeState.tatuaje === null || triajeState.infeccion === null || triajeState.cirugia === null) {
        resBox.style.display = "none";
        return;
    }

    resBox.style.display = "block";
    var hoy = new Date();
    
    if (!triajeState.edad) {
        resBox.className = "triaje-result bad";
        resBox.innerHTML = "Diferimiento Sanitario: Debes tener entre 18 y 65 años para ser donante voluntario.";
        btnSub.disabled = true;
    } else if (triajeState.tatuaje) {
        hoy.setMonth(hoy.getMonth() + 12);
        var fStr = hoy.toLocaleDateString("es-MX", { day: '2-digit', month: '2-digit', year: 'numeric' });
        resBox.className = "triaje-result bad";
        resBox.innerHTML = "Diferimiento Temporal (12 Meses): Tras realizarte un tatuaje o piercing debes esperar 12 meses. Podrás agendar a partir del <b>" + fStr + "</b>.";
        btnSub.disabled = true;
    } else if (triajeState.infeccion) {
        hoy.setDate(hoy.getDate() + 14);
        var fStr = hoy.toLocaleDateString("es-MX", { day: '2-digit', month: '2-digit', year: 'numeric' });
        resBox.className = "triaje-result bad";
        resBox.innerHTML = "Diferimiento Temporal (14 Días): Debes estar 100% recuperado de cualquier cuadro infeccioso. Puedes agendar a partir del <b>" + fStr + "</b>.";
        btnSub.disabled = true;
    } else if (triajeState.cirugia) {
        hoy.setMonth(hoy.getMonth() + 6);
        var fStr = hoy.toLocaleDateString("es-MX", { day: '2-digit', month: '2-digit', year: 'numeric' });
        resBox.className = "triaje-result bad";
        resBox.innerHTML = "Diferimiento Temporal (6 Meses): Tras una cirugía mayor se requiere recuperación de 6 meses. Podrás agendar a partir del <b>" + fStr + "</b>.";
        btnSub.disabled = true;
    } else {
        resBox.className = "triaje-result ok";
        resBox.innerHTML = "¡Cuestionario Aprobado! Cumples con los criterios médicos preliminares.";
        btnSub.disabled = false;
    }
}

function solicitarConfirmacion() {
    var form = document.getElementById("formAgenda");

    if (triajeState.edad === null || triajeState.tatuaje === null || triajeState.infeccion === null || triajeState.cirugia === null) {
        alert("Por favor responde las 4 preguntas del Cuestionario Preventivo antes de agendar.");
        return;
    }

    const curpInp = document.getElementById("curpInput");
    if (curpInp && !curpInp.readOnly) {
        const regexCURP = /^[A-Z]{4}\d{6}[HM](AS|BC|BS|CC|CL|CM|CS|CH|DF|DG|GT|GR|HG|JC|MC|MN|MS|NT|NL|OC|PL|QT|QR|SP|SL|SR|TC|TS|TL|VZ|YN|ZS|NE)[B-DF-HJ-NP-TV-Z]{3}[A-Z0-9]\d$/i;
        if (!regexCURP.test(curpInp.value)) {
            alert("Por favor ingresa una CURP oficial de 18 caracteres válida (RENAPO) antes de continuar.");
            curpInp.focus();
            return;
        }
    }

    const telInp = document.getElementById("telefonoInput");
    if (telInp && telInp.value.replace(/\D/g, '').length !== 10) {
        alert("Por favor ingresa un número telefónico móvil de exactamente 10 dígitos numéricos.");
        telInp.focus();
        return;
    }

    if (form.checkValidity()) {
        openPrivacyModal();
    } else {
        form.reportValidity();
    }
}

function procesarEnvioFinal() {
    closePrivacyModal();
    document.getElementById("formAgenda").submit();
}

function openPrivacyModal() {
    document.getElementById("privacyModal").style.display = "flex";
}

function closePrivacyModal() {
    document.getElementById("privacyModal").style.display = "none";
}

evaluarSexoBiologico();
togglePacienteBox();
toggleUltimaDonacionBox();
</script>

<?php require "layout/footer_user.php"; ?>