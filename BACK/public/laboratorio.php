<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once "../middleware/auth.php";
require_once "../config/database.php";

// VALIDACIÓN DE ROLES (Admin, Médico, Laboratorio)
$rolSession  = strtolower(trim($_SESSION['user']['rol'] ?? ''));
$permSession = strtolower(trim($_SESSION['user']['permiso'] ?? ''));

if (!in_array($rolSession, ['admin', 'laboratorio', 'medico']) && !in_array($permSession, ['admin', 'laboratorio', 'medico'])) {
    header("Location: dashboard.php");
    exit;
}

$db = $conexion;
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// AUTO-REPARACIÓN DE ESTRUCTURA DE BASE DE DATOS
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

    $db->exec("CREATE TABLE IF NOT EXISTS analisis_serologicos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        unidad_id INT NOT NULL,
        vih ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        vhb ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        vhc ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        sifilis ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        chagas ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        brucelosis ENUM('negativo','positivo') NOT NULL DEFAULT 'negativo',
        analista_nombre VARCHAR(150) NOT NULL,
        observaciones TEXT NULL,
        fecha_analisis DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX(unidad_id)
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

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$analistaActual = $_SESSION['user']['nombre'] ?? 'Analista de Laboratorio';

// PROCESAR PRUEBAS SEROLÓGICAS (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['token'] ?? '')) {
        $_SESSION['flash'] = ['err', 'Sesión de seguridad expirada. Por favor reintenta.'];
    } else {
        $accion   = $_POST['accion'] ?? '';
        $unidadId = (int)($_POST['unidad_id'] ?? 0);

        if ($accion === 'registrar_analisis' && $unidadId > 0) {
            $vih       = $_POST['vih'] ?? 'negativo';
            $vhb       = $_POST['vhb'] ?? 'negativo';
            $vhc       = $_POST['vhc'] ?? 'negativo';
            $sifilis   = $_POST['sifilis'] ?? 'negativo';
            $chagas    = $_POST['chagas'] ?? 'negativo';
            $brucelosis = $_POST['brucelosis'] ?? 'negativo';
            $obs       = trim($_POST['observaciones'] ?? '');

            $esPositivo = ($vih === 'positivo' || $vhb === 'positivo' || $vhc === 'positivo' || 
                           $sifilis === 'positivo' || $chagas === 'positivo' || $brucelosis === 'positivo');

            try {
                $db->beginTransaction();

                // Cargar datos de la bolsa
                $stU = $db->prepare("SELECT * FROM unidades_sangre WHERE id = ? AND estado = 'cuarentena'");
                $stU->execute([$unidadId]);
                $uData = $stU->fetch(PDO::FETCH_ASSOC);

                if (!$uData) {
                    throw new Exception("La unidad seleccionada no está en estado de cuarentena o no existe.");
                }

                // 1. Guardar resultados del laboratorio
                $stAnalisis = $db->prepare("INSERT INTO analisis_serologicos 
                    (unidad_id, vih, vhb, vhc, sifilis, chagas, brucelosis, analista_nombre, observaciones) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stAnalisis->execute([$unidadId, $vih, $vhb, $vhc, $sifilis, $chagas, $brucelosis, $analistaActual, $obs]);

                if ($esPositivo) {
                    // CASO REACTIVO / POSITIVO: Destrucción Biológica y Bloqueo Permanente
                    $db->prepare("UPDATE unidades_sangre SET estado = 'desechado' WHERE id = ?")->execute([$unidadId]);

                    $motivoBloqueo = "Marcador serológico reactivo positivo en laboratorio (ITS/Serología). Bolsa: " . $uData['folio_bolsa'];
                    
                    $stDif = $db->prepare("INSERT INTO diferimientos_donante (user_id, tipo_diferimiento, motivo, fecha_inicio, fecha_desbloqueo) VALUES (?, 'definitivo', ?, CURDATE(), NULL)");
                    $stDif->execute([$uData['user_id'], $motivoBloqueo]);

                    // --- INYECCIÓN DEL MOTOR EPIDEMIOLÓGICO (SUIVE) ---
                    if (function_exists('notificarAdmins')) {
                        $marcadores = [];
                        if ($vih === 'positivo') $marcadores[] = 'VIH';
                        if ($vhb === 'positivo') $marcadores[] = 'Hepatitis B (VHB)';
                        if ($vhc === 'positivo') $marcadores[] = 'Hepatitis C (VHC)';
                        if ($sifilis === 'positivo') $marcadores[] = 'Sífilis';
                        if ($chagas === 'positivo') $marcadores[] = 'Chagas';
                        if ($brucelosis === 'positivo') $marcadores[] = 'Brucelosis';
                        
                        $listaMarcadores = implode(', ', $marcadores);
                        $mensajeSUIVE = "Se detectó reactividad a " . $listaMarcadores . " en la bolsa " . $uData['folio_bolsa'] . ". La unidad fue bloqueada para destrucción y el donante diferido definitivamente.";
                        
                        // Generamos alerta de tipo 'clinica' con prioridad 'alta'
                        notificarAdmins(
                            $db, 
                            'clinica', 
                            'alta', 
                            'Alerta Epidemiológica SUIVE', 
                            $mensajeSUIVE, 
                            'donantes.php' // URL a la que irán al dar clic en la alerta
                        );
                    }
                    // --------------------------------------------------

                    $_SESSION['flash'] = ['err', "UNIDAD REACTIVA/POSITIVA (" . $uData['folio_bolsa'] . "): Se marcó para Destrucción Biológica. El donante fue registrado con Rechazo Definitivo Permanente."];
                } else {
                    // CASO NO REACTIVO / NEGATIVO: Liberación y Fraccionamiento en 3 Hemocomponentes
                    $db->prepare("UPDATE unidades_sangre SET estado = 'liberado' WHERE id = ?")->execute([$unidadId]);

                    $tipoSangre = $uData['tipo_sanguineo'];
                    $folio      = $uData['folio_bolsa'];
                    $fechaExt   = $uData['fecha_extraccion'];

                    // Fechas de Caducidad según NOM-253-SSA1-2012
                    $cadEritrocitos = date('Y-m-d', strtotime($fechaExt . ' + 35 days'));
                    $cadPlasma      = date('Y-m-d', strtotime($fechaExt . ' + 365 days'));
                    $cadPlaquetas   = date('Y-m-d', strtotime($fechaExt . ' + 5 days'));

                    $stFrac = $db->prepare("INSERT INTO inventario_hemocomponentes (unidad_id, codigo_componente, tipo_sanguineo, tipo_componente, fecha_caducidad, estado) VALUES (?, ?, ?, ?, ?, 'disponible')");

                    // 1. Concentrado de Eritrocitos
                    $stFrac->execute([$unidadId, $folio . "-CE", $tipoSangre, 'eritrocitos', $cadEritrocitos]);
                    // 2. Plasma Fresco Congelado (PFC)
                    $stFrac->execute([$unidadId, $folio . "-PFC", $tipoSangre, 'plasma', $cadPlasma]);
                    // 3. Concentrado Plaquetario
                    $stFrac->execute([$unidadId, $folio . "-CP", $tipoSangre, 'plaquetas', $cadPlaquetas]);

                    $_SESSION['flash'] = ['ok', "UNIDAD LIBERADA CON ÉXITO (" . $folio . "): Tamizaje serológico No Reactivo. La bolsa fue fraccionada en 3 hemocomponentes en inventario disponible."];
                }

                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                $_SESSION['flash'] = ['err', 'Error procesando análisis: ' . $e->getMessage()];
            }

            header("Location: laboratorio.php");
            exit;
        }
    }
}

