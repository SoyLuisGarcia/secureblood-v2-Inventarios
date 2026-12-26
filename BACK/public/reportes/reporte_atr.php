<?php
/**
 * reporte_atr.php
 * Genera el comprobante de envío ATR sobre la plantilla PDF institucional.
 *
 * Ubicación esperada:
 * BACK/
 * ├── vendor/autoload.php
 * └── public/
 *     ├── plantilla/FORMATO ATR.pdf
 *     └── reportes/reporte_atr.php
 */

declare(strict_types=1);    

require_once dirname(__DIR__, 2) . "/middleware/auth.php";
require_once dirname(__DIR__, 2) . "/config/database.php";
require_once dirname(__DIR__, 2) . "/config/folios_helper.php";

$autoload = dirname(__DIR__, 2) . "/vendor/autoload.php";
$plantilla = dirname(__DIR__) . "/plantilla/FORMATO ATR.pdf";

if (!is_file($autoload)) {
    http_response_code(500);
    exit("No se encontró Composer autoload: " . htmlspecialchars($autoload));
}
require_once $autoload;

if (!is_file($plantilla)) {
    http_response_code(500);
    exit("No se encontró la plantilla PDF: " . htmlspecialchars($plantilla));
}

use setasign\Fpdi\Fpdi;

$db = $conexion ?? null;
if (!$db instanceof PDO) {
    http_response_code(500);
    exit("No se pudo establecer la conexión con la base de datos.");
}

$envioId = (int)($_GET["id"] ?? 0);
if ($envioId <= 0) {
    http_response_code(400);
    exit("Envío no válido.");
}

/**
 * FPDF trabaja con una codificación compatible con Windows-1252.
 * Esta función evita problemas con acentos y caracteres especiales.
 */
function pdfText($value): string
{
    $value = (string)($value ?? "");
    $converted = iconv("UTF-8", "Windows-1252//TRANSLIT", $value);
    return $converted !== false ? $converted : $value;
}

function pdfCellText(Fpdi $pdf, float $x, float $y, float $w, float $h, string $text, string $align = "L"): void
{
    $pdf->SetXY($x, $y);
    $pdf->Cell($w, $h, pdfText($text), 0, 0, $align);
}

