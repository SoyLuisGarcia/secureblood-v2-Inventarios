<?php

declare(strict_types=1);

// ============================================================
// 1. CONFIGURACIÓN Y DEPENDENCIAS
// ============================================================

// El archivo está en BACK/public/reportes.
// middleware, config y vendor están directamente en BACK.

require_once dirname(__DIR__, 2) . '/middleware/auth.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/folios_helper.php';

$db = $conexion;

// Composer
$autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'No se encontró vendor/autoload.php.'
    );
}

require_once $autoload;

use setasign\Fpdi\Fpdi;

// Plantilla institucional
$plantilla = dirname(__DIR__) . '/plantilla/FORMATO ATR.pdf';

if (!is_file($plantilla)) {
    throw new RuntimeException(
        'No se encontró la plantilla: ' . $plantilla
    );
}

// ============================================================
// 2. DATOS DEL COMPROBANTE (CONECTADO A POSTGRESQL)
// ============================================================

$envioId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$envioId || $envioId <= 0) {
    http_response_code(400);
    throw new InvalidArgumentException('ID de envío no válido.');
}

$stEnvio = $db->prepare("
    SELECT e.*, u.nombre AS unidad_destino
    FROM envios e
    LEFT JOIN unidades u ON u.id = e.unidad_destino_id
    WHERE e.id = ?
    LIMIT 1
");
$stEnvio->execute([$envioId]);
$envio = $stEnvio->fetch(PDO::FETCH_ASSOC);

if (!$envio) {
    http_response_code(404);
    throw new RuntimeException('No se encontró el envío solicitado.');
}

// Consultar detalles del envío (misma lógica que envios.php)
$stDet = $db->prepare("
    SELECT d.cantidad_enviada AS cantidad, i.clave, i.nombre AS insumo_nombre, l.numero_lote
    FROM envio_detalles d
    LEFT JOIN insumos i ON i.id = d.insumo_id
    LEFT JOIN insumo_lotes l ON l.id = d.lote_id
    WHERE d.envio_id = ?
");
$stDet->execute([$envioId]);
$detalles = $stDet->fetchAll(PDO::FETCH_ASSOC);

// Respaldo: si envio_detalles está vacío, buscar en movimientos_inventario por folio
if (empty($detalles) && !empty($envio['folio'])) {
    $stMov = $db->prepare("
        SELECT m.cantidad, i.clave, i.nombre AS insumo_nombre, l.numero_lote
        FROM movimientos_inventario m
        LEFT JOIN insumos i ON i.id = m.insumo_id
        LEFT JOIN insumo_lotes l ON l.id = m.lote_id
        WHERE m.observaciones LIKE ?
    ");
    $stMov->execute(['%' . $envio['folio'] . '%']);
    $detalles = $stMov->fetchAll(PDO::FETCH_ASSOC);
}

$items = [];
foreach ($detalles as $d) {
    $nombreInsumo = trim(($d['clave'] ? $d['clave'] . ' - ' : '') . ($d['insumo_nombre'] ?? 'Insumo'));
    $items[] = [
        'insumo'       => $nombreInsumo,
        'cantidad'     => (string)($d['cantidad'] ?? '0'),
        'presentacion' => !empty($d['numero_lote']) ? 'Lote: ' . $d['numero_lote'] : 'Sin lote',
    ];
}

$fechaRaw = $envio['fecha_envio'] ?? $envio['fecha'] ?? $envio['created_at'] ?? null;
$fechaFmt = $fechaRaw ? date('d/m/Y', strtotime((string)$fechaRaw)) : date('d/m/Y');

$responsableEnvio = $envio['responsable']
    ?? $envio['recibe']
    ?? $envio['destinatario']
    ?? (<?php

declare(strict_types=1);

// ============================================================
// 1. CONFIGURACIÓN Y DEPENDENCIAS
// ============================================================

// El archivo está en BACK/public/reportes.
// middleware, config y vendor están directamente en BACK.

require_once dirname(__DIR__, 2) . '/middleware/auth.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/folios_helper.php';

$db = $conexion;

// Composer
$autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'No se encontró vendor/autoload.php.'
    );
}

require_once $autoload;

use setasign\Fpdi\Fpdi;

// Plantilla institucional
$plantilla = dirname(__DIR__) . '/plantilla/FORMATO ATR.pdf';

if (!is_file($plantilla)) {
    throw new RuntimeException(
        'No se encontró la plantilla: ' . $plantilla
    );
}

// ============================================================
// 2. DATOS DEL COMPROBANTE
// ============================================================

// IMPORTANTE:
// Estos datos son de ejemplo.
// Todavía no están conectados con las tablas de PostgreSQL.

$datos = [

    'folio' => 'ATR-2026-000145',

    'unidad' => 'Unidad de Imagenología – Chiapa de Corzo',

    'fecha_solicitud' => '25/12/2026',

    'responsable_solicita' => 'Dr. Eduardo Mendoza Pérez',

    'fecha_aprobacion' => '26/12/2026',

    'responsable_autoriza' => 'Ing. Luis A. García González',

    'solicitud' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '10',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '100',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'aprobacion' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '8',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '50',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'observaciones' =>
        'Se autoriza cantidad parcial de guantes de exploración por disponibilidad en almacén.',

];

// ============================================================
// 3. CONFIGURACIÓN DEL PDF
// ============================================================

if (empty($datos['folio']) || empty($datos['unidad'])) {
    throw new InvalidArgumentException(
        'El folio y el nombre de la unidad son obligatorios.'
    );
}

$pdf = new Fpdi('P', 'mm');

$pdf->SetAutoPageBreak(false);
$pdf->SetMargins(10, 10, 10);

$pdf->setSourceFile($plantilla);

$paginaPlantilla = $pdf->importPage(1);

$tamano = $pdf->getTemplateSize($paginaPlantilla);

$W = $tamano['width'];
$H = $tamano['height'];

// Paleta institucional ATR

$colorTurquesa = [8, 127, 137];
$colorTurquesaOscuro = [5, 103, 112];
$colorClaro = [225, 243, 244];
$colorMuyClaro = [242, 249, 249];
$colorTexto = [35, 48, 55];
$colorBorde = [119, 177, 181];
$colorGris = [95, 109, 114];
$blanco = [255, 255, 255];

// ============================================================
// 4. FUNCIONES AUXILIARES
// ============================================================

function pdfText(string $value): string
{
    $converted = iconv(
        'UTF-8',
        'Windows-1252//TRANSLIT',
        $value
    );

    return $converted !== false ? $converted : $value;
}

function setFill(Fpdi $pdf, array $rgb): void
{
    $pdf->SetFillColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setTextColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetTextColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setDrawColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetDrawColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function fitText(
    Fpdi $pdf,
    string $text,
    float $maxWidth
): string {

    $text = pdfText($text);

    if ($pdf->GetStringWidth($text) <= $maxWidth) {
        return $text;
    }

    $suffix = '...';

    while (
        $text !== '' &&
        $pdf->GetStringWidth($text . $suffix) > $maxWidth
    ) {
        $text = substr($text, 0, -1);
    }

    return rtrim($text) . $suffix;
}

// Agregar plantilla como fondo

function addTemplatePage(
    Fpdi $pdf,
    string|int $templateId,
    float $w,
    float $h
): void {

    $pdf->AddPage('P', [$w, $h]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $w,
        $h
    );
}

// ============================================================
// 5. ENCABEZADO DEL COMPROBANTE
// ============================================================

function drawDocumentHeader(
    Fpdi $pdf,
    float $w,
    array $datos,
    array $turquesa,
    array $claro,
    array $texto,
    array $borde,
    array $blanco
): float {

    $m = 11;
    $usable = $w - ($m * 2);

    // Título

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 13);

    $pdf->SetXY($m, 34);

    $pdf->Cell(
        $usable,
        8,
        pdfText('COMPROBANTE DE SOLICITUD Y AUTORIZACIÓN DE INSUMOS'),
        0,
        1,
        'C'
    );

    // Folio destacado

    setFill($pdf, $turquesa);
    setDrawColor($pdf, $turquesa);

    $pdf->Rect(
        $m + 42,
        44,
        $usable - 84,
        11,
        'F'
    );

    setTextColor($pdf, $blanco);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 44, 46);

    $pdf->Cell(
        25,
        7,
        'FOLIO:',
        0,
        0,
        'C'
    );

    setFill($pdf, $claro);

    $pdf->Rect(
        $m + 70,
        44,
        $usable - 112,
        11,
        'F'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetXY($m + 71, 46);

    $pdf->Cell(
        $usable - 114,
        7,
        fitText(
            $pdf,
            (string)$datos['folio'],
            $usable - 118
        ),
        0,
        0,
        'C'
    );

    // Unidad solicitante

    setFill($pdf, $claro);
    setDrawColor($pdf, $borde);

    $pdf->Rect(
        $m,
        59,
        $usable,
        12,
        'DF'
    );

    setTextColor($pdf, $turquesa);

    $pdf->SetFont('Arial', 'B', 8);

    $pdf->SetXY($m + 3, 60);

    $pdf->Cell(
        36,
        4,
        pdfText('UNIDAD SOLICITANTE'),
        0,
        0,
        'L'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 40, 60);

    $pdf->Cell(
        $usable - 44,
        8,
        fitText(
            $pdf,
            (string)$datos['unidad'],
            $usable - 50
        ),
        0,
        0,
        'L'
    );

    return 76.0;
}

// ============================================================
// 6. DIBUJAR SECCIONES Y TABLAS
// ============================================================

function drawSection(
    Fpdi $pdf,
    float $x,
    float $y,
    float $w,
    string $title,
    string $dateLabel,
    string $date,
    string $responsibleLabel,
    string $responsible,
    array $rows,
    string $quantityHeader,
    array $colors
): float {

    $hTitle = 9;
    $hMeta = 12;
    $hHeader = 8;
    $hRow = 7.5;

    // Barra de sección

    setFill($pdf, $colors['turquesa']);

    $pdf->Rect(
        $x,
        $y,
        $w,
        $hTitle,
        'F'
    );

    setTextColor($pdf, $colors['blanco']);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($x + 3, $y + 1);

    $pdf->Cell(
        $w - 6,
        7,
        pdfText($title),
        0,
        0,
        'L'
    );

    // Fecha y responsable

    $metaY = $y + $hTitle;

    setFill($pdf, $colors['muyClaro']);
    setDrawColor($pdf, $colors['borde']);

    $pdf->Rect(
        $x,
        $metaY,
        $w,
        $hMeta,
        'DF'
    );

    $half = $w / 2;

    $pdf->Line(
        $x + $half,
        $metaY + 1.5,
        $x + $half,
        $metaY + $hMeta - 1.5
    );

    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.5);

    $pdf->SetXY(
        $x + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($dateLabel . ': ' . $date),
        0,
        0,
        'L'
    );

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($responsibleLabel . ':'),
        0,
        0,
        'L'
    );

    $pdf->SetFont('Arial', '', 7.5);

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 5.2
    );

    $pdf->Cell(
        $half - 6,
        5,
        fitText(
            $pdf,
            $responsible,
            $half - 10
        ),
        0,
        0,
        'L'
    );

    // Tabla

    $tableY = $metaY + $hMeta;

    $cols = [
        10,
        $w * 0.39,
        $w * 0.19,
        $w - 10 - ($w * 0.39) - ($w * 0.19)
    ];

    $headers = [
        'No.',
        'Insumo solicitado',
        $quantityHeader,
        'Presentación / observación'
    ];

    setFill($pdf, $colors['claro']);
    setDrawColor($pdf, $colors['borde']);
    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.2);

    $cx = $x;

    foreach ($headers as $i => $header) {

        $pdf->Rect(
            $cx,
            $tableY,
            $cols[$i],
            $hHeader,
            'DF'
        );

        $pdf->SetXY(
            $cx + 0.7,
            $tableY + 1
        );

        $pdf->Cell(
            $cols[$i] - 1.4,
            6,
            pdfText($header),
            0,
            0,
            'C'
        );

        $cx += $cols[$i];
    }

    // Filas de insumos

    $rowY = $tableY + $hHeader;

    $pdf->SetFont('Arial', '', 7.5);

    foreach ($rows as $index => $row) {

        $values = [

            (string)($index + 1),

            (string)($row['insumo'] ?? ''),

            (string)($row['cantidad'] ?? ''),

            (string)($row['presentacion'] ?? ''),

        ];

        $cx = $x;

        foreach ($values as $i => $value) {

            setFill($pdf, $colors['blanco']);
            setDrawColor($pdf, $colors['borde']);

            $pdf->Rect(
                $cx,
                $rowY,
                $cols[$i],
                $hRow,
                'DF'
            );

            setTextColor($pdf, $colors['texto']);

            $pdf->SetXY(
                $cx + 1.2,
                $rowY + 1.2
            );

            $pdf->Cell(
                $cols[$i] - 2.4,
                5,
                fitText(
                    $pdf,
                    $value,
                    $cols[$i] - 3.5
                ),
                0,
                0,
                ($i === 1 || $i === 3) ? 'L' : 'C'
            );

            $cx += $cols[$i];
        }

        $rowY += $hRow;
    }

    return $rowY;
}

