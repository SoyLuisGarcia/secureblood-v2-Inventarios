<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk  = <?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk = '';
$msgErr = <?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk  = <?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
GET['ok'] ?? '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
GET['err'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
GET['ok'] ?? '';
$msgErr = <?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk  = <?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId    = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual    = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
GET['ok'] ?? '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
GET['err'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    // 1. Crear solicitud con múltiples insumos (solo unidades)
    if ($accion === 'crear_solicitud') {
        $unidadId   = $unidadSesion > 0 ? $unidadSesion : (int)($_POST['unidad_id'] ?? 0);
        $insumosArr = $_POST['insumo_id'] ?? [];
        $cantsArr   = $_POST['cantidad'] ?? [];
        $obs        = trim($_POST['observaciones'] ?? '');

        $items = [];
        for ($i = 0; $i < count($insumosArr); $i++) {
            $iid = (int)($insumosArr[$i] ?? 0);
            $cnt = max(0, (int)($cantsArr[$i] ?? 0));
            if ($iid > 0 && $cnt > 0) {
                $items[] = ['insumo_id' => $iid, 'cantidad' => $cnt];
            }
        }

        if ($unidadId <= 0 || empty($items)) {
            $msgErr = 'Selecciona tu unidad y agrega al menos un insumo con cantidad mayor a 0.';
        } else {
            try {
                $folioSol = generarFolioRaiz($db, 'SOL');
                $db->beginTransaction();

                $st = $db->prepare("
                    INSERT INTO solicitudes (folio, unidad_solicitante_id, usuario_id, estado, observaciones)
                    VALUES (?, ?, ?, 'pendiente', ?)
                ");
                $st->execute([$folioSol, $unidadId, $usuarioId ?: null, $obs]);
                $solId = (int)$db->lastInsertId();

                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                foreach ($items as $it) {
                    try {
                        $stDet->execute([$solId, $it['insumo_id'], $it['cantidad']]);
                    } catch (Exception $eDet) {
                        // Si solicitud_detalles tiene otro esquema, continuamos sin romper la cabecera
                    }
                }

                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} con " . count($items) . " insumo(s) pendiente de revisión.");
                    } catch (\Throwable $ne) {}
                }

                header("Location: solicitudes.php?ok=" . urlencode("Solicitud {$folioSol} enviada a Almacén (" . count($items) . " insumo(s))."));
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) $db->rollBack();
                $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
            }
        }
    }

    // 2. Aprobar / Rechazar / Pasar a Envío (solo Almacén / Admin)
    if ($esAlmacenOAdmin && in_array($accion, ['aprobar', 'rechazar', 'enviar'], true)) {
        $solId = (int)($_POST['solicitud_id'] ?? 0);
        if ($solId > 0) {
            try {
                $stGet = $db->prepare("SELECT id, folio, unidad_solicitante_id FROM solicitudes WHERE id = ? LIMIT 1");
                $stGet->execute([$solId]);
                $solRow = $stGet->fetch(PDO::FETCH_ASSOC);

                if ($solRow) {
                    $nuevoEstado = $accion === 'aprobar' ? 'autorizada' : ($accion === 'rechazar' ? 'rechazada' : 'en_envio');
                    $stUpd = $db->prepare("UPDATE solicitudes SET estado = ? WHERE id = ?");
                    $stUpd->execute([$nuevoEstado, $solId]);

                    $folio = $solRow['folio'];
                    if (function_exists('crearNotificacion')) {
                        try {
                            $txt = $accion === 'aprobar'
                                ? "Tu solicitud {$folio} fue aprobada y está lista para surtirse."
                                : ($accion === 'rechazar'
                                    ? "Tu solicitud {$folio} fue rechazada por Almacén."
                                    : "Tu solicitud {$folio} está en proceso de envío.");
                            crearNotificacion($db, 'unidad', $txt, (int)$solRow['unidad_solicitante_id']);
                        } catch (\Throwable $ne) {}
                    }

                    if ($accion === 'enviar') {
                        $raiz = extraerRaizFolio((string)$folio);
                        header("Location: envios.php?folio=" . urlencode($raiz));
                        exit;
                    }

                    $msgOk = "Solicitud {$folio} actualizada a: " . strtoupper(str_replace('_', ' ', $nuevoEstado)) . ".";
                }
            } catch (Exception $e) {
                $msgErr = 'Error al actualizar estado: ' . $e->getMessage();
            }
        }
    }
}

