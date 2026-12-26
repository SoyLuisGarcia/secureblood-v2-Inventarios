<?php
ob_start();
require_once __DIR__ . "/../../middleware/auth.php";
require_once __DIR__ . "/../../config/database.php";
$autoload = dirname(__DIR__, 2) . "/vendor/autoload.php";
$plantilla = dirname(__DIR__) . "/plantilla/FORMATO ATR.pdf";

requerirRol(['admin', 'administrador', 'almacen', 'responsable_unidad', 'personal_unidad', 'consulta', 'medico', 'laboratorio']);
chdir(__DIR__ . '/..');

$db = $conexion;
$nombreAdmin = $_SESSION['user']['nombre'] ?? 'Administrador';
$rolUsuario = obtenerRolUsuario();

/* ---------- Parámetros ---------- */
$tiposValidos = [
    'citas'      => ['calendar',  'Citas',      'Agenda de donaciones'],
    'usuarios'   => ['users',     'Usuarios',   'Cuentas del sistema'],
    'donantes'   => ['heart',     'Donantes',   'Personas registradas'],
    'inventario' => ['droplet',   'Inventario', 'Existencias de sangre'],
];

if (in_array($rolUsuario, ['admin', 'administrador', 'medico'])) {
    $tiposValidos['suive'] = ['activity', 'Epidemiología (SUIVE)', 'Reporte sanitario NOM-035'];
}

$tipo = $_GET['tipo'] ?? '';
if (!isset($tiposValidos[$tipo])) $tipo = '';

if ($tipo === 'suive' && !in_array($rolUsuario, ['admin', 'administrador', 'medico'])) {
    die("Error de seguridad: No cuentas con los privilegios clínicos (HIPAA) para consultar datos epidemiológicos.");
}

$periodos = [
    'hoy' => 'Hoy', 'semana' => 'Esta semana', 'mes' => 'Este mes',
    'anio' => 'Este año', 'proximas' => 'Próximas', 'rango' => 'Rango de fechas', 'todas' => 'Todas',
];
$periodo = $_GET['periodo'] ?? 'todas';
if (!isset($periodos[$periodo])) $periodo = 'hoy';

$estado = $_GET['estado'] ?? '';
if (!in_array($estado, ['pendiente', 'confirmada', 'cancelada'], true)) $estado = '';

$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
$nipIngresado = $_GET['nip'] ?? '';
$fechaOk = function ($f) { return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) === 1; };

