<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolUser   = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$unidadId  = isset($_SESSION['user']['unidad_id']) ? (int)$_SESSION['user']['unidad_id'] : 0;

if (!in_array($rolUser, ['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta'], true)) {
    header("Location: dashboard.php");
    exit;
}

$pageTitle = "Dashboard";
$pageSub   = "Control Operativo de Inventarios ATR";
$active    = "dashboard";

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

$stockCentral     = contar($db, "SELECT COALESCE(SUM(e.cantidad),0) FROM existencias e INNER JOIN unidades u ON u.id = e.unidad_id WHERE u.tipo = 'central'");
$solPendientes    = $esGlobal
    ? contar($db, "SELECT COUNT(*) FROM solicitudes WHERE estado = 'pendiente'")
    : contar($db, "SELECT COUNT(*) FROM solicitudes WHERE estado = 'pendiente' AND unidad_solicitante_id = ?", [$unidadId]);
$alertasStockBajo = contar($db, "SELECT COUNT(*) FROM (SELECT i.id FROM insumos i LEFT JOIN existencias e ON e.insumo_id = i.id WHERE i.activo = 1 GROUP BY i.id, i.stock_minimo HAVING COALESCE(SUM(e.cantidad),0) <= i.stock_minimo) t");
$unidadesActivas  = contar($db, "SELECT COUNT(*) FROM unidades WHERE tipo = 'hospital' AND activo = 1");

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
    $unidadesResumen = [];
}

require_once __DIR__ . "/layout/header.php";
?>

<style>
.dash-container { padding: 10px 0 40px 0; width: 96%; max-width: 1600px; margin: 0 auto; }
.dash-banner {
    background: linear-gradient(135deg, #0f3a8c 0%, #17b3cf 100%);
    border-radius: 20px; padding: 28px 36px; color: #fff;
    display: flex; align-items: center; gap: 22px;
    box-shadow: 0 10px 25px rgba(15, 58, 140, 0.18); margin-bottom: 30px;
}
.dash-banner .icon-banner {
    background: rgba(255,255,255,0.2); border-radius: 14px;
    width: 58px; height: 58px; display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.dash-banner h1 { margin: 0 0 6px 0; font-size: 24px; font-weight: 700; }
.dash-banner p  { margin: 0; opacity: 0.92; font-size: 14px; }
.dash-section-title {
    font-size: 15px; font-weight: 800; letter-spacing: 0.04em; text-transform: uppercase;
    color: #0f3a8c; border-left: 4px solid #dc2626; padding-left: 10px; margin: 0 0 16px 0;
}
.dash-kpis {
    display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 18px; margin-bottom: 32px;
}
.kpi-card {
    background: #fff; border-radius: 16px; padding: 20px 22px;
    box-shadow: 0 4px 18px rgba(15,23,42,0.06);
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
}
.kpi-num { font-size: 28px; font-weight: 800; color: #0f172a; line-height: 1.1; }
.kpi-lbl { font-size: 12px; font-weight: 700; color: #475569; text-transform: uppercase; margin-top: 4px; }
.kpi-sub { font-size: 12px; color: #94a3b8; margin-top: 2px; }
.kpi-icon {
    width: 50px; height: 50px; border-radius: 14px;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.tabla-wrap {
    background: #fff; border-radius: 16px; padding: 22px;
    box-shadow: 0 4px 18px rgba(15,23,42,0.06); overflow-x: auto;
}
.tabla-unidades { width: 100%; border-collapse: collapse; font-size: 14px; }
.tabla-unidades th {
    text-align: left; padding: 12px 10px; border-bottom: 2px solid #e2e8f0;
    color: #475569; font-weight: 700;
}
.tabla-unidades td { padding: 12px 10px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
.badge { padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; display: inline-block; }
.b-ok   { background: #d1fae5; color: #065f46; }
.b-warn { background: #fef3c7; color: #92400e; }
.b-low  { background: #fee2e2; color: #991b1b; }
</style>

<div class="dash-container">
    <div class="dash-banner">
        <div class="icon-banner"><?= icono('activity', 28) ?></div>
        <div>
            <h1>Control Operativo de Inventarios ATR</h1>
            <p>Monitoreo en tiempo real de almacén central, solicitudes y unidades hospitalarias.</p>
        </div>
    </div>

    <h2 class="dash-section-title">Resumen Operativo</h2>
    <div class="dash-kpis">
        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $stockCentral ?></div>
                <div class="kpi-lbl">Almacén Central</div>
                <div class="kpi-sub">Total de insumos disponibles</div>
            </div>
            <div class="kpi-icon" style="color:#0284c7;background:#e0f2fe;"><?= icono('droplet', 24) ?></div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $solPendientes ?></div>
                <div class="kpi-lbl">Solicitudes Pendientes</div>
                <div class="kpi-sub">Pedidos por aprobar</div>
            </div>
            <div class="kpi-icon" style="color:#d97706;background:#fef3c7;"><?= icono('file-text', 24) ?></div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $alertasStockBajo ?></div>
                <div class="kpi-lbl">Alertas de Stock Bajo</div>
                <div class="kpi-sub">Insumos próximos a agotarse</div>
            </div>
            <div class="kpi-icon" style="color:#dc2626;background:#fee2e2;"><?= icono('alert', 24) ?></div>
        </div>

        <div class="kpi-card">
            <div>
                <div class="kpi-num"><?= $unidadesActivas ?></div>
                <div class="kpi-lbl">Unidades Hospitalarias</div>
                <div class="kpi-sub">Hospitales activos</div>
            </div>
            <div class="kpi-icon" style="color:#059669;background:#d1fae5;"><?= icono('grid', 24) ?></div>
        </div>
    </div>

    <h2 class="dash-section-title">Estado de Unidades Hospitalarias</h2>
    <div class="tabla-wrap">
        <?php if (empty($unidadesResumen)): ?>
            <p style="color:#64748b;margin:0;padding:10px 0;">Aún no hay unidades hospitalarias registradas.</p>
        <?php else: ?>
            <table class="tabla-unidades">
                <thead>
                    <tr>
                        <th>Unidad Hospitalaria</th>
                        <th style="text-align:center;">Solicitudes Pendientes</th>
                        <th style="text-align:center;">Último Envío</th>
                        <th style="text-align:center;">Estado</th>
                        <th style="text-align:center;">Detalle</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($unidadesResumen as $u):
                        $stock = (int)$u['stock_local'];
                        $pend  = (int)$u['sol_pendientes'];
                        $ult   = !empty($u['ultimo_envio']) ? date('d/m/Y', strtotime($u['ultimo_envio'])) : 'Sin envíos';

                        if ($pend > 0) {
                            $badge = '<span class="badge b-warn">Con solicitud pendiente</span>';
                        } elseif ($stock <= 5) {
                            $badge = '<span class="badge b-low">Stock bajo</span>';
                        } else {
                            $badge = '<span class="badge b-ok">Abastecida</span>';
                        }
                    ?>
                    <tr>
                        <td>
                            <strong style="color:#0f3a8c;"><?= htmlspecialchars($u['nombre']) ?></strong>
                            <div style="font-size:12px;color:#64748b;"><?= htmlspecialchars($u['codigo']) ?></div>
                        </td>
                        <td style="text-align:center;font-weight:700;"><?= $pend ?></td>
                        <td style="text-align:center;color:#475569;"><?= $ult ?></td>
                        <td style="text-align:center;"><?= $badge ?></td>
                        <td style="text-align:center;">
                            <a href="inventario.php?unidad_id=<?= (int)$u['id'] ?>" style="color:#0284c7;font-weight:600;text-decoration:none;">Ver detalle →</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>