// ============================================================
// 7. CONFIGURACIÓN DE PAGINACIÓN
// ============================================================

$filasPorPagina = 4;

$solicitudes = array_values($datos['solicitud']);

$aprobaciones = array_values($datos['aprobacion']);

$totalFilas = max(
    count($solicitudes),
    count($aprobaciones),
    1
);

$totalPaginas = (int)ceil(
    $totalFilas / $filasPorPagina
);

$colors = [

    'turquesa' => $colorTurquesa,

    'claro' => $colorClaro,

    'muyClaro' => $colorMuyClaro,

    'texto' => $colorTexto,

    'borde' => $colorBorde,

    'blanco' => $blanco,

];

// ============================================================
// 8. GENERAR PÁGINAS DEL COMPROBANTE
// ============================================================

for (
    $pagina = 0;
    $pagina < $totalPaginas;
    $pagina++
) {

    addTemplatePage(
        $pdf,
        $paginaPlantilla,
        $W,
        $H
    );

    $inicio = $pagina * $filasPorPagina;

    $solicitudPagina = array_slice(
        $solicitudes,
        $inicio,
        $filasPorPagina
    );

    $aprobacionPagina = array_slice(
        $aprobaciones,
        $inicio,
        $filasPorPagina
    );

    $y = drawDocumentHeader(
        $pdf,
        $W,
        $datos,
        $colorTurquesa,
        $colorClaro,
        $colorTexto,
        $colorBorde,
        $blanco
    );

    // Número de página

    if ($totalPaginas > 1) {

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY($W - 48, 72);

        $pdf->Cell(
            36,
            3,
            pdfText(
                'Página ' . ($pagina + 1) . ' de ' . $totalPaginas
            ),
            0,
            0,
            'R'
        );
    }

    $x = 11;

    $ancho = $W - 22;

    // Solicitud de insumos

    $finSolicitud = drawSection(
        $pdf,
        $x,
        $y,
        $ancho,
        'SOLICITUD DE INSUMOS - UNIDAD',
        'Fecha de solicitud',
        (string)$datos['fecha_solicitud'],
        'Unidad / responsable que solicita',
        (string)$datos['responsable_solicita'],
        $solicitudPagina,
        'Cantidad solicitada',
        $colors
    );

    // Autorización de almacén

    $yAprobacion = $finSolicitud + 5;

    $finAprobacion = drawSection(
        $pdf,
        $x,
        $yAprobacion,
        $ancho,
        'AUTORIZACIÓN DE INSUMOS - ALMACÉN',
        'Fecha de aprobación',
        (string)$datos['fecha_aprobacion'],
        'Responsable que autoriza',
        (string)$datos['responsable_autoriza'],
        $aprobacionPagina,
        'Cantidad autorizada',
        $colors
    );

    // ========================================================
    // 9. OBSERVACIONES Y FIRMAS
    // ========================================================

    if ($pagina === $totalPaginas - 1) {

        $yFinal = $finAprobacion + 5;

        // Observaciones

        setFill($pdf, $colorMuyClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFinal,
            $ancho,
            13,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 3,
            $yFinal + 2
        );

        $pdf->Cell(
            28,
            5,
            pdfText('OBSERVACIONES:'),
            0,
            0,
            'L'
        );

        setTextColor($pdf, $colorTexto);

        $pdf->SetFont('Arial', '', 7.5);

        $pdf->SetXY(
            $x + 32,
            $yFinal + 2
        );

        $pdf->Cell(
            $ancho - 36,
            5,
            fitText(
                $pdf,
                (string)($datos['observaciones'] ?? 'Sin observaciones.'),
                $ancho - 39
            ),
            0,
            0,
            'L'
        );

        // Aviso de comprobante digital

        $yDigital = $yFinal + 16;

        setFill($pdf, $colorClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yDigital,
            $ancho,
            9,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 2,
            $yDigital + 1.5
        );

        $pdf->Cell(
            $ancho - 4,
            6,
            pdfText(
                'COMPROBANTE DIGITAL - Generado por el sistema ATR. No requiere firma autógrafa para su emisión.'
            ),
            0,
            0,
            'C'
        );

        // Área opcional de firmas

        $yFirma = $yDigital + 12;

        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFirma,
            $ancho,
            17
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY(
            $x + 2,
            $yFirma + 1
        );

        $pdf->Cell(
            $ancho - 4,
            4,
            pdfText(
                'Espacio opcional para firma autógrafa, únicamente cuando sea requerido.'
            ),
            0,
            0,
            'C'
        );

        // Líneas de firma

        $pdf->Line(
            $x + 20,
            $yFirma + 13,
            $x + 82,
            $yFirma + 13
        );

        $pdf->Line(
            $x + $ancho - 82,
            $yFirma + 13,
            $x + $ancho - 20,
            $yFirma + 13
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', '', 6.5);

        $pdf->SetXY(
            $x + 20,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Unidad solicitante'),
            0,
            0,
            'C'
        );

        $pdf->SetXY(
            $x + $ancho - 82,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Almacén'),
            0,
            0,
            'C'
        );

    }

}

// ============================================================
// 10. SALIDA DEL PDF
// ============================================================

$nombreArchivo = 'Comprobante_' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '_',
        $datos['folio']
    ) .
    '.pdf';

// I = mostrar en navegador
// D = forzar descarga

$pdf->Output('I', $nombreArchivo);

exit;SESSION['usuario']['nombre'] ?? <?php

declare(strict_types=1);

// ============================================================
// 1. CONFIGURACIÓN Y DEPENDENCIAS
// ============================================================

// El archivo está en BACK/public/reportes.
// middleware, config y vendor están directamente en BACK.

require_once dirname(__DIR__, 2) . '/middleware/auth.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/folios_helper.php';

$db = $conexion;

// Composer
$autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'No se encontró vendor/autoload.php.'
    );
}

require_once $autoload;

use setasign\Fpdi\Fpdi;

// Plantilla institucional
$plantilla = dirname(__DIR__) . '/plantilla/FORMATO ATR.pdf';

if (!is_file($plantilla)) {
    throw new RuntimeException(
        'No se encontró la plantilla: ' . $plantilla
    );
}

// ============================================================
// 2. DATOS DEL COMPROBANTE
// ============================================================

// IMPORTANTE:
// Estos datos son de ejemplo.
// Todavía no están conectados con las tablas de PostgreSQL.

