<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../config/folios_helper.php";
require_once __DIR__ . "/../config/notificaciones_helper.php";
require_once __DIR__ . "/../controllers/enviosController.php";
$db = $conexion;

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'registrar_prestamo') {
    $origenId  = (int)($_POST['unidad_origen_id'] ?? 0);
    $destinoId = (int)($_POST['unidad_destino_id'] ?? 0);
    $insumoId  = (int)($_POST['insumo_id'] ?? 0);
    $cantidad  = (int)($_POST['cantidad'] ?? 0);
    $obs       = trim((string)($_POST['observaciones'] ?? ''));
    $uidPrest  = (int)($_SESSION['usuario_id'] ?? $_SESSION['usuario']['id'] ?? $_SESSION['user']['id'] ?? 0);

    try {
        if ($origenId <= 0 || $destinoId <= 0 || $origenId === $destinoId || $insumoId <= 0 || $cantidad <= 0) {
            throw new InvalidArgumentException("Completa origen, destino distinto, insumo y cantidad válida para el préstamo.");
        }
        $resP = crearEnvioPDO($db, [
            'unidad_origen_id'  => $origenId,
            'unidad_destino_id' => $destinoId,
            'tipo_movimiento'   => 'prestamo',
            'usuario_id'        => $uidPrest ?: null,
            'observaciones'     => $obs !== '' ? "[PRÉSTAMO] {$obs}" : "[PRÉSTAMO] Préstamo entre hospitales",
            'items'             => [[
                'insumo_id' => $insumoId,
                'lote_id'   => null, // FEFO automático
                'cantidad'  => $cantidad,
            ]],
        ]);
        $msgOk = "Préstamo registrado con folio {$resP['folio']} (FEFO, estado: En tránsito).";
    } catch (Throwable $ep) {
        $msgErr = "No se pudo registrar el préstamo: " . $ep->getMessage();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'confirmar_envio') {
    $envioId = (int)($_POST['envio_id'] ?? 0);
    if ($envioId > 0) {
        try {
            $stE = $db->prepare("SELECT * FROM envios WHERE id = ? LIMIT 1");
            $stE->execute([$envioId]);
            $ev = $stE->fetch(PDO::FETCH_ASSOC);

            if ($ev && strtolower((string)$ev['estado']) !== 'recibido') {
                $db->beginTransaction();
                // Asegurar columnas recibido_por y fecha_recepcion
                try { $db->exec("ALTER TABLE envios ADD COLUMN recibido_por INT NULL"); } catch (Throwable $te) {}
                try { $db->exec("ALTER TABLE envios ADD COLUMN fecha_recepcion DATETIME NULL"); } catch (Throwable $te) {}
                $uidConfirma = (int)($_SESSION['usuario_id'] ?? $_SESSION['usuario']['id'] ?? $_SESSION['user']['id'] ?? 1);
                $estadoRecInput = trim((string)($_POST['estado_recepcion'] ?? 'completo'));
                $obsRecInput = trim((string)($_POST['obs_recepcion'] ?? ''));
                if ($estadoRecInput === 'con_observaciones' && $obsRecInput !== '') {
                    $obsFinal = trim((string)($ev['observaciones'] ?? ''));
                    $obsNueva = "[INCIDENCIA] " . $obsRecInput;
                    $obsGuardar = $obsFinal !== '' ? ($obsFinal . " | " . $obsNueva) : $obsNueva;
                    $stUp = $db->prepare("UPDATE envios SET estado = 'recibido', observaciones = ?, recibido_por = ?, fecha_recepcion = NOW() WHERE id = ?");
                    $stUp->execute([$obsGuardar, $uidConfirma, $envioId]);
                } else {
                    $stUp = $db->prepare("UPDATE envios SET estado = 'recibido', recibido_por = ?, fecha_recepcion = NOW() WHERE id = ?");
                    $stUp->execute([$uidConfirma, $envioId]);
                }

                // Sincronizar estatus en tabla solicitudes (de 'en_envio' -> 'surtida')
                $folioSol = transformarFolio((string)$ev['folio'], 'SOL');
                $stUpSol = $db->prepare("UPDATE solicitudes SET estado = 'surtida' WHERE folio = ?");
                $stUpSol->execute([$folioSol]);

                // Sumar insumos recibidos a existencias de la unidad destino
                $unidadDestId = (int)($ev['unidad_destino_id'] ?? 0);
                if ($unidadDestId > 0) {
                    $stDetSum = $db->prepare("SELECT insumo_id, lote_id, cantidad_enviada FROM envio_detalles WHERE envio_id = ?");
                    $stDetSum->execute([$envioId]);
                    $detallesSum = $stDetSum->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($detallesSum as $ds) {
                        $insIdSum  = (int)($ds['insumo_id'] ?? 0);
                        $cantSum   = (int)($ds['cantidad_enviada'] ?? 0);
                        $loteIdSum = (int)($ds['lote_id'] ?? 0);
                        if ($insIdSum <= 0 || $cantSum <= 0) continue;

                        if ($loteIdSum <= 0) {
                            $stL = $db->prepare("SELECT id FROM insumo_lotes WHERE insumo_id = ? ORDER BY fecha_caducidad ASC LIMIT 1");
                            $stL->execute([$insIdSum]);
                            $loteIdSum = (int)$stL->fetchColumn();
                        }

                        if ($loteIdSum > 0) {
                            $stExU = $db->prepare("SELECT id FROM existencias WHERE unidad_id = ? AND insumo_id = ? AND lote_id = ? LIMIT 1");
                            $stExU->execute([$unidadDestId, $insIdSum, $loteIdSum]);
                            $exIdU = (int)$stExU->fetchColumn();
                            if ($exIdU > 0) {
                                $db->prepare("UPDATE existencias SET cantidad = cantidad + ? WHERE id = ?")->execute([$cantSum, $exIdU]);
                            } else {
                                $db->prepare("INSERT INTO existencias (unidad_id, insumo_id, lote_id, cantidad) VALUES (?, ?, ?, ?)")
                                   ->execute([$unidadDestId, $insIdSum, $loteIdSum, $cantSum]);
                            }
                            try {
                                $db->prepare("INSERT INTO movimientos_inventario (unidad_id, insumo_id, lote_id, tipo, cantidad, referencia_tipo, referencia_id, observaciones, usuario_id) VALUES (?, ?, ?, 'recepcion', ?, 'envio', ?, ?, ?)")
                                   ->execute([$unidadDestId, $insIdSum, $loteIdSum, $cantSum, $envioId, 'Recepcion confirmada de envio', $uidConfirma]);
                            } catch (Throwable $tm) {}
                        }
                    }
                }
                $db->commit();

                if (function_exists('crearNotificacion')) {
                    try {
                        $folioRec = transformarFolio((string)$ev['folio'], 'REC');
                        $uidActual = (int)($_SESSION['usuario_id'] ?? $_SESSION['usuario']['id'] ?? 1);
$destUids = [$uidActual];
try {
    if (!empty($ev['unidad_destino_id'])) {
        $stDest = $db->prepare("SELECT id FROM users WHERE unidad_id = ?");
        $stDest->execute([(int)$ev['unidad_destino_id']]);
        foreach ($stDest->fetchAll(PDO::FETCH_COLUMN) as $duid) {
            $duid = (int)$duid;
            if ($duid > 0 && !in_array($duid, $destUids, true)) $destUids[] = $duid;
        }
    }
    $stAdmins = $db->query("SELECT id FROM users WHERE LOWER(TRIM(rol)) IN ('admin', 'administrador', 'almacen')");
    if ($stAdmins) {
        foreach ($stAdmins->fetchAll(PDO::FETCH_COLUMN) as $auid) {
            $auid = (int)$auid;
            if ($auid > 0 && !in_array($auid, $destUids, true)) $destUids[] = $auid;
        }
    }
    if (false) {
        foreach ([] as $duid) {
            $duid = (int)$duid;
            if ($duid > 0 && !in_array($duid, $destUids, true)) $destUids[] = $duid;
        }
    }
} catch (Throwable $ue) {}
foreach ($destUids as $duid) {
    crearNotificacion($db, $duid, 'recepcion', 'media', 'Recepción confirmada', "Envío {$ev['folio']} confirmado como recibido ({$folioRec}).", 'envios.php');
}
                    } catch (Throwable $ne) {}
                }
                $msgOk = "Recepción confirmada para el envío {$ev['folio']}.";
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            $msgErr = "No se pudo confirmar el envío: " . $e->getMessage();
        }
    }
}

$envios = [];
$detallesPorEnvio = [];
try {
    $perPageEv = 10;
$pageEv = max(1, (int)($_GET['p'] ?? 1));
$offsetEv = ($pageEv - 1) * $perPageEv;
$totalEv = 0;
try { $totalEv = (int)$db->query("SELECT COUNT(*) FROM envios")->fetchColumn(); } catch (Throwable $te) {}
$totalPagesEv = max(1, (int)ceil($totalEv / $perPageEv));
    $envios = $db->query("
        SELECT e.*, u.nombre AS unidad_destino
        FROM envios e
        LEFT JOIN unidades u ON u.id = e.unidad_destino_id
        ORDER BY e.id DESC LIMIT $perPageEv OFFSET $offsetEv
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($envios as $ev) {
        $eid = (int)$ev['id'];
        $items = [];
        try {
            $stD = $db->prepare("
                SELECT d.cantidad_enviada AS cantidad, i.clave, i.nombre AS insumo_nombre, l.numero_lote
                FROM envio_detalles d
                LEFT JOIN insumos i ON i.id = d.insumo_id
                LEFT JOIN insumo_lotes l ON l.id = d.lote_id
                WHERE d.envio_id = ?
            ");
            $stD->execute([$eid]);
            $items = $stD->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $eD) {}

        if (empty($items) && !empty($ev['folio'])) {
            try {
                $stM = $db->prepare("
                    SELECT m.cantidad, i.clave, i.nombre AS insumo_nombre, l.numero_lote
                    FROM movimientos_inventario m
                    LEFT JOIN insumos i ON i.id = m.insumo_id
                    LEFT JOIN insumo_lotes l ON l.id = m.lote_id
                    WHERE m.observaciones LIKE ?
                ");
                $stM->execute(['%' . $ev['folio'] . '%']);
                $items = $stM->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $eM) {}
        }
        $detallesPorEnvio[$eid] = $items;
    }
} catch (Exception $e) {
    $msgErr = $e->getMessage();
}

$pageTitle = "Envíos y Comprobantes";
$pageSub   = "Revisa los insumos enviados, confirma la recepción y genera tu vale PDF";
$active    = "envios";
require_once __DIR__ . "/layout/header.php";
?>

<style>
.ev-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.ev-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.ev-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.ev-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b}
.ev-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:8px;font-size:12.5px;font-weight:600;border:none;cursor:pointer;text-decoration:none}
.ev-btn-ok{background:#0891b2;color:#fff}
.ev-btn-pdf{background:#f1f5f9;color:#0f172a;border:1px solid #cbd5e1}
.ev-badge{display:inline-flex;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
.ev-st-tr{background:#e0f2fe;color:#0369a1}
.ev-st-ok{background:#dcfce7;color:#166534}
.ev-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.ev-modal-bg.open{display:flex}
.ev-modal{background:#fff;border-radius:14px;width:100%;max-width:540px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.ev-modal-hd{background:#0891b2;color:#fff;padding:14px 20px;display:flex;justify-content:space-between;align-items:center;font-weight:700}
.ev-modal-bd{padding:20px}
</style>

<?php if ($msgOk): ?>
  <div style="background:#dcfce7;color:#166534;border:1px solid #bbf7d0;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
  <div style="background:#fee2e2;color:#991b1b;border:1px solid #fecaca;padding:12px 16px;border-radius:10px;margin-bottom:14px;font-size:13.5px;"><?= e($msgErr) ?></div>
<?php endif; ?>

<div style="background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 20px;margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
  <div style="font-size:13.5px;color:#475569;">
    Verifica los insumos recibidos antes de confirmar y descarga el <strong>PDF de comprobación</strong> para firmas.
  </div>
  <a href="inventario.php" class="ev-btn ev-btn-ok">Registrar Salida / Envío</a>
</div>

<div class="ev-card">
  <?php if (empty($envios)): ?>
    <div style="padding:38px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay envíos registrados.</div>
  <?php else: ?>
    <div style="overflow-x:auto">
      <table class="ev-tbl">
        <thead>
          <tr>
            <th>Folio</th>
            <th>Unidad destino</th>
            <th>Insumos / Descripción</th>
            <th>Fecha</th>
            <th>Estado</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($envios as $ev):
            $eid = (int)$ev['id'];
            $estRaw = strtolower((string)($ev['estado'] ?? 'en_transito'));
            $esRecibido = ($estRaw === 'recibido');
            $itemsJson = htmlspecialchars(json_encode($detallesPorEnvio[$eid] ?? [], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
          ?>
            <tr>
              <td><strong><?= e($ev['folio']) ?></strong></td>
              <td><?= e($ev['unidad_destino'] ?: '—') ?></td>
              <td style="font-size:12.5px;color:#334155;">
                <?php
                  $listaDet = $detallesPorEnvio[$eid] ?? [];
                  if (!empty($listaDet)) {
                    foreach ($listaDet as $dItem) {
                      $nomItem = e($dItem['insumo_nombre'] ?? 'Insumo');
                      $cantItem = (int)($dItem['cantidad'] ?? 0);
                      echo "• {$nomItem}: <strong>{$cantItem}</strong><br>";
                    }
                  } else {
                    echo e($ev['observaciones'] ?? '—');
                  }
                ?>
              </td>
              <td><?= e($ev['fecha_envio'] ?? '—') ?></td>
              <td>
                <span class="ev-badge <?= $esRecibido ? 'ev-st-ok' : 'ev-st-tr' ?>">
                  <?= e(ucfirst(str_replace('_', ' ', $estRaw))) ?>
                </span>
              </td>
              <td>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                  <?php if (!$esRecibido): ?>
                    <button type="button" class="ev-btn ev-btn-ok"
                            onclick='abrirConfirmar(<?= $eid ?>, <?= json_encode($ev["folio"]) ?>, <?= json_encode($ev["unidad_destino"] ?: "") ?>, <?= $itemsJson ?>)'>
                      Revisar / Confirmar
                    </button>
                  <?php endif; ?>
                  <!-- <a href="envio_pdf.php?id=<?= $eid ?>" target="_blank" class="ev-btn ev-btn-pdf"> -->
                  <!-- <a href="../reportes/reporte_atr.php?id=<?= $eid ?>" target="_blank" class="ev-btn ev-btn-pdf"> -->
                  <?php if ($esRecibido): ?>
                    <a href="recepciones.php?buscar=<?= urlencode($ev['folio'] ?? '') ?>" class="ev-btn ev-btn-pdf">
                      Ver en Recepciones
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="ev-modal-bg" id="modalConfEnv">
  <div class="ev-modal">
    <div class="ev-modal-hd">
      <span id="mcTitulo">Revisar envío</span>
      <button type="button" onclick="cerrarConfirmar()" style="background:none;border:none;color:#fff;font-size:20px;cursor:pointer;">&times;</button>
    </div>
    <div class="ev-modal-bd">
      <div id="mcSub" style="font-size:13px;color:#475569;margin-bottom:12px;"></div>
      <div id="mcLista" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;margin-bottom:16px;"></div>
      <form method="POST" style="display:flex;justify-content:flex-end;gap:10px;">
        <input type="hidden" name="accion" value="confirmar_envio">
        <input type="hidden" name="envio_id" id="mcEnvioId" value="">
        <div style="width:100%;margin-bottom:10px;text-align:left;">
          <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Estado de la entrega:</label>
          <select name="estado_recepcion" id="mcEstadoRec" onchange="toggleObsRec()" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;">
            <option value="completo">Recibido completo (sin incidencias)</option>
            <option value="con_observaciones">Recibido con observaciones / faltantes</option>
          </select>
          <textarea name="obs_recepcion" id="mcObsRec" rows="2" placeholder="Describe qué insumo faltó o llegó con detalle..." style="display:none;width:100%;margin-top:8px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;box-sizing:border-box;"></textarea>
        </div>
        <button type="button" onclick="cerrarConfirmar()" class="ev-btn ev-btn-pdf">Cancelar</button>
        <button type="submit" class="ev-btn ev-btn-ok">Confirmar que todo está bien</button>
      </form>
    </div>
  </div>
</div>

<!-- Modal Préstamo entre hospitales (FEFO automático) -->
<div id="modalPrestamo" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:9999;align-items:center;justify-content:center;padding:16px;">
  <div style="background:#fff;border-radius:14px;max-width:520px;width:100%;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,.25);">
    <div style="background:#0f172a;color:#fff;padding:14px 18px;display:flex;align-items:center;justify-content:space-between;">
      <strong>Registrar préstamo entre unidades (FEFO)</strong>
      <button type="button" onclick="cerrarPrestamo()" style="background:none;border:none;color:#fff;font-size:22px;cursor:pointer;">&times;</button>
    </div>
    <form method="POST" style="padding:18px;display:grid;gap:12px;">
      <input type="hidden" name="accion" value="registrar_prestamo">
      <?php
        $unidadesPrest = [];
        $insumosPrest  = [];
        try {
            $unidadesPrest = $db->query("SELECT id, nombre, tipo FROM unidades WHERE activo = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $tu) {
            try { $unidadesPrest = $db->query("SELECT id, nombre FROM unidades ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $tu2) {}
        }
        try {
            $insumosPrest = $db->query("SELECT id, clave, nombre FROM insumos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $ti) {}
      ?>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div>
          <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Unidad origen</label>
          <select name="unidad_origen_id" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;">
            <option value="">Selecciona origen...</option>
            <?php foreach ($unidadesPrest as $up): ?>
              <option value="<?= (int)$up['id'] ?>"><?= e($up['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Unidad destino</label>
          <select name="unidad_destino_id" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;">
            <option value="">Selecciona destino...</option>
            <?php foreach ($unidadesPrest as $up): ?>
              <option value="<?= (int)$up['id'] ?>"><?= e($up['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:2fr 1fr;gap:10px;">
        <div>
          <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Insumo</label>
          <select name="insumo_id" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;">
            <option value="">Selecciona insumo...</option>
            <?php foreach ($insumosPrest as $ip): ?>
              <option value="<?= (int)$ip['id'] ?>"><?= e(($ip['clave'] ? $ip['clave'] . ' · ' : '') . $ip['nombre']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Cantidad</label>
          <input type="number" name="cantidad" min="1" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;box-sizing:border-box;">
        </div>
      </div>
      <div>
        <label style="display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:4px;">Observaciones</label>
        <textarea name="observaciones" rows="2" placeholder="Motivo del préstamo o folio de referencia..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;box-sizing:border-box;"></textarea>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:4px;">
        <button type="button" onclick="cerrarPrestamo()" class="ev-btn ev-btn-pdf">Cancelar</button>
        <button type="submit" class="ev-btn ev-btn-ok">Registrar préstamo</button>
      </div>
    </form>
  </div>
</div>
<script>
function abrirConfirmar(id, folio, unidad, items) {
  document.getElementById('mcEnvioId').value = id;
  document.getElementById('mcTitulo').textContent = 'Revisar envío ' + folio;
  document.getElementById('mcSub').textContent = 'Verifica que los siguientes insumos coincidan con lo entregado a ' + (unidad || 'la unidad') + ':';

  let html = '<table style="width:100%;border-collapse:collapse;font-size:13px;">';
  html += '<thead><tr style="background:#f8fafc;color:#475569;"><th style="text-align:left;padding:8px 12px;">Insumo</th><th style="text-align:left;padding:8px 12px;">Lote</th><th style="text-align:right;padding:8px 12px;">Cant.</th></tr></thead><tbody>';
  if (!items || !items.length) {
    html += '<tr><td colspan="3" style="padding:14px;text-align:center;color:#64748b;">No se encontró desglose de insumos, pero puedes confirmar el folio.</td></tr>';
  } else {
    items.forEach(it => {
      const nom = (it.clave ? it.clave + ' · ' : '') + (it.insumo_nombre || 'Insumo');
      html += `<tr style="border-top:1px solid #e2e8f0;"><td style="padding:8px 12px;">${nom}</td><td style="padding:8px 12px;">${it.numero_lote || '—'}</td><td style="padding:8px 12px;text-align:right;font-weight:700;">${it.cantidad || 0}</td></tr>`;
    });
  }
  html += '</tbody></table>';
  document.getElementById('mcLista').innerHTML = html;
  document.getElementById('modalConfEnv').classList.add('open');
}
function cerrarConfirmar() {
  document.getElementById('modalConfEnv').classList.remove('open');
}
function abrirPrestamo() {
  const m = document.getElementById('modalPrestamo');
  if (m) m.style.display = 'flex';
}
function cerrarPrestamo() {
  const m = document.getElementById('modalPrestamo');
  if (m) m.style.display = 'none';
}function toggleObsRec(){var s=document.getElementById('mcEstadoRec'),t=document.getElementById('mcObsRec');if(s&&t){t.style.display=(s.value==='con_observaciones')?'block':'none';t.required=(s.value==='con_observaciones');}}
</script>

<?php require_once __DIR__ . "/layout/footer.php"; ?>