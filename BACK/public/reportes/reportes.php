<?php
require_once __DIR__ . "/../../middleware/auth.php";
require_once __DIR__ . "/../../config/database.php";
require_once __DIR__ . "/../../controllers/reportesController.php";

$db = $conexion;
$f = rep_obtener_filtros($_GET);
$f = rep_aplicar_scope_rol($f);

$datos = rep_obtener_datos_ejecutivo($db, $f);
$inc   = rep_obtener_incidencias_recepcion($db, $f);

// Exportaciones directas
$export = trim((string)($_GET['export'] ?? ''));
if ($export === 'csv_reporte') rep_exportar_csv($datos, $f, 'reporte');
if ($export === 'csv_detalle') rep_exportar_csv($datos, $f, 'detalle');
$postExport = $_POST['export'] ?? '';
if ($export === 'xlsx_resumen' || $postExport === 'xlsx_resumen') {
    $chartImg = isset($_POST['chart_img']) ? (string)$_POST['chart_img'] : null;
    $chartTitle = isset($_POST['chart_title']) ? trim((string)$_POST['chart_title']) : '';
    rep_exportar_xlsx($datos, $f, 'resumen', $chartImg, $chartTitle);
}
if ($export === 'xlsx_detalle' || $postExport === 'xlsx_detalle') {
    $chartImg = isset($_POST['chart_img']) ? (string)$_POST['chart_img'] : null;
    $chartTitle = isset($_POST['chart_title']) ? trim((string)$_POST['chart_title']) : '';
    rep_exportar_xlsx($datos, $f, 'detalle', $chartImg, $chartTitle);
}
if ($export === 'pdf' || $postExport === 'pdf') {
    $chartImg = isset($_POST['chart_img']) ? (string)$_POST['chart_img'] : null;
    $chartTitle = isset($_POST['chart_title']) ? trim((string)$_POST['chart_title']) : '';
    rep_exportar_pdf($datos, $inc, $f, $chartImg, $chartTitle);
}

$traz = rep_obtener_trazabilidad_y_fefo($db, $f);

if (!function_exists('e')) {
    function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
}

require_once __DIR__ . "/../layout/header.php";

$t = $datos['totales'];
$mg = $datos['mensual_global'];
$mesNombres = ['ENE','FEB','MAR','ABR','MAY','JUN','JUL','AGO','SEP','OCT','NOV','DIC'];