$datos = [

    'folio' => 'ATR-2026-000145',

    'unidad' => 'Unidad de Imagenología – Chiapa de Corzo',

    'fecha_solicitud' => '25/12/2026',

    'responsable_solicita' => 'Dr. Eduardo Mendoza Pérez',

    'fecha_aprobacion' => '26/12/2026',

    'responsable_autoriza' => 'Ing. Luis A. García González',

    'solicitud' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '10',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '100',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'aprobacion' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '8',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '50',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'observaciones' =>
        'Se autoriza cantidad parcial de guantes de exploración por disponibilidad en almacén.',

];

// ============================================================
// 3. CONFIGURACIÓN DEL PDF
// ============================================================

if (empty($datos['folio']) || empty($datos['unidad'])) {
    throw new InvalidArgumentException(
        'El folio y el nombre de la unidad son obligatorios.'
    );
}

$pdf = new Fpdi('P', 'mm');

$pdf->SetAutoPageBreak(false);
$pdf->SetMargins(10, 10, 10);

$pdf->setSourceFile($plantilla);

$paginaPlantilla = $pdf->importPage(1);

$tamano = $pdf->getTemplateSize($paginaPlantilla);

$W = $tamano['width'];
$H = $tamano['height'];

// Paleta institucional ATR

$colorTurquesa = [8, 127, 137];
$colorTurquesaOscuro = [5, 103, 112];
$colorClaro = [225, 243, 244];
$colorMuyClaro = [242, 249, 249];
$colorTexto = [35, 48, 55];
$colorBorde = [119, 177, 181];
$colorGris = [95, 109, 114];
$blanco = [255, 255, 255];

// ============================================================
// 4. FUNCIONES AUXILIARES
// ============================================================

function pdfText(string $value): string
{
    $converted = iconv(
        'UTF-8',
        'Windows-1252//TRANSLIT',
        $value
    );

    return $converted !== false ? $converted : $value;
}

function setFill(Fpdi $pdf, array $rgb): void
{
    $pdf->SetFillColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setTextColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetTextColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setDrawColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetDrawColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function fitText(
    Fpdi $pdf,
    string $text,
    float $maxWidth
): string {

    $text = pdfText($text);

    if ($pdf->GetStringWidth($text) <= $maxWidth) {
        return $text;
    }

    $suffix = '...';

    while (
        $text !== '' &&
        $pdf->GetStringWidth($text . $suffix) > $maxWidth
    ) {
        $text = substr($text, 0, -1);
    }

    return rtrim($text) . $suffix;
}

// Agregar plantilla como fondo

function addTemplatePage(
    Fpdi $pdf,
    string|int $templateId,
    float $w,
    float $h
): void {

    $pdf->AddPage('P', [$w, $h]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $w,
        $h
    );
}

// ============================================================
// 5. ENCABEZADO DEL COMPROBANTE
// ============================================================

function drawDocumentHeader(
    Fpdi $pdf,
    float $w,
    array $datos,
    array $turquesa,
    array $claro,
    array $texto,
    array $borde,
    array $blanco
): float {

    $m = 11;
    $usable = $w - ($m * 2);

    // Título

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 13);

    $pdf->SetXY($m, 34);

    $pdf->Cell(
        $usable,
        8,
        pdfText('COMPROBANTE DE SOLICITUD Y AUTORIZACIÓN DE INSUMOS'),
        0,
        1,
        'C'
    );

    // Folio destacado

    setFill($pdf, $turquesa);
    setDrawColor($pdf, $turquesa);

    $pdf->Rect(
        $m + 42,
        44,
        $usable - 84,
        11,
        'F'
    );

    setTextColor($pdf, $blanco);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 44, 46);

    $pdf->Cell(
        25,
        7,
        'FOLIO:',
        0,
        0,
        'C'
    );

    setFill($pdf, $claro);

    $pdf->Rect(
        $m + 70,
        44,
        $usable - 112,
        11,
        'F'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetXY($m + 71, 46);

    $pdf->Cell(
        $usable - 114,
        7,
        fitText(
            $pdf,
            (string)$datos['folio'],
            $usable - 118
        ),
        0,
        0,
        'C'
    );

    // Unidad solicitante

    setFill($pdf, $claro);
    setDrawColor($pdf, $borde);

    $pdf->Rect(
        $m,
        59,
        $usable,
        12,
        'DF'
    );

    setTextColor($pdf, $turquesa);

    $pdf->SetFont('Arial', 'B', 8);

    $pdf->SetXY($m + 3, 60);

    $pdf->Cell(
        36,
        4,
        pdfText('UNIDAD SOLICITANTE'),
        0,
        0,
        'L'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 40, 60);

    $pdf->Cell(
        $usable - 44,
        8,
        fitText(
            $pdf,
            (string)$datos['unidad'],
            $usable - 50
        ),
        0,
        0,
        'L'
    );

    return 76.0;
}

// ============================================================
// 6. DIBUJAR SECCIONES Y TABLAS
// ============================================================

function drawSection(
    Fpdi $pdf,
    float $x,
    float $y,
    float $w,
    string $title,
    string $dateLabel,
    string $date,
    string $responsibleLabel,
    string $responsible,
    array $rows,
    string $quantityHeader,
    array $colors
): float {

    $hTitle = 9;
    $hMeta = 12;
    $hHeader = 8;
    $hRow = 7.5;

    // Barra de sección

    setFill($pdf, $colors['turquesa']);

    $pdf->Rect(
        $x,
        $y,
        $w,
        $hTitle,
        'F'
    );

    setTextColor($pdf, $colors['blanco']);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($x + 3, $y + 1);

    $pdf->Cell(
        $w - 6,
        7,
        pdfText($title),
        0,
        0,
        'L'
    );

    // Fecha y responsable

    $metaY = $y + $hTitle;

    setFill($pdf, $colors['muyClaro']);
    setDrawColor($pdf, $colors['borde']);

    $pdf->Rect(
        $x,
        $metaY,
        $w,
        $hMeta,
        'DF'
    );

    $half = $w / 2;

    $pdf->Line(
        $x + $half,
        $metaY + 1.5,
        $x + $half,
        $metaY + $hMeta - 1.5
    );

    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.5);

    $pdf->SetXY(
        $x + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($dateLabel . ': ' . $date),
        0,
        0,
        'L'
    );

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($responsibleLabel . ':'),
        0,
        0,
        'L'
    );

    $pdf->SetFont('Arial', '', 7.5);

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 5.2
    );

    $pdf->Cell(
        $half - 6,
        5,
        fitText(
            $pdf,
            $responsible,
            $half - 10
        ),
        0,
        0,
        'L'
    );

    // Tabla

    $tableY = $metaY + $hMeta;

    $cols = [
        10,
        $w * 0.39,
        $w * 0.19,
        $w - 10 - ($w * 0.39) - ($w * 0.19)
    ];

    $headers = [
        'No.',
        'Insumo solicitado',
        $quantityHeader,
        'Presentación / observación'
    ];

    setFill($pdf, $colors['claro']);
    setDrawColor($pdf, $colors['borde']);
    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.2);

    $cx = $x;

    foreach ($headers as $i => $header) {

        $pdf->Rect(
            $cx,
            $tableY,
            $cols[$i],
            $hHeader,
            'DF'
        );

        $pdf->SetXY(
            $cx + 0.7,
            $tableY + 1
        );

        $pdf->Cell(
            $cols[$i] - 1.4,
            6,
            pdfText($header),
            0,
            0,
            'C'
        );

        $cx += $cols[$i];
    }

    // Filas de insumos

    $rowY = $tableY + $hHeader;

    $pdf->SetFont('Arial', '', 7.5);

    foreach ($rows as $index => $row) {

        $values = [

            (string)($index + 1),

            (string)($row['insumo'] ?? ''),

            (string)($row['cantidad'] ?? ''),

            (string)($row['presentacion'] ?? ''),

        ];

        $cx = $x;

        foreach ($values as $i => $value) {

            setFill($pdf, $colors['blanco']);
            setDrawColor($pdf, $colors['borde']);

            $pdf->Rect(
                $cx,
                $rowY,
                $cols[$i],
                $hRow,
                'DF'
            );

            setTextColor($pdf, $colors['texto']);

            $pdf->SetXY(
                $cx + 1.2,
                $rowY + 1.2
            );

            $pdf->Cell(
                $cols[$i] - 2.4,
                5,
                fitText(
                    $pdf,
                    $value,
                    $cols[$i] - 3.5
                ),
                0,
                0,
                ($i === 1 || $i === 3) ? 'L' : 'C'
            );

            $cx += $cols[$i];
        }

        $rowY += $hRow;
    }

    return $rowY;
}

// ============================================================
// 7. CONFIGURACIÓN DE PAGINACIÓN
// ============================================================

$filasPorPagina = 4;

$solicitudes = array_values($datos['solicitud']);

$aprobaciones = array_values($datos['aprobacion']);

$totalFilas = max(
    count($solicitudes),
    count($aprobaciones),
    1
);

$totalPaginas = (int)ceil(
    $totalFilas / $filasPorPagina
);

$colors = [

    'turquesa' => $colorTurquesa,

    'claro' => $colorClaro,

    'muyClaro' => $colorMuyClaro,

    'texto' => $colorTexto,

    'borde' => $colorBorde,

    'blanco' => $blanco,

];

// ============================================================
// 8. GENERAR PÁGINAS DEL COMPROBANTE
// ============================================================

