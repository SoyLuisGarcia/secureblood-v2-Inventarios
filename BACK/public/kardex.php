<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
$db = $conexion;

$buscar       = trim($_GET['q'] ?? '');
$raiz         = $buscar !== '' ? extraerRaizFolio($buscar) : '';
$fecha_inicio = trim($_GET['fecha_inicio'] ?? '');
$fecha_fin    = trim($_GET['fecha_fin'] ?? '');
$unidad_id    = trim($_GET['unidad_id'] ?? '');
$insumo_id    = trim($_GET['insumo_id'] ?? '');
$tipo         = trim($_GET['tipo'] ?? '');

$hayFiltros = ($buscar !== '' || $fecha_inicio !== '' || $fecha_fin !== '' || $unidad_id !== '' || $insumo_id !== '' || $tipo !== '');

$unidades = [];
$insumos  = [];
$movs     = [];
$msgErr   = '';
try {
    $unidades = $db->query("SELECT id, nombre FROM unidades ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
    $insumos  = $db->query("SELECT id, clave, nombre FROM insumos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);

    $sql = "
        SELECT m.*,
               i.clave, i.nombre AS insumo_nombre,
               l.numero_lote,
               u.nombre AS unidad_nombre
        FROM movimientos_inventario m
        LEFT JOIN insumos i ON i.id = m.insumo_id
        LEFT JOIN insumo_lotes l ON l.id = m.lote_id
        LEFT JOIN unidades u ON u.id = m.unidad_id
        WHERE 1=1
    ";
    $params = [];

    if ($raiz !== '') {
        $sql .= " AND (i.clave LIKE ? OR i.nombre LIKE ? OR l.numero_lote LIKE ? OR m.observaciones LIKE ? OR m.observaciones LIKE ?)";
        $like = '%' . $raiz . '%';
        array_push($params, '%' . $buscar . '%', '%' . $buscar . '%', '%' . $buscar . '%', '%' . $buscar . '%', $like);
    }
    if ($fecha_inicio !== '') {
        $sql .= " AND DATE(m.created_at) >= ?";
        $params[] = $fecha_inicio;
    }
    if ($fecha_fin !== '') {
        $sql .= " AND DATE(m.created_at) <= ?";
        $params[] = $fecha_fin;
    }
    if ($unidad_id !== '') {
        $sql .= " AND m.unidad_id = ?";
        $params[] = (int)$unidad_id;
    }
    if ($insumo_id !== '') {
        $sql .= " AND m.insumo_id = ?";
        $params[] = (int)$insumo_id;
    }
    if ($tipo !== '') {
        $sql .= " AND m.tipo = ?";
        $params[] = $tipo;
    }

    $sql .= " ORDER BY m.id DESC LIMIT 200";
    $st = $db->prepare($sql);
    $st->execute($params);
    $movs = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $msgErr = "No se pudo consultar el Kardex: " . $e->getMessage();
}

$pageTitle = "Kardex";
$pageSub   = "Historial de entradas, salidas y trazabilidad por folio";
$active    = "kardex";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.kx-bar{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}
.kx-in{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:8px 12px;min-width:280px;flex:1;max-width:440px}
.kx-in input{border:none;outline:none;width:100%;font-size:13.5px}
.kx-btn{background:#0891b2;color:#fff;border:none;border-radius:10px;padding:9px 16px;font-size:13.5px;font-weight:600;cursor:pointer}
.kx-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.kx-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.kx-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.kx-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b}
.kx-badge{display:inline-flex;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600}
.kx-in-b{background:#dcfce7;color:#166534}
.kx-out-b{background:#e0f2fe;color:#0369a1}
</style>

<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<form method="GET" class="kx-bar">
    <div class="kx-in">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" name="q" value="<?= e($buscar) ?>" placeholder="Buscar por folio (ej. 012-2026), clave o lote...">
    </div>
    <div class="kx-in" style="min-width:150px;max-width:170px;flex:0 1 auto">
        <input type="date" name="fecha_inicio" value="<?= e($fecha_inicio) ?>" title="Fecha inicio">
    </div>
    <div class="kx-in" style="min-width:150px;max-width:170px;flex:0 1 auto">
        <input type="date" name="fecha_fin" value="<?= e($fecha_fin) ?>" title="Fecha fin">
    </div>
    <select name="unidad_id" class="kx-in" style="min-width:160px;max-width:210px;flex:0 1 auto;font-size:13.5px;color:#1e293b">
        <option value="">Todas las unidades</option>
        <?php foreach ($unidades as $u): ?>
            <option value="<?= (int)$u['id'] ?>" <?= ($unidad_id !== '' && (int)$unidad_id === (int)$u['id']) ? 'selected' : '' ?>><?= e($u['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="insumo_id" class="kx-in" style="min-width:180px;max-width:240px;flex:0 1 auto;font-size:13.5px;color:#1e293b">
        <option value="">Todos los insumos</option>
        <?php foreach ($insumos as $in): ?>
            <option value="<?= (int)$in['id'] ?>" <?= ($insumo_id !== '' && (int)$insumo_id === (int)$in['id']) ? 'selected' : '' ?>><?= e(($in['clave'] ? $in['clave'] . ' · ' : '') . $in['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="tipo" class="kx-in" style="min-width:140px;max-width:165px;flex:0 1 auto;font-size:13.5px;color:#1e293b">
        <option value="">Todos los tipos</option>
        <option value="entrada" <?= $tipo === 'entrada' ? 'selected' : '' ?>>Entrada</option>
        <option value="salida" <?= $tipo === 'salida' ? 'selected' : '' ?>>Salida / Envío</option>
        <option value="envio" <?= $tipo === 'envio' ? 'selected' : '' ?>>Envío</option>
        <option value="ajuste" <?= $tipo === 'ajuste' ? 'selected' : '' ?>>Ajuste</option>
    </select>
    <button type="submit" class="kx-btn">Filtrar</button>
    <?php if ($hayFiltros): ?>
        <a href="kardex.php" class="kx-btn" style="background:#f1f5f9;color:#334155;text-decoration:none">Limpiar</a>
    <?php endif; ?>
</form>

<div class="kx-card">
    <?php if (empty($movs)): ?>
        <div style="padding:38px 20px;text-align:center;color:#64748b;font-size:14px">Aún no hay movimientos registrados.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="kx-tbl">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Folio / Ref</th>
                        <th>Tipo</th>
                        <th>Insumo</th>
                        <th>Lote</th>
                        <th>Cantidad</th>
                        <th>Unidad</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movs as $m):
                        $esEntrada = stripos((string)$m['tipo'], 'entrada') !== false;
                    ?>
                        <tr>
                            <td><?= e($m['fecha_movimiento'] ?? $m['fecha'] ?? $m['created_at'] ?? $m['fecha_registro'] ?? '—') ?></td>
                            <td><strong><?= e((preg_match("/((?:SOL|ENV|REC|ENT)-[A-Za-z0-9-]+)/", (string)($m["observaciones"] ?? ""), $fm) ? $fm[1] : "—")) ?></strong></td>
                            <td><span class="kx-badge <?= $esEntrada ? 'kx-in-b' : 'kx-out-b' ?>"><?= e(ucfirst($m['tipo'])) ?></span></td>
                            <td><?= e(trim(($m['clave'] ? $m['clave'] . ' · ' : '') . ($m['insumo_nombre'] ?? ''))) ?></td>
                            <td><?= e($m['numero_lote'] ?: '—') ?></td>
                            <td><strong><?= (int)$m['cantidad'] ?></strong></td>
                            <td><?= e($m['unidad_nombre'] ?: 'Almacén Central') ?></td>
                            <td><?= e($m['observaciones'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>