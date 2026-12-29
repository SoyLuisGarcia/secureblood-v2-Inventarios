<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

// 1. PROTECCIÓN ESTRICTA: SOLO ADMIN / SUPERADMIN (SOLO LECTURA, INMUTABLE)
$rolUser = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));
if (!in_array($rolUser, ['admin', 'superadmin'], true)) {
    header("Location: dashboard.php");
    exit;
}

// 2. RECIBIR PARÁMETROS DE FILTRADO Y RESALTADO (NOM-024)
$filtro      = $_GET['filtro'] ?? 'todos';
$q           = trim($_GET['q'] ?? '');
$desde       = trim($_GET['desde'] ?? '');
$hasta       = trim($_GET['hasta'] ?? '');
$highlightId = (int)($_GET['hl'] ?? 0);
$exportCsv   = ($_GET['export'] ?? '') === 'csv';

$conds  = [];
$params = [];

if ($filtro === 'criticos') {
    $conds[] = "accion IN ('LOGIN_FALLIDO', 'BLOQUEO', 'RECUPERACION_PASS', 'IP_SOSPECHOSA')";
} elseif ($filtro === 'exito') {
    $conds[] = "accion = 'LOGIN_EXITO'";
} elseif ($filtro === 'logout') {
    $conds[] = "accion IN ('LOGOUT', 'CERRAR_SESION', 'CIERRE_INACTIVIDAD_HIPAA')";
}

if ($q !== '') {
    $conds[] = "(correo LIKE ? OR accion LIKE ? OR detalles LIKE ?)";
    $like = "%{$q}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($desde !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
    $conds[] = "fecha_hora >= ?";
    $params[] = $desde . " 00:00:00";
}

if ($hasta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
    $conds[] = "fecha_hora <= ?";
    $params[] = $hasta . " 23:59:59";
}

$whereSql = $conds ? ("WHERE " . implode(" AND ", $conds)) : "";
$limitSql = $exportCsv ? "LIMIT 5000" : "LIMIT 100";

// 3. CONSULTAR LA BITÁCORA CON FILTROS
try {
    $stmt = $conexion->prepare("SELECT * FROM bitacora_accesos $whereSql ORDER BY fecha_hora DESC $limitSql");
    $stmt->execute($params);
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $registros = [];
    $errorDB = true;
}

// 4. EXPORTAR CSV (ANTES DE IMPRIMIR HEADER HTML)
if ($exportCsv && empty($errorDB)) {
    $filename = "bitacora_atr_" . date('Y-m-d_His') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "\xEF\xBB\xBF";
    echo "<html><head><meta charset='UTF-8'></head><body>";
    echo "<table border='1' cellspacing='0' cellpadding='6' style='border-collapse:collapse; font-family:Calibri,Arial,sans-serif; font-size:11pt;'>";
    echo "<tr><th colspan='9' style='background:#0f172a; color:#ffffff; font-size:13pt; padding:10px; text-align:left;'>SecureBlood — Bitácora de Auditoría y Accesos</th></tr>";
    echo "<tr><td colspan='9' style='background:#f1f5f9; color:#334155; font-size:10pt;'>Generado el: " . date('d/m/Y H:i:s') . " (Hora de México) | Registros exportados: " . count($registros) . "</td></tr>";
    echo "<tr style='background:#0e747e; color:#ffffff; font-weight:bold; text-align:center;'>";
    echo "<th>ID</th>";
    echo "<th style='width:105px;'>Fecha</th>";
    echo "<th style='width:95px;'>Hora</th>";
    echo "<th>Usuario ID</th>";
    echo "<th style='width:220px;'>Correo</th>";
    echo "<th>Rol</th>";
    echo "<th style='width:130px;'>Dirección IP</th>";
    echo "<th style='width:170px;'>Acción</th>";
    echo "<th style='width:380px;'>Detalles</th>";
    echo "</tr>";

    $i = 0;
    foreach ($registros as $r) {
        $bg = ($i % 2 === 0) ? '#ffffff' : '#f8fafc';
        $ts = strtotime((string)($r['fecha_hora'] ?? ''));
        $fecha = $ts ? date('d/m/Y', $ts) : ($r['fecha_hora'] ?? '');
        $hora  = $ts ? date('H:i:s', $ts) : '';
        $det = str_replace(['ContraseÃ±a', 'sesiÃ³n', 'dÃas'], ['Contraseña', 'sesión', 'días'], (string)($r['detalles'] ?? ''));

        echo "<tr style='background:$bg;'>";
        echo "<td style='text-align:center;'>" . htmlspecialchars((string)($r['id'] ?? '')) . "</td>";
        echo "<td style='text-align:center; mso-number-format:\"@\";'>" . htmlspecialchars($fecha) . "</td>";
        echo "<td style='text-align:center; mso-number-format:\"@\";'>" . htmlspecialchars($hora) . "</td>";
        echo "<td style='text-align:center;'>" . htmlspecialchars((string)($r['usuario_id'] ?? '')) . "</td>";
        echo "<td>" . htmlspecialchars((string)($r['correo'] ?? '')) . "</td>";
        echo "<td style='text-align:center;'>" . htmlspecialchars(strtoupper((string)($r['rol'] ?? ''))) . "</td>";
        echo "<td style='text-align:center; mso-number-format:\"@\";'>" . htmlspecialchars((string)($r['ip_direccion'] ?? '')) . "</td>";
        echo "<td style='text-align:center; font-weight:bold;'>" . htmlspecialchars((string)($r['accion'] ?? '')) . "</td>";
        echo "<td>" . htmlspecialchars($det) . "</td>";
        echo "</tr>";
        $i++;
    }
    echo "</table></body></html>";
    exit;
}

