<?php
require_once __DIR__ . "/../middleware/auth.php";
require_once __DIR__ . "/../config/database.php";
$db = $conexion;

$rolActual = strtolower(trim($_SESSION['rol'] ?? ($_SESSION['user']['rol'] ?? '')));
$puedeEditar = in_array($rolActual, ['admin', 'administrador', 'almacen'], true);

$prefijosCat = [
    'Medios de contraste' => 'MC',
    'Jeringas'            => 'JR',
    'Conectores'          => 'CN',
    'Gadolinio'           => 'GD',
    'Otros'               => 'OT',
];

function generarSiguienteClave(PDO $db, string $categoria, array $prefijosCat): string {
    $pref = $prefijosCat[$categoria] ?? 'OT';
    $st = $db->prepare("SELECT clave FROM insumos WHERE clave LIKE ? ORDER BY clave DESC LIMIT 1");
    $st->execute([$pref . '-%']);
    $ultima = $st->fetchColumn();
    $num = 1;
    if ($ultima && preg_match('/^' . preg_quote($pref, '/') . '-(\d+)$/', $ultima, $m)) {
        $num = ((int)$m[1]) + 1;
    }
    return sprintf('%s-%03d', $pref, $num);
}

$msgOk = '';
$msgErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $puedeEditar) {
    $accion = $_POST['accion'] ?? '';

    try {
        if ($accion === 'crear') {
            $categoria    = trim($_POST['categoria'] ?? 'Otros');
            $clave        = generarSiguienteClave($db, $categoria, $prefijosCat);
            $nombre       = trim($_POST['nombre'] ?? '');
            $unidadMedida = trim($_POST['unidad_medida'] ?? 'Pieza');
            $stockMinimo  = max(0, (int)($_POST['stock_minimo'] ?? 0));

            if ($nombre === '') {
                $msgErr = 'El nombre del insumo es obligatorio.';
            } else {
                $ins = $db->prepare("
                    INSERT INTO insumos (clave, nombre, categoria, unidad_medida, stock_minimo, activo)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $ins->execute([$clave, $nombre, $categoria, $unidadMedida, $stockMinimo]);
                $msgOk = "Insumo {$clave} registrado.";
            }
        } elseif ($accion === 'editar') {
            $id           = (int)($_POST['id'] ?? 0);
            $nombre       = trim($_POST['nombre'] ?? '');
            $categoria    = trim($_POST['categoria'] ?? 'Otros');
            $unidadMedida = trim($_POST['unidad_medida'] ?? 'Pieza');
            $stockMinimo  = max(0, (int)($_POST['stock_minimo'] ?? 0));

            if ($id <= 0 || $nombre === '') {
                $msgErr = 'Datos incompletos para actualizar.';
            } else {
                $upd = $db->prepare("
                    UPDATE insumos
                    SET nombre = ?, categoria = ?, unidad_medida = ?, stock_minimo = ?
                    WHERE id = ?
                ");
                $upd->execute([$nombre, $categoria, $unidadMedida, $stockMinimo, $id]);
                $msgOk = "Insumo actualizado.";
            }
        } elseif ($accion === 'toggle') {
            $id     = (int)($_POST['id'] ?? 0);
            $activo = (int)($_POST['activo'] ?? 1) === 1 ? 0 : 1;
            if ($id > 0) {
                $db->prepare("UPDATE insumos SET activo = ? WHERE id = ?")->execute([$activo, $id]);
                $msgOk = $activo === 1 ? 'Insumo activado.' : 'Insumo desactivado.';
            }
        }
    } catch (Exception $e) {
        $msgErr = 'Error al guardar: ' . $e->getMessage();
    }
}

// Siguientes claves por categoría para vista previa inmediata en el modal
$siguientesClaves = [];
foreach ($prefijosCat as $catNombre => $pref) {
    try {
        $siguientesClaves[$catNombre] = generarSiguienteClave($db, $catNombre, $prefijosCat);
    } catch (Exception $e) {
        $siguientesClaves[$catNombre] = $pref . '-001';
    }
}

$insumos = [];
try {
    $insumos = $db->query("
        SELECT i.id, i.clave, i.nombre, i.categoria, i.unidad_medida, i.stock_minimo, i.activo,
               COALESCE(SUM(e.cantidad), 0) AS stock_total
        FROM insumos i
        LEFT JOIN existencias e ON e.insumo_id = i.id
        GROUP BY i.id, i.clave, i.nombre, i.categoria, i.unidad_medida, i.stock_minimo, i.activo
        ORDER BY i.activo DESC, i.clave ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $msgErr = 'No se pudo consultar el catálogo: ' . $e->getMessage();
}

$pageTitle = "Catálogo de Insumos";
$pageSub   = "Alta, edición y control de insumos ATR";
$active    = "catalogo";

require_once __DIR__ . "/layout/header.php";
?>

<style>
.cat-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:14px}
.cat-search{display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #cbd5e1;border-radius:10px;padding:8px 12px;min-width:260px}
.cat-search input{border:none;outline:none;font-size:13.5px;width:100%;color:#0f172a}
.cat-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.cat-chip{border:1px solid #cbd5e1;background:#fff;color:#475569;border-radius:999px;padding:6px 14px;font-size:12.5px;font-weight:600;cursor:pointer;transition:.15s}
.cat-chip:hover{border-color:#0891b2;color:#0e7490}
.cat-chip.active{background:#0891b2;border-color:#0891b2;color:#fff}
.cat-btn{display:inline-flex;align-items:center;gap:8px;border:none;border-radius:10px;padding:10px 16px;font-size:13.5px;font-weight:600;cursor:pointer;transition:.2s}
.cat-btn-primary{background:#0891b2;color:#fff}
.cat-btn-primary:hover{background:#0e7490}
.cat-btn-sec{background:#f1f5f9;color:#334155}
.cat-btn-sec:hover{background:#e2e8f0}
.cat-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(15,23,42,.03)}
.cat-table{width:100%;border-collapse:collapse;font-size:13.5px}
.cat-table th{text-align:left;padding:12px 14px;background:#f8fafc;color:#475569;font-size:12px;text-transform:uppercase;letter-spacing:.4px;border-bottom:1px solid #e2e8f0}
.cat-table td{padding:12px 14px;border-bottom:1px solid #f1f5f9;color:#1e293b;vertical-align:middle}
.cat-table tr:last-child td{border-bottom:none}
.cat-badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600}
.cat-badge.on{background:#dcfce7;color:#166534}
.cat-badge.off{background:#fee2e2;color:#991b1b}
.cat-badge.low{background:#fef3c7;color:#92400e}
.cat-badge.cat{background:#ecfeff;color:#0e7490}
.cat-actions{display:flex;gap:6px;align-items:center}
.cat-ic-btn{width:34px!important;height:34px!important;padding:0!important;margin:0!important;border-radius:8px;border:1px solid #cbd5e1!important;background:#fff!important;color:#334155!important;display:inline-flex!important;align-items:center!important;justify-content:center!important;cursor:pointer;transition:.15s}.cat-ic-btn svg{width:16px!important;height:16px!important;stroke:currentColor!important;display:block!important;flex-shrink:0!important}
.cat-ic-btn:hover{background:#ecfeff;color:#0e7490;border-color:#a5f3fc}
.cat-ic-btn.warn:hover{background:#fef2f2;color:#b91c1c;border-color:#fecaca}
.cat-alert{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13.5px;display:flex;align-items:center;gap:10px}
.cat-alert.ok{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
.cat-alert.err{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
.cat-modal-bg{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:2000;align-items:center;justify-content:center;padding:16px}
.cat-modal-bg.open{display:flex}
.cat-modal{background:#fff;border-radius:14px;width:100%;max-width:480px;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.cat-modal-hd{background:#0284c7;color:#fff;padding:16px 20px;display:flex;align-items:center;justify-content:space-between;font-weight:700;font-size:15px}
.cat-modal-hd button{background:none;border:none;color:#fff;cursor:pointer;display:flex;padding:2px}
.cat-modal-bd{padding:20px}
.cat-field{margin-bottom:14px}
.cat-field label{display:block;font-size:12.5px;font-weight:600;color:#334155;margin-bottom:5px}
.cat-field input,.cat-field select{width:100%;padding:9px 12px;border:1px solid #cbd5e1;border-radius:9px;font-size:13.5px;color:#0f172a;outline:none}
.cat-field input[readonly]{background:#f1f5f9;color:#0e7490;font-weight:700;cursor:not-allowed}
.cat-field input:focus,.cat-field select:focus{border-color:#0891b2;box-shadow:0 0 0 3px rgba(8,145,178,.12)}
.cat-row-2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.cat-empty{text-align:center;padding:40px 20px;color:#64748b;font-size:14px}
</style>

<?php if ($msgOk): ?>
    <div class="cat-alert ok">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg>
        <?= e($msgOk) ?>
    </div>
<?php endif; ?>

<?php if ($msgErr): ?>
    <div class="cat-alert err">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <?= e($msgErr) ?>
    </div>
<?php endif; ?>

<div class="cat-toolbar">
    <div class="cat-search">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" id="buscarInsumo" placeholder="Buscar por clave, nombre o categoría...">
    </div>
    <?php if ($puedeEditar): ?>
        <button type="button" class="cat-btn cat-btn-primary" onclick="abrirModalCrear()">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Nuevo insumo
        </button>
    <?php endif; ?>
</div>

<div class="cat-chips" id="filtrosCat">
    <button type="button" class="cat-chip active" data-cat="">Todos</button>
    <?php foreach (array_keys($prefijosCat) as $catOpt): ?>
        <button type="button" class="cat-chip" data-cat="<?= e(mb_strtolower($catOpt)) ?>"><?= e($catOpt) ?></button>
    <?php endforeach; ?>
</div>

<div class="cat-card">
    <?php if (empty($insumos)): ?>
        <div class="cat-empty">
            No hay insumos registrados todavía. Usa el botón <strong>Nuevo insumo</strong> para dar de alta el primero.
        </div>
    <?php else: ?>
        <div style="overflow-x:auto">
            <table class="cat-table" id="tablaInsumos">
                <thead>
                    <tr>
                        <th>Clave</th>
                        <th>Nombre</th>
                        <th>Categoría</th>
                        <th>Unidad</th>
                        <th>Existencia</th>
                        <th>Mínimo</th>
                        <th>Estado</th>
                        <?php if ($puedeEditar): ?><th style="width:96px">Acciones</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($insumos as $it):
                        $stockTotal = (int)$it['stock_total'];
                        $stockMin   = (int)$it['stock_minimo'];
                        $estaBajo   = ((int)$it['activo'] === 1 && $stockTotal <= $stockMin);
                    ?>
                        <tr data-cat="<?= e(mb_strtolower($it['categoria'] ?: 'otros')) ?>">
                            <td><strong><?= e($it['clave']) ?></strong></td>
                            <td><?= e($it['nombre']) ?></td>
                            <td><span class="cat-badge cat"><?= e($it['categoria'] ?: 'General') ?></span></td>
                            <td><?= e($it['unidad_medida'] ?: 'Pieza') ?></td>
                            <td>
                                <?php if ($estaBajo): ?>
                                    <span class="cat-badge low"><?= $stockTotal ?></span>
                                <?php else: ?>
                                    <strong><?= $stockTotal ?></strong>
                                <?php endif; ?>
                            </td>
                            <td><?= $stockMin ?></td>
                            <td>
                                <?php if ((int)$it['activo'] === 1): ?>
                                    <span class="cat-badge on">Activo</span>
                                <?php else: ?>
                                    <span class="cat-badge off">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($puedeEditar): ?>
                                <td>
                                    <div class="cat-actions">
                                        <button type="button" class="cat-ic-btn" title="Editar"
                                            onclick='abrirModalEditar(<?= json_encode($it, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                        </button>
                                        <form method="POST" style="margin:0">
                                            <input type="hidden" name="accion" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                                            <input type="hidden" name="activo" value="<?= (int)$it['activo'] ?>">
                                            <button type="submit" class="cat-ic-btn <?= (int)$it['activo'] === 1 ? 'warn' : '' ?>" title="<?= (int)$it['activo'] === 1 ? 'Desactivar' : 'Activar' ?>">
                                                <?php if ((int)$it['activo'] === 1): ?>
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/></svg>
                                                <?php else: ?>
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                                <?php endif; ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($puedeEditar): ?>
<div class="cat-modal-bg" id="modalInsumo">
    <div class="cat-modal">
        <div class="cat-modal-hd">
            <span id="modalTitulo">Nuevo insumo</span>
            <button type="button" onclick="cerrarModal()" aria-label="Cerrar">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" class="cat-modal-bd">
            <input type="hidden" name="accion" id="formAccion" value="crear">
            <input type="hidden" name="id" id="formId" value="">

            <div class="cat-row-2">
                <div class="cat-field">
                    <label for="fCategoria">Categoría</label>
                    <select name="categoria" id="fCategoria" onchange="actualizarSugeridos()">
                        <option value="Medios de contraste">Medios de contraste</option>
                        <option value="Jeringas">Jeringas</option>
                        <option value="Conectores">Conectores</option>
                        <option value="Gadolinio">Gadolinio</option>
                        <option value="Otros">Otros</option>
                    </select>
                </div>
                <div class="cat-field">
                    <label for="fClave">Clave (automática)</label>
                    <input type="text" name="clave" id="fClave" readonly>
                </div>
            </div>

            <div class="cat-field">
                <label for="fNombre">Nombre del insumo</label>
                <input type="text" name="nombre" id="fNombre" placeholder="Ej. Medio de contraste 350mg/mL" required>
            </div>

            <div class="cat-row-2">
                <div class="cat-field">
                    <label for="fUnidad">Unidad de medida</label>
                    <select name="unidad_medida" id="fUnidad">
                        <option value="Frasco">Frasco</option>
                        <option value="Pieza">Pieza</option>
                        <option value="Caja">Caja</option>
                        <option value="Paquete">Paquete</option>
                        <option value="mL">mL</option>
                    </select>
                </div>
                <div class="cat-field">
                    <label for="fStockMin">Stock mínimo</label>
                    <input type="number" name="stock_minimo" id="fStockMin" min="0" value="5" required>
                </div>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:18px">
                <button type="button" class="cat-btn cat-btn-sec" onclick="cerrarModal()">Cancelar</button>
                <button type="submit" class="cat-btn cat-btn-primary">Guardar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const siguientesClaves = <?= json_encode($siguientesClaves, JSON_UNESCAPED_UNICODE) ?>;
const unidadSugerida = {
    'Medios de contraste': 'Frasco',
    'Gadolinio': 'Frasco',
    'Jeringas': 'Pieza',
    'Conectores': 'Pieza',
    'Otros': 'Pieza'
};
const modal = document.getElementById('modalInsumo');

function actualizarSugeridos() {
    if (document.getElementById('formAccion').value !== 'crear') return;
    const cat = document.getElementById('fCategoria').value;
    document.getElementById('fClave').value = siguientesClaves[cat] || 'OT-001';
    document.getElementById('fUnidad').value = unidadSugerida[cat] || 'Pieza';
}

function abrirModalCrear() {
    document.getElementById('modalTitulo').textContent = 'Nuevo insumo';
    document.getElementById('formAccion').value = 'crear';
    document.getElementById('formId').value = '';
    document.getElementById('fCategoria').value = 'Medios de contraste';
    document.getElementById('fNombre').value = '';
    document.getElementById('fStockMin').value = 5;
    actualizarSugeridos();
    modal.classList.add('open');
    setTimeout(() => document.getElementById('fNombre').focus(), 50);
}

function abrirModalEditar(it) {
    document.getElementById('modalTitulo').textContent = 'Editar insumo';
    document.getElementById('formAccion').value = 'editar';
    document.getElementById('formId').value = it.id;
    document.getElementById('fClave').value = it.clave || '';
    document.getElementById('fNombre').value = it.nombre || '';
    document.getElementById('fStockMin').value = it.stock_minimo || 0;
    document.getElementById('fCategoria').value = it.categoria || 'Otros';
    document.getElementById('fUnidad').value = it.unidad_medida || 'Pieza';
    modal.classList.add('open');
}

function cerrarModal() {
    if (modal) modal.classList.remove('open');
}

if (modal) {
    modal.addEventListener('click', function(e) {
        if (e.target === modal) cerrarModal();
    });
}

let catFiltro = '';
function filtrarTabla() {
    const q = (document.getElementById('buscarInsumo')?.value || '').toLowerCase();
    document.querySelectorAll('#tablaInsumos tbody tr').forEach(tr => {
        const matchCat = !catFiltro || tr.dataset.cat === catFiltro;
        const matchTxt = tr.textContent.toLowerCase().includes(q);
        tr.style.display = (matchCat && matchTxt) ? '' : 'none';
    });
}

document.getElementById('buscarInsumo')?.addEventListener('input', filtrarTabla);
document.querySelectorAll('#filtrosCat .cat-chip').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('#filtrosCat .cat-chip').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        catFiltro = this.dataset.cat || '';
        filtrarTabla();
    });
});
</script>

<?php require_once __DIR__ . "/layout/footer.php"; ?>