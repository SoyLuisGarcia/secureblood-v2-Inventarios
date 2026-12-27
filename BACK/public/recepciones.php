<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
$db = $conexion;

$msgOk  = $_GET['ok'] ?? '';
$msgErr = $_GET['err'] ?? '';

$miUnidadId = $_SESSION['unidad_id'] ?? ($_SESSION['usuario']['unidad_id'] ?? null);
$esAdmin    = in_array(strtolower($_SESSION['rol'] ?? ($_SESSION['usuario']['rol'] ?? '')), ['admin', 'administrador', 'almacen'], true);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar_recepcion') {
    $envioId = (int)($_POST['envio_id'] ?? 0);
    if ($envioId > 0) {
        try {
            $stE = $db->prepare("SELECT * FROM envios WHERE id = ? LIMIT 1");
            $stE->execute([$envioId]);
            $ev = $stE->fetch(PDO::FETCH_ASSOC);

            if ($ev) {
                if (array_key_exists('estado', $ev)) {
                    $db->prepare("UPDATE envios SET estado = 'recibido' WHERE id = ?")->execute([$envioId]);
                }

                $stDet = $db->prepare("SELECT insumo_id, lote_id, cantidad_enviada FROM envio_detalles WHERE envio_id = ?");
                $stDet->execute([$envioId]);
                $dets = $stDet->fetchAll(PDO::FETCH_ASSOC);

                $insMov = $db->prepare("
                    INSERT INTO movimientos_inventario (insumo_id, lote_id, unidad_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id)
                    VALUES (?, ?, ?, 'entrada', ?, 'envio', ?, ?, ?)
                ");
                $obs = "Folio " . ($ev['folio'] ?? ('ENV-' . $envioId)) . ": Recepción confirmada por unidad";
                $uid = $_SESSION['usuario_id'] ?? ($_SESSION['usuario']['id'] ?? null);
                foreach ($dets as $d) {
                    $insMov->execute([
                        $d['insumo_id'],
                        $d['lote_id'],
                        $ev['unidad_destino_id'] ?? $miUnidadId,
                        $d['cantidad_enviada'],
                        $envioId,
                        $obs,
                        $uid
                    ]);
                }

                header("Location: recepciones.php?ok=" . urlencode("Recepción confirmada para folio " . ($ev['folio'] ?? $envioId)));
                exit;
            }
        } catch (Exception $e) {
            header("Location: recepciones.php?err=" . urlencode("Error al confirmar recepción: " . $e->getMessage()));
            exit;
        }
    }
    header("Location: recepciones.php?err=" . urlencode("Envío no válido."));
    exit;
}

$buscar = trim($_GET['q'] ?? '');
$raiz   = $buscar !== '' ? extraerRaizFolio($buscar) : '';

$envios = [];
try {
        // Asegurar columnas recibido_por y fecha_recepcion antes del SELECT
    try { $db->exec("ALTER TABLE envios ADD COLUMN recibido_por INT NULL"); } catch (Throwable $te) {}
    try { $db->exec("ALTER TABLE envios ADD COLUMN fecha_recepcion DATETIME NULL"); } catch (Throwable $te) {}
    $sql = "
        SELECT e.*, u.nombre AS unidad_destino,
               ue.nombre AS enviado_por_nombre,
               ur.nombre AS recibido_por_nombre
        FROM envios e
        LEFT JOIN unidades u ON u.id = e.unidad_destino_id
        LEFT JOIN users ue ON ue.id = e.usuario_id
        LEFT JOIN users ur ON ur.id = e.recibido_por
        WHERE e.estado = 'recibido'
    ";
    $params = [];

    if (!$esAdmin && $miUnidadId) {
        $sql .= " AND e.unidad_destino_id = ?";
        $params[] = (int)$miUnidadId;
    }
    if ($raiz !== '') {
        $sql .= " AND (e.folio LIKE ? OR u.nombre LIKE ?)";
        $params[] = '%' . $buscar . '%';
        $params[] = '%' . $buscar . '%';
    }
    $perPageRc = 10;
    $pageRc = max(1, (int)($_GET['p'] ?? 1));
    $offsetRc = ($pageRc - 1) * $perPageRc;
    $totalRc = 0;
    try {
        $sqlCount = preg_replace('/SELECT\s+.*?\s+FROM/is', 'SELECT COUNT(*) FROM', $sql, 1);
        $stCnt = $db->prepare($sqlCount);
        $stCnt->execute($params);
        $totalRc = (int)$stCnt->fetchColumn();
    } catch (Throwable $tc) {}
    $totalPagesRc = max(1, (int)ceil($totalRc / $perPageRc));
    $sql .= " ORDER BY e.id DESC LIMIT {$perPageRc} OFFSET {$offsetRc}";

    $st = $db->prepare($sql);
    $st->execute($params);
    $envios = $st->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $msgErr = "No se pudieron cargar los envíos: " . $e->getMessage();
}