$pageTitle = "Bitácora de Accesos";
$pageSub   = "Registro de auditoría y seguridad del sistema (solo lectura)";
$active    = "bitacora";

require_once __DIR__ . "/layout/header.php";

$qsFiltro = http_build_query([
    'filtro' => $filtro,
    'q'      => $q,
    'desde'  => $desde,
    'hasta'  => $hasta,
]);
?>

<style>
.bit-card { background: var(--card); border-radius: 14px; box-shadow: 0 4px 18px rgba(0,0,0,.05); overflow: hidden; margin-top: 10px; }
.bit-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
.bit-table th { background: #f8fafc; color: #475569; font-weight: 700; padding: 14px 20px; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; border-bottom: 2px solid #e2e8f0; }
.bit-table td { padding: 14px 20px; border-bottom: 1px solid #f1f5f9; color: #334155; vertical-align: middle; transition: background 1s ease; }
.bit-table tr:hover td { background: #f8fafc; }

/* Efecto de resaltado al venir de una notificación */
.highlight-row td { background-color: #fef08a !important; }

.badge-accion { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 20px; font-size: 11px; font-weight: 800; letter-spacing: 0.5px; }
.badge-accion.exito { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.badge-accion.fallo { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
.badge-accion.bloqueo { background: #ffedd5; color: #9a3412; border: 1px solid #fed7aa; }
.badge-accion.logout { background: #e0f2fe; color: #075985; border: 1px solid #bae6fd; }

.rol-tag { background: #f1f5f9; color: #475569; padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
.ip-text { font-family: monospace; background: #f1f5f9; padding: 3px 6px; border-radius: 4px; font-size: 12px; color: #64748b; }
.time-text { font-size: 12.5px; color: #64748b; font-weight: 600; white-space: nowrap; }
.detail-text { font-size: 13px; color: #475569; max-width: 300px; line-height: 1.4; }

.filter-bar { display:flex; gap:10px; padding: 16px 20px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
.btn-filter { padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; text-decoration: none; color: #475569; background: #fff; border: 1px solid #cbd5e1; transition: .2s; }
.btn-filter:hover { background: #e2e8f0; }
.btn-filter.active { background: var(--primary); color: #fff; border-color: var(--primary); }
.btn-filter.danger-active { background: var(--danger); color: #fff; border-color: var(--danger); }

@media (max-width: 900px) {
    .hide-mob { display: none; }
    .bit-table th, .bit-table td { padding: 12px 10px; }
}
</style>

<div class="bit-card">
    <div style="padding: 20px; border-bottom: 1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h3 style="font-size:16px; font-weight:700; color:#0f172a; display:flex; align-items:center; gap:8px;">
            <?= icono('shield', 18) ?> Monitoreo de Accesos (100 recientes)
        </h3>
    </div>
    
    <!-- BARRA DE FILTROS DE SEGURIDAD -->
    <div class="filter-bar">
        <a href="bitacora.php?filtro=todos" class="btn-filter <?= $filtro === 'todos' ? 'active' : '' ?>">Ver Todos</a>
        <a href="bitacora.php?filtro=criticos" class="btn-filter <?= $filtro === 'criticos' ? 'danger-active' : '' ?>">🚨 Alertas Críticas</a>
        <a href="bitacora.php?filtro=exito" class="btn-filter <?= $filtro === 'exito' ? 'active' : '' ?>">Solo Accesos Exitosos</a>
        <a href="bitacora.php?filtro=logout" class="btn-filter <?= $filtro === 'logout' ? 'active' : '' ?>">Cierres de Sesión</a>
    </div>

    <div style="overflow-x: auto;">
                <form id="bitFilterForm" method="GET" action="bitacora.php" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin:14px 0 18px 0;padding:12px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
            <input type="hidden" name="filtro" value="<?= htmlspecialchars($filtro) ?>">
            <div style="flex:1;min-width:200px;">
                <label style="display:block;font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;margin-bottom:4px;">Usuario / Correo / Detalle</label>
                <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="" style="width:100%;padding:7px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
            </div>
            <div>
                <label style="display:block;font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;margin-bottom:4px;">Desde</label>
                <input type="date" name="desde" value="<?= htmlspecialchars($desde) ?>" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
            </div>
            <div>
                <label style="display:block;font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;margin-bottom:4px;">Hasta</label>
                <input type="date" name="hasta" value="<?= htmlspecialchars($hasta) ?>" style="padding:6px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
            </div>
            <button type="submit" style="padding:8px 14px;border:0;border-radius:6px;background:#0e747e;color:#fff;font-weight:600;cursor:pointer;font-size:13px;">Filtrar</button>
            <a href="bitacora.php" style="padding:8px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#475569;text-decoration:none;font-size:13px;">Limpiar</a>
            <a href="bitacora.php?<?= htmlspecialchars($qsFiltro) ?>&export=csv" style="padding:8px 14px;border:0;border-radius:6px;background:#1e6b52;color:#fff;font-weight:600;text-decoration:none;font-size:13px;">Exportar Excel</a>
            <a href="bitacora_visor_pdf.php?<?= htmlspecialchars($qsFiltro) ?>" target="_blank" style="padding:8px 14px;border:0;border-radius:6px;background:#dc2626;color:#fff;font-weight:600;text-decoration:none;font-size:13px;margin-left:6px;">Exportar PDF</a>
        </form><table class="bit-table">
            <thead>
                <tr>
                    <th>Fecha y Hora</th>
                    <th>Usuario / Correo</th>
                    <th class="hide-mob">Rol</th>
                    <th>Dirección IP</th>
                    <th>Estado / Acción</th>
                    <th class="hide-mob">Detalles del sistema</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($registros)): ?>
                    <?php foreach ($registros as $row): 
                        // Identificar si esta es la fila a resaltar desde las notificaciones
                        $filaId = $row['id'] ?? null;
                        $esResaltado = ($highlightId && $highlightId == $filaId) ? 'highlight-row' : '';

                        // Formatear Fecha
                        $fecha = date("d/m/Y", strtotime($row['fecha_hora']));
                        $hora = date("H:i:s", strtotime($row['fecha_hora']));
                        
                        // Determinar color de la acción
                        $claseAccion = 'logout'; $ico = 'power';
                        if ($row['accion'] === 'LOGIN_EXITO') { $claseAccion = 'exito'; $ico = 'check'; }
                        if (in_array($row['accion'], ['LOGIN_FALLIDO', 'IP_SOSPECHOSA', 'RECUPERACION_PASS'])) { $claseAccion = 'fallo'; $ico = 'alert'; }
                        if ($row['accion'] === 'BLOQUEO') { $claseAccion = 'bloqueo'; $ico = 'lock'; }
                    ?>
                    <tr class="<?= $esResaltado ?>" id="log-<?= $filaId ?>">
                        <td>
                            <div class="time-text"><?= $fecha ?></div>
                            <div style="color:#0f172a; font-weight:700; font-size:13.5px;"><?= $hora ?></div>
                        </td>
                        <td>
                            <div style="font-weight:700; color:#0f172a;"><?= e($row['correo']) ?></div>
                            <?php if (!empty($row['usuario_id'])): ?>
                                <div style="font-size:12px; color:#64748b;">ID: #<?= e($row['usuario_id']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="hide-mob">
                            <span class="rol-tag"><?= e($row['rol'] ?: 'N/A') ?></span>
                        </td>
                        <td>
                            <span class="ip-text"><?= e($row['ip_direccion']) ?></span>
                        </td>
                        <td>
                            <span class="badge-accion <?= $claseAccion ?>">
                                <?php if($ico==='check') echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>'; ?>
                                <?php if($ico==='alert') echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>'; ?>
                                <?php if($ico==='lock') echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'; ?>
                                <?php if($ico==='power') echo '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M18.36 6.64a9 9 0 1 1-12.73 0"/><line x1="12" y1="2" x2="12" y2="12"/></svg>'; ?>
                                
                                <?= str_replace('_', ' ', e($row['accion'])) ?>
                            </span>
                        </td>
                        <td class="hide-mob">
                            <div class="detail-text"><?= e($row['detalles']) ?></div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding:40px; color:#64748b;">
                            <?= isset($errorDB) ? 'Error al consultar la bitácora. Verifica que la tabla exista.' : 'No hay registros de auditoría en esta vista.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<!-- Script para atenuar el resaltado después de 3 segundos -->
<script>
    setTimeout(() => {
        document.querySelectorAll('.highlight-row').forEach(el => {
            el.classList.remove('highlight-row');
        });
    }, 3000);
</script>
</main>
</div>
</div>
</body>
</html>