for (
    $pagina = 0;
    $pagina < $totalPaginas;
    $pagina++
) {

    addTemplatePage(
        $pdf,
        $paginaPlantilla,
        $W,
        $H
    );

    $inicio = $pagina * $filasPorPagina;

    $solicitudPagina = array_slice(
        $solicitudes,
        $inicio,
        $filasPorPagina
    );

    $aprobacionPagina = array_slice(
        $aprobaciones,
        $inicio,
        $filasPorPagina
    );

    $y = drawDocumentHeader(
        $pdf,
        $W,
        $datos,
        $colorTurquesa,
        $colorClaro,
        $colorTexto,
        $colorBorde,
        $blanco
    );

    // Número de página

    if ($totalPaginas > 1) {

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY($W - 48, 72);

        $pdf->Cell(
            36,
            3,
            pdfText(
                'Página ' . ($pagina + 1) . ' de ' . $totalPaginas
            ),
            0,
            0,
            'R'
        );
    }

    $x = 11;

    $ancho = $W - 22;

    // Solicitud de insumos

    $finSolicitud = drawSection(
        $pdf,
        $x,
        $y,
        $ancho,
        'SOLICITUD DE INSUMOS - UNIDAD',
        'Fecha de solicitud',
        (string)$datos['fecha_solicitud'],
        'Unidad / responsable que solicita',
        (string)$datos['responsable_solicita'],
        $solicitudPagina,
        'Cantidad solicitada',
        $colors
    );

    // Autorización de almacén

    $yAprobacion = $finSolicitud + 5;

    $finAprobacion = drawSection(
        $pdf,
        $x,
        $yAprobacion,
        $ancho,
        'AUTORIZACIÓN DE INSUMOS - ALMACÉN',
        'Fecha de aprobación',
        (string)$datos['fecha_aprobacion'],
        'Responsable que autoriza',
        (string)$datos['responsable_autoriza'],
        $aprobacionPagina,
        'Cantidad autorizada',
        $colors
    );

    // ========================================================
    // 9. OBSERVACIONES Y FIRMAS
    // ========================================================

    if ($pagina === $totalPaginas - 1) {

        $yFinal = $finAprobacion + 5;

        // Observaciones

        setFill($pdf, $colorMuyClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFinal,
            $ancho,
            13,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 3,
            $yFinal + 2
        );

        $pdf->Cell(
            28,
            5,
            pdfText('OBSERVACIONES:'),
            0,
            0,
            'L'
        );

        setTextColor($pdf, $colorTexto);

        $pdf->SetFont('Arial', '', 7.5);

        $pdf->SetXY(
            $x + 32,
            $yFinal + 2
        );

        $pdf->Cell(
            $ancho - 36,
            5,
            fitText(
                $pdf,
                (string)($datos['observaciones'] ?? 'Sin observaciones.'),
                $ancho - 39
            ),
            0,
            0,
            'L'
        );

        // Aviso de comprobante digital

        $yDigital = $yFinal + 16;

        setFill($pdf, $colorClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yDigital,
            $ancho,
            9,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 2,
            $yDigital + 1.5
        );

        $pdf->Cell(
            $ancho - 4,
            6,
            pdfText(
                'COMPROBANTE DIGITAL - Generado por el sistema ATR. No requiere firma autógrafa para su emisión.'
            ),
            0,
            0,
            'C'
        );

        // Área opcional de firmas

        $yFirma = $yDigital + 12;

        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFirma,
            $ancho,
            17
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY(
            $x + 2,
            $yFirma + 1
        );

        $pdf->Cell(
            $ancho - 4,
            4,
            pdfText(
                'Espacio opcional para firma autógrafa, únicamente cuando sea requerido.'
            ),
            0,
            0,
            'C'
        );

        // Líneas de firma

        $pdf->Line(
            $x + 20,
            $yFirma + 13,
            $x + 82,
            $yFirma + 13
        );

        $pdf->Line(
            $x + $ancho - 82,
            $yFirma + 13,
            $x + $ancho - 20,
            $yFirma + 13
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', '', 6.5);

        $pdf->SetXY(
            $x + 20,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Unidad solicitante'),
            0,
            0,
            'C'
        );

        $pdf->SetXY(
            $x + $ancho - 82,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Almacén'),
            0,
            0,
            'C'
        );

    }

}

// ============================================================
// 10. SALIDA DEL PDF
// ============================================================

$nombreArchivo = 'Comprobante_' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '_',
        $datos['folio']
    ) .
    '.pdf';

// I = mostrar en navegador
// D = forzar descarga

$pdf->Output('I', $nombreArchivo);

exit;SESSION['nombre'] ?? 'Personal autorizado');

$datos = [
    'folio'                => (string)($envio['folio'] ?? ('ENV-' . $envioId)),
    'unidad'               => (string)($envio['unidad_destino'] ?? 'Unidad no especificada'),
    'fecha_solicitud'      => $fechaFmt,
    'responsable_solicita' => (string)$responsableEnvio,
    'fecha_aprobacion'     => $fechaFmt,
    'responsable_autoriza' => (string)(<?php

declare(strict_types=1);

// ============================================================
// 1. CONFIGURACIÓN Y DEPENDENCIAS
// ============================================================

// El archivo está en BACK/public/reportes.
// middleware, config y vendor están directamente en BACK.

require_once dirname(__DIR__, 2) . '/middleware/auth.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/folios_helper.php';

$db = $conexion;

// Composer
$autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'No se encontró vendor/autoload.php.'
    );
}

require_once $autoload;

use setasign\Fpdi\Fpdi;

// Plantilla institucional
$plantilla = dirname(__DIR__) . '/plantilla/FORMATO ATR.pdf';

if (!is_file($plantilla)) {
    throw new RuntimeException(
        'No se encontró la plantilla: ' . $plantilla
    );
}

// ============================================================
// 2. DATOS DEL COMPROBANTE
// ============================================================

// IMPORTANTE:
// Estos datos son de ejemplo.
// Todavía no están conectados con las tablas de PostgreSQL.

$datos = [

    'folio' => 'ATR-2026-000145',

    'unidad' => 'Unidad de Imagenología – Chiapa de Corzo',

    'fecha_solicitud' => '25/12/2026',

    'responsable_solicita' => 'Dr. Eduardo Mendoza Pérez',

    'fecha_aprobacion' => '26/12/2026',

    'responsable_autoriza' => 'Ing. Luis A. García González',

    'solicitud' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '10',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '100',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'aprobacion' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '8',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '50',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'observaciones' =>
        'Se autoriza cantidad parcial de guantes de exploración por disponibilidad en almacén.',

];

// ============================================================
// 3. CONFIGURACIÓN DEL PDF
// ============================================================

if (empty($datos['folio']) || empty($datos['unidad'])) {
    throw new InvalidArgumentException(
        'El folio y el nombre de la unidad son obligatorios.'
    );
}

$pdf = new Fpdi('P', 'mm');

$pdf->SetAutoPageBreak(false);
$pdf->SetMargins(10, 10, 10);

$pdf->setSourceFile($plantilla);

$paginaPlantilla = $pdf->importPage(1);

$tamano = $pdf->getTemplateSize($paginaPlantilla);

$W = $tamano['width'];
$H = $tamano['height'];

// Paleta institucional ATR

$colorTurquesa = [8, 127, 137];
$colorTurquesaOscuro = [5, 103, 112];
$colorClaro = [225, 243, 244];
$colorMuyClaro = [242, 249, 249];
$colorTexto = [35, 48, 55];
$colorBorde = [119, 177, 181];
$colorGris = [95, 109, 114];
$blanco = [255, 255, 255];

// ============================================================
// 4. FUNCIONES AUXILIARES
// ============================================================

function pdfText(string $value): string
{
    $converted = iconv(
        'UTF-8',
        'Windows-1252//TRANSLIT',
        $value
    );

    return $converted !== false ? $converted : $value;
}

function setFill(Fpdi $pdf, array $rgb): void
{
    $pdf->SetFillColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setTextColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetTextColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setDrawColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetDrawColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function fitText(
    Fpdi $pdf,
    string $text,
    float $maxWidth
): string {

    $text = pdfText($text);

    if ($pdf->GetStringWidth($text) <= $maxWidth) {
        return $text;
    }

    $suffix = '...';

    while (
        $text !== '' &&
        $pdf->GetStringWidth($text . $suffix) > $maxWidth
    ) {
        $text = substr($text, 0, -1);
    }

    return rtrim($text) . $suffix;
}

// Agregar plantilla como fondo

function addTemplatePage(
    Fpdi $pdf,
    string|int $templateId,
    float $w,
    float $h
): void {

    $pdf->AddPage('P', [$w, $h]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $w,
        $h
    );
}

// ============================================================
// 5. ENCABEZADO DEL COMPROBANTE
// ============================================================

function drawDocumentHeader(
    Fpdi $pdf,
    float $w,
    array $datos,
    array $turquesa,
    array $claro,
    array $texto,
    array $borde,
    array $blanco
): float {

    $m = 11;
    $usable = $w - ($m * 2);

    // Título

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 13);

    $pdf->SetXY($m, 34);

    $pdf->Cell(
        $usable,
        8,
        pdfText('COMPROBANTE DE SOLICITUD Y AUTORIZACIÓN DE INSUMOS'),
        0,
        1,
        'C'
    );

    // Folio destacado

    setFill($pdf, $turquesa);
    setDrawColor($pdf, $turquesa);

    $pdf->Rect(
        $m + 42,
        44,
        $usable - 84,
        11,
        'F'
    );

    setTextColor($pdf, $blanco);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 44, 46);

    $pdf->Cell(
        25,
        7,
        'FOLIO:',
        0,
        0,
        'C'
    );

    setFill($pdf, $claro);

    $pdf->Rect(
        $m + 70,
        44,
        $usable - 112,
        11,
        'F'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetXY($m + 71, 46);

    $pdf->Cell(
        $usable - 114,
        7,
        fitText(
            $pdf,
            (string)$datos['folio'],
            $usable - 118
        ),
        0,
        0,
        'C'
    );

    // Unidad solicitante

    setFill($pdf, $claro);
    setDrawColor($pdf, $borde);

    $pdf->Rect(
        $m,
        59,
        $usable,
        12,
        'DF'
    );

    setTextColor($pdf, $turquesa);

    $pdf->SetFont('Arial', 'B', 8);

    $pdf->SetXY($m + 3, 60);

    $pdf->Cell(
        36,
        4,
        pdfText('UNIDAD SOLICITANTE'),
        0,
        0,
        'L'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 40, 60);

    $pdf->Cell(
        $usable - 44,
        8,
        fitText(
            $pdf,
            (string)$datos['unidad'],
            $usable - 50
        ),
        0,
        0,
        'L'
    );

    return 76.0;
}

