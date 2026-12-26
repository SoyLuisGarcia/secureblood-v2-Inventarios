<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../controllers/AtencionController.php";

$db = $conexion;
$controller = new AtencionController($db);

$usuarioId = $_SESSION['user_id'] ?? $_SESSION['usuario_id'] ?? null;
$unidadId  = isset($_GET['unidad_id']) ? (int)$_GET['unidad_id'] : (int)($_SESSION['unidad_id'] ?? 1);

$msgOk  = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $unidadId = (int)($_POST['unidad_id'] ?? $unidadId);
    $res = $controller->store($_POST, $usuarioId ? (int)$usuarioId : null);
    if ($res['ok']) {
        $msgOk = $res['mensaje'];
        if (!empty($res['alertas'])) {
            $msgOk .= " Se generó(n) {$res['alertas']} alerta(s) de stock bajo.";
        }
    } else {
        $msgErr = $res['mensaje'];
    }
}

$unidades   = $controller->unidades();
$insumos    = $controller->insumosPorUnidad($unidadId);
$atenciones = $controller->index();

$pageTitle = "Atenciones y Consumo";
$pageSub   = "Registro de consumo por unidad y atención";
$active    = "consumos";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.atn-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:22px 24px;margin-bottom:20px;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.atn-card-title{margin:0 0 16px 0;font-size:16px;font-weight:700;color:#0f172a;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px}
.atn-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:14px}
.atn-field label{display:block;font-size:12.5px;font-weight:600;color:#475569;margin-bottom:6px}
.atn-in,.atn-sel,.atn-txt{width:100%;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:10px;padding:9px 12px;font-size:13.5px;color:#1e293b;background:#fff;outline:none}
.atn-in:focus,.atn-sel:focus,.atn-txt:focus{border-color:#0891b2;box-shadow:0 0 0 3px rgba(8,145,178,.12)}
.atn-btn{background:#0891b2;color:#fff;border:none;border-radius:10px;padding:10px 18px;font-size:13.5px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;text-decoration:none}
.atn-btn:hover{background:#0e7490}
.atn-btn-sec{background:#f1f5f9;color:#334155;border:1px solid #cbd5e1}
.atn-btn-sec:hover{background:#e2e8f0}
.atn-btn-del{background:#fee2e2;color:#991b1b;border:none;border-radius:10px;padding:9px 13px;font-size:14px;font-weight:700;cursor:pointer}
.atn-btn-del:hover{background:#fecaca}
.atn-alert-ok{background:#dcfce7;color:#166534;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13.5px;border:1px solid #bbf7d0}
.atn-alert-err{background:#fee2e2;color:#991b1b;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13.5px;border:1px solid #fecaca}
.atn-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px}
.atn-row{display:grid;grid-template-columns:1fr 130px 44px;gap:10px;margin-bottom:10px;align-items:center}
.atn-tbl-wrap{overflow-x:auto;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.atn-tbl{width:100%;border-collapse:collapse;font-size:13.5px}
.atn-tbl th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;border-bottom:1px solid #e2e8f0}
.atn-tbl td{padding:11px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b}
.atn-badge{display:inline-flex;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:#e0f2fe;color:#0369a1}
.atn-badge-mr{background:#f3e8ff;color:#6b21a8}
@media (max-width: 640px){.atn-row{grid-template-columns:1fr 90px 40px}}
</style>

<?php if ($msgOk): ?>
    <div class="atn-alert-ok"><?= e($msgOk) ?></div>
<?php endif; ?>
<?php if ($msgErr): ?>
    <div class="atn-alert-err"><?= e($msgErr) ?></div>
<?php endif; ?>

<!-- Selector de unidad -->
<form method="GET" class="atn-bar">
    <label for="unidad_id" style="font-size:13.5px;font-weight:600;color:#475569;">Unidad activa:</label>
    <select name="unidad_id" id="unidad_id" class="atn-sel" style="max-width:300px" onchange="this.form.submit()">
        <?php foreach ($unidades as $u): ?>
            <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $unidadId ? 'selected' : '' ?>>
                <?= e($u['codigo'] . ' - ' . $u['nombre']) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<!-- Formulario de registro de atención -->
<div class="atn-card">
    <h2 class="atn-card-title">Registrar nueva atención</h2>
    <form method="POST" id="formAtencion">
        <input type="hidden" name="unidad_id" value="<?= $unidadId ?>">

        <div class="atn-grid">
            <div class="atn-field">
                <label>Folio / CURP *</label>
                <input type="text" name="folio" class="atn-in" required placeholder="Ej. 012-2026 o CURP">
            </div>
            <div class="atn-field">
                <label>Paciente *</label>
                <input type="text" name="paciente_nombre" class="atn-in" required placeholder="Nombre completo">
            </div>
            <div class="atn-field">
                <label>Tipo de estudio *</label>
                <select name="tipo_estudio" class="atn-sel" required>
                    <option value="estudio_general">Estudio general</option>
                    <option value="estudio_mr">Estudio MR</option>
                </select>
            </div>
        </div>

        <div class="atn-field" style="margin-bottom:18px;">
            <label>Descripción / Observaciones</label>
            <textarea name="observaciones" class="atn-txt" rows="2" placeholder="Detalles de la atención o estudio..."></textarea>
        </div>

        <hr style="border:none;border-top:1px solid #e2e8f0;margin:18px 0;">

        <div class="atn-card-title" style="margin-bottom:12px;">
            <span>Insumos consumidos</span>
            <button type="button" class="atn-btn atn-btn-sec" style="padding:7px 12px;font-size:12.5px;" onclick="agregarFilaInsumo()">+ Agregar insumo</button>
        </div>

        <div id="contenedorInsumos">
            <div class="atn-row fila-insumo">
                <div>
                    <select name="insumo_lote_combo[]" class="atn-sel select-insumo" required onchange="syncHidden(this)">
                        <option value="">-- Selecciona un insumo --</option>
                        <?php foreach ($insumos as $in): ?>
                            <option value="<?= (int)$in['id'] ?>|<?= $in['lote_id'] !== null ? (int)$in['lote_id'] : '' ?>">
                                <?= e($in['clave'] . ' · ' . $in['nombre']) ?>
                                <?= $in['numero_lote'] ? ' (Lote: ' . e($in['numero_lote']) . ')' : '' ?>
                                — Stock: <?= (int)$in['cantidad_disponible'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="insumo_id[]" class="h-insumo">
                    <input type="hidden" name="lote_id[]" class="h-lote">
                </div>
                <div>
                    <input type="number" name="cantidad[]" class="atn-in" min="1" value="1" required placeholder="Cantidad">
                </div>
                <div>
                    <button type="button" class="atn-btn-del" onclick="eliminarFila(this)" title="Quitar fila">×</button>
                </div>
            </div>
        </div>

        <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap;">
            <button type="submit" class="atn-btn">Guardar atención y descontar inventario</button>
            <a href="dashboard_admin.php" class="atn-btn atn-btn-sec">Volver al Dashboard</a>
        </div>
    </form>
</div>

<!-- Historial de atenciones -->
<div class="atn-tbl-wrap">
    <?php if (empty($atenciones)): ?>
        <div style="padding:36px 20px;text-align:center;color:#64748b;font-size:14px;">Aún no hay atenciones registradas.</div>
    <?php else: ?>
        <table class="atn-tbl">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Folio / CURP</th>
                    <th>Paciente</th>
                    <th>Tipo de estudio</th>
                    <th>Unidad</th>
                    <th>Piezas</th>
                    <th>Descripción</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($atenciones as $a):
                    $esMr = ($a['tipo_estudio'] ?? '') === 'estudio_mr';
                ?>
                    <tr>
                        <td><strong>ATN-<?= (int)$a['id'] ?></strong></td>
                        <td><?= e($a['fecha_atencion']) ?></td>
                        <td><strong><?= e($a['folio']) ?></strong></td>
                        <td><?= e($a['paciente_nombre']) ?></td>
                        <td>
                            <span class="atn-badge <?= $esMr ? 'atn-badge-mr' : '' ?>">
                                <?= e($esMr ? 'Estudio MR' : 'Estudio general') ?>
                            </span>
                        </td>
                        <td><?= e($a['unidad_nombre'] ?: '—') ?></td>
                        <td><strong><?= (int)$a['total_piezas'] ?></strong></td>
                        <td><?= e($a['observaciones'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
function syncHidden(selectEl) {
    const row = selectEl.closest('.fila-insumo');
    const parts = (selectEl.value || '').split('|');
    row.querySelector('.h-insumo').value = parts[0] || '';
    row.querySelector('.h-lote').value   = parts[1] || '';
}

function agregarFilaInsumo() {
    const cont = document.getElementById('contenedorInsumos');
    const first = cont.querySelector('.fila-insumo');
    const clone = first.cloneNode(true);
    clone.querySelector('.select-insumo').value = '';
    clone.querySelector('.h-insumo').value = '';
    clone.querySelector('.h-lote').value = '';
    clone.querySelector('input[name="cantidad[]"]').value = 1;
    cont.appendChild(clone);
}

function eliminarFila(btn) {
    const cont = document.getElementById('contenedorInsumos');
    if (cont.querySelectorAll('.fila-insumo').length > 1) {
        btn.closest('.fila-insumo').remove();
    }
}
</script>

<?php require_once __DIR__ . "/layout/footer.php"; ?>