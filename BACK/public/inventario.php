<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../config/whatsapp_bot.php";

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$quien = $_SESSION['user']['nombre'] ?? 'Administrador';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

/* 1) AUTO-REPARACIÓN PREVENTIVA DE TABLAS */
$db->exec("CREATE TABLE IF NOT EXISTS inventario_movimientos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tipo_sangre VARCHAR(10) NOT NULL,
    movimiento ENUM('entrada','salida') NOT NULL,
    unidades INT NOT NULL,
    motivo VARCHAR(60) NOT NULL,
    notas VARCHAR(255) NULL,
    usuario VARCHAR(100) NULL,
    stock_resultante INT NOT NULL,
    creado DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

try {
    $db->exec("CREATE TABLE IF NOT EXISTS unidades_sangre (
        id INT AUTO_INCREMENT PRIMARY KEY,
        folio_bolsa VARCHAR(50) UNIQUE NOT NULL,
        cita_id INT NULL,
        user_id INT NOT NULL,
        tipo_sanguineo VARCHAR(10) NOT NULL,
        volumen_ml INT DEFAULT 450,
        estado ENUM('cuarentena','liberado','desechado') DEFAULT 'cuarentena',
        fecha_extraccion DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(user_id),
        INDEX(estado)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $db->exec("CREATE TABLE IF NOT EXISTS inventario_hemocomponentes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unidad_id INT NOT NULL,
        codigo_componente VARCHAR(60) UNIQUE NOT NULL,
        tipo_sanguineo VARCHAR(10) NOT NULL,
        tipo_componente ENUM('eritrocitos','plasma','plaquetas') NOT NULL,
        fecha_caducidad DATE NOT NULL,
        estado ENUM('disponible','reservado','transfundido','caducado','desechado') DEFAULT 'disponible',
        creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(tipo_sanguineo),
        INDEX(tipo_componente),
        INDEX(estado),
        INDEX(fecha_caducidad)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {}

/* 2) Tipos de sangre */
$tipos = $db->query("SELECT * FROM tipos_sangre ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
if (!$tipos) {
    try {
        foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $t) {
            $db->prepare("INSERT INTO tipos_sangre (tipo) VALUES (?)")->execute([$t]);
        }
        $tipos = $db->query("SELECT * FROM tipos_sangre ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $ex) {}
}
$idANombre = [];
foreach ($tipos as $t) { $idANombre[$t['id']] = $t['tipo']; }

/* 3) Detectar columna del tipo de sangre en inventario */
$colsInfo = $db->query("SHOW COLUMNS FROM inventario")->fetchAll(PDO::FETCH_ASSOC);
$cols = array_column($colsInfo, 'Field');
$colTipo = null;
foreach (['tipo_sangre_id', 'tipo_id', 'id_tipo_sangre', 'id_tipo', 'tipo'] as $c) {
    if (in_array($c, $cols, true)) { $colTipo = $c; break; }
}
if (!$colTipo) {
    foreach ($cols as $c) {
        if (!in_array($c, ['id', 'cantidad_disponible'], true) && !preg_match('/fecha|created|updated|creado/i', $c)) { $colTipo = $c; break; }
    }
}
$fkEsNumero = false;
foreach ($colsInfo as $ci) {
    if ($ci['Field'] === $colTipo && stripos($ci['Type'], 'int') !== false) $fkEsNumero = true;
}

/* 4) PROCESAR PETICIONES POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'purgar_caducados') {
        $stD = $db->query("UPDATE inventario_hemocomponentes SET estado = 'caducado' WHERE estado = 'disponible' AND fecha_caducidad < CURDATE()");
        $afectados = $stD->rowCount();
        $_SESSION['flash'] = ['ok', "Se purgaron $afectados hemocomponentes en estado Caducado."];
        header("Location: inventario.php");
        exit;
    } 
    elseif ($accion === 'desechar_item') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            $db->prepare("UPDATE inventario_hemocomponentes SET estado = 'desechado' WHERE id = ?")->execute([$itemId]);
            $_SESSION['flash'] = ['ok', "Hemocomponente marcado como desechado."];
        }
        header("Location: inventario.php");
        exit;
    }

    $tid    = $_POST['tipo'] ?? '';
    $mov    = ($_POST['movimiento'] ?? '') === 'salida' ? 'salida' : 'entrada';
    $uni    = (int)($_POST['unidades'] ?? 0);
    $motivo = trim($_POST['motivo'] ?? '') ?: 'Otro';
    $notas  = trim($_POST['notas'] ?? '');
    $nombreTipo = $idANombre[$tid] ?? null;

    try {
        if (!$colTipo)             throw new Exception('No se pudo identificar la columna del tipo de sangre en la tabla inventario.');
        if (!$nombreTipo)          throw new Exception('Selecciona un tipo de sangre válido.');
        if ($uni <= 0)             throw new Exception('Las unidades deben ser mayores a 0.');

        $valor = $fkEsNumero ? $tid : $nombreTipo;

        $db->beginTransaction();
        $st = $db->prepare("SELECT id, cantidad_disponible FROM inventario WHERE `$colTipo` = ? LIMIT 1 FOR UPDATE");
        $st->execute([$valor]);
        $fila = $st->fetch(PDO::FETCH_ASSOC);

        $actual = $fila ? (int)$fila['cantidad_disponible'] : 0;
        $nuevo  = $mov === 'entrada' ? $actual + $uni : $actual - $uni;
        if ($nuevo < 0) throw new Exception("No hay suficientes unidades de $nombreTipo (disponibles: $actual).");

        if ($fila) {
            $db->prepare("UPDATE inventario SET cantidad_disponible = ? WHERE id = ?")->execute([$nuevo, $fila['id']]);
        } else {
            $db->prepare("INSERT INTO inventario (`$colTipo`, cantidad_disponible) VALUES (?, ?)")->execute([$valor, $nuevo]);
        }

        $db->prepare("INSERT INTO inventario_movimientos (tipo_sangre, movimiento, unidades, motivo, notas, usuario, stock_resultante) VALUES (?,?,?,?,?,?,?)")->execute([$nombreTipo, $mov, $uni, $motivo, $notas ?: null, $quien, $nuevo]);
        $db->commit();

        if ($nuevo <= 5) {
            try {
                $stNotif = $db->prepare("SELECT nombre, telefono FROM users WHERE UPPER(tipo_sanguineo) = UPPER(?) AND recibir_whatsapp = 1 AND telefono IS NOT NULL AND TRIM(telefono) != ''");
                $stNotif->execute([$nombreTipo]);
                $donantes = $stNotif->fetchAll(PDO::FETCH_ASSOC);

                foreach ($donantes as $d) {
                    $msgUrgente = "ALERTA SANITARIA URGENTE - SECUREBLOOD\n\nHola " . $d['nombre'] . ", el inventario para tu tipo de sangre (" . $nombreTipo . ") ha entrado en NIVEL CRITICO (" . $nuevo . " unidades).\n\nTu donacion en este momento es vital. Agenda tu cita en nuestra plataforma web para acudir hoy mismo.";
                    enviarWhatsAppAutomatico($d['telefono'], $msgUrgente);
                }
            } catch (Throwable $exNotif) {}
        }

        $_SESSION['flash'] = ['ok', ($mov === 'entrada' ? "Entrada registrada" : "Salida registrada") . ": $uni unidad(es) de $nombreTipo. Stock actual: $nuevo."];
    } catch (Exception $ex) {
        if ($db->inTransaction()) $db->rollBack();
        $_SESSION['flash'] = ['err', $ex->getMessage()];
    }
    header("Location: inventario.php");
    exit;
}

/* 5) DATOS PARA MOSTRAR */
$db->exec("UPDATE inventario_hemocomponentes SET estado = 'caducado' WHERE estado = 'disponible' AND fecha_caducidad < CURDATE()");

$totEritrocitos = (int)$db->query("SELECT COUNT(*) FROM inventario_hemocomponentes WHERE tipo_componente = 'eritrocitos' AND estado = 'disponible'")->fetchColumn();
$totPlasma      = (int)$db->query("SELECT COUNT(*) FROM inventario_hemocomponentes WHERE tipo_componente = 'plasma' AND estado = 'disponible'")->fetchColumn();
$totPlaquetas   = (int)$db->query("SELECT COUNT(*) FROM inventario_hemocomponentes WHERE tipo_componente = 'plaquetas' AND estado = 'disponible'")->fetchColumn();

$plaquetasUrgentes = $db->query(
    "SELECT * FROM inventario_hemocomponentes 
     WHERE tipo_componente = 'plaquetas' AND estado = 'disponible' 
       AND fecha_caducidad BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 2 DAY)
     ORDER BY fecha_caducidad ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$hemocomponentes = $db->query(
    "SELECT h.*, u.folio_bolsa, us.nombre AS donante_nombre
     FROM inventario_hemocomponentes h
     JOIN unidades_sangre u ON u.id = h.unidad_id
     JOIN users us ON us.id = u.user_id
     WHERE h.estado IN ('disponible', 'caducado')
     ORDER BY h.fecha_caducidad ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$stock = array_fill_keys(array_column($tipos, 'tipo'), 0);
if ($colTipo) {
    foreach ($db->query("SELECT * FROM inventario")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $v = $r[$colTipo] ?? null;
        $nombre = $fkEsNumero ? ($idANombre[$v] ?? null) : $v;
        if ($nombre !== null && isset($stock[$nombre])) $stock[$nombre] += (int)$r['cantidad_disponible'];
    }
}
$total = array_sum($stock);
$bajos = array_keys(array_filter($stock, function ($q) { return $q <= 5; }));

$entradasHoy = (int)$db->query("SELECT COALESCE(SUM(unidades),0) FROM inventario_movimientos WHERE movimiento='entrada' AND DATE(creado)=CURDATE()")->fetchColumn();
$salidasHoy  = (int)$db->query("SELECT COALESCE(SUM(unidades),0) FROM inventario_movimientos WHERE movimiento='salida' AND DATE(creado)=CURDATE()")->fetchColumn();
$historial   = $db->query("SELECT * FROM inventario_movimientos ORDER BY id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Inventario de Sangre y Hemocomponentes";
$pageSub   = "Control de existencias globales y rotación FEFO (NOM-253-SSA1-2012)";
$active    = "inventario";
require "layout/header.php";
?>

<style>
.panel {
    background: #fff;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 18px rgba(0,0,0,.05);
    margin-bottom: 24px;
}
.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 18px;
    padding-bottom: 14px;
    border-bottom: 1px solid #eef1f5;
}
.panel-head h2 {
    font-size: 18px;
    font-weight: 600;
    color: var(--text);
}

.alert {
    padding: 14px 18px;
    border-radius: 12px;
    margin-bottom: 20px;
    font-size: 14.5px;
    font-weight: 500;
}
.alert.ok { background: #dcf5e9; color: #17935a; }
.alert.err { background: #fde0e4; color: #c4263c; }
.alert.warn { background: #fff0dc; color: #b86712; }

.kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}
.kpi {
    background: #fff;
    border-radius: 14px;
    padding: 18px 20px;
    box-shadow: 0 4px 18px rgba(0,0,0,.05);
    border-top: 4px solid var(--c);
}
.kpi b {
    display: block;
    font-size: 28px;
    font-weight: 800;
    color: var(--c);
}
.kpi span {
    font-size: 12.5px;
    color: var(--muted);
    font-weight: 600;
}

.bags {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 16px;
}
.bag {
    border: 2px solid #eef1f5;
    border-radius: 14px;
    padding: 16px;
    cursor: pointer;
    transition: .2s;
    background: #fff;
    position: relative;
}
.bag:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 20px rgba(0,0,0,.08);
    border-color: var(--c);
}
.bag .t { font-size: 24px; font-weight: 700; color: var(--c); }
.bag .q { font-size: 30px; font-weight: 300; margin: 4px 0; }
.bag small { color: var(--muted); font-size: 12px; }
.bar { height: 6px; background: #eef1f5; border-radius: 6px; overflow: hidden; margin-top: 10px; }
.bar i { display: block; height: 100%; background: var(--c); border-radius: 6px; }

/* NUEVOS ESTILOS PARA LOS BOTONES PRINCIPALES DE MOVIMIENTO */
.action-buttons {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}
.btn-action-main {
    padding: 20px 24px;
    border-radius: 14px;
    font-size: 16px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    cursor: pointer;
    border: none;
    color: #fff;
    transition: all 0.2s ease;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}
.btn-action-main:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,0.15); }
.btn-action-entrada { background: #17935a; }
.btn-action-salida { background: #dc2626; }
.btn-action-main i { background: rgba(255,255,255,0.2); width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-style: normal; font-size: 20px; }

/* ESTILOS PARA LOS MODALES */
.modal-overlay {
    display: none;
    position: fixed;
    top: 0; left: 0; width: 100%; height: 100%;
    background: rgba(15, 23, 42, 0.6);
    z-index: 1000;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(4px);
    opacity: 0;
    transition: opacity 0.3s ease;
}
.modal-overlay.active { display: flex; opacity: 1; }
.modal-box {
    background: #fff;
    width: 90%;
    max-width: 480px;
    border-radius: 16px;
    box-shadow: 0 20px 40px rgba(0,0,0,0.2);
    overflow: hidden;
    transform: translateY(-20px);
    transition: transform 0.3s ease;
}
.modal-overlay.active .modal-box { transform: translateY(0); }
.modal-header { padding: 18px 24px; color: #fff; display: flex; justify-content: space-between; align-items: center; }
.modal-header.head-entrada { background: #17935a; }
.modal-header.head-salida { background: #dc2626; }
.modal-header h3 { margin: 0; font-size: 18px; font-weight: 600; }
.modal-close { background: none; border: none; color: rgba(255,255,255,0.8); font-size: 28px; cursor: pointer; line-height: 1; padding: 0; }
.modal-close:hover { color: #fff; }
.modal-body { padding: 24px; }
.modal-body .form-group { margin-bottom: 16px; }
.modal-body label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 6px; font-weight: 600; }
.modal-body input, .modal-body select {
    width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; background: #fff;
}
.modal-body input:focus, .modal-body select:focus { border-color: var(--primary); }
.modal-footer { padding: 16px 24px; background: #f8fafc; border-top: 1px solid #eef1f5; display: flex; justify-content: flex-end; gap: 12px; }
.btn-cancel { background: #f1f5f9; color: #475569; font-weight: 600; }
.btn-cancel:hover { background: #e2e8f0; }

.search {
    padding: 8px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
    background: #fff;
    color: var(--text);
    transition: border-color 0.2s;
}
.btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 10px 18px; border-radius: 8px; font-size: 14px; font-weight: 600; border: none; cursor: pointer; text-decoration: none; transition: all 0.2s ease; background: var(--primary); color: #fff;
}
.btn:hover { background: var(--primary-dark); }
.btn-confirm-entrada { background: #17935a; }
.btn-confirm-salida { background: #dc2626; }

.badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 600; text-align: center; }
.b-ok { background: #dcfce7; color: #15803d; }
.b-bad { background: #fde8e8; color: var(--danger); }
.badge-comp { padding: 4px 10px; border-radius: 8px; font-weight: 800; font-size: 11px; text-transform: uppercase; }
.comp-eritrocitos { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; }
.comp-plasma { background: #f0f9ff; color: #0284c7; border: 1px solid #bae6fd; }
.comp-plaquetas { background: #fefce8; color: #ca8a04; border: 1px solid #fef08a; }
.fefo-alert { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 16px; padding: 18px 22px; margin-bottom: 24px; color: #c2410c; }
.table-wrap { overflow-x: auto; }
.tbl { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
.tbl th { background: #f8fafc; color: var(--muted); font-weight: 600; padding: 12px 14px; border-bottom: 2px solid #eef1f5; white-space: nowrap; }
.tbl td { padding: 12px 14px; border-bottom: 1px solid #eef1f5; color: var(--text); }
.tbl tbody tr:hover { background: #f8fafc; }
.empty { padding: 20px; text-align: center; color: var(--muted); background: #f8fafc; border-radius: 10px; }
</style>

<?php if ($flash): ?>
    <div class="alert <?= $flash[0] ?>"><?= e($flash[1]) ?></div>
<?php endif; ?>

<?php if ($bajos): ?>
    <div class="alert warn">Stock bajo (5 unidades o menos): <b><?= e(implode(', ', $bajos)) ?></b></div>
<?php endif; ?>

<!-- Resumen Global de Métricas -->
<section class="kpis">
    <div class="kpi" style="--c:#17b3cf"><b><?= $total ?></b><span>Bolsas totales en banco</span></div>
    <div class="kpi" style="--c:#22b573"><b>+<?= $entradasHoy ?></b><span>Entradas de hoy</span></div>
    <div class="kpi" style="--c:#e53950"><b>−<?= $salidasHoy ?></b><span>Salidas de hoy</span></div>
    <div class="kpi" style="--c:#dc2626"><b><?= $totEritrocitos ?></b><span>Concentrados Eritrocitarios</span></div>
    <div class="kpi" style="--c:#0284c7"><b><?= $totPlasma ?></b><span>Plasma Fresco Congelado</span></div>
    <div class="kpi" style="--c:#ca8a04"><b><?= $totPlaquetas ?></b><span>Plaquetas (5 días máx)</span></div>
</section>

<!-- ALERTA DE CADUCIDAD CRÍTICA DE PLAQUETAS (FEFO) -->
<?php if ($plaquetasUrgentes): ?>
    <div class="fefo-alert">
        <b style="font-size: 15px;">Alerta FEFO: Plaquetas Próximas a Vencer (&le; 48 Horas)</b>
        <p style="margin: 6px 0 0; font-size: 13.5px;">Priorizar la salida inmediata de las siguientes unidades:</p>
        <ul style="margin: 8px 0 0; padding-left: 20px; font-size: 13px;">
            <?php foreach ($plaquetasUrgentes as $p): ?>
                <li>Código: <b><?= e($p['codigo_componente']) ?></b> (<?= e($p['tipo_sanguineo']) ?>) - Caduca: <b><?= date('d/m/Y', strtotime($p['fecha_caducidad'])) ?></b></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- BOTONES PRINCIPALES DE MOVIMIENTO MANUAL -->
<?php if (!$tipos): ?>
    <div class="empty">No hay tipos de sangre registrados en la tabla <b>tipos_sangre</b>.</div>
<?php else: ?>
    <div class="action-buttons">
        <button class="btn-action-main btn-action-entrada" onclick="abrirModal('modalEntrada')">
            <i>+</i> Registrar Entrada de Bolsas
        </button>
        <button class="btn-action-main btn-action-salida" onclick="abrirModal('modalSalida')">
            <i>−</i> Registrar Salida de Bolsas
        </button>
    </div>
<?php endif; ?>

<!-- INVENTARIO REAL DE HEMOCOMPONENTES FRACCIONADOS (FEFO) -->
<div class="panel">
    <div class="panel-head">
        <div>
            <h2>Stock de Hemocomponentes Fraccionados (Rotación FEFO)</h2>
            <small style="color:var(--muted)">Liberados por Serología con control individual de fecha de caducidad</small>
        </div>
        <div style="display: flex; gap: 10px;">
            <input type="text" id="filtroInv" class="search" placeholder="Filtrar por código o grupo..." onkeyup="filtrarInventario()">
            <form method="POST" style="margin:0;">
                <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="accion" value="purgar_caducados">
                <button type="submit" class="btn" style="background:#dc2626;border-color:#dc2626;font-size:12.5px;">Purgar Caducados</button>
            </form>
        </div>
    </div>

    <?php if (!$hemocomponentes): ?>
        <div class="empty">No hay hemocomponentes liberados activos en el inventario. Se agregarán al aprobar muestras en Laboratorio.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="tbl" id="tablaInv">
                <thead>
                    <tr>
                        <th>Código Componente</th>
                        <th>Bolsa Madre</th>
                        <th>Grupo</th>
                        <th>Hemocomponente</th>
                        <th>Fecha Caducidad (FEFO)</th>
                        <th>Estatus</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($hemocomponentes as $item): 
                        $esCaducado = ($item['estado'] === 'caducado' || strtotime($item['fecha_caducidad']) < strtotime(date('Y-m-d')));
                        $cClass     = 'comp-' . $item['tipo_componente'];
                        $cLabel     = ['eritrocitos'=>'Eritrocitos (CE)', 'plasma'=>'Plasma (PFC)', 'plaquetas'=>'Plaquetas (CP)'][$item['tipo_componente']];
                    ?>
                        <tr style="<?= $esCaducado ? 'background:#fef2f2;' : '' ?>">
                            <td><b style="font-family: monospace; font-size: 14px; color: #0f172a;"><?= e($item['codigo_componente']) ?></b></td>
                            <td><span style="font-family: monospace; color: #64748b;"><?= e($item['folio_bolsa']) ?></span></td>
                            <td><b style="color: #c1121f; font-size: 14px;"><?= e($item['tipo_sanguineo']) ?></b></td>
                            <td><span class="badge-comp <?= $cClass ?>"><?= $cLabel ?></span></td>
                            <td><b style="color: <?= $esCaducado ? '#dc2626' : '#0f172a' ?>;"><?= date('d/m/Y', strtotime($item['fecha_caducidad'])) ?></b></td>
                            <td>
                                <?php if ($esCaducado): ?>
                                    <span style="background: #fee2e2; color: #991b1b; padding: 4px 10px; border-radius: 8px; font-weight: 800; font-size: 11px;">CADUCADO</span>
                                <?php else: ?>
                                    <span style="background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 8px; font-weight: 800; font-size: 11px;">DISPONIBLE</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('¿Desechar este hemocomponente?')">
                                    <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
                                    <input type="hidden" name="accion" value="desechar_item">
                                    <input type="hidden" name="item_id" value="<?= $item['id'] ?>">
                                    <button type="submit" style="background: #f1f5f9; color: #dc2626; border: 1px solid #fecaca; padding: 5px 10px; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer;">Desechar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Existencias por tipo -->
<div class="panel">
    <div class="panel-head">
        <h2>Existencias por tipo de sangre</h2>
        <small style="color:var(--muted)">Haz clic en un tipo para pre-seleccionarlo en los registros</small>
    </div>
    <div class="bags">
        <?php foreach ($tipos as $t): $q = $stock[$t['tipo']] ?? 0;
            [$nivel,$color] = $q <= 5 ? ['Bajo', '#e53950'] : ($q <= 15 ? ['Medio', '#ff9f43'] : ['Óptimo', '#22b573']);
            $pct = min(100, (int)round($q / 30 * 100));
        ?>
        <div class="bag" style="--c:<?= $color ?>" onclick="elegirTipo('<?= e($t['id']) ?>')">
            <div class="t"><?= e($t['tipo']) ?></div>
            <div class="q"><?= $q ?></div>
            <small>unidades · <?= $nivel ?></small>
            <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- Historial de Movimientos -->
<div class="panel">
    <div class="panel-head">
        <h2>Últimos movimientos registrados</h2>
        <input type="search" id="buscar" class="search" placeholder="Buscar..." onkeyup="filtrarHistorial()">
    </div>
    <?php if (!$historial): ?>
        <div class="empty">Aún no hay movimientos. Registra la primera entrada.</div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="tbl" id="tablaHistorial">
        <thead><tr><th>Fecha</th><th>Tipo</th><th>Movimiento</th><th>Unidades</th><th>Motivo</th><th>Stock resultante</th><th>Registró</th><th>Notas</th></tr></thead>
        <tbody>
        <?php foreach ($historial as $h): ?>
            <tr>
                <td><?= e(date('d/m/Y H:i', strtotime($h['creado']))) ?></td>
                <td><b><?= e($h['tipo_sangre']) ?></b></td>
                <td><span class="badge <?= $h['movimiento'] === 'entrada' ? 'b-ok' : 'b-bad' ?>"><?= e($h['movimiento']) ?></span></td>
                <td><?= $h['movimiento'] === 'entrada' ? '+' : '−' ?><?= e($h['unidades']) ?></td>
                <td><?= e($h['motivo']) ?></td>
                <td><?= e($h['stock_resultante']) ?></td>
                <td><?= e($h['usuario']) ?></td>
                <td><?= e($h['notas']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- ESTRUCTURAS DE LOS MODALES -->

<!-- Modal Entrada -->
<div id="modalEntrada" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header head-entrada">
            <h3>Registrar Entrada de Bolsas</h3>
            <button class="modal-close" onclick="cerrarModal('modalEntrada')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="movimiento" value="entrada">
            <div class="modal-body">
                <div class="form-group">
                    <label>Tipo de sangre</label>
                    <select name="tipo" class="sel-tipo-global" required>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= e($t['id']) ?>"><?= e($t['tipo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Unidades (bolsas)</label>
                    <input type="number" name="unidades" min="1" placeholder="Ej. 5" required>
                </div>
                <div class="form-group">
                    <label>Motivo</label>
                    <select name="motivo" required>
                        <option value="Donación en el banco">Donación en el banco</option>
                        <option value="Donación en campaña">Donación en campaña</option>
                        <option value="Traslado recibido">Traslado recibido</option>
                        <option value="Otro">Otro</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notas (opcional)</label>
                    <input type="text" name="notas" maxlength="250" placeholder="Ej. procedencia, campaña, lote...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-cancel" onclick="cerrarModal('modalEntrada')">Cancelar</button>
                <button type="submit" class="btn btn-confirm-entrada">Confirmar Entrada</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Salida -->
<div id="modalSalida" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-header head-salida">
            <h3>Registrar Salida de Bolsas</h3>
            <button class="modal-close" onclick="cerrarModal('modalSalida')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="movimiento" value="salida">
            <div class="modal-body">
                <div class="form-group">
                    <label>Tipo de sangre</label>
                    <select name="tipo" class="sel-tipo-global" required>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= e($t['id']) ?>"><?= e($t['tipo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Unidades (bolsas)</label>
                    <input type="number" name="unidades" min="1" placeholder="Ej. 2" required>
                </div>
                <div class="form-group">
                    <label>Motivo</label>
                    <select name="motivo" required>
                        <option value="Transfusión a paciente">Transfusión a paciente</option>
                        <option value="Traslado a hospital">Traslado a hospital</option>
                        <option value="Caducidad / merma">Caducidad / merma</option>
                        <option value="Otro">Otro</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Notas (Hospital, Paciente, Lote)</label>
                    <input type="text" name="notas" maxlength="250" placeholder="Ej. Paciente Juan Pérez, Hosp. General" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-cancel" onclick="cerrarModal('modalSalida')">Cancelar</button>
                <button type="submit" class="btn btn-confirm-salida">Confirmar Salida</button>
            </div>
        </form>
    </div>
</div>

<script>
/* Funciones para los Modales */
function abrirModal(id) {
    document.getElementById(id).style.display = 'flex';
    // Pequeño delay para que aplique la transición de opacidad y transformación CSS
    setTimeout(() => { document.getElementById(id).classList.add('active'); }, 10);
}

function cerrarModal(id) {
    document.getElementById(id).classList.remove('active');
    setTimeout(() => { document.getElementById(id).style.display = 'none'; }, 300);
}

/* Cerrar modal al hacer clic afuera del cuadro */
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', function(e) {
        if (e.target === this) cerrarModal(this.id);
    });
});

/* Sincronizar el clic de las bolsas con los selectores de los modales */
function elegirTipo(id){
    document.querySelectorAll('.sel-tipo-global').forEach(sel => {
        sel.value = id;
    });
    // Hacer scroll suave hacia los botones de acción para invitar a registrar
    window.scrollTo({top: 0, behavior: 'smooth'});
}

/* Filtros de tablas */
function filtrarInventario() {
    var input = document.getElementById("filtroInv");
    var filter = input.value.toUpperCase();
    var table = document.getElementById("tablaInv");
    if (!table) return;
    var tr = table.getElementsByTagName("tr");
    for (var i = 1; i < tr.length; i++) {
        var txt = tr[i].textContent || tr[i].innerText;
        tr[i].style.display = (txt.toUpperCase().indexOf(filter) > -1) ? "" : "none";
    }
}
function filtrarHistorial() {
    var input = document.getElementById("buscar");
    var filter = input.value.toUpperCase();
    var table = document.getElementById("tablaHistorial");
    if (!table) return;
    var tr = table.getElementsByTagName("tr");
    for (var i = 1; i < tr.length; i++) {
        var txt = tr[i].textContent || tr[i].innerText;
        tr[i].style.display = (txt.toUpperCase().indexOf(filter) > -1) ? "" : "none";
    }
}
</script>

<?php require "layout/footer.php"; ?>