// ============================================================
// 6. DIBUJAR SECCIONES Y TABLAS
// ============================================================

function drawSection(
    Fpdi $pdf,
    float $x,
    float $y,
    float $w,
    string $title,
    string $dateLabel,
    string $date,
    string $responsibleLabel,
    string $responsible,
    array $rows,
    string $quantityHeader,
    array $colors
): float {

    $hTitle = 9;
    $hMeta = 12;
    $hHeader = 8;
    $hRow = 7.5;

    // Barra de sección

    setFill($pdf, $colors['turquesa']);

    $pdf->Rect(
        $x,
        $y,
        $w,
        $hTitle,
        'F'
    );

    setTextColor($pdf, $colors['blanco']);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($x + 3, $y + 1);

    $pdf->Cell(
        $w - 6,
        7,
        pdfText($title),
        0,
        0,
        'L'
    );

    // Fecha y responsable

    $metaY = $y + $hTitle;

    setFill($pdf, $colors['muyClaro']);
    setDrawColor($pdf, $colors['borde']);

    $pdf->Rect(
        $x,
        $metaY,
        $w,
        $hMeta,
        'DF'
    );

    $half = $w / 2;

    $pdf->Line(
        $x + $half,
        $metaY + 1.5,
        $x + $half,
        $metaY + $hMeta - 1.5
    );

    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.5);

    $pdf->SetXY(
        $x + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($dateLabel . ': ' . $date),
        0,
        0,
        'L'
    );

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($responsibleLabel . ':'),
        0,
        0,
        'L'
    );

    $pdf->SetFont('Arial', '', 7.5);

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 5.2
    );

    $pdf->Cell(
        $half - 6,
        5,
        fitText(
            $pdf,
            $responsible,
            $half - 10
        ),
        0,
        0,
        'L'
    );

    // Tabla

    $tableY = $metaY + $hMeta;

    $cols = [
        10,
        $w * 0.39,
        $w * 0.19,
        $w - 10 - ($w * 0.39) - ($w * 0.19)
    ];

    $headers = [
        'No.',
        'Insumo solicitado',
        $quantityHeader,
        'Presentación / observación'
    ];

    setFill($pdf, $colors['claro']);
    setDrawColor($pdf, $colors['borde']);
    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.2);

    $cx = $x;

    foreach ($headers as $i => $header) {

        $pdf->Rect(
            $cx,
            $tableY,
            $cols[$i],
            $hHeader,
            'DF'
        );

        $pdf->SetXY(
            $cx + 0.7,
            $tableY + 1
        );

        $pdf->Cell(
            $cols[$i] - 1.4,
            6,
            pdfText($header),
            0,
            0,
            'C'
        );

        $cx += $cols[$i];
    }

    // Filas de insumos

    $rowY = $tableY + $hHeader;

    $pdf->SetFont('Arial', '', 7.5);

    foreach ($rows as $index => $row) {

        $values = [

            (string)($index + 1),

            (string)($row['insumo'] ?? ''),

            (string)($row['cantidad'] ?? ''),

            (string)($row['presentacion'] ?? ''),

        ];

        $cx = $x;

        foreach ($values as $i => $value) {

            setFill($pdf, $colors['blanco']);
            setDrawColor($pdf, $colors['borde']);

            $pdf->Rect(
                $cx,
                $rowY,
                $cols[$i],
                $hRow,
                'DF'
            );

            setTextColor($pdf, $colors['texto']);

            $pdf->SetXY(
                $cx + 1.2,
                $rowY + 1.2
            );

            $pdf->Cell(
                $cols[$i] - 2.4,
                5,
                fitText(
                    $pdf,
                    $value,
                    $cols[$i] - 3.5
                ),
                0,
                0,
                ($i === 1 || $i === 3) ? 'L' : 'C'
            );

            $cx += $cols[$i];
        }

        $rowY += $hRow;
    }

    return $rowY;
}

// ============================================================
// 7. CONFIGURACIÓN DE PAGINACIÓN
// ============================================================

$filasPorPagina = 4;

$solicitudes = array_values($datos['solicitud']);

$aprobaciones = array_values($datos['aprobacion']);

$totalFilas = max(
    count($solicitudes),
    count($aprobaciones),
    1
);

$totalPaginas = (int)ceil(
    $totalFilas / $filasPorPagina
);

$colors = [

    'turquesa' => $colorTurquesa,

    'claro' => $colorClaro,

    'muyClaro' => $colorMuyClaro,

    'texto' => $colorTexto,

    'borde' => $colorBorde,

    'blanco' => $blanco,

];

// ============================================================
// 8. GENERAR PÁGINAS DEL COMPROBANTE
// ============================================================

for (
    $pagina = 0;
    $pagina < $totalPaginas;
    $pagina++
) {

    addTemplatePage(
        $pdf,
        $paginaPlantilla,
        $W,
        $H
    );

    $inicio = $pagina * $filasPorPagina;

    $solicitudPagina = array_slice(
        $solicitudes,
        $inicio,
        $filasPorPagina
    );

    $aprobacionPagina = array_slice(
        $aprobaciones,
        $inicio,
        $filasPorPagina
    );

    $y = drawDocumentHeader(
        $pdf,
        $W,
        $datos,
        $colorTurquesa,
        $colorClaro,
        $colorTexto,
        $colorBorde,
        $blanco
    );

    // Número de página

    if ($totalPaginas > 1) {

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY($W - 48, 72);

        $pdf->Cell(
            36,
            3,
            pdfText(
                'Página ' . ($pagina + 1) . ' de ' . $totalPaginas
            ),
            0,
            0,
            'R'
        );
    }

    $x = 11;

    $ancho = $W - 22;

    // Solicitud de insumos

    $finSolicitud = drawSection(
        $pdf,
        $x,
        $y,
        $ancho,
        'SOLICITUD DE INSUMOS - UNIDAD',
        'Fecha de solicitud',
        (string)$datos['fecha_solicitud'],
        'Unidad / responsable que solicita',
        (string)$datos['responsable_solicita'],
        $solicitudPagina,
        'Cantidad solicitada',
        $colors
    );

    // Autorización de almacén

    $yAprobacion = $finSolicitud + 5;

    $finAprobacion = drawSection(
        $pdf,
        $x,
        $yAprobacion,
        $ancho,
        'AUTORIZACIÓN DE INSUMOS - ALMACÉN',
        'Fecha de aprobación',
        (string)$datos['fecha_aprobacion'],
        'Responsable que autoriza',
        (string)$datos['responsable_autoriza'],
        $aprobacionPagina,
        'Cantidad autorizada',
        $colors
    );

    // ========================================================
    // 9. OBSERVACIONES Y FIRMAS
    // ========================================================

    if ($pagina === $totalPaginas - 1) {

        $yFinal = $finAprobacion + 5;

        // Observaciones

        setFill($pdf, $colorMuyClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFinal,
            $ancho,
            13,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 3,
            $yFinal + 2
        );

        $pdf->Cell(
            28,
            5,
            pdfText('OBSERVACIONES:'),
            0,
            0,
            'L'
        );

        setTextColor($pdf, $colorTexto);

        $pdf->SetFont('Arial', '', 7.5);

        $pdf->SetXY(
            $x + 32,
            $yFinal + 2
        );

        $pdf->Cell(
            $ancho - 36,
            5,
            fitText(
                $pdf,
                (string)($datos['observaciones'] ?? 'Sin observaciones.'),
                $ancho - 39
            ),
            0,
            0,
            'L'
        );

        // Aviso de comprobante digital

        $yDigital = $yFinal + 16;

        setFill($pdf, $colorClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yDigital,
            $ancho,
            9,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 2,
            $yDigital + 1.5
        );

        $pdf->Cell(
            $ancho - 4,
            6,
            pdfText(
                'COMPROBANTE DIGITAL - Generado por el sistema ATR. No requiere firma autógrafa para su emisión.'
            ),
            0,
            0,
            'C'
        );

        // Área opcional de firmas

        $yFirma = $yDigital + 12;

        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFirma,
            $ancho,
            17
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY(
            $x + 2,
            $yFirma + 1
        );

        $pdf->Cell(
            $ancho - 4,
            4,
            pdfText(
                'Espacio opcional para firma autógrafa, únicamente cuando sea requerido.'
            ),
            0,
            0,
            'C'
        );

        // Líneas de firma

        $pdf->Line(
            $x + 20,
            $yFirma + 13,
            $x + 82,
            $yFirma + 13
        );

        $pdf->Line(
            $x + $ancho - 82,
            $yFirma + 13,
            $x + $ancho - 20,
            $yFirma + 13
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', '', 6.5);

        $pdf->SetXY(
            $x + 20,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Unidad solicitante'),
            0,
            0,
            'C'
        );

        $pdf->SetXY(
            $x + $ancho - 82,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Almacén'),
            0,
            0,
            'C'
        );

    }

}

// ============================================================
// 10. SALIDA DEL PDF
// ============================================================

$nombreArchivo = 'Comprobante_' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '_',
        $datos['folio']
    ) .
    '.pdf';

// I = mostrar en navegador
// D = forzar descarga

$pdf->Output('I', $nombreArchivo);

exit;SESSION['usuario']['nombre'] ?? <?php

declare(strict_types=1);

// ============================================================
// 1. CONFIGURACIÓN Y DEPENDENCIAS
// ============================================================

// El archivo está en BACK/public/reportes.
// middleware, config y vendor están directamente en BACK.

require_once dirname(__DIR__, 2) . '/middleware/auth.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/folios_helper.php';

$db = $conexion;

// Composer
$autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'No se encontró vendor/autoload.php.'
    );
}

require_once $autoload;

use setasign\Fpdi\Fpdi;