try {
    // Datos generales del envío y unidad receptora.
    $st = $db->prepare("
        SELECT e.*, u.nombre AS unidad_destino
        FROM envios e
        LEFT JOIN unidades u ON u.id = e.unidad_destino_id
        WHERE e.id = ?
        LIMIT 1
    ");
    $st->execute([$envioId]);
    $envio = $st->fetch(PDO::FETCH_ASSOC);

    if (!$envio) {
        http_response_code(404);
        exit("No se encontró el envío solicitado.");
    }

    // Detalle normalizado del envío.
    $detalles = [];
    try {
        $stD = $db->prepare("
            SELECT
                d.*,
                i.clave,
                i.nombre AS insumo_nombre,
                i.unidad_medida,
                l.numero_lote,
                l.fecha_caducidad
            FROM envio_detalles d
            LEFT JOIN insumos i ON i.id = d.insumo_id
            LEFT JOIN insumo_lotes l ON l.id = d.lote_id
            WHERE d.envio_id = ?
            ORDER BY d.id ASC
        ");
        $stD->execute([$envioId]);
        $detalles = $stD->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        // Se utiliza el respaldo de movimientos_inventario más abajo.
    }

    // Respaldo cuando el envío no tiene registros en envio_detalles.
    if (empty($detalles)) {
        try {
            $stM = $db->prepare("
                SELECT
                    m.*,
                    i.clave,
                    i.nombre AS insumo_nombre,
                    i.unidad_medida,
                    l.numero_lote,
                    l.fecha_caducidad
                FROM movimientos_inventario m
                LEFT JOIN insumos i ON i.id = m.insumo_id
                LEFT JOIN insumo_lotes l ON l.id = m.lote_id
                WHERE m.observaciones LIKE ?
                ORDER BY m.id ASC
            ");
            $stM->execute(["%" . (string)($envio["folio"] ?? "") . "%"]);
            $detalles = $stM->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $detalles = [];
        }
    }

    $folio = (string)($envio["folio"] ?? ("ENV-" . $envioId));
    $unidad = (string)($envio["unidad_destino"] ?? "Unidad Hospitalaria");
    $estadoOriginal = (string)($envio["estado"] ?? "En tránsito");
    $estado = ucfirst(str_replace("_", " ", $estadoOriginal));
    $fecha = (string)($envio["fecha_envio"] ?? date("Y-m-d H:i:s"));

    $raiz = function_exists("extraerRaizFolio")
        ? (string)extraerRaizFolio($folio)
        : $folio;

    // Crear PDF e importar la primera página de la plantilla.
    $pdf = new Fpdi();
    $pdf->SetAutoPageBreak(false);
    $pdf->SetMargins(12, 12, 12);
    $pageCount = $pdf->setSourceFile($plantilla);

    if ($pageCount < 1) {
        throw new RuntimeException("La plantilla PDF no contiene páginas.");
    }

    $templateId = $pdf->importPage(1);
    $size = $pdf->getTemplateSize($templateId);
    $pageW = (float)$size["width"];
    $pageH = (float)$size["height"];
    $orientation = $pageW > $pageH ? "L" : "P";

    // Área de contenido: se mantiene libre el membrete y el pie de página.
    $left = 14.0;
    $right = $pageW - 14.0;
    $contentW = $right - $left;

    // Colores de la identidad ATR (turquesa y azul oscuro).
    $teal = [8, 145, 178];
    $dark = [15, 23, 42];
    $muted = [71, 85, 105];
    $light = [240, 249, 251];
    $line = [203, 213, 225];

    // Alturas calculadas para permitir varias páginas de detalle.
    $tableTop = 108.0;
    $rowH = 8.0;
    $headerH = 9.0;
    $footerReserve = 48.0;
    $availableRows = (int)floor(($pageH - $footerReserve - ($tableTop + $headerH)) / $rowH);
    $rowsPerPage = max(5, min(18, $availableRows));
    $chunks = array_chunk($detalles, $rowsPerPage);
    if (empty($chunks)) {
        $chunks = [[]];
    }

    foreach ($chunks as $pageIndex => $pageRows) {
        $pdf->AddPage($orientation, [$pageW, $pageH]);
        $pdf->useTemplate($templateId, 0, 0, $pageW, $pageH);

        // Encabezado del comprobante.
        $pdf->SetFont("Arial", "B", 13);
        $pdf->SetTextColor(...$dark);
        pdfCellText($pdf, $left, 54, $contentW * 0.62, 8, "VALE DE ENVÍO Y COMPROBACIÓN DE INSUMOS");

        $pdf->SetFont("Arial", "B", 10);
        $pdf->SetFillColor(...$teal);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetXY($right - 61, 53);
        $pdf->Cell(61, 10, pdfText("FOLIO: " . $folio), 0, 0, "C", true);

        // Datos generales.
        $metaY = 68.0;
        $metaH = 25.0;
        $pdf->SetFillColor(...$light);
        $pdf->SetDrawColor(...$line);
        $pdf->Rect($left, $metaY, $contentW, $metaH, "DF");

        $col1 = $contentW * 0.43;
        $col2 = $contentW * 0.29;
        $col3 = $contentW - $col1 - $col2;

        $pdf->SetFont("Arial", "", 8);
        $pdf->SetTextColor(...$muted);
        pdfCellText($pdf, $left + 4, $metaY + 3, $col1 - 5, 4, "UNIDAD DESTINO");
        pdfCellText($pdf, $left + $col1 + 2, $metaY + 3, $col2 - 3, 4, "FECHA DE DESPACHO");
        pdfCellText($pdf, $left + $col1 + $col2 + 2, $metaY + 3, $col3 - 5, 4, "ESTADO");

        $pdf->SetFont("Arial", "B", 9);
        $pdf->SetTextColor(...$dark);
        pdfCellText($pdf, $left + 4, $metaY + 10, $col1 - 5, 6, $unidad);
        pdfCellText($pdf, $left + $col1 + 2, $metaY + 10, $col2 - 3, 6, $fecha);
        pdfCellText($pdf, $left + $col1 + $col2 + 2, $metaY + 10, $col3 - 5, 6, $estado);

        $pdf->SetFont("Arial", "", 8);
        $pdf->SetTextColor(...$muted);
        pdfCellText($pdf, $left + 4, $metaY + 18, $contentW - 8, 4, "Folio raíz: " . $raiz);

        // Título de detalle.
        $pdf->SetFont("Arial", "B", 10);
        $pdf->SetTextColor(...$dark);
        pdfCellText($pdf, $left, 98, $contentW, 6, "DETALLE DE INSUMOS ENVIADOS");

        // Tabla.
        $colWidths = [
            $contentW * 0.13, // clave
            $contentW * 0.34, // insumo
            $contentW * 0.17, // lote
            $contentW * 0.17, // caducidad
            $contentW * 0.19  // cantidad
        ];
        $headers = ["CLAVE", "INSUMO", "LOTE", "CADUCIDAD", "CANTIDAD"];
        $x = $left;
        $pdf->SetFillColor(...$teal);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont("Arial", "B", 7.5);
        foreach ($headers as $i => $header) {
            $pdf->SetXY($x, $tableTop);
            $pdf->Cell($colWidths[$i], $headerH, pdfText($header), 0, 0, "C", true);
            $x += $colWidths[$i];
        }

        $y = $tableTop + $headerH;
        $pdf->SetFont("Arial", "", 7.5);
        $pdf->SetTextColor(...$dark);
        $pdf->SetDrawColor(...$line);

        if (empty($pageRows)) {
            $pdf->SetXY($left, $y);
            $pdf->Cell($contentW, 12, pdfText("Sin detalle desglosado para este envío."), 1, 0, "C");
            $y += 12;
        } else {
            foreach ($pageRows as $rowIndex => $d) {
                $clave = (string)($d["clave"] ?? "—");
                $nombre = (string)($d["insumo_nombre"] ?? "Insumo");
                $lote = (string)($d["numero_lote"] ?? "—");
                $caducidad = (string)($d["fecha_caducidad"] ?? "—");
                $cantidad = $d["cantidad_enviada"] ?? $d["cantidad"] ?? 0;
                $unidadMedida = (string)($d["unidad_medida"] ?? "");
                $cantidadTexto = rtrim(rtrim(number_format((float)$cantidad, 2, ".", ","), "0"), ".");
                if ($cantidadTexto === "") {
                    $cantidadTexto = "0";
                }
                if ($unidadMedida !== "") {
                    $cantidadTexto .= " " . $unidadMedida;
                }

                $values = [$clave, $nombre, $lote, $caducidad, $cantidadTexto];
                $x = $left;
                $fill = ($rowIndex % 2 === 0);
                if ($fill) {
                    $pdf->SetFillColor(248, 250, 252);
                }
                foreach ($values as $i => $value) {
                    $pdf->SetXY($x, $y);
                    $pdf->Cell(
                        $colWidths[$i],
                        $rowH,
                        pdfText(function_exists("mb_strimwidth") ? mb_strimwidth($value, 0, $i === 1 ? 38 : 20, "...", "UTF-8") : substr($value, 0, $i === 1 ? 38 : 20)),
                        1,
                        0,
                        $i === 4 ? "C" : "L",
                        $fill
                    );
                    $x += $colWidths[$i];
                }
                $y += $rowH;
            }
        }

        // Pie informativo y firmas en la última página.
        if ($pageIndex === count($chunks) - 1) {
            $obsY = min($y + 7, $pageH - 55);
            $pdf->SetFont("Arial", "B", 8);
            $pdf->SetTextColor(...$dark);
            pdfCellText($pdf, $left, $obsY, $contentW, 5, "OBSERVACIONES");

            $pdf->SetDrawColor(...$line);
            $pdf->Rect($left, $obsY + 6, $contentW, 13);
            $observaciones = (string)($envio["observaciones"] ?? "");
            $pdf->SetFont("Arial", "", 8);
            $pdf->SetTextColor(...$muted);
            $pdf->SetXY($left + 3, $obsY + 8);
            $pdf->MultiCell($contentW - 6, 4, pdfText($observaciones !== "" ? $observaciones : "Sin observaciones."), 0, "L");

            $signY = min($obsY + 30, $pageH - 27);
            $gap = 18.0;
            $signW = ($contentW - $gap) / 2;
            $pdf->SetDrawColor(...$dark);
            $pdf->Line($left + 2, $signY, $left + $signW - 2, $signY);
            $pdf->Line($left + $signW + $gap + 2, $signY, $right - 2, $signY);

            $pdf->SetFont("Arial", "B", 8);
            $pdf->SetTextColor(...$dark);
            pdfCellText($pdf, $left, $signY + 2, $signW, 5, "ENTREGA · ALMACÉN CENTRAL", "C");
            pdfCellText($pdf, $left + $signW + $gap, $signY + 2, $signW, 5, "RECIBE · " . $unidad, "C");

            $pdf->SetFont("Arial", "", 7);
            $pdf->SetTextColor(...$muted);
            pdfCellText($pdf, $left, $signY + 7, $signW, 4, "Nombre y firma", "C");
            pdfCellText($pdf, $left + $signW + $gap, $signY + 7, $signW, 4, "Nombre, firma y sello", "C");

            $pdf->SetFont("Arial", "I", 7);
            pdfCellText($pdf, $left, $pageH - 13, $contentW, 4, "Comprobante digital generado por el sistema ATR.", "C");
        } else {
            $pdf->SetFont("Arial", "I", 7);
            $pdf->SetTextColor(...$muted);
            pdfCellText($pdf, $left, $pageH - 13, $contentW, 4, "Continuación del detalle · Folio " . $folio, "C");
        }
    }

    $safeFolio = preg_replace("/[^A-Za-z0-9_-]/", "_", $folio);
    $nombreArchivo = "Comprobante_ATR_" . $safeFolio . ".pdf";
    $modoSalida = (($_GET["download"] ?? "") === "1") ? "D" : "I";
    $pdf->Output($modoSalida, $nombreArchivo);
    exit;

} catch (Throwable $e) {
    http_response_code(500);
    // Registrar el error en el log del servidor; no mostrar detalles internos al usuario.
    error_log("Error al generar reporte ATR (envio_id={$envioId}): " . $e->getMessage());
    exit("Ocurrió un error al generar el comprobante. Verifica el registro de errores del servidor.");
}
