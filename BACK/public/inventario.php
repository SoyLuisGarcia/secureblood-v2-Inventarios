<?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = <?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = '';
$err = <?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = <?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = '';
$err = '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>GET['ok'] ?? '';
$err = '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>GET['err'] ?? '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>GET['ok'] ?? '';
$err = <?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = <?php
require_once __DIR__ . '/../config/folios_helper.php';
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$userId   = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$puedeOperarAlmacen = in_array($rolUser, ['admin', 'administrador', 'almacen'], true);
$filtroUnidad       = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : 0;
if (!$puedeOperarAlmacen && $rolUser !== 'consulta' && $unidadId > 0) {
    $filtroUnidad = $unidadId;
}

$msg = '';
$err = '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>GET['ok'] ?? '';
$err = '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>GET['err'] ?? '';

// Obtener ID de Almacén Central
$idCentral = (int)$db->query("SELECT id FROM unidades WHERE tipo='central' ORDER BY id ASC LIMIT 1")->fetchColumn();

// Procesar formularios POST (Entrada / Salida-Envío)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeOperarAlmacen) {
    $accion = $_POST['accion'] ?? '';
    try {
        if ($accion === 'entrada') {
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $numLote   = trim($_POST['numero_lote'] ?? '');
            $caducidad = !empty($_POST['fecha_caducidad']) ? $_POST['fecha_caducidad'] : null;
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Selecciona un insumo válido y una cantidad mayor a cero.");
            }
            if ($numLote === '') {
                $numLote = 'SN-' . date('Ymd');
            }

            $db->beginTransaction();

            // 1. Buscar o crear lote
            $stLote = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? AND numero_lote = ? LIMIT 1");
            $stLote->execute([$insumoId, $numLote]);
            $loteId = (int)$stLote->fetchColumn();
            if ($loteId <= 0) {
                $db->prepare("INSERT INTO insumo_lotes (insumo_id, numero_lote, fecha_caducidad) VALUES (?,?,?)")
                   ->execute([$insumoId, $numLote, $caducidad]);
                $loteId = (int)$db->lastInsertId();
            }

            // 2. Actualizar existencias en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if ($ex) {
                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantidad, $ex['id']]);
            } else {
                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?,?,?,?)")
                   ->execute([$idCentral, $insumoId, $loteId, $cantidad]);
            }

            // 3. Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'entrada', $cantidad, 'entrada_manual', $obs ?: ('Folio ' . generarFolioRaiz($db, 'ENT') . ': Entrada a Almacén Central'), $userId]);

            $db->commit();
            if (isset($folioEnvio) && function_exists('notificarEnvioConfirmado')) { try { notificarEnvioConfirmado($db, $folioEnvio, $unidadDestinoId ?? null); } catch (Exception $ne) {} }
            $msg = "Entrada registrada correctamente en Almacén Central (Lote: {$numLote}).";
        } elseif ($accion === 'envio') {
            $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
            $insumoId  = (int)($_POST['insumo_id'] ?? 0);
            $loteId    = (int)($_POST['lote_id'] ?? 0);
            $cantidad  = (int)($_POST['cantidad'] ?? 0);
            $obs       = trim($_POST['observaciones'] ?? '');

            if ($destinoId <= 0 || $insumoId <= 0 || $cantidad <= 0 || $idCentral <= 0) {
                throw new Exception("Completa todos los campos obligatorios del envío.");
            }

            $db->beginTransaction();

            // Validar stock disponible en Almacén Central
            $stEx = $db->prepare("SELECT id, cantidad FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1 FOR UPDATE");
            $stEx->execute([$idCentral, $insumoId, $loteId]);
            $ex = $stEx->fetch(PDO::FETCH_ASSOC);
            if (!$ex || (int)$ex['cantidad'] < $cantidad) {
                throw new Exception("Stock insuficiente en Almacén Central para el insumo/lote seleccionado.");
            }

            // Descontar de Almacén Central
            $db->prepare("UPDATE existencias SET cantidad = cantidad - ? WHERE id = ?")->execute([$cantidad, $ex['id']]);

            // Crear envío con folio
            $folio = 'ENV-' . date('Ymd-His');
            $db->prepare("INSERT INTO envios (folio, unidad_origen_id, unidad_destino_id, estado, usuario_id, observaciones) VALUES (?,?,?,'en_transito',?,?)")
               ->execute([$folio, $idCentral, $destinoId, $userId, $obs ?: null]);
            $envioId = (int)$db->lastInsertId();

            $db->prepare("INSERT INTO envio_detalles (envio_id, insumo_id, lote_id, cantidad_enviada) VALUES (?,?,?,?)")
               ->execute([$envioId, $insumoId, $loteId, $cantidad]);

            // Registrar en Kardex
            $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?,?,?,?,?,?,?,?,?)")
               ->execute([$idCentral, $insumoId, $loteId, 'envio', $cantidad, 'envio', $envioId, "Folio {$folio}: " . ($obs ?: 'Envío a unidad'), $userId]);

            $db->commit();
            if (function_exists('notificarEnvioConfirmado')) {
                try { notificarEnvioConfirmado($db, $folio, $destinoId ?? null); } catch (Exception $ne) {}
            }
            header("Location: inventario.php?ok=" . urlencode("Envío registrado con folio {$folio} (estado: En tránsito)."));
            exit;
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        $err = $e->getMessage();
    }
}