// Plantilla institucional
$plantilla = dirname(__DIR__) . '/plantilla/FORMATO ATR.pdf';

if (!is_file($plantilla)) {
    throw new RuntimeException(
        'No se encontró la plantilla: ' . $plantilla
    );
}

// ============================================================
// 2. DATOS DEL COMPROBANTE
// ============================================================

// IMPORTANTE:
// Estos datos son de ejemplo.
// Todavía no están conectados con las tablas de PostgreSQL.

$datos = [

    'folio' => 'ATR-2026-000145',

    'unidad' => 'Unidad de Imagenología – Chiapa de Corzo',

    'fecha_solicitud' => '25/12/2026',

    'responsable_solicita' => 'Dr. Eduardo Mendoza Pérez',

    'fecha_aprobacion' => '26/12/2026',

    'responsable_autoriza' => 'Ing. Luis A. García González',

    'solicitud' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '10',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '100',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'aprobacion' => [

        [
            'insumo' => 'Medio de contraste',
            'cantidad' => '8',
            'presentacion' => 'Frasco de 100 ml',
        ],

        [
            'insumo' => 'Jeringa',
            'cantidad' => '200',
            'presentacion' => '10 ml',
        ],

        [
            'insumo' => 'Guante de exploración',
            'cantidad' => '50',
            'presentacion' => 'Talla M',
        ],

        [
            'insumo' => 'Solución salina',
            'cantidad' => '20',
            'presentacion' => 'Frasco de 500 ml',
        ],

    ],

    'observaciones' =>
        'Se autoriza cantidad parcial de guantes de exploración por disponibilidad en almacén.',

];

// ============================================================
// 3. CONFIGURACIÓN DEL PDF
// ============================================================

if (empty($datos['folio']) || empty($datos['unidad'])) {
    throw new InvalidArgumentException(
        'El folio y el nombre de la unidad son obligatorios.'
    );
}

$pdf = new Fpdi('P', 'mm');

$pdf->SetAutoPageBreak(false);
$pdf->SetMargins(10, 10, 10);

$pdf->setSourceFile($plantilla);

$paginaPlantilla = $pdf->importPage(1);

$tamano = $pdf->getTemplateSize($paginaPlantilla);

$W = $tamano['width'];
$H = $tamano['height'];

// Paleta institucional ATR

$colorTurquesa = [8, 127, 137];
$colorTurquesaOscuro = [5, 103, 112];
$colorClaro = [225, 243, 244];
$colorMuyClaro = [242, 249, 249];
$colorTexto = [35, 48, 55];
$colorBorde = [119, 177, 181];
$colorGris = [95, 109, 114];
$blanco = [255, 255, 255];

// ============================================================
// 4. FUNCIONES AUXILIARES
// ============================================================

function pdfText(string $value): string
{
    $converted = iconv(
        'UTF-8',
        'Windows-1252//TRANSLIT',
        $value
    );

    return $converted !== false ? $converted : $value;
}

function setFill(Fpdi $pdf, array $rgb): void
{
    $pdf->SetFillColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setTextColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetTextColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setDrawColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetDrawColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function fitText(
    Fpdi $pdf,
    string $text,
    float $maxWidth
): string {

    $text = pdfText($text);

    if ($pdf->GetStringWidth($text) <= $maxWidth) {
        return $text;
    }

    $suffix = '...';

    while (
        $text !== '' &&
        $pdf->GetStringWidth($text . $suffix) > $maxWidth
    ) {
        $text = substr($text, 0, -1);
    }

    return rtrim($text) . $suffix;
}

// Agregar plantilla como fondo

function addTemplatePage(
    Fpdi $pdf,
    string|int $templateId,
    float $w,
    float $h
): void {

    $pdf->AddPage('P', [$w, $h]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $w,
        $h
    );
}

// ============================================================
// 5. ENCABEZADO DEL COMPROBANTE
// ============================================================

function drawDocumentHeader(
    Fpdi $pdf,
    float $w,
    array $datos,
    array $turquesa,
    array $claro,
    array $texto,
    array $borde,
    array $blanco
): float {

    $m = 11;
    $usable = $w - ($m * 2);

    // Título

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 13);

    $pdf->SetXY($m, 34);

    $pdf->Cell(
        $usable,
        8,
        pdfText('COMPROBANTE DE SOLICITUD Y AUTORIZACIÓN DE INSUMOS'),
        0,
        1,
        'C'
    );

    // Folio destacado

    setFill($pdf, $turquesa);
    setDrawColor($pdf, $turquesa);

    $pdf->Rect(
        $m + 42,
        44,
        $usable - 84,
        11,
        'F'
    );

    setTextColor($pdf, $blanco);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 44, 46);

    $pdf->Cell(
        25,
        7,
        'FOLIO:',
        0,
        0,
        'C'
    );

    setFill($pdf, $claro);

    $pdf->Rect(
        $m + 70,
        44,
        $usable - 112,
        11,
        'F'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetXY($m + 71, 46);

    $pdf->Cell(
        $usable - 114,
        7,
        fitText(
            $pdf,
            (string)$datos['folio'],
            $usable - 118
        ),
        0,
        0,
        'C'
    );

    // Unidad solicitante

    setFill($pdf, $claro);
    setDrawColor($pdf, $borde);

    $pdf->Rect(
        $m,
        59,
        $usable,
        12,
        'DF'
    );

    setTextColor($pdf, $turquesa);

    $pdf->SetFont('Arial', 'B', 8);

    $pdf->SetXY($m + 3, 60);

    $pdf->Cell(
        36,
        4,
        pdfText('UNIDAD SOLICITANTE'),
        0,
        0,
        'L'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 40, 60);

    $pdf->Cell(
        $usable - 44,
        8,
        fitText(
            $pdf,
            (string)$datos['unidad'],
            $usable - 50
        ),
        0,
        0,
        'L'
    );

    return 76.0;
}

// ============================================================
// 6. DIBUJAR SECCIONES Y TABLAS
// ============================================================

function drawSection(
    Fpdi $pdf,
    float $x,
    float $y,
    float $w,
    string $title,
    string $dateLabel,
    string $date,
    string $responsibleLabel,
    string $responsible,
    array $rows,
    string $quantityHeader,
    array $colors
): float {

    $hTitle = 9;
    $hMeta = 12;
    $hHeader = 8;
    $hRow = 7.5;

    // Barra de sección

    setFill($pdf, $colors['turquesa']);

    $pdf->Rect(
        $x,
        $y,
        $w,
        $hTitle,
        'F'
    );

    setTextColor($pdf, $colors['blanco']);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($x + 3, $y + 1);

    $pdf->Cell(
        $w - 6,
        7,
        pdfText($title),
        0,
        0,
        'L'
    );

    // Fecha y responsable

    $metaY = $y + $hTitle;

    setFill($pdf, $colors['muyClaro']);
    setDrawColor($pdf, $colors['borde']);

    $pdf->Rect(
        $x,
        $metaY,
        $w,
        $hMeta,
        'DF'
    );

    $half = $w / 2;

    $pdf->Line(
        $x + $half,
        $metaY + 1.5,
        $x + $half,
        $metaY + $hMeta - 1.5
    );

    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.5);

    $pdf->SetXY(
        $x + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($dateLabel . ': ' . $date),
        0,
        0,
        'L'
    );

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($responsibleLabel . ':'),
        0,
        0,
        'L'
    );

    $pdf->SetFont('Arial', '', 7.5);

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 5.2
    );

    $pdf->Cell(
        $half - 6,
        5,
        fitText(
            $pdf,
            $responsible,
            $half - 10
        ),
        0,
        0,
        'L'
    );

    // Tabla

    $tableY = $metaY + $hMeta;

    $cols = [
        10,
        $w * 0.39,
        $w * 0.19,
        $w - 10 - ($w * 0.39) - ($w * 0.19)
    ];

    $headers = [
        'No.',
        'Insumo solicitado',
        $quantityHeader,
        'Presentación / observación'
    ];

    setFill($pdf, $colors['claro']);
    setDrawColor($pdf, $colors['borde']);
    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.2);

    $cx = $x;

    foreach ($headers as $i => $header) {

        $pdf->Rect(
            $cx,
            $tableY,
            $cols[$i],
            $hHeader,
            'DF'
        );

        $pdf->SetXY(
            $cx + 0.7,
            $tableY + 1
        );

        $pdf->Cell(
            $cols[$i] - 1.4,
            6,
            pdfText($header),
            0,
            0,
            'C'
        );

        $cx += $cols[$i];
    }

    // Filas de insumos

    $rowY = $tableY + $hHeader;

    $pdf->SetFont('Arial', '', 7.5);

    foreach ($rows as $index => $row) {

        $values = [

            (string)($index + 1),

            (string)($row['insumo'] ?? ''),

            (string)($row['cantidad'] ?? ''),

            (string)($row['presentacion'] ?? ''),

        ];

        $cx = $x;

        foreach ($values as $i => $value) {

            setFill($pdf, $colors['blanco']);
            setDrawColor($pdf, $colors['borde']);

            $pdf->Rect(
                $cx,
                $rowY,
                $cols[$i],
                $hRow,
                'DF'
            );

            setTextColor($pdf, $colors['texto']);

            $pdf->SetXY(
                $cx + 1.2,
                $rowY + 1.2
            );

            $pdf->Cell(
                $cols[$i] - 2.4,
                5,
                fitText(
                    $pdf,
                    $value,
                    $cols[$i] - 3.5
                ),
                0,
                0,
                ($i === 1 || $i === 3) ? 'L' : 'C'
            );

            $cx += $cols[$i];
        }

        $rowY += $hRow;
    }

    return $rowY;
}

// ============================================================
// 7. CONFIGURACIÓN DE PAGINACIÓN
// ============================================================

$filasPorPagina = 4;

$solicitudes = array_values($datos['solicitud']);

$aprobaciones = array_values($datos['aprobacion']);

$totalFilas = max(
    count($solicitudes),
    count($aprobaciones),
    1
);