$unidades = [];
$insumos = [];
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$solicitudes = [];
$detallesPorSol = [];
$cntPend = 0; $cntAut = 0; $cntEnv = 0;

try {
    $sql = "
        SELECT s.*, u.nombre AS unidad_nombre
        FROM solicitudes s
        LEFT JOIN unidades u ON u.id = s.unidad_solicitante_id
    ";
    $params = [];
    if (!$esAlmacenOAdmin && $unidadSesion > 0) {
        $sql .= " WHERE s.unidad_solicitante_id = ?";
        $params[] = $unidadSesion;
    }
    $sql .= " ORDER BY s.id DESC LIMIT 100";

    $stList = $db->prepare($sql);
    $stList->execute($params);
    $solicitudes = $stList->fetchAll(PDO::FETCH_ASSOC);

    foreach ($solicitudes as $r) {
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') $cntPend++;
        elseif ($est === 'autorizada') $cntAut++;
        elseif (in_array($est, ['en_envio', 'parcial', 'surtida'], true)) $cntEnv++;
    }

    // Cargar detalles si existe la tabla solicitud_detalles
    try {
        $ids = array_column($solicitudes, 'id');
        if (!empty($ids)) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stD = $db->prepare("
                SELECT d.solicitud_id, d.cantidad_solicitada, i.clave, i.nombre, i.unidad_medida
                FROM solicitud_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                WHERE d.solicitud_id IN ($in)
            ");
            $stD->execute($ids);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $detallesPorSol[(int)$d['solicitud_id']][] = $d;
            }
        }
    } catch (Exception $eDet) {}
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar solicitudes: ' . $e->getMessage());
}

$pageTitle = $esAlmacenOAdmin ? "Bandeja de Solicitudes" : "Mis Solicitudes de Insumos";
$pageSub   = $esAlmacenOAdmin
    ? "Revisión, aprobación y envío de peticiones de las unidades"
    : "Solicita múltiples insumos con un solo folio SOL-XXX-AAAA";
