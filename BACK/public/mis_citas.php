<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../config/citas_estados.php";
require_once "../config/whatsapp_bot.php";

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$uid = (int)$_SESSION['user']['id'];

$minC = (int)CITA_MIN_CONFIRMAR;
$hAs  = (int)CITA_HORAS_ASISTENCIA;
$hLim = (int)CITA_HORAS_LIMITE;

if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }

if (!function_exists('btnForm')) {
    function btnForm($accion, $id, $texto, $clase = '', $confirmar = '')
    {
        $on = $confirmar ? ' onsubmit="return confirm(\'' . $confirmar . '\')"' : '';
        return '<form method="post" style="display:inline"' . $on . '>'
             . '<input type="hidden" name="token" value="' . e($_SESSION['csrf']) . '">'
             . '<input type="hidden" name="id" value="' . (int)$id . '">'
             . '<input type="hidden" name="accion" value="' . $accion . '">'
             . '<button type="submit" class="bt ' . $clase . '">' . $texto . '</button></form> ';
    }
}

/* ---------- VERIFICAR SI TIENE UNA CITA ACTIVA ---------- */
$stCitaActiva = $db->prepare("SELECT COUNT(*) FROM citas WHERE user_id = ? AND estado IN ('pendiente', 'confirmada')");
$stCitaActiva->execute([$uid]);
$hasCitaActiva = $stCitaActiva->fetchColumn() > 0;

