<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";

$autoload = dirname(__DIR__, 2) . "/vendor/autoload.php";
$plantilla = dirname(__DIR__) . "/plantilla/FORMATO ATR.pdf";

$db = $conexion;
if (!function_exists('e')) {
    function e($str): string {
        return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
    }
}

$envioId = (int)($_GET['id'] ?? 0);
if ($envioId <= 0) {
    die("Envío no válido.");
}

$st = $db->prepare("  
    SELECT e.*, u.nombre AS unidad_destino
    FROM envios e
    LEFT JOIN unidades u ON u.id = e.unidad_destino_id
    WHERE e.id = ? LIMIT 1
");
$st->execute([$envioId]);
$envio = $st->fetch(PDO::FETCH_ASSOC);
if (!$envio) {
    die("No se encontró el envío.");
}

$detalles = [];
try {
    $stD = $db->prepare("
        SELECT d.*, i.clave, i.nombre AS insumo_nombre, i.unidad_medida,
               l.numero_lote, l.fecha_caducidad
        FROM envio_detalles d
        LEFT JOIN insumos i ON i.id = d.insumo_id
        LEFT JOIN insumo_lotes l ON l.id = d.lote_id
        WHERE d.envio_id = ?
    ");
    $stD->execute([$envioId]);
    $detalles = $stD->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Fallback: si no hay tabla envio_detalles, buscar el movimiento en movimientos_inventario
if (empty($detalles)) {
    try {
        $stM = $db->prepare("
            SELECT m.*, i.clave, i.nombre AS insumo_nombre, i.unidad_medida,
                   l.numero_lote, l.fecha_caducidad
            FROM movimientos_inventario m
            LEFT JOIN insumos i ON i.id = m.insumo_id
            LEFT JOIN insumo_lotes l ON l.id = m.lote_id
            WHERE m.observaciones LIKE ?
        ");
        $stM->execute(['%' . $envio['folio'] . '%']);
        $detalles = $stM->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

$folio = (string)($envio['folio'] ?? '');
$raiz = extraerRaizFolio($folio);
$estado = ucfirst(str_replace('_', ' ', (string)($envio['estado'] ?? 'En tránsito')));
$fecha = (string)($envio['fecha_envio'] ?? date('Y-m-d H:i:s'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Comprobante <?= e($folio) ?> - ATR</title>
<style>
  body{font-family:Segoe UI,Arial,sans-serif;background:#f1f5f9;color:#0f172a;margin:0;padding:24px}
  .sheet{max-width:820px;margin:0 auto;background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:34px 38px;box-shadow:0 8px 28px rgba(15,23,42,.08)}
  .top{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #0891b2;padding-bottom:14px;margin-bottom:20px}
  .brand{font-size:20px;font-weight:800;color:#0e7490;letter-spacing:.4px}
  .sub{font-size:12.5px;color:#475569;margin-top:3px}
  .folio-box{text-align:right}
  .folio{font-size:18px;font-weight:800;color:#0f172a}
  .meta{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin-bottom:20px;font-size:13px}
  .meta label{display:block;font-size:11px;text-transform:uppercase;color:#64748b;margin-bottom:2px}
  table{width:100%;border-collapse:collapse;font-size:13px;margin-bottom:24px}
  th{text-align:left;padding:10px 12px;background:#0891b2;color:#fff;font-size:11.5px;text-transform:uppercase}
  td{padding:10px 12px;border-bottom:1px solid #e2e8f0}
  .signs{display:grid;grid-template-columns:1fr 1fr;gap:40px;margin-top:46px;font-size:12.5px;text-align:center}
  .line{border-top:1px solid #334155;padding-top:6px;margin-top:34px;font-weight:600}
  .actions{max-width:820px;margin:0 auto 14px;display:flex;justify-content:flex-end;gap:10px}
  .btn{border:none;border-radius:8px;padding:9px 16px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center}
  .btn-p{background:#0891b2;color:#fff}
  .btn-s{background:#e2e8f0;color:#1e293b}
  .btn-pdf{background:#0f766e;color:#fff}
  .btn:hover{filter:brightness(.96)}
  @media print{
    body{background:#fff;padding:0}
    .sheet{border:none;box-shadow:none;padding:12px}
    .actions{display:none}
  }
</style>
</head>
<body>
  <div class="actions">
    <a href="../envio.php" class="btn btn-s">
    Volver a Envíos
</a>

    <button type="button" onclick="window.print()" class="btn btn-p">
      Imprimir PDF. 
    </button>
<!-- 
<a href="reporte_atr.php?id=<?= $envioId ?>"
   target="_blank"
   rel="noopener"
   class="btn btn-pdf">
    Descargar comprobante PDF
</a> -->
<a href="reporte_atr.php?id=<?= $envioId ?>"
   target="_blank"
   rel="noopener"
   class="btn btn-pdf">
    Ver PDF
</a>
  </div>

  <div class="sheet">
    <div class="top">
      <div>
        <div class="brand">ATR · Diagnostic Center</div>
        <div class="sub">Vale de Envío y Comprobación de Insumos</div>
      </div>
      <div class="folio-box">
        <div class="folio"><?= e($folio) ?></div>
        <div class="sub">Estado: <strong><?= e($estado) ?></strong></div>
      </div>
    </div>

    <div class="meta">
      <div><label>Unidad destino</label><strong><?= e($envio['unidad_destino'] ?: 'Unidad Hospitalaria') ?></strong></div>
      <div><label>Fecha de despacho</label><strong><?= e($fecha) ?></strong></div>
      <div><label>Folio raíz</label><strong><?= e($raiz) ?></strong></div>
    </div>

    <table>
      <thead>
        <tr>
          <th>Clave</th>
          <th>Insumo</th>
          <th>Lote</th>
          <th>Caducidad</th>
          <th>Cantidad</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($detalles)): ?>
          <tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px;">Sin detalle desglosado para este envío.</td></tr>
        <?php else: ?>
          <?php foreach ($detalles as $d): ?>
            <tr>
              <td><?= e($d['clave'] ?: '—') ?></td>
              <td><?= e($d['insumo_nombre'] ?: 'Insumo') ?></td>
              <td><?= e($d['numero_lote'] ?: '—') ?></td>
              <td><?= e($d['fecha_caducidad'] ?: '—') ?></td>
              <td><strong><?= (int)($d['cantidad_enviada'] ?? $d['cantidad'] ?? 0) ?></strong> <?= e($d['unidad_medida'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>

    <div class="signs">
      <div><div class="line">Entrega · Almacén Central</div>Nombre y firma</div>
      <div><div class="line">Recibe · <?= e($envio['unidad_destino'] ?: 'Unidad') ?></div>Nombre, firma y sello</div>
    </div>
  </div>
</body>
</html>