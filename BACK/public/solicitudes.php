<?php
if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

require_once "../middleware/auth.php";
require_once "../config/database.php";

$rolUser = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));

// ROLES PERMITIDOS PARA ACCEDER AL MÓDULO DE SOLICITUDES (NOM-253-SSA1-2012)
if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'medico', 'doctor', 'recepcion', 'quimico', 'laboratorio', 'analista'], true)) {
    header("Location: dashboard_admin.php");
    exit;
}

// MATRIZ DE PERMISOS GRANULARES SEGÚN NOM-253
$esAdmin               = ($rolUser === 'admin');
$esMedico              = in_array($rolUser, ['admin', 'medico', 'doctor'], true);
$esRecepcion           = ($rolUser === 'recepcion');
$esQuimico             = in_array($rolUser, ['admin', 'quimico', 'laboratorio', 'analista'], true);

$puedeCrearSolicitud   = ($esAdmin || $esMedico || $esRecepcion);
$puedeProcesarDespacho = ($esAdmin || $esQuimico);
$puedeCancelar         = ($esAdmin || $esMedico || $esRecepcion);

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// AUTO-REPARACIÓN PREVENTIVA DE TABLAS DE SOLICITUDES Y PRUEBAS CRUZADAS
try {
    $db->exec("CREATE TABLE IF NOT EXISTS solicitudes_transfusion (
        id INT AUTO_INCREMENT PRIMARY KEY,
        folio VARCHAR(50) NOT NULL,
        solicitante_id INT NOT NULL,
        solicitante_nombre VARCHAR(150) NOT NULL,
        paciente_nombre VARCHAR(150) NOT NULL,
        paciente_expediente VARCHAR(50) NOT NULL,
        cama_piso VARCHAR(50) NOT NULL,
        tipo_sangre VARCHAR(10) NOT NULL,
        hemocomponente ENUM('Concentrado Eritrocitario', 'Plasma Fresco Congelado', 'Concentrado Plaquetario', 'Sangre Total') NOT NULL,
        unidades_solicitadas INT NOT NULL DEFAULT 1,
        unidades_despachadas INT NOT NULL DEFAULT 0,
        prioridad ENUM('Normal', 'Urgente', 'Extrema Urgencia') NOT NULL DEFAULT 'Normal',
        estado ENUM('pendiente', 'en_proceso', 'despachada', 'cancelada') NOT NULL DEFAULT 'pendiente',
        diagnostico TEXT NULL,
        creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(tipo_sangre),
        INDEX(estado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS pruebas_cruzadas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        solicitud_id INT NOT NULL,
        bolsa_codigo VARCHAR(100) NOT NULL,
        realizado_por VARCHAR(150) NOT NULL,
        resultado ENUM('compatible', 'incompatible') NOT NULL,
        observaciones TEXT NULL,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(solicitud_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $ex) {}

if (empty($_SESSION['csrf'])) { 
    $_SESSION['csrf'] = bin2hex(random_bytes(16)); 
}

/* ---------- PROCESAMIENTO DE ACCIONES CON VALIDACIÓN BACKEND ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        $_SESSION['flash'] = ['err', 'La sesión de seguridad expiró. Intente nuevamente.'];
    } elseif ($accion === 'crear_solicitud') {
        if (!$puedeCrearSolicitud) {
            $_SESSION['flash'] = ['err', 'Acceso denegado: Solo el Personal Médico, Recepción y Administradores pueden registrar solicitudes de transfusión (NOM-253).'];
        } else {
            $paciente   = trim($_POST['paciente_nombre'] ?? '');
            $expediente = trim($_POST['paciente_expediente'] ?? '');
            $cama       = trim($_POST['cama_piso'] ?? '');
            $tipoSangre = trim($_POST['tipo_sangre'] ?? '');
            $componente = trim($_POST['hemocomponente'] ?? '');
            $unidades   = max(1, (int)($_POST['unidades_solicitadas'] ?? 1));
            $prioridad  = trim($_POST['prioridad'] ?? 'Normal');
            $diag       = trim($_POST['diagnostico'] ?? '');

            if (!empty($paciente) && !empty($expediente) && !empty($tipoSangre) && !empty($componente)) {
                $folio = "SOL-TR-" . date('Ymd') . "-" . rand(100, 999);
                $stIns = $db->prepare("INSERT INTO solicitudes_transfusion 
                    (folio, solicitante_id, solicitante_nombre, paciente_nombre, paciente_expediente, cama_piso, tipo_sangre, hemocomponente, unidades_solicitadas, prioridad, diagnostico) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stIns->execute([
                    $folio,
                    $_SESSION['user']['id'] ?? 0,
                    $_SESSION['user']['nombre'] ?? 'Personal Autorizado',
                    $paciente,
                    $expediente,
                    $cama,
                    $tipoSangre,
                    $componente,
                    $unidades,
                    $prioridad,
                    $diag
                ]);

                $_SESSION['flash'] = ['ok', 'Solicitud de transfusión registrada correctamente con Folio: ' . $folio];
            } else {
                $_SESSION['flash'] = ['err', 'Por favor complete todos los campos obligatorios de la solicitud.'];
            }
        }
    } elseif ($accion === 'despachar_unidad') {
        if (!$puedeProcesarDespacho) {
            $_SESSION['flash'] = ['err', 'Acceso denegado: El procesamiento de Pruebas Cruzadas de compatibilidad y Despacho de bolsas es de uso exclusivo del Químico/Laboratorio (NOM-253).'];
        } else {
            $solId     = (int)($_POST['solicitud_id'] ?? 0);
            $bolsaCod  = trim($_POST['bolsa_codigo'] ?? '');
            $resCompat = trim($_POST['resultado_compatibilidad'] ?? 'compatible');
            $obs       = trim($_POST['observaciones'] ?? '');
            $quimico   = $_SESSION['user']['nombre'] ?? 'Químico / Analista';

            if ($solId > 0 && !empty($bolsaCod)) {
                if ($resCompat === 'incompatible') {
                    $_SESSION['flash'] = ['err', 'Atención: No se puede despachar la bolsa debido a incompatibilidad en la Prueba Cruzada.'];
                } else {
                    try {
                        $db->beginTransaction();

                        // 1. Registrar Prueba Cruzada exitosa
                        $stPC = $db->prepare("INSERT INTO pruebas_cruzadas (solicitud_id, bolsa_codigo, realizado_por, resultado, observaciones) VALUES (?, ?, ?, 'compatible', ?)");
                        $stPC->execute([$solId, $bolsaCod, $quimico, $obs]);

                        // 2. Actualizar unidades despachadas
                        $stSol = $db->prepare("SELECT unidades_solicitadas, unidades_despachadas FROM solicitudes_transfusion WHERE id = ?");
                        $stSol->execute([$solId]);
                        $solData = $stSol->fetch(PDO::FETCH_ASSOC);

                        $nuevasDespachadas = $solData['unidades_despachadas'] + 1;
                        $nuevoEstado = ($nuevasDespachadas >= $solData['unidades_solicitadas']) ? 'despachada' : 'en_proceso';

                        $stUpSol = $db->prepare("UPDATE solicitudes_transfusion SET unidades_despachadas = ?, estado = ? WHERE id = ?");
                        $stUpSol->execute([$nuevasDespachadas, $nuevoEstado, $solId]);

                        $db->commit();
                        $_SESSION['flash'] = ['ok', 'Unidad despachada exitosamente tras verificar Prueba Cruzada compatible por ' . e($quimico) . '.'];
                    } catch (Throwable $ex) {
                        if ($db->inTransaction()) $db->rollBack();
                        $_SESSION['flash'] = ['err', 'Error al procesar el despacho: ' . $ex->getMessage()];
                    }
                }
            }
        }
    } elseif ($accion === 'cancelar_solicitud') {
        if (!$puedeCancelar) {
            $_SESSION['flash'] = ['err', 'Acceso denegado: No tienes permisos para cancelar solicitudes de transfusión.'];
        } else {
            $solId = (int)($_POST['solicitud_id'] ?? 0);
            if ($solId > 0) {
                $stCanc = $db->prepare("UPDATE solicitudes_transfusion SET estado = 'cancelada' WHERE id = ?");
                $stCanc->execute([$solId]);
                $_SESSION['flash'] = ['ok', 'La solicitud de transfusión fue cancelada.'];
            }
        }
    }

    header("Location: solicitudes.php");
    exit;
}

/* ---------- CONSULTA DE SOLICITUDES Y STOCK DISPONIBLE ---------- */
$solicitudes = $db->query("SELECT * FROM solicitudes_transfusion ORDER BY FIELD(prioridad, 'Extrema Urgencia', 'Urgente', 'Normal'), creado_en DESC")->fetchAll(PDO::FETCH_ASSOC);

$cntPendientes = 0; $cntUrgentes = 0; $cntDespachadas = 0;
foreach ($solicitudes as $s) {
    if ($s['estado'] === 'pendiente') $cntPendientes++;
    if ($s['estado'] === 'despachada') $cntDespachadas++;
    if ($s['prioridad'] !== 'Normal' && $s['estado'] !== 'despachada' && $s['estado'] !== 'cancelada') $cntUrgentes++;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Solicitudes de Transfusión";
$active    = "solicitudes";
require "layout/header.php";
?>

<style>
.sol-container { max-width: 1440px; margin: 20px auto 40px; padding: 0 16px; }

.panel-box { background: #ffffff; border-radius: 20px; padding: 22px 28px; border: 1px solid #e2e8f0; margin-bottom: 20px; box-shadow: 0 4px 18px rgba(0,0,0,0.03); }
.head-row { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px; }
.head-row h1 { font-size: 23px; font-weight: 800; color: #0f172a; margin: 0; }
.head-row p { font-size: 13.5px; color: #64748b; margin: 4px 0 0; }

.btn-new-sol { background: linear-gradient(135deg, #0284c7, #0369a1); color: #fff; border: none; padding: 11px 20px; border-radius: 12px; font-size: 13.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: .2s; box-shadow: 0 4px 12px rgba(2,132,199,0.25); }
.btn-new-sol:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(2,132,199,0.35); }

.metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 20px; }
.metric-card { background: #fff; border-radius: 16px; padding: 18px 20px; border: 1.5px solid #e2e8f0; display: flex; align-items: center; gap: 16px; box-shadow: 0 2px 10px rgba(0,0,0,0.02); }
.metric-icon { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
.metric-val { font-size: 22px; font-weight: 800; color: #0f172a; line-height: 1; }
.metric-lbl { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-top: 4px; }

.table-card { background: #ffffff; border-radius: 20px; border: 1px solid #e2e8f0; box-shadow: 0 4px 24px rgba(0,0,0,0.04); overflow: hidden; }
.table-responsive { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }

.tb-clean { width: 100%; border-collapse: collapse; font-size: 13.5px; text-align: left; min-width: 1000px; }
.tb-clean th { background: #f8fafc; padding: 15px 16px; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1.5px solid #e2e8f0; white-space: nowrap; }
.tb-clean td { padding: 16px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; }
.tb-clean tr:hover td { background: #f8fafc; }

.folio-tag { font-family: monospace; font-size: 12px; font-weight: 800; color: #0369a1; background: #e0f2fe; padding: 4px 10px; border-radius: 12px; border: 1px solid #bae6fd; }

.prio-badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 800; text-transform: uppercase; }
.prio-badge.Normal { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
.prio-badge.Urgente { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
.prio-badge.Extrema-Urgencia { background: #fef2f2; color: #dc2626; border: 1px solid #fca5a5; }

.btn-mini { padding: 7px 12px; border-radius: 8px; font-size: 12px; font-weight: 800; border: none; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: all .2s; }
.btn-mini.dispatch { background: linear-gradient(135deg, #10b981, #059669); color: #fff; }
.btn-mini.cancel { background: #fef2f2; color: #dc2626; border: 1px solid #fca5a5; }

.modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(4px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.modal-card { background: #fff; border-radius: 24px; max-width: 600px; width: 100%; padding: 24px; position: relative; max-height: 90vh; overflow-y: auto; }
.modal-close { position: absolute; top: 16px; right: 16px; background: #f1f5f9; border: none; width: 34px; height: 34px; border-radius: 50%; cursor: pointer; font-weight: 800; }
</style>

<div class="sol-container">

    <!-- PANEL ENCABEZADO -->
    <div class="panel-box">
        <div class="head-row">
            <div>
                <h1>Gestión de Solicitudes Hospitalarias y Transfusión</h1>
                <p>Recepción de peticiones de quirófano/piso, pruebas cruzadas de compatibilidad y despacho trazable de hemocomponentes.</p>
            </div>
            <div>
                <?php if ($puedeCrearSolicitud): ?>
                    <button type="button" class="btn-new-sol" onclick="abrirModalSolicitud()">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        Nueva Solicitud de Transfusión
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TARJETAS DE MÉTRICAS -->
    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-icon" style="background:#f0f9ff; color:#0284c7;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntPendientes ?></div>
                <div class="metric-lbl">Solicitudes Pendientes</div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon" style="background:#fef2f2; color:#dc2626;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntUrgentes ?></div>
                <div class="metric-lbl">Urgencias Hospitalarias</div>
            </div>
        </div>

        <div class="metric-card">
            <div class="metric-icon" style="background:#dcfce7; color:#15803d;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
            </div>
            <div>
                <div class="metric-val"><?= $cntDespachadas ?></div>
                <div class="metric-lbl">Transfusiones Atendidas</div>
            </div>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= $flash[0] ?>" style="margin-bottom:20px"><?= e($flash[1]) ?></div>
    <?php endif; ?>

    <!-- TABLA DE SOLICITUDES -->
    <div class="table-card">
        <?php if (!$solicitudes): ?>
            <div style="padding:40px;text-align:center;color:#64748b">No hay solicitudes de transfusión registradas actualmente.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="tb-clean">
                <thead>
                    <tr>
                        <th>FOLIO</th>
                        <th>PACIENTE / EXPEDIENTE</th>
                        <th>UBICACIÓN</th>
                        <th>REQUERIMIENTO</th>
                        <th>PRIORIDAD</th>
                        <th>ESTADO</th>
                        <th>SOLICITANTE</th>
                        <th>ACCIONES</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($solicitudes as $s): 
                    $prioClase = str_replace(' ', '-', $s['prioridad']);
                ?>
                    <tr>
                        <td><span class="folio-tag"><?= e($s['folio']) ?></span></td>
                        <td>
                            <b style="color:#0f172a; font-size:14px;"><?= e($s['paciente_nombre']) ?></b><br>
                            <small style="color:#64748b;">Exp: <?= e($s['paciente_expediente']) ?></small>
                        </td>
                        <td><b><?= e($s['cama_piso']) ?></b></td>
                        <td>
                            <b style="color:#dc2626;"><?= e($s['hemocomponente']) ?></b><br>
                            <small style="color:#0f172a; font-weight:700;">
                                Grupo: <?= e($s['tipo_sangre']) ?> | Req: <?= $s['unidades_solicitadas'] ?> (Atendidas: <?= $s['unidades_despachadas'] ?>)
                            </small>
                        </td>
                        <td>
                            <span class="prio-badge <?= $prioClase ?>"><?= e($s['prioridad']) ?></span>
                        </td>
                        <td>
                            <b style="color:<?= $s['estado'] === 'despachada' ? '#16a34a' : ($s['estado'] === 'cancelada' ? '#94a3b8' : '#ea580c') ?>;">
                                <?= e(ucfirst(str_replace('_', ' ', $s['estado']))) ?>
                            </b>
                        </td>
                        <td><small style="color:#475569; font-weight:600;"><?= e($s['solicitante_nombre']) ?></small></td>
                        <td>
                            <?php if ($s['estado'] !== 'despachada' && $s['estado'] !== 'cancelada'): ?>
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    <?php if ($puedeProcesarDespacho): ?>
                                        <button type="button" class="btn-mini dispatch" onclick='abrirModalDespacho(<?= json_encode($s) ?>)'>
                                            Prueba Cruzada / Despachar
                                        </button>
                                    <?php endif; ?>

                                    <?php if ($puedeCancelar): ?>
                                        <form method="POST" style="margin:0" onsubmit="return confirm('¿Cancelar esta solicitud de transfusión?')">
                                            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="accion" value="cancelar_solicitud">
                                            <input type="hidden" name="solicitud_id" value="<?= $s['id'] ?>">
                                            <button type="submit" class="btn-mini cancel">Cancelar</button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if (!$puedeProcesarDespacho && !$puedeCancelar): ?>
                                        <span style="color:#94a3b8; font-size:12px;">En Espera de Laboratorio</span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:#94a3b8; font-size:12px;">Completado</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<!-- MODAL: NUEVA SOLICITUD DE TRANSFUSIÓN (MÉDICO, RECEPCIÓN Y ADMIN) -->
<?php if ($puedeCrearSolicitud): ?>
<div class="modal-overlay" id="modalSolicitud">
    <div class="modal-card">
        <button type="button" class="modal-close" onclick="cerrarModalSolicitud()">✕</button>
        <h3 style="margin:0 0 16px; font-size:18px; color:#0f172a; font-weight:800;">Nueva Solicitud de Transfusión</h3>
        
        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="crear_solicitud">

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Nombre del Paciente *</label>
                    <input type="text" name="paciente_nombre" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                </div>
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">No. Expediente *</label>
                    <input type="text" name="paciente_expediente" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Cama / Piso / Área *</label>
                    <input type="text" name="cama_piso" placeholder="Ej. Quirófano 2 / Cama 402" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                </div>
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Grupo Sanguíneo Requerido *</label>
                    <select name="tipo_sangre" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                        <option value="">Seleccione...</option>
                        <option value="O+">O Positivo (O+)</option>
                        <option value="O-">O Negativo (O-)</option>
                        <option value="A+">A Positivo (A+)</option>
                        <option value="A-">A Negativo (A-)</option>
                        <option value="B+">B Positivo (B+)</option>
                        <option value="B-">B Negativo (B-)</option>
                        <option value="AB+">AB Positivo (AB+)</option>
                        <option value="AB-">AB Negativo (AB-)</option>
                    </select>
                </div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:12px;">
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Hemocomponente *</label>
                    <select name="hemocomponente" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                        <option value="Concentrado Eritrocitario">Concentrado Eritrocitario</option>
                        <option value="Plasma Fresco Congelado">Plasma Fresco Congelado</option>
                        <option value="Concentrado Plaquetario">Concentrado Plaquetario</option>
                        <option value="Sangre Total">Sangre Total</option>
                    </select>
                </div>
                <div>
                    <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Unidades Requeridas *</label>
                    <input type="number" name="unidades_solicitadas" value="1" min="1" max="10" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                </div>
            </div>

            <div style="margin-bottom:14px;">
                <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Prioridad *</label>
                <select name="prioridad" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                    <option value="Normal">Normal (Programada)</option>
                    <option value="Urgente">Urgente (En menos de 4 horas)</option>
                    <option value="Extrema Urgencia">Extrema Urgencia (Inmediata)</option>
                </select>
            </div>

            <div style="margin-bottom:18px;">
                <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Diagnóstico / Indicación Transfusional</label>
                <textarea name="diagnostico" rows="2" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" placeholder="Ej. Anemia severa postquirúrgica / Choque hipovolémico..."></textarea>
            </div>

            <button type="submit" class="btn-new-sol" style="width:100%; justify-content:center; padding:12px;">Registrar Solicitud</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- MODAL: PRUEBA CRUZADA Y DESPACHO (EXCLUSIVO QUÍMICO Y ADMIN) -->
<?php if ($puedeProcesarDespacho): ?>
<div class="modal-overlay" id="modalDespacho">
    <div class="modal-card">
        <button type="button" class="modal-close" onclick="cerrarModalDespacho()">✕</button>
        <h3 style="margin:0 0 12px; font-size:18px; color:#0f172a; font-weight:800;">Prueba Cruzada y Despacho</h3>
        
        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="despachar_unidad">
            <input type="hidden" name="solicitud_id" id="desp_solicitud_id" value="">

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:12px; margin-bottom:14px; font-size:13px; color:#334155;">
                <div><b>Folio:</b> <span id="desp_folio"></span></div>
                <div><b>Paciente:</b> <span id="desp_paciente"></span> (Exp: <span id="desp_expediente"></span>)</div>
                <div><b>Requerimiento:</b> <span id="desp_componente" style="color:#dc2626; font-weight:800;"></span> (<span id="desp_grupo"></span>)</div>
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Código de Bolsa / Lote Liberado *</label>
                <input type="text" name="bolsa_codigo" placeholder="Ej. SB-BOLSA-2026-00481" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Resultado de Prueba Cruzada *</label>
                <select name="resultado_compatibilidad" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" required>
                    <option value="compatible">COMPATIBLE (Autorizar Salida)</option>
                    <option value="incompatible">INCOMPATIBLE (Rechazar Salida)</option>
                </select>
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:12px; font-weight:800; color:#0f172a; margin-bottom:4px;">Observaciones Médicas / Inmunohematología</label>
                <textarea name="observaciones" rows="2" style="width:100%; border:1.5px solid #cbd5e1; border-radius:10px; padding:8px 12px; font-size:13px;" placeholder="Sin aglutinación observada en fases mayor y menor..."></textarea>
            </div>

            <button type="submit" class="btn-mini dispatch" style="width:100%; justify-content:center; padding:12px; font-size:13.5px;">
                Confirmar Prueba Cruzada y Despachar Bolsa
            </button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function abrirModalSolicitud() {
    var m = document.getElementById("modalSolicitud");
    if (m) m.style.display = "flex";
}
function cerrarModalSolicitud() {
    var m = document.getElementById("modalSolicitud");
    if (m) m.style.display = "none";
}

function abrirModalDespacho(data) {
    var m = document.getElementById("modalDespacho");
    if (!m) return;
    document.getElementById("desp_solicitud_id").value = data.id;
    document.getElementById("desp_folio").textContent = data.folio;
    document.getElementById("desp_paciente").textContent = data.paciente_nombre;
    document.getElementById("desp_expediente").textContent = data.paciente_expediente;
    document.getElementById("desp_componente").textContent = data.hemocomponente;
    document.getElementById("desp_grupo").textContent = data.tipo_sangre;
    m.style.display = "flex";
}
function cerrarModalDespacho() {
    var m = document.getElementById("modalDespacho");
    if (m) m.style.display = "none";
}
</script>

<?php require "layout/footer.php"; ?>