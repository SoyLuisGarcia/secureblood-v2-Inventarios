<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../fpdf/fpdf.php';

if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$rolSesion = strtolower((string)($_SESSION['user']['rol'] ?? ''));
if (!in_array($rolSesion, ['admin', 'superadmin'], true)) {
    http_response_code(403);
    exit('Acceso denegado');
}

$filtro = trim($_GET['filtro'] ?? 'todos');
$q      = trim($_GET['q'] ?? '');
$desde  = trim($_GET['desde'] ?? '');
$hasta  = trim($_GET['hasta'] ?? '');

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
    $conds[] = "(correo LIKE ? OR accion LIKE ? OR detalles LIKE ? OR ip_direccion LIKE ?)";
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like);
}
if ($desde !== '') {
    $conds[] = "DATE(fecha_hora) >= ?";
    $params[] = $desde;
}
if ($hasta !== '') {
    $conds[] = "DATE(fecha_hora) <= ?";
    $params[] = $hasta;
}

$whereSql = $conds ? ("WHERE " . implode(" AND ", $conds)) : "";
$stmt = $conexion->prepare("SELECT * FROM bitacora_accesos $whereSql ORDER BY fecha_hora DESC LIMIT 500");
$stmt->execute($params);
$registros = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Contadores para las tarjetas KPI estilo reporte ATR
$kpiTotal = count($registros);
$kpiExito = 0;
$kpiLogout = 0;
$kpiCritico = 0;
foreach ($registros as $r) {
    $acc = (string)($r['accion'] ?? '');
    if ($acc === 'LOGIN_EXITO') $kpiExito++;
    elseif (in_array($acc, ['LOGOUT', 'CERRAR_SESION', 'CIERRE_INACTIVIDAD_HIPAA'], true)) $kpiLogout++;
    elseif (in_array($acc, ['LOGIN_FALLIDO', 'BLOQUEO', 'RECUPERACION_PASS', 'IP_SOSPECHOSA'], true)) $kpiCritico++;
}

function pdf_txt($s) {
    $s = str_replace(['ContraseÃ±a', 'sesiÃ³n', 'dÃas'], ['Contraseña', 'sesión', 'días'], (string)$s);
    return iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s);
}

class BitacoraATRPDF extends FPDF {
    public $filtroLabel = 'TODOS';
    public $generadoEl  = '';
    public $generadoPor = '';
    public $logoPath    = '';

    function Header() {
        // Logo ATR (imagen si existe, o texto institucional con los colores ATR)
        if ($this->logoPath && file_exists($this->logoPath)) {
            $this->Image($this->logoPath, 10, 8, 42);
        } else {
            $this->SetXY(10, 9);
            $this->SetFont('Arial', 'B', 22);
            $this->SetTextColor(14, 116, 126);
            $this->Cell(35, 8, 'ATR', 0, 1, 'L');
            $this->SetX(10);
            $this->SetFont('Arial', 'B', 7);
            $this->SetTextColor(100, 116, 139);
            $this->Cell(42, 4, 'DIAGNOSTIC CENTER', 0, 1, 'L');
        }

        // Título centrado
        $this->SetXY(10, 22);
        $this->SetFont('Arial', 'B', 11.5);
        $this->SetTextColor(15, 23, 42);
        $this->Cell(277, 7, pdf_txt('REPORTE DE BITÁCORA DE AUDITORÍA Y ACCESOS'), 0, 1, 'C');
        $this->Ln(2);

        // Franja de metadatos estilo ATR (FILTRO | valor | GENERADO | valor)
        $this->SetFillColor(14, 116, 126);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(34, 7, 'FILTRO:', 0, 0, 'C', true);
        $this->SetFillColor(248, 250, 252);
        $this->SetTextColor(30, 41, 59);
        $this->SetFont('Arial', '', 8);
        $this->Cell(104, 7, pdf_txt('  ' . strtoupper($this->filtroLabel)), 0, 0, 'L', true);

        $this->SetFillColor(14, 116, 126);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(34, 7, 'GENERADO:', 0, 0, 'C', true);
        $this->SetFillColor(248, 250, 252);
        $this->SetTextColor(30, 41, 59);
        $this->SetFont('Arial', '', 8);
        $this->Cell(105, 7, pdf_txt('  ' . $this->generadoEl . '  |  ' . $this->generadoPor), 0, 1, 'L', true);
        $this->Ln(3);

        // Si es página 2+, repetir solo el encabezado de tabla
        if ($this->PageNo() > 1) {
            $this->renderTableHeader();
        }
    }

