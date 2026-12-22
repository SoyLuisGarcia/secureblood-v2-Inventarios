<?php
require_once "../middleware/auth.php";
require_once "../config/database.php";
require_once "../controllers/donantesController.php";

if (($_SESSION['user']['permiso'] ?? '') != "admin") {
    header("Location: dashboard.php");
    exit;
}

$controller = new donantes($conexion);

// Eliminar registro
if (isset($_GET['delete'])) {
    $controller->destroy($_GET['delete']);
    header("Location: donantesAdmin.php");
    exit;
}

$donantes = $controller->index();

// Estadísticas
$total = count($donantes);
$sumEdad = 0; $minEdad = null; $maxEdad = null; $porTipo = [];
foreach ($donantes as $d) {
    $ed = (int)($d['edad'] ?? 0);
    $sumEdad += $ed;
    if ($ed > 0) {
        $minEdad = $minEdad === null ? $ed : min($minEdad, $ed);
        $maxEdad = $maxEdad === null ? $ed : max($maxEdad, $ed);
    }
    $t = $d['tipo'] ?? 'Sin tipo';
    $porTipo[$t] = ($porTipo[$t] ?? 0) + 1;
}
arsort($porTipo);
$edadProm = $total ? round($sumEdad / $total) : 0;
$tipoTop  = $porTipo ? array_key_first($porTipo) : '—';

$pageTitle = "Donantes";
$pageSub   = "Consulta el detalle de los donantes registrados por los usuarios";
$active    = "donantes";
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
    font-size: 30px;
    font-weight: 300;
    color: var(--c);
}
.kpi span {
    font-size: 13px;
    color: var(--muted);
}

.dist {
    display: grid;
    gap: 12px;
}
.dist .row {
    display: grid;
    grid-template-columns: 60px 1fr 40px;
    gap: 12px;
    align-items: center;
    font-size: 14px;
}
.dist .bar {
    height: 12px;
    background: #eef1f5;
    border-radius: 10px;
    overflow: hidden;
}
.dist .bar i {
    display: block;
    height: 100%;
    background: linear-gradient(90deg, #e53950, #ff7a8a);
    border-radius: 10px;
}

.filters {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}
.filters input[type="search"],
.filters select {
    padding: 8px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 14px;
    outline: none;
    background: #fff;
    color: var(--text);
    transition: border-color 0.2s;
}
.filters input[type="search"]:focus,
.filters select:focus {
    border-color: var(--primary);
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 500;
    border: none;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.2s ease;
    background: #e2e8f0;
    color: #334155;
}
.btn:hover {
    background: #cbd5e1;
}
.btn-accent {
    background: var(--accent);
    color: #fff;
}
.btn-accent:hover {
    opacity: 0.9;
}
.btn-danger {
    background: #fde8e8;
    color: var(--danger);
}
.btn-danger:hover {
    background: var(--danger);
    color: #fff;
}
.btn-ghost {
    background: transparent;
    color: var(--muted);
    border: 1px solid #cbd5e1;
}
.btn-ghost:hover {
    background: #f1f5f9;
    color: var(--text);
}
.btn-sm {
    padding: 6px 12px;
    font-size: 13px;
    border-radius: 6px;
}

.badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    text-align: center;
}
.b-bad {
    background: #fde8e8;
    color: var(--danger);
}

.table-wrap {
    overflow-x: auto;
}
.tbl {
    width: 100%;
    border-collapse: collapse;
    text-align: left;
    font-size: 14px;
}
.tbl th {
    background: #f8fafc;
    color: var(--muted);
    font-weight: 600;
    padding: 12px 14px;
    border-bottom: 2px solid #eef1f5;
    white-space: nowrap;
}
.tbl td {
    padding: 12px 14px;
    border-bottom: 1px solid #eef1f5;
    color: var(--text);
}
.tbl tbody tr:hover {
    background: #f8fafc;
}

.modal-bg {
    position: fixed;
    inset: 0;
    background: rgba(20,25,40,.55);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 1000;
    padding: 20px;
}
.modal-bg.open {
    display: flex;
}
.modal {
    background: #fff;
    border-radius: 18px;
    width: 100%;
    max-width: 480px;
    padding: 28px;
    box-shadow: 0 20px 50px rgba(0,0,0,.3);
    max-height: 90vh;
    overflow-y: auto;
}
.modal h3 {
    font-size: 20px;
    margin-bottom: 4px;
}
.modal .tp {
    display: inline-block;
    margin-bottom: 16px;
}
.det {
    display: flex;
    justify-content: space-between;
    gap: 14px;
    padding: 10px 0;
    border-top: 1px solid #eef1f5;
    font-size: 14.5px;
}
.det span {
    color: var(--muted);
    text-transform: capitalize;
}
.det b {
    text-align: right;
    word-break: break-word;
}

.empty {
    padding: 20px;
    text-align: center;
    color: var(--muted);
    background: #f8fafc;
    border-radius: 10px;
}
</style>

