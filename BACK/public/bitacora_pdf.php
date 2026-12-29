<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config/database.php';

if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$rolSesion = strtolower((string)($_SESSION['user']['rol'] ?? ''));
if (!in_array($rolSesion, ['admin', 'superadmin'], true)) {
    http_response_code(403);
    exit('Acceso denegado');
}

$autoloadCandidates = [
    dirname(__DIR__, 2) . '/vendor/autoload.php',
    dirname(__DIR__) . '/vendor/autoload.php',
];
foreach ($autoloadCandidates as $auto) {
    if (file_exists($auto)) {
        require_once $auto;
        break;
    }
}

$filtro   = trim($_GET['filtro'] ?? 'todos');
$q        = trim($_GET['q'] ?? '');
$desde    = trim($_GET['desde'] ?? '');
$hasta    = trim($_GET['hasta'] ?? '');
$download = (($_GET['download'] ?? '') === '1');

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

$enc = fn(string $s): string => iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE',
    str_replace(['ContraseÃ±a', 'sesiÃ³n', 'dÃas'], ['Contraseña', 'sesión', 'días'], $s)
) ?: $s;

// Paleta institucional exacta de reportesController.php
$tealDark  = [14, 116, 126];   // #0E747E
$tealMain  = [21, 158, 170];   // #159EAA
$tealLight = [232, 243, 244];  // #E8F3F4
$ink       = [24, 52, 58];     // #18343A
$border    = [206, 224, 227];

$plantilla = __DIR__ . '/plantilla/FORMATO ATR.pdf';
$usarFpdi  = class_exists('\setasign\Fpdi\Fpdi') && file_exists($plantilla);

if ($usarFpdi) {
    $pdf = new \setasign\Fpdi\Fpdi('P', 'mm', 'Letter');
    $pdf->SetAutoPageBreak(false);
    $pdf->setSourceFile($plantilla);
    $tplIdx = $pdf->importPage(1);

    $addAtRPage = function() use ($pdf, $tplIdx) {
        $pdf->AddPage();
        $pdf->useTemplate($tplIdx, 0, 0, 215.9, 279.4);
        // Tapar únicamente la franja gris central de la marca de agua "DIAGNOSTIC CENTER"
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(0, 145, 215.9, 32, 'F');
    };
} else {
    require_once dirname(__DIR__) . '/fpdf/fpdf.php';
    $pdf = new \FPDF('P', 'mm', 'Letter');
    $pdf->SetAutoPageBreak(false);
    $addAtRPage = function() use ($pdf) {
        $pdf->AddPage();
    };
}

$drawTableHeader = function() use ($pdf, $enc, $tealDark, $tealMain, $border) {
    $pdf->SetX(12);
    $pdf->SetFillColor($tealDark[0], $tealDark[1], $tealDark[2]);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Arial', 'B', 7.5);
    $pdf->Cell(191.9, 6, $enc('  REGISTROS DE AUDITORÍA DEL SISTEMA'), 0, 1, 'L', true);

    $pdf->SetX(12);
    $pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
    $pdf->SetDrawColor($border[0], $border[1], $border[2]);
    $pdf->SetFont('Arial', 'B', 6.8);
    $pdf->Cell(8, 6, 'ID', 1, 0, 'C', true);
    $pdf->Cell(16, 6, 'Fecha', 1, 0, 'C', true);
    $pdf->Cell(13, 6, 'Hora', 1, 0, 'C', true);
    $pdf->Cell(38, 6, 'Correo', 1, 0, 'L', true);
    $pdf->Cell(13, 6, 'Rol', 1, 0, 'C', true);
    $pdf->Cell(22, 6, $enc('Dirección IP'), 1, 0, 'C', true);
    $pdf->Cell(27, 6, $enc('Acción'), 1, 0, 'C', true);
    $pdf->Cell(54.9, 6, 'Detalles', 1, 1, 'L', true);
};

$addAtRPage();