// Consultar Unidades en Cuarentena
$unidadesCuarentena = $db->query(
    "SELECT u.*, us.nombre AS donante_nombre, us.curp, c.fecha AS fecha_cita
     FROM unidades_sangre u
     JOIN users us ON us.id = u.user_id
     LEFT JOIN citas c ON c.id = u.cita_id
     WHERE u.estado = 'cuarentena'
     ORDER BY u.fecha_extraccion ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// Consultar Historial Reciente de Análisis
$historialAnalisis = $db->query(
    "SELECT a.*, u.folio_bolsa, u.tipo_sanguineo, u.estado AS estado_unidad, us.nombre AS donante_nombre
     FROM analisis_serologicos a
     JOIN unidades_sangre u ON u.id = a.unidad_id
     JOIN users us ON us.id = u.user_id
     ORDER BY a.fecha_analisis DESC LIMIT 15"
)->fetchAll(PDO::FETCH_ASSOC);

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pageTitle = "Laboratorio y Serología (Cuarentena)";
$active    = "laboratorio";
require "layout/header.php";
?>

<style>
.lab-container { max-width: 1280px; margin: 20px auto 40px; padding: 0 16px; }
.panel-box { background: #fff; border-radius: 20px; padding: 24px 28px; border: 1px solid #e2e8f0; margin-bottom: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.03); }
.head-row h1 { font-size: 24px; font-weight: 800; color: #0f172a; margin: 0 0 4px; }
.head-row p { font-size: 13.5px; color: #64748b; margin: 0; }

.table-card { background: #fff; border-radius: 20px; border: 1px solid #e2e8f0; box-shadow: 0 4px 20px rgba(0,0,0,0.03); overflow: hidden; margin-bottom: 28px; }
.tb-clean { width: 100%; border-collapse: collapse; font-size: 13.5px; text-align: left; }
.tb-clean th { background: #f8fafc; padding: 14px 16px; font-size: 11px; font-weight: 800; color: #64748b; text-transform: uppercase; border-bottom: 1.5px solid #e2e8f0; }
.tb-clean td { padding: 16px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; color: #334155; }

.badge-cuarentena { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; padding: 5px 12px; border-radius: 10px; font-weight: 800; font-size: 11.5px; }
.badge-liberado { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; padding: 5px 12px; border-radius: 10px; font-weight: 800; font-size: 11.5px; }
.badge-desechado { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; padding: 5px 12px; border-radius: 10px; font-weight: 800; font-size: 11.5px; }

.btn-r {
    background: linear-gradient(135deg, #0284c7, #0369a1);
    color: #ffffff;
    border: none;
    padding: 8px 14px;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: all 0.2s ease;
    box-shadow: 0 3px 10px rgba(2, 132, 199, 0.2);
}
.btn-r:hover {
    transform: translateY(-1px);
    box-shadow: 0 5px 14px rgba(2, 132, 199, 0.3);
}

.modal-serologia { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.modal-card { background: #fff; border-radius: 24px; max-width: 650px; width: 100%; padding: 28px; box-shadow: 0 25px 50px rgba(0,0,0,0.2); position: relative; }
.modal-close-btn {
    position: absolute;
    right: 18px;
    top: 18px;
    border: none;
    background: #f1f5f9;
    color: #475569;
    border-radius: 50%;
    width: 32px;
    height: 32px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.2s ease;
}
.modal-close-btn:hover { background: #e2e8f0; color: #0f172a; }

.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 16px; }
.form-grp label { display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 4px; }
.form-grp select, .form-grp textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 10px; font-size: 13.5px; outline: none; }
.btn-save { background: #0284c7; color: #fff; border: none; padding: 12px 24px; border-radius: 12px; font-weight: 800; cursor: pointer; width: 100%; transition: background 0.2s ease; }
.btn-save:hover { background: #0369a1; }
</style>

<div class="lab-container">

    <div class="panel-box">
        <div class="head-row">
            <h1>Módulo de Laboratorio y Tamizaje Serológico</h1>
            <p>Control de Calidad de Unidades Extraídas en Estado de Cuarentena (NOM-253-SSA1-2012)</p>
        </div>
    </div>

    <?php if ($flash): ?>
        <div class="alert <?= $flash[0] ?>" style="margin-bottom:20px"><?= e($flash[1]) ?></div>
    <?php endif; ?>

    <!-- BOLSA EN CUARENTENA -->
    <div class="table-card">
        <div style="padding: 18px 24px; background: #fff; border-bottom: 1px solid #e2e8f0;">
            <h2 style="font-size: 17px; margin: 0; color: #0f172a; font-weight: 800; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" style="color:#c1121f;"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>
                <span>Unidades Extraídas Pendientes de Analítica (En Cuarentena: <?= count($unidadesCuarentena) ?>)</span>
            </h2>
        </div>

        <?php if (!$unidadesCuarentena): ?>
            <div style="padding: 36px; text-align: center; color: #64748b;">No hay bolsas pendientes de serología en área de cuarentena.</div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table class="tb-clean">
                    <thead>
                        <tr>
                            <th>Folio Bolsa</th>
                            <th>Donante / CURP</th>
                            <th>Tipo Sangre</th>
                            <th>Volumen</th>
                            <th>Fecha Extracción</th>
                            <th>Estado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unidadesCuarentena as $u): ?>
                            <tr>
                                <td><b style="font-family: monospace; color: #0284c7; font-size: 14px;"><?= e($u['folio_bolsa']) ?></b></td>
                                <td>
                                    <b><?= e($u['donante_nombre']) ?></b><br>
                                    <small style="color: #64748b;"><?= e($u['curp']) ?></small>
                                </td>
                                <td><b style="color: #c1121f; font-size: 14px;"><?= e($u['tipo_sanguineo']) ?></b></td>
                                <td><?= $u['volumen_ml'] ?> ml</td>
                                <td><?= date('d/m/Y H:i', strtotime($u['fecha_extraccion'])) ?></td>
                                <td><span class="badge-cuarentena">EN CUARENTENA</span></td>
                                <td>
                                    <button type="button" class="btn-r" onclick='abrirModalSerologia(<?= json_encode($u) ?>)'>
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M10 2v7.313a1 1 0 0 1-.117.472L4.32 19.34A2 2 0 0 0 6.062 22h11.876a2 2 0 0 0 1.743-2.66l-5.563-9.555A1 1 0 0 1 14 9.313V2"/><path d="M8.5 2h7"/><path d="M7 16h10"/></svg>
                                        <span>Capturar Serología</span>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- HISTORIAL DE ANÁLISIS -->
    <div class="table-card">
        <div style="padding: 18px 24px; background: #fff; border-bottom: 1px solid #e2e8f0;">
            <h2 style="font-size: 17px; margin: 0; color: #0f172a; font-weight: 800; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#0284c7" stroke-width="2.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                <span>Bitácora Reciente de Pruebas Serológicas</span>
            </h2>
        </div>
        <div style="overflow-x: auto;">
            <table class="tb-clean">
                <thead>
                    <tr>
                        <th>Bolsa</th>
                        <th>Donante</th>
                        <th>Grupo</th>
                        <th>Marcadores (VIH/VHB/VHC/Síf/Chag/Bruc)</th>
                        <th>Dictamen Bolsa</th>
                        <th>Analista</th>
                        <th>Fecha</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historialAnalisis as $h): 
                        $esPos = ($h['vih'] === 'positivo' || $h['vhb'] === 'positivo' || $h['vhc'] === 'positivo' || $h['sifilis'] === 'positivo' || $h['chagas'] === 'positivo' || $h['brucelosis'] === 'positivo');
                    ?>
                        <tr>
                            <td><b style="font-family: monospace;"><?= e($h['folio_bolsa']) ?></b></td>
                            <td><?= e($h['donante_nombre']) ?></td>
                            <td><b style="color: #c1121f;"><?= e($h['tipo_sanguineo']) ?></b></td>
                            <td>
                                <?php if ($esPos): ?>
                                    <span style="color: #dc2626; font-weight: 800;">REACTIVO / POSITIVO</span>
                                <?php else: ?>
                                    <span style="color: #059669; font-weight: 800;">NO REACTIVO (NEGATIVO)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($h['estado_unidad'] === 'liberado'): ?>
                                    <span class="badge-liberado">LIBERADO A INVENTARIO</span>
                                <?php else: ?>
                                    <span class="badge-desechado">DESTRUIDO / DESECHADO</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($h['analista_nombre']) ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($h['fecha_analisis'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- MODAL CAPTURA DE RESULTADOS DE LABORATORIO -->
<div class="modal-serologia" id="modalLab">
    <div class="modal-card">
        <button type="button" class="modal-close-btn" onclick="cerrarModal()" title="Cerrar ventana">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
        <h2 style="margin: 0 0 6px; font-size: 20px; color: #0f172a; font-weight: 800;">Resultados de Tamizaje Serológico</h2>
        <p style="margin: 0 0 20px; font-size: 13px; color: #64748b;">Bolsa: <b id="lblFolio" style="color:#0284c7">--</b> | Donante: <b id="lblDonante">--</b></p>

        <form method="POST">
            <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="accion" value="registrar_analisis">
            <input type="hidden" name="unidad_id" id="inUnidadId" value="">

            <div class="grid-2">
                <div class="form-grp">
                    <label>VIH (Virus Inmunodeficiencia Humana) *</label>
                    <select name="vih" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
                <div class="form-grp">
                    <label>VHB (Hepatitis B) *</label>
                    <select name="vhb" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
                <div class="form-grp">
                    <label>VHC (Hepatitis C) *</label>
                    <select name="vhc" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
                <div class="form-grp">
                    <label>Sífilis (VDRL / Lues) *</label>
                    <select name="sifilis" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
                <div class="form-grp">
                    <label>Enfermedad de Chagas *</label>
                    <select name="chagas" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
                <div class="form-grp">
                    <label>Brucelosis *</label>
                    <select name="brucelosis" required><option value="negativo">Negativo (No Reactivo)</option><option value="positivo">Positivo (Reactivo)</option></select>
                </div>
            </div>

            <div class="form-grp" style="margin-bottom: 20px;">
                <label>Observaciones de Laboratorio</label>
                <textarea name="observaciones" rows="2" placeholder="Notas sobre el procesamiento o equipo utilizado..."></textarea>
            </div>

            <button type="submit" class="btn-save">Finalizar Análisis y Dictaminar Bolsa</button>
        </form>
    </div>
</div>

<script>
function abrirModalSerologia(unidad) {
    document.getElementById("inUnidadId").value = unidad.id;
    document.getElementById("lblFolio").textContent = unidad.folio_bolsa;
    document.getElementById("lblDonante").textContent = unidad.donante_nombre + " (" + unidad.tipo_sanguineo + ")";
    document.getElementById("modalLab").style.display = "flex";
}

function cerrarModal() {
    document.getElementById("modalLab").style.display = "none";
}
</script>

<?php require "layout/footer.php"; ?>