/* ---------- VERIFICAR BLOQUEOS ACTIVOS DEL DONANTE ---------- */
$stBloqueo = $db->prepare("SELECT * FROM diferimientos_donante 
                           WHERE user_id = ? 
                             AND (tipo_diferimiento = 'definitivo' OR (tipo_diferimiento = 'temporal' AND (fecha_desbloqueo IS NULL OR fecha_desbloqueo >= CURDATE())))
                           ORDER BY id DESC LIMIT 1");
$stBloqueo->execute([$uid]);
$bloqueoActivo = $stBloqueo->fetch(PDO::FETCH_ASSOC);

/* ---------- PETICIÃ“N AJAX BOT WHATSAPP ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'enviar_wa_bot') {
    header('Content-Type: application/json');
    $cid = (int)($_POST['id'] ?? 0);
    
    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        echo json_encode(['success' => false, 'error' => 'Token de seguridad invÃ¡lido.']);
        exit;
    }

    $stC = $db->prepare("SELECT c.*, u.nombre, u.curp, u.telefono FROM citas c JOIN users u ON c.user_id = u.id WHERE c.id = ? AND c.user_id = ?");
    $stC->execute([$cid, $uid]);
    $cData = $stC->fetch(PDO::FETCH_ASSOC);

    if (!$cData) {
        echo json_encode(['success' => false, 'error' => 'Cita no encontrada.']);
        exit;
    }

    if (empty($cData['telefono'])) {
        echo json_encode(['success' => false, 'error' => 'No tienes nÃºmero telefÃ³nico registrado en tu perfil.']);
        exit;
    }

    $folioFormatted = "SB-CIT-" . str_pad($cData['id'], 6, "0", STR_PAD_LEFT);

    $txtMsg = "*PASE DIGITAL DE CITA - SECUREBLOOD*\n\n"
             . "Hola " . $cData['nombre'] . ", tu cita quedÃ³ agendada:\n\n"
             . "*Folio:* " . $folioFormatted . "\n"
             . "*Fecha:* " . date('d/m/Y', strtotime($cData['fecha'])) . "\n"
             . "*Hora:* " . substr($cData['hora'], 0, 5) . " hrs\n"
             . "*Sede:* " . ($cData['sede'] ?: 'Hospital General') . "\n"
             . "*Tipo:* " . ($cData['tipo_donacion'] ?: 'Sangre Total') . "\n\n"
             . "*REQUISITOS OBLIGATORIOS PARA TU DONACIÃ“N:*\n"
             . "- Presentar identificaciÃ³n oficial vigente con fotografÃ­a original (INE, Pasaporte, CÃ©dula Profesional).\n"
             . "- Ayuno mÃ­nimo de 4 horas (evita grasas por 24 hrs. Puedes consumir agua, jugo, cafÃ© sin leche o fruta antes de donar).\n"
             . "- Haber dormido al menos 6 horas la noche anterior.\n"
             . "- Sentirte bien de salud (sin gripa, tos, dolor de garganta ni estÃ³mago).\n"
             . "- No estar tomando antibiÃ³ticos ni analgÃ©sicos en los Ãºltimos 5 dÃ­as.\n\n"
             . "*Confirma tu cita ingresando al siguiente enlace:*\n"
             . "https://secureblood-v2-inventarios-production.up.railway.app/BACK/public/mis_citas.php\n\n"
             . "Presenta este cÃ³digo QR al llegar a la recepciÃ³n del hospital.";

    session_write_close();
    $qrTexto = "SECUREBLOOD|FOLIO:" . $folioFormatted . "|CURP:" . ($cData['curp'] ?: 'NA') . "|FECHA:" . $cData['fecha'] . "|HORA:" . $cData['hora'];
    $res = enviarWhatsAppAutomatico($cData['telefono'], $txtMsg, $qrTexto);

    if ($res && isset($res['status']) && $res['status'] === 'success') {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $res['message'] ?? 'Error al conectar con el servidor bot de mensajerÃ­a.']);
    }
    exit;
}

// Consultar expediente del usuario
$stU = $db->prepare("SELECT nombre, correo, telefono, curp, tipo_sanguineo, recibir_whatsapp, fecha_consentimiento FROM users WHERE id = ?");
$stU->execute([$uid]);
$uData = $stU->fetch(PDO::FETCH_ASSOC) ?: [];

$uNombre   = $uData['nombre'] ?? 'Donante';
$uCorreo   = $uData['correo'] ?? '';
$uTelefono = $uData['telefono'] ?? '';
$uTipo     = $uData['tipo_sanguineo'] ?? 'No asignado';
$uCurp     = $uData['curp'] ?? '';

citas_actualizar_estados($db);

/* ---------- PETICIONES POST TRADICIONALES ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';
    $cid    = (int)($_POST['id'] ?? 0);

    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        $_SESSION['flash'] = ['err', 'SesiÃ³n de seguridad expirada.'];
    } elseif ($accion === 'confirmar') {
        $st = $db->prepare("UPDATE citas SET estado = 'confirmada', confirmada_en = NOW() WHERE id = ? AND user_id = ? AND estado = 'pendiente'");
        $st->execute([$cid, $uid]);
        $_SESSION['flash'] = ['ok', 'Tu cita fue confirmada.'];
    } elseif ($accion === 'cancelar') {
        $st = $db->prepare("UPDATE citas SET estado = 'cancelada', cancelada_en = NOW(), motivo_cancelacion = 'Cancelada por usuario' WHERE id = ? AND user_id = ?");
        $st->execute([$cid, $uid]);
        $_SESSION['flash'] = ['ok', 'La cita fue cancelada.'];
    }
    header("Location: mis_citas.php");
    exit;
}

/* ---------- CARGAR HISTORIAL DE CITAS ---------- */
$st = $db->prepare("SELECT c.*, TIMESTAMPDIFF(SECOND, NOW(), TIMESTAMP(c.fecha, c.hora)) AS seg_para_cita FROM citas c WHERE c.user_id = ? ORDER BY c.fecha DESC, c.hora DESC");
$st->execute([$uid]);
$citas = $st->fetchAll(PDO::FETCH_ASSOC);

// Guardar estados actuales para el monitor en tiempo real
$ultimaCita = $citas[0] ?? null;
$estadoActual = (string)($ultimaCita['estado'] ?? '');
$asistenciaActual = (int)($ultimaCita['asistencia'] ?? 0);
$totalCitasCount = count($citas);

// LIMPIAR VARIABLES DE SESIÃ“N QUE PROVOCABAN REFRESCADO EN BUCLE
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$citaRecienAgendadaId = $_SESSION['cita_recien_agendada_id'] ?? null;
unset($_SESSION['cita_recien_agendada_id']);

$pageTitle = "Mis citas";
$active    = "citas";
require "layout/header_user.php";
?>

<style>
.head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 24px; }
.head h1 { font-size: 30px; font-weight: 800; }
.head p { color: var(--muted); font-size: 15.5px; }