// Título y metadatos con las mismas coordenadas de reportesController.php
$pdf->SetXY(12, 34);
$pdf->SetFont('Arial', 'B', 11.5);
$pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
$pdf->Cell(191.9, 6, $enc("REPORTE DE BITÁCORA DE AUDITORÍA Y ACCESOS"), 0, 1, 'C');

$yMeta = 42;
$pdf->SetXY(12, $yMeta);
$pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 7.5);
$pdf->Cell(24, 6, 'FILTRO:', 0, 0, 'C', true);

$pdf->SetFillColor(248, 250, 252);
$pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
$pdf->SetFont('Arial', '', 7.5);
$pdf->Cell(60, 6, $enc('  ' . strtoupper($filtro ?: 'TODOS') . ' (' . count($registros) . ' reg.)'), 0, 0, 'L', true);

$pdf->SetFillColor($tealMain[0], $tealMain[1], $tealMain[2]);
$pdf->SetTextColor(255, 255, 255);
$pdf->SetFont('Arial', 'B', 7.5);
$pdf->Cell(24, 6, 'GENERADO:', 0, 0, 'C', true);

$pdf->SetFillColor(248, 250, 252);
$pdf->SetTextColor($ink[0], $ink[1], $ink[2]);
$pdf->SetFont('Arial', '', 7);
$generado = date('Y-m-d H:i') . ' | ' . ($_SESSION['user']['correo'] ?? 'admin');
$pdf->Cell(83.9, 6, $enc('  ' . $generado), 0, 1, 'L', true);

// Inicio de la tabla
$pdf->SetY(52);
$drawTableHeader();

$pdf->SetFont('Arial', '', 6.3);
$pdf->SetDrawColor($border[0], $border[1], $border[2]);
$yMax = 258;
$i = 0;

foreach ($registros as $r) {
    if ($pdf->GetY() > $yMax) {
        $addAtRPage();
        $pdf->SetXY(12, 34);
        $drawTableHeader();
        $pdf->SetFont('Arial', '', 6.3);
        $pdf->SetDrawColor($border[0], $border[1], $border[2]);
    }

    $fill = ($i % 2 === 1);
    $pdf->SetFillColor($fill ? 248 : 255, $fill ? 250 : 255, $fill ? 252 : 255);
    $pdf->SetTextColor($ink[0], $ink[1], $ink[2]);

    $ts    = strtotime((string)($r['fecha_hora'] ?? ''));
    $fecha = $ts ? date('d/m/Y', $ts) : '';
    $hora  = $ts ? date('H:i:s', $ts) : '';
    $det   = mb_strimwidth((string)($r['detalles'] ?? ''), 0, 46, '...', 'UTF-8');

    $pdf->SetX(12);
    $pdf->Cell(8, 5.5, $enc((string)($r['id'] ?? '')), 1, 0, 'C', true);
    $pdf->Cell(16, 5.5, $enc($fecha), 1, 0, 'C', true);
    $pdf->Cell(13, 5.5, $enc($hora), 1, 0, 'C', true);
    $pdf->Cell(38, 5.5, $enc(mb_strimwidth((string)($r['correo'] ?? ''), 0, 28, '...', 'UTF-8')), 1, 0, 'L', true);
    $pdf->Cell(13, 5.5, $enc(strtoupper((string)($r['rol'] ?? ''))), 1, 0, 'C', true);
    $pdf->Cell(22, 5.5, $enc((string)($r['ip_direccion'] ?? '')), 1, 0, 'C', true);
    $pdf->Cell(27, 5.5, $enc((string)($r['accion'] ?? '')), 1, 0, 'C', true);
    $pdf->Cell(54.9, 5.5, $enc($det), 1, 1, 'L', true);
    $i++;
}

$filename = 'bitacora_atr_' . date('Y-m-d_His') . '.pdf';
$mode = $download ? 'D' : 'I';
$pdf->Output($mode, $filename);
exit;