// Catálogos para selects y KPIs
$unidades = $db->query("SELECT id, codigo, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY tipo DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$insumos  = $db->query("SELECT id, clave, nombre, unidad_medida FROM insumos WHERE activo = 1 ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$lotes    = $db->query("SELECT l.id, l.insumo_id, l.numero_lote, l.fecha_caducidad, i.clave, i.nombre AS insumo_nombre, COALESCE(e.cantidad,0) AS stock FROM insumo_lotes l INNER JOIN insumos i ON i.id = l.insumo_id LEFT JOIN existencias e ON e.lote_id = l.id AND e.unidad_id = {$idCentral} WHERE COALESCE(e.cantidad,0) > 0 ORDER BY l.fecha_caducidad ASC")->fetchAll(PDO::FETCH_ASSOC);

$whereKpi = $filtroUnidad > 0 ? "AND e.unidad_id = " . (int)$filtroUnidad : "";
function sumarCategoria($db, $likeSql, $whereKpi) {
    try {
        return (int)$db->query("
            SELECT COALESCE(SUM(e.cantidad), 0)
            FROM existencias e
            INNER JOIN insumos i ON i.id = e.insumo_id
            WHERE i.activo = 1 {$whereKpi} AND ({$likeSql})
        ")->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$totContraste  = sumarCategoria($db, "i.categoria LIKE '%contraste%' OR i.nombre LIKE '%contraste%' OR i.nombre LIKE '%350mg%' OR i.nombre LIKE '%320mg%' OR i.nombre LIKE '%370mg%'", $whereKpi);
$totJeringas   = sumarCategoria($db, "i.categoria LIKE '%jeringa%' OR i.nombre LIKE '%jeringa%' OR i.nombre LIKE '%medrad%'", $whereKpi);
$totConectorY  = sumarCategoria($db, "i.nombre LIKE '%conector%y%' OR i.nombre LIKE '%c.y%' OR i.clave LIKE '%CY%'", $whereKpi);
$totConectorT  = sumarCategoria($db, "i.nombre LIKE '%conector%t%' OR i.nombre LIKE '%c.t%' OR i.clave LIKE '%CT%'", $whereKpi);
$totConectores = sumarCategoria($db, "i.categoria LIKE '%conector%' OR i.nombre LIKE '%conector%' OR i.clave LIKE '%CN-%'", $whereKpi);
$totGadolinio  = sumarCategoria($db, "i.categoria LIKE '%gadolin%' OR i.nombre LIKE '%gadolin%'", $whereKpi);

// Listado de existencias (FEFO)
$whereEx = $filtroUnidad > 0 ? "WHERE e.unidad_id = " . (int)$filtroUnidad : "";
$existencias = $db->query("
    SELECT u.nombre AS unidad, i.clave, i.nombre AS insumo, i.unidad_medida,
           l.numero_lote, l.fecha_caducidad, e.cantidad
    FROM existencias e
    INNER JOIN unidades u ON u.id = e.unidad_id
    INNER JOIN insumos i  ON i.id = e.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = e.lote_id
    {$whereEx}
    ORDER BY u.tipo DESC, l.fecha_caducidad ASC, i.nombre ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Kardex reciente
$whereMov = $filtroUnidad > 0 ? "WHERE m.unidad_id = " . (int)$filtroUnidad : "";
$kardex = $db->query("
    SELECT m.created_at, u.nombre AS unidad, i.nombre AS insumo, l.numero_lote,
           m.tipo, m.cantidad, m.observaciones
    FROM movimientos_inventario m
    INNER JOIN unidades u ON u.id = m.unidad_id
    INNER JOIN insumos i  ON i.id = m.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
    {$whereMov}
    ORDER BY m.id DESC
    LIMIT 25
")->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = "Inventario de Insumos ATR";
$pageSub   = "Control de existencias por lote, caducidad y Kardex auditable";
$active    = "inventario";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.inv-wrap { width: 96%; max-width: 1600px; margin: 0 auto 40px auto; }
.inv-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 22px; }
.inv-kpi { background: #fff; border-radius: 14px; padding: 18px 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); border-top: 4px solid #0284c7; }
.inv-kpi .n { font-size: 26px; font-weight: 800; color: #0f172a; }
.inv-kpi .l { font-size: 12px; color: #64748b; font-weight: 600; margin-top: 2px; }
.inv-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 22px; }
.btn-inv { border: none; border-radius: 10px; padding: 12px 20px; font-weight: 700; cursor: pointer; font-size: 14px; color: #fff; }
.btn-in  { background: #059669; }
.btn-out { background: #0284c7; }
.inv-card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 4px 16px rgba(15,23,42,.06); margin-bottom: 22px; overflow-x: auto; }
.inv-card h3 { margin: 0 0 14px 0; color: #0f3a8c; font-size: 16px; }
.inv-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.inv-table th { text-align: left; padding: 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
.inv-table td { padding: 10px; border-bottom: 1px solid #f1f5f9; }
.alert-ok  { background: #d1fae5; color: #065f46; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.alert-err { background: #fee2e2; color: #991b1b; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-weight: 600; }
.modal-bg { display: none; position: fixed; inset: 0; background: rgba(15,23,42,.55); z-index: 9999; align-items: center; justify-content: center; }
.modal-box { background: #fff; width: 92%; max-width: 480px; border-radius: 16px; overflow: hidden; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
.modal-hd { padding: 16px 20px; color: #fff; font-weight: 700; display: flex; justify-content: space-between; align-items: center; }
.modal-bd { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
.modal-bd label { font-size: 12.5px; font-weight: 700; color: #334155; }
.modal-bd input, .modal-bd select, .modal-bd textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
</style>

<div class="inv-wrap">
    <?php if ($msg): ?><div class="alert-ok"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-err"><?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="inv-kpis">
        <div class="inv-kpi" style="border-top-color:#0891b2;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totContraste ?></div>
                <div class="l">Medios de contraste</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0891b2;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0e7490;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totJeringas ?></div>
                <div class="l">Jeringas</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#ecfeff;color:#0e7490;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 2 4 4"/><path d="m17 7 3-3"/><path d="M19 9 8.7 19.3c-1 1-2.5 1-3.4 0l-.6-.6c-1-1-1-2.5 0-3.4L15 5"/><path d="m9 11 4 4"/><path d="m5 19-3 3"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#475569;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totConectores ?></div>
                <div class="l">Conectores</div>
                <div style="font-size:11.5px;color:#64748b;margin-top:3px;font-weight:600;">Y: <?= $totConectorY ?> &nbsp;·&nbsp; T: <?= $totConectorT ?></div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f1f5f9;color:#475569;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="18" r="3"/><circle cx="6" cy="6" r="3"/><path d="M13 6h3a2 2 0 0 1 2 2v7"/><line x1="6" y1="9" x2="6" y2="21"/></svg>
            </div>
        </div>

        <div class="inv-kpi" style="border-top-color:#0f766e;display:flex;justify-content:space-between;align-items:center;">
            <div>
                <div class="n"><?= $totGadolinio ?></div>
                <div class="l">Gadolinio</div>
            </div>
            <div style="width:42px;height:42px;border-radius:10px;background:#f0fdfa;color:#0f766e;display:flex;align-items:center;justify-content:center;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 3h6"/><path d="M10 3v6.2L4.2 19a2 2 0 0 0 1.7 3h12.2a2 2 0 0 0 1.7-3L14 9.2V3"/></svg>
            </div>
        </div>
    </div>

    <?php if ($puedeOperarAlmacen): ?>
    <div class="inv-actions">
        <button type="button" class="btn-inv btn-in" onclick="document.getElementById('mEntrada').style.display='flex'">+ Registrar Entrada de Insumos</button>
        <button type="button" class="btn-inv btn-out" onclick="document.getElementById('mEnvio').style.display='flex'">→ Registrar Salida / Envío a Unidad</button>
    </div>
    <?php endif; ?>

    <div class="inv-card">
        <h3>Existencias por Lote y Caducidad (FEFO)</h3>
        <?php if (empty($existencias)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas. Registra la primera entrada en Almacén Central.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Unidad</th>
                        <th>Clave</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Caducidad</th>
                        <th style="text-align:center;">Cantidad</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($existencias as $e): ?>
                    <tr>
                        <td><?= htmlspecialchars($e['unidad']) ?></td>
                        <td><strong><?= htmlspecialchars($e['clave']) ?></strong></td>
                        <td><?= htmlspecialchars($e['insumo']) ?></td>
                        <td><?= htmlspecialchars($e['numero_lote'] ?? 'N/A') ?></td>
                        <td><?= !empty($e['fecha_caducidad']) ? date('d/m/Y', strtotime($e['fecha_caducidad'])) : 'N/A' ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$e['cantidad'] ?> <small style="color:#64748b;"><?= htmlspecialchars($e['unidad_medida']) ?></small></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="inv-card">
        <h3>Kardex — Últimos Movimientos Registrados</h3>
        <?php if (empty($kardex)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay movimientos en el Kardex.</p>
        <?php else: ?>
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Unidad</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th style="text-align:center;">Cant.</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($kardex as $k): ?>
                    <tr>
                        <td><?= date('d/m/Y H:i', strtotime($k['created_at'])) ?></td>
                        <td><?= htmlspecialchars($k['unidad']) ?></td>
                        <td style="text-transform:uppercase;font-weight:700;color:#0f3a8c;"><?= htmlspecialchars($k['tipo']) ?></td>
                        <td><?= htmlspecialchars($k['insumo']) ?></td>
                        <td><?= htmlspecialchars($k['numero_lote'] ?? 'N/A') ?></td>
                        <td style="text-align:center;font-weight:700;"><?= (int)$k['cantidad'] ?></td>
                        <td><?= htmlspecialchars($k['observaciones'] ?? '') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeOperarAlmacen): ?>
<!-- MODAL ENTRADA -->
<div id="mEntrada" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#059669;">
            <span>Registrar Entrada de Insumos</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEntrada').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="entrada">
            <div>
                <label>Insumo / Presentación</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 15">
            </div>
            <div>
                <label>Número de Lote</label>
                <input type="text" name="numero_lote" placeholder="Ej. LOT-2026-01" value="<?= e($loteSugerido ?? ("LOT-" . date("Y") . "-001")) ?>">
            </div>
            <div>
                <label>Fecha de Caducidad</label>
                <input type="date" name="fecha_caducidad">
            </div>
            <div>
                <label>Observaciones</label>
                <textarea name="observaciones" rows="2" placeholder="Marca, proveedor, remisión..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-in">Confirmar Entrada</button>
        </form>
    </div>
</div>

<!-- MODAL ENVÍO -->
<div id="mEnvio" class="modal-bg">
    <div class="modal-box">
        <div class="modal-hd" style="background:#0284c7;">
            <span>Registrar Salida / Envío a Unidad</span>
            <span style="cursor:pointer;" onclick="document.getElementById('mEnvio').style.display='none'">✕</span>
        </div>
        <form method="POST" class="modal-bd">
            <input type="hidden" name="accion" value="envio">
            <div>
                <label>Unidad Hospitalaria Destino</label>
                <select name="unidad_destino_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($unidades as $u): if ($u['tipo'] === 'hospital'): ?>
                        <option value="<?= (int)$u['id'] ?>"><?= htmlspecialchars($u['codigo'] . ' - ' . $u['nombre']) ?></option>
                    <?php endif; endforeach; ?>
                </select>
            </div>
            <div>
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= htmlspecialchars($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Lote disponible en Almacén Central</label>
                <select name="lote_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($lotes as $l): ?>
                        <option value="<?= (int)$l['id'] ?>" data-insumo="<?= (int)$l['insumo_id'] ?>"><?= htmlspecialchars($l['clave'] . ' · ' . $l['insumo_nombre'] . ' — ' . $l['numero_lote']) ?> (Disp: <?= (int)$l['stock'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Cantidad a enviar</label>
                <input type="number" name="cantidad" min="1" required placeholder="Ej. 5">
            </div>
            <div>
                <label>Observaciones / Personal que entrega</label>
                <textarea name="observaciones" rows="2" placeholder="Ej. Envía Lic. Erika López, préstamo..."></textarea>
            </div>
            <button type="submit" class="btn-inv btn-out">Confirmar Envío (Generar Folio)</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
  const selInsumo = document.querySelector('select[name="insumo_id"]');
  const selLote   = document.querySelector('select[name="lote_id"]');
  if (!selInsumo || !selLote) return;

  const todasOpciones = Array.from(selLote.querySelectorAll('option')).filter(o => o.value !== '');

  function filtrarLotes() {
    const insumoId = selInsumo.value;
    selLote.innerHTML = '<option value="">Selecciona lote...</option>';
    const validas = todasOpciones.filter(o => !insumoId || o.getAttribute('data-insumo') === insumoId);
    validas.forEach(o => selLote.appendChild(o.cloneNode(true)));
    if (validas.length === 1) {
      selLote.value = validas[0].value;
    }
  }

  selInsumo.addEventListener('change', filtrarLotes);
});
</script>
<?php require_once __DIR__ . "/layout/footer.php"; ?>