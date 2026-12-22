<?php
// 1. DEFINICIÓN GLOBAL E INMEDIATA DE LA FUNCIÓN DE ESCAPADO
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../config/citas_estados.php";

citas_actualizar_estados($conexion);

$rolUser = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));

if (!in_array($rolUser, ['admin', 'recepcion', 'medico', 'doctor'], true)) {
    header("Location: dashboard.php");
    exit;
}

// DEFINICIÓN DE PERMISOS NORMATIVOS NOM-253
$esAdminExclusivo = ($rolUser === 'admin');
$esMedicoOAdmin   = in_array($rolUser, ['admin', 'medico', 'doctor'], true);
$esRecepcion      = ($rolUser === 'recepcion');

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// AUTO-REPARACIÓN PREVENTIVA DE TABLAS Y CAMPOS CLÍNICOS
try {
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'recibir_whatsapp'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN recibir_whatsapp TINYINT(1) DEFAULT 0");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'sexo'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN sexo VARCHAR(20) NULL");
    }
    if (!$db->query("SHOW COLUMNS FROM users LIKE 'edad'")->fetch()) {
        $db->exec("ALTER TABLE users ADD COLUMN edad INT NULL");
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

    // TABLA DE AUDITORÍA INMUTABLE PARA REVOCACIONES
    $db->exec("CREATE TABLE IF NOT EXISTS diferimientos_revocados (
        id INT AUTO_INCREMENT PRIMARY KEY,
        diferimiento_id_original INT NULL,
        user_id INT NOT NULL,
        tipo_diferimiento VARCHAR(50) NOT NULL,
        motivo_original VARCHAR(255) NOT NULL,
        fecha_inicio DATE NULL,
        fecha_desbloqueo DATE NULL,
        pais_donacion VARCHAR(100) NULL,
        institucion_donacion VARCHAR(255) NULL,
        estado_donacion VARCHAR(100) NULL,
        ciudad_donacion VARCHAR(100) NULL,
        revocado_por VARCHAR(150) NOT NULL,
        motivo_revocacion TEXT NOT NULL,
        fecha_revocacion DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

} catch (Throwable $ex) {}

citas_actualizar_estados($db);

if (empty($_SESSION['csrf'])) { 
    $_SESSION['csrf'] = bin2hex(random_bytes(16)); 
}

/* ---------- ACCIONES POST DE VENTANILLA ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $cid    = (int)($_POST['cita_id'] ?? 0);

    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        $_SESSION['flash'] = ['err', 'La sesión de seguridad expiró. Reintenta.'];
    } elseif ($accion === 'completar' && $cid > 0) {
        $stC = $db->prepare("SELECT c.*, u.tipo_sanguineo FROM citas c JOIN users u ON c.user_id = u.id WHERE c.id = ?");
        $stC->execute([$cid]);
        $citaData = $stC->fetch(PDO::FETCH_ASSOC);

        if ($citaData) {
            $stUp = $db->prepare("UPDATE citas SET estado = 'confirmada', asistencia = 1, asistencia_en = NOW() WHERE id = ?");
            $stUp->execute([$cid]);

            if (!empty($citaData['tipo_sanguineo'])) {
                $stTS = $db->prepare("SELECT id FROM tipos_sangre WHERE UPPER(tipo) = UPPER(?)");
                $stTS->execute([$citaData['tipo_sanguineo']]);
                $tsId = $stTS->fetchColumn();

                if ($tsId) {
                    $stInv = $db->prepare("INSERT INTO inventario (tipo_sangre_id, cantidad_disponible) VALUES (?, 1) ON DUPLICATE KEY UPDATE cantidad_disponible = cantidad_disponible + 1");
                    $stInv->execute([$tsId]);
                }
            }

            $_SESSION['flash'] = ['ok', 'Asistencia del donante registrada correctamente. La entrada fue confirmada en ventanilla.'];
        }
    } elseif ($accion === 'revertir_confirmacion' && $cid > 0) {
        $stRev = $db->prepare("UPDATE citas SET estado = 'pendiente', asistencia = 0, asistencia_en = NULL WHERE id = ?");
        $stRev->execute([$cid]);
        $_SESSION['flash'] = ['ok', 'Se ha removido la confirmación. La cita regresó a estado Pendiente.'];
    } elseif ($accion === 'cancelar' && $cid > 0) {
        $stCancel = $db->prepare("UPDATE citas SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = 'Cancelada en ventanilla' WHERE id = ?");
        $stCancel->execute([$cid]);
        $_SESSION['flash'] = ['ok', 'La cita fue cancelada exitosamente.'];
    } elseif ($accion === 'eliminar_cita' && $cid > 0 && $esAdminExclusivo) {
        try {
            $db->beginTransaction();
            $db->prepare("DELETE FROM evaluaciones_citas WHERE cita_id = ?")->execute([$cid]);
            $db->prepare("DELETE FROM citas WHERE id = ?")->execute([$cid]);
            $db->commit();
            $_SESSION['flash'] = ['ok', 'La cita y su historial fueron eliminados permanentemente por el Administrador.'];
        } catch (Throwable $ex) {
            if ($db->inTransaction()) $db->rollBack();
            $_SESSION['flash'] = ['err', 'Error al eliminar la cita: ' . $ex->getMessage()];
        }
    } elseif ($accion === 'revocar_diferimiento') {
        $difId  = (int)($_POST['dif_id'] ?? 0);
        $justif = trim($_POST['motivo_revocacion'] ?? '');
        $medico = $_SESSION['user']['nombre'] ?? 'Médico/Admin';

        if ($difId > 0 && !empty($justif)) {
            $stDif = $db->prepare("SELECT * FROM diferimientos_donante WHERE id = ?");
            $stDif->execute([$difId]);
            $diferimientoData = $stDif->fetch(PDO::FETCH_ASSOC);

            if ($diferimientoData) {
                $stRev = $db->prepare("INSERT INTO diferimientos_revocados 
                    (diferimiento_id_original, user_id, tipo_diferimiento, motivo_original, fecha_inicio, fecha_desbloqueo, pais_donacion, institucion_donacion, estado_donacion, ciudad_donacion, revocado_por, motivo_revocacion) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                $stRev->execute([
                    $diferimientoData['id'],
                    $diferimientoData['user_id'],
                    $diferimientoData['tipo_diferimiento'],
                    $diferimientoData['motivo'],
                    $diferimientoData['fecha_inicio'],
                    $diferimientoData['fecha_desbloqueo'],
                    $diferimientoData['pais_donacion'] ?? 'México',
                    $diferimientoData['institucion_donacion'] ?? 'No especificada',
                    $diferimientoData['estado_donacion'] ?? 'N/A',
                    $diferimientoData['ciudad_donacion'] ?? 'N/A',
                    $medico,
                    $justif
                ]);

                $stDelDif = $db->prepare("DELETE FROM diferimientos_donante WHERE id = ?");
                $stDelDif->execute([$difId]);

                $_SESSION['flash'] = ['ok', 'El diferimiento fue revocado y almacenado en la Bitácora de Auditoría por ' . $medico . '. Justificación: ' . $justif];
            } else {
                $_SESSION['flash'] = ['err', 'No se encontró el diferimiento solicitado.'];
            }
        } else {
            $_SESSION['flash'] = ['err', 'Debe proporcionar la justificación médica obligatoria para revocar el diferimiento.'];
        }
    }
    header("Location: citas_admin.php");
    exit;
}

/* ---------- CONSULTA GENERAL CON ORDENAMIENTO CRONOLÓGICO STRICT ---------- */
$citas = $db->query(
    "SELECT c.*, u.nombre, u.curp, u.tipo_sanguineo, u.telefono, u.sexo, u.edad,
            DATEDIFF(c.fecha, CURDATE()) AS dias_diferencia,
            e.etapa_numero, e.dictamen AS ultimo_dictamen, e.motivo_categoria, e.fecha_reevaluacion,
            d.id AS dif_id, d.tipo_diferimiento, d.motivo AS dif_motivo, d.fecha_desbloqueo, d.pais_donacion, d.institucion_donacion, d.ciudad_donacion, d.estado_donacion, d.tipo_donacion_previa, d.reaccion_previa
     FROM citas c 
     LEFT JOIN users u ON u.id = c.user_id
     LEFT JOIN (
        SELECT ev1.*
        FROM evaluaciones_citas ev1
        INNER JOIN (
            SELECT cita_id, MAX(etapa_numero) AS max_etapa
            FROM evaluaciones_citas
            GROUP BY cita_id
        ) ev2 ON ev1.cita_id = ev2.cita_id AND ev1.etapa_numero = ev2.max_etapa
     ) e ON e.cita_id = c.id
     LEFT JOIN (
        SELECT d1.*
        FROM diferimientos_donante d1
        INNER JOIN (
            SELECT user_id, MAX(id) AS max_id
            FROM diferimientos_donante
            GROUP BY user_id
        ) d2 ON d1.id = d2.max_id
     ) d ON d.user_id = c.user_id
     ORDER BY STR_TO_DATE(c.fecha, '%Y-%m-%d') ASC, c.hora ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// AUDITORÍA EXCLUSIVA PARA EL ROL ADMINISTRADOR
$auditoriaRevocados = [];
if ($esAdminExclusivo) {
    $auditoriaRevocados = $db->query(
        "SELECT dr.*, u.nombre AS donante_nombre, u.curp AS donante_curp
         FROM diferimientos_revocados dr
         LEFT JOIN users u ON u.id = dr.user_id
         ORDER BY dr.fecha_revocacion DESC"
    )->fetchAll(PDO::FETCH_ASSOC);
}

$cntHoy = 0; $cntManana = 0; $cntPendientes = 0;
foreach ($citas as $ct) {
    if ($ct['estado'] === 'pendiente') $cntPendientes++;
    if ($ct['dias_diferencia'] == 0) $cntHoy++;
    if ($ct['dias_diferencia'] == 1) $cntManana++;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Gestión de citas";
$active    = "citas";
require "layout/header.php";
?>

<script src="https://unpkg.com/html5-qrcode"></script>

<style>
.admin-container { max-width: 100%; margin: 10px auto 30px; padding: 0 12px; }

.panel-box { background: #ffffff; border-radius: 16px; padding: 16px 20px; border: 1px solid #e2e8f0; margin-bottom: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
.head-row { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
.head-row h1 { font-size: 20px; font-weight: 800; color: #0f172a; margin: 0; }
.head-row p { font-size: 13px; color: #64748b; margin: 2px 0 0; }

.search-group { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.search-box { padding: 8px 14px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 13px; outline: none; width: 220px; transition: .2s; }
.search-box:focus { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2,132,199,0.12); }

.btn-scan { background: linear-gradient(135deg, #0284c7, #0369a1); color: #fff; border: none; padding: 8px 14px; border-radius: 10px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: .2s; box-shadow: 0 3px 8px rgba(2,132,199,0.2); }
.btn-scan:hover { transform: translateY(-1px); }

.btn-audit { background: #0f172a; color: #fff; border: none; padding: 8px 14px; border-radius: 10px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: .2s; }
.btn-audit:hover { background: #334155; }

.filter-pills { display: flex; gap: 6px; background: #f1f5f9; padding: 4px; border-radius: 10px; border: 1px solid #e2e8f0; }
.filter-btn { border: none; background: transparent; padding: 6px 12px; border-radius: 8px; font-size: 12px; font-weight: 800; color: #475569; cursor: pointer; transition: .2s; }
.filter-btn.active { background: #0284c7; color: #ffffff; box-shadow: 0 2px 6px rgba(2,132,199,0.25); }

.metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 14px; }
.metric-card { background: #fff; border-radius: 14px; padding: 12px 16px; border: 1.5px solid #e2e8f0; display: flex; align-items: center; gap: 12px; }
.metric-icon { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.metric-val { font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1; }
.metric-lbl { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-top: 3px; }

.table-card { background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 18px rgba(0,0,0,0.03); overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; }

/* TABLA COMPACTA OPTIMIZADA PARA RECEPCIÓN */
.tb-clean { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; table-layout: auto; }
.tb-clean th { background: #f8fafc; padding: 11px 12px; font-size: 11px; font-weight: 800; color: #475569; text-transform: uppercase; letter-spacing: 0.3px; border-bottom: 1.5px solid #e2e8f0; white-space: nowrap; }
.tb-clean td { padding: 11px 12px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; }
.tb-clean tr:hover td { background: #f8fafc; }

.folio-tag { 
    font-family: monospace; 
    font-size: 11.5px; 
    font-weight: 800; 
    color: #dc2626; 
    background: #fef2f2; 
    padding: 3px 8px; 
    border-radius: 6px; 
    border: 1px solid #fca5a5; 
    display: inline-block;
}

.blood-chip {
    display: inline-block;
    padding: 2px 7px;
    background: #fee2e2;
    color: #991b1b;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 800;
    margin-left: 4px;
}

.patient-chip { 
    margin-top: 4px; 
    background: #f0f9ff; 
    color: #0369a1; 
    border: 1px solid #bae6fd; 
    border-radius: 8px; 
    padding: 6px 10px; 
    font-size: 11.5px; 
    line-height: 1.35; 
    display: block; 
}

.antecedent-chip { 
    margin-top: 4px; 
    background: #fff7ed; 
    color: #9a3412; 
    border: 1px solid #fed7aa; 
    border-radius: 8px; 
    padding: 6px 10px; 
    font-size: 11.5px; 
    line-height: 1.35; 
    display: block; 
}

.revocar-btn-inline {
    margin-top: 4px;
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fca5a5;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    transition: all .2s;
}
.revocar-btn-inline:hover { background: #dc2626; color: #fff; }

.btn-ficha {
    margin-top: 4px;
    background: #e0f2fe;
    color: #0369a1;
    border: 1px solid #bae6fd;
    padding: 3px 8px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.btn-ficha:hover { background: #0284c7; color: #ffffff; }

.proximity-tag { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 800; padding: 2px 7px; border-radius: 12px; text-transform: uppercase; margin-top: 3px; }
.proximity-tag.hoy { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.proximity-tag.manana { background: #fff7ed; color: #ea580c; border: 1px solid #fed7aa; }
.proximity-tag.futura { background: #f0f9ff; color: #0284c7; border: 1px solid #bae6fd; }

.stage-badge { display: inline-block; padding: 4px 10px; border-radius: 8px; font-size: 11px; font-weight: 800; line-height: 1.25; text-align: center; }
.stage-badge.pending { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
.stage-badge.apto { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
.stage-badge.diferido { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
.stage-badge.rechazado { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }

.status-pill { font-size: 11.5px; font-weight: 700; color: #475569; }
.status-pill.pendiente { color: #d97706; font-weight: 800; }
.status-pill.confirmada { color: #16a34a; font-weight: 800; }
.status-pill.cancelada { color: #94a3b8; font-weight: 600; }

.actions-flex { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.btn-mini { padding: 6px 10px; border-radius: 8px; font-size: 11.5px; font-weight: 800; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; transition: all .2s ease; white-space: nowrap; }

.btn-mini.complete { background: linear-gradient(135deg, #10b981, #059669); color: #ffffff; box-shadow: 0 2px 6px rgba(16,185,129,0.2); }
.btn-mini.complete:hover { transform: translateY(-1px); }

.btn-mini.wa { background: #25D366; color: #ffffff; }

.btn-mini.edit { 
    background: #0284c7; 
    color: #ffffff; 
    padding: 6px 10px; 
    border-radius: 8px; 
    text-decoration: none; 
    display: inline-flex; 
    align-items: center; 
    gap: 4px; 
    font-weight: 800; 
    font-size: 11.5px; 
    cursor: pointer; 
}
.btn-mini.edit:hover { background: #0369a1; box-shadow: 0 2px 8px rgba(2,132,199,0.3); }

.btn-mini.cancel { background: #f8fafc; color: #64748b; border: 1px solid #cbd5e1; }
.btn-mini.cancel:hover { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
.btn-mini.revert { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
.btn-mini.del { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 6px 8px; }

.attended-badge { color: #15803d; font-weight: 800; font-size: 11.5px; display: inline-flex; align-items: center; gap: 4px; background: #dcfce7; padding: 5px 10px; border-radius: 8px; border: 1px solid #bbf7d0; }

.camera-modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(4px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.camera-modal-card { background: #fff; border-radius: 20px; max-width: 680px; width: 100%; padding: 20px; text-align: left; position: relative; max-height: 90vh; overflow-y: auto; }
.camera-close-btn { position: absolute; top: 14px; right: 14px; background: #f1f5f9; border: none; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; display: flex; align-items: center; justify-content: center; color: #475569; }
#qr-reader { border-radius: 12px; overflow: hidden; border: none !important; margin-top: 14px; }
</style>

<div class="admin-container">

    <!-- PANEL ENCABEZADO Y CONTROLES DE VISTA -->
    <div class="panel-box">
        <div class="head-row">
            <div>
                <h1>Ventanilla y Control de Citas</h1>
                <p>Recepción de donantes y actualización de expedientes sanitarios</p>
            </div>
            <div class="search-group">
                <!-- FILTROS RÁPIDOS DE VISTA EN RECEPCIÓN -->
                <div class="filter-pills">
                    <button type="button" class="filter-btn active" id="f_btn_todas" onclick="filtrarEstado('todas')">Todas</button>
                    <button type="button" class="filter-btn" id="f_btn_cercanas" onclick="filtrarEstado('cercanas')">Hoy / Mañana</button>
                    <button type="button" class="filter-btn" id="f_btn_pendientes" onclick="filtrarEstado('pendientes')">Pendientes</button>
                </div>

                <button type="button" class="btn-scan" onclick="abrirCamara()">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                    Escanear QR
                </button>

                <?php if ($esAdminExclusivo): ?>
                    <button type="button" class="btn-audit" onclick="abrirModalAuditoria()">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                        Bitácora (<?= count($auditoriaRevocados) ?>)
                    </button>
                <?php endif; ?>

                <input type="search" id="buscar" class="search-box" placeholder="Buscar Folio, Nombre o CURP..." onkeyup="filtrarTabla()">
            </div>
        </div>
    </div>

    <!-- TARJETAS DE MÉTRICAS COMPACTAS -->
    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-icon" style="background:#fef2f2; color:#c1121f;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><path d="M12 14v-2"/><path d="M12 18h.01"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntHoy ?></div>
                <div class="metric-lbl">Programadas Hoy</div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon" style="background:#fff7ed; color:#ea580c;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntManana ?></div>
                <div class="metric-lbl">Citas Mañana</div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon" style="background:#f0f9ff; color:#0284c7;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntPendientes ?></div>
                <div class="metric-lbl">Pendientes Recepción</div>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= $flash[0] ?>" style="margin-bottom:14px"><?= e($flash[1]) ?></div>
    <?php endif; ?>

    <!-- TABLA OPTIMIZADA -->
    <div class="table-card">
        <?php if (!$citas): ?>
            <div style="padding:30px;text-align:center;color:#64748b">No hay citas registradas en el sistema.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="tb-clean" id="tablaCitas">
                <thead>
                    <tr>
                        <th>DONANTE Y FOLIO</th>
                        <th style="cursor:pointer;" onclick="alternarOrdenFecha()" title="Clic para cambiar orden de fechas">
                            FECHA, HORA Y TIPO ⇕
                        </th>
                        <th>ANTECEDENTES Y PACIENTE</th>
                        <th>ETAPA Y ESTATUS</th>
                        <th>ATENCIÓN EN VENTANILLA</th>
                        <?php if ($esMedicoOAdmin): ?>
                            <th>ACCIONES</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody id="tbodyCitas">
                <?php foreach ($citas as $c):
                    $folio  = "SB-CIT-" . str_pad($c['id'], 6, "0", STR_PAD_LEFT);
                    $est    = strtolower($c['estado'] ?? '');
                    $esRepo = ($c['tipo_donante'] === 'reposicion');
                    $dias   = (int)$c['dias_diferencia'];

                    $uTelRaw = preg_replace('/[^0-9]/', '', $c['telefono'] ?? '');
                    if (strlen($uTelRaw) === 10) $uTelRaw = '521' . $uTelRaw;

                    $msgWaAdmin = rawurlencode("Hola " . ($c['nombre'] ?: 'Donante') . ", te saludamos de SecureBlood. Te recordamos tu cita (" . $folio . ") programada para el " . date('d/m/Y', strtotime($c['fecha'])) . " a las " . substr($c['hora'], 0, 5) . " hrs en " . ($c['sede'] ?: 'Hospital General') . ".");
                    $urlWaAdmin = "https://api.whatsapp.com/send?phone=" . $uTelRaw . "&text=" . $msgWaAdmin;

                    $tieneDiferimientoActivo = !empty($c['dif_id']) && ($c['tipo_diferimiento'] === 'definitivo' || (strtotime($c['fecha_desbloqueo']) >= strtotime(date('Y-m-d'))));
                    
                    $fechaSort = date('Y-m-d', strtotime($c['fecha'])) . ' ' . substr($c['hora'], 0, 5);
                ?>
                    <tr data-fecha="<?= $fechaSort ?>" data-dias="<?= $dias ?>" data-estado="<?= $est ?>" data-asistencia="<?= (int)($c['asistencia'] ?? 0) ?>">
                        <!-- 1. DONANTE Y FOLIO -->
                        <td>
                            <span class="folio-tag"><?= $folio ?></span>
                            <?php if (!empty($c['tipo_sanguineo'])): ?>
                                <span class="blood-chip"><?= e($c['tipo_sanguineo']) ?></span>
                            <?php endif; ?>
                            <br>
                            <b style="color:#0f172a; font-size:13.5px; display:block; margin-top:3px;"><?= e($c['nombre'] ?: 'Usuario #' . $c['user_id']) ?></b>
                            <small style="color:#64748b; font-weight:600; font-size:11px;"><?= e($c['curp'] ?: 'Sin CURP') ?></small>
                            <br>
                            <button type="button" class="btn-ficha" onclick='verFichaMedica(<?= json_encode($c) ?>)'>
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                                Ver Ficha
                            </button>
                        </td>

                        <!-- 2. FECHA, HORA Y MODALIDAD -->
                        <td style="white-space:nowrap">
                            <b style="color:#0f172a; font-size:13.5px;"><?= $c['fecha'] ? e(date('d/m/Y', strtotime($c['fecha']))) : '—' ?></b>
                            <span style="color:#0284c7; font-weight:800; font-size:12.5px;"><?= $c['hora'] ? e(substr($c['hora'], 0, 5)) . ' hrs' : '' ?></span>
                            <br>
                            <?php if ($dias === 0): ?>
                                <span class="proximity-tag hoy">Cita Hoy</span>
                            <?php elseif ($dias === 1): ?>
                                <span class="proximity-tag manana">Cita Mañana</span>
                            <?php elseif ($dias > 1): ?>
                                <span class="proximity-tag futura">En <?= $dias ?> días</span>
                            <?php endif; ?>
                            <div style="font-size:11.5px; font-weight:700; color:#475569; margin-top:3px;">
                                <?= e(ucfirst($c['tipo_donante'] ?? 'Altruista')) ?>
                            </div>
                        </td>

                        <!-- 3. ANTECEDENTES Y PACIENTE -->
                        <td>
                            <?php if ($esRepo && !empty($c['nombre_paciente'])): ?>
                                <span class="patient-chip">
                                    <b>Paciente:</b> <?= e($c['nombre_paciente']) ?><br>
                                    <b>Cama:</b> <?= e($c['cama_piso']) ?> | <b>Exp:</b> <?= e($c['expediente_paciente']) ?>
                                </span>
                            <?php endif; ?>

                            <?php if ($tieneDiferimientoActivo): ?>
                                <span class="antecedent-chip">
                                    <b>Diferimiento:</b> <?= e($c['dif_motivo']) ?><br>
                                    <?php if ($esMedicoOAdmin): ?>
                                        <button type="button" class="revocar-btn-inline" onclick='abrirModalRevocacion(<?= $c["dif_id"] ?>, <?= json_encode($c["nombre"]) ?>, <?= json_encode($c["dif_motivo"]) ?>)'>
                                            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/></svg>
                                            Revocar
                                        </button>
                                    <?php endif; ?>
                                </span>
                            <?php elseif (!empty($c['institucion_donacion'])): ?>
                                <span class="antecedent-chip">
                                    <b>Donación Previa:</b> <?= e($c['institucion_donacion']) ?> (<?= e($c['estado_donacion']) ?>)
                                </span>
                            <?php else: ?>
                                <span style="color:#94a3b8; font-size:12px;">Sin antecedentes de diferimiento</span>
                            <?php endif; ?>
                        </td>

                        <!-- 4. ETAPA Y ESTATUS -->
                        <td>
                            <?php if (empty($c['etapa_numero'])): ?>
                                <span class="stage-badge pending">Sin Valoración</span>
                            <?php else: ?>
                                <?php if ($c['ultimo_dictamen'] === 'apto'): ?>
                                    <span class="stage-badge apto">Etapa <?= $c['etapa_numero'] ?>: APTO</span>
                                <?php elseif ($c['ultimo_dictamen'] === 'diferido_temporal'): ?>
                                    <span class="stage-badge diferido">Etapa <?= $c['etapa_numero'] ?>: Diferido</span>
                                <?php else: ?>
                                    <span class="stage-badge rechazado">Etapa <?= $c['etapa_numero'] ?>: Rechazo</span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <br>
                            <span class="status-pill <?= $est ?>" style="display:inline-block; margin-top:4px;">
                                <?= e(ucfirst($c['estado'] ?? '')) ?>
                            </span>
                        </td>

                        <!-- 5. ATENCIÓN EN VENTANILLA -->
                        <td>
                            <?php if ($est === 'pendiente' || ($est === 'confirmada' && empty($c['asistencia']))): ?>
                                <div class="actions-flex">
                                    <form method="POST" style="margin:0" onsubmit="return confirm('¿Confirmar llegada y registrar la asistencia del donante?')">
                                        <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="cita_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="accion" value="completar">
                                        <button type="submit" class="btn-mini complete" title="Registrar llegada en ventanilla">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                            Registrar Asistencia
                                        </button>
                                    </form>

                                    <?php if (!empty($uTelRaw)): ?>
                                        <a href="<?= $urlWaAdmin ?>" target="_blank" class="btn-mini wa" title="WhatsApp">
                                            WA
                                        </a>
                                    <?php endif; ?>

                                    <form method="POST" style="margin:0" onsubmit="return confirm('¿Desea cancelar esta cita?')">
                                        <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="cita_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="accion" value="cancelar">
                                        <button type="submit" class="btn-mini cancel" title="Cancelar esta cita">
                                            Cancelar
                                        </button>
                                    </form>
                                </div>
                            <?php elseif (!empty($c['asistencia'])): ?>
                                <div class="actions-flex">
                                    <span class="attended-badge">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                        Asistencia Registrada
                                    </span>
                                    <form method="POST" style="margin:0" onsubmit="return confirm('¿Remover confirmación y regresar a Pendiente?')">
                                        <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                        <input type="hidden" name="cita_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="accion" value="revertir_confirmacion">
                                        <button type="submit" class="btn-mini revert" title="Revertir a Pendiente">
                                            Revertir
                                        </button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span style="color:#94a3b8; font-size:12px;">Cita Cancelada</span>
                            <?php endif; ?>
                        </td>

                        <!-- 6. ACCIONES (SOLO PARA MÉDICO Y ADMIN) -->
                        <?php if ($esMedicoOAdmin): ?>
                        <td>
                            <div class="actions-flex">
                                <a href="editar_cita.php?id=<?= (int)$c['id'] ?>&cita_id=<?= (int)$c['id'] ?>" class="btn-mini edit" title="Evaluación Médica / Editar Cita">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="pointer-events:none;"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                    <span>Editar</span>
                                </a>

                                <?php if ($esAdminExclusivo): ?>
                                <form method="POST" style="margin:0" onsubmit="return confirm('¿Eliminar cita permanentemente?')">
                                    <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="cita_id" value="<?= $c['id'] ?>">
                                    <input type="hidden" name="accion" value="eliminar_cita">
                                    <button type="submit" class="btn-mini del" title="Eliminar registro">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                                    </button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- MODAL CÁMARA QR -->
<div class="camera-modal-overlay" id="cameraModal">
    <div class="camera-modal-card" style="max-width:440px; text-align:center;">
        <button type="button" class="camera-close-btn" onclick="cerrarCamara()">✕</button>
        <h3 style="margin:0 0 4px;font-size:18px;color:#0f172a">Escanear Pase Digital QR</h3>
        <p style="margin:0;font-size:13px;color:#64748b">Apunta la cámara al código QR del celular del donante</p>
        <div id="qr-reader"></div>
    </div>
</div>

<!-- MODAL REVOCACIÓN DE DIFERIMIENTO -->
<div class="camera-modal-overlay" id="modalRevocacion">
    <div class="camera-modal-card" style="max-width:480px; text-align:left;">
        <button type="button" class="camera-close-btn" onclick="cerrarModalRevocacion()">✕</button>
        <h3 style="margin:0 0 12px; font-size:18px; color:#0f172a; font-weight:800;">Revocar Diferimiento Médico</h3>

        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="revocar_diferimiento">
            <input type="hidden" name="dif_id" id="rev_dif_id" value="">

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px; margin-bottom:14px; font-size:13px;">
                <div><b>Donante:</b> <span id="rev_donante_lbl"></span></div>
                <div style="color:#9a3412; margin-top:4px;"><b>Restricción actual:</b> <span id="rev_motivo_lbl"></span></div>
            </div>

            <div style="margin-bottom:14px;">
                <label style="display:block; font-size:12.5px; font-weight:800; color:#0f172a; margin-bottom:4px;">
                    Justificación Médica Obligatoria *
                </label>
                <textarea name="motivo_revocacion" rows="3" style="width:100%; border:2px solid #cbd5e1; border-radius:10px; padding:8px; font-size:13px; outline:none;" placeholder="Escribe el motivo de la revocación..." required></textarea>
            </div>

            <div style="display:flex; gap:8px;">
                <button type="submit" class="btn-mini del" style="flex:1; padding:10px; font-size:13px; justify-content:center; background:#dc2626; color:#fff;">
                    Confirmar Revocación
                </button>
                <button type="button" class="btn-mini cancel" style="padding:10px 14px; font-size:13px;" onclick="cerrarModalRevocacion()">
                    Cancelar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL FICHA COMPLETA DONANTE -->
<div class="camera-modal-overlay" id="modalFichaMedica">
    <div class="camera-modal-card" style="max-width:540px;">
        <button type="button" class="camera-close-btn" onclick="cerrarFichaMedica()">✕</button>
        <h3 style="margin:0 0 14px; font-size:18px; color:#0f172a; font-weight:800; border-bottom:2px solid #f1f5f9; padding-bottom:8px;">
            Expediente Clínico del Donante (NOM-253)
        </h3>
        
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; font-size:13px; color:#334155;">
            <div><b>Nombre:</b> <span id="f_nombre"></span></div>
            <div><b>CURP:</b> <span id="f_curp"></span></div>
            <div><b>Edad:</b> <span id="f_edad"></span> años</div>
            <div><b>Sexo Biológico:</b> <span id="f_sexo"></span></div>
            <div><b>Grupo Sanguíneo:</b> <span id="f_sangre"></span></div>
            <div><b>Teléfono:</b> <span id="f_tel"></span></div>
            
            <div style="grid-column:1/-1; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px; margin-top:6px;">
                <b style="color:#0f172a; display:block; margin-bottom:6px; font-size:13.5px;">Antecedentes de Donación Previa:</b>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                    <div><b>País:</b> <span id="f_pais"></span></div>
                    <div><b>Hospital:</b> <span id="f_inst"></span></div>
                    <div><b>Ubicación:</b> <span id="f_ubicacion"></span></div>
                    <div><b>Tipo Previo:</b> <span id="f_tipo_prev"></span></div>
                    <div style="grid-column:1/-1;"><b>Reacción / Complicación:</b> <span id="f_reaccion"></span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL AUDITORÍA (SOLO ADMIN) -->
<?php if ($esAdminExclusivo): ?>
<div class="camera-modal-overlay" id="modalAuditoria">
    <div class="camera-modal-card" style="max-width:800px;">
        <button type="button" class="camera-close-btn" onclick="cerrarModalAuditoria()">✕</button>
        <h3 style="margin:0 0 12px; font-size:18px; color:#0f172a; font-weight:800; border-bottom:2px solid #f1f5f9; padding-bottom:8px;">
            Bitácora de Diferimientos Revocados
        </h3>
        
        <div class="table-responsive" style="max-height:400px;">
            <table class="tb-clean" style="min-width:700px;">
                <thead>
                    <tr>
                        <th>FECHA REVOCACIÓN</th>
                        <th>DONANTE</th>
                        <th>REVOCADO POR</th>
                        <th>MOTIVO ORIGINAL</th>
                        <th>JUSTIFICACIÓN MÉDICA</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$auditoriaRevocados): ?>
                    <tr><td colspan="5" style="text-align:center; color:#64748b; padding:20px;">No hay revocaciones registradas.</td></tr>
                <?php else: ?>
                    <?php foreach ($auditoriaRevocados as $aud): ?>
                        <tr>
                            <td><b><?= date('d/m/Y H:i', strtotime($aud['fecha_revocacion'])) ?> hrs</b></td>
                            <td><b><?= e($aud['donante_nombre'] ?: 'ID #' . $aud['user_id']) ?></b><br><small style="color:#64748b;"><?= e($aud['donante_curp'] ?: 'Sin CURP') ?></small></td>
                            <td><span style="color:#0284c7; font-weight:800;"><?= e($aud['revocado_por']) ?></span></td>
                            <td><small style="color:#9a3412; font-weight:700;"><?= e($aud['motivo_original']) ?></small></td>
                            <td><span style="font-size:12px; color:#334155;"><?= e($aud['motivo_revocacion']) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
let html5QrCode = null;
let ordenAscendente = true;
let filtroEstadoActual = 'todas';

function verFichaMedica(data) {
    document.getElementById("f_nombre").textContent = data.nombre || "No registrado";
    document.getElementById("f_curp").textContent = data.curp || "No registrada";
    document.getElementById("f_edad").textContent = data.edad || "N/E";
    document.getElementById("f_sexo").textContent = data.sexo || "N/E";
    document.getElementById("f_sangre").textContent = data.tipo_sanguineo || "No asignado";
    document.getElementById("f_tel").textContent = data.telefono || "Sin teléfono";

    document.getElementById("f_pais").textContent = data.pais_donacion || "México";
    document.getElementById("f_inst").textContent = data.institucion_donacion || "Ninguna";
    document.getElementById("f_ubicacion").textContent = (data.estado_donacion || "N/A") + " - " + (data.ciudad_donacion || "N/A");
    document.getElementById("f_tipo_prev").textContent = data.tipo_donacion_previa || "Sangre Total";
    document.getElementById("f_reaccion").textContent = data.reaccion_previa || "Sin complicaciones";

    document.getElementById("modalFichaMedica").style.display = "flex";
}

function cerrarFichaMedica() {
    document.getElementById("modalFichaMedica").style.display = "none";
}

function abrirModalAuditoria() {
    var modal = document.getElementById("modalAuditoria");
    if (modal) modal.style.display = "flex";
}

function cerrarModalAuditoria() {
    var modal = document.getElementById("modalAuditoria");
    if (modal) modal.style.display = "none";
}

function abrirModalRevocacion(difId, nombreDonante, motivo) {
    document.getElementById("rev_dif_id").value = difId;
    document.getElementById("rev_donante_lbl").textContent = nombreDonante;
    document.getElementById("rev_motivo_lbl").textContent = motivo;
    document.getElementById("modalRevocacion").style.display = "flex";
}

function cerrarModalRevocacion() {
    document.getElementById("modalRevocacion").style.display = "none";
}

function abrirCamara() {
    document.getElementById("cameraModal").style.display = "flex";
    html5QrCode = new Html5Qrcode("qr-reader");
    html5QrCode.start(
        { facingMode: "environment" },
        { fps: 10, qrbox: { width: 220, height: 220 } },
        (decodedText) => {
            let folioMatch = decodedText.match(/SB-CIT-\d+/i);
            let resultText = folioMatch ? folioMatch[0] : decodedText;
            document.getElementById("buscar").value = resultText;
            filtrarTabla();
            cerrarCamara();
        },
        () => {}
    ).catch(() => {
        alert("No se pudo acceder a la cámara.");
        cerrarCamara();
    });
}

function cerrarCamara() {
    if (html5QrCode) {
        html5QrCode.stop().then(() => {
            html5QrCode.clear();
            document.getElementById("cameraModal").style.display = "none";
        }).catch(() => {
            document.getElementById("cameraModal").style.display = "none";
        });
    } else {
        document.getElementById("cameraModal").style.display = "none";
    }
}

// FILTRADO RÁPIDO DE VISTAS (TODAS, HOY/MAÑANA, PENDIENTES)
function filtrarEstado(tipo) {
    filtroEstadoActual = tipo;

    document.querySelectorAll(".filter-btn").forEach(b => b.classList.remove("active"));
    if (tipo === 'todas') document.getElementById("f_btn_todas").classList.add("active");
    if (tipo === 'cercanas') document.getElementById("f_btn_cercanas").classList.add("active");
    if (tipo === 'pendientes') document.getElementById("f_btn_pendientes").classList.add("active");

    filtrarTabla();
}

function filtrarTabla() {
    var input = document.getElementById("buscar");
    var filter = input.value.toUpperCase();
    var tbody = document.getElementById("tbodyCitas");
    if (!tbody) return;
    var rows = tbody.getElementsByTagName("tr");

    for (var i = 0; i < rows.length; i++) {
        var tr = rows[i];
        var txt = tr.textContent || tr.innerText;
        var dias = parseInt(tr.getAttribute("data-dias") || "999");
        var est = tr.getAttribute("data-estado") || "";
        var asis = parseInt(tr.getAttribute("data-asistencia") || "0");

        var coincideTexto = (txt.toUpperCase().indexOf(filter) > -1);
        var coincideFiltro = true;

        if (filtroEstadoActual === 'cercanas') {
            coincideFiltro = (dias === 0 || dias === 1);
        } else if (filtroEstadoActual === 'pendientes') {
            coincideFiltro = (est === 'pendiente' || (est === 'confirmada' && asis === 0));
        }

        if (coincideTexto && coincideFiltro) {
            tr.style.display = "";
        } else {
            tr.style.display = "none";
        }
    }
}

// CONMUTADOR INTERACTIVO PARA ORDENAR CITAS POR FECHA Y HORA
function alternarOrdenFecha() {
    var tbody = document.getElementById("tbodyCitas");
    if (!tbody) return;
    var rows = Array.from(tbody.querySelectorAll("tr"));

    ordenAscendente = !ordenAscendente;

    rows.sort(function(a, b) {
        var fA = a.getAttribute("data-fecha") || "";
        var fB = b.getAttribute("data-fecha") || "";
        return ordenAscendente ? fA.localeCompare(fB) : fB.localeCompare(fA);
    });

    rows.forEach(function(row) { tbody.appendChild(row); });
}
</script>

<?php require "layout/footer.php"; ?>