$qsBase = http_build_query([
    'anio' => $f['anio'],
    'temporada' => $f['temporada'],
    'unidad_id' => $f['unidad_id'],
]);
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>
  .rp-wrap { display:grid; gap:18px; }
  .rp-card { background:#fff; border:1px solid #e2e8f0; border-radius:14px; padding:18px; box-shadow:0 2px 8px rgba(15,23,42,.04); }
  .rp-filters { display:flex; flex-wrap:wrap; gap:10px; align-items:end; justify-content:space-between; }
  .rp-fgroup { display:flex; flex-wrap:wrap; gap:10px; align-items:end; }
  .rp-field label { display:block; font-size:11.5px; font-weight:700; color:#475569; margin-bottom:4px; text-transform:uppercase; }
  .rp-field select, .rp-field input { padding:8px 10px; border:1px solid #cbd5e1; border-radius:8px; font-size:13px; background:#fff; }
  .rp-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 13px; border-radius:8px; border:1px solid transparent; font-size:13px; font-weight:600; cursor:pointer; text-decoration:none; }
  .rp-btn-prim { background:#0284c7; color:#fff; }
  .rp-btn-dark { background:#0f172a; color:#fff; }
  .rp-btn-ok   { background:#0f766e; color:#fff; }
  .rp-btn-out  { background:#fff; color:#334155; border-color:#cbd5e1; }
  .rp-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:14px; }
  .rp-kpi { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:15px 16px; }
  .rp-kpi small { font-size:11.5px; font-weight:700; color:#64748b; text-transform:uppercase; }
  .rp-kpi strong { display:block; font-size:26px; color:#0f172a; margin-top:4px; }
  .rp-tabs { display:flex; flex-wrap:wrap; gap:8px; border-bottom:1px solid #e2e8f0; padding-bottom:10px; }
  .rp-tab { padding:7px 14px; border-radius:8px; font-size:13px; font-weight:600; color:#475569; text-decoration:none; background:#f8fafc; border:1px solid #e2e8f0; }
  .rp-tab.active { background:#0284c7; color:#fff; border-color:#0284c7; }
  .rp-charts { display:grid; grid-template-columns:repeat(auto-fit,minmax(320px,1fr)); gap:16px; }
  .rp-table-wrap { overflow-x:auto; }
  .rp-table { width:100%; border-collapse:collapse; font-size:12.5px; }
  .rp-table th, .rp-table td { padding:8px 10px; border-bottom:1px solid #e2e8f0; white-space:nowrap; }
  .rp-table thead th { background:#f8fafc; color:#334155; font-weight:700; text-align:right; }
  .rp-table thead th:first-child, .rp-table thead th:nth-child(2), .rp-table tbody td:first-child, .rp-table tbody td:nth-child(2) { text-align:left; }
  .rp-table tbody td { text-align:right; }
  .rp-badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; }
  .rp-b-ok { background:#dcfce7; color:#166534; }
  .rp-b-warn { background:#fef3c7; color:#92400e; }
  .rp-b-err { background:#fee2e2; color:#991b1b; }
</style>

<div class="rp-wrap">
  <div class="rp-card">
    <form method="GET" class="rp-filters">
      <input type="hidden" name="tab" value="<?= e($f['tab']) ?>">
      <div class="rp-fgroup">
        <div class="rp-field">
          <label>Año</label>
          <select name="anio">
            <?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 3; $y--): ?>
              <option value="<?= $y ?>" <?= $f['anio'] === $y ? 'selected' : '' ?>><?= $y ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="rp-field">
          <label>Temporada</label>
          <select name="temporada">
            <option value="anual" <?= $f['temporada']==='anual'?'selected':'' ?>>Anual (Ene–Dic)</option>
            <option value="q1" <?= $f['temporada']==='q1'?'selected':'' ?>>Trimestre 1 (Ene–Mar)</option>
            <option value="q2" <?= $f['temporada']==='q2'?'selected':'' ?>>Trimestre 2 (Abr–Jun)</option>
            <option value="q3" <?= $f['temporada']==='q3'?'selected':'' ?>>Trimestre 3 (Jul–Sep)</option>
            <option value="q4" <?= $f['temporada']==='q4'?'selected':'' ?>>Trimestre 4 (Oct–Dic)</option>
            <option value="verano" <?= $f['temporada']==='verano'?'selected':'' ?>>Verano (Jun–Ago)</option>
            <option value="cierre" <?= $f['temporada']==='cierre'?'selected':'' ?>>Cierre de año (Oct–Dic)</option>
          </select>
        </div>
        <div class="rp-field">
          <label>Hospital / Unidad</label>
          <?php if (!empty($f['scope_fijo'])): ?>
            <input type="hidden" name="unidad_id" value="<?= (int)$f['unidad_id'] ?>">
            <select disabled>
              <?php foreach ($datos['unidades_lista'] as $u): if ((int)$u['id'] !== (int)$f['unidad_id']) continue; ?>
                <option selected><?= e($u['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <select name="unidad_id">
              <option value="0">Todas las unidades</option>
              <?php foreach ($datos['unidades_lista'] as $u): ?>
                <option value="<?= (int)$u['id'] ?>" <?= $f['unidad_id']===(int)$u['id']?'selected':'' ?>><?= e($u['nombre']) ?></option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
        </div>
        <button type="submit" class="rp-btn rp-btn-prim">Aplicar filtros</button>
      </div>
      <div class="rp-fgroup">
        <a class="rp-btn rp-btn-dark" href="#" onclick="submitExportWithChart('pdf'); return false;">Exportar PDF</a>
        <a class="rp-btn rp-btn-ok" href="#" onclick="submitExportWithChart('xlsx_resumen'); return false;">Excel Reporte</a>
        <a class="rp-btn rp-btn-out" href="#" onclick="submitExportWithChart('xlsx_detalle'); return false;">Excel Detalle por mes</a>
      </div>
    </form>

    <?php if ($datos['alertas_calidad'] > 0): ?>
      <div style="margin-top:12px;padding:10px 12px;border-radius:8px;background:#fef3c7;color:#92400e;font-size:12.5px;">
        <strong>Alerta de conciliación:</strong> <?= (int)$datos['alertas_calidad'] ?> unidad(es) registran estudios realizados pero presentan stock en 0 en dos o más insumos clave.
      </div>
    <?php endif; ?>
  </div>

  <div class="rp-kpis">
    <div class="rp-kpi">
      <small>Medios de contraste (consumo)</small>
      <strong><?= number_format($t['medios']) ?></strong>
      <span style="font-size:12px;color:#64748b;">Stock actual: <?= number_format($t['stock_medios']) ?></span>
    </div>
    <div class="rp-kpi">
      <small>Estudios realizados / MR</small>
      <strong><?= number_format($t['estudios']) ?> <span style="font-size:15px;color:#0284c7;">/ <?= number_format($t['estudios_mr']) ?> MR</span></strong>
      <span style="font-size:12px;color:#64748b;">Gadolinio: <?= number_format($t['gadolinio']) ?> · Jeringas: <?= number_format($t['jeringas']) ?></span>
    </div>
    <div class="rp-kpi">
      <small>Promedio Medios / Estudio</small>
      <strong><?= number_format($t['ratio_global'], 2) ?></strong>
      <span class="rp-badge <?= ($t['ratio_global'] > 1.2 || $t['ratio_global'] < 0.7) && $t['estudios'] > 0 ? 'rp-b-warn' : 'rp-b-ok' ?>">Meta ref.: 1.00–1.20</span>
    </div>
    <div class="rp-kpi">
      <small>Cumplimiento de recepción</small>
      <strong><?= number_format($inc['cumplimiento_pct'], 1) ?>%</strong>
      <span style="font-size:12px;color:#64748b;"><?= (int)$inc['parciales'] ?> incidencia(s) / parcial(es)</span>
    </div>
  </div>

  <div class="rp-tabs">
    <a class="rp-tab <?= $f['tab']==='ejecutivo'?'active':'' ?>" href="?<?= $qsBase ?>&tab=ejecutivo">1. Ejecutivo Anual/Mensual</a>
    <a class="rp-tab <?= $f['tab']==='estacionalidad'?'active':'' ?>" href="?<?= $qsBase ?>&tab=estacionalidad">2. Temporadas y Estacionalidad</a>
    <a class="rp-tab <?= $f['tab']==='trazabilidad'?'active':'' ?>" href="?<?= $qsBase ?>&tab=trazabilidad">3. Trazabilidad y FEFO</a>
    <a class="rp-tab <?= $f['tab']==='incidencias'?'active':'' ?>" href="?<?= $qsBase ?>&tab=incidencias">4. Recepciones Parciales e Incidencias</a>
  </div>

  <?php if ($f['tab'] === 'ejecutivo'): ?>
    <div class="rp-charts">
      <div class="rp-card"><canvas id="chHosp" height="220"></canvas></div>
      <div class="rp-card"><canvas id="chMensual" height="220"></canvas></div>
    </div>
    <div class="rp-card rp-table-wrap">
      <table class="rp-table">
        <thead>
          <tr>
            <th>ID</th><th>Hospital</th><th>Medios</th><th>Gadolinio</th><th>Conectores</th><th>Jeringas</th>
            <th>Estudios</th><th>MR</th><th>Stk Med.</th><th>Stk Gad.</th><th>Stk Con.</th><th>Stk Jer.</th><th>Ratio</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($datos['filas'] as $fila): ?>
            <tr>
              <td><?= (int)$fila['id'] ?></td>
              <td>
                <?= e($fila['hospital']) ?>
                <?php if ($fila['alerta_dato']): ?><span class="rp-badge rp-b-warn">Conciliar</span><?php endif; ?>
              </td>
              <td><?= number_format($fila['medios']) ?></td>
              <td><?= number_format($fila['gadolinio']) ?></td>
              <td><?= number_format($fila['conectores']) ?></td>
              <td><?= number_format($fila['jeringas']) ?></td>
              <td><?= number_format($fila['estudios']) ?></td>
              <td><?= number_format($fila['estudios_mr']) ?></td>
              <td><?= number_format($fila['stock_medios']) ?></td>
              <td><?= number_format($fila['stock_gadolinio']) ?></td>
              <td><?= number_format($fila['stock_conectores']) ?></td>
              <td><?= number_format($fila['stock_jeringas']) ?></td>
              <td><?= $fila['ratio'] === null ? 'Sin reg.' : number_format($fila['ratio'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php elseif ($f['tab'] === 'estacionalidad'): ?>
    <div class="rp-card"><canvas id="chRatio" height="110"></canvas></div>
    <div class="rp-card rp-table-wrap">
      <table class="rp-table">
        <thead>
          <tr><th>Hospital</th><th>Concepto</th><?php foreach ($mesNombres as $mn) echo "<th>$mn</th>"; ?></tr>
        </thead>
        <tbody>
          <?php foreach ($datos['filas'] as $fila): ?>
            <?php foreach (['medios'=>'Medios','gadolinio'=>'Gadolinio','estudios'=>'Estudios','estudios_mr'=>'Estudios MR'] as $k => $lbl): ?>
              <tr>
                <td><?= e($fila['hospital']) ?></td>
                <td style="text-align:left;"><?= $lbl ?></td>
                <?php for ($m=1;$m<=12;$m++): ?><td><?= number_format($fila['meses'][$k][$m]) ?></td><?php endfor; ?>
              </tr>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php elseif ($f['tab'] === 'trazabilidad'): ?>
    <div class="rp-card rp-table-wrap">
      <h3 style="margin:0 0 10px;">Alertas FEFO: lotes próximos a caducar (≤ 90 días)</h3>
      <table class="rp-table">
        <thead><tr><th>Clave</th><th>Insumo</th><th>Lote</th><th>Caducidad</th><th>Días rest.</th><th>Stock</th></tr></thead>
        <tbody>
          <?php if (!$traz['caducidades']): ?>
            <tr><td colspan="6" style="text-align:center;color:#64748b;">Sin lotes próximos a caducar con stock activo.</td></tr>
          <?php else: foreach ($traz['caducidades'] as $c): ?>
            <tr>
              <td><?= e($c['clave']) ?></td>
              <td><?= e($c['insumo']) ?></td>
              <td><?= e($c['numero_lote']) ?></td>
              <td><?= e($c['fecha_caducidad']) ?></td>
              <td><span class="rp-badge <?= (int)$c['dias_restantes']<=30?'rp-b-err':'rp-b-warn' ?>"><?= (int)$c['dias_restantes'] < 0 ? 'Vencido (' . (int)$c['dias_restantes'] . ' d)' : (int)$c['dias_restantes'] . ' d' ?></span></td>
              <td><?= number_format((float)$c['stock_lote']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="rp-card rp-table-wrap">
      <h3 style="margin:0 0 10px;">Últimos envíos y préstamos excepcionales</h3>
      <table class="rp-table">
        <thead><tr><th>Folio</th><th>Origen</th><th>Destino</th><th>Estado</th><th>Fecha envío</th><th>Recepción</th></tr></thead>
        <tbody>
          <?php foreach ($traz['envios'] as $ev): ?>
            <tr>
              <td><?= e($ev['folio']) ?></td>
              <td><?= e($ev['origen'] ?: 'Almacén') ?></td>
              <td><?= e($ev['destino'] ?: '—') ?></td>
              <td><span class="rp-badge <?= strtolower($ev['estado'])==='recibido'?'rp-b-ok':'rp-b-warn' ?>"><?= e($ev['estado']) ?></span></td>
              <td><?= e($ev['fecha_envio']) ?></td>
              <td><?= e($ev['fecha_recepcion'] ?: '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="rp-charts">
      <div class="rp-card"><canvas id="chInc" height="190"></canvas></div>
      <div class="rp-card rp-table-wrap">
        <h3 style="margin:0 0 10px;">Recepciones parciales / con incidencias</h3>
        <table class="rp-table">
          <thead><tr><th>Folio</th><th>Destino</th><th>Observaciones</th><th>Fecha</th></tr></thead>
          <tbody>
            <?php if (!$inc['items']): ?>
              <tr><td colspan="4" style="text-align:center;color:#64748b;">No hay incidencias registradas en el periodo.</td></tr>
            <?php else: foreach ($inc['items'] as $ir): ?>
              <tr>
                <td><?= e($ir['folio']) ?></td>
                <td><?= e($ir['unidad_destino'] ?: '—') ?></td>
                <td style="text-align:left;"><?= e($ir['observaciones']) ?></td>
                <td><?= e($ir['fecha_recepcion'] ?: $ir['fecha_envio']) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
const mesesLbl = <?= json_encode($mesNombres) ?>;
const filasData = <?= json_encode($datos['filas']) ?>;
const mgData = <?= json_encode($mg) ?>;

if (document.getElementById('chHosp')) {
  new Chart(document.getElementById('chHosp'), {
    type: 'bar',
    data: {
      labels: filasData.map(x => x.hospital.replace('HOSPITAL ', '').slice(0, 22)),
      datasets: [
        { label: 'Consumo Medios', data: filasData.map(x => x.medios), backgroundColor: '#1d4ed8' },
        { label: 'Stock actual', data: filasData.map(x => x.stock_medios), backgroundColor: '#f59e0b' }
      ]
    },
    options: { indexAxis: 'y', responsive: true, plugins: { title: { display: true, text: 'Consumo vs. Stock actual (Medios)' } } }
  });
}

if (document.getElementById('chMensual')) {
  new Chart(document.getElementById('chMensual'), {
    type: 'bar',
    data: {
      labels: mesesLbl,
      datasets: [
        { label: 'Medios', data: Object.values(mgData.medios), backgroundColor: '#2563eb' },
        { label: 'Estudios', data: Object.values(mgData.estudios), type: 'line', borderColor: '#0f766e', backgroundColor: '#0f766e', tension: 0.25 }
      ]
    },
    options: { responsive: true, plugins: { title: { display: true, text: 'Estacionalidad mensual: Medios vs. Estudios' } } }
  });
}

if (document.getElementById('chRatio')) {
  new Chart(document.getElementById('chRatio'), {
    type: 'line',
    data: {
      labels: mesesLbl,
      datasets: [
        { label: 'Ratio Medios/Estudio', data: Object.values(mgData.ratio), borderColor: '#0284c7', backgroundColor: 'rgba(2,132,199,.15)', fill: true, tension: 0.25 },
        { label: 'Meta sup. (1.20)', data: Array(12).fill(1.2), borderColor: '#dc2626', borderDash: [6, 4], pointRadius: 0 }
      ]
    },
    options: { responsive: true, plugins: { title: { display: true, text: 'Auditoría mensual de eficiencia (Ratio Medios / Estudio)' } } }
  });
}

if (document.getElementById('chInc')) {
  new Chart(document.getElementById('chInc'), {
    type: 'doughnut',
    data: {
      labels: ['Completas', 'Parciales / Incidencia'],
      datasets: [{ data: [<?= (int)$inc['completas'] ?>, <?= (int)$inc['parciales'] ?>], backgroundColor: ['#16a34a', '#dc2626'] }]
    },
    options: { responsive: true, plugins: { title: { display: true, text: 'Cumplimiento de recepciones' } } }
  });
}
</script>
<div id="customChartBuilder" style="margin:24px 0;padding:18px;border:1px solid #d5e6e8;border-radius:10px;background:#fff;">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:14px;">
    <div>
      <h3 style="margin:0;color:#0e747e;font-size:16px;">Constructor de gráfica personalizada</h3>
      <small style="color:#5c767b;">Elige el tipo de gráfica y los datos. Al darle a <b>Exportar PDF</b>, <b>Excel Reporte</b> o <b>Excel Detalle por mes</b> (arriba o aquí), esta gráfica se incluirá automáticamente en el archivo.</small>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <select id="ccType" style="padding:6px 10px;border:1px solid #c5dce0;border-radius:6px;">
        <option value="pie">Pastel</option>
        <option value="doughnut">Dona</option>
        <option value="bar">Barras</option>
        <option value="line">Línea</option>
      </select>
      <select id="ccMetric" style="padding:6px 10px;border:1px solid #c5dce0;border-radius:6px;">
        <option value="medios">Medios de contraste</option>
        <option value="gadolinio">Gadolinio</option>
        <option value="conectores">Conectores</option>
        <option value="jeringas">Jeringas</option>
        <option value="estudios">Estudios</option>
        <option value="estudios_mr">Estudios MR</option>
        <option value="stock_medios">Stock actual (Medios)</option>
      </select>
      <select id="ccGroup" style="padding:6px 10px;border:1px solid #c5dce0;border-radius:6px;">
        <option value="hospital">Por Hospital</option>
        <option value="mes">Por Mes</option>
      </select>
      <button type="button" id="ccDownloadPng" style="padding:7px 12px;border:0;border-radius:6px;background:#e8f3f4;color:#0e747e;font-weight:600;cursor:pointer;">Descargar PNG</button>
      <button type="button" id="ccExportPdf" style="padding:7px 12px;border:0;border-radius:6px;background:#159eaa;color:#fff;font-weight:600;cursor:pointer;">PDF con gráfica</button>
      <button type="button" id="ccExportXlsxRes" style="padding:7px 12px;border:0;border-radius:6px;background:#0e747e;color:#fff;font-weight:600;cursor:pointer;">Excel Reporte</button>
      <button type="button" id="ccExportXlsxDet" style="padding:7px 12px;border:0;border-radius:6px;background:#1e6b52;color:#fff;font-weight:600;cursor:pointer;">Excel Detalle por mes</button>
    </div>
  </div>
  <div style="max-width:720px;margin:0 auto;position:relative;height:320px;">
    <canvas id="ccCanvas"></canvas>
  </div>
  <form id="ccPdfForm" method="POST" action="" style="display:none;">
    <input type="hidden" name="export" value="pdf">
    <input type="hidden" name="chart_img" id="ccChartImg">
    <input type="hidden" name="chart_title" id="ccChartTitle">
  </form>
</div>
<script>
(function(){
  const filas = <?php echo json_encode(array_values($datos['filas'] ?? []), JSON_UNESCAPED_UNICODE); ?>;
  const mensual = <?php echo json_encode(array_values($datos['mensual'] ?? []), JSON_UNESCAPED_UNICODE); ?>;
  const mesesLbl = ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
  const palette = ['#159eaa','#0e747e','#2b6cb0','#d97706','#059669','#7c3aed','#dc2626','#0891b2','#65a30d','#475569','#ec4899','#f59e0b'];

  let customChart = null;
  function getSeries() {
    const metric = document.getElementById('ccMetric').value;
    const group = document.getElementById('ccGroup').value;
    const metricText = document.getElementById('ccMetric').selectedOptions[0].text;
    const groupText = document.getElementById('ccGroup').selectedOptions[0].text;
    let labels = [], values = [];
    if (group === 'hospital') {
      filas.forEach(r => {
        const v = Number(r[metric] || 0);
        if (v > 0 || document.getElementById('ccType').value === 'bar') {
          labels.push(r.nombre || ('Unidad ' + r.id));
          values.push(v);
        }
      });
    } else {
      for (let m = 1; m <= 12; m++) {
        labels.push(mesesLbl[m-1]);
        const found = mensual.find(x => Number(x.mes) === m);
        values.push(found ? Number(found[metric] || 0) : 0);
      }
    }
    return { labels, values, title: metricText + ' (' + groupText + ')' };
  }

  function renderCustom() {
    const ctx = document.getElementById('ccCanvas');
    if (!ctx || typeof Chart === 'undefined') return;
    const type = document.getElementById('ccType').value;
    const s = getSeries();
    if (customChart) customChart.destroy();
    const isPie = (type === 'pie' || type === 'doughnut');
    customChart = new Chart(ctx, {
      type: type,
      data: {
        labels: s.labels,
        datasets: [{
          label: s.title,
          data: s.values,
          backgroundColor: isPie ? palette.slice(0, Math.max(s.values.length, 1)) : '#159eaa',
          borderColor: isPie ? '#ffffff' : '#0e747e',
          borderWidth: 1.5,
          tension: 0.25,
          fill: false
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          title: { display: true, text: s.title, color: '#18343a', font: { size: 14, weight: 'bold' } },
          legend: { position: isPie ? 'right' : 'top' }
        }
      }
    });
  }

  window.submitExportWithChart = function(exportType) {
    const form = document.getElementById('ccPdfForm');
    if (!form) return;
    form.querySelector('input[name="export"]').value = exportType;
    if (customChart) {
      const s = getSeries();
      document.getElementById('ccChartImg').value = customChart.toBase64Image('image/png', 1);
      document.getElementById('ccChartTitle').value = s.title;
    }
    form.submit();
  };

  ['ccType','ccMetric','ccGroup'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('change', renderCustom);
  });

  document.getElementById('ccDownloadPng')?.addEventListener('click', function(){
    if (!customChart) return;
    const a = document.createElement('a');
    a.href = customChart.toBase64Image('image/png', 1);
    a.download = 'grafica_atr.png';
    a.click();
  });

  document.getElementById('ccExportPdf')?.addEventListener('click', () => window.submitExportWithChart('pdf'));
  document.getElementById('ccExportXlsxRes')?.addEventListener('click', () => window.submitExportWithChart('xlsx_resumen'));
  document.getElementById('ccExportXlsxDet')?.addEventListener('click', () => window.submitExportWithChart('xlsx_detalle'));

  window.addEventListener('load', renderCustom);
})();
</script>
<?php require_once __DIR__ . "/../layout/footer.php"; ?>