    function renderTableHeader() {
        $this->SetFillColor(14, 116, 126);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8);
        $this->Cell(277, 7, pdf_txt('  REGISTROS DE AUDITORÍA DEL SISTEMA'), 0, 1, 'L', true);

        $this->SetFillColor(13, 148, 136);
        $this->SetDrawColor(203, 213, 225);
        $this->Cell(12, 7, 'ID', 1, 0, 'C', true);
        $this->Cell(22, 7, 'Fecha', 1, 0, 'C', true);
        $this->Cell(18, 7, 'Hora', 1, 0, 'C', true);
        $this->Cell(50, 7, 'Correo', 1, 0, 'L', true);
        $this->Cell(20, 7, 'Rol', 1, 0, 'C', true);
        $this->Cell(28, 7, pdf_txt('Dirección IP'), 1, 0, 'C', true);
        $this->Cell(37, 7, pdf_txt('Acción'), 1, 0, 'C', true);
        $this->Cell(90, 7, 'Detalles', 1, 1, 'L', true);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 7.5);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(0, 8, pdf_txt('Documento generado automáticamente por SecureBlood / ATR. Registro de auditoría inmutable (solo lectura). | Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'C');
    }
}

$pdf = new BitacoraATRPDF('L', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->filtroLabel = $filtro ?: 'TODOS';
$pdf->generadoEl  = date('Y-m-d H:i:s');
$pdf->generadoPor = $_SESSION['user']['correo'] ?? 'Administrador';

// Detectar logo si existe en BACK/public/img o similar
foreach ([
    __DIR__ . '/img/logo_atr.png',
    __DIR__ . '/img/atr_logo.png',
    __DIR__ . '/assets/logo_atr.png',
    __DIR__ . '/plantilla/logo_atr.png',
] as $cand) {
    if (file_exists($cand)) { $pdf->logoPath = $cand; break; }
}

$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();

// 4 tarjetas KPI (igual que en el reporte ejecutivo ATR)
$kpis = [
    ['TOTAL EVENTOS', $kpiTotal],
    ['ACCESOS EXITOSOS', $kpiExito],
    ['CIERRES DE SESIÓN', $kpiLogout],
    ['ALERTAS CRÍTICAS', $kpiCritico],
];
$cardW = 66;
$gap = 4.3;
$x = 10;
$y = $pdf->GetY();
$pdf->SetDrawColor(203, 213, 225);
foreach ($kpis as $k) {
    $pdf->SetFillColor(255, 255, 255);
    $pdf->Rect($x, $y, $cardW, 15, 'DF');
    $pdf->SetXY($x, $y + 2);
    $pdf->SetFont('Arial', 'B', 7);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell($cardW, 4, pdf_txt($k[0]), 0, 1, 'C');
    $pdf->SetX($x);
    $pdf->SetFont('Arial', 'B', 13);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->Cell($cardW, 7, (string)$k[1], 0, 1, 'C');
    $x += $cardW + $gap;
}
$pdf->SetY($y + 19);

// Encabezado y filas de la tabla
$pdf->renderTableHeader();
$pdf->SetFont('Arial', '', 7.8);
$pdf->SetDrawColor(203, 213, 225);

$i = 0;
foreach ($registros as $r) {
    $fill = ($i % 2 === 1);
    $pdf->SetFillColor($fill ? 248 : 255, $fill ? 250 : 255, $fill ? 252 : 255);
    $pdf->SetTextColor(30, 41, 59);

    $ts = strtotime((string)($r['fecha_hora'] ?? ''));
    $fecha = $ts ? date('d/m/Y', $ts) : '';
    $hora  = $ts ? date('H:i:s', $ts) : '';
    $det   = mb_strimwidth((string)($r['detalles'] ?? ''), 0, 62, '...', 'UTF-8');

    $pdf->Cell(12, 6.5, pdf_txt($r['id'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(22, 6.5, pdf_txt($fecha), 1, 0, 'C', true);
    $pdf->Cell(18, 6.5, pdf_txt($hora), 1, 0, 'C', true);
    $pdf->Cell(50, 6.5, pdf_txt($r['correo'] ?? ''), 1, 0, 'L', true);
    $pdf->Cell(20, 6.5, pdf_txt(strtoupper((string)($r['rol'] ?? ''))), 1, 0, 'C', true);
    $pdf->Cell(28, 6.5, pdf_txt($r['ip_direccion'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(37, 6.5, pdf_txt($r['accion'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(90, 6.5, pdf_txt($det), 1, 1, 'L', true);
    $i++;
}

// 'I' = Inline: abre primero la vista previa en el navegador para verlo antes de descargarlo
$pdf->Output('I', 'bitacora_atr_' . date('Y-m-d_His') . '.pdf');
exit;