$pageTitle = "Recepciones";
$pageSub   = "Confirmación de envíos recibidos en unidad";
$active    = "recepciones";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.rc-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.rc-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.rc-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.rc-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b}
.rc-btn{background:#0891b2;color:#fff;border:none;border-radius:8px;padding:7px 13px;font-size:12.5px;font-weight:600;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center}
.rc-ok{background:#dcfce7;color:#166534;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600}
.rc-pend{background:#fef3c7;color:#92400e;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<form method="GET" style="display:flex;gap:10px;align-items:center;flex-wrap:nowrap;margin-bottom:16px;" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px">
    <input type="text" name="q" value="<?= e($buscar) ?>" placeholder="Buscar por folio o unidad..." style="background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:9px 12px;min-width:260px;font-size:13.5px">
    <button type="submit" class="rc-btn">Filtrar</button>
    <?php if ($buscar !== ''): ?>
        <a href="recepciones.php" class="rc-btn" style="background:#f1f5f9;color:#334155">Limpiar</a>
    <?php endif; ?>
</form>

<div class="rc-card">
    <?php if (empty($envios)): ?>
        <div style="padding:38px 20px;text-align:center;color:#64748b;font-size:14px">No hay envíos pendientes ni recibidos para mostrar.</div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="rc-tbl">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Unidad Destino</th>
                        <th>Insumos recibidos</th>
                        <th>Enviado por / Recibió</th>
                        <th>Fecha recepción</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($envios as $ev): ?>
                        <?php $estado = strtolower((string)($ev['estado'] ?? 'en_transito')); ?>
                        <tr>
                            <td style="font-weight:700"><?= e($ev['folio'] ?? ('ENV-' . $ev['id'])) ?></td>
                            <td><?= e($ev['unidad_destino'] ?? 'N/A') ?></td>
                            <td style="font-size:12.5px;color:#334155;">
                                <?php
                                    try {
                                        $stDR = $db->prepare("SELECT d.cantidad_enviada AS cantidad, i.nombre AS insumo_nombre FROM envio_detalles d LEFT JOIN insumos i ON i.id = d.insumo_id WHERE d.envio_id = ?");
                                        $stDR->execute([(int)$ev['id']]);
                                        $drRows = $stDR->fetchAll(PDO::FETCH_ASSOC);
                                        if ($drRows) {
                                            foreach ($drRows as $dr) {
                                                echo "• " . e($dr['insumo_nombre'] ?? 'Insumo') . ": <strong>" . (int)($dr['cantidad'] ?? 0) . "</strong><br>";
                                            }
                                        } else {
                                            echo e($ev['observaciones'] ?? '—');
                                        }
                                        if (!empty($ev['observaciones']) && strpos($ev['observaciones'], '[INCIDENCIA]') !== false) {
                                            echo '<div style="margin-top:4px;font-size:11.5px;color:#b45309;background:#fef3c7;padding:3px 6px;border-radius:6px;display:inline-block;">' . e($ev['observaciones']) . '</div>';
                                        }
                                    } catch (Throwable $de) { echo '—'; }
                                ?>
                            </td>
                            <td style="font-size:12px;color:#334155;line-height:1.4;">
                                <div><strong>Envió:</strong> <?= e($ev['enviado_por_nombre'] ?? '—') ?></div>
                                <div><strong>Recibió:</strong> <?= e($ev['recibido_por_nombre'] ?? '—') ?></div>
                            </td>
                            <td><?= e($ev['fecha_recepcion'] ?? $ev['fecha_envio'] ?? $ev['created_at'] ?? '-') ?></td>
                            <td>
                                <?php if ($estado === 'recibido' || $estado === 'entregado'): ?>
                                    <span class="rc-ok">Recibido</span>
                                <?php else: ?>
                                    <span class="rc-pend"><?= e(ucfirst($estado)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="display:flex;gap:8px;flex-wrap:wrap">
                                <?php if ($estado !== 'recibido' && $estado !== 'entregado'): ?>
                                    <form method="POST" style="margin:0" onsubmit="this.querySelector('button').disabled=true;">
                                        <input type="hidden" name="accion" value="confirmar_recepcion">
                                        <input type="hidden" name="envio_id" value="<?= (int)$ev['id'] ?>">
                                        <button type="submit" class="rc-btn" style="background:#16a34a">Confirmar recepción</button>
                                    </form>
                                <?php endif; ?>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                    <a href="envio_pdf_atr.php?id=<?= (int)$ev['id'] ?>" target="_blank" class="rc-btn">PDF comprobante</a>
                                    <a href="kardex.php?q=<?= urlencode($ev['folio'] ?? '') ?>" class="rc-btn" style="background:#f1f5f9;color:#0f172a">Ver en Kardex</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
setInterval(() => {
    const tag = (document.activeElement?.tagName || '').toLowerCase();
    if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') {
        window.location.reload();
    }
}, 15000);
</script>

<?php require_once __DIR__ . "/layout/footer.php"; ?>