/* ---------- Generador de datos (Pantalla, PDF y Excel) ---------- */
function generarReporte($db, $tipo, $periodo, $estado, $desde, $hasta, $fechaOk)
{
    $meses = [1=>'enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
    $cols = []; $rows = []; $resumen = [];
    $titulo = 'Reporte de ' . $tipo;
    $sub = 'Listado completo actual';

    $armarFiltroFecha = function($columna) use ($periodo, $meses, $desde, $hasta, $fechaOk, &$sub) {
        $w = []; $p = [];
        switch ($periodo) {
            case 'hoy':
                $w[] = "DATE($columna) = CURDATE()"; $sub = 'Hoy, ' . date('d/m/Y'); break;
            case 'semana':
                $w[] = "YEARWEEK($columna,1) = YEARWEEK(CURDATE(),1)";
                $sub = 'Semana del ' . date('d/m/Y', strtotime('monday this week')) . ' al ' . date('d/m/Y', strtotime('sunday this week')); break;
            case 'mes':
                $w[] = "YEAR($columna)=YEAR(CURDATE()) AND MONTH($columna)=MONTH(CURDATE())";
                $sub = 'Mes de ' . $meses[(int)date('n')] . ' de ' . date('Y'); break;
            case 'anio':
                $w[] = "YEAR($columna)=YEAR(CURDATE())"; $sub = 'Año ' . date('Y'); break;
            case 'proximas':
                $w[] = "DATE($columna) >= CURDATE()"; $sub = 'A partir de hoy'; break;
            case 'rango':
                if ($fechaOk($desde) && $fechaOk($hasta)) {
                    $w[] = "DATE($columna) BETWEEN ? AND ?"; $p[] = $desde; $p[] = $hasta;
                    $sub = 'Del ' . date('d/m/Y', strtotime($desde)) . ' al ' . date('d/m/Y', strtotime($hasta));
                } else { $sub = 'Todas las fechas (rango inválido)'; }
                break;
            default: $sub = 'Todas las fechas históricas';
        }
        return [$w, $p];
    };

    if ($tipo === 'citas') {
        list($where, $params) = $armarFiltroFecha("c.fecha");
        if ($estado) { $where[] = "c.estado = ?"; $params[] = $estado; $sub .= ' · Estado: ' . $estado; }

        $sql = "SELECT c.id, c.user_id, c.fecha, c.hora, c.sede, c.tipo_donante, c.estado, u.nombre
                FROM citas c LEFT JOIN users u ON u.id = c.user_id"
             . ($where ? " WHERE " . implode(' AND ', $where) : "")
             . " ORDER BY c.fecha DESC, c.hora DESC";
        $st = $db->prepare($sql); $st->execute($params);
        $data = $st->fetchAll(PDO::FETCH_ASSOC);

        $titulo = 'Reporte de Citas';
        $cols = ['ID', 'Donante', 'Fecha', 'Hora', 'Sede', 'Modalidad', 'Estado'];
        $p = $c = $x = 0;
        foreach ($data as $r) {
            $rows[] = [
                $r['id'], $r['nombre'] ?: ('Usuario #' . $r['user_id']),
                $r['fecha'] ? date('d/m/Y', strtotime($r['fecha'])) : '',
                $r['hora'] ? substr($r['hora'], 0, 5) : '',
                $r['sede'] ?? '', $r['tipo_donante'] ?? 'Altruista', $r['estado'] ?? '',
            ];
            if (($r['estado'] ?? '') === 'pendiente') $p++;
            if (($r['estado'] ?? '') === 'confirmada') $c++;
            if (($r['estado'] ?? '') === 'cancelada') $x++;
        }
        $resumen = ['Total de citas' => count($data), 'Pendientes' => $p, 'Confirmadas' => $c, 'Canceladas' => $x];
    }

    if ($tipo === 'usuarios') {
        $data = $db->query("SELECT * FROM users ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
        $titulo = 'Reporte de Usuarios del Sistema';
        $cols = ['ID', 'Nombre', 'Correo', 'Rol / Permiso', 'Estado'];
        $adm = 0;
        foreach ($data as $r) {
            $rows[] = [$r['id'], $r['nombre'] ?? '', $r['correo'] ?? '', $r['rol'] ?? ($r['permiso'] ?? ''), $r['estado'] ?? 'Activo'];
            if (($r['rol'] ?? ($r['permiso'] ?? '')) === 'admin') $adm++;
        }
        $resumen = ['Total de usuarios' => count($data), 'Administradores' => $adm, 'Otros usuarios' => count($data) - $adm];
    }

    if ($tipo === 'donantes') {
        $data = $db->query("SELECT * FROM users WHERE tipo_sanguineo IS NOT NULL AND tipo_sanguineo != '' ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
        $titulo = 'Directorio de Donantes Aprobados';
        $cols = ['Nombre', 'Correo', 'Registrado en'];
        foreach ($data as $r) {
            $rows[] = [$r['nombre'] ?? '', $r['correo'] ?? '', date('d/m/Y', strtotime($r['created_at']))];
        }
        $resumen = ['Total de donantes registrados' => count($data)];
    }

    if ($tipo === 'inventario') {
        $data = $db->query("SELECT * FROM inventario ORDER BY tipo_sangre_id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $titulo = 'Inventario de Hemocomponentes';
        $cols = ['ID Grupo', 'Cantidad Disponible', 'Última Actualización'];
        $total = 0;
        foreach ($data as $r) {
            $rows[] = [$r['tipo_sangre_id'] ?? '', $r['cantidad_disponible'] ?? '0', $r['fecha_actualizacion'] ?? ''];
            $total += (int)($r['cantidad_disponible'] ?? 0);
        }
        $resumen = ['Unidades totales en stock' => $total];
    }

    if ($tipo === 'suive') {
        list($whereSerologia, $paramsSerologia) = $armarFiltroFecha("a.fecha_analisis");
        
        $whereSerologia[] = "(a.vih='positivo' OR a.vhb='positivo' OR a.vhc='positivo' OR a.sifilis='positivo' OR a.chagas='positivo' OR a.brucelosis='positivo')";

        $sql = "SELECT a.fecha_analisis AS creado_en, u.nombre, d.edad, d.municipio,
                       CONCAT_WS(', ',
                           IF(a.vih='positivo','VIH',NULL),
                           IF(a.vhb='positivo','VHB (Hepatitis B)',NULL),
                           IF(a.vhc='positivo','VHC (Hepatitis C)',NULL),
                           IF(a.sifilis='positivo','Sífilis',NULL),
                           IF(a.chagas='positivo','Chagas',NULL),
                           IF(a.brucelosis='positivo','Brucelosis',NULL)
                       ) AS enfermedad
                FROM analisis_serologicos a
                JOIN unidades_sangre us ON us.id = a.unidad_id
                JOIN users u ON u.id = us.user_id
                LEFT JOIN donantes d ON d.user_id = u.id"
             . ($whereSerologia ? " WHERE " . implode(' AND ', $whereSerologia) : "")
             . " ORDER BY a.fecha_analisis DESC";
                
        $st = $db->prepare($sql); 
        $st->execute($paramsSerologia);
        $data = $st->fetchAll(PDO::FETCH_ASSOC);

        if (empty($data)) {
            list($whereEval, $paramsEval) = $armarFiltroFecha("ec.creado_en");
            $whereEval[] = "ec.dictamen = 'rechazado_definitivo'";
            $sql2 = "SELECT ec.creado_en, u.nombre, d.edad, d.municipio, ec.motivo_categoria as enfermedad
                     FROM evaluaciones_citas ec
                     JOIN users u ON ec.user_id = u.id
                     LEFT JOIN donantes d ON u.id = d.user_id
                     WHERE " . implode(' AND ', $whereEval) . "
                     ORDER BY ec.creado_en DESC";
            $st2 = $db->prepare($sql2); $st2->execute($paramsEval);
            $data = $st2->fetchAll(PDO::FETCH_ASSOC);
        }

        $titulo = 'Reporte Epidemiológico SUIVE (NOM-035)';
        $cols = ['Fecha Detección', 'Paciente', 'Edad', 'Municipio / Origen', 'Enfermedad Detectada'];
        
        $conteoEnfermedades = [];
        foreach ($data as $r) {
            $enf = $r['enfermedad'] ?: 'Rechazo Serológico';
            $conteoEnfermedades[$enf] = ($conteoEnfermedades[$enf] ?? 0) + 1;
            
            $rows[] = [
                date('d/m/Y H:i', strtotime($r['creado_en'])),
                $r['nombre'] ?? 'Donante Anónimo',
                !empty($r['edad']) ? $r['edad'] . ' años' : 'Sin registro',
                $r['municipio'] ?? 'S/N',
                mb_strtoupper($enf)
            ];
        }
        
        $resumen = ['Total Casos Detectados' => count($data)];
        foreach ($conteoEnfermedades as $enf => $qty) {
            $resumen['Casos: ' . mb_strtoupper($enf)] = $qty;
        }
    }

    return ['titulo' => $titulo, 'sub' => $sub, 'cols' => $cols, 'rows' => $rows, 'resumen' => $resumen];
}

$reporte = $tipo ? generarReporte($db, $tipo, $periodo, $estado, $desde, $hasta, $fechaOk) : null;

/* ---------- Exportar: Excel (CSV) y PDF ---------- */
$formato = $_GET['formato'] ?? '';

// Bloqueo normativo: SUIVE no permite exportación directa en CSV desprotegido
if ($tipo === 'suive' && $formato === 'csv') {
    die("Error normativo (NOM-035): Los datos epidemiológicos sensibles no pueden exportarse en formato plano CSV. Genera el documento oficial en PDF firmado con NIP.");
}

if ($reporte && $formato === 'csv') {
    ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="reporte_' . $tipo . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [$reporte['titulo'] . ' - ' . $reporte['sub']]);
    fputcsv($out, $reporte['cols']);
    foreach ($reporte['rows'] as $r) fputcsv($out, $r);
    fclose($out);
    exit;
}

if ($reporte && $formato === 'pdf') {

    // Validación en base de datos del NIP de firma electrónica
    if ($tipo === 'suive') {
        $stNip = $db->prepare("SELECT nip_firma FROM users WHERE id = ?");
        $stNip->execute([$_SESSION['user']['id']]);
        $nipReal = $stNip->fetchColumn();

        if (empty($nipReal)) {
            // Si no tiene NIP configurado, se aborta y exige ir al perfil
            ob_end_clean();
            echo "<script>alert('No has configurado tu NIP de firma. Por favor ingresa a tu perfil para definirlo.'); window.close();</script>";
            exit;
        }

        if ($nipIngresado !== $nipReal) {
            ob_end_clean();
            echo "<script>alert('Error de seguridad: El NIP de firma ingresado es incorrecto.'); window.close();</script>";
            exit;
        }
    }

    $fpdf = __DIR__ . '/../../fpdf/fpdf.php';
    if (!file_exists($fpdf)) { ob_end_clean(); exit('No se encontró FPDF en BACK/fpdf/fpdf.php'); }
    require_once $fpdf;

    function pdfTxt($s) {
        $r = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', (string)$s);
        return $r === false ? (string)$s : $r;
    }

    $pdf = new FPDF('L', 'mm', 'A4');
    $pdf->SetMargins(10, 10, 10);
    $pdf->AddPage();

    if ($tipo === 'suive') { $pdf->SetFillColor(185, 28, 28); } 
    else { $pdf->SetFillColor(23, 179, 207); }
    
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 16);
    $pdf->Cell(0, 12, pdfTxt('  BANCO DE SANGRE' . ($tipo === 'suive' ? ' - VIGILANCIA EPIDEMIOLÓGICA (SUIVE / NOM-035)' : '')), 0, 1, 'L', true);

    $pdf->SetTextColor(45, 55, 72); $pdf->Ln(4);
    $pdf->SetFont('Arial', 'B', 14); $pdf->Cell(0, 8, pdfTxt($reporte['titulo']), 0, 1);
    $pdf->SetFont('Arial', '', 10);
    $pdf->Cell(0, 6, pdfTxt($reporte['sub']), 0, 1);
    $pdf->Cell(0, 6, pdfTxt('Generado el ' . date('d/m/Y H:i') . ' por ' . $nombreAdmin), 0, 1);

    if ($tipo === 'suive' && $nipIngresado !== '') {
        $pdf->SetTextColor(185, 28, 28);
        $pdf->SetFont('Arial', 'B', 9);
        $pdf->Cell(0, 6, pdfTxt('Firma Digital Autorizada con NIP: **** | Hash Autenticidad: ' . strtoupper(substr(md5($nipIngresado . time()), 0, 12))), 0, 1);
        $pdf->SetTextColor(45, 55, 72);
    }

    $linea = [];
    foreach ($reporte['resumen'] as $k => $v) $linea[] = $k . ': ' . $v;
    $pdf->SetFont('Arial', 'B', 10);
    $pdf->Cell(0, 8, pdfTxt(implode('     ', $linea)), 0, 1);
    $pdf->Ln(2);

    $n = max(1, count($reporte['cols']));
    $w = 277 / $n;

    if ($tipo === 'suive') { $pdf->SetFillColor(254, 242, 242); $pdf->SetTextColor(153, 27, 27); } 
    else { $pdf->SetFillColor(23, 179, 207); $pdf->SetTextColor(255, 255, 255); }
    
    $pdf->SetFont('Arial', 'B', 9);
    foreach ($reporte['cols'] as $c) $pdf->Cell($w, 8, pdfTxt($c), 1, 0, 'L', true);
    $pdf->Ln();

    $pdf->SetTextColor(45, 55, 72); $pdf->SetFont('Arial', '', 9);
    $fill = false;
    foreach ($reporte['rows'] as $r) {
        if ($tipo === 'suive') { $pdf->SetFillColor(254, 242, 242); } 
        else { $pdf->SetFillColor(244, 248, 250); }
        
        foreach ($r as $v) {
            $pdf->Cell($w, 7, pdfTxt(mb_strimwidth((string)$v, 0, (int)($w / 1.9), '..')), 1, 0, 'L', $fill);
        }
        $pdf->Ln();
        $fill = !$fill;
    }
    if (!$reporte['rows']) { $pdf->Cell(0, 10, pdfTxt('Sin registros para este reporte.'), 1, 1, 'C'); }

    ob_end_clean();
    $pdf->Output('I', 'reporte_' . $tipo . '_' . date('Ymd') . '.pdf');
    exit;
}

/* ---------- Pantalla ---------- */
$qs = $_GET; unset($qs['formato']);
$urlPdf = '?' . http_build_query($qs + ['formato' => 'pdf']);
$urlCsv = '?' . http_build_query($qs + ['formato' => 'csv']);

$pageTitle = "Reportes Sanitarios";
$pageSub   = "Módulo de generación de informes operativos y estadísticos";
$active    = "reportes";
require_once __DIR__ . "/../layout/header.php";
?>

<style>
.panel { background: #fff; border-radius: 16px; padding: 28px; box-shadow: 0 4px 20px rgba(0,0,0,.04); margin-bottom: 24px; }
.panel-head { display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 16px; margin-bottom: 24px; padding-bottom: 16px; border-bottom: 1px solid #eef1f5; }
.panel-head h2 { font-size: 22px; font-weight: 600; color: #1e293b; margin-bottom: 4px; }
.panel-head .sub-text { font-size: 14px; color: #64748b; }

.step { display: flex; align-items: center; gap: 12px; font-size: 16px; font-weight: 600; margin-bottom: 18px; color: #334155; }
.step span { width: 28px; height: 28px; border-radius: 50%; background: var(--primary); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 14px; font-weight: 700; }

.opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px; margin-bottom: 32px; }
.opt { position: relative; cursor: pointer; }
.opt input, .chip input { position: absolute; opacity: 0; pointer-events: none; }
.opt .box { border: 2px solid #e2e8f0; border-radius: 14px; padding: 22px 16px; text-align: center; transition: all 0.25s ease; background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,0.02); }
.opt .box .ic { display: flex; justify-content: center; margin-bottom: 10px; color: var(--primary); transition: transform 0.2s; }
.opt input[value="suive"] + .box .ic { color: var(--danger); }
.opt .box b { display: block; font-size: 15px; color: #1e293b; margin-bottom: 4px; }
.opt .box small { color: #64748b; font-size: 12.5px; }

.opt:hover .box { border-color: #cbd5e1; transform: translateY(-3px); box-shadow: 0 8px 16px rgba(0,0,0,0.06); }
.opt:hover .box .ic { transform: scale(1.1); }
.opt input:checked + .box { border-color: var(--primary); background: #f0fdfa; box-shadow: 0 8px 20px rgba(23,179,207,.15); }
.opt input[value="suive"]:checked + .box { border-color: var(--danger); background: #fef2f2; box-shadow: 0 8px 20px rgba(229,57,80,.15); }

.filter-container { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; margin-bottom: 24px; }

.chips { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
.chip { position: relative; cursor: pointer; }
.chip span { display: inline-block; padding: 8px 18px; border-radius: 30px; border: 1px solid #cbd5e1; font-size: 13.5px; font-weight: 500; transition: .2s; background: #fff; color: #475569; }
.chip:hover span { border-color: var(--primary); color: var(--primary); }
.chip input:checked + span { background: var(--primary); border-color: var(--primary); color: #fff; box-shadow: 0 2px 6px rgba(23,179,207,.3); }

.extra { display: flex; flex-wrap: wrap; gap: 16px; }
.extra label { font-size: 13px; color: #475569; display: block; margin-bottom: 6px; font-weight: 500; }
.extra select, .extra input { padding: 9px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; outline: none; background: #fff; color: #1e293b; min-width: 160px; transition: border 0.2s; }
.extra select:focus, .extra input:focus { border-color: var(--primary); }

.hint { color: #64748b; font-size: 14px; margin-bottom: 24px; padding: 14px 18px; background: #f8fafc; border-radius: 10px; border-left: 4px solid #cbd5e1; }
.hint-danger { border-left-color: var(--danger); background: #fef2f2; color: #991b1b; }

.resumen { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 28px; }
.res { background: #fff; border-radius: 12px; padding: 20px; border: 1px solid #e2e8f0; border-left: 4px solid var(--primary); box-shadow: 0 4px 10px rgba(0,0,0,0.03); display: flex; flex-direction: column; justify-content: center; }
.res-suive { border-left-color: var(--danger); }
.res b { display: block; font-size: 28px; font-weight: 700; color: #0f172a; margin-bottom: 4px; line-height: 1; }
.res span { font-size: 13px; font-weight: 500; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; }

.btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 9px 18px; border-radius: 8px; font-size: 14px; font-weight: 600; border: none; cursor: pointer; text-decoration: none; transition: all 0.2s ease; background: var(--primary); color: #fff; box-shadow: 0 2px 6px rgba(23,179,207,.2); }
.btn:hover { background: #149cb5; transform: translateY(-1px); box-shadow: 0 4px 10px rgba(23,179,207,.3); }

.btn-outline { background: transparent; color: var(--primary); border: 1.5px solid var(--primary); box-shadow: none; }
.btn-outline:hover { background: #f0fdfa; color: #149cb5; border-color: #149cb5; transform: translateY(-1px); }

.btn-ghost { background: transparent; color: #475569; border: 1px solid #cbd5e1; box-shadow: none; }
.btn-ghost:hover { background: #f8fafc; color: #1e293b; border-color: #94a3b8; transform: translateY(-1px); }

.badge { display: inline-block; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; text-align: center; letter-spacing: 0.3px; }
.b-ok { background: #dcfce7; color: #15803d; }
.b-warn { background: #fef3c7; color: #b45309; }
.b-bad { background: #fde8e8; color: var(--danger); }
.b-info { background: #e0f2fe; color: #0284c7; }

.table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
.tbl { width: 100%; border-collapse: collapse; text-align: left; font-size: 14px; }
.tbl th { background: #f8fafc; color: #475569; font-weight: 600; padding: 14px 16px; border-bottom: 2px solid #e2e8f0; white-space: nowrap; text-transform: uppercase; font-size: 12px; letter-spacing: 0.5px; }
.tbl td { padding: 14px 16px; border-bottom: 1px solid #eef1f5; color: #334155; }
.tbl tbody tr:nth-child(even) { background-color: #fafbfc; }
.tbl tbody tr:hover { background: #f1f5f9; }

.actions { display: flex; gap: 12px; flex-wrap: wrap; }
.empty { padding: 30px 20px; text-align: center; color: #64748b; background: #f8fafc; border-radius: 12px; border: 1px dashed #cbd5e1; font-weight: 500; }

/* MODAL DE FIRMA CON NIP */
.modal-nip { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.7); backdrop-filter: blur(4px); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
.card-nip { background: #fff; border-radius: 20px; max-width: 440px; width: 100%; padding: 28px; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.2); }
.nip-input { width: 180px; padding: 12px; text-align: center; font-size: 24px; letter-spacing: 12px; font-weight: 800; border: 2px solid #cbd5e1; border-radius: 12px; outline: none; margin: 16px auto 8px; display: block; }
.nip-input:focus { border-color: var(--danger); box-shadow: 0 0 0 4px rgba(225,29,72,0.15); }

/* REGLAS DE IMPRESIÓN LIMPIA */
@media print {
    body { background: #fff !important; color: #000 !important; }
    header, footer, sidebar, nav, .no-print, .actions, #frm, .filter-container, .opts, .btn { display: none !important; }
    .panel { box-shadow: none !important; padding: 0 !important; margin: 0 !important; border: none !important; }
    .table-wrap { border: none !important; }
    .tbl th { background: #f1f5f9 !important; color: #000 !important; }
    .resumen { grid-template-columns: repeat(3, 1fr) !important; }
}
</style>

<!-- SELECTOR DE REPORTES -->
<form method="get" class="panel no-print" id="frm" target="_self">
    <h2 class="step"><span>1</span> ¿Qué reporte necesitas?</h2>
    <div class="opts">
        <?php foreach ($tiposValidos as $k => $t): ?>
        <label class="opt">
            <input type="radio" name="tipo" value="<?= $k ?>" <?= $tipo === $k ? 'checked' : '' ?> required>
            <div class="box"><div class="ic"><?= icono($t[0], 28) ?></div><b><?= $t[1] ?></b><small><?= $t[2] ?></small></div>
        </label>
        <?php endforeach; ?>
    </div>

    <div id="periodBlock" class="filter-container">
        <h2 class="step" style="margin-top:0;"><span>2</span> Periodo y filtros</h2>
        <div class="chips">
            <?php foreach ($periodos as $k => $lbl): ?>
            <label class="chip">
                <input type="radio" name="periodo" value="<?= $k ?>" <?= $periodo === $k ? 'checked' : '' ?>>
                <span><?= $lbl ?></span>
            </label>
            <?php endforeach; ?>
        </div>

        <div class="extra">
            <div id="rango" style="display:none">
                <div style="display:flex;gap:16px;flex-wrap:wrap">
                    <div><label>Desde</label><input type="date" name="desde" value="<?= e($desde) ?>"></div>
                    <div><label>Hasta</label><input type="date" name="hasta" value="<?= e($hasta) ?>"></div>
                </div>
            </div>
            <div id="estadoFiltro">
                <label>Estado de la cita</label>
                <select name="estado">
                    <option value="">Todos los estados</option>
                    <?php foreach (['pendiente', 'confirmada', 'cancelada'] as $s): ?>
                        <option value="<?= $s ?>" <?= $estado === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <p class="hint" id="noPeriodo" style="display:none">Este reporte muestra el listado completo y actualizado; no requiere filtrar por fechas.</p>
    <p class="hint hint-danger" id="hintSuive" style="display:none;">
        <b>Atención (NOM-035):</b> Este reporte extraerá todos los donantes que fueron <b>rechazados definitivamente</b> por enfermedades infecciosas registradas en su evaluación.
    </p>

    <button type="submit" class="btn"><?= icono('search', 16) ?> Generar reporte</button>
</form>

<!-- RESULTADO DEL REPORTE -->
<?php if ($reporte): ?>
<section class="panel">
    <div class="print-only" style="margin-bottom:12px;color:#64748b;font-size:12px;">
        <b>BANCO DE SANGRE</b> · Generado el <?= date('d/m/Y H:i') ?> por <?= e($nombreAdmin) ?>
    </div>

    <div class="panel-head">
        <div>
            <h2 style="<?= $tipo === 'suive' ? 'color:var(--danger);' : '' ?>"><?= e($reporte['titulo']) ?></h2>
            <div class="sub-text"><?= e($reporte['sub']) ?></div>
        </div>
        <div class="actions no-print">
            <!-- Para SUIVE se bloquea el botón de Imprimir directo y se oculta Exportar Excel por norma -->
            <button type="button" class="btn btn-outline" onclick="imprimirConSeguridad(event)"><?= icono('printer', 16) ?> Imprimir</button>
            <a class="btn" href="<?= e($urlPdf) ?>" id="btnPdfLink" onclick="return validarDescargaSuive(event, '<?= e($urlPdf) ?>')"><?= icono('file-text', 16) ?> Descargar PDF</a>
            
            <?php if ($tipo !== 'suive'): ?>
                <a class="btn btn-ghost" href="<?= e($urlCsv) ?>"><?= icono('download', 16) ?> Exportar Excel</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="resumen">
        <?php foreach ($reporte['resumen'] as $k => $v): ?>
            <div class="res <?= $tipo === 'suive' ? 'res-suive' : '' ?>">
                <b style="<?= $tipo === 'suive' ? 'color:var(--danger);' : '' ?>"><?= e($v) ?></b>
                <span><?= e($k) ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!$reporte['rows']): ?>
        <div class="empty">No hay registros que coincidan con estos filtros.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><?php foreach ($reporte['cols'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($reporte['rows'] as $r): ?>
                <tr>
                <?php foreach ($r as $i => $v):
                    $col = $reporte['cols'][$i];
                    if ($col === 'Estado') {
                        $cls = ['pendiente' => 'b-warn', 'confirmada' => 'b-ok', 'cancelada' => 'b-bad'][$v] ?? 'b-info';
                        echo '<td><span class="badge ' . $cls . '">' . e($v) . '</span></td>';
                    } elseif ($col === 'Enfermedad Detectada') {
                        echo '<td><span class="badge b-bad">' . e($v) . '</span></td>';
                    } else {
                        echo '<td>' . e($v) . '</td>';
                    }
                endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?php else: ?>
<section class="panel no-print">
    <div class="empty">Elige un tipo de reporte arriba, selecciona tus filtros y pulsa <b>Generar reporte</b>.</div>
</section>
<?php endif; ?>

<!-- MODAL FIRMA NIP -->
<div class="modal-nip" id="modalNip">
    <div class="card-nip">
        <div style="color:var(--danger); margin-bottom:12px; display:flex; justify-content:center;"><?= icono('shield', 36) ?></div>
        <h3 style="font-size:18px; color:#0f172a; margin-bottom:6px;">Firma Digital de Responsable</h3>
        <p style="font-size:13px; color:#64748b;">Ingresa tu NIP de 4 dígitos para autorizar y sellar el reporte sanitario SUIVE / NOM-035.</p>
        
        <input type="password" id="nipCode" class="nip-input" maxlength="4" inputmode="numeric" 
               oninput="this.value = this.value.replace(/[^0-9]/g, '').slice(0, 4);" placeholder="••••" autofocus>
        
        <!-- RUTA CORREGIDA CON $BASE PARA EVITAR EL ERROR 404 DE SUBDIR -->
        <p style="font-size:12px; margin-top:8px; margin-bottom:16px; color:#64748b; display:flex; align-items:center; justify-content:center; gap:6px;">
            <?= icono('lock', 14) ?>
            <span>¿Primera vez o deseas cambiar tu NIP? <a href="<?= e($BASE) ?>editar_perfil.php#seccion-nip" style="color:var(--primary); font-weight:700; text-decoration:underline;">Configúralo aquí</a></span>
        </p>

        <div style="display:flex; gap:10px; margin-top:16px;">
            <button type="button" class="btn btn-ghost" style="flex:1" onclick="cerrarNipModal()">Cancelar</button>
            <button type="button" class="btn" style="flex:1; background:var(--danger)" onclick="confirmarFirmaNip()">Firmar y Descargar</button>
        </div>
    </div>
</div>

<script>
var targetUrlPdf = "";
var esAccionImprimir = false;

function validarDescargaSuive(e, url) {
    var isSuive = "<?= $tipo ?>" === "suive";
    if (isSuive) {
        e.preventDefault();
        esAccionImprimir = false;
        targetUrlPdf = url;
        document.getElementById("modalNip").style.display = "flex";
        document.getElementById("nipCode").value = "";
        document.getElementById("nipCode").focus();
        return false;
    }
    return true;
}

function imprimirConSeguridad(e) {
    var isSuive = "<?= $tipo ?>" === "suive";
    if (isSuive) {
        if (e) e.preventDefault();
        esAccionImprimir = true;
        document.getElementById("modalNip").style.display = "flex";
        document.getElementById("nipCode").value = "";
        document.getElementById("nipCode").focus();
    } else {
        window.print();
    }
}

function cerrarNipModal() {
    document.getElementById("modalNip").style.display = "none";
}

function confirmarFirmaNip() {
    var nip = document.getElementById("nipCode").value.trim();
    if (nip.length !== 4 || isNaN(nip)) {
        alert("Por favor ingresa un NIP válido de 4 dígitos numéricos.");
        return;
    }
    
    if (esAccionImprimir) {
        cerrarNipModal();
        window.print();
    } else {
        var finalUrl = targetUrlPdf + "&nip=" + encodeURIComponent(nip);
        cerrarNipModal();
        window.open(finalUrl, "_blank");
    }
}

(function(){
    function sync(){
        var t = document.querySelector('input[name=tipo]:checked');
        var esCitas = t && t.value === 'citas';
        var esSuive = t && t.value === 'suive';
        
        document.getElementById('periodBlock').style.display = (esCitas || esSuive) ? 'block' : 'none';
        document.getElementById('estadoFiltro').style.display = esCitas ? 'block' : 'none';
        
        document.getElementById('noPeriodo').style.display = (t && !esCitas && !esSuive) ? 'block' : 'none';
        document.getElementById('hintSuive').style.display = esSuive ? 'block' : 'none';
        
        var p = document.querySelector('input[name=periodo]:checked');
        var rango = (esCitas || esSuive) && p && p.value === 'rango';
        
        document.getElementById('rango').style.display = rango ? 'block' : 'none';
        document.querySelectorAll('#rango input').forEach(function(i){ i.required = rango; });
    }
    document.querySelectorAll('input[name=tipo], input[name=periodo]').forEach(function(i){
        i.addEventListener('change', sync);
    });
    sync();
})();
</script>

<?php require_once __DIR__ . "/../layout/footer.php"; ?>