<section class="kpis">
    <div class="kpi" style="--c:#e53950"><b><?= $total ?></b><span>Donantes registrados</span></div>
    <div class="kpi" style="--c:#17b3cf"><b><?= $edadProm ?></b><span>Edad promedio (años)</span></div>
    <div class="kpi" style="--c:#8e6bd9"><b><?= e($tipoTop) ?></b><span>Tipo de sangre más frecuente</span></div>
    <div class="kpi" style="--c:#ff9f43"><b><?= $minEdad ? ($minEdad . ' - ' . $maxEdad) : '-' ?></b><span>Rango de edades</span></div>
</section>

<?php if ($porTipo): ?>
<div class="panel">
    <div class="panel-head"><h2>Donantes por tipo de sangre</h2></div>
    <div class="dist">
        <?php foreach ($porTipo as $tipo => $n): ?>
            <div class="row">
                <b><?= e($tipo) ?></b>
                <div class="bar"><i style="width:<?= round($n / max($porTipo) * 100) ?>%"></i></div>
                <span><?= $n ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="panel">
    <div class="panel-head">
        <h2>Listado de donantes (<?= $total ?>)</h2>
        <div class="filters">
            <input type="search" id="q" placeholder="Buscar...">
            <select id="fTipo">
                <option value="">Todos los tipos</option>
                <?php foreach (array_keys($porTipo) as $t): ?>
                    <option value="<?= e($t) ?>"><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
            <a href="reportes/reportes.php?tipo=donantes" class="btn btn-accent">Generar reporte</a>
        </div>
    </div>

    <?php if (!$donantes): ?>
        <div class="empty">Aún no hay donantes registrados. Los usuarios se registran desde su apartado "Ser donante".</div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="tbl" id="tablaDon">
        <thead><tr><th>#</th><th>Nombre</th><th>Edad</th><th>Tipo</th><th>Teléfono</th><th>Dirección</th><th>Acciones</th></tr></thead>
        <tbody>
        <?php foreach ($donantes as $i => $d): ?>
            <tr data-tipo="<?= e($d['tipo'] ?? '') ?>">
                <td><?= $i + 1 ?></td>
                <td><b><?= e($d['nombre'] ?? '') ?></b></td>
                <td><?= e($d['edad'] ?? '') ?></td>
                <td><span class="badge b-bad"><?= e($d['tipo'] ?? '') ?></span></td>
                <td><?= e($d['telefono'] ?? '') ?></td>
                <td><?= e($d['direccion'] ?? '') ?></td>
                <td>
                    <button type="button" class="btn btn-sm" data-json="<?= e(json_encode($d)) ?>" onclick="verDetalle(this)">Ver detalle</button>
                    <a href="?delete=<?= e($d['id']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('¿Eliminar este registro de donante?');">Eliminar</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Ventana de detalle -->
<div class="modal-bg" id="modalBg">
    <div class="modal">
        <h3 id="mNombre"></h3>
        <span class="badge b-bad tp" id="mTipo"></span>
        <div id="mDatos"></div>
        <div style="text-align:right;margin-top:18px"><button class="btn btn-ghost" onclick="cerrarDetalle()">Cerrar</button></div>
    </div>
</div>

<script>
function verDetalle(btn){
    var d = JSON.parse(btn.dataset.json);
    document.getElementById('mNombre').textContent = d.nombre || 'Donante';
    document.getElementById('mTipo').textContent = 'Tipo ' + (d.tipo || '—');
    var html = '';
    Object.keys(d).forEach(function(k){
        var v = (d[k] === null || d[k] === '') ? '—' : d[k];
        var label = k.replace(/_/g, ' ');
        var div = document.createElement('div'); div.className = 'det';
        var s = document.createElement('span'); s.textContent = label;
        var b = document.createElement('b'); b.textContent = v;
        div.appendChild(s); div.appendChild(b);
        html += div.outerHTML;
    });
    document.getElementById('mDatos').innerHTML = html;
    document.getElementById('modalBg').classList.add('open');
}
function cerrarDetalle(){ document.getElementById('modalBg').classList.remove('open'); }
document.getElementById('modalBg').addEventListener('click', function(e){ if (e.target === this) cerrarDetalle(); });
document.addEventListener('keydown', function(e){ if (e.key === 'Escape') cerrarDetalle(); });

// Filtros: texto + tipo
function filtrar(){
    var q = document.getElementById('q').value.toLowerCase();
    var t = document.getElementById('fTipo').value;
    document.querySelectorAll('#tablaDon tbody tr').forEach(function(tr){
        var okQ = tr.textContent.toLowerCase().indexOf(q) > -1;
        var okT = !t || tr.dataset.tipo === t;
        tr.style.display = (okQ && okT) ? '' : 'none';
    });
}
document.getElementById('q').addEventListener('input', filtrar);
document.getElementById('fTipo').addEventListener('change', filtrar);
</script>

<?php require "layout/footer.php"; ?>