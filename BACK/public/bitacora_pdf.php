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

$filtro = trim($_GET['filtro'] ?? '');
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

function pdf_txt($s) {
    $s = str_replace(['ContraseÃ±a', 'sesiÃ³n', 'dÃas'], ['Contraseña', 'sesión', 'días'], (string)$s);
    return iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $s);
}

class BitacoraPDF extends FPDF {
    public $generadoPor = '';
    function Header() {
        $this->SetFillColor(15, 23, 42);
        $this->Rect(0, 0, 297, 22, 'F');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 14);
        $this->SetXY(10, 5);
        $this->Cell(200, 7, pdf_txt('SecureBlood - Bitácora de Auditoría y Accesos (ATR)'), 0, 1, 'L');
        $this->SetFont('Arial', '', 9);
        $this->SetX(10);
        $this->Cell(277, 5, pdf_txt('Generado el: ' . date('d/m/Y H:i:s') . ' (Hora de México) | Por: ' . $this->generadoPor), 0, 1, 'L');
        $this->Ln(6);

        // Encabezados de tabla
        $this->SetFillColor(14, 116, 126);
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Arial', 'B', 8.5);
        $this->Cell(12, 8, 'ID', 1, 0, 'C', true);
        $this->Cell(22, 8, 'Fecha', 1, 0, 'C', true);
        $this->Cell(18, 8, 'Hora', 1, 0, 'C', true);
        $this->Cell(50, 8, 'Correo', 1, 0, 'C', true);
        $this->Cell(20, 8, 'Rol', 1, 0, 'C', true);
        $this->Cell(28, 8, pdf_txt('Dirección IP'), 1, 0, 'C', true);
        $this->Cell(37, 8, pdf_txt('Acción'), 1, 0, 'C', true);
        $this->Cell(90, 8, 'Detalles', 1, 1, 'C', true);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(0, 8, pdf_txt('Página ' . $this->PageNo() . ' de {nb} | Documento institucional de auditoría (solo lectura)'), 0, 0, 'C');
    }
}

$pdf = new BitacoraPDF('L', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->generadoPor = $_SESSION['user']['correo'] ?? 'Administrador';
$pdf->SetAutoPageBreak(true, 15);
$pdf->AddPage();
$pdf->SetFont('Arial', '', 8);

$i = 0;
foreach ($registros as $r) {
    $fill = ($i % 2 === 1);
    $pdf->SetFillColor($fill ? 248 : 255, $fill ? 250 : 255, $fill ? 252 : 255);
    $pdf->SetTextColor(30, 41, 59);

    $ts = strtotime((string)($r['fecha_hora'] ?? ''));
    $fecha = $ts ? date('d/m/Y', $ts) : '';
    $hora  = $ts ? date('H:i:s', $ts) : '';
    $det   = mb_strimwidth((string)($r['detalles'] ?? ''), 0, 62, '...', 'UTF-8');

    $pdf->Cell(12, 7, pdf_txt($r['id'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(22, 7, pdf_txt($fecha), 1, 0, 'C', true);
    $pdf->Cell(18, 7, pdf_txt($hora), 1, 0, 'C', true);
    $pdf->Cell(50, 7, pdf_txt($r['correo'] ?? ''), 1, 0, 'L', true);
    $pdf->Cell(20, 7, pdf_txt(strtoupper((string)($r['rol'] ?? ''))), 1, 0, 'C', true);
    $pdf->Cell(28, 7, pdf_txt($r['ip_direccion'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(37, 7, pdf_txt($r['accion'] ?? ''), 1, 0, 'C', true);
    $pdf->Cell(90, 7, pdf_txt($det), 1, 1, 'L', true);
    $i++;
}

$pdf->Output('I', 'bitacora_atr_' . date('Y-m-d_His') . '.pdf');
exit;