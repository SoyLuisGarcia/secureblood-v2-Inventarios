<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

// VALIDACIÓN DE PERMISOS ESTRICTA EN SERVIDOR (NOM-253-SSA1-2012)
$rolUser = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));

if (!in_array($rolUser, ['admin', 'medico', 'doctor'], true)) {
    $_SESSION['flash'] = [
        'err', 
        'Acceso denegado: El expediente de valoración clínica y llenado de triaje es de uso exclusivo para el Personal Médico y Administradores (NOM-253-SSA1-2012).'
    ];
    header("Location: citas_admin.php");
    exit;
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$citaId = (int)($_GET['id'] ?? ($_GET['cita_id'] ?? ($_POST['cita_id'] ?? 0)));
if ($citaId <= 0) {
    header("Location: citas_admin.php");
    exit;
}

// AUTO-REPARACIÓN PREVENTIVA DE TABLAS Y CAMPOS
try {
    if (!$db->query("SHOW COLUMNS FROM citas LIKE 'diferido_hasta'")->fetch()) {
        $db->exec("ALTER TABLE citas ADD COLUMN diferido_hasta DATE NULL");
    }

    $db->exec("CREATE TABLE IF NOT EXISTS evaluaciones_citas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        cita_id INT NOT NULL,
        user_id INT NOT NULL,
        evaluador_nombre VARCHAR(150) NOT NULL,
        etapa_numero INT NOT NULL DEFAULT 1,
        dictamen ENUM('apto','diferido_temporal','rechazado_definitivo') NOT NULL,
        motivo_categoria VARCHAR(100) NULL,
        observaciones TEXT NULL,
        hemoglobina VARCHAR(20) NULL,
        presion_arterial VARCHAR(20) NULL,
        pulso_fc VARCHAR(20) NULL,
        temperatura VARCHAR(20) NULL,
        horas_sueno INT NULL,
        peso_kg DECIMAL(5,2) NULL,
        fecha_reevaluacion DATE NULL,
        hora_reevaluacion TIME NULL,
        creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(cita_id),
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS diferimientos_donante (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        tipo_diferimiento ENUM('temporal','definitivo') NOT NULL,
        motivo VARCHAR(255) NOT NULL,
        fecha_inicio DATE NOT NULL,
        fecha_desbloqueo DATE NULL,
        institucion_donacion VARCHAR(255) NULL,
        ciudad_donacion VARCHAR(100) NULL,
        estado_donacion VARCHAR(100) NULL,
        tipo_donacion_previa VARCHAR(50) NULL,
        reaccion_previa VARCHAR(100) NULL,
        creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS unidades_sangre (
        id INT AUTO_INCREMENT PRIMARY KEY,
        folio_bolsa VARCHAR(50) UNIQUE NOT NULL,
        cita_id INT NULL,
        user_id INT NOT NULL,
        tipo_sanguineo VARCHAR(10) NOT NULL,
        volumen_ml INT DEFAULT 450,
        estado ENUM('cuarentena','liberado','desechado') DEFAULT 'cuarentena',
        fecha_extraccion DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id),
        INDEX(estado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$medicoActual = $_SESSION['user']['nombre'] ?? 'Médico Evaluador';

// PROCESAR PETICIONES POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        $_SESSION['flash'] = ['err', 'La sesión de seguridad expiró. Reintenta.'];
    } else {
        $accion = $_POST['accion'] ?? '';

        // 1. REAGENDAMIENTO ADMINISTRATIVO DE FECHA Y HORA
        if ($accion === 'reagendar_administrativo') {
            $nuevaFecha = $_POST['fecha_cita'] ?? '';
            $nuevaHora  = $_POST['hora_cita'] ?? '';
            $nuevaSede  = trim($_POST['sede_cita'] ?? '');
            $nuevoEst   = $_POST['estado_cita'] ?? 'pendiente';

            if (!empty($nuevaFecha) && !empty($nuevaHora)) {
                $stUpA = $db->prepare("UPDATE citas SET fecha = ?, hora = ?, sede = ?, estado = ? WHERE id = ?");
                $stUpA->execute([$nuevaFecha, $nuevaHora, $nuevaSede, $nuevoEst, $citaId]);

                $stUpEv = $db->prepare("UPDATE evaluaciones_citas SET fecha_reevaluacion = ?, hora_reevaluacion = ? WHERE cita_id = ? ORDER BY etapa_numero DESC LIMIT 1");
                $stUpEv->execute([$nuevaFecha, $nuevaHora, $citaId]);

                $_SESSION['flash'] = ['ok', 'Fecha y hora actualizadas correctamente a: ' . date('d/m/Y', strtotime($nuevaFecha)) . ' a las ' . substr($nuevaHora,0,5) . ' hrs.'];
            } else {
                $_SESSION['flash'] = ['err', 'Debes seleccionar una fecha y hora válidas.'];
            }

            header("Location: editar_cita.php?id=" . $citaId);
            exit;
        }

        // 2. REVOCACIÓN MÉDICA AUDITABLE
        if ($accion === 'revocar_diferimiento') {
            $difId  = (int)($_POST['dif_id'] ?? 0);
            $justif = trim($_POST['motivo_revocacion'] ?? '');

            if ($difId > 0 && !empty($justif)) {
                $stDelDif = $db->prepare("DELETE FROM diferimientos_donante WHERE id = ?");
                $stDelDif->execute([$difId]);

                $_SESSION['flash'] = ['ok', 'El diferimiento del donante fue revocado/desbloqueado por el especialista ' . e($medicoActual) . '. Justificación: ' . e($justif)];
            } else {
                $_SESSION['flash'] = ['err', 'Debe proporcionar la justificación médica obligatoria para revocar el diferimiento.'];
            }

            header("Location: editar_cita.php?id=" . $citaId);
            exit;
        }

        // 3. REGISTRO DE ETAPA CLÍNICA
        if ($accion === 'registrar_etapa') {
            $dictamen        = $_POST['dictamen'] ?? 'diferido_temporal';
            $motivoCat       = trim($_POST['motivo_categoria'] ?? '');
            $observaciones   = trim($_POST['observaciones'] ?? '');
            $hemoglobina     = trim($_POST['hemoglobina'] ?? '');
            $presion         = trim($_POST['presion_arterial'] ?? '');
            $pulso           = trim($_POST['pulso_fc'] ?? '');
            $temperatura     = trim($_POST['temperatura'] ?? '');
            $horasSueno      = (int)($_POST['horas_sueno'] ?? 0);
            $peso            = (float)($_POST['peso_kg'] ?? 0);
            $nuevaFecha      = $_POST['fecha_reevaluacion'] ?? null;
            $nuevaHora       = $_POST['hora_reevaluacion'] ?? '09:00:00';
            $userId          = (int)$_POST['user_id'];

            if (strpos($motivoCat, 'ITS') !== false || strpos($motivoCat, 'Infección de Transmisión Sexual') !== false || strpos($motivoCat, 'Crónica') !== false) {
                $dictamen = 'rechazado_definitivo';
            }

            $stCount = $db->prepare("SELECT COUNT(*) FROM evaluaciones_citas WHERE cita_id = ?");
            $stCount->execute([$citaId]);
            $numEtapa = ((int)$stCount->fetchColumn()) + 1;

            try {
                $db->beginTransaction();

                $stIns = $db->prepare("INSERT INTO evaluaciones_citas 
                    (cita_id, user_id, evaluador_nombre, etapa_numero, dictamen, motivo_categoria, observaciones, hemoglobina, presion_arterial, pulso_fc, temperatura, horas_sueno, peso_kg, fecha_reevaluacion, hora_reevaluacion)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stIns->execute([
                    $citaId, $userId, $medicoActual, $numEtapa, $dictamen, 
                    $motivoCat, $observaciones, $hemoglobina, $presion, $pulso, $temperatura,
                    $horasSueno, $peso, (!empty($nuevaFecha) ? $nuevaFecha : null), (!empty($nuevaHora) ? $nuevaHora : null)
                ]);

                if ($dictamen === 'apto') {
                    $stUpCita = $db->prepare("UPDATE citas SET estado = 'confirmada', asistencia = 1, asistencia_en = NOW() WHERE id = ?");
                    $stUpCita->execute([$citaId]);

                    $stTS = $db->prepare("SELECT u.tipo_sanguineo FROM users u WHERE u.id = ?");
                    $stTS->execute([$userId]);
                    $tipoSangreUser = $stTS->fetchColumn() ?: 'Desconocido';

                    if (!empty($tipoSangreUser) && $tipoSangreUser !== 'Desconocido') {
                        $stGetTS = $db->prepare("SELECT id FROM tipos_sangre WHERE UPPER(tipo) = UPPER(?)");
                        $stGetTS->execute([$tipoSangreUser]);
                        $tsId = $stGetTS->fetchColumn();

                        if ($tsId) {
                            $stInv = $db->prepare("INSERT INTO inventario (tipo_sangre_id, cantidad_disponible) VALUES (?, 1) ON DUPLICATE KEY UPDATE cantidad_disponible = cantidad_disponible + 1");
                            $stInv->execute([$tsId]);
                        }
                    }

                    $folioBolsa = "BOLSA-" . date('Ymd') . "-" . str_pad($citaId, 5, "0", STR_PAD_LEFT);
                    $stBolsa = $db->prepare("INSERT INTO unidades_sangre (folio_bolsa, cita_id, user_id, tipo_sanguineo, volumen_ml, estado) VALUES (?, ?, ?, ?, 450, 'cuarentena') ON DUPLICATE KEY UPDATE estado = estado");
                    $stBolsa->execute([$folioBolsa, $citaId, $userId, $tipoSangreUser]);

                    $_SESSION['flash'] = ['ok', "Etapa $numEtapa registrada: Donante APTO PARA DONACIÓN. Bolsa ($folioBolsa) enviada a Cuarentena/Laboratorio e inventario actualizado."];

                } elseif ($dictamen === 'diferido_temporal') {
                    
                    if ($numEtapa >= 3) {
                        $stUpCita = $db->prepare("UPDATE citas SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = ? WHERE id = ?");
                        $stUpCita->execute(["Límite de 3 etapas de valoración alcanzado: " . $motivoCat, $citaId]);

                        $stDif = $db->prepare("INSERT INTO diferimientos_donante (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo) VALUES (?, 'temporal', ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 3 MONTH))");
                        $stDif->execute([$userId, "Excedió límite de 3 etapas. Motivo: " . $motivoCat]);

                        $_SESSION['flash'] = ['err', "Etapa 3 no aprobada: Se alcanzó el límite máximo de 3 valoraciones. Cita CERRADA y donante DIFERIDO POR 3 MESES."];
                    } else {
                        if (!empty($nuevaFecha)) {
                            $stUpCita = $db->prepare("UPDATE citas SET fecha = ?, hora = ?, estado = 'pendiente' WHERE id = ?");
                            $stUpCita->execute([$nuevaFecha, $nuevaHora, $citaId]);
                            
                            $stDif = $db->prepare("INSERT INTO diferimientos_donante (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo) VALUES (?, 'temporal', ?, CURDATE(), ?)");
                            $stDif->execute([$userId, $motivoCat, $nuevaFecha]);

                            $_SESSION['flash'] = ['ok', "Etapa $numEtapa registrada: Donante DIFERIDO TEMPORALMENTE. Reevaluación para Etapa " . ($numEtapa + 1) . " programada para el " . date('d/m/Y', strtotime($nuevaFecha)) . " a las " . substr($nuevaHora,0,5) . " hrs."];
                        } else {
                            $stUpCita = $db->prepare("UPDATE citas SET estado = 'pendiente' WHERE id = ?");
                            $stUpCita->execute([$citaId]);
                            $_SESSION['flash'] = ['ok', "Etapa $numEtapa registrada: Donante DIFERIDO. Queda pendiente para Etapa " . ($numEtapa + 1) . "."];
                        }
                    }

                } else {
                    $stUpCita = $db->prepare("UPDATE citas SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = ? WHERE id = ?");
                    $stUpCita->execute(["Rechazo Definitivo: " . $motivoCat, $citaId]);

                    $stDif = $db->prepare("INSERT INTO diferimientos_donante (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo) VALUES (?, 'definitivo', ?, CURDATE(), NULL)");
                    $stDif->execute([$userId, "Rechazo Definitivo: " . $motivoCat]);

                    $_SESSION['flash'] = ['err', "Etapa $numEtapa registrada: Donante RECHAZADO DEFINITIVAMENTE por criterio médico (ITS / Enfermedad Crónica). Expediente cerrado de por vida."];
                }

                $db->commit();
            } catch (Throwable $ex) {
                if ($db->inTransaction()) $db->rollBack();
                $_SESSION['flash'] = ['err', 'Error al guardar la evaluación médica: ' . $ex->getMessage()];
            }

            header("Location: editar_cita.php?id=" . $citaId);
            exit;
        }
    }
}

// Cargar datos de la cita
$stCita = $db->prepare("SELECT c.*, u.nombre, u.curp, u.telefono, u.tipo_sanguineo, u.correo
                        FROM citas c 
                        LEFT JOIN users u ON u.id = c.user_id 
                        WHERE c.id = ?");
$stCita->execute([$citaId]);
$cita = $stCita->fetch(PDO::FETCH_ASSOC);

if (!$cita) {
    header("Location: citas_admin.php");
    exit;
}

// CARGAR ANTECEDENTES EXTERNOS DEL DONANTE (NOM-253)
$stAnt = $db->prepare("SELECT * FROM diferimientos_donante WHERE user_id = ? ORDER BY id DESC LIMIT 1");
$stAnt->execute([$cita['user_id']]);
$antecedenteDonante = $stAnt->fetch(PDO::FETCH_ASSOC);

$tieneDiferimientoActivo = $antecedenteDonante && ($antecedenteDonante['tipo_diferimiento'] === 'definitivo' || (strtotime($antecedenteDonante['fecha_desbloqueo']) >= strtotime(date('Y-m-d'))));

// Cargar historial de evaluaciones
$stEtapas = $db->prepare("SELECT * FROM evaluaciones_citas WHERE cita_id = ? ORDER BY etapa_numero ASC");
$stEtapas->execute([$citaId]);
$historialEtapas = $stEtapas->fetchAll(PDO::FETCH_ASSOC);

$totalEtapas = count($historialEtapas);
$ultimaEtapa = $totalEtapas > 0 ? $historialEtapas[$totalEtapas - 1] : null;
$proximaEtapaNum = $totalEtapas + 1;

$esApto             = ($ultimaEtapa && $ultimaEtapa['dictamen'] === 'apto');
$esRechazadoDef     = ($ultimaEtapa && $ultimaEtapa['dictamen'] === 'rechazado_definitivo');
$excedioTresEtapas  = ($totalEtapas >= 3 && $ultimaEtapa && $ultimaEtapa['dictamen'] === 'diferido_temporal');

$folio = "SB-CIT-" . str_pad($cita['id'], 6, "0", STR_PAD_LEFT);

$pageTitle = "Expediente de Valoración Clínica";
$active    = "citas";
require "layout/header.php";
?>

<style>
.expediente-container { max-width: 1100px; margin: 20px auto 40px; padding: 0 16px; }
.patient-header { background: linear-gradient(135deg, #0f172a, #1e293b); color: #fff; border-radius: 20px; padding: 24px 28px; margin-bottom: 24px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
.patient-header h1 { font-size: 24px; margin: 0 0 6px; font-weight: 800; }
.patient-header p { margin: 0; color: #94a3b8; font-size: 14px; }
.patient-meta-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; background: #fff; border-radius: 18px; padding: 20px 24px; border: 1px solid #e2e8f0; margin-bottom: 24px; }
.meta-item small { display: block; font-size: 11px; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: .5px; }
.meta-item b { font-size: 15px; color: #0f172a; }

.reagendar-box { display: none; background: #ffffff; border: 2px solid #0284c7; border-radius: 18px; padding: 22px 26px; margin-bottom: 28px; box-shadow: 0 4px 15px rgba(2,132,199,0.08); animation: fadeIn 0.3s ease-in-out; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(-10px); } to { opacity: 1; transform: translateY(0); } }
.reagendar-box h3 { margin: 0 0 6px; font-size: 17px; color: #0284c7; font-weight: 800; display: flex; align-items: center; gap: 8px; }
.reagendar-box p { margin: 0 0 18px; font-size: 13px; color: #64748b; }

.btn-toggle-edit { background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; padding: 7px 14px; border-radius: 10px; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all .2s; }
.btn-toggle-edit:hover { background: #0284c7; color: #ffffff; }

.timeline-card { background: #fff; border-radius: 20px; border: 1px solid #e2e8f0; padding: 24px 28px; margin-bottom: 28px; }
.timeline-item { position: relative; padding-left: 36px; padding-bottom: 24px; border-left: 2px dashed #cbd5e1; }
.timeline-item:last-child { border-left: 2px solid transparent; padding-bottom: 0; }
.timeline-badge { position: absolute; left: -15px; top: 0; width: 28px; height: 28px; border-radius: 50%; background: #0284c7; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; }
.timeline-badge.apto { background: #10b981; }
.timeline-badge.diferido { background: #f59e0b; }
.timeline-badge.rechazado { background: #ef4444; }

.eval-box { background: #f8fafc; border-radius: 14px; padding: 16px 20px; border: 1px solid #e2e8f0; margin-top: 8px; }
.eval-metrics { display: flex; gap: 12px; flex-wrap: wrap; font-size: 12.5px; margin: 8px 0; color: #475569; }
.eval-metrics span { background: #fff; padding: 5px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-weight: 600; }

.form-eval-card { background: #fff; border-radius: 20px; border: 2px solid #0284c7; padding: 28px; box-shadow: 0 4px 20px rgba(2,132,199,0.06); }
.form-grid-3 { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px; }
.form-group label { display: block; font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px; }
.form-group input, .form-group select, .form-group textarea { width: 100%; padding: 11px 14px; border: 1.5px solid #cbd5e1; border-radius: 12px; font-size: 14px; outline: none; background: #fff; }
.form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2,132,199,0.1); }
.v-msg { font-size: 11.5px; font-weight: 700; margin-top: 4px; display: block; }
.v-msg.ok { color: #059669; }
.v-msg.bad { color: #dc2626; }

.btn-save-eval { background: #0284c7; color: #fff; border: none; padding: 12px 24px; border-radius: 12px; font-weight: 700; font-size: 15px; cursor: pointer; transition: all .2s; display: inline-flex; align-items: center; gap: 8px; }
.btn-save-eval:hover { background: #0369a1; }
.btn-reagendar { background: #0284c7; color: #fff; border: none; padding: 11px 22px; border-radius: 10px; font-weight: 700; font-size: 14px; cursor: pointer; transition: all .2s; }
.btn-reagendar:hover { background: #0369a1; }

.status-closed-banner { background: #f0fdf4; border: 2px solid #bbf7d0; border-radius: 18px; padding: 20px 24px; color: #166534; font-weight: 700; display: flex; align-items: center; gap: 12px; }

.modal-overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(4px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.modal-card { background: #fff; border-radius: 24px; max-width: 500px; width: 100%; padding: 24px; text-align: left; position: relative; }
.modal-close-btn { position: absolute; top: 16px; right: 16px; background: #f1f5f9; border: none; width: 36px; height: 36px; border-radius: 50%; cursor: pointer; font-weight: 800; }
</style>

<div class="expediente-container">

    <div style="margin-bottom:16px">
        <a href="citas_admin.php" style="color:#64748b;text-decoration:none;font-weight:700;font-size:14px;display:inline-flex;align-items:center;gap:6px">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
            Volver a Gestión de Citas
        </a>
    </div>

    <!-- DATOS DE ENCABEZADO -->
    <div class="patient-header">
        <div>
            <h1>Expediente Clínico de Valoración</h1>
            <p>Donante: <b><?= e($cita['nombre'] ?: 'Usuario #' . $cita['user_id']) ?></b> | Folio: <span style="color:#38bdf8;font-family:monospace"><?= $folio ?></span></p>
        </div>
        <div>
            <span class="badge <?= ['pendiente'=>'b-warn','confirmada'=>'b-ok','cancelada'=>'b-bad'][strtolower($cita['estado'])] ?? 'b-info' ?>" style="font-size:14px;padding:8px 16px">
                Estatus Cita: <?= e(ucfirst($cita['estado'])) ?>
            </span>
        </div>
    </div>

    <!-- FICHA DEL DONANTE -->
    <div class="patient-meta-grid">
        <div class="meta-item"><small>CURP</small><b><?= e($cita['curp'] ?: 'No registrada') ?></b></div>
        <div class="meta-item"><small>Grupo Sanguíneo</small><b style="color:#c1121f"><?= e($cita['tipo_sanguineo'] ?: 'No asignado') ?></b></div>
        <div class="meta-item"><small>Teléfono Contacto</small><b><?= e($cita['telefono'] ?: 'Sin teléfono') ?></b></div>
        <div class="meta-item"><small>Modalidad</small><b><?= e(ucfirst($cita['tipo_donante'] ?? 'Altruista')) ?></b></div>
        <div class="meta-item"><small>Fecha / Hora Cita</small><b><?= date('d/m/Y', strtotime($cita['fecha'])) ?> - <?= substr($cita['hora'], 0, 5) ?> hrs</b></div>
    </div>

    <!-- BLOQUE INTEGRADO: ANTECEDENTES DE DONACIÓN PREVIA Y BOTÓN DE REVOCACIÓN -->
    <?php if ($tieneDiferimientoActivo): ?>
        <div style="background:#fff7ed; border:2px solid #fdba74; border-radius:18px; padding:20px 24px; margin-bottom:24px; box-shadow: 0 4px 15px rgba(234,88,12,0.06);">
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#ea580c" stroke-width="2.5"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                    <h3 style="margin:0; color:#9a3412; font-size:17px; font-weight:800;">
                        Diferimiento Médico Activo en el Expediente
                    </h3>
                </div>
                <button type="button" style="background:#dc2626; color:#fff; border:none; padding:8px 16px; border-radius:10px; font-weight:800; font-size:13px; cursor:pointer;" onclick="abrirModalRevocacion()">
                    🔓 Revocar / Desbloquear Diferimiento
                </button>
            </div>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:14px; font-size:14px; color:#7c2d12;">
                <div><b>Causal:</b> <?= e($antecedenteDonante['motivo']) ?></div>
                <div><b>Tipo:</b> <?= e(ucfirst($antecedenteDonante['tipo_diferimiento'])) ?></div>
                <div><b>Fecha Desbloqueo:</b> <?= $antecedenteDonante['fecha_desbloqueo'] ? date('d/m/Y', strtotime($antecedenteDonante['fecha_desbloqueo'])) : 'Permanente' ?></div>
                <?php if (!empty($antecedenteDonante['institucion_donacion'])): ?>
                    <div><b>Institución Previa:</b> <?= e($antecedenteDonante['institucion_donacion']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['flash'])): ?>
        <div class="alert <?= $_SESSION['flash'][0] ?>" style="margin-bottom:24px"><?= e($_SESSION['flash'][1]) ?></div>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>

    <!-- SECCIÓN ADMINISTRATIVA (PANEL OCULTO) -->
    <div class="reagendar-box" id="panelReagendar">
        <h3>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            Reagendamiento y Ajuste de Cita (Cambiar Fecha u Hora)
        </h3>
        <p>Ajusta la fecha y hora de la cita si el paciente lo requiere.</p>

        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="reagendar_administrativo">
            <input type="hidden" name="cita_id" value="<?= $citaId ?>">

            <div class="form-grid-3">
                <div class="form-group">
                    <label>Fecha de Cita</label>
                    <input type="date" name="fecha_cita" value="<?= e($cita['fecha']) ?>" required>
                </div>
                <div class="form-group">
                    <label>Hora de Cita</label>
                    <input type="time" name="hora_cita" value="<?= e(substr($cita['hora'], 0, 5)) ?>" required>
                </div>
                <div class="form-group">
                    <label>Sede Hospitalaria</label>
                    <select name="sede_cita">
                        <option value="Hospital General" <?= (($cita['sede'] ?? '') === 'Hospital General') ? 'selected' : '' ?>>Hospital General</option>
                        <option value="Cruz Roja" <?= (($cita['sede'] ?? '') === 'Cruz Roja') ? 'selected' : '' ?>>Cruz Roja</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Estatus de Cita</label>
                    <select name="estado_cita">
                        <option value="pendiente" <?= ($cita['estado'] === 'pendiente') ? 'selected' : '' ?>>Pendiente</option>
                        <option value="confirmada" <?= ($cita['estado'] === 'confirmada') ? 'selected' : '' ?>>Confirmada</option>
                        <option value="cancelada" <?= ($cita['estado'] === 'cancelada') ? 'selected' : '' ?>>Cancelada</option>
                    </select>
                </div>
            </div>

            <button type="submit" class="btn-reagendar">Guardar Nueva Fecha y Hora</button>
            <button type="button" class="btn-toggle-edit" onclick="toggleReagendarPanel()" style="margin-left: 10px; background: #f1f5f9; color: #475569; border-color: #cbd5e1;">Cancelar</button>
        </form>
    </div>

    <!-- HISTORIAL DE ETAPAS CLÍNICAS -->
    <div class="timeline-card">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 20px;">
            <h2 style="font-size:18px;color:#0f172a;margin:0">Historial de Etapas Clínicas Registradas (<?= $totalEtapas ?>)</h2>
            <button type="button" class="btn-toggle-edit" onclick="toggleReagendarPanel()">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                Editar Fecha / Hora
            </button>
        </div>

        <?php if (!$historialEtapas): ?>
            <p style="color:#64748b;font-size:14px;margin:0">No se han registrado evaluaciones previas para esta cita. Captura la <b>Etapa 1</b> a continuación.</p>
        <?php else: ?>
            <?php foreach ($historialEtapas as $et): 
                $dClass = $et['dictamen'] === 'apto' ? 'apto' : ($et['dictamen'] === 'diferido_temporal' ? 'diferido' : 'rechazado');
                $dLabel = $et['dictamen'] === 'apto' ? 'APTO PARA DONACIÓN' : ($et['dictamen'] === 'diferido_temporal' ? 'DIFERIDO TEMPORALMENTE' : 'RECHAZO DEFINITIVO');
            ?>
                <div class="timeline-item">
                    <div class="timeline-badge <?= $dClass ?>"><?= $et['etapa_numero'] ?></div>
                    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
                        <b style="font-size:15px;color:#0f172a">Etapa <?= $et['etapa_numero'] ?>: <?= $dLabel ?></b>
                        <small style="color:#64748b"><?= date('d/m/Y H:i', strtotime($et['creado_en'])) ?> | Evalúa: <b><?= e($et['evaluador_nombre']) ?></b></small>
                    </div>

                    <div class="eval-box">
                        <div class="eval-metrics">
                            <?php if ($et['hemoglobina']): ?><span>Hemoglobina: <b><?= e($et['hemoglobina']) ?> g/dL</b></span><?php endif; ?>
                            <?php if ($et['presion_arterial']): ?><span>Presión: <b><?= e($et['presion_arterial']) ?> mmHg</b></span><?php endif; ?>
                            <?php if ($et['pulso_fc']): ?><span>Pulso: <b><?= e($et['pulso_fc']) ?> bpm</b></span><?php endif; ?>
                            <?php if ($et['temperatura']): ?><span>Temp: <b><?= e($et['temperatura']) ?> °C</b></span><?php endif; ?>
                            <?php if ($et['horas_sueno']): ?><span>Sueño: <b><?= $et['horas_sueno'] ?> hrs</b></span><?php endif; ?>
                            <?php if ($et['peso_kg']): ?><span>Peso: <b><?= $et['peso_kg'] ?> kg</b></span><?php endif; ?>
                        </div>

                        <?php if ($et['motivo_categoria']): ?>
                            <div style="font-size:13px;color:#b45309;font-weight:700;margin-top:6px">
                                Causal: <?= e($et['motivo_categoria']) ?>
                                <?php if ($et['fecha_reevaluacion']): ?>
                                    | Reevaluación Programada: <?= date('d/m/Y', strtotime($et['fecha_reevaluacion'])) ?> <?= $et['hora_reevaluacion'] ? substr($et['hora_reevaluacion'],0,5) . ' hrs' : '' ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($et['observaciones']): ?>
                            <p style="font-size:13.5px;color:#334155;margin:8px 0 0;line-height:1.4"><b>Observaciones Médicas:</b> <?= e($et['observaciones']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- FORMULARIO DE CAPTURA O BANNERS DE CIERRE -->
    <?php if ($esApto): ?>
        <div class="status-closed-banner">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            <div>PROCESO CONCLUIDO CON ÉXITO: Donante evaluado como APTO en la Etapa <?= $ultimaEtapa['etapa_numero'] ?>. La donación fue procesada e ingresada en Cuarentena a Laboratorio.</div>
        </div>
    <?php elseif ($esRechazadoDef): ?>
        <div class="status-closed-banner" style="background:#fef2f2;border-color:#fecaca;color:#991b1b">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
            <div>EXPEDIENTE CERRADO POR RECHAZO DEFINITIVO: El donante no es apto para donación por criterio médico permanente (ITS / Enfermedad Crónica).</div>
        </div>
    <?php elseif ($excedioTresEtapas): ?>
        <div class="status-closed-banner" style="background:#fff7ed;border-color:#fed7aa;color:#9a3412">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div>LÍMITE DE VALORACIONES ALCANZADO (3 ETAPAS): Cita cerrada de forma definitiva. El donante quedó diferido automáticamente por 3 meses.</div>
        </div>
    <?php else: ?>
        <div class="form-eval-card">
            <h2 style="font-size:20px;color:#0284c7;margin:0 0 4px">Registrar Valoración Médica (Etapa <?= $proximaEtapaNum ?>)</h2>
            <p style="font-size:13.5px;color:#64748b;margin:0 0 20px">Médico Evaluador Activo: <b><?= e($medicoActual) ?></b></p>

            <form method="POST" id="formEtapa">
                <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="accion" value="registrar_etapa">
                <input type="hidden" name="user_id" value="<?= $cita['user_id'] ?>">

                <!-- Signos Vitales y Métricas Biológicas -->
                <div class="form-grid-3">
                    <div class="form-group">
                        <label>Hemoglobina (12.5 - 18.0 g/dL) *</label>
                        <input type="number" step="0.1" name="hemoglobina" id="in_hb" placeholder="Ej. 13.8" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_hb"></span>
                    </div>
                    <div class="form-group">
                        <label>Presión Arterial (90/60 - 140/90) *</label>
                        <input type="text" name="presion_arterial" id="in_pa" placeholder="Ej. 120/80" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_pa"></span>
                    </div>
                    <div class="form-group">
                        <label>Frecuencia Cardíaca (50 - 100 bpm) *</label>
                        <input type="number" name="pulso_fc" id="in_fc" placeholder="Ej. 72" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_fc"></span>
                    </div>
                    <div class="form-group">
                        <label>Temperatura (35.5 - 37.5 °C) *</label>
                        <input type="number" step="0.1" name="temperatura" id="in_temp" placeholder="Ej. 36.5" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_temp"></span>
                    </div>
                    <div class="form-group">
                        <label>Horas de Sueño (Mínimo 6 hrs) *</label>
                        <input type="number" name="horas_sueno" id="in_sueno" placeholder="Ej. 7" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_sueno"></span>
                    </div>
                    <div class="form-group">
                        <label>Peso Corporal (Mínimo 50 kg) *</label>
                        <input type="number" step="0.1" name="peso_kg" id="in_peso" placeholder="Ej. 68.5" value="<?= e($cita['peso'] ?? '') ?>" oninput="validarSignos()" required>
                        <span class="v-msg" id="msg_peso"></span>
                    </div>
                </div>

                <!-- Dictamen y Causal -->
                <div class="form-grid-3">
                    <div class="form-group">
                        <label>Dictamen Médico de la Etapa *</label>
                        <select name="dictamen" id="dictamenSelect" onchange="toggleReevaluacion()" required>
                            <option value="apto">APTO (Aprobado para Extracción)</option>
                            <option value="diferido_temporal" selected>Diferido Temporalmente (Rechazo Temporal)</option>
                            <option value="rechazado_definitivo">Rechazo Definitivo (Cierre Permanente)</option>
                        </select>
                    </div>

                    <div class="form-group" id="groupMotivo">
                        <label>Causal / Criterio de Diferimiento</label>
                        <select name="motivo_categoria" id="motivoSelect" onchange="toggleReevaluacion()">
                            <option value="Hemoglobina fuera de rango">Hemoglobina fuera de rango (&lt;12.5 o &gt;18 g/dL)</option>
                            <option value="Sueño insuficiente (&lt;6 horas)">Sueño insuficiente (&lt;6 horas de descanso)</option>
                            <option value="Presión arterial alterada">Presión arterial alterada</option>
                            <option value="Peso inferior al mínimo (50 kg)">Peso inferior al mínimo (&lt;50 kg)</option>
                            <option value="Ayuno inadecuado">Ayuno prolongado o inadecuado</option>
                            <option value="Medicamento reciente">Uso de medicamento reciente</option>
                            <option value="Tatuaje / Perforación reciente">Tatuaje o piercing &lt;12 meses</option>
                            <option value="Proceso infeccioso reciente">Cuadro febril o infeccioso reciente</option>
                            <option value="Infección de Transmisión Sexual (ITS / VIH / Hepatitis)">Infección de Transmisión Sexual (ITS / VIH / Hepatitis) [Rechazo Definitivo]</option>
                            <option value="Otro motivo clínico">Otro motivo clínico expresado en notas</option>
                        </select>
                    </div>
                </div>

                <!-- Reagendamiento para Siguiente Etapa -->
                <div class="form-grid-3" id="groupReagendar">
                    <div class="form-group">
                        <label>Fecha Reevaluación (Siguiente Etapa)</label>
                        <input type="date" name="fecha_reevaluacion" id="in_fecha_reev" min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Hora de Nueva Cita</label>
                        <input type="time" name="hora_reevaluacion" value="09:00">
                    </div>
                </div>

                <?php if ($proximaEtapaNum === 3): ?>
                    <div style="background:#fff7ed;border:1px solid #fed7aa;color:#c2410c;padding:10px 14px;border-radius:10px;font-size:12.5px;font-weight:700;margin-bottom:16px">
                        ⚠️ ATENCIÓN: Esta es la Etapa 3 (última oportunidad). Si el donante es diferido nuevamente, la cita se cerrará y quedará bloqueado por 3 meses.
                    </div>
                <?php endif; ?>

                <div class="form-group" style="margin-bottom:20px">
                    <label>Observaciones Médicas e Indicaciones para el Paciente *</label>
                    <textarea name="observaciones" id="in_obs" rows="3" placeholder="Ingresa las indicaciones médicas o motivos específicos de la evaluación..." required></textarea>
                </div>

                <button type="submit" class="btn-save-eval">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    Guardar Etapa <?= $proximaEtapaNum ?> en Expediente
                </button>
            </form>
        </div>
    <?php endif; ?>

</div>

<!-- MODAL AUDITABLE DE REVOCACIÓN DENTRO DEL EXPEDIENTE -->
<?php if ($tieneDiferimientoActivo): ?>
<div class="modal-overlay" id="modalRevocacionExp">
    <div class="modal-card">
        <button type="button" class="modal-close-btn" onclick="cerrarModalRevocacion()">✕</button>
        <h3 style="margin:0 0 6px; font-size:18px; color:#0f172a; font-weight:800;">Revocar Diferimiento del Donante</h3>
        <p style="font-size:13px; color:#64748b; margin-bottom:16px;">
            Atención: Levantar un diferimiento de forma anticipada requiere justificación médica bajo norma oficial.
        </p>

        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="revocar_diferimiento">
            <input type="hidden" name="dif_id" value="<?= $antecedenteDonante['id'] ?>">

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px; margin-bottom:16px;">
                <div style="font-size:13px; color:#334155;"><b>Restricción actual:</b> <?= e($antecedenteDonante['motivo']) ?></div>
            </div>

            <div style="margin-bottom:18px;">
                <label style="display:block; font-size:13px; font-weight:800; color:#0f172a; margin-bottom:6px;">
                    Justificación Médica Obligatoria *
                </label>
                <textarea name="motivo_revocacion" rows="3" style="width:100%; border:2px solid #cbd5e1; border-radius:12px; padding:10px; font-size:13.5px; outline:none;" placeholder="Ingrese el dictamen médico que justifica revocar la sanción..." required></textarea>
            </div>

            <div style="display:flex; gap:10px;">
                <button type="submit" style="flex:1; background:#dc2626; color:#fff; border:none; padding:12px; border-radius:12px; font-weight:800; font-size:14px; cursor:pointer;">
                    Confirmar y Revocar
                </button>
                <button type="button" style="background:#f1f5f9; color:#475569; border:none; padding:12px 18px; border-radius:12px; font-weight:700; font-size:14px; cursor:pointer;" onclick="cerrarModalRevocacion()">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function abrirModalRevocacion() {
    var m = document.getElementById("modalRevocacionExp");
    if (m) m.style.display = "flex";
}

function cerrarModalRevocacion() {
    var m = document.getElementById("modalRevocacionExp");
    if (m) m.style.display = "none";
}

function toggleReagendarPanel() {
    var p = document.getElementById("panelReagendar");
    p.style.display = (p.style.display === "block") ? "none" : "block";
    if (p.style.display === "block") p.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function validarSignos() {
    var hb = parseFloat(document.getElementById('in_hb').value);
    var pa = document.getElementById('in_pa').value.trim();
    var fc = parseFloat(document.getElementById('in_fc').value);
    var temp = parseFloat(document.getElementById('in_temp').value);
    var sueno = parseFloat(document.getElementById('in_sueno').value);
    var peso = parseFloat(document.getElementById('in_peso').value);

    var invalidoCount = 0;
    var motivoAuto = "";

    var mHb = document.getElementById('msg_hb');
    if (!isNaN(hb)) {
        if (hb < 12.5 || hb > 18.0) {
            mHb.className = "v-msg bad"; mHb.textContent = "Fuera de rango (12.5 - 18.0 g/dL)"; invalidoCount++;
            if (!motivoAuto) motivoAuto = "Hemoglobina fuera de rango";
        } else { mHb.className = "v-msg ok"; mHb.textContent = "En rango normal"; }
    } else { mHb.textContent = ""; }

    var mPa = document.getElementById('msg_pa');
    if (pa.includes('/')) {
        var parts = pa.split('/');
        var sys = parseFloat(parts[0]);
        var dia = parseFloat(parts[1]);
        if (!isNaN(sys) && !isNaN(dia)) {
            if (sys < 90 || sys > 140 || dia < 60 || dia > 90) {
                mPa.className = "v-msg bad"; mPa.textContent = "Presión fuera de rango (90/60 - 140/90)"; invalidoCount++;
                if (!motivoAuto) motivoAuto = "Presión arterial alterada";
            } else { mPa.className = "v-msg ok"; mPa.textContent = "En rango normal"; }
        }
    } else if (pa.length > 0) {
        mPa.className = "v-msg bad"; mPa.textContent = "Formato inválido (usar SYS/DIA)";
    } else { mPa.textContent = ""; }

    var mFc = document.getElementById('msg_fc');
    if (!isNaN(fc)) {
        if (fc < 50 || fc > 100) {
            mFc.className = "v-msg bad"; mFc.textContent = "Fuera de rango (50 - 100 bpm)"; invalidoCount++;
        } else { mFc.className = "v-msg ok"; mFc.textContent = "En rango normal"; }
    } else { mFc.textContent = ""; }

    var mTemp = document.getElementById('msg_temp');
    if (!isNaN(temp)) {
        if (temp < 35.5 || temp > 37.5) {
            mTemp.className = "v-msg bad"; mTemp.textContent = "Fuera de rango (35.5 - 37.5 °C)"; invalidoCount++;
            if (!motivoAuto) motivoAuto = "Proceso infeccioso reciente";
        } else { mTemp.className = "v-msg ok"; mTemp.textContent = "En rango normal"; }
    } else { mTemp.textContent = ""; }

    var mSueno = document.getElementById('msg_sueno');
    if (!isNaN(sueno)) {
        if (sueno < 6) {
            mSueno.className = "v-msg bad"; mSueno.textContent = "Sueño insuficiente (< 6 hrs)"; invalidoCount++;
            if (!motivoAuto) motivoAuto = "Sueño insuficiente (<6 horas)";
        } else { mSueno.className = "v-msg ok"; mSueno.textContent = "En rango normal"; }
    } else { mSueno.textContent = ""; }

    var mPeso = document.getElementById('msg_peso');
    if (!isNaN(peso)) {
        if (peso < 50) {
            mPeso.className = "v-msg bad"; mPeso.textContent = "Peso insuficiente (< 50 kg)"; invalidoCount++;
            if (!motivoAuto) motivoAuto = "Peso inferior al mínimo (50 kg)";
        } else { mPeso.className = "v-msg ok"; mPeso.textContent = "En rango normal"; }
    } else { mPeso.textContent = ""; }

    var selDictamen = document.getElementById('dictamenSelect');
    if (invalidoCount > 0) {
        selDictamen.value = "diferido_temporal";
        if (motivoAuto) document.getElementById('motivoSelect').value = motivoAuto;
    } else if (!isNaN(hb) && !isNaN(fc) && !isNaN(temp) && !isNaN(sueno) && !isNaN(peso) && pa.includes('/')) {
        selDictamen.value = "apto";
    }

    toggleReevaluacion();
}

function toggleReevaluacion() {
    var dictamen = document.getElementById("dictamenSelect").value;
    var motivo   = document.getElementById("motivoSelect").value;
    var groupReagendar = document.getElementById("groupReagendar");
    var groupMotivo    = document.getElementById("groupMotivo");

    if (motivo.includes("ITS") || motivo.includes("Infección de Transmisión Sexual")) {
        document.getElementById("dictamenSelect").value = "rechazado_definitivo";
        dictamen = "rechazado_definitivo";
    }

    if (dictamen === "diferido_temporal") {
        groupReagendar.style.display = "grid";
        groupMotivo.style.display    = "block";
    } else if (dictamen === "apto") {
        groupReagendar.style.display = "none";
        groupMotivo.style.display    = "none";
    } else {
        groupReagendar.style.display = "none";
        groupMotivo.style.display    = "block";
    }
}

toggleReevaluacion();
</script>

<?php require "layout/footer.php"; ?>