$active    = "solicitudes";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.sol-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px;margin-bottom:18px}
.sol-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;display:flex;align-items:center;gap:14px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-kpi-num{font-size:24px;font-weight:700;color:#0f172a;line-height:1.1}
.sol-kpi-lbl{font-size:12px;color:#64748b;text-transform:uppercase;letter-spacing:.3px;margin-top:2px}
.sol-ic{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sol-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.sol-btn{display:inline-flex;align-items:center;gap:6px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-btn-sm{padding:6px 10px;font-size:12px;border-radius:8px;border:none;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:4px}
.sol-btn-ok{background:#16a34a;color:#fff}
.sol-btn-no{background:#dc2626;color:#fff}
.sol-btn-env{background:#0284c7;color:#fff}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:top}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.st-pendiente{background:#fef3c7;color:#92400e}
.st-autorizada{background:#e0f2fe;color:#0369a1}
.st-en_envio,.st-parcial{background:#ede9fe;color:#6d28d9}
.st-surtida{background:#dcfce7;color:#166534}
.st-rechazada,.st-cancelada{background:#fee2e2;color:#991b1b}
.sol-det-list{margin:0;padding-left:16px;font-size:12.5px;color:#334155}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:560px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px;max-height:80vh;overflow-y:auto}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
.sol-item-row{display:grid;grid-template-columns:1fr 90px 36px;gap:8px;margin-bottom:8px;align-items:center}
.sol-rm-btn{width:34px;height:34px;border:1px solid #fecaca;background:#fef2f2;color:#dc2626;border-radius:8px;cursor:pointer;font-weight:700}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPend ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAut ?></div><div class="sol-kpi-lbl">Aprobadas</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntEnv ?></div><div class="sol-kpi-lbl">En envío / surtidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">
        <?php if ($esAlmacenOAdmin): ?>
            Aprueba o rechaza las solicitudes recibidas de las unidades y pásalas a distribución con su mismo folio.
        <?php else: ?>
            Pide varios insumos en un solo folio <strong>SOL-XXX-<?= date('Y') ?></strong>.
        <?php endif; ?>
    </div>
    <button type="button" class="sol-btn" onclick="document.getElementById('modalSol').classList.add('open')">
        + Nueva solicitud
    </button>
</div>

<div class="sol-card">
    <?php if (empty($solicitudes)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay solicitudes registradas.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="sol-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad</th>
                        <th>Insumos solicitados</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $sid   = (int)$s['id'];
                        $est   = strtolower((string)($s['estado'] ?? 'pendiente'));
                        $raiz  = extraerRaizFolio((string)$s['folio']);
                        $dets  = $detallesPorSol[$sid] ?? [];
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td>
                                <?php if (!empty($dets)): ?>
                                    <ul class="sol-det-list">
                                        <?php foreach ($dets as $d): ?>
                                            <li><?= e(($d['nombre'] ?? $d['clave'] ?? 'Insumo')) ?>: <strong><?= (int)$d['cantidad_solicitada'] ?></strong></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php else: ?>
                                    <span style="color:#64748b;font-size:12.5px;"><?= e($s['observaciones'] ?: '—') ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12.5px;color:#475569;"><?= e($s['created_at'] ?? $s['fecha'] ?? '—') ?></td>
                            <td><span class="sol-badge st-<?= e($est) ?>"><?= e(ucfirst(str_replace('_', ' ', $est))) ?></span></td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;">
                                    <?php if ($esAlmacenOAdmin && $est === 'pendiente'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="aprobar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-ok">Aprobar</button>
                                        </form>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="rechazar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-no">Rechazar</button>
                                        </form>
                                    <?php elseif ($esAlmacenOAdmin && $est === 'autorizada'): ?>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="enviar">
                                            <input type="hidden" name="solicitud_id" value="<?= $sid ?>">
                                            <button type="submit" class="sol-btn-sm sol-btn-env">Enviar</button>
                                        </form>
                                    <?php endif; ?>
                                    <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12px;">Trazabilidad</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>


<div class="sol-modal-bg" id="modalSol">
    <div class="sol-modal">
        <div class="sol-modal-hd">
            <span>Nueva Solicitud de Insumos</span>
            <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <form method="POST" class="sol-modal-bd">
            <input type="hidden" name="accion" value="crear_solicitud">
            <?php if ($unidadSesion <= 0): ?>
                <div class="sol-field">
                    <label>Unidad Hospitalaria</label>
                    <select name="unidad_id" required>
                        <option value="">Selecciona...</option>
                        <?php foreach ($unidades as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="sol-field">
                <label>Insumos solicitados</label>
                <div id="listaInsumosSol">
                    <div class="sol-item-row">
                        <select name="insumo_id[]" required>
                            <option value="">Selecciona insumo...</option>
                            <?php foreach ($insumos as $in): ?>
                                <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="cantidad[]" min="1" value="1" required>
                        <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>
                    </div>
                </div>
                <button type="button" onclick="agregarFila()" style="margin-top:6px;background:#ecfeff;color:#0e7490;border:1px solid #a5f3fc;border-radius:8px;padding:6px 12px;font-size:12.5px;font-weight:600;cursor:pointer;">
                    + Agregar otro insumo
                </button>
            </div>

            <div class="sol-field">
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Urgencia, turno, área..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" onclick="document.getElementById('modalSol').classList.remove('open')" style="background:#f1f5f9;color:#334155;border:none;border-radius:9px;padding:9px 14px;font-weight:600;cursor:pointer;">Cancelar</button>
                <button type="submit" class="sol-btn">Generar Solicitud (SOL)</button>
            </div>
        </form>
    </div>
</div>

<script>
const tplOpciones = `<?= implode('', array_map(fn($in) => '<option value="' . (int)$in['id'] . '">' . e($in['clave'] . ' - ' . $in['nombre']) . '</option>', $insumos)) ?>`;
function agregarFila() {
    const cont = document.getElementById('listaInsumosSol');
    const div = document.createElement('div');
    div.className = 'sol-item-row';
    div.innerHTML = `<select name="insumo_id[]" required><option value="">Selecciona insumo...</option>${tplOpciones}</select>
                     <input type="number" name="cantidad[]" min="1" value="1" required>
                     <button type="button" class="sol-rm-btn" onclick="quitarFila(this)" title="Quitar">&times;</button>`;
    cont.appendChild(div);
}
function quitarFila(btn) {
    const cont = document.getElementById('listaInsumosSol');
    if (cont.children.length > 1) btn.parentElement.remove();
}
</script>


<?php require_once __DIR__ . "/layout/footer.php"; ?>
