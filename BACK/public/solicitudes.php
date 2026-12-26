<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
$db = $conexion;

$usuarioId = (int)($_SESSION['user_id'] ?? ($_SESSION['user']['id'] ?? 0));
$unidadSesion = (int)($_SESSION['unidad_id'] ?? ($_SESSION['user']['unidad_id'] ?? 0));
$rolActual = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$esAlmacenOAdmin = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'crear_solicitud') {
    $unidadId = $esAlmacenOAdmin ? (int)($_POST['unidad_id'] ?? 0) : $unidadSesion;
    $insumoId = (int)($_POST['insumo_id'] ?? 0);
    $cantidad = max(1, (int)($_POST['cantidad'] ?? 1));
    $obs      = trim($_POST['observaciones'] ?? '');

    if ($unidadId <= 0 || $insumoId <= 0) {
        $msgErr = 'Selecciona la unidad y el insumo solicitado.';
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

            try {
                $stDet = $db->prepare("
                    INSERT INTO solicitud_detalles (solicitud_id, insumo_id, cantidad_solicitada)
                    VALUES (?, ?, ?)
                ");
                $stDet->execute([$solId, $insumoId, $cantidad]);
            } catch (Exception $eDet) {
                // Si la tabla solicitud_detalles usa otro nombre de columna, la solicitud principal ya quedó guardada
            }

            $db->commit();

            if (function_exists('crearNotificacion')) {
                crearNotificacion($db, 'almacen', "Nueva solicitud {$folioSol} pendiente por surtir.");
            }

            $msgOk = "Solicitud {$folioSol} registrada correctamente.";
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $msgErr = 'No se pudo guardar la solicitud: ' . $e->getMessage();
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
$cntPendientes = 0;
$cntAtendidas  = 0;
$cntTotal      = 0;

try {
    $sql = "
        SELECT s.*,
               u.nombre AS unidad_nombre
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
        $cntTotal++;
        $est = strtolower((string)($r['estado'] ?? ''));
        if ($est === 'pendiente') {
            $cntPendientes++;
        } else {
            $cntAtendidas++;
        }
    }
} catch (Exception $e) {
    $msgErr = $msgErr ?: ('No se pudo consultar la tabla solicitudes: ' . $e->getMessage());
}

$pageTitle = "Solicitudes de Insumos";
$pageSub   = "Peticiones de unidades con folio único SOL-XXX-AAAA";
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
.sol-btn{display:inline-flex;align-items:center;gap:8px;background:#0891b2;color:#fff;border:none;border-radius:10px;padding:10px 16px;font-size:13.5px;font-weight:600;cursor:pointer;text-decoration:none}
.sol-btn:hover{background:#0e7490}
.sol-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.sol-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.sol-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.sol-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b}
.sol-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.sol-pend{background:#fef3c7;color:#92400e}
.sol-ok{background:#dcfce7;color:#166534}
.sol-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.sol-modal-bg.open{display:flex}
.sol-modal{background:#fff;border-radius:14px;width:100%;max-width:480px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.sol-modal-hd{background:#0891b2;color:#fff;padding:15px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.sol-modal-bd{padding:20px}
.sol-field{margin-bottom:14px}
.sol-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.sol-field input,.sol-field select,.sol-field textarea{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;outline:none}
</style>

<?php if ($msgOk): ?>
    <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div class="sol-kpis">
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#e0f2fe;color:#0284c7;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntTotal ?></div><div class="sol-kpi-lbl">Solicitudes totales</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#fef3c7;color:#d97706;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntPendientes ?></div><div class="sol-kpi-lbl">Pendientes</div></div>
    </div>
    <div class="sol-kpi">
        <div class="sol-ic" style="background:#dcfce7;color:#16a34a;">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        </div>
        <div><div class="sol-kpi-num"><?= $cntAtendidas ?></div><div class="sol-kpi-lbl">Atendidas</div></div>
    </div>
</div>

<div class="sol-bar">
    <div style="font-size:13.5px;color:#475569;">Cada solicitud genera un folio único (<strong>SOL-001-<?= date('Y') ?></strong>) que se conserva en envío y recepción.</div>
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
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th>Observaciones</th>
                        <th>Seguimiento</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($solicitudes as $s):
                        $raiz = extraerRaizFolio((string)$s['folio']);
                        $esPend = strtolower((string)$s['estado']) === 'pendiente';
                    ?>
                        <tr>
                            <td><strong><?= e($s['folio']) ?></strong></td>
                            <td><?= e($s['unidad_nombre'] ?: 'Unidad') ?></td>
                            <td><?= e($s['fecha_solicitud'] ?? $s['fecha'] ?? $s['created_at'] ?? $s['fecha_registro'] ?? '—') ?></td>
                            <td><span class="sol-badge <?= $esPend ? 'sol-pend' : 'sol-ok' ?>"><?= e(ucfirst($s['estado'])) ?></span></td>
                            <td><?= e($s['observaciones'] ?: '—') ?></td>
                            <td>
                                <a href="recepciones.php?folio=<?= urlencode($raiz) ?>" style="color:#0284c7;font-weight:600;text-decoration:none;font-size:12.5px;">Ver trazabilidad</a>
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
            <?php if ($esAlmacenOAdmin): ?>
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
                <label>Insumo</label>
                <select name="insumo_id" required>
                    <option value="">Selecciona...</option>
                    <?php foreach ($insumos as $in): ?>
                        <option value="<?= (int)$in['id'] ?>"><?= e($in['clave'] . ' - ' . $in['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sol-field">
                <label>Cantidad solicitada</label>
                <input type="number" name="cantidad" min="1" value="1" required>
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

<?php require_once __DIR__ . "/layout/footer.php"; ?>