$totalPaginas = (int)ceil(
    $totalFilas / $filasPorPagina
);

$colors = [

    'turquesa' => $colorTurquesa,

    'claro' => $colorClaro,

    'muyClaro' => $colorMuyClaro,

    'texto' => $colorTexto,

    'borde' => $colorBorde,

    'blanco' => $blanco,

];

// ============================================================
// 8. GENERAR PÁGINAS DEL COMPROBANTE
// ============================================================

for (
    $pagina = 0;
    $pagina < $totalPaginas;
    $pagina++
) {

    addTemplatePage(
        $pdf,
        $paginaPlantilla,
        $W,
        $H
    );

    $inicio = $pagina * $filasPorPagina;

    $solicitudPagina = array_slice(
        $solicitudes,
        $inicio,
        $filasPorPagina
    );

    $aprobacionPagina = array_slice(
        $aprobaciones,
        $inicio,
        $filasPorPagina
    );

    $y = drawDocumentHeader(
        $pdf,
        $W,
        $datos,
        $colorTurquesa,
        $colorClaro,
        $colorTexto,
        $colorBorde,
        $blanco
    );

    // Número de página

    if ($totalPaginas > 1) {

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY($W - 48, 72);

        $pdf->Cell(
            36,
            3,
            pdfText(
                'Página ' . ($pagina + 1) . ' de ' . $totalPaginas
            ),
            0,
            0,
            'R'
        );
    }

    $x = 11;

    $ancho = $W - 22;

    // Solicitud de insumos

    $finSolicitud = drawSection(
        $pdf,
        $x,
        $y,
        $ancho,
        'SOLICITUD DE INSUMOS - UNIDAD',
        'Fecha de solicitud',
        (string)$datos['fecha_solicitud'],
        'Unidad / responsable que solicita',
        (string)$datos['responsable_solicita'],
        $solicitudPagina,
        'Cantidad solicitada',
        $colors
    );

    // Autorización de almacén

    $yAprobacion = $finSolicitud + 5;

    $finAprobacion = drawSection(
        $pdf,
        $x,
        $yAprobacion,
        $ancho,
        'AUTORIZACIÓN DE INSUMOS - ALMACÉN',
        'Fecha de aprobación',
        (string)$datos['fecha_aprobacion'],
        'Responsable que autoriza',
        (string)$datos['responsable_autoriza'],
        $aprobacionPagina,
        'Cantidad autorizada',
        $colors
    );

    // ========================================================
    // 9. OBSERVACIONES Y FIRMAS
    // ========================================================

    if ($pagina === $totalPaginas - 1) {

        $yFinal = $finAprobacion + 5;

        // Observaciones

        setFill($pdf, $colorMuyClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFinal,
            $ancho,
            13,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 3,
            $yFinal + 2
        );

        $pdf->Cell(
            28,
            5,
            pdfText('OBSERVACIONES:'),
            0,
            0,
            'L'
        );

        setTextColor($pdf, $colorTexto);

        $pdf->SetFont('Arial', '', 7.5);

        $pdf->SetXY(
            $x + 32,
            $yFinal + 2
        );

        $pdf->Cell(
            $ancho - 36,
            5,
            fitText(
                $pdf,
                (string)($datos['observaciones'] ?? 'Sin observaciones.'),
                $ancho - 39
            ),
            0,
            0,
            'L'
        );

        // Aviso de comprobante digital

        $yDigital = $yFinal + 16;

        setFill($pdf, $colorClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yDigital,
            $ancho,
            9,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 2,
            $yDigital + 1.5
        );

        $pdf->Cell(
            $ancho - 4,
            6,
            pdfText(
                'COMPROBANTE DIGITAL - Generado por el sistema ATR. No requiere firma autógrafa para su emisión.'
            ),
            0,
            0,
            'C'
        );

        // Área opcional de firmas

        $yFirma = $yDigital + 12;

        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFirma,
            $ancho,
            17
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY(
            $x + 2,
            $yFirma + 1
        );

        $pdf->Cell(
            $ancho - 4,
            4,
            pdfText(
                'Espacio opcional para firma autógrafa, únicamente cuando sea requerido.'
            ),
            0,
            0,
            'C'
        );

        // Líneas de firma

        $pdf->Line(
            $x + 20,
            $yFirma + 13,
            $x + 82,
            $yFirma + 13
        );

        $pdf->Line(
            $x + $ancho - 82,
            $yFirma + 13,
            $x + $ancho - 20,
            $yFirma + 13
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', '', 6.5);

        $pdf->SetXY(
            $x + 20,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Unidad solicitante'),
            0,
            0,
            'C'
        );

        $pdf->SetXY(
            $x + $ancho - 82,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Almacén'),
            0,
            0,
            'C'
        );

    }

}

// ============================================================
// 10. SALIDA DEL PDF
// ============================================================

$nombreArchivo = 'Comprobante_' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '_',
        $datos['folio']
    ) .
    '.pdf';

// I = mostrar en navegador
// D = forzar descarga

$pdf->Output('I', $nombreArchivo);

exit;SESSION['nombre'] ?? 'Almacén Central'),
    'solicitud'            => $items,
    'aprobacion'           => $items,
    'observaciones'        => (string)($envio['observaciones'] ?? ''),
];
// ============================================================
// 3. CONFIGURACIÓN DEL PDF
// ============================================================

if (empty($datos['folio']) || empty($datos['unidad'])) {
    throw new InvalidArgumentException(
        'El folio y el nombre de la unidad son obligatorios.'
    );
}

$pdf = new Fpdi('P', 'mm');

$pdf->SetAutoPageBreak(false);
$pdf->SetMargins(10, 10, 10);

$pdf->setSourceFile($plantilla);

$paginaPlantilla = $pdf->importPage(1);

$tamano = $pdf->getTemplateSize($paginaPlantilla);

$W = $tamano['width'];
$H = $tamano['height'];

// Paleta institucional ATR

$colorTurquesa = [8, 127, 137];
$colorTurquesaOscuro = [5, 103, 112];
$colorClaro = [225, 243, 244];
$colorMuyClaro = [242, 249, 249];
$colorTexto = [35, 48, 55];
$colorBorde = [119, 177, 181];
$colorGris = [95, 109, 114];
$blanco = [255, 255, 255];

// ============================================================
// 4. FUNCIONES AUXILIARES
// ============================================================

function pdfText(string $value): string
{
    $converted = iconv(
        'UTF-8',
        'Windows-1252//TRANSLIT',
        $value
    );

    return $converted !== false ? $converted : $value;
}

function setFill(Fpdi $pdf, array $rgb): void
{
    $pdf->SetFillColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setTextColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetTextColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function setDrawColor(Fpdi $pdf, array $rgb): void
{
    $pdf->SetDrawColor(
        $rgb[0],
        $rgb[1],
        $rgb[2]
    );
}

function fitText(
    Fpdi $pdf,
    string $text,
    float $maxWidth
): string {

    $text = pdfText($text);

    if ($pdf->GetStringWidth($text) <= $maxWidth) {
        return $text;
    }

    $suffix = '...';

    while (
        $text !== '' &&
        $pdf->GetStringWidth($text . $suffix) > $maxWidth
    ) {
        $text = substr($text, 0, -1);
    }

    return rtrim($text) . $suffix;
}

// Agregar plantilla como fondo

function addTemplatePage(
    Fpdi $pdf,
    string|int $templateId,
    float $w,
    float $h
): void {

    $pdf->AddPage('P', [$w, $h]);

    $pdf->useTemplate(
        $templateId,
        0,
        0,
        $w,
        $h
    );
}

// ============================================================
// 5. ENCABEZADO DEL COMPROBANTE
// ============================================================

function drawDocumentHeader(
    Fpdi $pdf,
    float $w,
    array $datos,
    array $turquesa,
    array $claro,
    array $texto,
    array $borde,
    array $blanco
): float {

    $m = 11;
    $usable = $w - ($m * 2);

    // Título

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 13);

    $pdf->SetXY($m, 34);

    $pdf->Cell(
        $usable,
        8,
        pdfText('COMPROBANTE DE SOLICITUD Y AUTORIZACIÓN DE INSUMOS'),
        0,
        1,
        'C'
    );

    // Folio destacado

    setFill($pdf, $turquesa);
    setDrawColor($pdf, $turquesa);

    $pdf->Rect(
        $m + 42,
        44,
        $usable - 84,
        11,
        'F'
    );

    setTextColor($pdf, $blanco);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 44, 46);

    $pdf->Cell(
        25,
        7,
        'FOLIO:',
        0,
        0,
        'C'
    );

    setFill($pdf, $claro);

    $pdf->Rect(
        $m + 70,
        44,
        $usable - 112,
        11,
        'F'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 11);

    $pdf->SetXY($m + 71, 46);

    $pdf->Cell(
        $usable - 114,
        7,
        fitText(
            $pdf,
            (string)$datos['folio'],
            $usable - 118
        ),
        0,
        0,
        'C'
    );

    // Unidad solicitante

    setFill($pdf, $claro);
    setDrawColor($pdf, $borde);

    $pdf->Rect(
        $m,
        59,
        $usable,
        12,
        'DF'
    );

    setTextColor($pdf, $turquesa);

    $pdf->SetFont('Arial', 'B', 8);

    $pdf->SetXY($m + 3, 60);

    $pdf->Cell(
        36,
        4,
        pdfText('UNIDAD SOLICITANTE'),
        0,
        0,
        'L'
    );

    setTextColor($pdf, $texto);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($m + 40, 60);

    $pdf->Cell(
        $usable - 44,
        8,
        fitText(
            $pdf,
            (string)$datos['unidad'],
            $usable - 50
        ),
        0,
        0,
        'L'
    );

    return 76.0;
}

// ============================================================
// 6. DIBUJAR SECCIONES Y TABLAS
// ============================================================

