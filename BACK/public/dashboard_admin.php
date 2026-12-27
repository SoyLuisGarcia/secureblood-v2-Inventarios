<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$unidadId = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$pageTitle = "Dashboard";
$pageSub   = "Almacén e inventario de unidades";
$active    = "Dashboard";

function contar($db, $sql, $params = [])
{
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        return (int)$st->fetchColumn();
    } catch (Exception $e) {
        return 0;
    }
}

$esGlobal = in_array($rolUser, ['admin', 'administrador', 'almacen', 'consulta'], true);

$stockCentral     = $esGlobal
    ? contar($db, "SELECT COALESCE(SUM(e.cantidad),0) FROM existencias e INNER JOIN unidades u ON u.id = e.unidad_id WHERE u.tipo = 'central'")
    : contar($db, "SELECT COALESCE(SUM(e.cantidad),0) FROM existencias e WHERE e.unidad_id = ?", [$unidadId]);
$solPendientes    = $esGlobal
    ? contar($db, "SELECT COUNT(*) FROM solicitudes WHERE estado = 'pendiente'")
    : contar($db, "SELECT COUNT(*) FROM solicitudes WHERE estado = 'pendiente' AND unidad_solicitante_id = ?", [$unidadId]);
$alertasStockBajo = $esGlobal
    ? contar($db, "SELECT COUNT(*) FROM (SELECT i.id FROM insumos i LEFT JOIN existencias e ON e.insumo_id = i.id WHERE i.activo = 1 GROUP BY i.id, i.stock_minimo HAVING COALESCE(SUM(e.cantidad),0) <= i.stock_minimo) t")
    : contar($db, "SELECT COUNT(*) FROM (SELECT i.id FROM insumos i INNER JOIN existencias e ON e.insumo_id = i.id AND e.unidad_id = ? WHERE i.activo = 1 GROUP BY i.id, i.stock_minimo HAVING COALESCE(SUM(e.cantidad),0) <= i.stock_minimo) t", [$unidadId]);
$unidadesActivas  = $esGlobal
    ? contar($db, "SELECT COUNT(*) FROM unidades WHERE tipo = 'hospital' AND activo = 1")
    : contar($db, "SELECT COUNT(*) FROM envios WHERE estado = 'en_transito' AND unidad_destino_id = ?", [$unidadId]);

