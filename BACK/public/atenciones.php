<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../controllers/AtencionController.php";

$controller = new AtencionController($conexion);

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

$pageTitle = "Atenciones";
$pageSub   = "Registro de estudios y consumo de insumos por unidad";
$active    = "atenciones";
require_once __DIR__ . "/layout/header.php";
?>

<div class="container-fluid py-3">
    <?php if ($msgOk): ?>
        <div class="alert alert-success"><?= e($msgOk) ?></div>
    <?php endif; ?>
    <?php if ($msgErr): ?>
        <div class="alert alert-danger"><?= e($msgErr) ?></div>
    <?php endif; ?>

    <!-- Selector de unidad para cargar el stock local -->
    <form method="GET" class="mb-3 d-flex align-items-center gap-2">
        <label class="fw-semibold">Unidad activa:</label>
        <select name="unidad_id" class="form-select" style="max-width: 300px" onchange="this.form.submit()">
            <?php foreach ($unidades as $u): ?>
                <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === $unidadId ? 'selected' : '' ?>>
                    <?= e($u['codigo'] . ' - ' . $u['nombre']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>

    <!-- Formulario de Atención -->
    <div class="card mb-4">
        <div class="card-header fw-bold">Registrar nueva atención</div>
        <div class="card-body">
            <form method="POST" id="formAtencion">
                <input type="hidden" name="unidad_id" value="<?= $unidadId ?>">

                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label">Folio / CURP *</label>
                        <input type="text" name="folio" class="form-control" required placeholder="Ej. CURP o folio">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Paciente *</label>
                        <input type="text" name="paciente_nombre" class="form-control" required placeholder="Nombre completo">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tipo de estudio *</label>
                        <select name="tipo_estudio" class="form-select" required>
                            <option value="estudio_general">Estudio general</option>
                            <option value="estudio_mr">Estudio MR</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Descripción / Observaciones</label>
                        <textarea name="observaciones" class="form-control" rows="2" placeholder="Detalles de la atención..."></textarea>
                    </div>
                </div>

                <hr>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Insumos consumidos</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="agregarFilaInsumo()">+ Agregar insumo</button>
                </div>

                <div id="contenedorInsumos">
                    <div class="row g-2 mb-2 fila-insumo">
                        <div class="col-md-8">
                            <select name="insumo_lote_combo[]" class="form-select select-insumo" required onchange="syncHidden(this)">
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
                        <div class="col-md-3">
                            <input type="number" name="cantidad[]" class="form-control" min="1" value="1" required placeholder="Cantidad">
                        </div>
                        <div class="col-md-1 d-grid">
                            <button type="button" class="btn btn-outline-danger" onclick="eliminarFila(this)">×</button>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <button type="submit" class="btn btn-primary">Guardar atención y descontar inventario</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Historial de Atenciones -->
    <div class="card">
        <div class="card-header fw-bold">Atenciones registradas</div>
        <div class="table-responsive">
            <table class="table table-striped mb-0">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Fecha</th>
                        <th>Folio / CURP</th>
                        <th>Paciente</th>
                        <th>Tipo estudio</th>
                        <th>Unidad</th>
                        <th>Piezas</th>
                        <th>Descripción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($atenciones)): ?>
                        <tr><td colspan="8" class="text-center text-muted py-3">Sin atenciones registradas.</td></tr>
                    <?php else: ?>
                        <?php foreach ($atenciones as $a): ?>
                            <tr>
                                <td>ATN-<?= (int)$a['id'] ?></td>
                                <td><?= e($a['fecha_atencion']) ?></td>
                                <td><strong><?= e($a['folio']) ?></strong></td>
                                <td><?= e($a['paciente_nombre']) ?></td>
                                <td><?= e($a['tipo_estudio']) ?></td>
                                <td><?= e($a['unidad_nombre'] ?: '—') ?></td>
                                <td><?= (int)$a['total_piezas'] ?></td>
                                <td><?= e($a['observaciones'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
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