function drawSection(
    Fpdi $pdf,
    float $x,
    float $y,
    float $w,
    string $title,
    string $dateLabel,
    string $date,
    string $responsibleLabel,
    string $responsible,
    array $rows,
    string $quantityHeader,
    array $colors
): float {

    $hTitle = 9;
    $hMeta = 12;
    $hHeader = 8;
    $hRow = 7.5;

    // Barra de sección

    setFill($pdf, $colors['turquesa']);

    $pdf->Rect(
        $x,
        $y,
        $w,
        $hTitle,
        'F'
    );

    setTextColor($pdf, $colors['blanco']);

    $pdf->SetFont('Arial', 'B', 10);

    $pdf->SetXY($x + 3, $y + 1);

    $pdf->Cell(
        $w - 6,
        7,
        pdfText($title),
        0,
        0,
        'L'
    );

    // Fecha y responsable

    $metaY = $y + $hTitle;

    setFill($pdf, $colors['muyClaro']);
    setDrawColor($pdf, $colors['borde']);

    $pdf->Rect(
        $x,
        $metaY,
        $w,
        $hMeta,
        'DF'
    );

    $half = $w / 2;

    $pdf->Line(
        $x + $half,
        $metaY + 1.5,
        $x + $half,
        $metaY + $hMeta - 1.5
    );

    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.5);

    $pdf->SetXY(
        $x + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($dateLabel . ': ' . $date),
        0,
        0,
        'L'
    );

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 1.2
    );

    $pdf->Cell(
        $half - 6,
        4,
        pdfText($responsibleLabel . ':'),
        0,
        0,
        'L'
    );

    $pdf->SetFont('Arial', '', 7.5);

    $pdf->SetXY(
        $x + $half + 3,
        $metaY + 5.2
    );

    $pdf->Cell(
        $half - 6,
        5,
        fitText(
            $pdf,
            $responsible,
            $half - 10
        ),
        0,
        0,
        'L'
    );

    // Tabla

    $tableY = $metaY + $hMeta;

    $cols = [
        10,
        $w * 0.39,
        $w * 0.19,
        $w - 10 - ($w * 0.39) - ($w * 0.19)
    ];

    $headers = [
        'No.',
        'Insumo solicitado',
        $quantityHeader,
        'Presentación / observación'
    ];

    setFill($pdf, $colors['claro']);
    setDrawColor($pdf, $colors['borde']);
    setTextColor($pdf, $colors['texto']);

    $pdf->SetFont('Arial', 'B', 7.2);

    $cx = $x;

    foreach ($headers as $i => $header) {

        $pdf->Rect(
            $cx,
            $tableY,
            $cols[$i],
            $hHeader,
            'DF'
        );

        $pdf->SetXY(
            $cx + 0.7,
            $tableY + 1
        );

        $pdf->Cell(
            $cols[$i] - 1.4,
            6,
            pdfText($header),
            0,
            0,
            'C'
        );

        $cx += $cols[$i];
    }

    // Filas de insumos

    $rowY = $tableY + $hHeader;

    $pdf->SetFont('Arial', '', 7.5);

    foreach ($rows as $index => $row) {

        $values = [

            (string)($index + 1),

            (string)($row['insumo'] ?? ''),

            (string)($row['cantidad'] ?? ''),

            (string)($row['presentacion'] ?? ''),

        ];

        $cx = $x;

        foreach ($values as $i => $value) {

            setFill($pdf, $colors['blanco']);
            setDrawColor($pdf, $colors['borde']);

            $pdf->Rect(
                $cx,
                $rowY,
                $cols[$i],
                $hRow,
                'DF'
            );

            setTextColor($pdf, $colors['texto']);

            $pdf->SetXY(
                $cx + 1.2,
                $rowY + 1.2
            );

            $pdf->Cell(
                $cols[$i] - 2.4,
                5,
                fitText(
                    $pdf,
                    $value,
                    $cols[$i] - 3.5
                ),
                0,
                0,
                ($i === 1 || $i === 3) ? 'L' : 'C'
            );

            $cx += $cols[$i];
        }

        $rowY += $hRow;
    }

    return $rowY;
}

// ============================================================
// 7. CONFIGURACIÓN DE PAGINACIÓN
// ============================================================

$filasPorPagina = 4;

$solicitudes = array_values($datos['solicitud']);

$aprobaciones = array_values($datos['aprobacion']);

$totalFilas = max(
    count($solicitudes),
    count($aprobaciones),
    1
);

$totalPaginas = (int)ceil(
    $totalFilas / $filasPorPagina
);

$colors = [

    'turquesa' => $colorTurquesa,

    'claro' => $colorClaro,

    'muyClaro' => $colorMuyClaro,

    'texto' => $colorTexto,

    'borde' => $colorBorde,

    'blanco' => $blanco,

];

// ============================================================
// 8. GENERAR PÁGINAS DEL COMPROBANTE
// ============================================================

for (
    $pagina = 0;
    $pagina < $totalPaginas;
    $pagina++
) {

    addTemplatePage(
        $pdf,
        $paginaPlantilla,
        $W,
        $H
    );

    $inicio = $pagina * $filasPorPagina;

    $solicitudPagina = array_slice(
        $solicitudes,
        $inicio,
        $filasPorPagina
    );

    $aprobacionPagina = array_slice(
        $aprobaciones,
        $inicio,
        $filasPorPagina
    );

    $y = drawDocumentHeader(
        $pdf,
        $W,
        $datos,
        $colorTurquesa,
        $colorClaro,
        $colorTexto,
        $colorBorde,
        $blanco
    );

    // Número de página

    if ($totalPaginas > 1) {

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY($W - 48, 72);

        $pdf->Cell(
            36,
            3,
            pdfText(
                'Página ' . ($pagina + 1) . ' de ' . $totalPaginas
            ),
            0,
            0,
            'R'
        );
    }

    $x = 11;

    $ancho = $W - 22;

    // Solicitud de insumos

    $finSolicitud = drawSection(
        $pdf,
        $x,
        $y,
        $ancho,
        'SOLICITUD DE INSUMOS - UNIDAD',
        'Fecha de solicitud',
        (string)$datos['fecha_solicitud'],
        'Unidad / responsable que solicita',
        (string)$datos['responsable_solicita'],
        $solicitudPagina,
        'Cantidad solicitada',
        $colors
    );

    // Autorización de almacén

    $yAprobacion = $finSolicitud + 5;

    $finAprobacion = drawSection(
        $pdf,
        $x,
        $yAprobacion,
        $ancho,
        'AUTORIZACIÓN DE INSUMOS - ALMACÉN',
        'Fecha de aprobación',
        (string)$datos['fecha_aprobacion'],
        'Responsable que autoriza',
        (string)$datos['responsable_autoriza'],
        $aprobacionPagina,
        'Cantidad autorizada',
        $colors
    );

    // ========================================================
    // 9. OBSERVACIONES Y FIRMAS
    // ========================================================

    if ($pagina === $totalPaginas - 1) {

        $yFinal = $finAprobacion + 5;

        // Observaciones

        setFill($pdf, $colorMuyClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFinal,
            $ancho,
            13,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 3,
            $yFinal + 2
        );

        $pdf->Cell(
            28,
            5,
            pdfText('OBSERVACIONES:'),
            0,
            0,
            'L'
        );

        setTextColor($pdf, $colorTexto);

        $pdf->SetFont('Arial', '', 7.5);

        $pdf->SetXY(
            $x + 32,
            $yFinal + 2
        );

        $pdf->Cell(
            $ancho - 36,
            5,
            fitText(
                $pdf,
                (string)($datos['observaciones'] ?? 'Sin observaciones.'),
                $ancho - 39
            ),
            0,
            0,
            'L'
        );

        // Aviso de comprobante digital

        $yDigital = $yFinal + 16;

        setFill($pdf, $colorClaro);
        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yDigital,
            $ancho,
            9,
            'DF'
        );

        setTextColor($pdf, $colorTurquesaOscuro);

        $pdf->SetFont('Arial', 'B', 8);

        $pdf->SetXY(
            $x + 2,
            $yDigital + 1.5
        );

        $pdf->Cell(
            $ancho - 4,
            6,
            pdfText(
                'COMPROBANTE DIGITAL - Generado por el sistema ATR. No requiere firma autógrafa para su emisión.'
            ),
            0,
            0,
            'C'
        );

        // Área opcional de firmas

        $yFirma = $yDigital + 12;

        setDrawColor($pdf, $colorBorde);

        $pdf->Rect(
            $x,
            $yFirma,
            $ancho,
            17
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', 'I', 7);

        $pdf->SetXY(
            $x + 2,
            $yFirma + 1
        );

        $pdf->Cell(
            $ancho - 4,
            4,
            pdfText(
                'Espacio opcional para firma autógrafa, únicamente cuando sea requerido.'
            ),
            0,
            0,
            'C'
        );

        // Líneas de firma

        $pdf->Line(
            $x + 20,
            $yFirma + 13,
            $x + 82,
            $yFirma + 13
        );

        $pdf->Line(
            $x + $ancho - 82,
            $yFirma + 13,
            $x + $ancho - 20,
            $yFirma + 13
        );

        setTextColor($pdf, $colorGris);

        $pdf->SetFont('Arial', '', 6.5);

        $pdf->SetXY(
            $x + 20,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Unidad solicitante'),
            0,
            0,
            'C'
        );

        $pdf->SetXY(
            $x + $ancho - 82,
            $yFirma + 13.2
        );

        $pdf->Cell(
            62,
            3,
            pdfText('Almacén'),
            0,
            0,
            'C'
        );

    }

}

// ============================================================
// 10. SALIDA DEL PDF
// ============================================================

$nombreArchivo = 'Comprobante_' .
    preg_replace(
        '/[^A-Za-z0-9_-]/',
        '_',
        $datos['folio']
    ) .
    '.pdf';

// I = mostrar en navegador
// D = forzar descarga

$pdf->Output('I', $nombreArchivo);

exit;