$existenciasLocales = [];
$kpisCat = ['contraste' => 0, 'jeringas' => 0, 'conectores_y' => 0, 'conectores_t' => 0, 'gadolinio' => 0];
if (!$esGlobal && $unidadId > 0) {
    $stLoc = $db->prepare("
        SELECT u.nombre AS unidad_nombre, i.clave, i.nombre AS insumo_nombre, i.unidad_medida,
               l.numero_lote, l.fecha_caducidad, e.cantidad
        FROM existencias e
        INNER JOIN unidades u ON u.id = e.unidad_id
        INNER JOIN insumos i ON i.id = e.insumo_id
        LEFT JOIN insumo_lotes l ON l.id = e.lote_id
        WHERE e.unidad_id = ? AND e.cantidad > 0
        ORDER BY (l.fecha_caducidad IS NULL), l.fecha_caducidad ASC, i.nombre ASC
    ");
    $stLoc->execute([$unidadId]);
    $existenciasLocales = $stLoc->fetchAll(PDO::FETCH_ASSOC);

    foreach ($existenciasLocales as $row) {
        $nom = mb_strtolower($row['insumo_nombre'] ?? '', 'UTF-8');
        $cant = (int)$row['cantidad'];
        if (strpos($nom, 'contraste') !== false) { $kpisCat['contraste'] += $cant; }
        elseif (strpos($nom, 'jeringa') !== false) { $kpisCat['jeringas'] += $cant; }
        elseif (strpos($nom, 'conector en y') !== false) { $kpisCat['conectores_y'] += $cant; }
        elseif (strpos($nom, 'conector en t') !== false) { $kpisCat['conectores_t'] += $cant; }
        elseif (strpos($nom, 'gadolin') !== false) { $kpisCat['gadolinio'] += $cant; }
    }
}
$unidadesResumen = [];
try {
    if ($esGlobal) {
        $sqlUnidades = "
            SELECT
                u.id, u.codigo, u.nombre,
                COALESCE((SELECT SUM(e.cantidad) FROM existencias e WHERE e.unidad_id = u.id), 0) AS stock_local,
                COALESCE((SELECT COUNT(*) FROM solicitudes s WHERE s.unidad_solicitante_id = u.id AND s.estado = 'pendiente'), 0) AS sol_pendientes,
                (SELECT MAX(en.fecha_envio) FROM envios en WHERE en.unidad_destino_id = u.id) AS ultimo_envio
            FROM unidades u
            WHERE u.tipo = 'hospital' AND u.activo = 1
            ORDER BY u.id ASC
        ";
        $unidadesResumen = $db->query($sqlUnidades)->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $sqlUnidades = "
            SELECT
                u.id, u.codigo, u.nombre,
                COALESCE((SELECT SUM(e.cantidad) FROM existencias e WHERE e.unidad_id = u.id), 0) AS stock_local,
                COALESCE((SELECT COUNT(*) FROM solicitudes s WHERE s.unidad_solicitante_id = u.id AND s.estado = 'pendiente'), 0) AS sol_pendientes,
                (SELECT MAX(en.fecha_envio) FROM envios en WHERE en.unidad_destino_id = u.id) AS ultimo_envio
            FROM unidades u
            WHERE u.id = ?
            LIMIT 1
        ";
        $st = $db->prepare($sqlUnidades);
        $st->execute([$unidadId]);
        $unidadesResumen = $st->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    $existenciasLocales = [];
$kpisCat = ['contraste' => 0, 'jeringas' => 0, 'conectores_y' => 0, 'conectores_t' => 0, 'gadolinio' => 0];
if (!$esGlobal && $unidadId > 0) {
    $stLoc = $db->prepare("
        SELECT u.nombre AS unidad_nombre, i.clave, i.nombre AS insumo_nombre, i.unidad_medida,
               l.numero_lote, l.fecha_caducidad, e.cantidad
        FROM existencias e
        INNER JOIN unidades u ON u.id = e.unidad_id
        INNER JOIN insumos i ON i.id = e.insumo_id
        LEFT JOIN insumo_lotes l ON l.id = e.lote_id
        WHERE e.unidad_id = ? AND e.cantidad > 0
        ORDER BY (l.fecha_caducidad IS NULL), l.fecha_caducidad ASC, i.nombre ASC
    ");
    $stLoc->execute([$unidadId]);
    $existenciasLocales = $stLoc->fetchAll(PDO::FETCH_ASSOC);

    foreach ($existenciasLocales as $row) {
        $nom = mb_strtolower($row['insumo_nombre'] ?? '', 'UTF-8');
        $cant = (int)$row['cantidad'];
        if (strpos($nom, 'contraste') !== false) { $kpisCat['contraste'] += $cant; }
        elseif (strpos($nom, 'jeringa') !== false) { $kpisCat['jeringas'] += $cant; }
        elseif (strpos($nom, 'conector en y') !== false) { $kpisCat['conectores_y'] += $cant; }
        elseif (strpos($nom, 'conector en t') !== false) { $kpisCat['conectores_t'] += $cant; }
        elseif (strpos($nom, 'gadolin') !== false) { $kpisCat['gadolinio'] += $cant; }
    }
}
$unidadesResumen = [];
}

require_once __DIR__ . "/layout/header.php";
?>

<style>
.dash-container { padding: 8px 0 40px 0; width: 96%; max-width: 1500px; margin: 0 auto; }

.dash-banner {
    background: linear-gradient(135deg, #0e7490 0%, #17b3cf 100%);
    border-radius: 16px; padding: 24px 30px; color: #fff;
    display: flex; align-items: center; gap: 18px;
    box-shadow: 0 8px 20px rgba(14, 116, 144, 0.16); margin-bottom: 26px;
}
.dash-banner .icon-banner {
    background: rgba(255,255,255,0.2); border-radius: 12px;
    width: 52px; height: 52px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.dash-banner h1 { margin: 0 0 4px 0; font-size: 21px; font-weight: 700; }
.dash-banner p  { margin: 0; opacity: 0.92; font-size: 13.5px; }

.dash-section-title {
    font-size: 13px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase;
    color: #334155; display: flex; align-items: center; gap: 8px;
    border-left: 3px solid #0891b2; padding-left: 10px; margin: 0 0 14px 0;
}

.dash-kpis {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(215px, 1fr));
    gap: 16px; margin-bottom: 28px;
}
.kpi-card {
    background: #fff; border-radius: 14px; padding: 18px 20px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 10px rgba(15,23,42,0.03);
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
}
.kpi-num { font-size: 28px; font-weight: 800; color: #0f172a; line-height: 1.1; }
.kpi-lbl { font-size: 12px; font-weight: 700; color: #475569; margin-top: 4px; }
.kpi-sub { font-size: 12px; color: #94a3b8; margin-top: 2px; }
.kpi-icon {
    width: 46px; height: 46px; border-radius: 12px;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
    background: #ecfeff; color: #0891b2;
}
.kpi-icon.warn { background: #fff7ed; color: #c2410c; }
.kpi-icon.neutral { background: #f1f5f9; color: #475569; }

.tabla-wrap {
    background: #fff; border-radius: 14px; padding: 0;
    border: 1px solid #e2e8f0;
    box-shadow: 0 2px 10px rgba(15,23,42,0.03); overflow-x: auto;
}
.tabla-unidades { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.tabla-unidades thead th {
    background: #f8fafc; color: #475569; font-weight: 700;
    font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em;
    text-align: left; padding: 13px 16px; border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}
.tabla-unidades tbody td {
    padding: 13px 16px; border-bottom: 1px solid #f1f5f9; color: #1e293b;
    vertical-align: middle;
}
.tabla-unidades tbody tr:last-child td { border-bottom: none; }
.tabla-unidades tbody tr:hover { background: #f8fafc; }

.u-cell { display: flex; align-items: center; gap: 10px; }
.u-ico {
    width: 34px; height: 34px; border-radius: 9px;
    background: #f1f5f9; color: #0e7490;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.badge {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600;
    white-space: nowrap;
}
.b-ok   { background: #f0fdfa; color: #0f766e; border: 1px solid #ccfbf1; }
.b-warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
.b-low  { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }

.btn-ver {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 6px 12px; border-radius: 8px;
    background: #f8fafc; border: 1px solid #cbd5e1;
    color: #0e7490; font-size: 12.5px; font-weight: 600;
    text-decoration: none; transition: all .15s ease;
}
.btn-ver:hover { background: #ecfeff; border-color: #0891b2; color: #0e7490; }
</style>

<div class="dash-container">
    <div class="dash-banner">
        <div class="icon-banner">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
        </div>
        <div>
            <h1>Control de Inventarios</h1>
            <p>Existencias en almacén central, solicitudes y estado de las unidades.</p>
        </div>
    </div>

    <h2 class="dash-section-title">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
        Resumen
    </h2>

    <div class="dash-kpis">
        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $stockCentral ?></div>
                <div class="kpi-lbl"><?= $esGlobal ? 'Almacén Central' : 'Mi Stock Local' ?></div>
                <div class="kpi-sub">Disponibles</div>
            </div>
            <div class="kpi-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
            </div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $solPendientes ?></div>
                <div class="kpi-lbl">Solicitudes</div>
                <div class="kpi-sub">Por revisar</div>
            </div>
            <div class="kpi-icon neutral">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $alertasStockBajo ?></div>
                <div class="kpi-lbl">Stock bajo</div>
                <div class="kpi-sub">En o bajo el mínimo</div>
            </div>
            <div class="kpi-icon warn">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $unidadesActivas ?></div>
                <div class="kpi-lbl"><?= $esGlobal ? 'Unidades' : 'Envíos' ?></div>
                <div class="kpi-sub"><?= $esGlobal ? 'Activas' : 'En tránsito' ?></div>
            </div>
            <div class="kpi-icon">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l8-4 8 4v14"/><path d="M9 9h1"/><path d="M14 9h1"/><path d="M9 13h1"/><path d="M14 13h1"/></svg>
            </div>
        </div>
    </div>

<?php if ($esGlobal): ?>
    <h2 class="dash-section-title">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V7l8-4 8 4v14"/></svg>
        Unidades Hospitalarias
    </h2>

    <div class="tabla-wrap">
        <?php if (empty($unidadesResumen)): ?>
            <p style="color:#64748b;margin:0;padding:20px;">No hay unidades registradas.</p>
        <?php else: ?>
    <!-- Categorias de insumos (movidas desde Almacen) -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-top:18px;margin-bottom:20px;">
        <div class="kpi-card"><div><div class="kpi-num"><?= $kpisCat['contraste'] ?></div><div class="kpi-lbl">Medios de contraste</div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= $kpisCat['jeringas'] ?></div><div class="kpi-lbl">Jeringas</div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= $kpisCat['conectores_y'] + $kpisCat['conectores_t'] ?></div><div class="kpi-lbl">Conectores</div><div class="kpi-sub">Y: <?= $kpisCat['conectores_y'] ?> · T: <?= $kpisCat['conectores_t'] ?></div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= $kpisCat['gadolinio'] ?></div><div class="kpi-lbl">Gadolinio</div></div></div>
    </div>

    <!-- Mi Inventario Local (FEFO) + unico boton Solicitar insumos -->
    <div style="background:#fff;border-radius:14px;padding:20px;box-shadow:0 2px 10px rgba(15,58,140,.06);margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <h3 style="margin:0;color:#0f3a8c;font-size:16px;">Mi Inventario Local — Existencias por Lote y Caducidad (FEFO)</h3>
            <a href="solicitudes.php" style="display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:8px;background:#0d9488;color:#fff;text-decoration:none;font-weight:600;font-size:14px;">+ Solicitar insumos</a>
        </div>
        <?php if (empty($existenciasLocales)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas en tu inventario local.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:14px;">
                    <thead>
                        <tr style="background: #fff; text-align:left;">
                            <th style="padding:10px 12px;color: #000000 ">Unidad</th>
                            <th style="padding:10px 12px;color: #000000 ">Clave</th>
                            <th style="padding:10px 12px;color: #000000 ">Insumo</th>
                            <th style="padding:10px 12px;color: #000000 ">Lote</th>
                            <th style="padding:10px 12px;color: #000000 ">Caducidad</th>
                            <th style="padding:10px 12px;color: #000000 ">Cantidad</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($existenciasLocales as $ex): ?>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="padding:10px 12px;"><?= e($ex['unidad_nombre']) ?></td>
                            <td style="padding:10px 12px;font-weight:700;"><?= e($ex['clave']) ?></td>
                            <td style="padding:10px 12px;"><?= e($ex['insumo_nombre']) ?></td>
                            <td style="padding:10px 12px;"><?= e($ex['numero_lote'] ?? 'N/A') ?></td>
                            <td style="padding:10px 12px;"><?= !empty($ex['fecha_caducidad']) ? date('d/m/Y', strtotime($ex['fecha_caducidad'])) : 'Sin cad.' ?></td>
                            <td style="padding:10px 12px;font-weight:700;"><?= (int)$ex['cantidad'] . ' ' . e($ex['unidad_medida'] ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Accesos rapidos: solo Kardex y Envios -->
    <div style="background:#fff;border-radius:12px;padding:18px 20px;box-shadow:0 2px 10px rgba(15,58,140,.06);margin-bottom:20px;">
        <div style="font-size:13px;font-weight:700;color:#0f3a8c;letter-spacing:.5px;text-transform:uppercase;margin-bottom:12px;">Accesos rápidos</div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <a href="inventario.php" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;background:#0f3a8c;color:#fff;text-decoration:none;font-weight:600;font-size:14px;">Ver Kardex</a>
            <a href="envios.php" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;background:#f1f5f9;color:#1e293b;text-decoration:none;font-weight:600;font-size:14px;border:1px solid #cbd5e1;">Ver Envíos</a>
        </div>
    </div>
<?php endif; ?>
</div>


<?php endif; ?>

<?php if (!$esGlobal): ?>
    <!-- Categorías de insumos (vista Unidad) -->
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-top:20px;margin-bottom:20px;">
        <div class="kpi-card"><div><div class="kpi-num"><?= (int)($kpisCat['contraste'] ?? 0) ?></div><div class="kpi-lbl">Medios de contraste</div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= (int)($kpisCat['jeringas'] ?? 0) ?></div><div class="kpi-lbl">Jeringas</div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= (int)(($kpisCat['conectores_y'] ?? 0) + ($kpisCat['conectores_t'] ?? 0)) ?></div><div class="kpi-lbl">Conectores</div><div class="kpi-sub">Y: <?= (int)($kpisCat['conectores_y'] ?? 0) ?> · T: <?= (int)($kpisCat['conectores_t'] ?? 0) ?></div></div></div>
        <div class="kpi-card"><div><div class="kpi-num"><?= (int)($kpisCat['gadolinio'] ?? 0) ?></div><div class="kpi-lbl">Gadolinio</div></div></div>
    </div>

    <!-- Mi Inventario Local (FEFO) + único botón Solicitar insumos -->
    <div style="background:#fff;border-radius:14px;padding:20px;box-shadow:0 2px 10px rgba(15,58,140,.06);margin-bottom:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;">
            <h3 style="margin:0;color:#0f3a8c;font-size:16px;">Mi Inventario Local — Existencias por Lote y Caducidad (FEFO)</h3>
            <a href="solicitudes.php" style="display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:8px;background:#0d9488;color:#fff;text-decoration:none;font-weight:600;font-size:14px;">+ Solicitar insumos</a>
        </div>
        <?php if (empty($existenciasLocales)): ?>
            <p style="color:#64748b;margin:0;">Aún no hay existencias registradas en tu inventario local.</p>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table style="width:100%;border-collapse:collapse;font-size:14px;">
                    <thead>
                        <tr style="background: #fff; text-align:left;">
                            <th style="padding:10px 12px;color: #000000 ">Unidad</th>
                            <th style="padding:10px 12px;color: #000000 ">Clave</th>
                            <th style="padding:10px 12px;color: #000000 ">Insumo</th>
                            <th style="padding:10px 12px;color: #000000 ">Lote</th>
                            <th style="padding:10px 12px;color: #000000 ">Caducidad</th>
                            <th style="padding:10px 12px;color: #000000 ">Cantidad</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($existenciasLocales as $ex): ?>
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="padding:10px 12px;"><?= e($ex['unidad_nombre']) ?></td>
                            <td style="padding:10px 12px;font-weight:700;"><?= e($ex['clave']) ?></td>
                            <td style="padding:10px 12px;"><?= e($ex['insumo_nombre']) ?></td>
                            <td style="padding:10px 12px;"><?= e($ex['numero_lote'] ?? 'N/A') ?></td>
                            <td style="padding:10px 12px;"><?= !empty($ex['fecha_caducidad']) ? date('d/m/Y', strtotime($ex['fecha_caducidad'])) : 'Sin cad.' ?></td>
                            <td style="padding:10px 12px;font-weight:700;"><?= (int)$ex['cantidad'] . ' ' . e($ex['unidad_medida'] ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Accesos rápidos: solo Kardex y Envíos -->
    <div style="background:#fff;border-radius:12px;padding:18px 20px;box-shadow:0 2px 10px rgba(15,58,140,.06);margin-bottom:20px;">
        <div style="font-size:13px;font-weight:700;color:#0f3a8c;letter-spacing:.5px;text-transform:uppercase;margin-bottom:12px;">Accesos rápidos</div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
            <a href="inventario.php" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;background:#0f3a8c;color:#fff;text-decoration:none;font-weight:600;font-size:14px;">Ver Kardex</a>
            <a href="envios.php" style="display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:8px;background:#f1f5f9;color:#1e293b;text-decoration:none;font-weight:600;font-size:14px;border:1px solid #cbd5e1;">Ver Envíos</a>
        </div>
    </div>
<?php endif; ?>
<?php require_once __DIR__ . "/layout/footer.php"; ?>