.banner-bloqueo-definitivo {
    background: #fef2f2;
    border: 2px solid #fca5a5;
    border-radius: 20px;
    padding: 24px 28px;
    margin-bottom: 28px;
    text-align: center;
    box-shadow: 0 10px 25px rgba(220,38,38,0.08);
}
.banner-bloqueo-definitivo h3 { color: #991b1b; font-size: 20px; font-weight: 800; margin: 0 0 8px; }
.banner-bloqueo-definitivo p { color: #7f1d1d; font-size: 15px; margin: 0; line-height: 1.5; }

.banner-bloqueo-temporal {
    background: #fff7ed;
    border: 2px solid #fdba74;
    border-radius: 20px;
    padding: 24px 28px;
    margin-bottom: 28px;
    box-shadow: 0 10px 25px rgba(234,88,12,0.08);
}
.banner-bloqueo-temporal h3 { color: #9a3412; font-size: 20px; font-weight: 800; margin: 0 0 8px; text-align: center; }
.banner-bloqueo-temporal p { color: #7c2d12; font-size: 15.5px; margin: 0; line-height: 1.5; }

.tw { overflow-x: auto; margin-top: 14px; }
.tb { width: 100%; border-collapse: collapse; font-size: 15px; }
.tb th { text-align: left; padding: 14px 16px; font-size: 12px; color: var(--muted); text-transform: uppercase; background: #f8fafc; font-weight: 800; }
.tb td { padding: 16px 16px; border-top: 1px solid #f1f5f9; color: #334155; font-weight: 600; }

.action-buttons-group { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }

.bt { border: none; cursor: pointer; padding: 10px 18px; border-radius: 12px; font-size: 14px; font-weight: 800; display: inline-flex; align-items: center; gap: 8px; transition: all .2s; }
.bt.qr { background: #0284c7; color: #fff; }
.bt.qr:hover { background: #0369a1; }
.bt.wa { background: #16a34a; color: #fff; }
.bt.wa:hover { background: #15803d; }
.bt.wa-success { background: #059669 !important; color: #fff !important; }

.senior-guide-box {
    background: #f0f9ff;
    border: 2px solid #bae6fd;
    border-radius: 16px;
    padding: 16px 20px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 16px;
}

.qr-modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15,23,42,.65); backdrop-filter: blur(5px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.qr-modal-card { background: #fff; border-radius: 28px; max-width: 440px; width: 100%; padding: 28px; text-align: center; position: relative; }
.qr-modal-close { position: absolute; top: 16px; right: 16px; width: 36px; height: 36px; border-radius: 50%; background: #f1f5f9; border: none; cursor: pointer; font-weight: 800; }
</style>

<div class="head">
    <div>
        <h1>Historial de Citas</h1>
        <p>Consulta el estatus de tus citas o genera tu pase digital QR para ventanilla.</p>
    </div>
    
    <?php if (!$bloqueoActivo && !$hasCitaActiva): ?>
        <a href="agendar.php" class="btn-r">Agendar nueva cita</a>
    <?php endif; ?>
</div>

<?php if ($flash): ?><div class="alert <?= e($flash[0]) ?>" style="margin-bottom:20px"><?= e($flash[1]) ?></div><?php endif; ?>

<!-- GUÃA VISUAL -->
<?php if ($citas): ?>
<div class="senior-guide-box">
    <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2.5" style="flex-shrink:0;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
    <div>
        <strong style="font-size:16px; color:#0369a1; display:block; margin-bottom:2px;">Â¿CÃ³mo usar tus pases de cita?</strong>
        <span style="font-size:14.5px; color:#0c4a6e; font-weight:600;">
            Presiona <b>Ver / Imprimir Pase</b> para mostrar el cÃ³digo en la recepciÃ³n o imprimirlo. Presiona <b>Enviar a mi WhatsApp</b> para recibir la confirmaciÃ³n y requisitos directamente en tu celular.
        </span>
    </div>
</div>
<?php endif; ?>

<!-- BANNERS DINÃMICOS DE DIFERIMIENTO -->
<?php if ($bloqueoActivo && $bloqueoActivo['tipo_diferimiento'] === 'definitivo'): ?>
    <div class="banner-bloqueo-definitivo">
        <div style="display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:8px;">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#991b1b" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
            <h3>PERFIL NO APTO PARA DONACIÃ“N DE SANGRE</h3>
        </div>
        <p>
            Estimado donante, segÃºn los registros de valoraciÃ³n mÃ©dica de tu expediente, tu perfil cuenta con un <b>Rechazo Definitivo</b> por criterio clÃ­nico normativo.<br>
            <b>Por seguridad de la red hospitalaria no es posible agendar nuevas citas para donaciÃ³n.</b>
        </p>
    </div>
<?php elseif ($bloqueoActivo && $bloqueoActivo['tipo_diferimiento'] === 'temporal'): 
    $diasFaltantes = (int)ceil((strtotime($bloqueoActivo['fecha_desbloqueo']) - time()) / 86400);
    if ($diasFaltantes < 1) $diasFaltantes = 1;
?>
    <div class="banner-bloqueo-temporal">
        <div style="display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:10px;">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#ea580c" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <h3>PERIODO DE DIFERIMIENTO TEMPORAL EN CURSO</h3>
        </div>
        <div style="text-align:center;">
            <p style="margin-bottom:10px;">
                <?= e($bloqueoActivo['motivo'] ?: 'Cuentas con un periodo de recuperaciÃ³n por donaciÃ³n reciente.') ?><br>
                <?php if (!empty($bloqueoActivo['institucion_donacion'])): ?>
                    <span><b>InstituciÃ³n registrada:</b> <?= e($bloqueoActivo['institucion_donacion']) ?> (<?= e($bloqueoActivo['ciudad_donacion'] ?? '') ?>, <?= e($bloqueoActivo['estado_donacion'] ?? '') ?>)</span><br>
                <?php endif; ?>
                <b>Te faltan <span style="font-size:22px; color:#c1121f; font-weight:800;"><?= $diasFaltantes ?> dÃ­a(s)</span> para poder realizar tu prÃ³xima donaciÃ³n.</b>
            </p>
            <p>
                <b>PodrÃ¡s agendar tu cita a partir del:</b> 
                <span style="font-size: 18px; font-weight: 800; color: #c1121f; text-decoration: underline;">
                    <?= date('d/m/Y', strtotime($bloqueoActivo['fecha_desbloqueo'])) ?>
                </span>
            </p>
        </div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom:22px">
    <h2>Mis Citas Agendadas</h2>

    <?php if (!$citas): ?>
        <div style="text-align:center;padding:40px;color:var(--muted)">
            AÃºn no tienes citas registradas.<br><br>
            <?php if (!$bloqueoActivo && !$hasCitaActiva): ?>
                <a href="agendar.php" class="btn-r">Agendar mi primera cita</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <div class="tw">
    <table class="tb">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Hora</th>
                <th>Tipo de DonaciÃ³n</th>
                <th>Sede Hospitalaria</th>
                <th>Estatus</th>
                <th>Opciones y Pase Digital</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($citas as $cita):
            $est = strtolower($cita['estado'] ?? '');
            $cls = ['pendiente' => 'b-warn', 'confirmada' => 'b-ok', 'cancelada' => 'b-bad'][$est] ?? 'b-info';
            $folioFormatted = "SB-CIT-" . str_pad($cita['id'], 6, "0", STR_PAD_LEFT);

            $qrDataObj = [
                'id'      => $cita['id'],
                'folio'   => $folioFormatted,
                'donante' => $uNombre,
                'curp'    => $uCurp ?: 'No registrada',
                'fecha'   => date('d/m/Y', strtotime($cita['fecha'])),
                'hora'    => substr($cita['hora'], 0, 5) . ' hrs',
                'sede'    => $cita['sede'] ?: 'Hospital General',
                'tipo'    => $cita['tipo_donacion'] ?: 'Sangre Total',
                'rawQr'   => "SECUREBLOOD|FOLIO:" . $folioFormatted . "|CURP:" . ($uCurp ?: 'NA') . "|FECHA:" . $cita['fecha'] . "|HORA:" . $cita['hora']
            ];
        ?>
            <tr>
                <td><?= !empty($cita['fecha']) ? e(date('d/m/Y', strtotime($cita['fecha']))) : 'â€”' ?></td>
                <td><?= !empty($cita['hora']) ? e(substr($cita['hora'], 0, 5)) : 'â€”' ?></td>
                <td><?= e($cita['tipo_donacion'] ?? 'Sangre Total') ?></td>
                <td><?= e($cita['sede'] ?? 'Hospital General') ?></td>
                <td><span class="badge <?= $cls ?>"><?= e(ucfirst($cita['estado'] ?? '')) ?></span></td>
                <td>
                    <?php if ($est !== 'cancelada'): ?>
                        <div class="action-buttons-group">
                            <button type="button" class="bt qr" onclick='abrirPaseQR(<?= json_encode($qrDataObj) ?>)' title="Ver pase digital para mostrar o imprimir">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                                Ver / Imprimir Pase
                            </button>

                            <button type="button" class="bt wa" onclick="enviarPasePorWhatsApp(<?= $cita['id'] ?>, this)" title="Enviar pase y requisitos a tu celular">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                                Enviar a mi WhatsApp
                            </button>
                        </div>
                    <?php else: ?>
                        <span style="color:#94a3b8;font-size:13px;font-weight:700">Cita Cancelada</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- VENTANA MODAL PASE QR -->
<div class="qr-modal-overlay" id="qrModal">
    <div class="qr-modal-card">
        <button type="button" class="qr-modal-close" onclick="cerrarPaseQR()">âœ•</button>
        <h2 style="font-size:22px; font-weight:800; color:#0f172a; margin-bottom:6px;">Pase Digital de Cita</h2>
        <p style="font-size:14px; color:#475569;">Muestra este cÃ³digo al llegar a la recepciÃ³n del hospital</p>
        <div style="background:#f8fafc;padding:20px;border-radius:18px;margin:16px 0; border:2px solid #e2e8f0;">
            <img id="qrImage" src="" alt="CÃ³digo QR" style="width:190px;height:190px">
            <div id="qrFolioTxt" style="font-family:monospace;font-size:17px;font-weight:800;color:#c1121f;margin-top:10px"></div>
        </div>
        <div style="text-align:left;font-size:14px;margin-bottom:20px; color:#334155; line-height:1.6;">
            <div><b>Donante:</b> <span id="qrDonanteTxt"></span></div>
            <div><b>Fecha y Hora:</b> <span id="qrFechaHoraTxt"></span></div>
            <div><b>Sede Hospitalaria:</b> <span id="qrSedeTxt"></span></div>
        </div>
        <button type="button" class="btn-r" style="width:100%; font-size:16px; padding:14px;" onclick="window.print()">
            Imprimir este Pase en Papel
        </button>
    </div>
</div>

<script>
var csrfToken = <?= json_encode($_SESSION['csrf']) ?>;
var localEstadoActual = <?= json_encode($estadoActual) ?>;
var localAsistenciaActual = <?= json_encode($asistenciaActual) ?>;
var localTotalCitas = <?= json_encode($totalCitasCount) ?>;

// MONITOR EN SEGUNDO PLANO ESTRICTO (PREVIENE RECARGAS EN BUCLE)
setInterval(function() {
    fetch('api/check_status.php')
        .then(response => response.json())
        .then(data => {
            if (data && data.status === 'success') {
                var servEstado = (data.estado !== undefined && data.estado !== null) ? String(data.estado) : '';
                var servAsistencia = (data.asistencia !== undefined && data.asistencia !== null) ? Number(data.asistencia) : 0;

                if (servEstado !== String(localEstadoActual) || servAsistencia !== Number(localAsistenciaActual)) {
                    location.reload();
                }
            }
        })
        .catch(err => console.error("SincronizaciÃ³n en segundo plano...", err));
}, 8000);

function enviarPasePorWhatsApp(citaId, btnElement) {
    var originalHTML = btnElement.innerHTML;
    btnElement.innerHTML = "Enviando al celular...";
    btnElement.disabled = true;

    var formData = new FormData();
    formData.append("accion", "enviar_wa_bot");
    formData.append("id", citaId);
    formData.append("token", csrfToken);

    fetch("mis_citas.php", { method: "POST", body: formData })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            btnElement.classList.add("wa-success");
            btnElement.innerHTML = "Enviado a tu celular";
            alert("El Pase Digital con el cÃ³digo QR fue enviado correctamente a tu WhatsApp.");
        } else {
            alert("AtenciÃ³n: " + (data.error || "No se pudo enviar el mensaje en este momento."));
            btnElement.innerHTML = originalHTML;
        }
    })
    .catch(() => {
        alert("Error de conexiÃ³n al intentar enviar por WhatsApp.");
        btnElement.innerHTML = originalHTML;
    })
    .finally(() => btnElement.disabled = false);
}

function abrirPaseQR(data) {
    document.getElementById("qrFolioTxt").textContent = "FOLIO: " + data.folio;
    document.getElementById("qrDonanteTxt").textContent = data.donante;
    document.getElementById("qrFechaHoraTxt").textContent = data.fecha + " - " + data.hora;
    document.getElementById("qrSedeTxt").textContent = data.sede;
    document.getElementById("qrImage").src = "https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=" + encodeURIComponent(data.rawQr);
    document.getElementById("qrModal").style.display = "flex";
}

function cerrarPaseQR() { document.getElementById("qrModal").style.display = "none"; }
</script>

<?php require "layout/footer_user.php"; ?>