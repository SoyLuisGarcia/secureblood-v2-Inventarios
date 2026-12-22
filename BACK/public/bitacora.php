<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";

// 1. PROTECCIÓN ESTRICTA: SOLO ADMINISTRADORES
$rolUser = strtolower(trim($_SESSION['user']['rol'] ?? ($_SESSION['user']['permiso'] ?? 'usuario')));
if ($rolUser !== 'admin') {
    header("Location: dashboard.php");
    exit;
}

$pageTitle = "Bitácora de Accesos";
$pageSub   = "Registro de auditoría y seguridad del sistema";
$active    = "bitacora";

require_once __DIR__ . "/layout/header.php";

// 2. RECIBIR PARÁMETROS DE FILTRADO Y RESALTADO (NOM-024)
$filtro = $_GET['filtro'] ?? 'todos';
$highlightId = $_GET['hl'] ?? 0;

$whereSql = "";
if ($filtro === 'criticos') {
    // Aislar eventos anómalos o bloqueos
    $whereSql = "WHERE accion IN ('LOGIN_FALLIDO', 'BLOQUEO', 'RECUPERACION_PASS', 'IP_SOSPECHOSA')";
} elseif ($filtro === 'exito') {
    $whereSql = "WHERE accion = 'LOGIN_EXITO'";
}

// 3. CONSULTAR LA BITÁCORA CON FILTROS
try {
    // Asegúrate de que la tabla bitacora_accesos tiene una columna 'id' primaria
    $stmt = $conexion->prepare("SELECT * FROM bitacora_accesos $whereSql ORDER BY fecha_hora DESC LIMIT 100");
    $stmt->execute();
    $registros = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $registros = [];
    $errorDB = true;
}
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
    </div>

    <div style="overflow-x: auto;">
        <table class="bit-table">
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