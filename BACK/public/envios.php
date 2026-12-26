<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
$db = $conexion;

$envios = [];
$msgErr = '';
try {
    $envios = $db->query("
        SELECT e.id, e.folio, e.estado, e.fecha_envio,
               u.nombre AS unidad_destino
        FROM envios e
        LEFT JOIN unidades u ON u.id = e.unidad_destino_id
        ORDER BY e.id DESC LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $msgErr = '';
}

$baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
$scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/BACK/public/envios.php'), '/');

$pageTitle = "Envíos (QR)";
$pageSub   = "Despacho a unidades con folio único ENV y código QR";
$active    = "envios";
require_once __DIR__ . "/layout/header.php";
?>

<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
    <div style="font-size:13.5px;color:#475569;">
        Cada envío hereda el folio raíz de su solicitud (<strong>SOL-XXX-AAAA → ENV-XXX-AAAA</strong>) o genera un folio directo si es urgente.
    </div>
    <a href="inventario.php" style="display:inline-flex;align-items:center;gap:8px;background:#0891b2;color:#fff;padding:9px 16px;border-radius:10px;font-size:13.5px;font-weight:600;text-decoration:none;">
        Registrar Salida / Envío
    </a>
</div>

<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03);">
    <?php if (empty($envios)): ?>
        <div style="padding:38px 20px;text-align:center;color:#64748b;font-size:14px;">
            Aún no hay envíos registrados. Cuando realices una salida desde <strong>Almacén / Entradas</strong> aparecerá aquí con su código QR.
        </div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:13.5px;">
                <thead>
                    <tr style="background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;">
                        <th style="text-align:left;padding:12px 14px;border-bottom:1px solid #e2e8f0;">Folio</th>
                        <th style="text-align:left;padding:12px 14px;border-bottom:1px solid #e2e8f0;">Unidad destino</th>
                        <th style="text-align:left;padding:12px 14px;border-bottom:1px solid #e2e8f0;">Fecha</th>
                        <th style="text-align:left;padding:12px 14px;border-bottom:1px solid #e2e8f0;">Estado</th>
                        <th style="text-align:left;padding:12px 14px;border-bottom:1px solid #e2e8f0;">QR Recepción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($envios as $ev):
                        $raiz = extraerRaizFolio((string)$ev['folio']);
                        $urlRec = $baseUrl . $scriptDir . '/recepciones.php?folio=' . urlencode($raiz);
                        $qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=72x72&data=' . urlencode($urlRec);
                    ?>
                        <tr>
                            <td style="padding:11px 14px;border-bottom:1px solid #f1f5f9;"><strong><?= e($ev['folio']) ?></strong></td>
                            <td style="padding:11px 14px;border-bottom:1px solid #f1f5f9;"><?= e($ev['unidad_destino'] ?: '—') ?></td>
                            <td style="padding:11px 14px;border-bottom:1px solid #f1f5f9;"><?= e($ev['fecha_envio']) ?></td>
                            <td style="padding:11px 14px;border-bottom:1px solid #f1f5f9;"><?= e(ucfirst($ev['estado'] ?: 'En tránsito')) ?></td>
                            <td style="padding:11px 14px;border-bottom:1px solid #f1f5f9;">
                                <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" title="Abrir recepción <?= e($raiz) ?>">
                                    <img src="<?= e($qrImg) ?>" width="54" height="54" alt="QR <?= e($ev['folio']) ?>" style="border:1px solid #e2e8f0;border-radius:6px;">
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . "/layout/footer.php"; ?>